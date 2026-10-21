<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Comparer;
use Gek\Collections\CallableComparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\NotSupportedException;
use Gek\Collections\Iterators\SortedDictionaryIterator;
use Gek\Collections\SortedDictionary;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * F.12b (2026-10-13) — `SortedDictionary<TKey,TValue>` (sirali native array
 * + binary search motoru; K-1..K-8 kullanici kararlari; faz:
 * `phases/F.12b-sorted-dictionary.md`).
 *
 * SIRALAMA SIRASI sozlesmesi: testler TAM SIRAYI `assertSame` ile dogrular
 * (`assertEqualsCanonicalizing` KULLANILMAZ — sorted koleksiyonda sira = ozu).
 *
 * K-6 geregi min/max/getByIndex/indexOf/removeWhere YOK (saf .NET sadakati);
 * SetInterface (unionWith/...) YOK (Dictionary ailesi).
 */
final class SortedDictionaryTest extends TestCase
{
    #region ctor / default comparer

    public function testConstructEmptyAndDefaultComparer(): void
    {
        $d = new SortedDictionary();
        $this->assertSame(0, $d->count());
        $this->assertInstanceOf(Comparer::class, $d->getComparer());
        // default = Comparer::invariant() (K-2 / D-B): deterministik root 'und'
        $this->assertSame(0, $d->getComparer()->compare('a', 'a'));
        $this->assertSame(-1, $d->getComparer()->compare('a', 'b'));
    }

    public function testConstructSortOnceKeysAndValuesAligned(): void
    {
        $d = new SortedDictionary(['c' => 3, 'a' => 1, 'b' => 2]);
        $this->assertSame(3, $d->count());
        // anahtarlar sirali, degerler hiza
        $this->assertSame(['a', 'b', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 2, 3], iterator_to_array($d->getValues(), false));
    }

    public function testConstructFromGenerator(): void
    {
        $gen = (static function (): iterable {
            yield 'z' => 26;
            yield 'm' => 13;
            yield 'a' => 1;
        })();
        $d = new SortedDictionary($gen);
        $this->assertSame(['a', 'm', 'z'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 13, 26], iterator_to_array($d->getValues(), false));
    }

    public function testConstructDuplicateKeyThrows(): void
    {
        // PHP array literal duplicate anahtari kendisi colusturur (son kazanir);
        // gercek duplicate'i generator ile veriyoruz.
        $gen = (static function (): iterable {
            yield 'a' => 1;
            yield 'b' => 2;
            yield 'a' => 3;
        })();
        $this->expectException(InvalidArgumentException::class);
        new SortedDictionary($gen);
    }

    public function testConstructNullKeyThrows(): void
    {
        // PHP array anahtari null -> "" olur; generator ile gercek null verilir
        $gen = (static function (): iterable {
            yield null => 1;
        })();
        $this->expectException(InvalidArgumentException::class);
        new SortedDictionary($gen);
    }

