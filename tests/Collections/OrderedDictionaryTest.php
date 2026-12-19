<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\ReferenceEqualityComparer;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\StringEqualityComparer;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * F.21-7a fixture: TUM anahtarlar TEK hash uretir (zincir yolu) —
 * ADLANDIRILMIS sinif, serilestirilebilir (anonim sinif serialize edilemez;
 * F.21-6a dersi). Eşitlik `===`.
 */
final class F21OdWeakHashComparer extends EqualityComparer
{
    #[\Override]
    public function equalsObjects(mixed $x, mixed $y): bool
    {
        return $x === $y;
    }

    #[\Override]
    public function getHashCodeObject(mixed $obj): int
    {
        return 7;
    }

    #[\Override]
    public function __invoke(mixed $x, mixed $y): bool
    {
        return $this->equalsObjects($x, $y);
    }

    #[\Override]
    public function equals(mixed $other): bool
    {
        return $other instanceof EqualityComparerInterface && static::class === get_class($other);
    }
}

/**
 * F.14 (2026-10-14) — `OrderedDictionary<TKey,TValue>` (hash index + slot
 * SoA motoru; K-1..K-10 kullanici kararlari; faz:
 * `phases/F.14-ordered-dictionary.md`).
 *
 * EKLEME SIRASI sozlesmesi: testler TAM SIRAYI `assertSame` ile dogrular
 * (`assertEqualsCanonicalizing` KULLANILMAZ — ekleme sirasi = ozu).
 *
 * K-8 geregi ordinal ailesi (getByIndex/removeAt/insertAt/indexOf) YOK;
 * SetInterface (unionWith/...) YOK (Dictionary ailesi).
 */
