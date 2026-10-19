<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Iterators\OrderedSetIterator;
use Gek\Collections\OrderedSet;
use Gek\Collections\StringEqualityComparer;
use PHPUnit\Framework\TestCase;

/**
 * F.13 (2026-10-14) — `OrderedSet<T>` (hash index + slot native array
 * motoru; karar: `phases/F.13-ordered-set.md` K-1..K-10).
 *
 * EKLEME SIRASI sozlesmesi: testler TAM SIRAYI `assertSame` ile dogrular
 * (`assertEqualsCanonicalizing` KULLANILMAZ — ekleme sirasi sozlesmenin
 * kendisidir).
 */
final class OrderedSetTest extends TestCase
{

    #region ctor / default comparer

    public function testConstructEmptyAndDefaultComparer(): void
    {
        $s = new OrderedSet();
        $this->assertSame(0, $s->count());
        $this->assertInstanceOf(EqualityComparerInterface::class, $s->getComparer());
        // default = EqualityComparer::Default() (K-2)
        $this->assertTrue($s->getComparer()->equalsObjects('a', 'a'));
        $this->assertFalse($s->getComparer()->equalsObjects('a', 'b'));
    }

    public function testConstructFromIterableKeepsInsertionOrderAndDedupes(): void
    {
        $s = new OrderedSet([3, 1, 2, 3, 1, 5]);
        $this->assertSame(4, $s->count());
        $this->assertSame([3, 1, 2, 5], $s->toArray(), 'sira = ilk gorulme sirasi');
    }

    public function testConstructFromGenerator(): void
    {
        $gen = (static function (): iterable {
            yield 4;
            yield 2;
            yield 3;
            yield 2;
        })();
        $s = new OrderedSet($gen);
        $this->assertSame([4, 2, 3], $s->toArray());
    }

    public function testConstructFromSameTypeCopiesOrderIndependently(): void
    {
        $src = new OrderedSet(['z', 'y', 'x']);
        $cp = new OrderedSet($src);
        $this->assertSame(['z', 'y', 'x'], $cp->toArray(), 'kopya sirasi birebir');
        $cp->add('w');
        $cp->remove('z');
        $this->assertSame(['z', 'y', 'x'], $src->toArray(), 'kopya bagimsiz (COW)');
        $this->assertSame(['y', 'x', 'w'], $cp->toArray());
    }

    public function testConstructWithCustomComparer(): void
    {
        $s = new OrderedSet(['I', 'i', 'j'], StringEqualityComparer::ordinalIgnoreCase());
        $this->assertSame(2, $s->count(), 'ordinalIgnoreCase: I === i');
        $this->assertSame(['I', 'j'], $s->toArray(), 'ilk eklenen korunur');
    }

    #endregion ctor / default comparer

    #region add / contains / remove (K-2 esitlik = equalsObjects)

    public function testAddContainsRemove(): void
    {
        $s = new OrderedSet();
        $this->assertTrue($s->addSet(10));
        $this->assertFalse($s->addSet(10));
        $this->assertSame(1, $s->count());

        $s->add(20);
        $s->add(5);
        $this->assertSame(3, $s->count());
        $this->assertSame([10, 20, 5], $s->toArray(), 'ekleme sirasi (siralama DEGIL)');

        $this->assertTrue($s->contains(10));
        $this->assertFalse($s->contains(11));

        $this->assertTrue($s->remove(10));
        $this->assertFalse($s->remove(10));
        $this->assertFalse($s->remove(99));
        $this->assertSame([20, 5], $s->toArray());
    }

    public function testAddRange(): void
    {
        $s = new OrderedSet([10, 30]);
        $s->addRange([20, 10, 5]);
        $this->assertSame([10, 30, 20, 5], $s->toArray());
    }

    public function testRemoveMiddlePreservesOrderAndReAddGoesLast(): void
    {
        $s = new OrderedSet(['a', 'b', 'c', 'd']);
        $this->assertTrue($s->remove('b'));
        $this->assertSame(['a', 'c', 'd'], $s->toArray(), 'unset kalanlarin sirasini korur');
        $s->add('b');
        $this->assertSame(['a', 'c', 'd', 'b'], $s->toArray(), 're-add SONA eklenir');
    }

