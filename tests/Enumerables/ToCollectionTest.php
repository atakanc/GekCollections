<?php

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\ArrayList;
use Gek\Collections\CollectionType;
use Gek\Collections\Comparer;
use Gek\Collections\Dictionary;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\HashSet;
use Gek\Collections\LinkedList;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\OrderedSet;
use Gek\Collections\Queue;
use Gek\Collections\SortedDictionary;
use Gek\Collections\SortedSet;
use Gek\Collections\Stack;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionEnum;

/**
 * F.25-A — toCollection() + toList() + CollectionType davranis kilitleri.
 *
 * Kapsam (madde 2.17 revizyon, DECISIONS 2.17/2.26):
 *  - 10 tipin tam uretimi (somut sinif kilidi)
 *  - options fail-fast anahtar sozlesmesi (bilinmeyen / ait olmayan / capacity)
 *  - toList anahtar dusurme semantigi
 *  - CollectionType::acceptsComparer / acceptsEqualityComparer matrisi
 *  - Reflection imza kilidi (parametre adlari ve sayilari)
 *
 * Kalip notlari (DEVELOPMENT_GUIDELINES):
 *  - Dongude expectException KULLANILMAZ (ilk firlatma testi bitirir) ->
 *    acik try/catch + fail(...).
 *  - Koleksiyon karsilastirmasi assertSame($a->toArray(), $b->toArray()) ile.
 */
class ToCollectionTest extends TestCase
{
    /** @var list<string> */
    private const ITEMS = ['b', 'a', 'c'];

    /**
     * @return array<string, array{0: CollectionType, 1: class-string}>
     */
    public static function typeProvider(): array
    {
        return [
            'ArrayList' => [CollectionType::ArrayList, ArrayList::class],
            'LinkedList' => [CollectionType::LinkedList, LinkedList::class],
            'Stack' => [CollectionType::Stack, Stack::class],
            'Queue' => [CollectionType::Queue, Queue::class],
            'HashSet' => [CollectionType::HashSet, HashSet::class],
            'OrderedSet' => [CollectionType::OrderedSet, OrderedSet::class],
            'SortedSet' => [CollectionType::SortedSet, SortedSet::class],
            'Dictionary' => [CollectionType::Dictionary, Dictionary::class],
            'OrderedDictionary' => [CollectionType::OrderedDictionary, OrderedDictionary::class],
            'SortedDictionary' => [CollectionType::SortedDictionary, SortedDictionary::class],
        ];
    }

    /**
     * @dataProvider typeProvider
     * @param class-string $expected
      * @requires extension intl
     */
    public function testToCollectionProducesExactConcreteType(CollectionType $type, string $expected): void
    {
        $result = (new Enumerable(self::ITEMS))->toCollection($type);

        // get_class ile tam sinif: alt sinif/sarmalayici sIZamaz
        $this->assertSame($expected, get_class($result));
    }

    public function testCollectionTypeHasExactlyTenCases(): void
    {
        $this->assertCount(10, CollectionType::cases());
    }

    /**
     * Enum backed tipi kilidi: string backed (madde 2.17 — typo sinifi yok).
     */
    public function testCollectionTypeIsStringBacked(): void
    {
        $ref = new ReflectionEnum(CollectionType::class);
        $backing = $ref->getBackingType();

        $this->assertNotNull($backing, 'CollectionType backed enum olmali');
        $this->assertSame('string', (string) $backing);
        $this->assertSame('arrayList', CollectionType::ArrayList->value);
        $this->assertSame(
            CollectionType::ArrayList,
            CollectionType::from('arrayList')
        );
    }

