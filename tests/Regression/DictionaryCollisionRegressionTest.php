<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Dictionary;
use Gek\Collections\Utils\ChainSentinel;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * F.11-pre.3 (2026-10-07) — "ikili katman" motorunun collision katmani
 * muhafizi.
 *
 * ARKA PLAN: Yeni motorun hizli yolu `_data[$hash] = [key, value]` (tekil
 * slot); cakisma olan hash'ler `_data[$hash] = ChainSentinel` +
 * `_chains[$hash] = [[k,v], ...]`'e tasinir; silme ile zincir tek ogelik
 * duserse slot'a GERI DUSER (settleChain). Gercek hash (crc32-cifti)
 * 100k'da 0 cakisma uretigi icin normal testler bu katmani ASLA
 * calistiramiyor — bu dosya zayif hash enjeksiyonu (custom
 * EqualityComparer) ile katmani en sert kosulda (yapay %100 cakisma)
 * test eder.
 *
 * Metodoloji: workspace/algo_diff_test.php'den (farkli test, bağımsız
 * referans) alindi ve kütüphane API'si uzerine kilitlendi.
 */
final class DictionaryCollisionRegressionTest extends TestCase
{
    /**
     * @var int[] hash sayilari
     */
    private array $hashes = [];

    public function testCollisionCycleInsertLookupRemove(): void
    {
        $n = 500;
        $d = $this->makeDict(fn() => 0); // hepsi TEK bucket

        for ($i = 0; $i < $n; $i++) {
            $d->addKeyValue("k$i", $i);
        }
        $this->assertSame($n, $d->count());
        $this->assertCount(1, $this->dataOf($d), 'tek bucket bekleniyor');
        $this->assertArrayHasKey(0, $this->dataOf($d));
        $this->assertInstanceOf(ChainSentinel::class, $this->dataOf($d)[0]);
        $this->assertCount($n, $this->chainsOf($d)[0]);

        // orta + kenar lookup
        foreach ([0, 1, intdiv($n, 2), $n - 2, $n - 1] as $probe) {
            $this->assertSame($probe, $d["k$probe"], "lookup k$probe");
            $this->assertTrue($d->containsKey("k$probe"));
        }
        $this->assertFalse($d->containsKey('yok-1'));

        // orta ogeler
        for ($i = 0; $i < $n; $i++) {
            $this->assertTrue($d->removeByKey("k$i"));
        }
        $this->assertSame(0, $d->count());
        $this->assertArrayNotHasKey(0, $this->dataOf($d));
        $this->assertArrayNotHasKey(0, $this->chainsOf($d));
        $this->assertSame(0, iterator_count($d));
    }

    public function testSettleChainReturnsToFastPathWhenChainShrinksToOne(): void
    {
        $d = $this->makeDict(fn() => 0); // tek bucket
        $d->addKeyValue('a', 1);
        $d->addKeyValue('b', 2);
        $this->assertInstanceOf(ChainSentinel::class, $this->dataOf($d)[0], 'iki oge → zincir');
        $this->assertTrue($d->removeByKey('a'));
        // zincir tek ogeye dustu → hizli yola (tekil slot) geri
        $this->assertArrayHasKey(0, $this->dataOf($d));
        $this->assertIsArray($this->dataOf($d)[0]);
        $this->assertSame(['b', 2], $this->dataOf($d)[0]);
        $this->assertArrayNotHasKey(0, $this->chainsOf($d), 'tekil slot zincirde KALMAMALI');
        $this->assertSame(2, $d['b']);
        $this->assertSame(1, $d->count());
    }

    public function testCollisionDuplicateThrowsAndOverwrite(): void
    {
        $d = $this->makeDict(fn() => 0);
        $d->addKeyValue('a', 1);
        $d->addKeyValue('b', 2);
        $this->expectException(\Gek\Collections\Exceptions\InvalidArgumentException::class);
        $d->addKeyValue('b', 99); // zincir icinde duplicate
    }