    public function testEqualityIsStrictNotComparerBased(): void
    {
        // K-2: esitlik = equalsObjects → DefaultEqualityComparer `===`.
        // SortedSet'te (comparer esitligi) 1/1.0/'1' AYNI uyeydi; burada
        // AYRI uye. Bu test bilincli FARKI kilitler.
        $s = new OrderedSet();
        $this->assertTrue($s->addSet(1));
        $this->assertTrue($s->addSet(1.0), '1.0 float !== 1 int (hash ailesi)');
        $this->assertTrue($s->addSet('1'), '"1" string !== 1');
        $this->assertTrue($s->addSet(true), 'true !== 1');
        $this->assertSame(4, $s->count());
        $this->assertSame([1, 1.0, '1', true], $s->toArray());
    }

    public function testOrdinalIgnoreCaseComparerDedup(): void
    {
        $s = new OrderedSet(null, StringEqualityComparer::ordinalIgnoreCase());
        $this->assertTrue($s->addSet('I'));
        $this->assertFalse($s->addSet('i'), 'ordinalIgnoreCase: I === i');
        $this->assertSame(1, $s->count());
        $this->assertSame('I', $s->toArray()[0], 'ilk eklenen korunur');
        $this->assertTrue($s->contains('I'));
        $this->assertTrue($s->remove('i'), 'esit olan baska yazim da siler');
    }

    #endregion add / contains / remove

    #region null uye (K-5)

    public function testNullMemberAllowedOnce(): void
    {
        $s = new OrderedSet();
        $this->assertTrue($s->addSet(null));
        $this->assertTrue($s->addSet('x'));
        $this->assertFalse($s->addSet(null), 'null ikinci kez eklenmez');
        $this->assertSame([null, 'x'], $s->toArray());
        $this->assertTrue($s->contains(null));
        $this->assertTrue($s->remove(null));
        $this->assertFalse($s->contains(null));
        $this->assertSame(['x'], $s->toArray());
    }

    public function testNullAmongManyTypes(): void
    {
        $s = new OrderedSet([3, null, 'a', 1.5, null, true]);
        $this->assertSame([3, null, 'a', 1.5, true], $s->toArray());
    }

    #endregion null uye

    #region collision zinciri (zayif hash) + settleChain

    /**
     * Tum anahtarlarin TEK hash ureten comparer'i (F.11 collision deseni):
     * zincir yolu + settleChain + sira korunumu.
     */
    private function weakHashComparer(): EqualityComparerInterface
    {
        return new class extends EqualityComparer {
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
        };
    }

    public function testWeakHashChainKeepsOrderAndDedupes(): void
    {
        $s = new OrderedSet(['p', 'q', 'r', 's'], $this->weakHashComparer());
        $this->assertSame(4, $s->count());
        $this->assertSame(['p', 'q', 'r', 's'], $s->toArray(), 'zincir de eklemeye ekler');
        $this->assertFalse($s->addSet('r'), 'zincirde dup tespiti');
        $this->assertTrue($s->contains('q'));
        $this->assertFalse($s->contains('zz'));
    }

    public function testWeakHashRemoveSettlesChainBackToFastPath(): void
    {
        $s = new OrderedSet(['p', 'q', 'r', 's'], $this->weakHashComparer());
        $this->assertTrue($s->remove('q'));
        $this->assertSame(['p', 'r', 's'], $s->toArray());
        $this->assertFalse($s->contains('q'));
        $this->assertTrue($s->remove('p'));
        $this->assertSame(['r', 's'], $s->toArray());
        $this->assertTrue($s->remove('r'), 'zincir tek ogelige inince hizli yol');
        $this->assertSame(['s'], $s->toArray());
        $this->assertTrue($s->remove('s'));
        $this->assertSame(0, $s->count());
        $this->assertFalse($s->remove('s'));
    }