    // ------------------------------------------------------------------
    // options kabul matrisi (tip x opsiyon)
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: CollectionType, 1: bool, 2: bool}>
     *         [tip, acceptsComparer, acceptsEqualityComparer]
     */
    public static function optionMatrixProvider(): array
    {
        return [
            'ArrayList' => [CollectionType::ArrayList, false, false],
            'LinkedList' => [CollectionType::LinkedList, false, false],
            'Stack' => [CollectionType::Stack, false, false],
            'Queue' => [CollectionType::Queue, false, false],
            'HashSet' => [CollectionType::HashSet, false, true],
            'OrderedSet' => [CollectionType::OrderedSet, false, true],
            'SortedSet' => [CollectionType::SortedSet, true, false],
            'Dictionary' => [CollectionType::Dictionary, false, true],
            'OrderedDictionary' => [CollectionType::OrderedDictionary, false, true],
            'SortedDictionary' => [CollectionType::SortedDictionary, true, false],
        ];
    }

    /**
     * @dataProvider optionMatrixProvider
     */
    public function testOptionCapabilityFlags(
        CollectionType $type,
        bool $expectsComparer,
        bool $expectsEqualityComparer
    ): void {
        $this->assertSame($expectsComparer, $type->acceptsComparer(), $type->value . ' acceptsComparer');
        $this->assertSame(
            $expectsEqualityComparer,
            $type->acceptsEqualityComparer(),
            $type->value . ' acceptsEqualityComparer'
        );
    }

    /**
     * Uc-tan-uca: 'comparer' gercekten SortedSet ctor'una ulasiyor
     * (ters karsilastirici -> ters sira).
      * @requires extension intl
     */
    public function testComparerReachesSortedSetConstructor(): void
    {
        $set = (new Enumerable(self::ITEMS))
            ->toCollection(CollectionType::SortedSet, ['comparer' => fn($a, $b) => $b <=> $a]);

        $this->assertSame(['c', 'b', 'a'], $set->toArray());
    }

    /**
     * Uc-tan-uca: 'comparer' gercekten SortedDictionary ctor'una ulasiyor.
     * Degerler (0,'b'),(1,'a'),(2,'c'); ters anahtar sirasi -> 2,1,0.
      * @requires extension intl
     */
    public function testComparerReachesSortedDictionaryConstructor(): void
    {
        $dict = (new Enumerable(self::ITEMS))
            ->toCollection(CollectionType::SortedDictionary, ['comparer' => fn($a, $b) => $b <=> $a]);

        $this->assertSame([[2, 'c'], [1, 'a'], [0, 'b']], $dict->toArray());
    }

    /**
     * @return array<string, array{0: CollectionType}>
     */
    public static function hashTypeProvider(): array
    {
        return [
            'HashSet' => [CollectionType::HashSet],
            'OrderedSet' => [CollectionType::OrderedSet],
            'Dictionary' => [CollectionType::Dictionary],
            'OrderedDictionary' => [CollectionType::OrderedDictionary],
        ];
    }

    /**
     * Uc-tan-uca: 'equalityComparer' hash tiplerine ulasiyor (uygulama
     * patlamadan 3 farkli deger saklanir).
     *
     * @dataProvider hashTypeProvider
     */
    public function testEqualityComparerReachesHashConstructor(CollectionType $type): void
    {
        $c = (new Enumerable(self::ITEMS))
            ->toCollection($type, ['equalityComparer' => EqualityComparer::value()]);

        $this->assertCount(3, $c);
    }

    // ------------------------------------------------------------------
    // fail-fast: ait olmayan anahtar
    // ------------------------------------------------------------------

    /**
     * comparer'i olmayan tipe 'comparer' -> InvalidArgumentException.
     *
     * Dongude expectException KULLANILMAZ (F.24 K4 kalibi).
      * @requires extension intl
     */
    public function testComparerOnNonComparerTypeThrows(): void
    {
        $offenders = [
            CollectionType::ArrayList,
            CollectionType::LinkedList,
            CollectionType::Stack,
            CollectionType::Queue,
            CollectionType::HashSet,
            CollectionType::OrderedSet,
            CollectionType::Dictionary,
            CollectionType::OrderedDictionary,
        ];

        foreach ($offenders as $type) {
            try {
                (new Enumerable(self::ITEMS))->toCollection($type, ['comparer' => Comparer::invariant()]);
                $this->fail("{$type->value} 'comparer' ile istisna firlatmaliydi");
            } catch (InvalidArgumentException $ex) {
                $this->assertStringContainsString('comparer', $ex->getMessage());
                $this->assertStringContainsString($type->value, $ex->getMessage());
            }
        }
    }

    public function testEqualityComparerOnNonHashTypeThrows(): void
    {
        $offenders = [
            CollectionType::ArrayList,
            CollectionType::LinkedList,
            CollectionType::Stack,
            CollectionType::Queue,
            CollectionType::SortedSet,
            CollectionType::SortedDictionary,
        ];

        foreach ($offenders as $type) {
            try {
                (new Enumerable(self::ITEMS))
                    ->toCollection($type, ['equalityComparer' => EqualityComparer::value()]);
                $this->fail("{$type->value} 'equalityComparer' ile istisna firlatmaliydi");
            } catch (InvalidArgumentException $ex) {
                $this->assertStringContainsString('equalityComparer', $ex->getMessage());
            }
        }
    }

    /**
     * capacity options'a GIRMEZ (madde 2.26) — bilinmeyen anahtar sayilir.
     */
    public function testCapacityOptionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('capacity');

        (new Enumerable(self::ITEMS))->toCollection(CollectionType::HashSet, ['capacity' => 8]);
    }

    public function testUnknownOptionKeyThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('sortOrder');

        (new Enumerable(self::ITEMS))->toCollection(CollectionType::ArrayList, ['sortOrder' => 'asc']);
    }

    /**
     * Pozitif kontrol: bos dizi ile null ayni davranmali (sessiz fark yok).
      * @requires extension intl
     */
    public function testEmptyOptionsEqualsNull(): void
    {
        $e = new Enumerable(self::ITEMS);

        $this->assertSame(
            $e->toCollection(CollectionType::ArrayList)->toArray(),
            $e->toCollection(CollectionType::ArrayList, [])->toArray()
        );
        $this->assertSame(
            $e->toCollection(CollectionType::SortedSet)->toArray(),
            $e->toCollection(CollectionType::SortedSet, [])->toArray()
        );
    }

    // ------------------------------------------------------------------
    // deger + sira semantigi
    // ------------------------------------------------------------------

    public function testListLikeTypesPreserveValues(): void
    {
        $e = new Enumerable(self::ITEMS);

        $this->assertSame(self::ITEMS, $e->toCollection(CollectionType::ArrayList)->toArray());
        $this->assertSame(self::ITEMS, $e->toCollection(CollectionType::LinkedList)->toArray());
        $this->assertSame(self::ITEMS, $e->toCollection(CollectionType::Queue)->toArray());
        // Stack LIFO: toArray = pop sirasi (madde 4.2)
        $this->assertSame(['c', 'a', 'b'], $e->toCollection(CollectionType::Stack)->toArray());
    }

    /** @requires extension intl */
    public function testSortedTypesUseComparerOrder(): void
    {
        $e = new Enumerable(self::ITEMS);

        $this->assertSame(['a', 'b', 'c'], $e->toCollection(CollectionType::SortedSet)->toArray());
        // Degerler (0,'b'),(1,'a'),(2,'c'); varsayilan anahtar sirasi 0,1,2
        $this->assertSame(
            [[0, 'b'], [1, 'a'], [2, 'c']],
            $e->toCollection(CollectionType::SortedDictionary)->toArray()
        );
    }

    public function testDictionaryFromValuesUsesPositionalKeys(): void
    {
        // Enumerable degerleri KVP tasimaz; Dictionary ctor degerleri
        // (anahtar, deger) ikilisine cevirir (madde 4.2 paritesi)
        $d = (new Enumerable(self::ITEMS))->toCollection(CollectionType::Dictionary);

        $this->assertSame([[0, 'b'], [1, 'a'], [2, 'c']], $d->toArray());
    }

    /**
     * Zincir sonrasi toCollection (lazy akis terminali).
      * @requires extension intl
     */
    public function testToCollectionAfterChain(): void
    {
        $result = (new ArrayList([3, 1, 2]))
            ->asEnumerable()
            ->where(static fn($v) => $v > 1)
            ->orderBy(static fn($v) => $v)
            ->toCollection(CollectionType::ArrayList);

        $this->assertSame(ArrayList::class, get_class($result));
        $this->assertSame([2, 3], $result->toArray());
    }

    /**
     * Fabrika modeli: ayni Enumerable iki kez toCollection'e girebilir
     * (terminal tuketimi kaynagi tuketmez).
     */
    public function testToCollectionIsRepeatable(): void
    {
        $e = new Enumerable(self::ITEMS);

        $first = $e->toCollection(CollectionType::ArrayList)->toArray();
        $second = $e->toCollection(CollectionType::ArrayList)->toArray();

        $this->assertSame($first, $second);
    }

    // ------------------------------------------------------------------
    // toList
    // ------------------------------------------------------------------

    public function testToListReturnsArrayListWithValues(): void
    {
        $list = (new Enumerable(self::ITEMS))->toList();

        $this->assertSame(ArrayList::class, get_class($list));
        $this->assertSame(self::ITEMS, $list->toArray());
    }

    /**
     * Donmus karar (2.17 revizyon): toList anahtarlari DUSER, preserveKeys YOK.
     */
    public function testToListDropsKeys(): void
    {
        $list = (new Enumerable(['x' => 1, 'y' => 2]))->toList();

        $this->assertSame([1, 2], $list->toArray());
    }

    /**
     * Yuzey kilidi: toList'te preserveKeys parametresi OLMAMALI.
     */
    public function testToListHasNoPreserveKeysParameter(): void
    {
        $method = (new ReflectionClass(Enumerable::class))->getMethod('toList');

        $this->assertSame(0, $method->getNumberOfParameters());
    }

    // ------------------------------------------------------------------
    // Reflection imza kilidi (madde 2.26 kalibi)
    // ------------------------------------------------------------------

    public function testToCollectionSignatureLock(): void
    {
        $method = (new ReflectionClass(Enumerable::class))->getMethod('toCollection');

        $params = array_map(
            static fn($p) => $p->getName(),
            $method->getParameters()
        );

        $this->assertSame(['type', 'options'], $params);
        $this->assertTrue($method->getParameters()[1]->isDefaultValueAvailable());
        $this->assertNull($method->getParameters()[1]->getDefaultValue());
    }

    // ------------------------------------------------------------------
    // yuzey kilidi (F.25-B)
    // ------------------------------------------------------------------

    /**
     * Yuzey kilidi REVIZE (F.27-G6c-2a K1, DECISIONS 2.28 G6c-2): toHashSet
     * arayuze + govdeye DONDU (toList/toDictionary ile ayni sinif, .NET
     * HashSet<T> karsiligi); toArrayList GELMIYOR (toList zaten ArrayList
     * uretir - ikinci ad gereksiz asimetri). Kilit yon degistirdi, SILINMEDI
     * + pozitif kontrol (el kullanim kurali).
     */
    public function testTerminalSurfaceLocks(): void
    {
        // toArrayList kalkik kaliyor (F.25-B karari gecerli).
        $this->assertFalse(
            method_exists(Enumerable::class, 'toArrayList'),
            'toArrayList kalkik kalmali (toList karsiligi; 2.17 revizyon).'
        );
        $this->assertFalse(
            method_exists(EnumerableInterface::class, 'toArrayList'),
            'toArrayList arayuzde de olmamali.'
        );
        // toHashSet dondu (K1): arayuz + govde + pozitif parite kontrolu.
        $this->assertTrue(
            method_exists(EnumerableInterface::class, 'toHashSet'),
            'toHashSet arayuzde olmali (F.27-G6c-2a K1).'
        );
        $this->assertTrue(
            method_exists(Enumerable::class, 'toHashSet'),
            'toHashSet govdede olmali (F.27-G6c-2a K1).'
        );
        $e = new Enumerable(self::ITEMS);
        $this->assertSame(
            $e->toCollection(CollectionType::HashSet)->toArray(),
            $e->toHashSet()->toArray(),
            'toHashSet, toCollection(HashSet) ile parite olmali.'
        );
        // Imza kilidi (madde 2.26 kalibi): tek parametre, varsayilani null.
        $m = (new ReflectionClass(Enumerable::class))->getMethod('toHashSet');
        $params = array_map(static fn($p) => $p->getName(), $m->getParameters());
        $this->assertSame(['equalityComparer'], $params);
        $this->assertTrue($m->getParameters()[0]->isDefaultValueAvailable());
        $this->assertNull($m->getParameters()[0]->getDefaultValue());
        // Devralinan yuzeyler duruyor.
        $this->assertTrue(method_exists(Enumerable::class, 'toList'));
        $this->assertTrue(method_exists(Enumerable::class, 'toCollection'));
    }
}
