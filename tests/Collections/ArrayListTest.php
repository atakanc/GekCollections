<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\ArrayList;
use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * ArrayList: ListInterface + ArrayAccess + JsonSerializable + serilestirme sozlesmesi.
 */
class ArrayListTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $list = new ArrayList();
        $this->assertInstanceOf(ListInterface::class, $list);
        $this->assertSame(0, $list->count());
        $this->assertSame([], $list->toArray());
    }

    public function testConstructFromArray(): void
    {
        $list = new ArrayList([10, 20, 30]);
        $this->assertSame(3, $list->count());
        $this->assertSame([10, 20, 30], $list->toArray());
    }

    public function testConstructFromGenerator(): void
    {
        $gen = (function () { yield 1; yield 2; yield 3; })();
        $list = new ArrayList($gen);
        $this->assertSame([1, 2, 3], $list->toArray());
    }

    public function testAddAndContains(): void
    {
        $list = new ArrayList();
        $list->add('a');
        $list->add('b');
        $this->assertSame(2, $list->count());
        $this->assertTrue($list->contains('a'));
        $this->assertFalse($list->contains('z'));
    }

    public function testAddRangeAppends(): void
    {
        $list = new ArrayList([1, 2]);
        $list->addRange([3, 4, 5]);
        $this->assertSame([1, 2, 3, 4, 5], $list->toArray());
    }

    public function testAddRangeFromGenerator(): void
    {
        $list = new ArrayList();
        $gen = (function () { yield 10; yield 20; })();
        $list->addRange($gen);
        $this->assertSame([10, 20], $list->toArray());
    }

    public function testClear(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $list->clear();
        $this->assertSame(0, $list->count());
        $this->assertSame([], $list->toArray());
    }

    public function testRemove(): void
    {
        $list = new ArrayList([1, 2, 3, 2]);
        $this->assertTrue($list->remove(2));
        $this->assertSame([1, 3, 2], $list->toArray());
        $this->assertFalse($list->remove(99));
        $this->assertSame([1, 3, 2], $list->toArray());
    }

    public function testIndexOf(): void
    {
        $list = new ArrayList(['a', 'b', 'c', 'b']);
        $this->assertSame(0, $list->indexOf('a'));
        $this->assertSame(1, $list->indexOf('b'));
        $this->assertSame(-1, $list->indexOf('z'));
    }

    public function testInsert(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $list->insert(1, 99);
        $this->assertSame([1, 99, 2, 3], $list->toArray());

        $list->insert(0, -1);
        $this->assertSame([-1, 1, 99, 2, 3], $list->toArray());

        $list->insert(5, 100);
        $this->assertSame([-1, 1, 99, 2, 3, 100], $list->toArray());
    }

    public function testInsertOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->insert(5, 99);
    }

    public function testInsertRange(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $list->insertRange(1, [10, 20]);
        $this->assertSame([1, 10, 20, 2, 3], $list->toArray());
    }

    public function testRemoveAt(): void
    {
        $list = new ArrayList([1, 2, 3, 4]);
        $list->removeAt(1);
        $this->assertSame([1, 3, 4], $list->toArray());
    }

    public function testRemoveAtOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->removeAt(5);
    }

    public function testRemoveRange(): void
    {
        $list = new ArrayList([1, 2, 3, 4, 5, 6]);
        $list->removeRange(1, 3);
        $this->assertSame([1, 5, 6], $list->toArray());
    }

    public function testRemoveRangeInvalidCountThrows(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->removeRange(1, 5);
    }

    public function testRemoveAll(): void
    {
        $list = new ArrayList([1, 2, 3, 4, 5, 6]);
        $removed = $list->removeAll(fn($v) => $v % 2 === 0);
        $this->assertSame(3, $removed);
        $this->assertSame([1, 3, 5], $list->toArray());
    }

    public function testRemoveAllNoneMatch(): void
    {
        $list = new ArrayList([1, 3, 5]);
        $removed = $list->removeAll(fn($v) => $v > 100);
        $this->assertSame(0, $removed);
        $this->assertSame([1, 3, 5], $list->toArray());
    }

    public function testArrayAccess(): void
    {
        $list = new ArrayList([10, 20, 30]);

        $this->assertTrue(isset($list[0]));
        $this->assertTrue(isset($list[2]));
        $this->assertFalse(isset($list[3]));
        $this->assertFalse(isset($list[-1]));

        $this->assertSame(10, $list[0]);
        $this->assertSame(30, $list[2]);

        $list[1] = 99;
        $this->assertSame(99, $list[1]);

        unset($list[0]);
        $this->assertSame([99, 30], $list->toArray());
    }

    public function testOffsetGetOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list[5];
    }

    /**
     * F.16: CollectionInterface::containsItem kaldirildi (K-1 karari c:
     * Enumerable != Collection). Karsilastirmali sorgunun evi artik
     * Enumerable::containsItem — koleksiyonlar icin onerilen yol.
     */
    public function testEnumerableContainsItemWithComparer(): void
    {
        $list = new ArrayList(['a', 'B', 'c']);

        // Varsayilan karsilastirma: case-sensitive, contains semantigi.
        $this->assertTrue($list->asEnumerable()->containsItem('a'));
        $this->assertFalse($list->asEnumerable()->containsItem('A'));

        $ci = new class implements \Gek\Collections\Contracts\EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return strtolower((string)$x) === strtolower((string)$y);
            }
            public function getHashCodeObject(mixed $obj): int
            {
                return crc32(strtolower((string)$obj));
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

        $this->assertTrue($list->asEnumerable()->containsItem('A', $ci));
        $this->assertTrue($list->asEnumerable()->containsItem('C', $ci));
        $this->assertFalse($list->asEnumerable()->containsItem('Z', $ci));
    }
    public function testIndex(): void
    {
        // B-8 rename (F.21-1e): elementAtOrNull -> index.
        $list = new ArrayList([10, 20, 30]);
        $this->assertSame(20, $list->index(1));
        $this->assertSame(10, $list->index(0));
        $this->assertSame(30, $list->index(2));
        $this->assertNull($list->index(99));

        $kvp = $list->index(2, true);
        $this->assertInstanceOf(KeyValuePair::class, $kvp);
        $this->assertSame(2, $kvp->getKey());
        $this->assertSame(30, $kvp->getValue());
    }

    public function testIndexOutOfRangeReturnsNull(): void
    {
        // *OrNull ailesi sozlesmesi (madde 4.5): aralik disi -> NULL, exception YOK.
        $list = new ArrayList([10, 20, 30]);
        $this->assertNull($list->index(3));   // size'a esit: disari
        $this->assertNull($list->index(-1));  // negatif: disari
        $this->assertNull($list->index(-100));
        $this->assertNull((new ArrayList())->index(0)); // bos liste
    }

    public function testIndexNullElementIsNotOutOfRange(): void
    {
        // Sinir kontrolu indis uzerinden yapilir, `isset` DEGIL: null
        // oge gecerli bir indekstedir ve NULL donmesi 'yok' ile karisamaz
        // — KVP ayagi bunu ayirt eder (deger var, anahtar var).
        $list = new ArrayList([1, null, 3]);
        $this->assertNull($list->index(1));
        $kvp = $list->index(1, true);
        $this->assertInstanceOf(KeyValuePair::class, $kvp);
        $this->assertSame(1, $kvp->getKey());
        $this->assertNull($kvp->getValue());
    }

    public function testIndexTracksMutations(): void
    {
        // index CANLI erisimdir (iterator snapshot degil, madde 4.10).
        $list = new ArrayList([10, 20, 30]);
        $list->insert(0, 5);
        $this->assertSame(10, $list->index(1));
        $list->removeAt(0);
        $this->assertSame(10, $list->index(0));
    }

    public function testIndexRenamedNoLegacyAlias(): void
    {
        // Yayin oncesi kirilma bedava (2.20 kalibi): alias EKLENMEDI.
        $this->assertFalse(
            method_exists(ArrayList::class, 'elementAtOrNull'),
            'elementAtOrNull() ArrayList\'te kalmamali (B-8 rename).'
        );
        // Enumerable ayni adi TASIMAYA DEVAM EDER (LINQ karsiligi).
        $this->assertTrue(
            method_exists(Enumerable::class, 'elementAtOrNull'),
            'Enumerable::elementAtOrNull() LINQ karsiligidir, korunur.'
        );
    }

    public function testFind(): void
    {
        $list = new ArrayList([1, 2, 3, 4]);
        $this->assertSame(1, $list->find());
        $this->assertSame(3, $list->find(fn($v) => $v > 2));
        $this->assertNull($list->find(fn($v) => $v > 100));

        $kvp = $list->find(fn($v) => $v === 3, true);
        $this->assertInstanceOf(KeyValuePair::class, $kvp);
        $this->assertSame(2, $kvp->getKey());
        $this->assertSame(3, $kvp->getValue());
    }

    public function testFindEmpty(): void
    {
        $list = new ArrayList();
        $this->assertNull($list->find());
        $this->assertNull($list->find(fn($v) => true));
    }

    public function testFindLast(): void
    {
        $list = new ArrayList([1, 2, 3, 4]);
        $this->assertSame(4, $list->findLast());
        $this->assertSame(2, $list->findLast(fn($v) => $v < 3));
        $this->assertNull($list->findLast(fn($v) => $v > 100));
    }

    public function testFindLastEmpty(): void
    {
        $list = new ArrayList();
        $this->assertNull($list->findLast());
    }

    public function testCountWithPredicate(): void
    {
        $list = new ArrayList([1, 2, 3, 4, 5, 6]);
        $this->assertSame(6, $list->count());
        $this->assertSame(3, $list->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testAsEnumerable(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->assertInstanceOf(AsEnumerableInterface::class, $list);
        $en = $list->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(6, $en->sum());
    }

    public function testJsonSerialize(): void
    {
        $list = new ArrayList(['a', 1, true]);
        $this->assertSame('["a",1,true]', json_encode($list));
    }

    public function testSerializeRoundTrip(): void
    {
        $list = new ArrayList([1, 2, 3, 'x']);
        $serialized = serialize($list);
        $restored = unserialize($serialized);

        $this->assertInstanceOf(ArrayList::class, $restored);
        $this->assertSame([1, 2, 3, 'x'], $restored->toArray());
    }

    public function testIterator(): void
    {
        $list = new ArrayList([10, 20, 30]);
        $collected = [];
        foreach ($list as $k => $v) {
            $collected[$k] = $v;
        }
        $this->assertSame([10, 20, 30], $collected);
    }

    public function testIteratorLiveAddInvisibleToIteration(): void
    {
        // Madde 4.10: SNAPSHOT — ArrayList'in canli iterasyon sapmasi
        // kaldirildi. Iterasyon basladigi andaki görüntüyü gezer; sirasindaki
        // add iterasyona YANSIMAZ (PHP native array semantigi).
        $list = new ArrayList([1, 2, 3]);
        $seen = [];
        foreach ($list as $v) {
            $seen[] = $v;
            if ($v === 1) {
                $list->add(99);
            }
        }
        $this->assertSame([1, 2, 3], $seen, '99 gorulmez (snapshot)');
        $this->assertSame([1, 2, 3, 99], $list->toArray(), 'canli liste mutasyonu tasiyor');
    }

    #region F.21-1: removeRange .NET uyumu (karar 23.10)

    public function testRemoveRangeZeroCountIsNoOp(): void
    {
        // .NET List<T>.RemoveRange sozlesmesi: count=0 gecerli no-op'tur.
        $list = new ArrayList([1, 2, 3]);
        $list->removeRange(0, 0);
        $this->assertSame([1, 2, 3], $list->toArray());

        $list = new ArrayList([1, 2, 3]);
        $list->removeRange(2, 0);
        $this->assertSame([1, 2, 3], $list->toArray());
    }

    public function testRemoveRangeIndexEqualsSizeWithZeroCount(): void
    {
        // index == size, count=0 ile sinir ICERISIDIR (.NET davranisi).
        $list = new ArrayList([1, 2, 3]);
        $list->removeRange(3, 0);
        $this->assertSame([1, 2, 3], $list->toArray());
    }

    public function testRemoveRangeIndexEqualsSizeWithPositiveCountThrows(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->removeRange(3, 1);
    }

    public function testRemoveRangeNegativeCountThrows(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->removeRange(0, -1);
    }

    public function testRemoveRangeNegativeIndexThrows(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->removeRange(-1, 0);
    }

    public function testRemoveRangeWholeList(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $list->removeRange(0, 3);
        $this->assertSame([], $list->toArray());
    }

    #endregion F.21-1: removeRange

    #region F.21-1: serilestirme sozlesmesi (madde 3.1 / 3.6 / 3.8)

    public function testNoLongerImplementsSerializable(): void
    {
        // Madde 3.1: PHP Serializable arayuzu KALKTI (deprecated + gadget
        // tasiyiciligi). Tek kapisi __serialize/__unserialize.
        $this->assertFalse(
            is_subclass_of(ArrayList::class, \Serializable::class),
            'ArrayList artik Serializable uygulamamali (madde 3.1).'
        );
        $this->assertFalse(
            method_exists(ArrayList::class, 'serialize'),
            'Serializable::serialize() metodu kaldirilmali (madde 3.1).'
        );
        $this->assertFalse(
            method_exists(ArrayList::class, 'unserialize'),
            'Serializable::unserialize() metodu kaldirilmali (madde 3.1).'
        );
    }

    public function testSerializePayloadCarriesVersionTag(): void
    {
        // Madde 3.6: format versiyon etiketi payload'da bulunmali.
        $list = new ArrayList([1, 2, 3]);
        $payload = $list->__serialize();
        $this->assertArrayHasKey('v', $payload);
        $this->assertSame(1, $payload['v']);
        $this->assertArrayHasKey('d', $payload);
        $this->assertSame([1, 2, 3], $payload['d']);
    }

    public function testSerializeRoundTripUsesMagicMethods(): void
    {
        // Serializable kalktikca serialize() PHP'nin __serialize yoluna duser;
        // round-trip semantiyi aynen korumali.
        $list = new ArrayList([1, 2, 3, 'x']);
        $restored = unserialize(serialize($list));
        $this->assertInstanceOf(ArrayList::class, $restored);
        $this->assertSame([1, 2, 3, 'x'], $restored->toArray());
    }

    public function testUnserializeRejectsMissingVersion(): void
    {
        // Madde 3.8: eksik yapi = kutuphane istisnasi, ham TypeError/Warning degil.
        $list = new ArrayList();
        $this->expectException(InvalidArgumentException::class);
        $list->__unserialize(['d' => [1, 2]]);
    }

    public function testUnserializeRejectsMissingData(): void
    {
        $list = new ArrayList();
        $this->expectException(InvalidArgumentException::class);
        $list->__unserialize(['v' => 1]);
    }

    public function testUnserializeRejectsNonArrayData(): void
    {
        $list = new ArrayList();
        $this->expectException(InvalidArgumentException::class);
        $list->__unserialize(['v' => 1, 'd' => 'not-an-array']);
    }

    public function testUnserializeRejectsUnknownVersion(): void
    {
        // Madde 3.6: taninmayan surum sessiz okunmaz.
        $list = new ArrayList();
        $this->expectException(InvalidArgumentException::class);
        $list->__unserialize(['v' => 99, 'd' => [1, 2]]);
    }

    public function testUnserializeReindexesForeignKeys(): void
    {
        // Payload dis girdi: list invariant'i (0..n-1) geri yuklenmeli.
        $list = new ArrayList();
        $list->__unserialize(['v' => 1, 'd' => [5 => 'a', 9 => 'b']]);
        $this->assertSame(['a', 'b'], $list->toArray());
        $this->assertSame([0, 1], array_keys($list->toArray(true)));
    }

    #endregion F.21-1: serilestirme

    #region F.21-1: addRange / removeAll davranis kilitleri

    public function testAddRangeWithSelfTerminates(): void
    {
        // Eski halde Traversable girdi snapshot aliniyordu (iterator_to_array).
        // Yeni yolda da snapshot korunmali: aksi halde sonsuz dongu olurdu.
        $list = new ArrayList([1, 2]);
        $list->addRange($list->getIterator());
        $this->assertSame([1, 2, 1, 2], $list->toArray());
    }

    public function testAddRangeWithNonListKeysAppendsValuesOnly(): void
    {
        // Dizi girdisinde ara array_values kalkti; `[] =` anahtari dusurur.
        $list = new ArrayList([1]);
        $list->addRange(['a' => 10, 'b' => 20]);
        $this->assertSame([1, 10, 20], $list->toArray());
    }

    public function testRemoveAllQueriesEachIndexExactlyOnce(): void
    {
        // Iki asamali tarama $fn cagri sayisini/sirasini degistirmemeli
        // (yan-etkili $fn kullanan kullanicilar icin regresyon kilidi).
        $list = new ArrayList(['a', 'b', 'c', 'd']);
        $calls = [];
        $removed = $list->removeAll(function ($v, $i) use (&$calls) {
            $calls[] = $i;
            return $v === 'b' || $v === 'd';
        });
        $this->assertSame(2, $removed);
        $this->assertSame([0, 1, 2, 3], $calls);
        $this->assertSame(['a', 'c'], $list->toArray());
    }

    public function testRemoveAllNoMatchLeavesListIntact(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->assertSame(0, $list->removeAll(fn($v) => $v > 100));
        $this->assertSame([1, 2, 3], $list->toArray());
    }

    #endregion F.21-1: addRange / removeAll

    #region F.21-1c: .NET List<T> karsilari (findIndex/findLastIndex/lastIndexOf)

    public function testFindIndex(): void
    {
        $list = new ArrayList([1, 5, 3, 7, 9]);
        $this->assertSame(1, $list->findIndex(fn($v) => $v > 4));
        $this->assertSame(-1, $list->findIndex(fn($v) => $v > 100));
        // fromIndex=4: 4 indeksinden itibaren tarar -> 9 (indeks 4)
        $this->assertSame(4, $list->findIndex(fn($v) => $v > 4, 4));
        // fromIndex=2: indeks 1'deki 5 atlanir -> 7 (indeks 3)
        $this->assertSame(3, $list->findIndex(fn($v) => $v > 4, 2));
        // count penceresi: indeks 1'den 2 oge -> [5,3] icinde 3 var (indeks 2)
        $this->assertSame(2, $list->findIndex(fn($v) => $v === 3, 1, 2));
        // pencere disinda kalir
        $this->assertSame(-1, $list->findIndex(fn($v) => $v === 3, 1, 1));
    }

    public function testFindIndexOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->findIndex(fn($v) => true, 3);
    }

    public function testFindIndexNegativeCountThrows(): void
    {
        $list = new ArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->findIndex(fn($v) => true, 0, -1);
    }

    public function testFindLastIndex(): void
    {
        $list = new ArrayList([1, 5, 3, 7, 5]);
        $this->assertSame(4, $list->findLastIndex(fn($v) => $v === 5));
        $this->assertSame(-1, $list->findLastIndex(fn($v) => $v > 100));
        // fromIndex=3'ten geriye: 5'in son konumu 1
        $this->assertSame(1, $list->findLastIndex(fn($v) => $v === 5, 3));
        // geriye 2 oge: indeks 4..3 -> 7 bulunur
        $this->assertSame(3, $list->findLastIndex(fn($v) => $v === 7, 4, 2));
        // pencere disinda
        $this->assertSame(-1, $list->findLastIndex(fn($v) => $v === 7, 4, 1));
        // bos liste: .NET ozel durumu, -1 (index kontrolu yok)
        $this->assertSame(-1, (new ArrayList())->findLastIndex(fn($v) => true));
        $this->assertSame(-1, (new ArrayList())->findLastIndex(fn($v) => true, -1));
    }

    public function testFindLastIndexOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->findLastIndex(fn($v) => true, 2);
    }

    public function testFindLastIndexCountOverflowThrows(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->findLastIndex(fn($v) => true, 1, 3);
    }

    public function testLastIndexOf(): void
    {
        $list = new ArrayList(['a', 'b', 'c', 'b']);
        $this->assertSame(3, $list->lastIndexOf('b'));
        $this->assertSame(-1, $list->lastIndexOf('z'));
        // fromIndex=2'den geriye: 'b' -> 1
        $this->assertSame(1, $list->lastIndexOf('b', 2));
        // geriye 1 oge: indeks 3 -> 'b'
        $this->assertSame(3, $list->lastIndexOf('b', 3, 1));
        // pencere disinda
        $this->assertSame(-1, $list->lastIndexOf('b', 2, 1));
        // bos liste: -1
        $this->assertSame(-1, (new ArrayList())->lastIndexOf('x'));
    }

    public function testLastIndexOfRespectsEquatable(): void
    {
        // Esitlik olcusu indexOf ile ayni kaynak: EqualityComparer::Default()
        // (Equatable saygisi). Iki ayri anonim sinif `self` ile esitlesmez;
        // arayuz kontrolu karsilikli esitligi dogru kurar.
        $eq = \Gek\Collections\Contracts\EquatableInterface::class;
        $a = new class($eq) implements \Gek\Collections\Contracts\EquatableInterface {
            public function __construct(private string $eq) {}
            public function equals(mixed $other): bool { return $other instanceof $this->eq; }
            public function getHashCode(): int { return 1; }
        };
        $b = new class($eq) implements \Gek\Collections\Contracts\EquatableInterface {
            public function __construct(private string $eq) {}
            public function equals(mixed $other): bool { return $other instanceof $this->eq; }
            public function getHashCode(): int { return 1; }
        };
        $list = new ArrayList([$a, 'x', $b]);
        $this->assertSame(2, $list->lastIndexOf($a));
        $this->assertSame(0, $list->lastIndexOf($b, 1));
    }

    public function testLastIndexOfOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->lastIndexOf(1, 2);
    }

    #endregion F.21-1c: arama metotlari

    #region F.21-1c: exists / trueForAll / findAll / forEach / convertAll

    public function testExists(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->assertTrue($list->exists(fn($v) => $v === 2));
        $this->assertFalse($list->exists(fn($v) => $v > 10));
        $this->assertFalse((new ArrayList())->exists(fn($v) => true));
        // contains'tan farki: kosul sorgusu
        $this->assertTrue($list->exists(fn($v, $i) => $i === 1 && $v === 2));
    }

    public function testTrueForAll(): void
    {
        $list = new ArrayList([2, 4, 6]);
        $this->assertTrue($list->trueForAll(fn($v) => $v % 2 === 0));
        $this->assertFalse($list->trueForAll(fn($v) => $v > 3));
        // bos liste: bos kosul gercilimi (net ile ayni)
        $this->assertTrue((new ArrayList())->trueForAll(fn($v) => false));
    }

    public function testFindAll(): void
    {
        $list = new ArrayList([1, 2, 3, 4, 5]);
        $found = $list->findAll(fn($v) => $v % 2 === 0);
        $this->assertInstanceOf(ArrayList::class, $found);
        $this->assertSame([2, 4], $found->toArray());
        // orijinal degismedi
        $this->assertSame([1, 2, 3, 4, 5], $list->toArray());
        $this->assertSame([], $list->findAll(fn($v) => $v > 100)->toArray());
    }

    public function testForEach(): void
    {
        $list = new ArrayList(['a', 'b', 'c']);
        $seen = [];
        $list->forEach(function ($v, $i, $coll) use (&$seen) {
            $seen[$i] = $v;
            $this->assertInstanceOf(ArrayList::class, $coll);
        });
        $this->assertSame(['a', 'b', 'c'], $seen);
    }

    public function testForEachLiveListNoVersionCheck(): void
    {
        // .NET farki (docblock'ta beyanli): mutasyon exception DEGIL. PHP
        // foreach by-value (COW): eylemin ekledigi oge bu iterasyona YANSIMAZ
        // (probe 23.10), ama dongu bitince canli listede durur.
        $list = new ArrayList([1, 2]);
        $seen = [];
        $list->forEach(function ($v) use (&$seen, $list) {
            $seen[] = $v;
            if ($v === 1) {
                $list->add(99);
            }
        });
        $this->assertSame([1, 2], $seen, '99 bu iterasyona yansimaz (COW)');
        $this->assertSame([1, 2, 99], $list->toArray(), 'ekleme canli listede durur');
    }

    public function testConvertAll(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $strs = $list->convertAll(fn($v) => "n=$v");
        $this->assertInstanceOf(ArrayList::class, $strs);
        $this->assertSame(['n=1', 'n=2', 'n=3'], $strs->toArray());
        // orijinal degismedi
        $this->assertSame([1, 2, 3], $list->toArray());
    }

    #endregion F.21-1c: kosul + donusum metotlari

    #region F.21-1c: getRange / reverse / sort / binarySearch

    public function testGetRange(): void
    {
        $list = new ArrayList([1, 2, 3, 4, 5]);
        $part = $list->getRange(1, 3);
        $this->assertInstanceOf(ArrayList::class, $part);
        $this->assertSame([2, 3, 4], $part->toArray());
        // count=0 -> bos liste (removeRange ile ayni sinir sozlesmesi)
        $this->assertSame([], $list->getRange(2, 0)->toArray());
        // index == size, count=0 -> sinir icinde
        $this->assertSame([], $list->getRange(5, 0)->toArray());
        // silik kopya: parca uzerinde mutasyon orijinali etkilemez
        $part->add(99);
        $this->assertSame([1, 2, 3, 4, 5], $list->toArray());
    }

    public function testGetRangeOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->getRange(2, 2);
    }

    public function testGetRangeNegativeCountThrows(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->getRange(0, -1);
    }

    public function testReverse(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $list->reverse();
        $this->assertSame([3, 2, 1], $list->toArray());
        // yerinde: ayni nesne
        $list->reverse();
        $this->assertSame([1, 2, 3], $list->toArray());
        // bos / tek eleman
        $empty = new ArrayList();
        $empty->reverse();
        $this->assertSame([], $empty->toArray());
    }

    public function testSortDefaultOrdinal(): void
    {
        $list = new ArrayList([3, 1, 2]);
        $list->sort();
        $this->assertSame([1, 2, 3], $list->toArray());
        // string'ler ordinal (bayt) sirasi
        $list = new ArrayList(['b', 'A', 'a']);
        $list->sort();
        $this->assertSame(['A', 'a', 'b'], $list->toArray());
        // bos / tek eleman patlamaz
        $empty = new ArrayList();
        $empty->sort();
        $this->assertSame([], $empty->toArray());
    }

    public function testSortWithComparer(): void
    {
        // ComparerInterface girdisi
        $list = new ArrayList([1, 2, 3]);
        $list->sort(Comparer::ordinal());
        $this->assertSame([1, 2, 3], $list->toArray());

        // callable girdisi (madde 2.11: siralamada serbest) — ters siralama
        $list = new ArrayList([1, 2, 3]);
        $list->sort(fn($a, $b) => $b <=> $a);
        $this->assertSame([3, 2, 1], $list->toArray());
    }

    public function testSortStability(): void
    {
        // PHP 8+ usort stabil: esit anahtarlarda giris sirasi korunur
        $rows = [
            ['k' => 1, 'v' => 'a'],
            ['k' => 0, 'v' => 'b'],
            ['k' => 1, 'v' => 'c'],
            ['k' => 0, 'v' => 'd'],
        ];
        $list = new ArrayList($rows);
        $list->sort(fn($x, $y) => $x['k'] <=> $y['k']);
        $this->assertSame(['b', 'd', 'a', 'c'], array_column($list->toArray(), 'v'));
    }

    public function testBinarySearch(): void
    {
        $list = new ArrayList([1, 3, 5, 7, 9]);
        $this->assertSame(0, $list->binarySearch(1));
        $this->assertSame(2, $list->binarySearch(5));
        $this->assertSame(4, $list->binarySearch(9));
        // bulunamadi: ~insertIndex (6, 5 ile 7 arasina -> indeks 3)
        $this->assertSame(~3, $list->binarySearch(6));
        $this->assertSame(~0, $list->binarySearch(0));
        $this->assertSame(~5, $list->binarySearch(10));
        // bos listede ~0
        $this->assertSame(~0, (new ArrayList())->binarySearch(1));
    }

    public function testBinarySearchWithComparer(): void
    {
        // Ters sirali liste, ters karsilastiriciyla aranabilir (net sozlesmesi:
        // liste aramaya gore sirali olmali).
        $list = new ArrayList([9, 7, 5, 3, 1]);
        $rev = fn($a, $b) => $b <=> $a;
        $this->assertSame(2, $list->binarySearch(5, $rev));
        $this->assertSame(~1, $list->binarySearch(8, $rev));
    }

    #endregion F.21-1c: aralik + siralama

    #region F.21-1d: toArray invariant (iterator yuzey kilidi F.22 E-2'ye tasindi)

    public function testToArrayReturnsInvariantListAfterMutations(): void
    {
        // B-10: toArray artik `array_values` YAPMIYOR, ic diziyi dogrudan
        // donuyor. Bu ancak list invariant'i (0..n-1 deliksiz) her
        // mutasyondan sonra saglanirsa dogru — invariant kilidi:
        $list = new ArrayList([1, 2, 3]);
        $list->insert(1, 99);
        $list->removeAt(0);
        $list->remove(2);
        $list->add(7);
        $list->reverse();
        $this->assertSame(range(0, $list->count() - 1), array_keys($list->toArray()));
        // preserveKeys iki dalde AYNI ciktiyi uretir (invariant sonucu).
        $this->assertSame($list->toArray(), $list->toArray(true));
    }

    public function testToArrayResultIsDetachedCopy(): void
    {
        // Deger semantigi kilidi: dogrudan donus COW'dur; donen diziyi
        // mutate etmek listeye YANSIMAZ.
        $list = new ArrayList([1, 2, 3]);
        $arr  = $list->toArray();
        $arr[0] = 'X';
        unset($arr[2]);
        $this->assertSame([1, 2, 3], $list->toArray());
    }

    #endregion F.21-1d: toArray invariant

    #region F.22 E-2: Faz C — uretici govde + sinif-yokluk + snapshot + sayim

    public function testListIteratorClassRemoved(): void
    {
        // F.22 E-2 (madde 4.12): ListIterator sinifi SILINDI — uretici govde
        // koleksiyonda yasar (E-1 `5cc086d` emsali). Yuzey kayiplari
        // (Countable/ArrayAccess/SeekableIterator/ReversedCopyInterface)
        // kullanici karari 26.10.
        $this->assertFalse(
            class_exists('Gek\\Collections\\Iterators\\ListIterator'),
            'ListIterator sinifi kaldirilmali (F.22 E-2).'
        );
        $it = (new ArrayList([1]))->getIterator();
        $this->assertInstanceOf(\Generator::class, $it, 'govde uretici olmali.');
        $this->assertFalse($it instanceof \Countable, 'Countable yuzeyi dustu (bilincli).');
        $this->assertFalse($it instanceof \ArrayAccess, 'ArrayAccess yuzeyi dustu (bilincli).');
        $this->assertFalse($it instanceof \SeekableIterator, 'SeekableIterator yuzeyi dustu (bilincli).');
        $this->assertFalse(
            $it instanceof \Gek\Collections\Iterators\ReversedCopyInterface,
            'ReversedCopyInterface yuzeyi dustu (bilincli — kullanici karari 26.10).'
        );
    }

    public function testIteratorSnapshotAddDuringLoopInvisible(): void
    {
        // Madde 4.10: COW takma adi govdenin ilk calismasinda alinir; tur ici
        // add iterasyona YANSIMAZ, ama ikinci TUR (taze uretim) eklenenleri gorur.
        // Eski `testIteratorValidTracksSnapshotLengthAcrossRewinds` gocu:
        // rewind-tazeleme yerine taze-uretim-tazeleme semantigi (4.12).
        $list = new ArrayList([1, 2, 3]);
        $seen = [];
        foreach ($list as $v) {
            $seen[] = $v;
            $list->add($v * 10);
        }
        $this->assertSame([1, 2, 3], $seen, 'tur ici eklenen gorulmez (COW)');
        $seen2 = iterator_to_array($list);
        $this->assertSame([1, 2, 3, 10, 20, 30], $seen2, 'taze uretim taze gorus');
    }

    public function testIteratorSnapshotRemoveAndClearDuringLoop(): void
    {
        // Eski sinif-iterator snapshot semantigini korur: removeAt/clear turu
        // bozmaz, eksiltme/temizleme sonraki tura yansir.
        $list = new ArrayList([1, 2, 3, 4]);
        $seen = [];
        foreach ($list as $v) {
            $seen[] = $v;
            $list->removeAt(0);
        }
        $this->assertSame([1, 2, 3, 4], $seen);
        $this->assertSame([], $list->toArray());

        $list2 = new ArrayList([1, 2, 3]);
        $seen = [];
        foreach ($list2 as $v) {
            $seen[] = $v;
            $list2->clear();
        }
        $this->assertSame([1, 2, 3], $seen, 'tur ici clear gorulmez');
        $this->assertSame([], iterator_to_array($list2), 'taze uretim bos gorus');
    }

    public function testIteratorKeysMatchArrayKeys(): void
    {
        // Anahtar paritesi (Stack I-3 emsali): foreach anahtarlari 0..n-1 ve
        // array_keys(toArray()) ile birebir.
        $list = new ArrayList(['a', 'b', 'c']);
        $keys = [];
        foreach ($list as $k => $v) {
            $keys[] = $k;
        }
        $this->assertSame(array_keys($list->toArray()), $keys);
    }

    public function testIteratorSingleConsumption(): void
    {
        // 4.12 sozlesmesi (Stack `testGeneratorSingleConsumption` emsali):
        // ayni uretici ikinci turda KAPALI — taze getIterator()/asEnumerable()
        // sart. expectException SONDA (GUIDELINES madde 61).
        $list = new ArrayList([1, 2, 3]);
        $it = $list->getIterator();
        $this->assertSame([1, 2, 3], iterator_to_array($it));
        $this->assertSame([1, 2, 3], iterator_to_array($list->getIterator()), 'taze uretim tam akis');
        $this->expectException(\Throwable::class);
        iterator_to_array($it);
    }

    public function testAsEnumerableDoubleConsumptionAndCountO1(): void
    {
        // M6 kusuru kapandi: asEnumerable() artik `new Enumerable($this)` —
        // ayni zincir iki kez tuketilebilir, sayim O(1) (countFn kanali,
        // iterator Countable degilken de).
        $list = new ArrayList([1, 2, 3]);
        $en = $list->asEnumerable();
        $this->assertSame(3, $en->count());
        $this->assertSame(3, $en->count());
        $this->assertSame([1, 2, 3], $en->toArray());
        $this->assertSame([1, 2, 3], $en->toArray());
        $c = 0;
        $this->assertTrue($en->tryGetNonEnumeratedCount($c) && $c === 3, 'sayim O(1) olmali');
    }

    public function testAsEnumerableParallelConsumersIndependent(): void
    {
        // Iki paralel tuketici AYNI iterator ornegini PAYLASMAMALI (E-1 D4
        // emsali): birinci kismi tuketim ikinci foreach'i kaydiramaz.
        $list = new ArrayList([1, 2, 3, 4, 5]);
        $en = $list->asEnumerable();
        $it1 = $en->getIterator();
        $it1->current(); // ilk tureme
        $it1->next();    // konum 1'de birak
        $seen = [];
        foreach ($en as $v) {
            $seen[] = $v;
        }
        $this->assertSame([1, 2, 3, 4, 5], $seen, 'ikinci tuketici bastan baslar');
    }

    public function testEmptyListIteratorChainSafe(): void
    {
        // Madde 60: bos koleksiyon zincir guvenligi.
        $empty = new ArrayList();
        $this->assertSame([], iterator_to_array($empty));
        $this->assertSame(0, $empty->asEnumerable()->count());
        $this->assertSame([], $empty->asEnumerable()->reverse()->toArray());
        $this->assertSame([], $empty->asEnumerable()->takeLast(3)->toArray());
    }

    public function testEnumerableReverseStillWorksViaFallback(): void
    {
        // ReversedCopyInterface yuzeyi dustu; Enumerable::reverse() fallback
        // tampon yoluyla (ReverseIterator::createTempIterator KvpArrayIterator
        // dali) calismaya devam eder — davranis korumasi (hiz duser, dogru).
        $list = new ArrayList([1, 2, 3]);
        $this->assertSame([3, 2, 1], $list->asEnumerable()->reverse()->toArray());
        $this->assertSame([4, 5], (new ArrayList([1, 2, 3, 4, 5]))->asEnumerable()->takeLast(2)->toArray());
    }

    #endregion F.22 E-2
}
