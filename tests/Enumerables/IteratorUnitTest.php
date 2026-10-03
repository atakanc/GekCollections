<?php

namespace Gek\Collections\Tests\Enumerables;

use ArrayIterator;
use Gek\Collections\Comparer;
use Gek\Collections\Enumerables\Iterators\ChunkIterator;
use Gek\Collections\Enumerables\Iterators\DistinctIterator;
use Gek\Collections\Enumerables\Iterators\OfTypeIterator;
use Gek\Collections\Enumerables\Iterators\ReverseIterator;
use Gek\Collections\Enumerables\Iterators\SortIterator;
use Gek\Collections\Enumerables\Iterators\TakeLastIterator;
use Gek\Collections\Enumerables\Iterators\SkipLastIterator;
use Gek\Collections\Enumerables\Iterators\IterableSorter;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidArgumentException as GekInvalidArgument;
use PHPUnit\Framework\TestCase;

/**
 * Iterator birim testleri: SortIterator, ChunkIterator, DistinctIterator,
 * OfTypeIterator, ReverseIterator, TakeLastIterator, SkipLastIterator,
 * IterableSorter.
 */
class IteratorUnitTest extends TestCase
{
    private function ai(array $arr): ArrayIterator
    {
        return new ArrayIterator($arr);
    }

    // ---- SortIterator ----------------------------------------------------

    public function testSortIteratorAscending(): void
    {
        $it = new SortIterator($this->ai([3, 1, 2]));
        $result = iterator_to_array($it, false);
        $this->assertSame([1, 2, 3], $result);
    }

    public function testSortIteratorDescending(): void
    {
        $it = new SortIterator($this->ai([1, 3, 2]), null, true);
        $result = iterator_to_array($it, false);
        $this->assertSame([3, 2, 1], $result);
    }

    public function testSortIteratorWithCompareFn(): void
    {
        $it = new SortIterator($this->ai(['bbb', 'a', 'cc']), fn($a, $b) => strlen($a) <=> strlen($b));
        $result = iterator_to_array($it, false);
        $this->assertSame(['a', 'cc', 'bbb'], $result);
    }