    public function testWeakHashOverwriteLikeSemantics(): void
    {
        // ayni deger tekrar eklenmez; farkli deger ayni hash'te zincire eklenir
        $s = new OrderedSet(null, $this->weakHashComparer());
        $s->add('a');
        $s->add('b');
        $s->add('a');
        $this->assertSame(['a', 'b'], $s->toArray());
    }

    #endregion collision zinciri

    #region removeWhere

    public function testRemoveWhere(): void
    {
        $s = new OrderedSet(range(1, 6));
        $removed = $s->removeWhere(static fn(int $x): bool => $x % 2 === 0);
        $this->assertSame(3, $removed);
        $this->assertSame([1, 3, 5], $s->toArray(), 'kalanlarin sirasi korunur');
    }

    public function testRemoveWhereNoneMatch(): void
    {
        $s = new OrderedSet([1, 2, 3]);
        $this->assertSame(0, $s->removeWhere(static fn(int $x): bool => $x > 100));
        $this->assertSame([1, 2, 3], $s->toArray());
    }

    public function testRemoveWhereAllMatch(): void
    {
        $s = new OrderedSet([1, 2, 3]);
        $this->assertSame(3, $s->removeWhere(static fn(): bool => true));
        $this->assertSame(0, $s->count());
        $s->add(9);
        $this->assertSame([9], $s->toArray(), 'removeWhere sonrasi yeniden kullanilabilir');
    }

    #endregion removeWhere

    #region SetInterface sozlesme (tam) + K-6 sira

    public function testUnionWithKeepsExistingPositions(): void
    {
        $a = new OrderedSet(['a', 'b', 'c']);
        $a->unionWith(['x', 'b', 'y']);
        $this->assertSame(['a', 'b', 'c', 'x', 'y'], $a->toArray(), 'K-6: mevcutlar kalir, yeniler sona');
    }

    public function testUnionWithOrderedSetSameComparer(): void
    {
        $a = new OrderedSet([1, 3, 5]);
        $b = new OrderedSet([2, 3, 6]);
        $a->unionWith($b);
        $this->assertSame([1, 3, 5, 2, 6], $a->toArray());
    }

    public function testUnionWithSelfAlias(): void
    {
        $a = new OrderedSet([1, 2, 3]);
        $a->unionWith($a);
        $this->assertSame([1, 2, 3], $a->toArray());
    }

    public function testUnionWithGenerator(): void
    {
        $a = new OrderedSet([1, 2]);
        $a->unionWith((static function (): iterable {
            yield 2;
            yield 3;
        })());
        $this->assertSame([1, 2, 3], $a->toArray());
    }

    public function testExceptWith(): void
    {
        $a = new OrderedSet([1, 2, 3, 4]);
        $a->exceptWith([2, 9]);
        $this->assertSame([1, 3, 4], $a->toArray());
    }

    public function testExceptWithSelfAlias(): void
    {
        $a = new OrderedSet([1, 2]);
        $a->exceptWith($a);
        $this->assertSame(0, $a->count());
    }

    public function testExceptWithEmptySetNoop(): void
    {
        $a = new OrderedSet();
        $a->exceptWith([1, 2]);
        $this->assertSame(0, $a->count());
    }

    public function testIntersectWithKeepsThisOrder(): void
    {
        $a = new OrderedSet([5, 3, 9, 1]);
        $a->intersectWith([9, 5, 100]);
        $this->assertSame([5, 9], $a->toArray(), 'K-6: BU setin sirasi, other uye getirmez');
    }

    public function testIntersectWithOrderedSetSameComparer(): void
    {
        $a = new OrderedSet([1, 2, 3, 4]);
        $b = new OrderedSet([4, 2]);
        $a->intersectWith($b);
        $this->assertSame([2, 4], $a->toArray());
    }

    public function testIntersectWithGenerator(): void
    {
        $a = new OrderedSet([1, 2, 3, 4, 5]);
        $a->intersectWith((static function (): iterable {
            yield 3;
            yield 5;
            yield 9;
        })());
        $this->assertSame([3, 5], $a->toArray());
    }

    public function testIntersectWithEmptyClears(): void
    {
        $a = new OrderedSet([1, 2]);
        $a->intersectWith([]);
        $this->assertSame(0, $a->count());

        $b = new OrderedSet([1, 2]);
        $b->intersectWith((static function (): iterable {
            yield from [];
        })());
        $this->assertSame(0, $b->count());
    }

