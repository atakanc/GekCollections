<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * F.27-G6c — Terminal `to*` sozlesme gocu (toArray/toDictionary KeyConflict
 * + 2.28 m1 selector argc'si + B2 tek-probe ekleme).
 *
 * ESKI probe kilidinin karsiligi (workspace/g6c1_probe_eski.php →
 * g6c1_eski_baseline.json):
 *  - TD1 (dup → InvalidArgumentException): parite KORUNDU (hedef koleksiyonun
 *    D2 sozlesmesi; kopyanin InvalidOperationException'i bilincli alinmadi).
 *  - TD4 (null anahtar → "Key must not be null."): politikadan bagimsiz kilit.
 *  - TA1/TA2 (toArray(true) sessiz son-kazanc): BILINCLI KIRILMA — varsayilan
 *    artik Throw; ESKI davranis LastWins'in ACIK hali olarak yasadi.
 *  - TD2/TD3/TGA1/TGA2/CNT1/SUM1 (callable argc 3): ters yonde kilit → argc 2.
 *
 * KAE kalibi (G6b dersi): cakismali anahtarlar dizi literalinde DEĞIL taze
 * generator'da kurulur (PHP literalde dup anahtar koersiyona ugrardi;
 * generator anahtari oldugu gibi tasir — float/object/null dahil).
 */
final class EnumerableTerminalContractTest extends TestCase
{
    /** Cakismali anahtarli akis: 'a' iki kez (factory her tuketimde yeniden
     *  uretebilmesi icin closure; generator tek kullanimlik). */
    private static function dupStream(): \Closure
    {
        return static function (): \Generator {
            yield 'a' => 1;
            yield 'b' => 2;
            yield 'a' => 3;
        };
    }

    // ---- toArray: KeyConflict ------------------------------------------------

    public function testToArrayPreserveKeysNoConflictParity(): void
    {
        $e = Enumerable::wrap(['x' => 1, 'y' => 2]);
        $this->assertSame(['x' => 1, 'y' => 2], $e->toArray(true));
    }

    public function testToArrayDuplicateThrowsByDefault(): void
    {
        // ESKI sessiz son-kazanc (probe TA1/TA2) BILINCLI kirildi.
        $this->expectException(InvalidOperationException::class);
        Enumerable::wrap((self::dupStream())())->toArray(true);
    }

    public function testToArrayFirstWins(): void
    {
        $this->assertSame(
            ['a' => 1, 'b' => 2],
            Enumerable::wrap((self::dupStream())())->toArray(true, KeyConflict::FirstWins)
        );
    }

    public function testToArrayLastWins(): void
    {
        // ESKI sessiz davranisin ACIK hali (probe TA1: son-kazanc).
        $this->assertSame(
            ['a' => 3, 'b' => 2],
            Enumerable::wrap((self::dupStream())())->toArray(true, KeyConflict::LastWins)
        );
    }

    public function testToArrayDropKeysConflictImpossible(): void
    {
        // preserveKeys=false: anahtarlar duser, cakisma yapisi geregi yok.
        $this->assertSame(
            [1, 2, 3],
            Enumerable::wrap((self::dupStream())())->toArray()
        );
    }

    public function testToArrayNullValueKeyIsConflictNotAbsence(): void
    {
        // array_key_exists kilidi (4.4 emsali): null-DEGERLI anahtar "yok"
        // sayilmaz — ikinci kayit cakismadir.
        $g = static function (): \Generator {
            yield 'a' => null;
            yield 'a' => 1;
        };
        $this->expectException(InvalidOperationException::class);
        Enumerable::wrap($g())->toArray(true);
    }

    public function testToArrayInvalidKeyTypesFailFastAllPolicies(): void
    {
        // PHP dizi anahtari yalniz int|string tasir. float/object/null anahtar
        // generator ile KAYIPSIZ tasinar buraya ulasir (G6b dersi: `yield
        // 1.5 => ...` oldugu gibi tasinir; dizi literalinde/offset'te PHP ya
        // koersiyon ya ham TypeError uretirir) — burada ne sessiz float->int
        // veri kaybi ne ham hata beklenir; yonlendirme mesajli
        // InvalidOperationException atilir, uc politikada da AYNI mesaj
        // (kopya sozlesmesi).
        $factories = [
            'stdClass' => static function (): \Generator {
                yield new \stdClass() => 1;
            },
            'float' => static function (): \Generator {
                yield 1.5 => 1;
            },
            'null' => static function (): \Generator {
                yield null => 1;
            },
        ];
        foreach ($factories as $typeName => $factory) {
            foreach (KeyConflict::cases() as $policy) {
                try {
                    Enumerable::wrap($factory())->toArray(true, $policy);
                    $this->fail("{$typeName}/{$policy->name}: exception beklenirdi");
                } catch (InvalidOperationException $ex) {
                    $this->assertStringContainsString('toDictionary', $ex->getMessage(), $typeName);
                    $this->assertStringContainsString($typeName, $ex->getMessage());
                }
            }
        }
    }

    // ---- toDictionary: KeyConflict + null anahtar -----------------------------

    public function testToDictionaryDuplicateThrowsByDefault(): void
    {
        // TD1 paritesi: cakisma hedef koleksiyonun D2 sozlesmesiyle atar.
        $g = static function (): \Generator {
            yield 'k' => 'ilk';
            yield 'k' => 'son';
        };
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('same key');
        Enumerable::wrap($g())->toDictionary(static fn($v) => 'k');
    }

    public function testToDictionaryFirstWins(): void
    {
        $g = static function (): \Generator {
            yield 1;
            yield 1;
        };
        // keySelector null → akis anahtari (0,1) cakisma YOK; duplicate
        // anahtari acik selector uretir (degerler ayni anahtara akar).
        $d = Enumerable::wrap($g())->toDictionary(
            static fn($v) => $v,
            null,
            null,
            KeyConflict::FirstWins
        );
        $this->assertSame(1, $d->count());
        $this->assertSame(1, $d[1]);
    }

    public function testToDictionaryLastWins(): void
    {
        $g = static function (): \Generator {
            yield 'k' => 'ilk';
            yield 'k' => 'son';
        };
        $d = Enumerable::wrap($g())->toDictionary(
            static fn($v, $k) => $k,
            static fn($v) => $v,
            null,
            KeyConflict::LastWins
        );
        $this->assertSame('son', $d['k']);
    }

    public function testToDictionaryNullKeyThrowsUnderEveryPolicy(): void
    {
        // TD4 paritesi: D3 politikadan BAGIMSIZ — kopyanin "Duplicate key"
        // yanlis mesaji alinmadi (kullanici karari 14.11).
        foreach (KeyConflict::cases() as $policy) {
            $g = static function (): \Generator {
                yield null;
            };
            try {
                Enumerable::wrap($g())->toDictionary(static fn($v) => $v, null, null, $policy);
                $this->fail($policy->name . ': null anahtar exception beklerdi');
            } catch (InvalidArgumentException $ex) {
                $this->assertStringContainsString('Key must not be null', $ex->getMessage());
            }
        }
    }

    public function testToDictionaryArbitraryKeysCarried(): void
    {
        // TD5/TGD2 paritesi: Dictionary hash motoru PHP dizisinin tasimayacagi
        // anahtarlari TASIR (object/float).
        $o1 = new \stdClass();
        $o2 = new \stdClass();
        $g = static function () use ($o1, $o2): \Generator {
            yield $o1;
            yield $o2;
            yield 1.5;
        };
        $d = Enumerable::wrap($g())->toDictionary(static fn($v) => $v);
        $this->assertSame(3, $d->count());
        $this->assertTrue($d->containsKey($o1));
        $this->assertTrue($d->containsKey($o2));
        $this->assertTrue($d->containsKey(1.5));
    }

    public function testToDictionaryPerCallComparerPolicies(): void
    {
        // Mevcut kilit (EnumerableComparerTest) Throw dalini kilitliyordu;
        // burada ayni EQ ile FirstWins/LastWins politikalari kilitlenir.
        $ci = new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                if (is_string($x) && is_string($y)) {
                    return strcasecmp($x, $y) === 0;
                }
                return $x === $y;
            }
            public function getHashCodeObject(mixed $value): int
            {
                return is_string($value) ? crc32(strtolower($value)) : 0;
            }
            public function __invoke(mixed $x, mixed $y): bool
            {
                return $this->equalsObjects($x, $y);
            }
            public function equals(mixed $other): bool
            {
                return $other === $this;
            }
            public function getHashCode(): int
            {
                return spl_object_id($this);
            }
        };
        $first = Enumerable::wrap(['a', 'A'])->toDictionary(
            static fn($v) => $v,
            static fn($v) => $v,
            $ci,
            KeyConflict::FirstWins
        );
        $this->assertSame(1, $first->count());
        $this->assertSame('a', $first['a']);

        $last = Enumerable::wrap(['a', 'A'])->toDictionary(
            static fn($v) => $v,
            static fn($v) => $v,
            $ci,
            KeyConflict::LastWins
        );
        $this->assertSame(1, $last->count());
        $this->assertSame('A', $last['a']);
    }

    // ---- 2.28 m1: callable argc'si YALNIZCA ($value, $key) --------------------

    public function testTerminalSelectorsReceiveExactlyTwoArguments(): void
    {
        // Probe TD2/TD3/TGA1/TGA2/CNT1/SUM1 argc=3 olcumunun ters yonde
        // kilidi: her callable 2 parametre alir, 3. arguman GELMEZ.
        $seen = [];
        $capture = static function (string $label, callable $result) use (&$seen): \Closure {
            return static function (mixed ...$args) use ($label, $result, &$seen) {
                $seen[$label] = count($args);
                return $result(...$args);
            };
        };

        Enumerable::wrap(['a' => 1])->toDictionary(
            $capture('toDictionary.key', static fn($v) => 'k'),
            $capture('toDictionary.element', static fn($v) => $v)
        );
        Enumerable::wrap(['a' => 1])->toGroupedArray(
            $capture('toGroupedArray.key', static fn($v) => 'g')
        );
        Enumerable::wrap(['a' => 1])->toGroupedArray(
            static fn($v) => 'g',
            $capture('toGroupedArray.item', static fn($v) => $v)
        );
        Enumerable::wrap(['a' => 1])->toGroupedDictionary(
            $capture('toGroupedDictionary.key', static fn($v) => 'g')
        );
        Enumerable::wrap([1])->count($capture('count.predicate', static fn($v) => true));
        Enumerable::wrap([1])->sum($capture('sum.selector', static fn($v) => $v));

        $this->assertSame(
            [
                'toDictionary.key' => 2,
                'toDictionary.element' => 2,
                'toGroupedArray.key' => 2,
                'toGroupedArray.item' => 2,
                'toGroupedDictionary.key' => 2,
                'count.predicate' => 2,
                'sum.selector' => 2,
            ],
            $seen
        );
    }

    // ---- toGroupedArray / toGroupedDictionary paritesi ------------------------

    public function testToGroupedArrayObjectKeyTypeErrorParity(): void
    {
        // TGA3 paritesi: grup anahtari PHP dizi anahtari OLMALIDIR; object
        // ureten selector PHP'nin kendi hatasini verir — on-yapili kontrol
        // BILINCLI YOK (kopya hizasi; dogru hedef toGroupedDictionary).
        try {
            Enumerable::wrap([1, 2])->toGroupedArray(static fn($v) => new \stdClass());
            $this->fail('TypeError beklenirdi');
        } catch (\TypeError $te) {
            $this->assertStringContainsString('offset', $te->getMessage());
        }
    }

    public function testToGroupedDictionaryAccumulatesAndCarriesObjectKeys(): void
    {
        // TGD2 paritesi: ayni anahtara biriktirme beklenen davranistir
        // (cakisma politikasi YOKTUR); object grup anahtari tasinir.
        $o = new \stdClass();
        $d = Enumerable::wrap(['a', 'b', 'c'])->toGroupedDictionary(
            static fn($v) => $v === 'b' ? $o : 'grp'
        );
        $this->assertSame(2, $d->count());
        $this->assertSame(2, $d['grp']->count());
        $this->assertSame(1, $d[$o]->count());
    }

    // ---- Yuzey kilidi (imza seviyesi) -----------------------------------------

    public function testTerminalSurfaceSignaturesLock(): void
    {
        // toArray/toDictionary arayuz + govde imzalarinda KeyConflict son
        // parametre olarak DURMALI; varsayilan Throw (kopya sozlesmesi).
        $methods = [
            [new ReflectionMethod(EnumerableInterface::class, 'toArray'), 2],
            [new ReflectionMethod(Enumerable::class, 'toArray'), 2],
            [new ReflectionMethod(EnumerableInterface::class, 'toDictionary'), 4],
            [new ReflectionMethod(Enumerable::class, 'toDictionary'), 4],
        ];
        foreach ($methods as $i => [$m, $expectedCount]) {
            $params = $m->getParameters();
            $this->assertCount($expectedCount, $params, "imza #{$i} parametre sayisi");
            $last = $params[$expectedCount - 1];
            $this->assertSame('onConflict', $last->getName(), "imza #{$i} son parametre adi");
            $this->assertSame(
                KeyConflict::Throw,
                $last->getDefaultValue(),
                "imza #{$i} varsayilani Throw olmali"
            );
        }
    }

    public function testToDictionaryReturnsConcreteDictionary(): void
    {
        // Covariant daralma korunur: arayuz DictionaryInterface, govde
        // somut Dictionary (F.25-B kalibi).
        $this->assertInstanceOf(
            Dictionary::class,
            Enumerable::wrap(['a' => 1])->toDictionary()
        );
    }
}
