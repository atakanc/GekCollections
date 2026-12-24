<?php

namespace Gek\Collections\Tests\Enumerables;

use ArrayIterator;
use Gek\Collections\Comparer;
use Gek\Collections\Enumerables\Iterators\CachedIterator;
use Gek\Collections\Enumerables\Iterators\ChunkIterator;
use Gek\Collections\Enumerables\Iterators\DistinctIterator;
use Gek\Collections\Enumerables\Iterators\OfTypeIterator;
use Gek\Collections\Enumerables\Iterators\OrderedIterator;
use Gek\Collections\Enumerables\Iterators\ReverseIterator;
use Gek\Collections\Enumerables\Iterators\ShuffleIterator;
use Gek\Collections\Enumerables\Iterators\TakeLastIterator;
use Gek\Collections\Enumerables\Iterators\UnionByIterator;
use Gek\Collections\Enumerables\Iterators\UnionIterator;
use Gek\Collections\Enumerables\Iterators\SkipLastIterator;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidArgumentException as GekInvalidArgument;
use PHPUnit\Framework\TestCase;

/**
 * Iterator birim testleri: OrderedIterator (F.27-G3 YENI siralama motoru),
 * ShuffleIterator, ChunkIterator, DistinctIterator, OfTypeIterator,
 * ReverseIterator, TakeLastIterator, SkipLastIterator.
 *
 * F.27-G3 test gocunden not: ESKI SortIterator (asort/ksort + array_reverse)
 * ve IterableSorter (ozel quickSort + SplFixedArray + KeyValuePair) KALKTI;
 * kilitleri SİLINMEDI — YENI OrderedIterator motoruna göçürüldü. Iki
 * yon degisikliği bilincli (kullanici karari 13.11, DECISIONS 2.28):
 *  1) sortDesc tie davranisi: ESKI array_reverse tie grubunu da cevirmisti;
 *     YENI stabil (tie giris sirasi her yonde korunur) — kilit tersine
 *     cevrildi + pozitif kontrol asagida.
 *  2) Varsayilan comparer: ESKI Comparer::Default() (culture-aware) yerine
 *     Comparer::invariant() — deterministik sira.
 */
class IteratorUnitTest extends TestCase
{
    private function ai(array $arr): ArrayIterator
    {
        return new ArrayIterator($arr);
    }

    /** F.23 D-b: bos generator — rewind'i ilk denemede kapanir (bug fitili). */
    private function genEmpty(): \Generator
    {
        yield from [];
    }

    /** F.23 D-b: dolu generator — tuketimden sonra geri sarilamaz. */
    private function genFull(): \Generator
    {
        yield 1;
        yield 2;
        yield 3;
    }

    // ---- OrderedIterator (F.27-G3 YENI siralama motoru) -------------------
    // ESKI SortIterator kilitleri buraya göçtü (kilit SILINMEZ kurali).

    /** @requires extension intl */
    public function testOrderedIteratorAscending(): void
    {
        $it = new OrderedIterator($this->ai([3, 1, 2]), null, null, false);
        $result = iterator_to_array($it, false);
        $this->assertSame([1, 2, 3], $result);
    }

    /** @requires extension intl */
    public function testOrderedIteratorDescending(): void
    {
        $it = new OrderedIterator($this->ai([1, 3, 2]), null, null, true);
        $result = iterator_to_array($it, false);
        $this->assertSame([3, 2, 1], $result);
    }

    /** @requires extension intl */
    public function testOrderedIteratorWithCompareFn(): void
    {
        // ESKI uasort compareFn semantigi: callable (deger, deger) alir;
        // YENI motor Comparer::normalize ile CallableComparer'a sarar.
        $it = new OrderedIterator(
            $this->ai(['bbb', 'a', 'cc']),
            null,
            static fn($a, $b): int => strlen($a) <=> strlen($b),
            false
        );
        $result = iterator_to_array($it, false);
        $this->assertSame(['a', 'cc', 'bbb'], $result);
    }

