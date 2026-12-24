<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\GroupingInterface;
use Gek\Collections\Enumerables\Contracts\LookupInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\GroupedIterator;
use Gek\Collections\Enumerables\Iterators\Grouping;
use Gek\Collections\Enumerables\Iterators\Lookup;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * F.27-G5a — gruplama ailesi sozlesme kilitleri (groupBy goci + yeni yuzeyler).
 *
 * Kapsam (faz dosyasi G5a + kullanici onayli KA/KB/KC/KD/KE kararlar):
 *  - KE: resultSelector akis ANAHTARI artik grup anahtari (ESKI: PHP sayac
 *    anahtari — `toArray(true)` grup anahtarini kaybediyordu; kusurdu)
 *  - KE: elementSelector NULL ISE oge'nin kendisi (motor karsilar)
 *  - KA: countBy / aggregateBy yeni yuzeyler (groupBy + resultSelector
 *    kompozisyonu; ayri motor YOK)
 *  - KC: Lookup offsetGet eslesmeyende PAYLASILAN bos akis (kimlik true)
 *  - KD: Lookup yuzeyi — CollectionInterface DEGIL (LookupInterface +
 *    Countable + IteratorAggregate + ArrayAccess)
 *  - Grouping ArrayAccess TIP SIKILASTIRMASI (ESKI probe E5/E6/E7: null/
 *    '0'/0.5 offsetleri loose karsilastirma ile true uretiyordu)
 *  - Grouping zengin API KORUNDU (kopyanin dar modeline inilmedi)
 *  - sayim devri: groupBy COUNT_NONE (grup sayisi tam gezinti ister)
 *  - DURUM TASIMAZ: cift tuketim + ic ice gezinti (ESKI rewind-durum kusuru)
 *  - insertion sirasi + EqualityComparer ile grup birlestirme
 */
final class EnumerableGroupingTest extends TestCase
{
    private static function ci(): EqualityComparerInterface
    {
        // ICERİK-hash üreten EC: equals ⇒ eşit hash sözleşmesi kendisi taşır
        // (G4 dersi — fixture kendi EC sözleşmesini taşımalı).
        return new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                if (is_string($x) && is_string($y)) {
                    return strcasecmp($x, $y) === 0;
                }
                return $x === $y;
            }

            public function getHashCodeObject(mixed $obj): int
            {
                return is_string($obj) ? crc32(strtolower($obj)) : spl_object_id($obj);
            }

            public function __invoke(mixed $x, mixed $y): bool
            {
                return $this->equalsObjects($x, $y);
            }

            public function equals(mixed $other): bool
            {
                return false;
            }

