<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Comparer;
use Gek\Collections\CallableComparer;
use Gek\Collections\ComparisonEqualityComparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Exceptions\NotSupportedException;
use Gek\Collections\SortedSet;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * F.12 (2026-10-12) — `SortedSet<T>` (sıralı native array + binary search
 * motoru; karar: `phases/F.12-ordered-sorted.md` D-A..D-E).
 *
 * SIRALAMA SIRASI sozlesmesi: testler TAM SIRAYI `assertSame` ile
 * dogrular (`assertEqualsCanonicalizing` KULLANILMAZ — sorted
 * koleksiyonda sira = ozu).
 */
final class SortedSetTest extends TestCase
{

    #region ctor / default comparer

    /** @requires extension intl */
    public function testConstructEmptyAndDefaultComparer(): void
    {
        $s = new SortedSet();
        $this->assertSame(0, $s->count());
        $this->assertInstanceOf(Comparer::class, $s->getComparer());
        // default = Comparer::invariant() (D-B): deterministik root 'und'
        $this->assertSame(0, $s->getComparer()->compare('a', 'a'));
        $this->assertSame(-1, $s->getComparer()->compare('a', 'b'));
    }

    /** @requires extension intl */
    public function testConstructFromIterableSortsAndDedupes(): void
    {
        $s = new SortedSet([3, 1, 2, 3, 1, 5]);
        $this->assertSame(4, $s->count());
        $this->assertSame([1, 2, 3, 5], $s->toArray());
    }

    /** @requires extension intl */
    public function testConstructFromGenerator(): void
    {
        $gen = (static function (): iterable {
            yield 4;
            yield 2;
            yield 3;
            yield 2;
        })();
        $s = new SortedSet($gen);
        $this->assertSame([2, 3, 4], $s->toArray());
    }

    /** @requires extension intl */
    public function testConstructWithCustomComparer(): void
    {
        // (uzunluk, sonra deger) — TOTAL ordering (D-B esitlik = compare()===0;
        // sadece-uzunluk comparer'da 'b' ve 'd' AYNI uye olacakti — dedup dogru calisir)
        $byLength = new class implements ComparerInterface {
            #[\Override]
            public function compare(mixed $a, mixed $b): int
            {
                $la = strlen((string) $a);
                $lb = strlen((string) $b);
                $cmp = $la <=> $lb;
                return $cmp !== 0 ? $cmp : strcmp((string) $a, (string) $b);
            }

            #[\Override]
            public function __invoke(mixed $a, mixed $b): int
            {
                return $this->compare($a, $b);
            }
        };
        $s = new SortedSet(['aa', 'b', 'ccc', 'd'], $byLength);
        // sira = [b,d,aa,ccc] (uzunluk: 1,1,2,3); esit uzunlukta girdi sirasi (PHP 8+ usort kararli/stable)
        $this->assertSame(['b', 'd', 'aa', 'ccc'], $s->toArray());
        $this->assertSame(3, $s->removeWhere(static fn(string $x): bool => strlen($x) < 3));
        $this->assertSame(['ccc'], $s->toArray());
    }

    /** @requires extension intl */
    public function testConstructWithCallableComparerWraps(): void
    {
        // Madde 2.11: siralama tarafinda ctor callable kabul eder ve onu
        // otomatik CallableComparer'a sarar; saklanan alan yine
        // ComparerInterface kalir.
        $byLength = static fn(string $a, string $b): int => strlen($a) <=> strlen($b);
        $s = new SortedSet(['ccc', 'a', 'bb'], $byLength);
        $this->assertInstanceOf(CallableComparer::class, $s->getComparer());
        $this->assertSame(['a', 'bb', 'ccc'], $s->toArray());
    }

    /** @requires extension intl */
    public function testConstructWithNamedCallable(): void
    {
        // Isimli callable da desteklenir (closure zorunlu degil) —
        // CallableComparerTest::testAcceptsNonClosureCallable'un ctor ayagi.
        $s = new SortedSet(['b', 'a', 'c'], 'strcmp');
        $this->assertInstanceOf(CallableComparer::class, $s->getComparer());
        $this->assertSame(['a', 'b', 'c'], $s->toArray());
    }