    public function testIntersectWithSelfAlias(): void
    {
        $a = new OrderedSet([1, 2, 3]);
        $a->intersectWith($a);
        $this->assertSame([1, 2, 3], $a->toArray());
    }

    public function testSymmetricExceptWith(): void
    {
        $a = new OrderedSet([1, 2, 3]);
        $a->symmetricExceptWith([2, 4]);
        $this->assertSame([1, 3, 4], $a->toArray(), 'K-6: ortak silinir, yeni sona');
    }

    public function testSymmetricExceptWithDuplicateInOtherKeepsAdded(): void
    {
        // DUP TUZAGI: other ayni degeri 2 kez icerirse ikinci gorunum
        // "ortak uye" DEGILDIR — bu islemde eklenmistir, silinmemelidir.
        $a = new OrderedSet([1, 2, 3]);
        $a->symmetricExceptWith([2, 4, 4]);
        $this->assertSame([1, 3, 4], $a->toArray());
    }

    public function testSymmetricExceptWithSelfAlias(): void
    {
        $a = new OrderedSet([1, 2, 3]);
        $a->symmetricExceptWith($a);
        $this->assertSame(0, $a->count());
    }

    public function testSymmetricExceptWithEmptySetUnions(): void
    {
        $a = new OrderedSet();
        $a->symmetricExceptWith([5, 1, 5]);
        $this->assertSame([5, 1], $a->toArray());
    }

    public function testIsSubsetOfVariants(): void
    {
        $sub = new OrderedSet([2, 4]);
        $super = new OrderedSet([1, 2, 3, 4, 5]);

        $this->assertTrue($sub->isSubsetOf($super));
        $this->assertTrue($sub->isProperSubsetOf($super));
        $this->assertFalse($super->isSubsetOf($sub));
        $this->assertFalse($super->isProperSubsetOf($sub));

        $this->assertTrue($sub->isSubsetOf($sub));
        $this->assertFalse($sub->isProperSubsetOf($sub));

        $empty = new OrderedSet();
        $this->assertTrue($empty->isSubsetOf($super));
        $this->assertFalse($empty->isProperSubsetOf($empty));

        // genel yol (array + generator)
        $this->assertTrue($sub->isSubsetOf([1, 2, 3, 4]));
        $this->assertTrue($sub->isProperSubsetOf([2, 4, 9]));
        $this->assertFalse($sub->isProperSubsetOf([2, 4]));
    }

    public function testIsSupersetOfVariants(): void
    {
        $sub = new OrderedSet([2, 4]);
        $super = new OrderedSet([1, 2, 3, 4, 5]);

        $this->assertTrue($super->isSupersetOf($sub));
        $this->assertTrue($super->isProperSupersetOf($sub));
        $this->assertFalse($sub->isSupersetOf($super));
        $this->assertFalse($sub->isProperSupersetOf($super));

        $this->assertTrue($super->isSupersetOf($super));
        $this->assertFalse($super->isProperSupersetOf($super));

        $this->assertTrue($super->isSupersetOf([2, 4]));
        $this->assertTrue($super->isProperSupersetOf([2, 4]));
        $this->assertFalse($super->isProperSupersetOf([1, 2, 3, 4, 5]));
        $this->assertTrue($super->isSupersetOf((static function (): iterable {
            yield 2;
            yield 4;
        })()));
    }

    public function testOverlaps(): void
    {
        $a = new OrderedSet([1, 2, 3]);
        $b = new OrderedSet([3, 4, 5]);
        $c = new OrderedSet([6, 7]);

        $this->assertTrue($a->overlaps($b));
        $this->assertTrue($b->overlaps($a));
        $this->assertFalse($a->overlaps($c));
        $this->assertTrue($a->overlaps([3, 99]));
        $this->assertTrue($a->overlaps($a));
        $this->assertFalse((new OrderedSet())->overlaps([1]));
    }