    public function testCollisionOverwriteKeepsCountAndChain(): void
    {
        $d = $this->makeDict(fn() => 0);
        $d->addKeyValue('a', 1);
        $d->addKeyValue('b', 2);
        $d['b'] = 99; // offsetSet = overwrite (zincir icinde)
        $this->assertSame(99, $d['b']);
        $this->assertSame(2, $d->count());
        $this->assertCount(2, $this->chainsOf($d)[0]);
    }

    public function testManyBucketsPartialCollision(): void
    {
        // int → intdiv(k, 100): 100 bucket, her bucket ~10 oge
        $d = $this->makeDict(static fn(int $k): int => intdiv($k, 100));
        for ($i = 0; $i < 10000; $i++) {
            $d->addKeyValue($i, $i * 2);
        }
        $this->assertSame(10000, $d->count());
        $sentinelBuckets = 0;
        foreach ($this->dataOf($d) as $slot) {
            if (!is_array($slot)) {
                $sentinelBuckets++;
            }
        }
        $this->assertSame(100, $sentinelBuckets, 'her bucket coklu olmalI');
        for ($i = 0; $i < 10000; $i += 37) {
            $this->assertSame($i * 2, $d[$i]);
        }
        for ($i = 0; $i < 10000; $i += 101) {
            $this->assertTrue($d->removeByKey($i));
        }
        $this->assertSame(10000 - (intdiv(9999, 101) + 1), $d->count());
    }

    public function testPartialCollisionLookupInSingletonSlotIsNotInChain(): void
    {
        // Ayri hash'ler: 'a'→0, 'b'→0, digerleri kendisi.
        // 'a' tekil iken (zincir yokken) 'a' arandi: slot'ta yok + zincir
        // YOKSA false (sentinel olmayan tekil slot'ta zincir aranMAZ).
        $d = $this->makeDict(static function (mixed $k): int {
            if ($k === 'a' || $k === 'b') {
                return 0;
            }
            if (is_int($k)) {
                return $k;
            }
            return 5;
        });
        $d->addKeyValue('a', 1);   // slot 0 = ['a',1] (tekil)
        $this->assertFalse($d->containsKey('b')); // b → slot 0 (a'yi getirir) → false
        $d->addKeyValue('b', 2);   // cakisma → zincir
        $this->assertTrue($d->containsKey('b'));
        $this->assertSame(1, $d['a']);
        $this->assertSame(2, $d['b']);
        $this->assertTrue($d->removeByKey('a'));
        $this->assertFalse($d->containsKey('a'));
        $this->assertSame(2, $d['b']); // b zincirden geri slot'a dustu
        $this->assertIsArray($this->dataOf($d)[0]);
        $this->assertSame(['b', 2], $this->dataOf($d)[0]);
    }

    public function testIteratorCoversSingletonAndChains(): void
    {
        $d = $this->makeDict(fn() => 0); // tek bucket, tam zincir
        $n = 300;
        for ($i = 0; $i < $n; $i++) {
            $d->addKeyValue("k$i", $i);
        }
        $snap = [];
        foreach ($d as $k => $v) {
            $snap[$k] = $v;
        }
        $this->assertSame($n, count($snap));
        for ($i = 0; $i < $n; $i++) {
            $this->assertSame($i, $snap["k$i"]);
        }

        // karisik: 10 TEKIL slot (her 't$i' ayri hash → tekil) + 50 zincir (tek bucket)
        $d2 = $this->makeDict(static function (mixed $k): int {
            if (is_string($k) && str_starts_with($k, 't')) {
                return 1000 + (int) substr($k, 1); // her key ayri tekil slot
            }
            if (is_int($k)) {
                return 2; // zincir (tek bucket)
            }
            return 3;
        });
        for ($i = 0; $i < 10; $i++) {
            $d2->addKeyValue("t$i", $i);
        }
        for ($i = 0; $i < 50; $i++) {
            $d2->addKeyValue($i, $i);
        }
        $this->assertInstanceOf(ChainSentinel::class, $this->dataOf($d2)[2]);
        $this->assertIsArray($this->dataOf($d2)[1000]); // 't0' → tekil slot
        $snap2 = [];
        foreach ($d2 as $k => $v) {
            $snap2[$k] = $v;
        }
        $this->assertSame(60, count($snap2));
        for ($i = 0; $i < 10; $i++) {
            $this->assertSame($i, $snap2["t$i"]);
        }
        for ($i = 0; $i < 50; $i++) {
            $this->assertSame($i, $snap2[$i]);
        }
    }