    /** @requires extension intl */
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
        $s = new SortedSet(['a', 'b', 'c'], $comparer);
        $this->assertSame($comparer, $s->getComparer(), 'instanceof once kazanir: sarilma yok');
        $this->assertSame(['c', 'b', 'a'], $s->toArray());
    }

    /** @requires extension intl */
    public function testCallableComparerCollectionNotSerializable(): void
    {
        // Madde 3.9'un tip-seviyesi kilidi: callable ile kurulan koleksiyon
        // serilestirilemez — serialize() fail-fast NotSupportedException.
        $s = new SortedSet([1, 2, 3], static fn(int $a, int $b): int => $a <=> $b);
        $this->expectException(NotSupportedException::class);
        serialize($s);
    }

    #endregion ctor / default comparer

    #region add / contains / remove (D-B esitlik = compare() === 0)

    /** @requires extension intl */
    public function testAddContainsRemove(): void
    {
        $s = new SortedSet();
        $this->assertTrue($s->addSet(10));
        $this->assertFalse($s->addSet(10));
        $this->assertSame(1, $s->count());

        $s->add(20);
        $s->add(5);
        $this->assertSame(3, $s->count());
        $this->assertSame([5, 10, 20], $s->toArray());

        $this->assertTrue($s->contains(10));
        $this->assertFalse($s->contains(11));

        $this->assertTrue($s->remove(10));
        $this->assertFalse($s->remove(10));
        $this->assertFalse($s->remove(99));
        $this->assertSame([5, 20], $s->toArray());
    }

    /** @requires extension intl */
    public function testAddRange(): void
    {
        $s = new SortedSet([10, 30]);
        $s->addRange([20, 10, 5]);
        $this->assertSame([5, 10, 20, 30], $s->toArray());
    }

    /** @requires extension intl */
    public function testAddRangeSortOnceMergeSemantics(): void
    {
        // F.23 D-a (9b `f6d0566` kalibi): sort-once merge set semantisini
        // birebir korur — mevcut ogeler sessiz atlanir, girdi ici duplicate
        // teklesmez, null uye en basta, anahtarli girdide DEGERLER alinir.
        $s = new SortedSet([1, 2, 3]);
        $s->addRange([2, 3, 4]);
        $this->assertSame([1, 2, 3, 4], $s->toArray());

        $d = new SortedSet();
        $d->addRange([3, 1, 2, 1, 3]);
        $this->assertSame([1, 2, 3], $d->toArray());

        $n = new SortedSet(['b']);
        $n->addRange([null, 'a', 'c']);
        $this->assertSame([null, 'a', 'b', 'c'], $n->toArray());

        $k = new SortedSet();
        $k->addRange(['x' => 5, 'y' => 1, 'z' => 3]);
        $this->assertSame([1, 3, 5], $k->toArray());
    }

    /** @requires extension intl */
    public function testAddRangeComparerClashKeepsExistingValue(): void
    {
        // F.23 D-a: cakismada BU SET'in degeri yasas (addIfNotPresent
        // semantiginin merge karsiligi — mergeTwoSortedUnique `a` tarafini
        // alir). 1 int / 1.0 float invariant comparer'da ayni uye.
        $s = new SortedSet([1]);
        $s->addRange([1.0, 2.0]);
        $this->assertSame(2, $s->count());
        $this->assertIsInt($s->toArray()[0], 'mevcut 1 int korunur, 1.0 float yok sayilir');
    }

    /** @requires extension intl */
    public function testAddRangeIsAtomicOnFailure(): void
    {
        // F.23 D-a atomisite kilidi (9b emsali): girdi ortada patlarsa motor
        // HIC degismez. Eski incremental yol yarisi eklenmis kume birakirdi
        // (kesif T5: [1,2,3] -> [1,2,3,10,20]); sort-once girdiyi motora
        // dokunmadan topladigi icin bu imkânsiz.
        $s = new SortedSet([1, 2, 3]);
        $gen = (static function (): \Generator {
            yield 10;
            yield 20;
            throw new \RuntimeException('boom');
        })();
        try {
            $s->addRange($gen);
            $this->fail('Girdi exceptioni yukari yayilmaliydi.');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }
        $this->assertSame([1, 2, 3], $s->toArray(), 'hata durumunda motor bozulmamis kalmali');
        $this->assertSame(3, $s->count());
    }

    /** @requires extension intl */
    public function testAddRangeSelfGeneratingIterable(): void
    {
        // Kendi-üren generator (E-1/E-2 kalip kilitleri): girdi koleksiyonu
        // referans verse de tuketim sirasi korunur.
        $s = new SortedSet([1, 2, 3]);
        $gen = (static function () use ($s): \Generator {
            yield 10;
            yield 20;
            yield 30;
        })();
        $s->addRange($gen);
        $this->assertSame([1, 2, 3, 10, 20, 30], $s->toArray());
    }

    /** @requires extension intl */
    public function testAddRangeRespectsCustomComparer(): void
    {
        // F.23 D-a: merge BU SET'in comparer'iyla kurulur; ordinal comparer'da
        // buyuk harfler kücüklerden önce gelir, cakisma comparer esitligiyle
        // ölcurülür ('B' tekrari atlanir).
        $s = new SortedSet(['B', 'D'], Comparer::ordinal());
        $s->addRange(['a', 'c', 'B']);
        $this->assertSame(['B', 'D', 'a', 'c'], $s->toArray());
    }

    /** @requires extension intl */
    public function testDedupByComparerNotStrict(): void
    {
        // D-B: esitlik = compare() === 0 → `1` int / `1.0` float / `"1"` string
        // AYNI uye (invariant comparer: PHP <=> sayisal esitlik).
        $s = new SortedSet();
        $this->assertTrue($s->addSet(1));
        $this->assertFalse($s->addSet(1.0), '1.0 float === 1 int (comparer esitlik)');
        $this->assertFalse($s->addSet('1'), '"1" string === 1 (comparer esitlik)');
        $this->assertSame(1, $s->count());
    }

    /** @requires extension intl */
    public function testOrdinalIgnoreCaseComparerDedup(): void
    {
        $s = new SortedSet(null, Comparer::ordinalIgnoreCase());
        $this->assertTrue($s->addSet('I'));
        $this->assertFalse($s->addSet('i'), 'ordinalIgnoreCase: I === i');
        $this->assertSame(1, $s->count());
        $this->assertSame('I', $s->toArray()[0], 'ilk eklenen korunur');
    }

    #endregion add / contains / remove (D-B esitlik = compare() === 0)

    #region null siralamasi + null uye (D-B)

    /** @requires extension intl */
    public function testNullMemberAndOrdering(): void
    {
        $s = new SortedSet();
        $this->assertTrue($s->addSet(null));
        $this->assertTrue($s->addSet(1));
        $this->assertTrue($s->addSet('a'));
        // null TUM non-null degerlerden ONCE (Comparer::compare kurali)
        $this->assertSame([null, 1, 'a'], $s->toArray());
        $this->assertTrue($s->contains(null));
        $this->assertTrue($s->remove(null));
        $this->assertSame([1, 'a'], $s->toArray());
    }

    /** @requires extension intl */
    public function testNullIsFirstOnMixedTypes(): void
    {
        $s = new SortedSet([3, 'b', null, 1, 'a', null, 2]);
        $this->assertSame([null, 1, 2, 3, 'a', 'b'], $s->toArray());
    }

    #endregion null siralamasi + null uye (D-B)

    #region culture comparer (Collator)

    /** @requires extension intl */
    public function testTurkishCultureSortOrder(): void
    {
        $s = new SortedSet(null, Comparer::culture('tr'));
        $words = ['cal', 'cel', 'ceş', 'gel', 'gol', 'göl', 'cafe'];
        $s->addRange($words);
        // TR alfabe: c < ç, g < ğ; "cafe" < "cal" (3. harf: f < l)
        $this->assertSame(['cafe', 'cal', 'cel', 'ceş', 'gel', 'gol', 'göl'], $s->toArray());
    }

    /** @requires extension intl */
    public function testInvariantIsDeterministicAcrossConstructs(): void
    {
        $data = ['banana', 'apple', 'cherry', 'date', 'aardvark'];
        $a = new SortedSet($data);
        $b = new SortedSet($data);
        $this->assertSame($a->toArray(), $b->toArray());
    }

    #endregion culture comparer (Collator)

    #region min / max / getByIndex / indexOf + sinir istisnalari

    /** @requires extension intl */
    public function testMinMax(): void
    {
        $s = new SortedSet([4, 2, 7, 1]);
        $this->assertSame(1, $s->min());
        $this->assertSame(7, $s->max());
    }

    /** @requires extension intl */
    public function testMinMaxEmptyThrows(): void
    {
        $s = new SortedSet();
        $this->expectException(InvalidOperationException::class);
        $s->min();
    }

    /** @requires extension intl */
    public function testGetByIndex(): void
    {
        $s = new SortedSet([10, 20, 30]);
        $this->assertSame(10, $s->getByIndex(0));
        $this->assertSame(20, $s->getByIndex(1));
        $this->assertSame(30, $s->getByIndex(2));
    }

    /** @requires extension intl */
    public function testGetByIndexOutOfRangeThrows(): void
    {
        $s = new SortedSet([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $s->getByIndex(2);
    }

    /** @requires extension intl */
    public function testGetByIndexNegativeThrows(): void
    {
        $s = new SortedSet([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $s->getByIndex(-1);
    }

    /** @requires extension intl */
    public function testIndexOf(): void
    {
        $s = new SortedSet([10, 20, 30]);
        $this->assertSame(0, $s->indexOf(10));
        $this->assertSame(1, $s->indexOf(20));
        $this->assertSame(2, $s->indexOf(30));
        $this->assertSame(-1, $s->indexOf(15));
        $this->assertSame(-1, $s->indexOf(-100));
    }

    #endregion min / max / getByIndex / indexOf + sinir istisnalari

    #region removeWhere

    /** @requires extension intl */
    public function testRemoveWhere(): void
    {
        $s = new SortedSet(range(1, 10));
        $removed = $s->removeWhere(static fn(int $x): bool => $x % 2 === 0);
        $this->assertSame(5, $removed);
        $this->assertSame([1, 3, 5, 7, 9], $s->toArray());
    }

    /** @requires extension intl */
    public function testRemoveWhereNoneMatch(): void
    {
        $s = new SortedSet([1, 2, 3]);
        $removed = $s->removeWhere(static fn(int $x): bool => $x > 100);
        $this->assertSame(0, $removed);
        $this->assertSame([1, 2, 3], $s->toArray());
    }

    #endregion removeWhere

    #region SetInterface sozlesme (tam)

    /** @requires extension intl */
    public function testUnionWithSortedSet(): void
    {
        $a = new SortedSet([1, 3, 5, 7]);
        $b = new SortedSet([2, 3, 6, 8]);
        $a->unionWith($b);
        $this->assertSame([1, 2, 3, 5, 6, 7, 8], $a->toArray());
    }

    /** @requires extension intl */
    public function testUnionWithPlainArray(): void
    {
        $a = new SortedSet([1, 3]);
        $a->unionWith([2, 3, 4]);
        $this->assertSame([1, 2, 3, 4], $a->toArray());
    }

    /** @requires extension intl */
    public function testUnionWithSelfAlias(): void
    {
        $a = new SortedSet([1, 2, 3]);
        $a->unionWith($a);
        $this->assertSame([1, 2, 3], $a->toArray());
    }

    /** @requires extension intl */
    public function testUnionWithDifferentComparerFallsBack(): void
    {
        // F.23 D-a: genel yol da sort-once merge (artik O(m log m + n+m));
        // kume siralamasi BU SET'in siralamasidir — farkli comparer girdisi
        // bu set'in comparer'iyla yeniden siralanarak birlestirilir.
        $a = new SortedSet([1, 3, 5]);
        $b = new SortedSet([2, 4, 6], Comparer::ordinal());
        $a->unionWith($b);
        $this->assertSame([1, 2, 3, 4, 5, 6], $a->toArray());
    }

    /** @requires extension intl */
    public function testUnionWithGeneralPathMatchesFastPath(): void
    {
        // F.23 D-a parite kilidi: ayni-comparer hizli yolu ile genel yol
        // birebir ayni sonucu uretmeli (sort-once merge ortaktir).
        $fast = new SortedSet([1, 3, 5]);
        $fast->unionWith(new SortedSet([2, 3, 4]));
        $general = new SortedSet([1, 3, 5]);
        $general->unionWith([2, 3, 4]);
        $this->assertSame([1, 2, 3, 4, 5], $fast->toArray());
        $this->assertSame($fast->toArray(), $general->toArray());
    }

    /** @requires extension intl */
    public function testUnionWithIsAtomicOnFailure(): void
    {
        // F.23 D-a atomisite kilidi (genel yol): girdi ortada patlarsa motor
        // HIC degismez (eski yol yarisi eklenmis kume birakirdi — kesif T10).
        $a = new SortedSet([1, 2, 3]);
        $gen = (static function (): \Generator {
            yield 10;
            throw new \RuntimeException('boom');
        })();
        try {
            $a->unionWith($gen);
            $this->fail('Girdi exceptioni yukari yayilmaliydi.');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }
        $this->assertSame([1, 2, 3], $a->toArray());
    }

    /** @requires extension intl */
    public function testUnionWithComparerClashKeepsExistingValue(): void
    {
        // F.23 D-a: genel yolda cakismada BU SET'in degeri yasas (T9).
        $a = new SortedSet([1]);
        $a->unionWith([1.0, 2.0]);
        $this->assertSame(2, $a->count());
        $this->assertIsInt($a->toArray()[0]);
    }

    /** @requires extension intl */
    public function testExceptWithSortedSet(): void
    {
        $a = new SortedSet([1, 2, 3, 4, 5]);
        $b = new SortedSet([2, 4, 9]);
        $a->exceptWith($b);
        $this->assertSame([1, 3, 5], $a->toArray());
    }

    /** @requires extension intl */
    public function testExceptWithSelfAlias(): void
    {
        $a = new SortedSet([1, 2]);
        $a->exceptWith($a);
        $this->assertSame(0, $a->count());
    }

    /** @requires extension intl */
    public function testIntersectWithSortedSet(): void
    {
        $a = new SortedSet([1, 3, 5, 7]);
        $b = new SortedSet([3, 5, 6, 8]);
        $a->intersectWith($b);
        $this->assertSame([3, 5], $a->toArray());
    }

    /** @requires extension intl */
    public function testIntersectWithPlainArrayAndGenerator(): void
    {
        $a = new SortedSet([1, 2, 3, 4, 5]);
        $a->intersectWith([4, 5, 6, 4, 7]);
        $this->assertSame([4, 5], $a->toArray());

        $a = new SortedSet([1, 2, 3, 4, 5]);
        $a->intersectWith((static function (): iterable {
            yield 3;
            yield 5;
            yield 9;
        })());
        $this->assertSame([3, 5], $a->toArray());
    }

    /** @requires extension intl */
    public function testIntersectWithEmptyClears(): void
    {
        $a = new SortedSet([1, 2]);
        $a->intersectWith([]);
        $this->assertSame(0, $a->count());

        $a = new SortedSet([1, 2]);
        $a->intersectWith((static function (): iterable {
            yield from [];
        })());
        $this->assertSame(0, $a->count());
    }

    /** @requires extension intl */
    public function testSymmetricExceptWithSortedSet(): void
    {
        $a = new SortedSet([1, 2, 3, 4]);
        $b = new SortedSet([3, 4, 5, 6]);
        $a->symmetricExceptWith($b);
        // (a ∪ b) \ (a ∩ b) = {1,2} ∪ {5,6}
        $this->assertSame([1, 2, 5, 6], $a->toArray());
    }

    /** @requires extension intl */
    public function testSymmetricExceptWithSelfAlias(): void
    {
        $a = new SortedSet([1, 2, 3]);
        $a->symmetricExceptWith($a);
        $this->assertSame(0, $a->count());
    }

    /** @requires extension intl */
    public function testSymmetricExceptWithPlainArray(): void
    {
        $a = new SortedSet([1, 2, 3]);
        $a->symmetricExceptWith([2, 4]);
        // {1,2,3} Δ {2,4} = {1,3,4}
        $this->assertSame([1, 3, 4], $a->toArray());
    }

    /** @requires extension intl */
    public function testIsSubsetOfVariants(): void
    {
        $sub = new SortedSet([2, 4]);
        $super = new SortedSet([1, 2, 3, 4, 5]);

        $this->assertTrue($sub->isSubsetOf($super));
        $this->assertTrue($sub->isProperSubsetOf($super));
        $this->assertFalse($super->isSubsetOf($sub));
        $this->assertFalse($super->isProperSubsetOf($sub));

        // kendine: subset evet, proper HAYIR
        $this->assertTrue($sub->isSubsetOf($sub));
        $this->assertFalse($sub->isProperSubsetOf($sub));

        // bos set her sette subset
        $empty = new SortedSet();
        $this->assertTrue($empty->isSubsetOf($super));
        $this->assertFalse($empty->isProperSubsetOf($empty));

        // array + generator (genel yol)
        $this->assertTrue($sub->isSubsetOf([1, 2, 3, 4]));
        $this->assertTrue($sub->isProperSubsetOf([2, 4, 9]));
        $this->assertFalse($sub->isProperSubsetOf([2, 4]));
    }

    /** @requires extension intl */
    public function testIsSupersetOfVariants(): void
    {
        $sub = new SortedSet([2, 4]);
        $super = new SortedSet([1, 2, 3, 4, 5]);

        $this->assertTrue($super->isSupersetOf($sub));
        $this->assertTrue($super->isProperSupersetOf($sub));
        $this->assertFalse($sub->isSupersetOf($super));
        $this->assertFalse($sub->isProperSupersetOf($super));

        $this->assertTrue($super->isSupersetOf($super));
        $this->assertFalse($super->isProperSupersetOf($super));

        $this->assertTrue($super->isSupersetOf([2, 4]));
        $this->assertTrue($super->isProperSupersetOf([2, 4]));
        $this->assertFalse($super->isProperSupersetOf([1, 2, 3, 4, 5]));
    }

    /** @requires extension intl */
    public function testOverlaps(): void
    {
        $a = new SortedSet([1, 2, 3]);
        $b = new SortedSet([3, 4, 5]);
        $c = new SortedSet([6, 7]);

        $this->assertTrue($a->overlaps($b));
        $this->assertTrue($b->overlaps($a));
        $this->assertFalse($a->overlaps($c));
        $this->assertTrue($a->overlaps([3, 99]));
        $this->assertFalse((new SortedSet())->overlaps([1]));
    }

    /** @requires extension intl */
    public function testSetEquals(): void
    {
        $a = new SortedSet([1, 2, 3]);
        $b = new SortedSet([3, 1, 2]);
        $c = new SortedSet([1, 2]);

        $this->assertTrue($a->setEquals($b));
        $this->assertTrue($b->setEquals($a));
        $this->assertFalse($a->setEquals($c));
        $this->assertFalse($c->setEquals($a));
        $this->assertTrue($a->setEquals([3, 2, 1, 2])); // dup toleransi (set)
        $this->assertTrue($a->setEquals((static function (): iterable {
            yield 1;
            yield 2;
            yield 3;
        })()));
        $this->assertFalse($a->setEquals([]));
    }

    /** @requires extension intl */
    public function testClear(): void
    {
        $s = new SortedSet([1, 2, 3]);
        $s->clear();
        $this->assertSame(0, $s->count());
        $s->add(5); // clear sonrasi yeniden kullanilabilir
        $this->assertSame([5], $s->toArray());
    }

    #endregion SetInterface sozlesme (tam)

    #region __clone bagimsizligi

    /** @requires extension intl */
    public function testCloneIndependence(): void
    {
        $orig = new SortedSet([1, 2, 3, 4]);
        $clone = clone $orig;

        $clone->add(99);
        $this->assertSame([1, 2, 3, 4], $orig->toArray());
        $this->assertSame([1, 2, 3, 4, 99], $clone->toArray());

        $clone->remove(1);
        $this->assertSame([1, 2, 3, 4], $orig->toArray());
        $this->assertSame([2, 3, 4, 99], $clone->toArray());

        // clone'dan clone (ikinci derinlik)
        $clone2 = clone $clone;
        $clone2->clear();
        $this->assertSame([2, 3, 4, 99], $clone->toArray());
        $this->assertSame(0, $clone2->count());
    }

    /**
     * Madde 11 kilidi (F.24): PHP varsayilani dogru klon semantigini bedavaya
     * verir — bu tipte __clone bildirimi OLMAMALI. (LinkedList istisnasi
     * dongusel halka grafigi yuzundedir; burada array motoru COW ile bagimsiz.)
     */
    public function testNoCloneMethodDefined(): void
    {
        $this->assertFalse(
            (new \ReflectionClass(SortedSet::class))->hasMethod('__clone'),
            'SortedSet: COW ile zaten bagimsiz; __clone gereksiz (madde 11).'
        );
    }

    #endregion __clone bagimsizligi

    #region iterator (madde 4.10: SNAPSHOT semantigi)

    /** @requires extension intl */
    public function testIteratorYieldsSortedOrderWithKeys(): void
    {
        $s = new SortedSet([3, 1, 2]);
        $i = 0;
        foreach ($s as $k => $v) {
            $this->assertSame($i, $k, 'key = in-order indeks');
            $i++;
        }
        $this->assertSame(3, $i);
        $this->assertSame([1, 2, 3], array_values(iterator_to_array($s, false)));
    }

    /** @requires extension intl */
    public function testIteratorLiveAddInvisibleToIteration(): void
    {
        // Madde 4.10: SNAPSHOT — iterasyon basladigi andaki görüntüyü gezer;
        // sirasindaki add iterasyona YANSIMAZ (PHP native array semantigi).
        $s = new SortedSet([1, 2, 3, 4, 5]);
        $seen = [];
        foreach ($s as $v) {
            $seen[] = $v;
            if ($v === 2) {
                $s->add(99);
            }
        }
        $this->assertSame([1, 2, 3, 4, 5], $seen, '99 gorulmez (snapshot)');
        $this->assertSame([1, 2, 3, 4, 5, 99], $s->toArray(), 'canli koleksiyon mutasyonu tasiyor');
    }

    /** @requires extension intl */
    public function testIteratorLiveRemoveInvisibleToIteration(): void
    {
        // Silinen eleman snapshot uzerinde gorulmeye devam eder (native unset probe).
        $s = new SortedSet([1, 2, 3, 4, 5]);
        $seen = [];
        foreach ($s as $v) {
            $seen[] = $v;
            if ($v === 3) {
                $s->remove(1);
            }
        }
        $this->assertSame([1, 2, 3, 4, 5], $seen, 'silinen 1 snapshot ta gorulmeye devam eder');
        $this->assertSame([2, 3, 4, 5], $s->toArray());
    }

    /** @requires extension intl */
    public function testIteratorClearDuringWalkCompletesSnapshot(): void
    {
        $s = new SortedSet([1, 2, 3]);
        $seen = [];
        foreach ($s as $v) {
            $seen[] = $v;
            $s->clear();
        }
        $this->assertSame([1, 2, 3], $seen, 'clear snapshot gezintisini bitirmez');
        $this->assertSame(0, $s->count(), 'canli koleksiyon bosaldi');
    }

    /** @requires extension intl */
    public function testIteratorNoMutationCompletes(): void
    {
        $s = new SortedSet([5, 1, 3]);
        $collected = [];
        foreach ($s as $v) {
            $collected[] = $v;
        }
        $this->assertSame([1, 3, 5], $collected);
    }

    /** @requires extension intl */
    public function testNestedForecastsIndependentIterators(): void
    {
        // iki foreach = iki bagimsiz iterator ornegi; her biri kendi rewind
        // anindaki snapshoti gezer (madde 4.10).
        $outer = new SortedSet([1, 2, 3]);
        $inner = new SortedSet([10, 20, 30]);
        $rows = [];
        foreach ($outer as $a) {
            $row = [];
            foreach ($inner as $b) {
                $row[] = $a * 10 + $b;
            }
            $rows[] = $row;
        }
        $this->assertSame(
            [[20, 30, 40], [30, 40, 50], [40, 50, 60]],
            $rows
        );
    }

    /** @requires extension intl */
    public function testGetIteratorFreshGeneratorAndCountChannel(): void
    {
        // F.21-8b (Faz C): getIterator() artik TAZE generator; sayim kanali
        // koleksiyonun kendi count()'u (eski iterator Countable'i degil).
        $s = new SortedSet([1, 2]);
        $it = $s->getIterator();
        $this->assertInstanceOf(\Generator::class, $it);
        $this->assertInstanceOf(\Traversable::class, $it);
        $this->assertSame(2, $s->count());
        // Ayni generator ikinci kez tuketilemez (4.12: taze getIterator sart)
        // — davranis kilidi: ilk tur tam, ikinci tur bos.
        $first = iterator_to_array($it, false);
        $this->assertSame([1, 2], $first);
        $second = iterator_to_array($s->getIterator(), false);
        $this->assertSame([1, 2], $second, 'taze getIterator her zaman calisir');
    }

    public function testIteratorClassRemoved(): void
    {
        // Yuzey kilidi (7b emsali): SortedSetIterator sinifi kaldirildi.
        $this->assertFalse(
            class_exists(\Gek\Collections\Iterators\SortedSetIterator::class),
            'SortedSetIterator sinifi Faz C ile silinmis olmali'
        );
    }

    /** @requires extension intl */
    public function testAsEnumerableDoubleConsumption(): void
    {
        // F.21-8b (M6 kalibi): asEnumerable koleksiyonun KENDISINI sarar —
        // ayni Enumerable uzerinde ard arda iki tuketim taze generator cekir.
        $s = new SortedSet([3, 1, 2]);
        $en = $s->asEnumerable();
        $this->assertSame([1, 2, 3], $en->toArray());
        $this->assertSame([1, 2, 3], $en->toArray());
        // Sayim O(1) kanali: koleksiyonun Countable kapisi.
        $this->assertSame(3, $en->count());
    }

    #endregion iterator (SNAPSHOT)

    #region asEnumerable / toArray

    /** @requires extension intl */
    public function testAsEnumerable(): void
    {
        $s = new SortedSet([3, 1, 2]);
        $this->assertInstanceOf(AsEnumerableInterface::class, $s);
        $this->assertNotInstanceOf(EnumerableInterface::class, $s);
        $en = $s->asEnumerable();
        $this->assertInstanceOf(EnumerableInterface::class, $en);
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(6, $en->sum());
        $this->assertSame(1, $en->first());
        $this->assertSame(3, $en->last());
    }

    /** @requires extension intl */
    public function testToArrayIsSortedSnapshot(): void
    {
        $s = new SortedSet([3, 1, 2]);
        $arr = $s->toArray();
        $this->assertSame([1, 2, 3], $arr);
        $arr[0] = 999; // snapshot: orijinal etkilenmez
        $this->assertSame([1, 2, 3], $s->toArray());
    }

    #endregion asEnumerable / toArray

    #region F.21-8a: 2.12 null-temsil (comparer)

    /** @requires extension intl */
    public function testComparerFieldIsProtectedAndDefaultsToNull(): void
    {
        // 2.12 null-temsil kilidi (OrderedSet/HashSet/OrderedDictionary emsali):
        // alan protected + varsayilan null; "null = default" tek kaynak.
        $ref = new ReflectionProperty(SortedSet::class, '_comparer');
        $this->assertTrue($ref->isProtected(), '_comparer protected olmali');
        $s = new SortedSet();
        $this->assertNull($ref->getValue($s), 'ctor varsayilan: _comparer null olmali');
    }

    /** @requires extension intl */
    public function testExplicitInvariantComparerIsStoredNotReduced(): void
    {
        // F.35 (kullanici karari 23.12.2026): varsayilan siralayici ordinal.
        // invariant() artik varsayilan DEGIL, dolayisiyla null'a indirgenmez —
        // saklanir ve getter ayni singleton'i dondurur. Eski kilit "acik
        // invariant() null'a indirgenir"di; yon degisti, kilit tersine cevrildi.
        $p = new ReflectionProperty(SortedSet::class, '_comparer');
        $s = new SortedSet(null, Comparer::invariant());
        $this->assertSame(Comparer::invariant(), $p->getValue($s));
        $this->assertSame(Comparer::invariant(), $s->getComparer());
    }

    public function testDefaultComparerReducesToNull(): void
    {
        // 2.12 null-temsil: varsayilan karsilastirici ic alanda null durur;
        // getter ordinal singleton'ini dondurur. intl GEREKTIRMEZ.
        $p = new ReflectionProperty(SortedSet::class, '_comparer');
        $s = new SortedSet();
        $this->assertNull($p->getValue($s));
        $this->assertSame(Comparer::ordinal(), $s->getComparer());
    }

    public function testExplicitOrdinalComparerReducesToNull(): void
    {
        // Ordinal artik varsayilan VE singleton: acikca verilse de null'a
        // indirgenir — "null = default" tek kaynak kurali bozulmadi.
        $p = new ReflectionProperty(SortedSet::class, '_comparer');
        $s = new SortedSet(null, Comparer::ordinal());
        $this->assertNull($p->getValue($s));
        $this->assertSame(Comparer::ordinal(), $s->getComparer());
    }

    /** @requires extension intl */
    public function testCustomComparerStoredAndExposed(): void
    {
        // Varsayilan olmayan karsilastirici ayni kimlikle saklanir. F.35
        // sonrasi ordinal varsayilan oldugu icin vaka invariant() uzerinden
        // kuruluyor (ordinal ile varsayilan ayni kimlige indirgeniyor).
        $p = new ReflectionProperty(SortedSet::class, '_comparer');
        $inv = Comparer::invariant();
        $s = new SortedSet(null, $inv);
        $this->assertSame($inv, $p->getValue($s));
        $this->assertSame($inv, $s->getComparer());
    }

    #endregion F.21-8a: 2.12 null-temsil (comparer)

    #region F.21-8a: serialize sozlesmesi (madde 3.2/3.6/3.8/3.9)

    /** @requires extension intl */
    public function testSerializeDefaultSetPayloadShape(): void
    {
        // Varsayilan set: payload ['v'=>1,'d'=>liste]; 'c' ALAN OLARAK YOK
        // (3.9 — default serilestirilmez; 2.12 null-temsil).
        $s = new SortedSet([3, 1, 2]);
        $payload = $s->__serialize();
        $this->assertSame([1, 2, 3], $payload['d']);
        $this->assertSame(1, $payload['v']);
        $this->assertArrayNotHasKey('c', $payload);
    }

    public function testSerializeRoundTripDefault(): void
    {
        // F.21-8 oncesi KIRIK davranisin karsiti: varsayilan karsilastirici
        // payload'a hic girmiyor. F.35: varsayilan ordinal — intl GEREKTIRMEZ,
        // bu yuzden @requires kalkti (varsayilan seti intl'siz makinede de
        // serilestirip okuyabilmeliyiz).
        $s = new SortedSet([3, 1, 2, null]);
        $rt = unserialize(serialize($s));
        $this->assertInstanceOf(SortedSet::class, $rt);
        $this->assertSame([null, 1, 2, 3], $rt->toArray());
        $this->assertSame(Comparer::ordinal(), $rt->getComparer());
    }

    /** @requires extension intl */
    public function testSerializeRoundTripWithOrdinalComparer(): void
    {
        // Ozel comparer NESNE olarak gomulur (3.9); sira semantigi korunur.
        // Round-trip taze ornek uretir (singleton kimlik beklenmez — 3.9
        // belge notu); DOGRULUK semantigi kilitlenir.
        $s = new SortedSet(['B', 'a', 'C'], Comparer::ordinal());
        $rt = unserialize(serialize($s));
        // ordinal: buyuk harf oncede (ASCII) — sira = ['B','C','a']
        $this->assertSame(['B', 'C', 'a'], $rt->toArray());
        $this->assertInstanceOf(Comparer::class, $rt->getComparer());
        $this->assertSame(-1, $rt->getComparer()->compare('B', 'a'));
        // invariant olsaydi sira ['a','B','C'] olurdu — fark kaniti:
        $this->assertNotSame(Comparer::invariant(), $rt->getComparer());
    }

    /** @requires extension intl */
    public function testSerializeRoundTripWithCultureComparer(): void
    {
        // F.21-8a Comparer serilestirilebilirlik: culture etiketi tasinir,
        // Collator uyanista yeniden kurulur (TR siralamasi korunur).
        $s = new SortedSet(['gol', 'cal', 'göl'], Comparer::culture('tr'));
        $rt = unserialize(serialize($s));
        $this->assertSame(['cal', 'gol', 'göl'], $rt->toArray());
        $this->assertSame(0, $rt->getComparer()->compare('a', 'a'));
        $this->assertSame(-1, $rt->getComparer()->compare('c', 'ç'));
    }

    /** @requires extension intl */
    public function testSerializeRoundTripPreservesComparerFastPath(): void
    {
        // Round-trip sonraki kume islemi ayni comparer semantigiyle calisir.
        $s = new SortedSet([1, 3], Comparer::ordinal());
        $rt = unserialize(serialize($s));
        $rt->unionWith(new SortedSet([2, 3], Comparer::ordinal()));
        $this->assertSame([1, 2, 3], $rt->toArray());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function brokenPayloadProvider(): array
    {
        return [
            'v yok' => [['d' => [1, 2]]],
            'd yok' => [['v' => 1]],
            'd dizi degil' => [['v' => 1, 'd' => 'abc']],
            'v string' => [['v' => 'bir', 'd' => [1]]],
            'v desteklenmeyen' => [['v' => 2, 'd' => [1]]],
            'c dizi degil nesne degil' => [['v' => 1, 'd' => [1], 'c' => 'comparer']],
            'c stdClass' => [['v' => 1, 'd' => [1], 'c' => new \stdClass()]],
        ];
    }

    /**
     * @dataProvider brokenPayloadProvider
      * @requires extension intl
     */
    public function testUnserializeRejectsBrokenPayload(array $payload): void
    {
        $this->expectException(InvalidArgumentException::class);
        $s = new SortedSet();
        $s->__unserialize($payload);
    }

    /** @requires extension intl */
    public function testUnserializeRebuildsOrderAndDedupFromScrambledPayload(): void
    {
        // Disaridan carpilmis payload: sort-once + dedup motor degismezlerini
        // mutlak kurar (1/1.0 comparer esitligi ile tek uye).
        $s = new SortedSet();
        $s->__unserialize(['v' => 1, 'd' => [3, 1, 1.0, 2, 3]]);
        $this->assertSame([1, 2, 3], $s->toArray());
    }

    /** @requires extension intl */
    public function testUnserializeInvariantComparerPayloadIsPreserved(): void
    {
        // F.35: invariant() artik varsayilan degil — payload'da geldigi gibi
        // saklanir, null-temsil'e indirgenmez.
        $p = new ReflectionProperty(SortedSet::class, '_comparer');
        $s = new SortedSet();
        $s->__unserialize(['v' => 1, 'd' => [1], 'c' => Comparer::invariant()]);
        $this->assertSame(Comparer::invariant(), $p->getValue($s));
        $this->assertSame(Comparer::invariant(), $s->getComparer());
    }

    public function testUnserializeOrdinalComparerPayloadReducesToNull(): void
    {
        // 3.9 + 2.12: varsayilanla ayni kimlikteki payload null-temsil'e
        // donusur. F.35'te bu vakayi ordinal devraldi (eskiden invariant()).
        $p = new ReflectionProperty(SortedSet::class, '_comparer');
        $s = new SortedSet();
        $s->__unserialize(['v' => 1, 'd' => [1], 'c' => Comparer::ordinal()]);
        $this->assertNull($p->getValue($s));
        $this->assertSame(Comparer::ordinal(), $s->getComparer());
    }

    #endregion F.21-8a: serialize sozlesmesi

    #region F.21-8a: JsonSerializable (madde 3.3)

    /** @requires extension intl */
    public function testJsonSerializeIsListSemantics(): void
    {
        $s = new SortedSet([3, 1, 2]);
        $this->assertSame('[1,2,3]', json_encode($s));
        $this->assertSame(json_encode($s->toArray()), json_encode($s)); // 4.2 parite
    }

    /** @requires extension intl */
    public function testJsonSerializeEmptySet(): void
    {
        $this->assertSame('[]', json_encode(new SortedSet()));
    }

    /** @requires extension intl */
    public function testJsonDoesNotLeakInternalStructure(): void
    {
        // F.21-8 probe P3 karsiti: {"_items":...,"_comparer":{}} sizintasi
        // kalici olarak kapali. F.33: alan adi `items` oldu (prefix kalkti) ve
        // gorunurluk private'a daraldi — kilit yalniz eski adi ararsa artik
        // her durumda gecerli olurdu (zayiflardi), o yuzden prefix'siz hali de
        // aranıyor. Doga anahtari `items`/`comparer` gecirecek tek bir JSON
        // ciktisi yok: jsonSerialize list uretir (madde 4.2/4.11).
        $raw = json_encode(new SortedSet([1, 2], Comparer::ordinal()));
        $this->assertStringNotContainsString('items', $raw);
        $this->assertStringNotContainsString('comparer', $raw);
    }

    #region F.33: iç yapı görünürlüğü (bug 13'ün (a) ayağı)

    /**
     * F.33 (19.12.2026) — bug 13'ün ölçülen hasarının kalıcı kilidi.
     *
     * 18.12 ölçümü: `$s->_items = ['zzz','aaa']` sonrası `contains('a')` false,
     * `min()` 'zzz' — sıralı invariant SESSİZ bozuluyordu (exception yok).
     * Alan artık private: yazma dil seviyesinde Error, motor sağlam kalıyor.
     *
     * NEDEN DİNAMİK İSİM: `$s->items = [...]` doğrudan yazılırsa PHPStan bu
     * satırı statik yakalar ve `composer analyse` KIRMIZI olur (kapı kendi
     * kilidini bozar). Dinamik isim statik analizin göremediği, runtime'da
     * ise aynı `Error`'ı üreten tek yol — ölçüldü: `$p='items'; $s->$p=[...]`
     * → "Cannot access private property" (f33_lock_probe.php B).
     */
    /** @requires extension intl */
    public function testInternalStructureIsPrivateAndNotWritable(): void
    {
        $ref = new ReflectionProperty(SortedSet::class, 'items');
        $this->assertTrue($ref->isPrivate(), 'F.33: items private olmali (bug 13)');
        $this->assertFalse($ref->isPublic(), 'F.33: items public OLAMAZ (bug 13)');

        // Olcum (19.12.2026, dorduncu kapi): ctor'a Comparer::ordinal()
        // vermek YETMIYOR — SortedSet ctor'u null-temsil karsilastirmasi
        // icin her kosulda Comparer::invariant() cagirdigindan intl'siz
        // ortamda NotSupportedException firlatiyor (SortedSet.php:109).
        // Bu, sinifin mevcut sozlesmesi; test de dosyadaki tum SortedSet
        // testleri gibi @requires extension intl tasir.
        $s = new SortedSet(['c', 'a', 'b']);
        // PHPStan dinamik ismi statik goremez (olcumlu: ignore satiri
        // olmadan da analyse yesil) - kapı ignore'suz kaliyor.
        $field = 'items';
        try {
            $s->{$field} = ['zzz', 'aaa'];
            $this->fail('private alana disaridan yazma Error firlatmaliydi');
        } catch (\Error $e) {
            $this->assertStringContainsString('private property', $e->getMessage());
        }

        // Motor saglam kalmali: invariant sessizce bozulamaz.
        $this->assertSame(['a', 'b', 'c'], $s->toArray());
        $this->assertTrue($s->contains('a'));
        $this->assertSame('a', $s->min());
    }

    /**
     * F.33 — DECISIONS 4.5 rename kilidi: `_` prefix kalktı, ad `items`.
     *
     * Eski ad (`_items`) SINIFTA TANIMLI DEGIL. Bu, "eski ad motora ulasir mi"
     * sorusunun asil cevabi: tanimli property olmayan ada yazma PHP 8.5'te
     * yalnizca deprecated dinamik property uretir (motora degil, o nesneye
     * eklenen cop bir alana gider) — yani invariant'a ulasmasi imkansiz.
     *
     * NEDEN YAZMA DENEMESI YOK: deneme PHP 8.5'te E_DEPRECATED uretiyor ve
     * PHPUnit bunu "Deprecations: 1" olarak kapıya yasiyor (olculdu) — kapı
     * kokusu. Ayni iddia tanim uzerinden, koku cikarmadan kilitleniyor.
     * Sinif `#[\\AllowDynamicProperties]` de tasimiyor (asagidaki kontrol).
     */
    /** @requires extension intl */
    public function testLegacyUnderscoreNameIsNotADefinedProperty(): void
    {
        $defined = array_map(
            static fn (ReflectionProperty $p): string => $p->getName(),
            (new ReflectionClass(SortedSet::class))->getProperties()
        );
        $this->assertContains('items', $defined, 'F.33: yeni ad tanimli olmali');
        $this->assertNotContains('_items', $defined, 'F.33: eski ad tanimli KALMAMALI');

        // Dinamik property izni yoksa eski ada yazma motora ulasamaz.
        $this->assertSame(
            [],
            (new ReflectionClass(SortedSet::class))->getAttributes(\AllowDynamicProperties::class),
            'SortedSet dinamik property izni TASIMAMALI'
        );
    }

    #endregion F.33: iç yapı görünürlüğü

    /** @requires extension intl */
    public function testJsonMatchesForeachOrder(): void
    {
        $s = new SortedSet(['b', 'A', 'c'], Comparer::ordinalIgnoreCase());
        $walk = [];
        foreach ($s as $v) {
            $walk[] = $v;
        }
        $this->assertSame(json_encode($walk), json_encode($s));
    }

    #endregion F.21-8a: JsonSerializable

    #region F.21-8a: getEqualityComparer (madde 2.4 ilk uygulayici)

    /** @requires extension intl */
    public function testGetEqualityComparerCompareEquality(): void
    {
        $eq = (new SortedSet([1, 2]))->getEqualityComparer();
        $this->assertInstanceOf(EqualityComparerInterface::class, $eq);
        $this->assertInstanceOf(ComparisonEqualityComparer::class, $eq);
        // compare() === 0 esitligi: 1 / 1.0 / "1" invariant'da esit.
        $this->assertTrue($eq->equalsObjects(1, 1.0));
        $this->assertTrue($eq->equalsObjects('1', 1));
        $this->assertFalse($eq->equalsObjects(1, 2));
        $this->assertTrue($eq(1, 1.0)); // __invoke paritesi
    }

    /** @requires extension intl */
    public function testGetEqualityComparerUsesCollectionComparer(): void
    {
        // ordinalIgnoreCase: 'I' === 'i'; ordinal: 'I' !== 'i'.
        $ci = (new SortedSet(null, Comparer::ordinalIgnoreCase()))->getEqualityComparer();
        $this->assertTrue($ci->equalsObjects('I', 'i'));
        $ord = (new SortedSet(null, Comparer::ordinal()))->getEqualityComparer();
        $this->assertFalse($ord->equalsObjects('I', 'i'));
    }

    /** @requires extension intl */
    public function testGetHashCodeObjectThrows(): void
    {
        // Madde 2.4 KESIN: tutarli hash uretilemez — hash tabanli kullanim
        // fail-fast (toHashSet sessiz veri kaybi tuzaiginin kilidi).
        $eq = (new SortedSet([1]))->getEqualityComparer();
        $this->expectException(NotSupportedException::class);
        $eq->getHashCodeObject('herhangi');
    }

    /** @requires extension intl */
    public function testEqualityComparerIdentitySemantics(): void
    {
        // equals: ayni sinif + sarmalanan comparer === (madde 2.16 CMP tarafi).
        $set = new SortedSet([1]);
        $a = $set->getEqualityComparer();
        $b = $set->getEqualityComparer();
        $this->assertNotSame($a, $b, 'adapter her istekte taze uretilir');
        $this->assertTrue($a->equals($b), 'ayni koleksiyonun adapterlari esit');
        // F.35: varsayilan ordinal oldugu icin "farkli comparer" vakasi
        // artik invariant() ile kuruluyor (ordinal ile varsayilan ayni kimlik,
        // ordinal ile kurulan set ayri kimlik uretmezdi).
        $other = (new SortedSet([1], Comparer::invariant()))->getEqualityComparer();
        $this->assertFalse($a->equals($other), 'farkli comparer -> farkli semantik');
        // getHashCode: equals'in === olcusuyle tutarli (spl_object_id).
        $this->assertSame($a->getHashCode(), $b->getHashCode());
        // Sarilan comparer erisimi.
        $this->assertSame(Comparer::ordinal(), $a->getComparer());
    }

    /** @requires extension intl */
    public function testEqualityComparerSerializeRoundTrip(): void
    {
        $eq = (new SortedSet([1], Comparer::ordinal()))->getEqualityComparer();
        $rt = unserialize(serialize($eq));
        $this->assertInstanceOf(ComparisonEqualityComparer::class, $rt);
        // Kimlik === olcusu round-trip'te korunmaz (taze ornek); SEMANTIK
        // korunur: ordinal 'I' !== 'i', invariant'dan farkli.
        $this->assertTrue($rt->equalsObjects('I', 'I'));
        $this->assertFalse($rt->equalsObjects('I', 'i'));
        $this->assertInstanceOf(Comparer::class, $rt->getComparer());
    }

    /** @requires extension intl */
    public function testEqualityComparerRejectsBrokenPayload(): void
    {
        $eq = (new SortedSet([1]))->getEqualityComparer();
        $this->expectException(InvalidArgumentException::class);
        $eq->__unserialize(['c' => new \stdClass()]);
    }

    #endregion F.21-8a: getEqualityComparer (madde 2.4 ilk uygulayici)

    #region F.21-8b: reverse (.NET Reverse paritesi)

    /** @requires extension intl */
    public function testReverseBasicAndLazy(): void
    {
        $s = new SortedSet([3, 1, 2]);
        $rev = $s->reverse();
        $this->assertInstanceOf(EnumerableInterface::class, $rev);
        $this->assertSame([3, 2, 1], $rev->toArray());
        // Sayim O(1) kanali (countFn).
        $this->assertSame(3, $rev->count());
        // Cache yok: mutasyon sonrasi cagri yeni goruntuyu alir.
        $s->add(4);
        $this->assertSame([4, 3, 2, 1], $s->reverse()->toArray());
    }

    /** @requires extension intl */
    public function testReverseSnapshotSemantics(): void
    {
        // Ilk rewind'da array_reverse kopyasi alinir; sonraki mutasyon
        // yansimaz (madde 4.10 foreach paritesi).
        $s = new SortedSet([1, 2, 3]);
        $rev = $s->reverse();
        $it = $rev->getIterator();
        $it->rewind(); // kopya bu an alinir
        $s->add(99);
        $s->remove(1);
        $seen = [];
        foreach ($it as $v) {
            $seen[] = $v;
        }
        $this->assertSame([3, 2, 1], $seen);
    }

    /** @requires extension intl */
    public function testReverseEmptyAndChainSafety(): void
    {
        // Bos koleksiyon -> bos akis; zincirde (concat) guvenli (madde 60
        // — bos generator zincirleri ConcatIterator ile probe'lu).
        $empty = new SortedSet();
        $this->assertSame([], $empty->reverse()->toArray());
        $this->assertSame(0, $empty->reverse()->count());
        $full = new SortedSet([1, 2]);
        $this->assertSame([2, 1], $empty->reverse()->concat($full->reverse())->toArray());
    }

    /** @requires extension intl */
    public function testReverseComparerAware(): void
    {
        $s = new SortedSet(['b', 'A', 'c'], Comparer::ordinalIgnoreCase());
        // ordinalIgnoreCase sirasi: A,b,c (lower-fold) -> ters: c,b,A
        $this->assertSame(['c', 'b', 'A'], $s->reverse()->toArray());
    }

    #endregion F.21-8b: reverse

    #region F.21-8b: hizli yollar + sort-once genel yollar

    /** @requires extension intl */
    public function testExceptWithSameComparerFastPath(): void
    {
        // Iki-imlec hizli yol (F.21-8b) — sonuc eski O(m·n) yol ile birebir.
        $a = new SortedSet([1, 2, 3, 4, 5, 9]);
        $b = new SortedSet([2, 4, 9]);
        $a->exceptWith($b);
        $this->assertSame([1, 3, 5], $a->toArray());
        // Esit-ama-farkli deger: 1.0 siler, 1 kalmaz (comparer esitligi).
        $c = new SortedSet([1, 2]);
        $c->exceptWith(new SortedSet([1.0]));
        $this->assertSame([2], $c->toArray());
    }

    /** @requires extension intl */
    public function testExceptWithDifferentComparerFallsBack(): void
    {
        // Farkli comparer → genel yol (dogrulugu korur; hizli yol DEGIL).
        $a = new SortedSet(['b', 'A', 'c']);
        $b = new SortedSet(['a'], Comparer::ordinalIgnoreCase());
        $a->exceptWith($b);
        // default invariant: 'a' !== 'A' → hicbir sey silinmez.
        $this->assertSame(['A', 'b', 'c'], $a->toArray());
    }

    /** @requires extension intl */
    public function testIntersectGeneralPathKeepsThisSideValues(): void
    {
        // sort-once genel yol: esit-ama-farkli degerde BU SET'in degeri
        // yasamaya devam eder (1 kalir, 1.0 degil) — eski keep-set semantigi.
        $a = new SortedSet([1, 2, 3]);
        $a->intersectWith([1.0, 3.0, 9]);
        $this->assertSame([1, 3], $a->toArray());
        $this->assertIsInt($a->toArray()[0], 'bu set\'in degeri korunur (int 1)');
    }

    /** @requires extension intl */
    public function testSymmetricGeneralPathSemantics(): void
    {
        // sort-once simetrik fark: kesisim elemani bu set'inki; other-only
        // eklenir; this-only kalir.
        $a = new SortedSet([1, 2, 3]);
        $a->symmetricExceptWith([2, 4]);
        $this->assertSame([1, 3, 4], $a->toArray());
        $b = new SortedSet([1, 2]);
        $b->symmetricExceptWith([1.0, 3]); // 1.0 kesisim — bu set'in 1'i kalir
        $this->assertSame([2, 3], $b->toArray());
        // Bos other: degismez.
        $c = new SortedSet([1, 2]);
        $c->symmetricExceptWith([]);
        $this->assertSame([1, 2], $c->toArray());
    }

    /** @requires extension intl */
    public function testGeneralPathsGeneratorSinglePass(): void
    {
        // Generator other TEK kez tuketilir (sort-once tek gecis).
        $consumed = 0;
        $gen = (static function () use (&$consumed): iterable {
            foreach ([4, 5, 6] as $v) {
                $consumed++;
                yield $v;
            }
        })();
        $a = new SortedSet([1, 3, 5, 7]);
        $a->intersectWith($gen);
        $this->assertSame([5], $a->toArray());
        $this->assertSame(3, $consumed, 'generator tam olarak bir kez gezildi');
    }

    #endregion F.21-8b: hizli yollar + sort-once genel yollar
}