    public function testSortIteratorKeySort(): void
    {
        $it = new SortIterator($this->ai(['c' => 3, 'a' => 1, 'b' => 2]), null, false, true);
        $result = iterator_to_array($it, true);
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $result);
    }

    public function testSortIteratorKeySortDesc(): void
    {
        $it = new SortIterator($this->ai(['a' => 1, 'b' => 2, 'c' => 3]), null, true, true);
        $result = iterator_to_array($it, true);
        $this->assertSame(['c' => 3, 'b' => 2, 'a' => 1], $result);
    }

    public function testSortIteratorEmpty(): void
    {
        $it = new SortIterator($this->ai([]));
        $this->assertSame([], iterator_to_array($it, false));
    }

    public function testSortIteratorSingle(): void
    {
        $it = new SortIterator($this->ai([42]));
        $this->assertSame([42], iterator_to_array($it, false));
    }

    public function testSortIteratorPreservesKeys(): void
    {
        $it = new SortIterator($this->ai(['x' => 3, 'y' => 1, 'z' => 2]));
        $result = iterator_to_array($it, true);
        $this->assertSame(['y' => 1, 'z' => 2, 'x' => 3], $result);
    }

    // ---- ChunkIterator ---------------------------------------------------

    public function testChunkIteratorBasic(): void
    {
        $it = new ChunkIterator($this->ai([1, 2, 3, 4, 5]), 2);
        $chunks = iterator_to_array($it, false);

        $this->assertCount(3, $chunks);
        // Her chunk bir Enumerable
        $this->assertSame([1, 2], iterator_to_array($chunks[0], false));
        $this->assertSame([3, 4], iterator_to_array($chunks[1], false));
        $this->assertSame([5], iterator_to_array($chunks[2], false));
    }

    public function testChunkIteratorSize1(): void
    {
        $it = new ChunkIterator($this->ai([1, 2, 3]), 1);
        $chunks = iterator_to_array($it, false);
        $this->assertCount(3, $chunks);
        $this->assertSame([1], iterator_to_array($chunks[0], false));
        $this->assertSame([2], iterator_to_array($chunks[1], false));
        $this->assertSame([3], iterator_to_array($chunks[2], false));
    }

    public function testChunkIteratorSizeLargerThanSource(): void
    {
        $it = new ChunkIterator($this->ai([1, 2]), 10);
        $chunks = iterator_to_array($it, false);
        $this->assertCount(1, $chunks);
        $this->assertSame([1, 2], iterator_to_array($chunks[0], false));
    }

    public function testChunkIteratorEmpty(): void
    {
        $it = new ChunkIterator($this->ai([]), 3);
        $this->assertSame([], iterator_to_array($it, false));
    }

    public function testChunkIteratorInvalidSizeThrows(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        new ChunkIterator($this->ai([1, 2]), 0);
    }

    public function testChunkIteratorNegativeSizeThrows(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        new ChunkIterator($this->ai([1, 2]), -1);
    }

    // ---- DistinctIterator ------------------------------------------------

    public function testDistinctIteratorBasic(): void
    {
        $it = new DistinctIterator($this->ai([1, 2, 2, 3, 3, 3]));
        $result = iterator_to_array($it, false);
        $this->assertSame([1, 2, 3], $result);
    }

    public function testDistinctIteratorStrings(): void
    {
        $it = new DistinctIterator($this->ai(['a', 'b', 'a', 'c', 'b']));
        $result = iterator_to_array($it, false);
        $this->assertSame(['a', 'b', 'c'], $result);
    }

    public function testDistinctIteratorEmpty(): void
    {
        $it = new DistinctIterator($this->ai([]));
        $this->assertSame([], iterator_to_array($it, false));
    }

    public function testDistinctIteratorAllSame(): void
    {
        $it = new DistinctIterator($this->ai([5, 5, 5, 5]));
        $result = iterator_to_array($it, false);
        $this->assertSame([5], $result);
    }

    public function testDistinctIteratorPreservesFirstOccurrence(): void
    {
        $it = new DistinctIterator($this->ai([3, 1, 2, 1, 3]));
        $result = iterator_to_array($it, false);
        $this->assertSame([3, 1, 2], $result);
    }

    // ---- OfTypeIterator --------------------------------------------------

    public function testOfTypeInt(): void
    {
        $it = new OfTypeIterator($this->ai([1, 'a', 2.5, 3, null, true]), 'int');
        $result = iterator_to_array($it, false);
        $this->assertSame([1, 3], $result);
    }

    public function testOfTypeString(): void
    {
        $it = new OfTypeIterator($this->ai([1, 'hello', 3.14, 'world']), 'string');
        $result = iterator_to_array($it, false);
        $this->assertSame(['hello', 'world'], $result);
    }

    public function testOfTypeFloat(): void
    {
        $it = new OfTypeIterator($this->ai([1, 2.5, 'a', 3.14]), 'float');
        $result = iterator_to_array($it, false);
        $this->assertSame([2.5, 3.14], $result);
    }

    public function testOfTypeBool(): void
    {
        $it = new OfTypeIterator($this->ai([true, 1, false, 'a', true]), 'bool');
        $result = iterator_to_array($it, false);
        $this->assertSame([true, false, true], $result);
    }

    public function testOfTypeArray(): void
    {
        $it = new OfTypeIterator($this->ai([1, [1, 2], 'a', [3]]), 'array');
        $result = iterator_to_array($it, false);
        $this->assertSame([[1, 2], [3]], $result);
    }

    public function testOfTypeUnionType(): void
    {
        $it = new OfTypeIterator($this->ai([1, 'a', 2.5, true, [1]]), 'int|float');
        $result = iterator_to_array($it, false);
        $this->assertSame([1, 2.5], $result);
    }

    public function testOfTypeCallable(): void
    {
        $it = new OfTypeIterator($this->ai([1, 'a', 2, 'b', 3]), fn($v) => is_int($v) && $v > 1);
        $result = iterator_to_array($it, false);
        $this->assertSame([2, 3], $result);
    }

    public function testOfTypeNull(): void
    {
        $it = new OfTypeIterator($this->ai([1, null, 'a', null, 2]), 'null');
        $result = iterator_to_array($it, false);
        $this->assertSame([null, null], $result);
    }

    public function testOfTypeEmpty(): void
    {
        $it = new OfTypeIterator($this->ai([]), 'int');
        $this->assertSame([], iterator_to_array($it, false));
    }

    // ---- OfTypeIterator: type-expression parser (F.6, eval'siz) -----------

    public function testOfTypeAliasKeywords(): void
    {
        // Alias anahtar kelimeler eski eval surumuyle birebir esdeger.
        $this->assertSame([1], iterator_to_array(new OfTypeIterator($this->ai([1, 'a']), 'integer'), false));
        $this->assertSame([2.5], iterator_to_array(new OfTypeIterator($this->ai([1, 2.5]), 'double'), false));
        $this->assertSame([true, false], iterator_to_array(new OfTypeIterator($this->ai([true, 1, false]), 'boolean'), false));
    }

    public function testOfTypeMixedMatchesEverything(): void
    {
        $this->assertSame([1, 'a', null, true], iterator_to_array(new OfTypeIterator($this->ai([1, 'a', null, true]), 'mixed'), false));
    }

    public function testOfTypeTrueFalseLiterals(): void
    {
        $this->assertSame([true], iterator_to_array(new OfTypeIterator($this->ai([true, false, 1, 0]), 'true'), false));
        $this->assertSame([false], iterator_to_array(new OfTypeIterator($this->ai([true, false, 1, 0]), 'false'), false));
    }

    public function testOfTypeNullableQuestionSyntax(): void
    {
        // "?int" = "null|int" sozdusumu (eski surumla esdeger).
        $this->assertSame([1, null], iterator_to_array(new OfTypeIterator($this->ai([1, null, 'a']), '?int'), false));
    }

    public function testOfTypeIntersection(): void
    {
        // "&" kesim: her iki koldan da gecen ogeler.
        $this->assertSame([true, [1]], iterator_to_array(new OfTypeIterator($this->ai([true, 'a', [1]]), 'bool|array&iterable'), false));
    }

    public function testOfTypeIntersectionPrecedenceOverUnion(): void
    {
        // "&" "|" uzerinden baskindir: "int|bool&string" = "int|(bool&string)".
        $this->assertSame([1], iterator_to_array(new OfTypeIterator($this->ai([1, true, 'a']), 'int|bool&string'), false));
    }

    public function testOfTypeParenthesizedGroups(): void
    {
        // Gruplama onceligi degistirir: "(int|bool)&string" hicbir sey esimsemez.
        $this->assertSame([], iterator_to_array(new OfTypeIterator($this->ai([1, true, 'a']), '(int|bool)&string'), false));
        // Parantezli tek yaprak: "(int)".
        $this->assertSame([1], iterator_to_array(new OfTypeIterator($this->ai([1, 'a']), '(int)'), false));
    }

    public function testOfTypeClassInterfaceEnum(): void
    {
        // Instance aynisi: girdi ve beklenen AYNI nesne (ofType nesneyi kopyalamaz).
        $kvp = new \Gek\Collections\Utils\KeyValuePair(0, 1);
        $this->assertSame(
            [$kvp],
            iterator_to_array(new OfTypeIterator($this->ai([1, $kvp]), 'Gek\Collections\Utils\KeyValuePair'), false)
        );
        $ai2 = new \ArrayIterator([]);
        $this->assertSame([$ai2], iterator_to_array(new OfTypeIterator($this->ai([1, $ai2]), 'ArrayIterator'), false));
    }

    public function testOfTypeUnknownTypeThrows(): void
    {
        $this->expectException(GekInvalidArgument::class);
        new OfTypeIterator($this->ai([1]), 'no_such_type_xyz');
    }

    public function testOfTypeEmptyExpressionThrows(): void
    {
        $this->expectException(GekInvalidArgument::class);
        new OfTypeIterator($this->ai([1]), '   ');
    }

    public function testOfTypeDoublePipeThrows(): void
    {
        // Eski eval surumunde bu ifade FATAL CompileError veriyordu (is_int($i) ||  ||  is_float($i)).
        $this->expectException(GekInvalidArgument::class);
        new OfTypeIterator($this->ai([1, 2.5]), 'int||float');
    }

    public function testOfTypeTruncatedUnionThrows(): void
    {
        $this->expectException(GekInvalidArgument::class);
        new OfTypeIterator($this->ai([1]), 'int|');
    }

    public function testOfTypeLeadingPipeThrows(): void
    {
        $this->expectException(GekInvalidArgument::class);
        new OfTypeIterator($this->ai([1]), '|int');
    }

    public function testOfTypeUnbalancedParenThrows(): void
    {
        $this->expectException(GekInvalidArgument::class);
        new OfTypeIterator($this->ai([1]), '(int');
    }

    public function testOfTypeTrailingParenThrows(): void
    {
        $this->expectException(GekInvalidArgument::class);
        new OfTypeIterator($this->ai([1]), 'int)');
    }

    // ---- ReverseIterator -------------------------------------------------

    public function testReverseIteratorBasic(): void
    {
        $it = new ReverseIterator($this->ai([1, 2, 3, 4]));
        $result = iterator_to_array($it, false);
        $this->assertSame([4, 3, 2, 1], $result);
    }

    public function testReverseIteratorPreservesKeys(): void
    {
        $it = new ReverseIterator($this->ai(['a' => 1, 'b' => 2, 'c' => 3]));
        $result = iterator_to_array($it, true);
        $this->assertSame(['c' => 3, 'b' => 2, 'a' => 1], $result);
    }

    public function testReverseIteratorEmpty(): void
    {
        $it = new ReverseIterator($this->ai([]));
        $this->assertSame([], iterator_to_array($it, false));
    }

    public function testReverseIteratorSingle(): void
    {
        $it = new ReverseIterator($this->ai([42]));
        $this->assertSame([42], iterator_to_array($it, false));
    }

    // ---- TakeLastIterator ------------------------------------------------

    public function testTakeLastIteratorBasic(): void
    {
        $it = new TakeLastIterator($this->ai([1, 2, 3, 4, 5]), 3);
        $result = iterator_to_array($it, false);
        $this->assertSame([3, 4, 5], $result);
    }

    public function testTakeLastIteratorAll(): void
    {
        $it = new TakeLastIterator($this->ai([1, 2]), 10);
        $result = iterator_to_array($it, false);
        $this->assertSame([1, 2], $result);
    }

    public function testTakeLastIteratorZero(): void
    {
        $it = new TakeLastIterator($this->ai([1, 2, 3]), 0);
        $this->assertSame([], iterator_to_array($it, false));
    }

    public function testTakeLastIteratorEmpty(): void
    {
        $it = new TakeLastIterator($this->ai([]), 3);
        $this->assertSame([], iterator_to_array($it, false));
    }

    public function testTakeLastIteratorSingle(): void
    {
        $it = new TakeLastIterator($this->ai([42]), 1);
        $this->assertSame([42], iterator_to_array($it, false));
    }

    // ---- SkipLastIterator ------------------------------------------------

    public function testSkipLastIteratorBasic(): void
    {
        $it = new SkipLastIterator($this->ai([1, 2, 3, 4, 5]), 2);
        $result = iterator_to_array($it, false);
        $this->assertSame([1, 2, 3], $result);
    }

    public function testSkipLastIteratorAll(): void
    {
        $it = new SkipLastIterator($this->ai([1, 2]), 10);
        $this->assertSame([], iterator_to_array($it, false));
    }

    public function testSkipLastIteratorZero(): void
    {
        $it = new SkipLastIterator($this->ai([1, 2, 3]), 0);
        $result = iterator_to_array($it, false);
        $this->assertSame([1, 2, 3], $result);
    }

    public function testSkipLastIteratorEmpty(): void
    {
        $it = new SkipLastIterator($this->ai([]), 2);
        $this->assertSame([], iterator_to_array($it, false));
    }

    // ---- IterableSorter --------------------------------------------------

    public function testIterableSorterBasic(): void
    {
        $elements = [
            new KeyValuePair(0, 30),
            new KeyValuePair(1, 10),
            new KeyValuePair(2, 20),
        ];

        $sorter = new IterableSorter(null, Comparer::Default(), false, null);
        $map = $sorter->sort($elements, 3);

        // Sıralı değerler: 10(idx1), 20(idx2), 30(idx0)
        $this->assertSame([1, 2, 0], $map->toArray());
    }

    public function testIterableSorterDescending(): void
    {
        $elements = [
            new KeyValuePair(0, 10),
            new KeyValuePair(1, 30),
            new KeyValuePair(2, 20),
        ];

        $sorter = new IterableSorter(null, Comparer::Default(), true, null);
        $map = $sorter->sort($elements, 3);

        // Azalan: 30(idx1), 20(idx2), 10(idx0)
        $this->assertSame([1, 2, 0], $map->toArray());
    }

    public function testIterableSorterWithKeySelector(): void
    {
        $elements = [
            new KeyValuePair(0, ['name' => 'Charlie']),
            new KeyValuePair(1, ['name' => 'Alice']),
            new KeyValuePair(2, ['name' => 'Bob']),
        ];

        $sorter = new IterableSorter(
            fn($v) => $v['name'],
            Comparer::Default(),
            false,
            null
        );
        $map = $sorter->sort($elements, 3);

        // Alfabetik: Alice(idx1), Bob(idx2), Charlie(idx0)
        $this->assertSame([1, 2, 0], $map->toArray());
    }

    public function testIterableSorterMultiLevel(): void
    {
        $elements = [
            new KeyValuePair(0, ['dept' => 'IT', 'name' => 'Zara']),
            new KeyValuePair(1, ['dept' => 'IT', 'name' => 'Ali']),
            new KeyValuePair(2, ['dept' => 'HR', 'name' => 'Mehmet']),
            new KeyValuePair(3, ['dept' => 'HR', 'name' => 'Ayşe']),
        ];

        // Birincil: dept (artan), İkincil: name (artan)
        $second = new IterableSorter(fn($v) => $v['name'], Comparer::Default(), false, null);
        $first = new IterableSorter(fn($v) => $v['dept'], Comparer::Default(), false, $second);

        $map = $first->sort($elements, 4);

        // HR:Ayşe(3), HR:Mehmet(2), IT:Ali(1), IT:Zara(0)
        $this->assertSame([3, 2, 1, 0], $map->toArray());
    }

    public function testIterableSorterEmpty(): void
    {
        $sorter = new IterableSorter(null, Comparer::Default(), false, null);
        $map = $sorter->sort([], 0);
        $this->assertSame(0, $map->count());
    }

    public function testIterableSorterSingle(): void
    {
        $elements = [new KeyValuePair(0, 42)];
        $sorter = new IterableSorter(null, Comparer::Default(), false, null);
        $map = $sorter->sort($elements, 1);
        $this->assertSame([0], $map->toArray());
    }

    // ---- Iterator rewind / reusability -----------------------------------

    public function testSortIteratorRewindable(): void
    {
        $it = new SortIterator($this->ai([3, 1, 2]));
        $first = iterator_to_array($it, false);
        $second = iterator_to_array($it, false);
        $this->assertSame($first, $second);
    }

    public function testReverseIteratorRewindable(): void
    {
        $it = new ReverseIterator($this->ai([1, 2, 3]));
        $first = iterator_to_array($it, false);
        $second = iterator_to_array($it, false);
        $this->assertSame($first, $second);
    }

    public function testDistinctIteratorRewindable(): void
    {
        $it = new DistinctIterator($this->ai([1, 1, 2, 2, 3]));
        $first = iterator_to_array($it, false);
        $second = iterator_to_array($it, false);
        $this->assertSame($first, $second);
        $this->assertSame([1, 2, 3], $first);
    }

    public function testOfTypeIteratorRewindable(): void
    {
        $it = new OfTypeIterator($this->ai([1, 'a', 2, 'b']), 'int');
        $first = iterator_to_array($it, false);
        $second = iterator_to_array($it, false);
        $this->assertSame($first, $second);
        $this->assertSame([1, 2], $first);
    }
}