    public function testToArrayAndToListCoverBothLayers(): void
    {
        $d = $this->makeDict(fn() => 0);
        for ($i = 0; $i < 20; $i++) {
            $d->addKeyValue("k$i", $i);
        }
        $pairs = $d->toArray();
        $this->assertCount(20, $pairs);
        $byKey = [];
        foreach ($pairs as $p) {
            // F.20d-2a: toArray artik duz [$key, $value] ikilisi dondurur.
            $byKey[$p[0]] = $p[1];
        }
        $this->assertSame(19, $byKey['k19']);

        $list = $d->toList();
        $this->assertCount(20, $list);
    }

    /**
     * F.33 (19.12.2026) — iç temsil okuma kapıları.
     *
     * `Dictionary::$data` ve `::$chains` F.33 ile public'tan private'a
     * daraldı (bug 13'ün (a) ayağı: yazılabilir public iç yapı invariant'ı
     * sessiz bozabiliyordu). Bu test iç temsili OKUYOR çünkü çakışma
     * katmanının dışa-davranışı başka gözlemlenemiyor: gerçek hash 100k'da
     * 0 çakışma üretiyor, sentinel/zincir yolu normal API ile ayırt
     * edilemiyor (dosya başındaki ARKA PLAN notu).
     *
     * Reflection bilinçli seçim: görünürlük kilidini gevşetmez (alan private
     * kalıyor), testin okuma hakkını korur ve yazmaya hiçbir kapı açmaz.
     *
     * @return array<int, mixed>
     */
    private function dataOf(Dictionary $d): array
    {
        $ref = new ReflectionProperty(Dictionary::class, 'data');
        $this->assertTrue($ref->isPrivate(), 'F.33: data private olmali (bug 13)');

        return $ref->getValue($d);
    }

    /**
     * F.33 — `Dictionary::$chains` okuyucusu; gerekçe dataOf() ile aynı.
     *
     * @return array<int, mixed>
     */
    private function chainsOf(Dictionary $d): array
    {
        $ref = new ReflectionProperty(Dictionary::class, 'chains');
        $this->assertTrue($ref->isPrivate(), 'F.33: chains private olmali (bug 13)');

        return $ref->getValue($d);
    }
    /**
     * Zayif hash enjeksiyonu: custom EqualityComparer (kütüphanenin resmi
     * yolu — EqualHelper GIBI degil; hash uzayini daraltir, equals ===
     * ayni).
     *
     * @return Dictionary
     */
    private function makeDict(callable $hashOf): Dictionary
    {
        $comparer = new class($hashOf) extends EqualityComparer implements EqualityComparerInterface {
            /**
             * @param callable $hashOf
             */
            public function __construct(private $hashOf)
            {
            }

            #[\Override]
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }

            #[\Override]
            public function getHashCodeObject(mixed $obj): int
            {
                return ($this->hashOf)($obj) & 0x7FFFFFFFFFFFFFFF;
            }

            #[\Override]
            public function equals(mixed $other): bool
            {
                return false;
            }

            #[\Override]
            public function __invoke(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }
        };
        return new Dictionary(null, $comparer);
    }
}