    public function testSetEquals(): void
    {
        $a = new OrderedSet([1, 2, 3]);
        $b = new OrderedSet([3, 1, 2]);
        $c = new OrderedSet([1, 2]);

        $this->assertTrue($a->setEquals($b), 'sira ONEMSZ (kume esitligi)');
        $this->assertTrue($b->setEquals($a));
        $this->assertFalse($a->setEquals($c));
        $this->assertFalse($c->setEquals($a));
        $this->assertTrue($a->setEquals([3, 2, 1, 2]), 'dup toleransi');
        $this->assertTrue($a->setEquals((static function (): iterable {
            yield 1;
            yield 2;
            yield 3;
        })()));
        $this->assertFalse($a->setEquals([]));
        $this->assertTrue((new OrderedSet())->setEquals([]));
    }

    public function testClear(): void
    {
        $s = new OrderedSet([1, 2, 3]);
        $s->clear();
        $this->assertSame(0, $s->count());
        $this->assertSame([], $s->toArray());
        $s->add(5);
        $this->assertSame([5], $s->toArray(), 'clear sonrasi yeniden kullanilabilir');
    }

    #endregion SetInterface sozlesme

    #region __clone bagimsizligi (K-1 COW)

    public function testCloneIndependence(): void
    {
        $orig = new OrderedSet([1, 2, 3, 4]);
        $clone = clone $orig;

        $clone->add(99);
        $this->assertSame([1, 2, 3, 4], $orig->toArray());
        $this->assertSame([1, 2, 3, 4, 99], $clone->toArray());

        $clone->remove(1);
        $this->assertSame([1, 2, 3, 4], $orig->toArray());
        $this->assertSame([2, 3, 4, 99], $clone->toArray());

        $clone2 = clone $clone;
        $clone2->clear();
        $this->assertSame([2, 3, 4, 99], $clone->toArray());
        $this->assertSame(0, $clone2->count());
    }

    public function testCloneKeepsOrderAfterMiddleRemoval(): void
    {
        $orig = new OrderedSet(['a', 'b', 'c', 'd']);
        $clone = clone $orig;
        $clone->remove('b');
        $this->assertSame(['a', 'b', 'c', 'd'], $orig->toArray());
        $this->assertSame(['a', 'c', 'd'], $clone->toArray());
    }

    #endregion __clone

    #region iterator (madde 4.10: SNAPSHOT semantigi)

    public function testIteratorYieldsInsertionOrderWithIndexKeys(): void
    {
        $s = new OrderedSet(['b', 'a', 'c']);
        $keys = [];
        $values = [];
        foreach ($s as $k => $v) {
            $keys[] = $k;
            $values[] = $v;
        }
        $this->assertSame([0, 1, 2], $keys, 'key = 0..n-1 indis (K-4)');
        $this->assertSame(['b', 'a', 'c'], $values);
        $this->assertSame(['b', 'a', 'c'], array_values(iterator_to_array($s, false)));
    }

    public function testIteratorAfterMiddleRemovalSkipsGap(): void
    {
        $s = new OrderedSet([1, 2, 3, 4]);
        $s->remove(2);
        $out = [];
        foreach ($s as $k => $v) {
            $out[$k] = $v;
        }
        $this->assertSame([1, 3, 4], array_values($out));
        $this->assertSame([0, 1, 2], array_keys($out), 'key ayni kalir (geyik yok)');
    }