final class OrderedDictionaryTest extends TestCase
{
    /**
     * Test amacli ZAYIF-HASH comparer: TUM anahtarlar ayni hash → her
     * ekleme cakisma zincirine duser (collision + settleChain + sira
     * dogrulamasi). Eşitlik `===` (Default gibi). K-2 kurali: ctor'a
     * callable SIZMAZ — anonim EqualityComparerInterface tur.
     */
    private static function weakHashComparer(): EqualityComparerInterface
    {
        return new class implements EqualityComparerInterface {
            #[\Override]
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }

            #[\Override]
            public function getHashCodeObject(mixed $obj): int
            {
                return 0;
            }

            #[\Override]
            public function equals(mixed $other): bool
            {
                return $other instanceof self;
            }

            #[\Override]
            public function getHashCode(): int
            {
                return 0;
            }

            #[\Override]
            public function __invoke(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }
        };
    }

    #region ctor / default comparer

    public function testConstructEmptyAndDefaultComparer(): void
    {
        $d = new OrderedDictionary();
        $this->assertSame(0, $d->count());
        // default = EqualityComparer::Default() (K-2 / hash ailesi)
        $this->assertInstanceOf(EqualityComparerInterface::class, $d->getComparer());
        $this->assertTrue($d->getComparer()->equalsObjects(1, 1));
        $this->assertFalse($d->getComparer()->equalsObjects(1, '1'), 'K-2: === (strict)');
    }

    public function testConstructPreservesInsertionOrder(): void
    {
        // EKLEME SIRASI: girdi sirasi aynen korunur (sort YOK)
        $d = new OrderedDictionary(['c' => 3, 'a' => 1, 'b' => 2]);
        $this->assertSame(3, $d->count());
        $this->assertSame(['c', 'a', 'b'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([3, 1, 2], iterator_to_array($d->getValues(), false));
    }

    public function testConstructFromGenerator(): void
    {
        $gen = (static function (): iterable {
            yield 'z' => 26;
            yield 'm' => 13;
            yield 'a' => 1;
        })();
        $d = new OrderedDictionary($gen);
        $this->assertSame(['z', 'm', 'a'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([26, 13, 1], iterator_to_array($d->getValues(), false));
    }

    public function testConstructDuplicateKeyThrows(): void
    {
        // PHP array literal duplicate anahtari kendisi colusturur (son kazanir);
        // gercek duplicate'i generator ile veriyoruz (F.12b hata defteri).
        $gen = (static function (): iterable {
            yield 'a' => 1;
            yield 'b' => 2;
            yield 'a' => 3;
        })();
        $this->expectException(InvalidArgumentException::class);
        new OrderedDictionary($gen);
    }

    public function testConstructNullKeyThrows(): void
    {
        // PHP array anahtari null -> "" olur; generator ile gercek null verilir
        $gen = (static function (): iterable {
            yield null => 1;
        })();
        $this->expectException(InvalidArgumentException::class);
        new OrderedDictionary($gen);
    }

    public function testConstructFromSelfCowFastPath(): void
    {
        // self + ayni comparer → COW hizli yol; sira birebir korunur
        $orig = new OrderedDictionary(['x' => 1, 'y' => 2, 'z' => 3]);
        $copy = new OrderedDictionary($orig);
        $this->assertSame(['x', 'y', 'z'], iterator_to_array($copy->getKeys(), false));
        $this->assertSame([1, 2, 3], iterator_to_array($copy->getValues(), false));
        // bagimsizlik (COW): kopyaya yazma orijinali bozmaz
        $copy['w'] = 9;
        $this->assertSame(3, $orig->count());
        $this->assertSame(4, $copy->count());
    }

    public function testConstructWithCustomComparer(): void
    {
        // zayif-hash comparer ile zincir yolu ctor'da da calisir
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3], self::weakHashComparer());
        $this->assertSame(['a', 'b', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertSame(3, $d->count());
        $this->assertTrue($d->containsKey('b'));
    }

    #endregion ctor / default comparer

    #region addKeyValue / tryAddKeyValue (D2 / K-7)

    public function testAddKeyValueKeepsInsertionOrder(): void
    {
        $d = new OrderedDictionary();
        $d->addKeyValue('m', 13);
        $d->addKeyValue('a', 1);
        $d->addKeyValue('z', 26);
        $d->addKeyValue('g', 7);
        // EKLEME sirasi (sort degil)
        $this->assertSame(['m', 'a', 'z', 'g'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([13, 1, 26, 7], iterator_to_array($d->getValues(), false));
    }

    public function testAddKeyValueDuplicateThrows(): void
    {
        $d = new OrderedDictionary(['a' => 1]);
        $this->expectException(InvalidArgumentException::class);
        $d->addKeyValue('a', 2);
    }

    public function testAddKeyValueNullKeyThrows(): void
    {
        $d = new OrderedDictionary();
        $this->expectException(InvalidArgumentException::class);
        $d->addKeyValue(null, 1);
    }

    public function testTryAddKeyValue(): void
    {
        $d = new OrderedDictionary(['a' => 1]);
        $this->assertTrue($d->tryAddKeyValue('b', 2), 'yeni anahtar -> true');
        $this->assertFalse($d->tryAddKeyValue('a', 99), 'mevcut anahtar -> false');
        $this->assertFalse($d->tryAddKeyValue(null, 5), 'null anahtar -> false (atmaz)');
        $this->assertSame(2, $d->count());
        $this->assertSame(1, $d['a'], 'mevcut deger degismedi');
    }

    #endregion addKeyValue / tryAddKeyValue (D2 / K-7)

    #region offsetSet / offsetGet / offsetExists / offsetUnset (K-4)

    public function testOffsetSetOverwriteKeepsPositionAndCount(): void
    {
        // K-4: overwrite → konum KORUNUR (sona TASINMAZ), count sabit
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $d['b'] = 99; // overwrite
        $this->assertSame(3, $d->count());
        $this->assertSame(['a', 'b', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 99, 3], iterator_to_array($d->getValues(), false));
    }

    public function testOffsetSetNewKeyAppendsToEnd(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'c' => 3]);
        $d['b'] = 2; // yeni anahtar → SONA eklenir (insertion order)
        $this->assertSame(['a', 'c', 'b'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 3, 2], iterator_to_array($d->getValues(), false));
    }

    public function testOffsetSetNullKeyThrows(): void
    {
        $d = new OrderedDictionary();
        $this->expectException(InvalidArgumentException::class);
        $d[null] = 1;
    }

    public function testOffsetGetPresentAbsentNull(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2]);
        $this->assertSame(1, $d['a']);
        $this->assertNull($d['zz'], 'yoksa null (atmaz)');
        $this->assertNull($d[null], 'null offset -> null (atmaz)');
    }

    public function testOffsetExists(): void
    {
        $d = new OrderedDictionary(['a' => 1]);
        $this->assertTrue(isset($d['a']));
        $this->assertFalse(isset($d['b']));
        $this->assertFalse(isset($d[null]), 'null -> false (atmaz)');
    }

    public function testOffsetUnset(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        unset($d['b']);
        $this->assertSame(['a', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 3], iterator_to_array($d->getValues(), false));
        unset($d['yok']); // yoksa sessiz (removeByKey false)
        $this->assertSame(2, $d->count());
    }

    public function testOffsetUnsetNullThrows(): void
    {
        // K-3: offsetUnset → removeByKey paritesi → null'da ATAR
        $d = new OrderedDictionary(['a' => 1]);
        $this->expectException(InvalidArgumentException::class);
        unset($d[null]);
    }

    #endregion offsetSet / offsetGet / offsetExists / offsetUnset (K-4)

    #region containsKey / removeByKey / contains / remove (K-3)

    public function testContainsKey(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2]);
        $this->assertTrue($d->containsKey('a'));
        $this->assertTrue($d->containsKey('b'));
        $this->assertFalse($d->containsKey('c'));
        $this->assertFalse($d->containsKey(null), 'null -> false (atmaz)');
    }

    public function testRemoveByKey(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertTrue($d->removeByKey('b'));
        $this->assertFalse($d->removeByKey('b'), 'ikinci kez -> false');
        $this->assertFalse($d->removeByKey('yok'));
        $this->assertSame(['a', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 3], iterator_to_array($d->getValues(), false));
    }

    public function testRemoveByKeyNullThrows(): void
    {
        $d = new OrderedDictionary();
        $this->expectException(InvalidArgumentException::class);
        $d->removeByKey(null);
    }

    /**
     * Madde 2.5 (X semantigi — Dictionary paritesi): contains/remove
     * yalnizca KeyValuePair kabul eder ve TAM CIFt (anahtar + deger)
     * uzerinden calisir. Anahtar sorgusu containsKey/removeByKey'in isi.
     */
    public function testContainsAndRemoveRequireKeyValuePair(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2]);

        // contains: tam cift eslesir.
        $this->assertTrue($d->contains(new KeyValuePair('a', 1)));
        // anahtar var, deger farkli -> cift YOK.
        $this->assertFalse($d->contains(new KeyValuePair('a', 999)));
        // anahtar yok -> cift YOK.
        $this->assertFalse($d->contains(new KeyValuePair('z', 1)));

        // remove: yanlis deger -> hicbir sey silinmez.
        $this->assertFalse($d->remove(new KeyValuePair('a', 999)));
        $this->assertTrue($d->containsKey('a'));
        // tam cift -> silinir.
        $this->assertTrue($d->remove(new KeyValuePair('a', 1)));
        $this->assertFalse($d->containsKey('a'));
        $this->assertSame(1, $d->count());

        // KVP-disi girdi reddedilir.
        $this->expectException(InvalidArgumentException::class);
        $d->contains('b');
    }

    public function testRemoveMiddlePreservesOrder(): void
    {
        // Ortadan silme → kalanlarin ekleme sirasi BOZULMAZ (slot gap)
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4]);
        $d->removeByKey('b');
        $this->assertSame(['a', 'c', 'd'], iterator_to_array($d->getKeys(), false));
        // re-add → SONA eklenir (eski konumuna donmez)
        $d->addKeyValue('b', 22);
        $this->assertSame(['a', 'c', 'd', 'b'], iterator_to_array($d->getKeys(), false));
    }

    #endregion containsKey / removeByKey / contains / remove (K-3)

    #region tryGetValue / removeByKeyAndOutValue / containsValue (Dictionary paritesi)

    public function testTryGetValue(): void
    {
        $d = new OrderedDictionary(['a' => 10, 'b' => 20]);
        $this->assertTrue($d->tryGetValue('b', $v));
        $this->assertSame(20, $v);
        $this->assertFalse($d->tryGetValue('yok', $v2));
        $this->assertNull($v2);
        $this->assertFalse($d->tryGetValue(null, $v3), 'null -> false (atmaz)');
    }

    public function testRemoveAndOutValue(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertTrue($d->removeByKeyAndOutValue('b', $out));
        $this->assertSame(2, $out);
        $this->assertSame(2, $d->count());
        $this->assertFalse($d->removeByKeyAndOutValue('yok', $out2));
        $this->assertNull($out2);
    }

    public function testRemoveAndOutValueNullThrows(): void
    {
        $d = new OrderedDictionary();
        $this->expectException(InvalidArgumentException::class);
        $d->removeByKeyAndOutValue(null, $x);
    }

    public function testContainsValue(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertTrue($d->containsValue(2));
        $this->assertFalse($d->containsValue(99));
    }

    #endregion tryGetValue / removeByKeyAndOutValue / containsValue (Dictionary paritesi)

    #region add / addRange / clear / count

    public function testAddKvpAndNonKvpThrows(): void
    {
        $d = new OrderedDictionary();
        $d->add(new KeyValuePair('b', 2));
        $d->add(new KeyValuePair('a', 1));
        $this->assertSame(['b', 'a'], iterator_to_array($d->getKeys(), false));
        $this->expectException(InvalidArgumentException::class);
        $d->add('dizi-disi');
    }

    public function testAddRange(): void
    {
        $d = new OrderedDictionary(['m' => 1]);
        $d->addRange(['a' => 2, 'z' => 3]);
        $this->assertSame(['m', 'a', 'z'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 2, 3], iterator_to_array($d->getValues(), false));
    }

    public function testClear(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2]);
        $d->clear();
        $this->assertSame(0, $d->count());
        $d->addKeyValue('x', 9); // clear sonrasi yeniden kullanilabilir
        $this->assertSame(['x'], iterator_to_array($d->getKeys(), false));
    }

    #endregion add / addRange / clear / count

    #region getKeys / getValues (K-6: cache yok) / toArray / toList

    public function testGetKeysNoCacheFreshObject(): void
    {
        // K-6: her cagrida taze Enumerable (farkli nesne kimligi)
        $d = new OrderedDictionary(['a' => 1, 'b' => 2]);
        $k1 = $d->getKeys();
        $k2 = $d->getKeys();
        $this->assertNotSame($k1, $k2, 'cache yok: taze nesne');
        $this->assertInstanceOf(EnumerableInterface::class, $k1);
    }

    public function testGetKeysValuesInsertionOrder(): void
    {
        $d = new OrderedDictionary([3 => 'c', 1 => 'a', 2 => 'b']);
        $this->assertSame([3, 1, 2], iterator_to_array($d->getKeys(), false));
        $this->assertSame(['c', 'a', 'b'], iterator_to_array($d->getValues(), false));
    }

    public function testToArrayPairListSemanticsInsertionOrder(): void
    {
        // F.20d-2a: toArray duz [$key, $value] ikilileri dondurur (KVP degil);
        // sira = EKLEME SIRASI.
        $d = new OrderedDictionary(['c' => 3, 'a' => 1, 'b' => 2]);
        $arr = $d->toArray();
        $this->assertSame([['c', 3], ['a', 1], ['b', 2]], $arr);
    }

    public function testToListKvpInsertionOrder(): void
    {
        $d = new OrderedDictionary(['b' => 2, 'a' => 1]);
        $list = $d->toList();
        $this->assertSame(2, $list->count());
        $arr = $list->toArray();
        $this->assertInstanceOf(KeyValuePair::class, $arr[0]);
        $this->assertSame('b', $arr[0]->getKey());
        $this->assertSame('a', $arr[1]->getKey());
    }

    #endregion getKeys / getValues (K-6) / toArray / toList

    #region asEnumerable

    public function testAsEnumerable(): void
    {
        $d = new OrderedDictionary(['c' => 3, 'a' => 1, 'b' => 2]);
        $this->assertInstanceOf(AsEnumerableInterface::class, $d);
        $this->assertNotInstanceOf(EnumerableInterface::class, $d);
        $en = $d->asEnumerable();
        $this->assertInstanceOf(EnumerableInterface::class, $en);
        $this->assertInstanceOf(Enumerable::class, $en);
        // degerler uzerinde akis; degerler EKLEME sirasiyla [3,1,2]
        $this->assertSame(6, $en->sum());
        $this->assertSame(3, $en->first());
        $this->assertSame(2, $en->last());
    }

    #endregion asEnumerable

    #region iterator (madde 4.10: SNAPSHOT semantigi)

    public function testIteratorYieldsInsertionOrderWithRealKeys(): void
    {
        // Normal mod: key = GERCEK anahtar (Dictionary paritesi)
        $d = new OrderedDictionary(['c' => 3, 'a' => 1, 'b' => 2]);
        $keys = [];
        $values = [];
        foreach ($d as $k => $v) {
            $keys[] = $k;
            $values[] = $v;
        }
        $this->assertSame(['c', 'a', 'b'], $keys);
        $this->assertSame([3, 1, 2], $values);
    }

    public function testIteratorLiveAddInvisibleToIteration(): void
    {
        // Madde 4.10: SNAPSHOT — iterasyon basladigi andaki görüntüyü gezer;
        // sirasindaki addKeyValue iterasyona YANSIMAZ (PHP native array semantigi).
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $seen = [];
        foreach ($d as $k => $v) {
            $seen[$k] = $v;
            if ($k === 'b') {
                $d->addKeyValue('z', 99);
            }
        }
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $seen, 'z gorulmez (snapshot)');
        $this->assertSame(4, $d->count(), 'canli sozluk ekleme tasiyor');
    }

    public function testIteratorLiveRemoveInvisibleToIteration(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $seen = [];
        foreach ($d as $k => $v) {
            $seen[$k] = $v;
            if ($k === 'b') {
                $d->removeByKey('a');
            }
        }
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $seen, 'silinen a snapshot ta gorulmeye devam eder');
        $this->assertSame(['b' => 2, 'c' => 3], iterator_to_array($d), 'canli sozlukten silindi');
    }

    public function testIteratorClearDuringWalkCompletesSnapshot(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2]);
        $seen = [];
        foreach ($d as $k => $v) {
            $seen[$k] = $v;
            $d->clear();
        }
        $this->assertSame(['a' => 1, 'b' => 2], $seen, 'clear snapshot gezintisini bitirmez');
        $this->assertSame(0, $d->count(), 'canli sozluk bosaldi');
    }

    public function testIteratorOverwriteDuringWalk(): void
    {
        // Madde 4.10: snapshot zaten deger degisiminden etkilenmez — $v hep
        // rewind anindaki eski deger; yazim canli koleksiyona gider.
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $seen = [];
        foreach ($d as $k => $v) {
            $d[$k] = $v * 10; // overwrite
            $seen[] = $k;
        }
        $this->assertSame(['a', 'b', 'c'], $seen);
        $this->assertSame([10, 20, 30], iterator_to_array($d->getValues(), false));
    }

    public function testIteratorNestedForeachIndependent(): void
    {
        // Anahtar anlik goruntusu (K-5) → iki bagimsiz iterator (nested foreach)
        // PHP internal pointer'i kirmaz (F.13 K-3 kaniti).
        $d = new OrderedDictionary(['a' => 1, 'b' => 2]);
        $pairs = [];
        foreach ($d as $k1 => $v1) {
            foreach ($d as $k2 => $v2) {
                $pairs[] = $k1 . $k2;
            }
        }
        $this->assertSame(['aa', 'ab', 'ba', 'bb'], $pairs);
    }

    public function testGetKeysValuesKeySemanticsParity(): void
    {
        // F.21-7b: eski OnlyKeys/OnlyValues modlarinin anahtar semantigi
        // getKeys()/getValues() generatorlarinda korunur — key = generator'in
        // kendi 0..n-1 sayaci, current = gercek anahtar / deger.
        $d = new OrderedDictionary(['x' => 10, 'y' => 20]);
        $k = [];
        foreach ($d->getKeys() as $idx => $cur) {
            $k[] = [$idx, $cur]; // getKeys: key=indeks, current=anahtar
        }
        $this->assertSame([[0, 'x'], [1, 'y']], $k);
        $v = [];
        foreach ($d->getValues() as $idx => $cur) {
            $v[] = [$idx, $cur]; // getValues: key=indeks, current=deger
        }
        $this->assertSame([[0, 10], [1, 20]], $v);
    }

    public function testGetIteratorFreshGeneratorAndEnumerableCountChannel(): void
    {
        // F.21-7b (madde 4.12 Faz C): getIterator() her cagrida taze generator;
        // ard arda iki tam tur ayni sirayi verir (eski sinif-iterator rewind
        // edilebilirdi, generator taze uretilir — davranis paritesi).
        $d = new OrderedDictionary(['a' => 1, 'b' => 2]);
        $it = $d->getIterator();
        $this->assertInstanceOf(\Traversable::class, $it);
        $this->assertInstanceOf(\Generator::class, $it);
        $this->assertSame(['a' => 1, 'b' => 2], iterator_to_array($d->getIterator()));
        $this->assertSame(['a' => 1, 'b' => 2], iterator_to_array($d->getIterator()), '2. tur taze');
        // Sayim O(1) kanali: asEnumerable artik koleksiyonu sarar → koleksiyon
        // Countable kapisi (generator Countable DEGIL; sayim koleksiyondan gelir).
        $en = $d->asEnumerable();
        $c = 0;
        $this->assertTrue($en->tryGetNonEnumeratedCount($c), 'sayim O(1) kanali acik');
        $this->assertSame(2, $c);
    }

    public function testAsEnumerableDoubleConsumption(): void
    {
        // F.21-7b (madde 4.12 kalbi): ayni Enumerable ile count()+toArray()
        // ve ard arda iki terminal tuketim — fabrika her terminalde taze zincir
        // ceker (eski halde getIterator() SONUCU sabitlenirdi; generator govdeyle
        // 2. tuketim 'already closed generator' olurdu).
        $d = new OrderedDictionary(['c' => 3, 'a' => 1, 'b' => 2]);
        $en = $d->asEnumerable();
        $this->assertSame(3, $en->count());
        $this->assertSame([3, 1, 2], $en->toArray());
        $this->assertSame([3, 1, 2], $en->toArray(), '2. toArray taze');
        $this->assertSame(6, $en->sum(), '3. terminal taze');
    }

    public function testIteratorClassRemoved(): void
    {
        // F.21-7b yuzey kilidi: OrderedDictionaryIterator sinifi KALKTI
        // (Faz C uretici govde koleksiyonda; sahte-OuterIterator/Countable
        // yuzeyleri de sinifla birlikte gitti).
        $this->assertFalse(
            class_exists('Gek\Collections\Iterators\OrderedDictionaryIterator'),
            'OrderedDictionaryIterator sinifi kaldirilmali (Faz C)'
        );
    }

    #endregion iterator (SNAPSHOT)

    #region removeWhere (K-8 tek eklenti)

    public function testRemoveWhereByValue(): void
    {
        $d = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4]);
        $removed = $d->removeWhere(static fn(string $k, int $v): bool => $v % 2 === 0);
        $this->assertSame(2, $removed);
        $this->assertSame(['a', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 3], iterator_to_array($d->getValues(), false));
    }

    public function testRemoveWhereByKey(): void
    {
        $d = new OrderedDictionary(['apple' => 1, 'avocado' => 2, 'banana' => 3]);
        $removed = $d->removeWhere(static fn(string $k, int $v): bool => str_starts_with($k, 'a'));
        $this->assertSame(2, $removed);
        $this->assertSame(['banana'], iterator_to_array($d->getKeys(), false));
    }

    public function testRemoveWhereNoMatchKeepsVersion(): void
    {
        // hicbir sey silinmezse version ARTMAZ → iterator kirilmaz
        $d = new OrderedDictionary(['a' => 1, 'b' => 2]);
        $removed = $d->removeWhere(static fn(string $k, int $v): bool => false);
        $this->assertSame(0, $removed);
        $seen = [];
        foreach ($d as $k => $v) { // removeWhere sonrasi henuz iterator yok; guvenli
            $seen[] = $k;
        }
        $this->assertSame(['a', 'b'], $seen);
    }

    #endregion removeWhere (K-8)

    #region __clone bagimsizligi

    public function testCloneIndependence(): void
    {
        $orig = new OrderedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $clone = clone $orig;

        $clone->addKeyValue('d', 4);
        $this->assertSame(3, $orig->count(), 'orijinal etkilenmedi');
        $this->assertSame(4, $clone->count());

        $clone->removeByKey('a');
        $this->assertSame(['a', 'b', 'c'], iterator_to_array($orig->getKeys(), false));
        $this->assertSame(['b', 'c', 'd'], iterator_to_array($clone->getKeys(), false));

        // deger degisimi de bagimsiz (COW)
        $clone['b'] = 999;
        $this->assertSame(2, $orig['b']);
        $this->assertSame(999, $clone['b']);
    }

    /**
     * Madde 11 kilidi (F.24): PHP varsayilani dogru klon semantigini bedavaya
     * verir — bu tipte __clone bildirimi OLMAMALI. (LinkedList istisnasi
     * dongusel halka grafigi yuzundedir; burada array motoru COW ile bagimsiz.)
     */
    public function testNoCloneMethodDefined(): void
    {
        $this->assertFalse(
            (new \ReflectionClass(OrderedDictionary::class))->hasMethod('__clone'),
            'OrderedDictionary: COW ile zaten bagimsiz; __clone gereksiz (madde 11).'
        );
    }

    #endregion __clone bagimsizligi

    #region esitlik semantigi (K-2: hash ailesi, ===) — SortedDictionary'den FARK

    public function testStrictEqualityDistinctKeys(): void
    {
        // K-2: esitlik = equalsObjects → ===. 1 int / 1.0 float / "1" string /
        // true AYRI anahtarlardir (SortedDictionary'de AYNI anahtardi — fark).
        $d = new OrderedDictionary();
        $d->addKeyValue(1, 'int');
        $d->addKeyValue(1.0, 'float');
        $d->addKeyValue('1', 'string');
        $d->addKeyValue(true, 'bool');
        $this->assertSame(4, $d->count(), '=== → dordü de farkli anahtar');
        $this->assertSame('int', $d[1]);
        $this->assertSame('float', $d[1.0]);
        $this->assertSame('string', $d['1']);
        $this->assertSame('bool', $d[true]);
    }

    public function testStrictEqualitySameKey(): void
    {
        // Ayni deger + ayni tip → ayni anahtar (duplicate)
        $d = new OrderedDictionary();
        $d->addKeyValue('a', 1);
        $this->assertTrue($d->containsKey('a'));
        $this->assertFalse($d->tryAddKeyValue('a', 2), 'ayni anahtar → duplicate');
        $this->assertSame(1, $d->count());
    }

    public function testDefaultEqualityComparerInstance(): void
    {
        // getComparer default → EqualityComparer::Default() (hash ailesi)
        $d = new OrderedDictionary();
        $this->assertInstanceOf(ReferenceEqualityComparer::class, $d->getComparer());
    }

    #endregion esitlik semantigi (K-2)

    #region cakisma zinciri (zayif-hash) + settleChain + sira

    public function testWeakHashCollisionChainOrderAndLookup(): void
    {
        // TUM anahtarlar ayni hash → zincir yolu; sira EKLEME sirasi olmali.
        $d = new OrderedDictionary(null, self::weakHashComparer());
        $d->addKeyValue('a', 1);
        $d->addKeyValue('b', 2);
        $d->addKeyValue('c', 3);
        $this->assertSame(['a', 'b', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertTrue($d->containsKey('b'));
        $this->assertSame(2, $d['b']);
        // duplicate zincirde de ATAR
        $this->expectException(InvalidArgumentException::class);
        $d->addKeyValue('b', 99);
    }

    public function testWeakHashRemoveMiddleSettleChain(): void
    {
        // zincirden ortadan silme → settleChain; kalanlarin sirasi korunur.
        $d = new OrderedDictionary(null, self::weakHashComparer());
        $d->addKeyValue('a', 1);
        $d->addKeyValue('b', 2);
        $d->addKeyValue('c', 3);
        $this->assertTrue($d->removeByKey('b'));
        $this->assertSame(['a', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertFalse($d->containsKey('b'));
        $this->assertTrue($d->containsKey('a'));
        $this->assertTrue($d->containsKey('c'));
        // zincir 2 → 1'e dustu (settleChain hizli yol); lookup hala calisir
        $this->assertSame(3, $d['c']);
        $this->assertTrue($d->removeByKey('a'));
        $this->assertSame(['c'], iterator_to_array($d->getKeys(), false));
        $this->assertTrue($d->removeByKey('c'));
        $this->assertSame(0, $d->count());
    }

    public function testWeakHashOverwriteInChain(): void
    {
        // zincir yolunda overwrite (K-4): deger guncellenir, sira sabit.
        $d = new OrderedDictionary(null, self::weakHashComparer());
        $d->addKeyValue('a', 1);
        $d->addKeyValue('b', 2);
        $d['a'] = 100; // zincirde overwrite
        $this->assertSame(['a', 'b'], iterator_to_array($d->getKeys(), false));
        $this->assertSame(100, $d['a']);
        $this->assertSame(2, $d->count());
    }

    #endregion cakisma zinciri (zayif-hash)

    #region object anahtar (varlik sebebi) — foreach limiti yok, getKeys/toArray

    public function testObjectKeysIdentity(): void
    {
        $k1 = new \stdClass();
        $k1->id = 1;
        $k2 = new \stdClass();
        $k2->id = 2;
        $d = new OrderedDictionary();
        $d->addKeyValue($k1, 'bir');
        $d->addKeyValue($k2, 'iki');
        $this->assertSame(2, $d->count());
        $this->assertTrue($d->containsKey($k1));
        $this->assertTrue($d->tryGetValue($k2, $v));
        $this->assertSame('iki', $v);
        // object anahtar icin getKeys/toArray (foreach anahtar slotu object tasimaz)
        $keys = iterator_to_array($d->getKeys(), false);
        $this->assertCount(2, $keys);
        $this->assertContains($k1, $keys);
    }

    #endregion object anahtar

    #region arayuz sozlesmesi

    public function testImplementsInterfaces(): void
    {
        $d = new OrderedDictionary();
        $this->assertInstanceOf(DictionaryInterface::class, $d);
        $this->assertInstanceOf(\ArrayAccess::class, $d);
        $this->assertInstanceOf(\IteratorAggregate::class, $d);
        $this->assertInstanceOf(\Countable::class, $d);
        $this->assertInstanceOf(AsEnumerableInterface::class, $d);
        // F.21-7a: JsonSerializable (madde 3.3/4.1)
        $this->assertInstanceOf(\JsonSerializable::class, $d);
    }

    #endregion arayuz sozlesmesi

    #region F.21-7a: madde 2.12 null-temsil + object anahtar (madde 56 dersi)

    public function testComparerNullRepresentationInternally(): void
    {
        // Madde 2.12 (HashSet c0eb345 / OrderedSet 15ed1a8 emsali): default
        // ctor karsilastiriciyi SAKLAMAZ — null = default tek kaynak;
        // getComparer() okuma noktasinda cozer (daima non-null).
        $d = new OrderedDictionary();
        $ref = new \ReflectionProperty(OrderedDictionary::class, '_comparer');
        $this->assertNull($ref->getValue($d), 'default ctor comparer saklamaz (2.12)');
        $this->assertInstanceOf(EqualityComparerInterface::class, $d->getComparer());
        $this->assertSame(EqualityComparer::Default(), $d->getComparer(), 'okuma noktasi default cozer');

        $custom = StringEqualityComparer::ordinalIgnoreCase();
        $t = new OrderedDictionary(null, $custom);
        $this->assertSame($custom, $ref->getValue($t), 'ozel comparer saklanir');
    }

    public function testObjectKeysFullChannelWeakHash(): void
    {
        // Madde 56 dersi (hash motorlarina object anahtar tam kanali ZORUNLU):
        // sentinel tespiti `instanceof ChainSentinel` savunma derinligi —
        // zayif hash ile ZINCIR yolunda object anahtarlar.
        $k1 = new \stdClass();
        $k2 = new \stdClass();
        $k3 = new \stdClass();
        $d = new OrderedDictionary(null, new F21OdWeakHashComparer());
        $d->addKeyValue($k1, 'bir');
        $d->addKeyValue($k2, 'iki');
        $d->addKeyValue($k3, 'uc');
        $this->assertSame(3, $d->count());
        $this->assertTrue($d->containsKey($k2), 'zincirde lookup');
        $this->assertTrue($d->tryGetValue($k3, $v));
        $this->assertSame('uc', $v);
        $this->assertTrue($d->removeByKey($k2));
        $this->assertFalse($d->containsKey($k2));
        $this->assertTrue($d->containsKey($k1), 'settleChain sonrasi kalanlar');
        $this->assertTrue($d->containsKey($k3));
        // farkli kimlik AYRI anahtar (===)
        $this->assertTrue($d->tryAddKeyValue(new \stdClass(), 'yeni'));
        $this->assertFalse($d->tryAddKeyValue($k1, 'dup'));
        // 3 ekleme - 1 remove + 1 yeni = 3 (mevcut: k1, k3, yeni)
        $this->assertSame(3, $d->count());
    }

    #endregion F.21-7a: 2.12 + object anahtar

    #region F.21-7a: serialize sozlesmesi (madde 3.2/3.4/3.6/3.8/3.9)

    public function testSerializePayloadShapeAndVersion(): void
    {
        $d = new OrderedDictionary(['b' => 2, 'a' => 1, 'c' => 3]);
        $payload = (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__serialize')
            ->invoke($d);
        $this->assertSame(1, $payload['v'], 'v etiketi (3.6)');
        $this->assertSame([['b', 2], ['a', 1], ['c', 3]], $payload['d'], 'd = ekleme sirali pair listesi (4.11)');
        $this->assertArrayNotHasKey('c', $payload, 'default comparer yazilmaz (3.9)');
        // 3.4: hash haritalari + slot/sayac durumu payload'a GIRMEZ.
        // F.33 REVİZYONU: alan-adi aramalari DECISIONS 4.5 rename'i
        // (slotKeys/slotValues/index/chains/nextSlot/count) sonrasi
        // ZAYIFLARDI - cikti yeni adi tassa da gecerdi. Payload anahtar
        // seti BIREBIR sabitlendi + bes rename goren alan adi ve comparer
        // (alt-dize olarak eski '_comparer'i da kapsar) donguyle kilitlendi.
        $this->assertSame(['v', 'd'], array_keys($payload), 'payload anahtar seti (3.4)');
        $raw = serialize($d);
        foreach (['slotKeys', 'slotValues', 'index', 'chains', 'nextSlot', 'count', 'comparer'] as $leak) {
            $this->assertStringNotContainsString($leak, $raw, "ic alan adi sizdi: {$leak}");
        }
    }

    public function testSerializeRoundTripKeepsOrderAndRebuildsHashes(): void
    {
        $d = new OrderedDictionary(['x' => 1, 'y' => 2, 'z' => 3]);
        $d->removeByKey('y');
        $d->addKeyValue('y', 22); // re-add → sona
        $rt = unserialize(serialize($d));
        $this->assertSame(['x', 'z', 'y'], array_column($rt->toArray(), 0), 'ekleme sirasi birebir');
        $this->assertSame([['x', 1], ['z', 3], ['y', 22]], $rt->toArray());
        $this->assertSame(3, $rt->count());
        $this->assertTrue($rt->containsKey('y'));
        $this->assertFalse($rt->tryAddKeyValue('x', 99), 'benzersizlik yeniden kuruldu');
    }

    public function testSerializeRoundTripWeakHashChain(): void
    {
        // Zayif hash: zincir yolu serialize → unserialize'da yeniden uretilir
        $d = new OrderedDictionary(null, new F21OdWeakHashComparer());
        $d->addKeyValue('p', 1);
        $d->addKeyValue('q', 2);
        $d->addKeyValue('r', 3);
        $rt = unserialize(serialize($d));
        $this->assertSame(['p', 'q', 'r'], array_column($rt->toArray(), 0));
        $this->assertTrue($rt->containsKey('q'));
        $this->assertTrue($rt->removeByKey('q'));
        $this->assertSame(['p', 'r'], array_column($rt->toArray(), 0), 'zincir yeniden kuruldu');
    }

    public function testSerializeCustomComparerEmbeddedAsObject(): void
    {
        // Madde 3.9: ozel comparer NESNE olarak gomulur (sinif adi string
        // DEGIL — HashSet Z-4 guvenlik dersi); round-trip semantigi korur.
        $d = new OrderedDictionary(['I' => 1, 'j' => 2], StringEqualityComparer::ordinalIgnoreCase());
        $payload = (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__serialize')
            ->invoke($d);
        $this->assertInstanceOf(EqualityComparerInterface::class, $payload['c']);
        $rt = unserialize(serialize($d));
        $this->assertTrue($rt->containsKey('i'), 'ordinalIgnoreCase: i === I round-trip sonrasi da');
        $this->assertSame(1, $rt['i']);
        $this->assertTrue($rt->tryAddKeyValue('k', 3));
        $this->assertFalse($rt->tryAddKeyValue('J', 4), 'duplicate kontrolu round-trip sonrasi da calisir');
    }

    public function testSerializeDefaultComparerKeepsSingletonIdentity(): void
    {
        // P5 kaniti: default payload'a girmedigi icin singleton kimlik
        // (=== hizli yolu) korunur.
        $rt = unserialize(serialize(new OrderedDictionary(['a' => 1])));
        $this->assertSame(EqualityComparer::Default(), $rt->getComparer());
        $this->assertInstanceOf(ReferenceEqualityComparer::class, $rt->getComparer());
    }

    /**
     * Madde 3.8: bozuk-payload vakalari — sessiz bozuk okuma yerine
     * InvalidArgumentException (ArrayList/Dictionary/HashSet/OrderedSet kalibi).
     */
    public function testUnserializeRejectsMissingVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__unserialize')
            ->invoke(new OrderedDictionary(), ['d' => [['a', 1]]]);
    }

    public function testUnserializeRejectsWrongVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__unserialize')
            ->invoke(new OrderedDictionary(), ['v' => 99, 'd' => [['a', 1]]]);
    }

    public function testUnserializeRejectsMissingData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__unserialize')
            ->invoke(new OrderedDictionary(), ['v' => 1]);
    }

    public function testUnserializeRejectsScalarDataField(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__unserialize')
            ->invoke(new OrderedDictionary(), ['v' => 1, 'd' => 5]);
    }

    public function testUnserializeRejectsNonComparerField(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__unserialize')
            ->invoke(new OrderedDictionary(), ['v' => 1, 'd' => [], 'c' => 'StdClass']);
    }

    public function testUnserializeRejectsNonPairElement(): void
    {
        // 'd' pair listesi olmali: scalar eleman reddedilir
        $this->expectException(InvalidArgumentException::class);
        (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__unserialize')
            ->invoke(new OrderedDictionary(), ['v' => 1, 'd' => ['a']]);
    }

    public function testUnserializeRejectsShortPair(): void
    {
        // 2-elemanli olmayan pair reddedilir
        $this->expectException(InvalidArgumentException::class);
        (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__unserialize')
            ->invoke(new OrderedDictionary(), ['v' => 1, 'd' => [['a']]]);
    }

    public function testUnserializeRejectsDuplicateKeyPayload(): void
    {
        // 3.4 kalibi (Dictionary D2): duplicate payload dogal yoldan reddedilir
        // (addKeyValue duplicate'te atar).
        $this->expectException(InvalidArgumentException::class);
        (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__unserialize')
            ->invoke(new OrderedDictionary(), ['v' => 1, 'd' => [['a', 1], ['a', 2]]]);
    }

    public function testUnserializeRejectsNullKeyPayload(): void
    {
        // K-3/D3: null anahtar payload'i dogal yoldan reddedilir.
        $this->expectException(InvalidArgumentException::class);
        (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__unserialize')
            ->invoke(new OrderedDictionary(), ['v' => 1, 'd' => [[null, 1]]]);
    }

    /**
     * Eski varsayilan payload semasi (alan adlariyla, `v` yok) artik
     * OKUNMAZ — BILINCLI KIRILMA (3.6 kalibi).
     */
    public function testLegacyDefaultPayloadRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new \ReflectionClass(OrderedDictionary::class))
            ->getMethod('__unserialize')
            ->invoke(new OrderedDictionary(), [
                '_slotKeys' => [0 => 'a'],
                '_slotValues' => [0 => 1],
                '_index' => [],
                '_chains' => [],
                '_nextSlot' => 1,
                '_count' => 1,
            ]);
    }

    #endregion F.21-7a: serialize sozlesmesi

    #region F.21-7a: JsonSerializable (madde 3.3, 4.11 pair semasi)

    public function testJsonSerializePairListMatchesToArray(): void
    {
        // Eski hali: jsonSerialize YOKTU → json_encode ic yapiyi sizdiriyordu
        // ({"_slotKeys":[...],"_index":{"<hash>":0},...} — P-K7 kaniti).
        $d = new OrderedDictionary(['c' => 3, 'a' => 1, 'b' => 2]);
        $this->assertSame([['c', 3], ['a', 1], ['b', 2]], $d->jsonSerialize());
        $this->assertSame('[["c",3],["a",1],["b",2]]', json_encode($d));
        // 4.2 uctuncu kural: json ile toArray birebir ayni
        $this->assertSame($d->toArray(), $d->jsonSerialize());
    }

    public function testJsonSerializeEmptyAndForeachOrderParity(): void
    {
        $this->assertSame('[]', json_encode(new OrderedDictionary()));
        // sira paritesi: json ← toArray ← foreach (tek sira kaynagi _slotKeys)
        $d = new OrderedDictionary(['z' => 1, 'm' => 2, 'a' => 3]);
        $foreachKeys = [];
        foreach ($d as $k => $v) {
            $foreachKeys[] = $k;
        }
        $this->assertSame($foreachKeys, array_column($d->jsonSerialize(), 0));
    }

    #endregion F.21-7a: JsonSerializable
}