    public function testConstructWithCustomComparer(): void
    {
        // tersten siralama (descending)
        $desc = new class implements ComparerInterface {
            #[\Override]
            public function compare(mixed $a, mixed $b): int
            {
                return strcmp((string) $b, (string) $a);
            }

            #[\Override]
            public function __invoke(mixed $a, mixed $b): int
            {
                return $this->compare($a, $b);
            }
        };
        $d = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3], $desc);
        $this->assertSame(['c', 'b', 'a'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([3, 2, 1], iterator_to_array($d->getValues(), false));
    }

    public function testConstructWithCallableComparerWraps(): void
    {
        // Madde 2.11: siralama tarafinda ctor callable kabul eder ve onu
        // otomatik CallableComparer'a sarar; saklanan alan yine
        // ComparerInterface kalir.
        $desc = static fn(string $a, string $b): int => strcmp($b, $a);
        $d = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3], $desc);
        $this->assertInstanceOf(CallableComparer::class, $d->getComparer());
        $this->assertSame(['c', 'b', 'a'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([3, 2, 1], iterator_to_array($d->getValues(), false));
    }

    public function testConstructWithInvokableComparerNotWrapped(): void
    {
        // SARMALAMA ÖNCELİĞİ (madde 2.11): hem ComparerInterface uygulayan
        // hem __invoke tasiyan nesne callable DA sayilir; instanceof kontrolü
        // once kazanir → nesne OLDUGU GIBI alinir, sarilmaz.
        $comparer = new class implements ComparerInterface {
            #[\Override]
            public function compare(mixed $a, mixed $b): int
            {
                return strcmp((string) $b, (string) $a);
            }

            #[\Override]
            public function __invoke(mixed $a, mixed $b): int
            {
                return $this->compare($a, $b);
            }
        };
        $d = new SortedDictionary(['a' => 1, 'b' => 2], $comparer);
        $this->assertSame($comparer, $d->getComparer(), 'instanceof once kazanir: sarilma yok');
    }

    public function testCallableComparerDictionaryNotSerializable(): void
    {
        // Madde 3.9'un tip-seviyesi kilidi: callable ile kurulan sozluk
        // serilestirilemez — serialize() fail-fast NotSupportedException.
        $d = new SortedDictionary(['a' => 1], static fn(string $a, string $b): int => strcmp($a, $b));
        $this->expectException(NotSupportedException::class);
        serialize($d);
    }

    #endregion ctor / default comparer

    #region addKeyValue / tryAddKeyValue (D2)

    public function testAddKeyValueKeepsSortedOrder(): void
    {
        $d = new SortedDictionary();
        $d->addKeyValue('m', 13);
        $d->addKeyValue('a', 1);
        $d->addKeyValue('z', 26);
        $d->addKeyValue('g', 7);
        $this->assertSame(['a', 'g', 'm', 'z'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 7, 13, 26], iterator_to_array($d->getValues(), false));
    }

    public function testAddKeyValueDuplicateThrows(): void
    {
        $d = new SortedDictionary(['a' => 1]);
        $this->expectException(InvalidArgumentException::class);
        $d->addKeyValue('a', 2);
    }

    public function testAddKeyValueNullKeyThrows(): void
    {
        $d = new SortedDictionary();
        $this->expectException(InvalidArgumentException::class);
        $d->addKeyValue(null, 1);
    }

    public function testTryAddKeyValue(): void
    {
        $d = new SortedDictionary(['a' => 1]);
        $this->assertTrue($d->tryAddKeyValue('b', 2), 'yeni anahtar -> true');
        $this->assertFalse($d->tryAddKeyValue('a', 99), 'mevcut anahtar -> false');
        $this->assertFalse($d->tryAddKeyValue(null, 5), 'null anahtar -> false (atmaz)');
        $this->assertSame(2, $d->count());
        $this->assertSame(1, $d['a'], 'mevcut deger degismedi');
    }

    #endregion addKeyValue / tryAddKeyValue (D2)

    #region offsetSet / offsetGet / offsetExists / offsetUnset

    public function testOffsetSetOverwriteKeepsOrderAndCount(): void
    {
        $d = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $d['b'] = 99; // overwrite
        $this->assertSame(3, $d->count());
        $this->assertSame(['a', 'b', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 99, 3], iterator_to_array($d->getValues(), false));
    }

    public function testOffsetSetNewKeyInsertsSorted(): void
    {
        $d = new SortedDictionary(['a' => 1, 'c' => 3]);
        $d['b'] = 2;
        $this->assertSame(['a', 'b', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 2, 3], iterator_to_array($d->getValues(), false));
    }

    public function testOffsetSetNullKeyThrows(): void
    {
        $d = new SortedDictionary();
        $this->expectException(InvalidArgumentException::class);
        $d[null] = 1;
    }

    public function testOffsetGetPresentAbsentNull(): void
    {
        $d = new SortedDictionary(['a' => 1, 'b' => 2]);
        $this->assertSame(1, $d['a']);
        $this->assertNull($d['zz'], 'yoksa null (atmaz)');
        $this->assertNull($d[null], 'null offset -> null (atmaz)');
    }

    public function testOffsetExists(): void
    {
        $d = new SortedDictionary(['a' => 1]);
        $this->assertTrue(isset($d['a']));
        $this->assertFalse(isset($d['b']));
        $this->assertFalse(isset($d[null]), 'null -> false (atmaz)');
    }

    public function testOffsetUnset(): void
    {
        $d = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        unset($d['b']);
        $this->assertSame(['a', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 3], iterator_to_array($d->getValues(), false));
        unset($d['yok']); // yoksa sessiz (removeByKey false)
        $this->assertSame(2, $d->count());
    }

    #endregion offsetSet / offsetGet / offsetExists / offsetUnset

    #region containsKey / removeByKey / contains / remove (K-3)

    public function testContainsKey(): void
    {
        $d = new SortedDictionary(['a' => 1, 'b' => 2]);
        $this->assertTrue($d->containsKey('a'));
        $this->assertTrue($d->containsKey('b'));
        $this->assertFalse($d->containsKey('c'));
        $this->assertFalse($d->containsKey(null), 'null -> false (atmaz)');
    }

    public function testRemoveByKey(): void
    {
        $d = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertTrue($d->removeByKey('b'));
        $this->assertFalse($d->removeByKey('b'), 'ikinci kez -> false');
        $this->assertFalse($d->removeByKey('yok'));
        $this->assertSame(['a', 'c'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([1, 3], iterator_to_array($d->getValues(), false));
    }

    public function testRemoveByKeyNullThrows(): void
    {
        $d = new SortedDictionary();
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
        $d = new SortedDictionary(['a' => 1, 'b' => 2]);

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

    #endregion containsKey / removeByKey / contains / remove (K-3)

    #region tryGetValue / removeAndOutValue / containsValue (Dictionary paritesi)

    public function testTryGetValue(): void
    {
        $d = new SortedDictionary(['a' => 10, 'b' => 20]);
        $this->assertTrue($d->tryGetValue('b', $v));
        $this->assertSame(20, $v);
        $this->assertFalse($d->tryGetValue('yok', $v2));
        $this->assertNull($v2);
        $this->assertFalse($d->tryGetValue(null, $v3), 'null -> false (atmaz)');
    }

    public function testRemoveAndOutValue(): void
    {
        $d = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertTrue($d->removeAndOutValue('b', $out));
        $this->assertSame(2, $out);
        $this->assertSame(2, $d->count());
        $this->assertFalse($d->removeAndOutValue('yok', $out2));
        $this->assertNull($out2);
    }

    public function testRemoveAndOutValueNullThrows(): void
    {
        $d = new SortedDictionary();
        $this->expectException(InvalidArgumentException::class);
        $d->removeAndOutValue(null, $x);
    }

    public function testContainsValue(): void
    {
        $d = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertTrue($d->containsValue(2));
        $this->assertFalse($d->containsValue(99));
    }

    #endregion tryGetValue / removeAndOutValue / containsValue (Dictionary paritesi)

    #region add / addRange / clear / count

    public function testAddKvpAndNonKvpThrows(): void
    {
        $d = new SortedDictionary();
        $d->add(new KeyValuePair('b', 2));
        $d->add(new KeyValuePair('a', 1));
        $this->assertSame(['a', 'b'], iterator_to_array($d->getKeys(), false));
        $this->expectException(InvalidArgumentException::class);
        $d->add('dizi-disi');
    }

    public function testAddRange(): void
    {
        $d = new SortedDictionary(['m' => 1]);
        $d->addRange(['a' => 2, 'z' => 3]);
        $this->assertSame(['a', 'm', 'z'], iterator_to_array($d->getKeys(), false));
        $this->assertSame([2, 1, 3], iterator_to_array($d->getValues(), false));
    }

    public function testClear(): void
    {
        $d = new SortedDictionary(['a' => 1, 'b' => 2]);
        $d->clear();
        $this->assertSame(0, $d->count());
        $d->addKeyValue('x', 9); // clear sonrasi yeniden kullanilabilir
        $this->assertSame(['x'], iterator_to_array($d->getKeys(), false));
    }

    #endregion add / addRange / clear / count

    #region getKeys / getValues (K-5: cache yok) / toArray / toList

    public function testGetKeysNoCacheFreshObject(): void
    {
        // K-5: her cagrida taze Enumerable (farkli nesne kimligi)
        $d = new SortedDictionary(['a' => 1, 'b' => 2]);
        $k1 = $d->getKeys();
        $k2 = $d->getKeys();
        $this->assertNotSame($k1, $k2, 'cache yok: taze nesne');
        $this->assertInstanceOf(EnumerableInterface::class, $k1);
    }

    public function testGetKeysValuesSortedOrder(): void
    {
        $d = new SortedDictionary([3 => 'c', 1 => 'a', 2 => 'b']);
        $this->assertSame([1, 2, 3], iterator_to_array($d->getKeys(), false));
        $this->assertSame(['a', 'b', 'c'], iterator_to_array($d->getValues(), false));
    }

    public function testToArrayKvpSemanticsSorted(): void
    {
        $d = new SortedDictionary(['c' => 3, 'a' => 1, 'b' => 2]);
        $arr = $d->toArray();
        $this->assertCount(3, $arr);
        $this->assertContainsOnlyInstancesOf(KeyValuePair::class, $arr);
        $this->assertSame('a', $arr[0]->getKey());
        $this->assertSame(1, $arr[0]->getValue());
        $this->assertSame('b', $arr[1]->getKey());
        $this->assertSame('c', $arr[2]->getKey());
        $this->assertSame(3, $arr[2]->getValue());
    }

    public function testToListKvpSorted(): void
    {
        $d = new SortedDictionary(['b' => 2, 'a' => 1]);
        $list = $d->toList();
        $this->assertSame(2, $list->count());
        $arr = $list->toArray();
        $this->assertInstanceOf(KeyValuePair::class, $arr[0]);
        $this->assertSame('a', $arr[0]->getKey());
        $this->assertSame('b', $arr[1]->getKey());
    }

    #endregion getKeys / getValues (K-5) / toArray / toList

    #region asEnumerable

    public function testAsEnumerable(): void
    {
        $d = new SortedDictionary(['c' => 3, 'a' => 1, 'b' => 2]);
        $this->assertInstanceOf(AsEnumerableInterface::class, $d);
        $this->assertNotInstanceOf(EnumerableInterface::class, $d);
        $en = $d->asEnumerable();
        $this->assertInstanceOf(EnumerableInterface::class, $en);
        $this->assertInstanceOf(Enumerable::class, $en);
        // degerler uzerinde akis; degerler anahtar sirasiyla [1,2,3]
        $this->assertSame(6, $en->sum());
        $this->assertSame(1, $en->first());
        $this->assertSame(3, $en->last());
    }

    #endregion asEnumerable

    #region iterator (madde 4.10: SNAPSHOT semantigi)

    public function testIteratorYieldsSortedOrderWithRealKeys(): void
    {
        // Normal mod: key = GERCEK anahtar (Dictionary paritesi; SortedSet'ten farkli)
        $d = new SortedDictionary(['c' => 3, 'a' => 1, 'b' => 2]);
        $keys = [];
        $values = [];
        foreach ($d as $k => $v) {
            $keys[] = $k;
            $values[] = $v;
        }
        $this->assertSame(['a', 'b', 'c'], $keys);
        $this->assertSame([1, 2, 3], $values);
    }

    public function testIteratorLiveAddInvisibleToIteration(): void
    {
        // Madde 4.10: SNAPSHOT — iterasyon basladigi andaki görüntüyü gezer;
        // sirasindaki addKeyValue iterasyona YANSIMAZ (PHP native array semantigi).
        $d = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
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
        $d = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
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
        $d = new SortedDictionary(['a' => 1, 'b' => 2]);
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
        // Madde 4.10: snapshot deger degisiminden etkilenmez — $v hep rewind
        // anindaki eski deger; yazim canli koleksiyona gider.
        $d = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $seen = [];
        foreach ($d as $k => $v) {
            $d[$k] = $v * 10; // overwrite
            $seen[] = $k;
        }
        $this->assertSame(['a', 'b', 'c'], $seen);
        $this->assertSame([10, 20, 30], iterator_to_array($d->getValues(), false));
    }

    public function testGetIteratorTypeAndCountable(): void
    {
        $d = new SortedDictionary(['a' => 1, 'b' => 2]);
        $it = $d->getIterator();
        $this->assertInstanceOf(SortedDictionaryIterator::class, $it);
        $this->assertInstanceOf(\Traversable::class, $it);
        $this->assertInstanceOf(\Iterator::class, $it);
        $this->assertSame(2, $it->count());
    }

    #endregion iterator (K-4 / D-D)

    #region __clone bagimsizligi

    public function testCloneIndependence(): void
    {
        $orig = new SortedDictionary(['a' => 1, 'b' => 2, 'c' => 3]);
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

    #endregion __clone bagimsizligi

    #region esitlik semantigi (D-B) + comparer cesitleri

    public function testNumericEqualitySameKey(): void
    {
        // D-B: esitlik = compare() === 0 -> 1 int / 1.0 float / "1" string AYNI anahtar
        $d = new SortedDictionary();
        $d->addKeyValue(1, 'int');
        $this->assertTrue($d->containsKey(1.0), '1.0 float === 1 int');
        $this->assertTrue($d->containsKey('1'), '"1" string === 1');
        $this->assertSame(1, $d->count());
        $this->assertSame('int', $d[1.0]);
    }

    public function testOrdinalIgnoreCaseDedup(): void
    {
        $d = new SortedDictionary(null, Comparer::ordinalIgnoreCase());
        $d->addKeyValue('I', 'buyuk');
        $this->assertFalse($d->tryAddKeyValue('i', 'kucuk'), 'ordinalIgnoreCase: I === i');
        $this->assertSame(1, $d->count());
        $this->assertSame('buyuk', $d['i'], 'ilk eklenen deger korunur');
    }

    public function testTurkishCultureSortOrder(): void
    {
        $d = new SortedDictionary(null, Comparer::culture('tr'));
        $d->addKeyValue('i', 1);
        $d->addKeyValue('ı', 2); // noktasiz i
        // TR alfabede ı (noktasiz) i'den (dotli) ONCE gelir; FARKLI anahtar
        $this->assertSame(2, $d->count());
        $keys = iterator_to_array($d->getKeys(), false);
        $this->assertSame(['ı', 'i'], $keys);
    }

    public function testInvariantDeterministicAcrossConstructs(): void
    {
        $data = ['banana' => 1, 'apple' => 2, 'cherry' => 3, 'date' => 4];
        $a = new SortedDictionary($data);
        $b = new SortedDictionary($data);
        $this->assertSame(
            iterator_to_array($a->getKeys(), false),
            iterator_to_array($b->getKeys(), false)
        );
    }

    #endregion esitlik semantigi (D-B) + comparer cesitleri

    #region object anahtar (varlik sebebi) — foreach limiti yok, getKeys/toArray

    public function testObjectKeysIdentity(): void
    {
        $k1 = new \stdClass();
        $k1->id = 1;
        $k2 = new \stdClass();
        $k2->id = 2;
        $d = new SortedDictionary();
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
        $d = new SortedDictionary();
        $this->assertInstanceOf(DictionaryInterface::class, $d);
        $this->assertInstanceOf(\ArrayAccess::class, $d);
        $this->assertInstanceOf(\IteratorAggregate::class, $d);
        $this->assertInstanceOf(\Countable::class, $d);
        $this->assertInstanceOf(AsEnumerableInterface::class, $d);
    }

    #endregion arayuz sozlesmesi
}