    public function testIteratorLiveAddInvisibleToIteration(): void
    {
        // Madde 4.10: SNAPSHOT — iterasyon basladigi andaki görüntüyü gezer;
        // sirasindaki add iterasyona YANSIMAZ (PHP native array semantigi).
        $s = new OrderedSet([1, 2, 3, 4, 5]);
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

    public function testIteratorLiveRemoveInvisibleToIteration(): void
    {
        // Silinen eleman snapshot uzerinde gorulmeye devam eder (native unset probe).
        $s = new OrderedSet([1, 2, 3, 4, 5]);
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

    public function testIteratorClearDuringWalkCompletesSnapshot(): void
    {
        $s = new OrderedSet([1, 2, 3]);
        $seen = [];
        foreach ($s as $v) {
            $seen[] = $v;
            $s->clear();
        }
        $this->assertSame([1, 2, 3], $seen, 'clear snapshot gezintisini bitirmez');
        $this->assertSame(0, $s->count(), 'canli koleksiyon bosaldi');
    }

    public function testIteratorRemoveWhereDuringWalkInvisible(): void
    {
        $s = new OrderedSet([1, 2, 3]);
        $seen = [];
        foreach ($s as $v) {
            $seen[] = $v;
            $s->removeWhere(static fn(int $x): bool => $x === 3);
        }
        $this->assertSame([1, 2, 3], $seen, 'removeWhere snapshot i etkilemez');
        $this->assertSame([1, 2], $s->toArray());
    }

    public function testIteratorNoMutationCompletes(): void
    {
        $s = new OrderedSet(['x', 'y', 'z']);
        $collected = [];
        foreach ($s as $v) {
            $collected[] = $v;
        }
        $this->assertSame(['x', 'y', 'z'], $collected);
    }

    public function testNestedForeachIndependentIterators(): void
    {
        // PHP internal array pointer'i KIRILMAMALI; her iterator kendi
        // rewind anindaki snapshoti gezer (madde 4.10)
        $outer = new OrderedSet([1, 2]);
        $inner = new OrderedSet([10, 20]);
        $rows = [];
        foreach ($outer as $a) {
            $row = [];
            foreach ($inner as $b) {
                $row[] = $a * 100 + $b;
            }
            $rows[] = $row;
        }
        $this->assertSame([[110, 120], [210, 220]], $rows);
    }

    public function testSameSetTwiceSequentially(): void
    {
        $s = new OrderedSet([1, 2, 3]);
        $first = iterator_to_array($s->getIterator(), false);
        $second = iterator_to_array($s->getIterator(), false);
        $this->assertSame($first, $second);
    }

    public function testGetIteratorTypeAndCountable(): void
    {
        $s = new OrderedSet([1, 2]);
        $it = $s->getIterator();
        $this->assertInstanceOf(OrderedSetIterator::class, $it);
        $this->assertInstanceOf(\Traversable::class, $it);
        $this->assertInstanceOf(\Iterator::class, $it);
        $this->assertInstanceOf(\Countable::class, $it);
        $this->assertSame(2, $it->count());
    }

    #endregion iterator

    #region asEnumerable / toArray

    public function testAsEnumerable(): void
    {
        $s = new OrderedSet([3, 1, 2]);
        $this->assertInstanceOf(AsEnumerableInterface::class, $s);
        $this->assertNotInstanceOf(EnumerableInterface::class, $s);
        $en = $s->asEnumerable();
        $this->assertInstanceOf(EnumerableInterface::class, $en);
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(6, $en->sum());
        $this->assertSame(3, $en->first(), 'ilk = ilk eklenen');
        $this->assertSame(2, $en->last());
        $this->assertSame([3, 1, 2], $en->toArray());
    }

    public function testToArrayIsInsertionOrderSnapshot(): void
    {
        $s = new OrderedSet(['b', 'a', 'c']);
        $arr = $s->toArray();
        $this->assertSame(['b', 'a', 'c'], $arr);
        $this->assertSame([0, 1, 2], array_keys($arr), 'anahtarlar dusurulur (list)');
        $arr[0] = 'ZZZ';
        $this->assertSame(['b', 'a', 'c'], $s->toArray(), 'snapshot');
    }

    #endregion asEnumerable / toArray

    #region buyuk olcek duman

    public function testHundredThousandBuildKeepsOrder(): void
    {
        $s = new OrderedSet();
        for ($i = 0; $i < 100_000; $i++) {
            $s->add('k' . $i);
        }
        $this->assertSame(100_000, $s->count());
        $arr = $s->toArray();
        $this->assertSame('k0', $arr[0]);
        $this->assertSame('k99999', $arr[99_999]);
        $this->assertTrue($s->contains('k42424'));
        $this->assertTrue($s->remove('k42424'));
        $this->assertFalse($s->contains('k42424'));
        $this->assertSame(99_999, $s->count());
    }

    #endregion buyuk olcek duman
}