            public function getHashCode(): int
            {
                return 0;
            }
        };
    }

    /** @return \Generator<int, int> */
    private static function gen(int ...$items): \Generator
    {
        yield from $items;
    }

    #region yuzey kilitleri (arayuz + imza + final)

    public function testGroupingSurfaceExists(): void
    {
        $this->assertTrue(method_exists(Enumerable::class, 'groupBy'));
        $this->assertTrue(method_exists(Enumerable::class, 'countBy'), 'KA: countBy geldi');
        $this->assertTrue(method_exists(Enumerable::class, 'aggregateBy'), 'KA: aggregateBy geldi');
        $this->assertTrue(
            method_exists(Grouping::class, 'tryGetNonEnumeratedCount'),
            'Grouping zengin API korundu (kopyanin dar modeline inilmedi)'
        );
    }

    public function testGroupingImzaKilidi(): void
    {
        // groupBy 4 param (elementSelector/resultSelector/comparer), countBy 2,
        // aggregateBy 4 (keySelector/seed/accumulator/comparer).
        $this->assertCount(4, (new \ReflectionMethod(Enumerable::class, 'groupBy'))->getParameters());
        $this->assertCount(2, (new \ReflectionMethod(Enumerable::class, 'countBy'))->getParameters());
        $this->assertCount(4, (new \ReflectionMethod(Enumerable::class, 'aggregateBy'))->getParameters());
    }

    public function testGroupingMotorlariFinalVeZincirDugumu(): void
    {
        $this->assertTrue((new \ReflectionClass(GroupedIterator::class))->isFinal());
        $this->assertTrue((new \ReflectionClass(Grouping::class))->isFinal());
        $this->assertTrue((new \ReflectionClass(Lookup::class))->isFinal());
        // ESKI OuterIterator sahte-uygulamasi kalkti (F.26-F1 yan kaydi kapandi).
        $this->assertFalse(
            (new \ReflectionClass(GroupedIterator::class))->implementsInterface(\OuterIterator::class),
            'GroupedIterator artik OuterIterator DEGIL (zincir dugumu)'
        );
        $this->assertTrue(
            (new \ReflectionClass(GroupedIterator::class))->implementsInterface(
                \Gek\Collections\Enumerables\Contracts\EnumerableChainInterface::class
            )
        );
    }

    public function testLookupYuzeyiKararKD(): void
    {
        // KD: CollectionInterface implementi ALINMADI (add/remove/clear hepsi
        // throw olurdu — kanitsiz yuzey). Dort sozlesme yeterli.
        $lk = Lookup::Create([1, 2], static fn($v) => $v);
        $this->assertInstanceOf(LookupInterface::class, $lk);
        $this->assertInstanceOf(\Countable::class, $lk);
        $this->assertInstanceOf(\IteratorAggregate::class, $lk);
        $this->assertInstanceOf(\ArrayAccess::class, $lk);
        $this->assertNotInstanceOf(
            \Gek\Collections\Contracts\CollectionInterface::class,
            $lk,
            'KD: Lookup "koleksiyon gibi gorunur ama degildir" sinyali vermez'
        );
    }

    #endregion yuzey kilitleri

    #region KE: resultSelector akis anahtari = grup anahtari

    public function testResultSelectorKeepsGroupKeysInToArrayTrue(): void
    {
        // KE KARARI. ESKI: [2,2] (PHP sayac anahtari, grup anahtari KAYIPTI).
        $result = Enumerable::wrap([1, 2, 3, 4])
            ->groupBy(static fn(int $v): int => $v % 2, null, static fn($k, $g): int => $g->count())
            ->toArray(true);
        $this->assertSame([1 => 2, 0 => 2], $result);
    }

    public function testResultSelectorForeachKeysAreGroupKeys(): void
    {
        $keys = [];
        foreach (
            Enumerable::wrap([1, 2, 3, 4])->groupBy(
                static fn(int $v): int => $v % 2,
                null,
                static fn($k, $g): int => $g->count()
            ) as $k => $v
        ) {
            $keys[] = $k;
        }
        // ESKI [0,1] idi; artik grup anahtarlari (ilk-gorunme sirasiyla).
        $this->assertSame([1, 0], $keys);
    }

    public function testResultSelectorWithoutSelectorUnchanged(): void
    {
        // Pozitif kontrol: resultSelector YOKKEN davranis degismedi (grup
        // anahtari zaten tasinirdi) — KE yalniz resultSelector yolunu etkiledi.
        $result = Enumerable::wrap([1, 2, 3])
            ->groupBy(static fn(int $v): int => $v % 2)
            ->toArray(true);
        $this->assertSame([1, 0], array_keys($result));
        $this->assertContainsOnlyInstancesOf(GroupingInterface::class, $result);
    }

    public function testResultSelectorReceivesKeyAndGrouping(): void
    {
        $out = Enumerable::wrap([1, 2])
            ->groupBy(
                static fn(int $v): int => $v % 2,
                null,
                static fn($k, $g): string => $k . ':' . $g->count()
            )
            ->toArray(true);
        $this->assertSame([1 => '1:1', 0 => '0:1'], $out);
    }

    #endregion KE

    #region KE: elementSelector null -> oge'nin kendisi

    public function testElementSelectorNullAddsElementItself(): void
    {
        $groups = Enumerable::wrap([1, 2, 1])
            ->groupBy(static fn(int $v): int => $v, null)
            ->toArray(true);
        $this->assertSame([1, 1], iterator_to_array($groups[1], false));
        $this->assertSame([2], iterator_to_array($groups[2], false));
    }

    public function testElementSelectorAppliesSelector(): void
    {
        $groups = Enumerable::wrap([1, 2, 3, 4])
            ->groupBy(
                static fn(int $v): int => $v % 2,
                static fn(int $v): int => $v * 10
            )
            ->toArray(true);
        $this->assertSame([10, 30], iterator_to_array($groups[1], false));
        $this->assertSame([20, 40], iterator_to_array($groups[0], false));
    }

    public function testElementSelectorReceivesValueAndKeyOnly(): void
    {
        // Enumerable motor gocu sozlesmesi m1: secici YALNIZCA ($value, $key) alir. Iki
        // parametreyle yazilmis secici sorunsuz calismali (pozitif kontrol).
        $seen = [];
        Enumerable::wrap(['a' => 1, 'b' => 2])
            ->groupBy(
                static fn($v, $k): string => (string) $k,
                static function ($v, $k) use (&$seen) {
                    $seen[] = $k;
                    return $v;
                }
            )
            ->toArray(true);
        $this->assertSame(['a', 'b'], $seen);
    }

    #endregion KE elementSelector

    #region KA: countBy

    public function testCountByBasic(): void
    {
        $result = Enumerable::wrap([1, 2, 3, 4])
            ->countBy(static fn(int $v): int => $v % 2)
            ->toArray();
        $this->assertCount(2, $result);
        $first = $result[0];
        $this->assertInstanceOf(KeyValuePair::class, $first);
        $this->assertSame(1, $first->getKey());
        $this->assertSame(2, $first->getValue());
    }

    public function testCountByPreservesGroupKeysInToArrayTrue(): void
    {
        // KAE: akis anahtari GRUP ANAHTARIDIR — countBy(...)->toArray(true)
        // ['tek'=>2,'cift'=>2] uretmeli (kopya sozlesmesiyle ayni).
        $result = Enumerable::wrap(['a', 'b', 'c', 'd'])
            ->countBy(static fn(string $v): string => in_array($v, ['a', 'c'], true) ? 'tek' : 'cift')
            ->toArray(true);
        $this->assertSame(['tek' => 2, 'cift' => 2], array_map(
            static fn(KeyValuePair $p): int => $p->getValue(),
            $result
        ));
    }

    public function testCountByEmptySource(): void
    {
        $this->assertSame([], Enumerable::wrap([])->countBy(static fn($v) => $v)->toArray());
    }

    public function testCountByUsesEqualityComparer(): void
    {
        // ci EC: 'a'+'A'+'b'+'B' → 2 grup.
        $result = Enumerable::wrap(['a', 'A', 'b', 'B'])
            ->countBy(static fn(string $v): string => $v, self::ci())
            ->toArray(true);
        $this->assertSame(['a' => 2, 'b' => 2], array_map(
            static fn(KeyValuePair $p): int => $p->getValue(),
            $result
        ));
    }

    #endregion KA countBy

    #region KA: aggregateBy

    public function testAggregateBySumsPerGroup(): void
    {
        $result = Enumerable::wrap([1, 2, 3, 4, 5])
            ->aggregateBy(
                static fn(int $v): int => $v % 2,
                0,
                static fn(int $acc, int $v): int => $acc + $v
            )
            ->toArray(true);
        // tek: 1+3+5=9, cift: 2+4=6 (ilk-gorunme sirasi: 1 -> tek, 2 -> cift)
        $this->assertSame([1 => 9, 0 => 6], array_map(
            static fn(KeyValuePair $p) => $p->getValue(),
            $result
        ));
    }

    public function testAggregateBySeedPerGroup(): void
    {
        // seed HER grup icin yeniden kullanilmali (gruplar arasi sizma YOK).
        $result = Enumerable::wrap([1, 2, 3, 4])
            ->aggregateBy(
                static fn(int $v): int => $v % 2,
                100,
                static fn(int $acc, int $v): int => $acc + $v
            )
            ->toArray(true);
        $this->assertSame([1 => 104, 0 => 106], array_map(
            static fn(KeyValuePair $p) => $p->getValue(),
            $result
        ));
    }

    public function testAggregateByThirdParamIsGroupKeyNotElementKey(): void
    {
        // Sozlesme: accumulator'un 3. parametresi GRUP ANAHTARIDIR, elemanin
        // akis anahtari DEGIL (Grouping yalniz deger biriktirir).
        $seen = [];
        Enumerable::wrap(['x' => 1, 'y' => 3])
            ->aggregateBy(
                static fn(int $v): int => $v % 2,
                [],
                static function (array $acc, int $v, $groupKey) use (&$seen) {
                    $seen[] = $groupKey;
                    $acc[] = $v;
                    return $acc;
                }
            )
            ->toArray(true);
        $this->assertSame([1, 1], $seen, '3. parametre grup anahtari olmali');
    }

    public function testAggregateByEmptySourceReturnsNothing(): void
    {
        $this->assertSame([], Enumerable::wrap([])
            ->aggregateBy(static fn($v) => $v, 0, static fn($a, $v) => $a)
            ->toArray());
    }

    #endregion KA aggregateBy

    #region sayim devri (COUNT_NONE)

    public function testGroupByHasNoCountShortcut(): void
    {
        // Grup sayisi ancak tam gezintide bilinir; child sayisi bilgi vermez.
        $e = Enumerable::wrap([1, 2, 3])->groupBy(static fn(int $v): int => $v % 2);
        $n = 0;
        $this->assertFalse($e->tryGetNonEnumeratedCount($n), 'groupBy sayim kisayolu YOK');
        $this->assertSame(0, $n);
        $this->assertSame(2, $e->count(), 'tam gezintiyle sayim DOGRU');
    }

    public function testCountByHasNoCountShortcut(): void
    {
        $e = Enumerable::wrap([1, 2, 3])->countBy(static fn(int $v): int => $v % 2);
        $n = 0;
        $this->assertFalse($e->tryGetNonEnumeratedCount($n));
        $this->assertSame(2, $e->count());
    }

    public function testGroupByCountNotInheritedFromCountableSource(): void
    {
        // Sayim KOPYALANMAZ: sayilabilir kaynagin sayisi grup sayisi degildir.
        // F.27-G6c-3b-5: GroupedIterator zincir dugumudur (kapi 1) ve findCount
        // override ETMEZ (varsayilan null) → DUR kurali: sayim tam gezintiye
        // iner (ESKI _countFn devrinde de try=false idi; parite).
        $e = Enumerable::range(1, 100)->groupBy(static fn(int $v): int => $v % 2);
        $n = 0;
        $this->assertFalse($e->tryGetNonEnumeratedCount($n), 'child sayisi devralinmadi');
        $this->assertSame(2, $e->count());
    }

    #endregion sayim devri

    #region durum tasimaz: cift tuketim + ic ice gezinti

    public function testGroupByDoubleConsumption(): void
    {
        // ESKI motor rewind'da tempIterator kurardi; YENI motor getIterator
        // govdesinde taze Lookup kurar → ayni ornek iki kez okunabilir.
        $e = Enumerable::wrap([1, 2, 3])->groupBy(static fn(int $v): int => $v % 2);
        $first = array_keys($e->toArray(true));
        $second = array_keys($e->toArray(true));
        $this->assertSame([1, 0], $first);
        $this->assertSame($first, $second);
    }

    public function testGroupByNestedIterationIsSafe(): void
    {
        // IC ICE GEZINTI: ayni zincir iki kez ic ice gezilirse ESKI motor
        // birbirini bozardi (paylasilan tempIterator). YENI: her gezinti taze.
        $e = Enumerable::wrap([1, 2, 3])->groupBy(static fn(int $v): int => $v % 2);
        $out = [];
        foreach ($e as $k1 => $g1) {
            foreach ($e as $k2 => $g2) {
                $out[] = $k1 . '/' . $k2;
            }
        }
        $this->assertSame(['1/1', '1/0', '0/1', '0/0'], $out);
    }

    public function testGroupByGeneratorSourceSingleUseThrows(): void
    {
        // KAYNAK SINIRI (ESKI parite): ham generator ikinci turda bitmistir;
        // zincir motoru durum tasisa da kaynak siniri korunur.
        $gen = self::gen(1, 2, 3);
        $e = Enumerable::wrap($gen)->groupBy(static fn(int $v): int => $v % 2);
        $this->assertSame([1, 0], array_keys($e->toArray(true)));
        $this->expectException(\Exception::class);
        $e->toArray(true);
    }

    #endregion durum tasimaz

    #region Grouping sozlesmesi

    public function testGroupingImplementsInterfaceAndBehaves(): void
    {
        $g = Enumerable::wrap(['a' => 1])->groupBy(static fn(): string => 'K')->toArray(true)['K'];
        $this->assertInstanceOf(GroupingInterface::class, $g);
        $this->assertSame('K', $g->getKey());
        $this->assertCount(1, $g);
        $this->assertSame([1], iterator_to_array($g, false));
    }

    public function testGroupingKeysAreCounterNotGroupKey(): void
    {
        // Grup ici akis ANAHTARSIZ (PHP 0,1,2 sayaci) — grup anahtari
        // tasinmaz; lazimsa getKey(). Lookup kalibiyla bilincli ayni.
        $g = Enumerable::wrap(['x' => 7, 'y' => 8])->groupBy(static fn(): int => 1)->toArray(true)[1];
        $pairs = [];
        foreach ($g as $k => $v) {
            $pairs[] = $k . '=' . $v;
        }
        $this->assertSame(['0=7', '1=8'], $pairs);
    }

    public function testGroupingArrayAccessIntOffsetWorks(): void
    {
        // Pozitif kontrol: gecerli int offset calisir (tip sikilastirma
        // gecerli kullanimi bozmadi).
        $g = Enumerable::wrap([5, 6])->groupBy(static fn(): int => 1)->toArray(true)[1];
        $this->assertSame(5, $g[0]);
        $this->assertSame(6, $g[1]);
        $this->assertTrue(isset($g[0]));
        $this->assertTrue(isset($g[1]));
    }

    public function testGroupingArrayAccessRejectsNonIntOffsets(): void
    {
        // ESKI probe E5/E6/E7: null / '0' / 0.5 offsetleri loose
        // karsilastirma (null < 2 → true) yuzunden YANLISH true donerdi.
        $g = Enumerable::wrap([5, 6])->groupBy(static fn(): int => 1)->toArray(true)[1];
        $this->assertFalse(isset($g[null]), 'null offset gecerli DEGIL');
        $this->assertFalse(isset($g['0']), 'string offset gecerli DEGIL');
        $this->assertFalse(isset($g[0.5]), 'float offset gecerli DEGIL');
        $this->assertFalse(isset($g[2]), 'aralik disi DEGIL');
        $this->assertFalse(isset($g[-1]), 'negatif DEGIL');
    }

    public function testGroupingArrayAccessOutOfRangeThrows(): void
    {
        $g = Enumerable::wrap([5])->groupBy(static fn(): int => 1)->toArray(true)[1];
        $this->expectException(ArgumentOutOfRangeException::class);
        $g[5];
    }

    public function testGroupingArrayAccessNonIntGetThrows(): void
    {
        // Tip sikilastirmasi: '0' artik tutarli sekilde aralik disi (ESKI'de
        // loose karsilastirmadan gecip elements['0']a ulasiyordu).
        $g = Enumerable::wrap([5])->groupBy(static fn(): int => 1)->toArray(true)[1];
        $this->expectException(ArgumentOutOfRangeException::class);
        $g['0'];
    }

    public function testGroupingArrayAccessIsReadOnly(): void
    {
        $g = Enumerable::wrap([5])->groupBy(static fn(): int => 1)->toArray(true)[1];
        $this->expectException(\Gek\Collections\Exceptions\NotSupportedException::class);
        $g[0] = 9;
    }

    public function testGroupingRichApiPreserved(): void
    {
        // Ana repo kazanimi: kopyanin dar modelinde OLMAYAN uyeler korundu.
        $g = Enumerable::wrap([1, 2, 3])->groupBy(static fn(): int => 1)->toArray(true)[1];
        $this->assertSame(2, $g->count(static fn(int $v): bool => $v > 1));
        $this->assertTrue($g->any(static fn(int $v): bool => $v === 2));
        $this->assertSame(1, $g->first());
        $this->assertSame(3, $g->last());
        // F.27-G6a (K1): firstOrNull kalkti -> firstOrDefault(null, ...).
        $this->assertNull($g->firstOrDefault(null, static fn(int $v): bool => $v > 99));
        $n = 0;
        $this->assertTrue($g->tryGetNonEnumeratedCount($n));
        $this->assertSame(3, $n);
    }

    public function testGroupingAsEnumerableChainable(): void
    {
        $out = Enumerable::wrap([1, 1, 2])
            ->groupBy(static fn(int $v): int => $v)
            ->toArray(true)[1]
            ->asEnumerable()
            ->select(static fn(int $v): int => $v * 3)
            ->toArray();
        $this->assertSame([3, 3], $out);
    }

    public function testGroupingDoubleConsumption(): void
    {
        $g = Enumerable::wrap([1, 2, 3])->groupBy(static fn(): int => 1)->toArray(true)[1];
        $this->assertSame([1, 2, 3], iterator_to_array($g, false));
        $this->assertSame([1, 2, 3], iterator_to_array($g, false), 'Grouping durum tasimaz');
    }

    #endregion Grouping sozlesmesi

    #region KC: Lookup paylasilan bos akis

    public function testLookupMissReturnsSharedEmptyStream(): void
    {
        // KC KARARI. ESKI: her yok-erisiminde YENI Enumerable::empty() →
        // kimlik false. YENI: paylasilan → kimlik true. Tek garanti BOŞ akis.
        $lk = Lookup::Create([1, 2], static fn($v) => $v);
        $miss = $lk['YOK'];
        $this->assertInstanceOf(Enumerable::class, $miss);
        $this->assertSame([], $miss->toArray());
        $this->assertSame($lk['YOK'], $lk['YOK'], 'paylasilan ornek (KC)');
    }

    public function testLookupSharedEmptyStreamIsImmutableInPractice(): void
    {
        // Paylasim GUVENLI: Enumerable durumsuz — zincir operatoru yeni nesne
        // uretir, paylasilan ornek degismez.
        $lk = Lookup::Create([1], static fn($v) => $v);
        $miss = $lk['YOK'];
        $miss->append(99)->concat([100])->select(static fn($v) => $v)->toArray();
        $this->assertSame([], $lk['YOK']->toArray(), 'paylasilan bos akis bozulmadi');
        $this->assertSame(0, $lk['YOK']->count());
    }

    public function testLookupHitReturnsGrouping(): void
    {
        // Pozitif kontrol: eslesen anahtar Grouping dondurur (bos akis degil).
        $lk = Lookup::Create([1, 1, 2], static fn($v) => $v);
        $this->assertInstanceOf(Grouping::class, $lk[1]);
        $this->assertCount(2, $lk[1]);
    }

    public function testLookupContainsAndCount(): void
    {
        $lk = Lookup::Create([1, 1, 2, 3, 3], static fn($v) => $v);
        $this->assertTrue($lk->contains(1));
        $this->assertTrue(isset($lk[3]));
        $this->assertFalse($lk->contains(99));
        $this->assertFalse(isset($lk[99]));
        $this->assertSame(3, $lk->count(), 'grup sayisi, eleman sayisi degil');
    }

    public function testLookupIterationIsInsertionOrderWithoutKeys(): void
    {
        $lk = Lookup::Create(['b', 'a', 'b', 'c'], static fn($v) => $v);
        $keys = [];
        foreach ($lk as $k => $g) {
            $keys[] = [$k, $g->getKey()];
        }
        $this->assertSame(
            [[0, 'b'], [1, 'a'], [2, 'c']],
            $keys,
            'ekleme sirasi + PHP sayac anahtari (grup anahtari degil)'
        );
    }

    public function testLookupOffsetSetThrows(): void
    {
        $lk = Lookup::Create([1], static fn($v) => $v);
        $this->expectException(\Gek\Collections\Exceptions\NotSupportedException::class);
        $lk[9] = 9;
    }

    public function testLookupCreateElementSelectorNullDal(): void
    {
        // Motor dalı: elementSelector null → öğenin kendisi eklenir (ESKI
        // `fn($i) => $i` sarmalayicisi kalkti).
        $lk = Lookup::Create([1, 2, 1], static fn($v) => $v % 2);
        $this->assertSame([1, 1], iterator_to_array($lk[1], false));
        $this->assertSame([2], iterator_to_array($lk[0], false));
    }

    public function testLookupCreateWithElementSelector(): void
    {
        $lk = Lookup::Create(
            [1, 2, 3],
            static fn($v) => $v % 2,
            static fn($v) => $v * 10
        );
        $this->assertSame([10, 30], iterator_to_array($lk[1], false));
        $this->assertSame([20], iterator_to_array($lk[0], false));
    }

    #endregion KC

    #region siralama/ek: insertion sirasi + EC birlestirme

    public function testGroupByInsertionOrderOfGroups(): void
    {
        $keys = array_keys(
            Enumerable::wrap(['b', 'a', 'b', 'c', 'a'])
                ->groupBy(static fn(string $v): string => $v)
                ->toArray(true)
        );
        $this->assertSame(['b', 'a', 'c'], $keys);
    }

    public function testGroupByInsertionOrderWithinGroup(): void
    {
        $groups = Enumerable::wrap(['x' => 1, 'y' => 2, 'z' => 1])
            ->groupBy(static fn(int $v): int => $v)
            ->toArray(true);
        $this->assertSame([1, 1], iterator_to_array($groups[1], false));
    }

    public function testGroupByMergesEquivalentKeysWithComparer(): void
    {
        $keys = array_keys(
            Enumerable::wrap(['a', 'A', 'b', 'B', 'a'])
                ->groupBy(static fn(string $v): string => $v, null, null, self::ci())
                ->toArray(true)
        );
        $this->assertSame(['a', 'b'], $keys);
    }

    public function testGroupByGroupKeyIsFirstMemberKey(): void
    {
        // EC ile birlesen grubun anahtari ILK uyenin anahtari olur.
        $keys = array_keys(
            Enumerable::wrap(['A', 'a'])
                ->groupBy(static fn(string $v): string => $v, null, null, self::ci())
                ->toArray(true)
        );
        $this->assertSame(['A'], $keys);
    }

    public function testGroupByEmptySource(): void
    {
        $this->assertSame([], Enumerable::wrap([])->groupBy(static fn($v) => $v)->toArray(true));
    }

    public function testLookupNullKeyIsOwnGroup(): void
    {
        // null anahtar ayri grup (Lookup null-hash kolu: hash 0). Zincir
        // seviyesinde `yield null =>` PHP 8.1+ deprecated oldugundan (ESKI
        // parite — probe A5 ayni uyariyi verirdi) sozlesme Lookup seviyesinde
        // kilitlenir; akis anahtari PHP'nin null→'' donusumune tabidir.
        $lk = Lookup::Create([1, null, 2, null], static fn($v) => $v);
        $this->assertSame(3, $lk->count(), 'null ayri grup: 1, null, 2');
        $this->assertTrue($lk->contains(null));
        $this->assertCount(2, $lk[null], 'null grubunda iki uyeler');
    }

    #endregion siralama/ek

    #region sozlesme kirilmasi olcumu (2.28 m1)

    public function testThreeParamKeySelectorNowThrows(): void
    {
        // Enumerable motor gocu sozlesmesi m1'in BEKLENDIGI sozlesme kirilmasi: ESKI'de PHP
        // fazla parametreyi yok sayardi; YENI motor 2-param cagirdigi icin
        // 3-param kullanici callable'i ArgumentCountError uretir.
        $this->expectException(\ArgumentCountError::class);
        Enumerable::wrap([1, 2])
            ->groupBy(static fn($v, $k, $p) => $v)
            ->toArray(true);
    }

    #endregion sozlesme kirilmasi olcumu

    #region zincir butunlugu

    public function testGroupByAfterWhereChain(): void
    {
        $result = Enumerable::range(1, 10)
            ->where(static fn(int $v): bool => $v > 3)
            ->groupBy(static fn(int $v): int => $v % 2)
            ->toArray(true);
        // Ilk-eleman 4 → grup 0 once gorulur (insertion sirasi: 0, 1).
        $this->assertSame([0, 1], array_keys($result));
        $this->assertSame([5, 7, 9], iterator_to_array($result[1], false));
    }

    public function testGroupByThenSelectOverGroups(): void
    {
        $out = Enumerable::wrap([1, 2, 3, 4, 5])
            ->groupBy(static fn(int $v): int => $v % 2)
            ->select(static fn(GroupingInterface $g): int => $g->count())
            ->toArray();
        $this->assertSame([3, 2], $out);
    }

    public function testGroupByReverseIsDirectionDependent(): void
    {
        // Yon-bagimli motor: reversed override YOK → reverse() tamponlar ve
        // gruplari tersler (ilk-gorunme sirasi tersine doner).
        $out = Enumerable::wrap(['b', 'a', 'c', 'b'])
            ->groupBy(static fn(string $v): string => $v)
            ->reverse()
            ->toArray(true);
        $this->assertSame(['c', 'a', 'b'], array_keys($out));
    }

    public function testGroupByToArrayWithoutKeysDropsGroupKeys(): void
    {
        // toArray(false) = deger listesi (Grouping nesneleri), anahtarlar duser.
        $out = Enumerable::wrap([1, 2])
            ->groupBy(static fn(int $v): int => $v)
            ->toArray();
        $this->assertCount(2, $out);
        $this->assertContainsOnlyInstancesOf(GroupingInterface::class, $out);
        $this->assertArrayHasKey(0, $out);
        $this->assertArrayHasKey(1, $out);
    }

    #endregion zincir butunlugu
}