    /** @requires extension intl */
    public function testOrderedIteratorKeySort(): void
    {
        // ESKI SortIterator keySort modu (ksort) -> orderByKey motor karsiligi:
        // selector anahtari dondurur.
        $it = new OrderedIterator(
            $this->ai(['c' => 3, 'a' => 1, 'b' => 2]),
            static fn($v, $k) => $k,
            null,
            false
        );
        $result = iterator_to_array($it, true);
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $result);
    }

    /** @requires extension intl */
    public function testOrderedIteratorKeySortDesc(): void
    {
        $it = new OrderedIterator(
            $this->ai(['a' => 1, 'b' => 2, 'c' => 3]),
            static fn($v, $k) => $k,
            null,
            true
        );
        $result = iterator_to_array($it, true);
        $this->assertSame(['c' => 3, 'b' => 2, 'a' => 1], $result);
    }

    /** @requires extension intl */
    public function testOrderedIteratorEmpty(): void
    {
        $it = new OrderedIterator($this->ai([]), null, null, false);
        $this->assertSame([], iterator_to_array($it, false));
    }

    /** @requires extension intl */
    public function testOrderedIteratorSingle(): void
    {
        $it = new OrderedIterator($this->ai([42]), null, null, false);
        $this->assertSame([42], iterator_to_array($it, false));
    }

    /** @requires extension intl */
    public function testOrderedIteratorPreservesKeys(): void
    {
        $it = new OrderedIterator($this->ai(['x' => 3, 'y' => 1, 'z' => 2]), null, null, false);
        $result = iterator_to_array($it, true);
        $this->assertSame(['y' => 1, 'z' => 2, 'x' => 3], $result);
    }

    /** @requires extension intl */
    public function testOrderedIteratorStableTieAscending(): void
    {
        // Stabilite sozlesmesi: tie-break $i1-$i2 total order; giris sirasi
        // korunur. ESKI kapidan bagimsizlik kilidi.
        $it = new OrderedIterator(
            $this->ai(['a' => 1, 'b' => 1, 'c' => 1, 'd' => 0]),
            null,
            null,
            false
        );
        $this->assertSame(
            ['d' => 0, 'a' => 1, 'b' => 1, 'c' => 1],
            iterator_to_array($it, true)
        );
    }

    /** @requires extension intl */
    public function testOrderedIteratorStableTieDescendingReversedLock(): void
    {
        // YON DEGISTI (kilit tersine cevrildi + pozitif kontrol): ESKI
        // SortIterator desc'te array_reverse kullaniyordu ve tie grubunu da
        // cevirmisti (['c'=>1,'b'=>1,'a'=>1,'d'=>0]). YENI motor stabil:
        // tie giris sirasi her yonde korunur (probe kaydi
        // workspace/g3_eski_baseline.json vs g3_yeni.json, "sortDesc() tie").
        $it = new OrderedIterator(
            $this->ai(['a' => 1, 'b' => 1, 'c' => 1, 'd' => 0]),
            null,
            null,
            true
        );
        $result = iterator_to_array($it, true);
        // Pozitif kontrol 1: azalan deger sirasi.
        $this->assertSame(['a' => 1, 'b' => 1, 'c' => 1, 'd' => 0], $result);
        // Pozitif kontrol 2: tie grubu (a,b,c) giris sirasiyla geldi —
        // array_reverse davranisi ([c,b,a]) URETILMEDI.
        $this->assertSame(['a', 'b', 'c'], array_slice(array_keys($result), 0, 3));
    }

    /** @requires extension intl */
    public function testOrderedIteratorFindCountInherits(): void
    {
        // Sayim kisa yolu: siralama sayimi korur.
        $it = new OrderedIterator([3, 1, 2], null, null, false);
        $this->assertSame(3, $it->findCount());
    }

    /** @requires extension intl */
    public function testOrderedIteratorReversedIsNull(): void
    {
        // Yon-bagimli motor: ters akis kisayolu YOK (varsayilan null).
        $it = new OrderedIterator([3, 1, 2], null, null, false);
        $this->assertNull($it->reversed());
    }

    public function testOrderedIteratorDefaultComparerIsOrdinal(): void
    {
        // KARAR (kullanici karari 23.12.2026, F.35): varsayilan fallback
        // Comparer::ordinal(). Eski kilit invariant() idi (13.11 karari:
        // platform-bagimli culture yerine ICU 'und').
        //
        // AYIRICI VAKA: 'B' (0x42) ile 'a' (0x61). Ordinal bayt sirasinda
        // 'B' once gelir; ICU kolasyonunda 'a' once gelir. Eski kilit ('i'
        // vs 'ı') iki modda ayni sonucu verdigi icin varsayilan degisikligini
        // YAKALAMIYORDU — 10 test kirmiziya dustugu halde bu test yesil kaldi.
        $it = new OrderedIterator(['a', 'B'], null, null, false);
        $this->assertSame(['B', 'a'], iterator_to_array($it, false));
    }

    /** @requires extension intl */
    public function testOrderedIteratorInvariantComparerSortsAlphabetically(): void
    {
        // Ayni girdi, invariant() ile: ICU kolasyonu 'a' < 'B'. Ordinal
        // varsayilanindan FARKLI — yukaridaki kilidin gercekten ayirici
        // oldugunu kanitlayan karsit vaka.
        $it = new OrderedIterator(['a', 'B'], null, Comparer::invariant(), false);
        $this->assertSame(['a', 'B'], iterator_to_array($it, false));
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

    public function testReverseIteratorEmptyGeneratorRewindable(): void
    {
        // F.23 D-b (kesif R2): bos generator kaynak 2x tuketimde bos akis
        // uretir — tampon yolu rewind'i kirilgan noktada tekrar denemez
        // (bos generator'un rewind'i PHP'de tekrarlanabilir, kapali-dolu
        // ayrimi: testReverseIteratorGeneratorSourceSingleConsumption).
        $it = new ReverseIterator($this->genEmpty());
        $first = iterator_to_array($it, false);
        $second = iterator_to_array($it, false);
        $this->assertSame([], $first);
        $this->assertSame([], $second);
    }

    public function testReverseIteratorGeneratorSourceSingleConsumption(): void
    {
        // F.23 D-b tek-tuketim semantigi (Stack testGeneratorSingleConsumption
        // emsali; madde 61: expectException SONDA): tuketilmis generator
        // geri sarilamaz -> Throwable.
        $it = new ReverseIterator($this->genFull());
        $first = iterator_to_array($it, false);
        $this->assertSame([3, 2, 1], $first);
        $this->expectException(\Throwable::class);
        iterator_to_array($it, false);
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

    // ---- UnionIterator (F.23 D-b) -----------------------------------------

    public function testUnionIteratorEmptyGeneratorSource(): void
    {
        // F.23 D-b (madde 62 kardes tarama, E-2 P10 borcu): rewind() kaynagi
        // rewind eder (bos generator KAPANIR); govdedeki `foreach` ikinci
        // rewind denemesiydi -> "Cannot traverse an already closed generator"
        // (kesif P1-P6, Q1-Q5). while-valid kalibiyla bos kaynak akis
        // URETMEDEN kapanir; second tarafi akmaya devam eder.
        $it = new UnionIterator($this->genEmpty(), $this->ai([9, 8]));
        $this->assertSame([9, 8], iterator_to_array($it, false));
    }

    public function testUnionIteratorEmptyGeneratorSecond(): void
    {
        // Kesif P9: ikinci taraf bos generator — ilk taraf saglam akmali.
        $it = new UnionIterator($this->genFull(), $this->genEmpty());
        $this->assertSame([1, 2, 3], iterator_to_array($it, false));
    }

    public function testUnionIteratorBothSidesEmptyGenerator(): void
    {
        $it = new UnionIterator($this->genEmpty(), $this->genEmpty());
        $this->assertSame([], iterator_to_array($it, false));
    }

    public function testUnionIteratorDedupsAcrossSides(): void
    {
        $it = new UnionIterator($this->ai([1, 2, 3]), $this->ai([3, 4]));
        $this->assertSame([1, 2, 3, 4], iterator_to_array($it, false));
    }

    public function testUnionIteratorRewindableWithRewindableSource(): void
    {
        // R7 kilidi: rewind edilebilir kaynakla cift tuketim GECERLI
        // davranistir (hashSet her rewind'ta clear() edilir — icerik ayni).
        $it = new UnionIterator($this->ai([1, 2, 3]), $this->ai([3, 4]));
        $first = iterator_to_array($it, false);
        $second = iterator_to_array($it, false);
        $this->assertSame([1, 2, 3, 4], $first);
        $this->assertSame($first, $second);
    }

    public function testUnionIteratorGeneratorSourceSingleConsumption(): void
    {
        // K3 kilidi: tuketilmis (deger uretmis) generator geri sarilamaz ->
        // Throwable; kütüphanenin tek-tuketim semantigi (Stack emsali;
        // madde 61: expectException SONDA).
        $it = new UnionIterator($this->genFull(), $this->ai([4]));
        $first = iterator_to_array($it, false);
        $this->assertSame([1, 2, 3, 4], $first);
        $this->expectException(\Throwable::class);
        iterator_to_array($it, false);
    }

    // ---- UnionByIterator (F.23 D-b) ---------------------------------------

    public function testUnionByIteratorEmptyGeneratorSource(): void
    {
        // Q1-Q5 kilidi: UnionIterator ile birebir ayni tuzak, birebir ayni
        // kalip (while-valid).
        $it = new UnionByIterator($this->genEmpty(), $this->ai([9, 8]), fn($v) => $v);
        $this->assertSame([9, 8], iterator_to_array($it, false));
    }

    public function testUnionByIteratorEmptyGeneratorSecond(): void
    {
        $it = new UnionByIterator($this->genFull(), $this->genEmpty(), fn($v) => $v);
        $this->assertSame([1, 2, 3], iterator_to_array($it, false));
    }

    public function testUnionByIteratorKeySelectorSemantics(): void
    {
        $it = new UnionByIterator(
            $this->ai(['a', 'b']),
            $this->ai(['A', 'c']),
            fn($v) => strtolower($v)
        );
        $this->assertSame(['a', 'b', 'c'], iterator_to_array($it, false));
    }

    // ---- CachedIterator (F.23 D-b) ----------------------------------------

    public function testCachedIteratorReCacheWithRewindableSource(): void
    {
        // R3/R6 paritesi: rewind edilebilir kaynakta reCache yeniden
        // tamponlar — davranis esdegerligi kilidi.
        $it = new CachedIterator($this->ai([1, 2, 3]));
        $first = iterator_to_array($it, false);
        $it->reCache();
        $second = iterator_to_array($it, false);
        $this->assertSame([1, 2, 3], $first);
        $this->assertSame($first, $second);
    }

    public function testCachedIteratorClearCacheThenRewindRewindableSource(): void
    {
        $it = new CachedIterator($this->ai([1, 2]));
        $first = iterator_to_array($it, false);
        $it->clearCache();
        $this->assertFalse($it->isCached());
        $second = iterator_to_array($it, false);
        $this->assertSame($first, $second);
    }

    public function testCachedIteratorReCacheWithConsumedGeneratorThrows(): void
    {
        // R4/R5 kilidi: tuketilmis generator kaynagi reCache ile yeniden
        // tamponlanamaz -> Throwable (tek-tuketim semantigi). D-b oncesi
        // hata "already closed generator" latent tuzağıydı; simdi acik
        // rewind kaynagindan "already run" — ikisi de Throwable.
        // Madde 61: exception tetigi testin SON ifadesi (reCache() bizzat
        // firlatir, iterator_to_array degil).
        $it = new CachedIterator($this->genFull());
        $first = iterator_to_array($it, false);
        $this->assertSame([1, 2, 3], $first);
        $this->expectException(\Throwable::class);
        $it->reCache();
    }    // ---- IterableSorter --------------------------------------------------
    // F.27-G3: ESKI IterableSorter (ozel quickSort + SplFixedArray +
    // KeyValuePair) KALKTI; motor ici map indeksi assert'leri YENI
    // OrderedIterator'da disa kapali — kilitler DAVRANIS seviyesine
    // göçtü (kilit SILINMEZ kurali; ayni girdi, ayni sirali cikti).

    /** @requires extension intl */
    public function testOrderedIteratorSortsValuesAscending(): void
    {
        // ESKI testIterableSorterBasic karsiligi: [30,10,20] -> [10,20,30].
        $it = new OrderedIterator($this->ai([30, 10, 20]), null, null, false);
        $this->assertSame([10, 20, 30], iterator_to_array($it, false));
    }

    /** @requires extension intl */
    public function testOrderedIteratorSortsValuesDescending(): void
    {
        // ESKI testIterableSorterDescending karsiligi: [10,30,20] -> [30,20,10].
        $it = new OrderedIterator($this->ai([10, 30, 20]), null, null, true);
        $this->assertSame([30, 20, 10], iterator_to_array($it, false));
    }

    /** @requires extension intl */
    public function testOrderedIteratorWithKeySelector(): void
    {
        // ESKI testIterableSorterWithKeySelector karsiligi: name selector,
        // alfabetik Alice, Bob, Charlie.
        $elements = [
            ['name' => 'Charlie'],
            ['name' => 'Alice'],
            ['name' => 'Bob'],
        ];
        $it = new OrderedIterator($elements, static fn(array $v): string => $v['name'], null, false);
        $out = iterator_to_array($it, false);
        $this->assertSame(['Alice', 'Bob', 'Charlie'], array_column($out, 'name'));
    }

    /** @requires extension intl */
    public function testOrderedIteratorMultiLevel(): void
    {
        // ESKI testIterableSorterMultiLevel karsiligi: birincil dept (artan),
        // ikincil name (artan) -> HR:Ayse, HR:Mehmet, IT:Ali, IT:Zara.
        // Zincir: base(dept) -> createOrderedIterator(name).
        $elements = [
            ['dept' => 'IT', 'name' => 'Zara'],
            ['dept' => 'IT', 'name' => 'Ali'],
            ['dept' => 'HR', 'name' => 'Mehmet'],
            ['dept' => 'HR', 'name' => 'Ayse'],
        ];
        $base = new OrderedIterator($elements, static fn(array $v): string => $v['dept'], null, false);
        $two = $base->createOrderedIterator(static fn(array $v): string => $v['name'], null, false);
        $out = iterator_to_array($two, false);
        $this->assertSame(
            [['dept' => 'HR', 'name' => 'Ayse'], ['dept' => 'HR', 'name' => 'Mehmet'],
             ['dept' => 'IT', 'name' => 'Ali'], ['dept' => 'IT', 'name' => 'Zara']],
            $out
        );
    }

    /** @requires extension intl */
    public function testOrderedIteratorMultiLevelMixedDirections(): void
    {
        // ESKI compareKeys yon semantigi: descending YALNIZ kendi katmanina
        // uygulanir; esitlikte sonraki katmana gecilir. dept artan + name
        // azalan -> HR:Mehmet, HR:Ayse, IT:Zara, IT:Ali.
        $elements = [
            ['dept' => 'IT', 'name' => 'Zara'],
            ['dept' => 'IT', 'name' => 'Ali'],
            ['dept' => 'HR', 'name' => 'Mehmet'],
            ['dept' => 'HR', 'name' => 'Ayse'],
        ];
        $base = new OrderedIterator($elements, static fn(array $v): string => $v['dept'], null, false);
        $two = $base->createOrderedIterator(static fn(array $v): string => $v['name'], null, true);
        $out = iterator_to_array($two, false);
        $this->assertSame(
            [['dept' => 'HR', 'name' => 'Mehmet'], ['dept' => 'HR', 'name' => 'Ayse'],
             ['dept' => 'IT', 'name' => 'Zara'], ['dept' => 'IT', 'name' => 'Ali']],
            $out
        );
    }

    // ---- IterableSorter göçü (F.27-G3) -----------------------------------
    // ESKI IterableSorter kilitleri yukaridaki OrderedIterator bolumunde
    // davranis seviyesine göctü (testOrderedIteratorEmpty/Single dahil);
    // burada yinelenen test TANIMLANMAZ (redeclare fatal).
    // ---- ShuffleIterator (F.27-G3 yeni yuzey) -----------------------------
    public function testShuffleIteratorPreservesPairs(): void
    {
        // Karistirma deger-anahtar ciftlerini BIRLIKTE tasir (KAE kilidi).
        $src = ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5];
        $it = new ShuffleIterator($src);
        $out = iterator_to_array($it, true);
        // Icerik ayni (anahtar => deger ciftleri), sira rastgele.
        $expected = $src;
        ksort($expected);
        $actual = $out;
        ksort($actual);
        // Sira rastgele, icerik (anahtar=>deger ciftleri) birebir korunur.
        $this->assertSame($expected, $actual);
    }

    public function testShuffleIteratorEmpty(): void
    {
        $it = new ShuffleIterator([]);
        $this->assertSame([], iterator_to_array($it, true));
    }

    public function testShuffleIteratorFindCountInherits(): void
    {
        $it = new ShuffleIterator([1, 2, 3]);
        $this->assertSame(3, $it->findCount());
    }

    public function testShuffleIteratorReversedIsNull(): void
    {
        // Yon-bagli motor: karistirilmis akisin tersi farkli rastgelelik.
        $it = new ShuffleIterator([1, 2, 3]);
        $this->assertNull($it->reversed());
    }

    public function testShuffleIteratorStatelessDoubleConsumption(): void
    {
        // DURUM TASIMAZ: ayni ornek iki kez okunabilir; her okuma TAZE
        // tampon kurar (icerik sabit, sira rastgele). Sira-duyarsiz kilit:
        // iki okumanin icerigi (anahtar=>deger) birebir ayni olmali.
        $it = new ShuffleIterator(['a' => 1, 'b' => 2, 'c' => 3]);
        $first = iterator_to_array($it, true);
        $second = iterator_to_array($it, true);
        ksort($first);
        ksort($second);
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $first);
        $this->assertSame($first, $second);
    }

    // ---- Iterator rewind / reusability -----------------------------------

    /** @requires extension intl */
    public function testOrderedIteratorRewindable(): void
    {
        // ESKI testSortIteratorRewindable karsiligi: YENI OrderedIterator
        // durum TASIMAZ; getIterator her cagrida kaynagi yeniden tamponlar.
        $it = new OrderedIterator($this->ai([3, 1, 2]), null, null, false);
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
