<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\Grouping;
use Gek\Collections\Enumerables\Iterators\RangeIterator;
use Gek\Collections\PriorityQueue;
use PHPUnit\Framework\TestCase;

/**
 * F.29 — Esitlik/hashing kapisi: AsEnumerable uygulayicilarinin (Grouping,
 * RangeIterator, PriorityQueue) koleksiyon-dalina alinmasi regresyon kilitleri.
 *
 * CANLI BUG (F.28 G7 kardes taramasi, madde 91.3): kapı `instanceof
 * CollectionInterface` tabanliydi; o arayuzu tasimayan AsEnumerable
 * uygulayicilari duz-nesne yoluna dusuyordu → get_object_vars private'lari
 * gormez → HER ORNEK BIRBIRINE ESIT (ve hash'leri esit).
 *
 * DUZELTME (kullanici kararlari 11.12.2026):
 *  - KAPI (madde 1): `AsEnumerableInterface && \Traversable` (CollectionInterface DEGIL).
 *  - IMZA (madde 2, Yol A): eqCollection/hashCollection `Traversable`; sayim
 *    O(1) KISAYOL, yalniz Countable ise.
 *  - structuralComparerOf (madde 3): yalniz PQ (CMP tarafi); Queue/Stack/
 *    Grouping/RangeIterator null kalir.
 *  - PQ esitligi (madde 4): oncelik esitlige GIRMEZ (foreach yalniz element
 *    verir; oncelik gizli durumdur).
 *  - Grouping esitligi (madde 5): KEY esitlige GIRER (GroupingInterface::getKey
 *    ile disa-verilmis kimliktir; Dictionary (k,v) kalibinin kizkardesi).
 *
 * Bu dosya 3 tipin YENI sozlesmesini kilitler; eski (kirik) davranisi kilitleyen
 * test YOKTU (tarama: ValueCollectionRegressionTest yalniz 10 koleksiyon tipini
 * kapsiyordu) — madde 91 "eski davranis kilit degildir".
 */
final class AsEnumerableEqualityRegressionTest extends TestCase
{
    private EqualityComparerInterface $val;
    private EqualityComparerInterface $ref;

    protected function setUp(): void
    {
        $this->val = EqualityComparer::value();
        $this->ref = EqualityComparer::reference();
    }

    #region helpers

    /**
     * @param list<array{0: mixed, 1: mixed}> $pairs [element, priority]
     */
    private function pq(array $pairs, ComparerInterface|callable|null $comparer = null): PriorityQueue
    {
        $q = new PriorityQueue(null, $comparer);
        foreach ($pairs as [$element, $priority]) {
            $q->enqueue($element, $priority);
        }
        return $q;
    }

    /**
     * @param list<mixed> $elements
     */
    private function grouping(mixed $key, array $elements): Grouping
    {
        $g = new Grouping();
        $g->setKey($key);
        foreach ($elements as $element) {
            $g->add($element);
        }
        return $g;
    }

    /**
     * Countable OLMAYAN AsEnumerable + Traversable fixture (Yol A kaniti):
     * kapı Countable ISTEMEZ; sayim kisayolu atlanir, walk uzunluk farkini
     * yuruyuste yakalar. Ayni `new class` ifadesi ayni anonim sinifi uretir →
     * sinif esitligi korunur.
     *
     * @param list<mixed> $items
     */
    private function nonCountableEnumerable(array $items): AsEnumerableInterface
    {
        return new class ($items) implements AsEnumerableInterface, \IteratorAggregate {
            /** @param list<mixed> $items */
            public function __construct(private readonly array $items)
            {
            }

            public function asEnumerable(): EnumerableInterface
            {
                return new Enumerable($this);
            }

            /** @return \Traversable<int, mixed> */
            public function getIterator(): \Traversable
            {
                return new \ArrayIterator($this->items);
            }
        };
    }

    #endregion helpers

    #region CANLI BUG regresyonlari — farkli icerik esit OLMAMALI

    /** @requires extension intl */
    public function testPriorityQueueDifferentContentNotEqual(): void
    {
        // KAPI ONCESI: PQ[x] ≡ PQ[y] TRUE (hep-esit). KAPI SONRASI: false.
        $this->assertFalse(
            $this->val->equalsObjects($this->pq([['x', 1]]), $this->pq([['y', 1]])),
            'Farkli icerikli iki PriorityQueue esit OLAMAZ (hep-esit bugi).'
        );
        $this->assertTrue($this->val->equalsObjects($this->pq([['x', 1]]), $this->pq([['x', 1]])));
    }

    public function testGroupingDifferentContentNotEqual(): void
    {
        $this->assertFalse(
            $this->val->equalsObjects($this->grouping('a', [1, 2]), $this->grouping('a', [3, 4])),
            'Farkli icerikli iki Grouping esit OLAMAZ (hep-esit bugi).'
        );
    }

    public function testRangeIteratorDifferentContentNotEqual(): void
    {
        $this->assertFalse(
            $this->val->equalsObjects(new RangeIterator(1, 5), new RangeIterator(100, 3)),
            'Range(1,5) != Range(100,3) (hep-esit bugi).'
        );
        $this->assertTrue($this->val->equalsObjects(new RangeIterator(1, 5), new RangeIterator(1, 5)));
    }

    #endregion CANLI BUG regresyonlari — farkli icerik esit OLMAMALI

    #region KARAR 4 — PQ: oncelik esitlige GIRMEZ, dequeue sirasi GIRER

    /** @requires extension intl */
    public function testPriorityQueueIgnoresPriorityValues(): void
    {
        // KARAR 4: ayni dequeue sirasi, farkli oncelikler → ESIT. foreach
        // yalniz element verir; oncelik gizli durumdur (esitlik disa-verilmis
        // sozlesmeyi gorur).
        $low = $this->pq([['a', 1], ['b', 2]]);
        $high = $this->pq([['a', 5], ['b', 9]]);
        $this->assertTrue(
            $this->val->equalsObjects($low, $high),
            'Ayni dequeue sirasi + farkli oncelik → esit (oncelik esitlige girmez).'
        );
        $this->assertSame(
            $this->val->getHashCodeObject($low),
            $this->val->getHashCodeObject($high),
            'Esitlik => hash esitligi (oncelik hash etiketine de girmez).'
        );
    }

    /** @requires extension intl */
    public function testPriorityQueueRespectsDequeueOrder(): void
    {
        // dequeue sirasi farkli → false (madde 4.2: tek disa-aktarim sirasi).
        $ab = $this->pq([['a', 1], ['b', 2]]); // foreach: a, b
        $ba = $this->pq([['b', 1], ['a', 2]]); // foreach: b, a
        $this->assertFalse($this->val->equalsObjects($ab, $ba));
    }

    /** @requires extension intl */
    public function testPriorityQueueCountShortCircuit(): void
    {
        // Sayi kisayolu (Yol A, Countable): farkli uzunluk → false.
        $this->assertFalse(
            $this->val->equalsObjects($this->pq([['a', 1], ['b', 2]]), $this->pq([['a', 1]]))
        );
    }

    /** @requires extension intl */
    public function testPriorityQueueEmptyEquality(): void
    {
        $this->assertTrue($this->val->equalsObjects(new PriorityQueue(), new PriorityQueue()));
        $this->assertSame(
            $this->val->getHashCodeObject(new PriorityQueue()),
            $this->val->getHashCodeObject(new PriorityQueue())
        );
    }

    #endregion KARAR 4 — PQ: oncelik esitlige GIRMEZ, dequeue sirasi GIRER

    #region KARAR 3 — PQ yapisal comparer ayagi (madde 2.2 'comparer kimliktir')

    /** @requires extension intl */
    public function testPriorityQueueDefaultComparerIsEqual(): void
    {
        // Default = Comparer::invariant() SINGLETON → iki varsayilan PQ esit
        // ve esit hash (cmp etiketi spl_object_id, singleton'da sabit).
        $d1 = $this->pq([['a', 1], ['b', 2]]);
        $d2 = $this->pq([['a', 1], ['b', 2]]);
        $this->assertTrue($this->val->equalsObjects($d1, $d2));
        $this->assertSame($this->val->getHashCodeObject($d1), $this->val->getHashCodeObject($d2));
    }

    /** @requires extension intl */
    public function testPriorityQueueSharedComparerInstanceIsEqual(): void
    {
        $shared = Comparer::createFromCallable(static fn(int $a, int $b): int => $a <=> $b);
        $q1 = $this->pq([['a', 1], ['b', 2]], $shared);
        $q2 = $this->pq([['a', 1], ['b', 2]], $shared);
        $this->assertTrue($this->val->equalsObjects($q1, $q2), 'Ayni comparer nesnesi → esit.');
        $this->assertSame($this->val->getHashCodeObject($q1), $this->val->getHashCodeObject($q2));
    }

    /** @requires extension intl */
    public function testPriorityQueueDifferentComparerInstanceIsUnequal(): void
    {
        // MADDE 2.2 paritesi: ayni closure'i IKI KEZ sarmak → farkli
        // CallableComparer → esit degil. SortedSet ile BIREBIR ayni ilke.
        $asc = static fn(int $a, int $b): int => $a <=> $b;
        $q1 = $this->pq([['a', 1], ['b', 2]], $asc);
        $q2 = $this->pq([['a', 1], ['b', 2]], $asc);
        $this->assertFalse(
            $this->val->equalsObjects($q1, $q2),
            'Farkli comparer instance → false (madde 2.2; SortedSet paritesi).'
        );
    }

    /** @requires extension intl */
    public function testPriorityQueueDefaultVsCallableComparerUnequal(): void
    {
        $asc = static fn(int $a, int $b): int => $a <=> $b;
        $this->assertFalse(
            $this->val->equalsObjects($this->pq([['a', 1]]), $this->pq([['a', 1]], $asc)),
            'Default (invariant) != callable comparer.'
        );
    }

    #endregion KARAR 3 — PQ yapisal comparer ayagi (madde 2.2 'comparer kimliktir')

    #region KARAR 5 — Grouping: KEY esitlige GIRER

    public function testGroupingKeyParticipatesInEquality(): void
    {
        // KARAR 5: ayni icerik, farkli key → ESIT DEGIL (key disa-verilmis
        // kimlik; grup tam da key ile tanimlanir).
        $this->assertFalse(
            $this->val->equalsObjects($this->grouping('a', [1, 2]), $this->grouping('b', [1, 2])),
            'Ayni icerik + farkli key → esit degil (KEY ayagi).'
        );
        $this->assertTrue(
            $this->val->equalsObjects($this->grouping('a', [1, 2]), $this->grouping('a', [1, 2]))
        );
    }

    public function testGroupingKeyParticipatesInHash(): void
    {
        // Esitlik ⇒ hash esitligi: key hash'e girmezse kirilir.
        $a1 = $this->grouping('a', [1, 2]);
        $a2 = $this->grouping('a', [1, 2]);
        $b1 = $this->grouping('b', [1, 2]);
        $this->assertSame($this->val->getHashCodeObject($a1), $this->val->getHashCodeObject($a2));
        $this->assertNotSame(
            $this->val->getHashCodeObject($a1),
            $this->val->getHashCodeObject($b1),
            'Farkli key → farkli hash (key hash ayağı).'
        );
    }

    public function testGroupingOrderMatters(): void
    {
        $this->assertFalse(
            $this->val->equalsObjects($this->grouping('a', [1, 2]), $this->grouping('a', [2, 1]))
        );
    }

    public function testGroupingEmptyEquality(): void
    {
        $this->assertTrue($this->val->equalsObjects($this->grouping('k', []), $this->grouping('k', [])));
        $this->assertFalse($this->val->equalsObjects($this->grouping('k', []), $this->grouping('z', [])));
    }

    #endregion KARAR 5 — Grouping: KEY esitlige GIRER

    #region RangeIterator — deger dizisi esitligi

    public function testRangeIteratorValueSequenceEquality(): void
    {
        $this->assertTrue($this->val->equalsObjects(new RangeIterator(1, 5), new RangeIterator(1, 5)));
        $this->assertFalse(
            $this->val->equalsObjects(new RangeIterator(1, 5, 1), new RangeIterator(1, 5, 2)),
            'Ayni sayi, farkli step → farkli deger dizisi → esit degil.'
        );
    }

    public function testRangeIteratorHashReflectsContent(): void
    {
        $this->assertSame(
            $this->val->getHashCodeObject(new RangeIterator(1, 5)),
            $this->val->getHashCodeObject(new RangeIterator(1, 5))
        );
        $this->assertNotSame(
            $this->val->getHashCodeObject(new RangeIterator(1, 5)),
            $this->val->getHashCodeObject(new RangeIterator(1, 5, 2))
        );
    }

    #endregion RangeIterator — deger dizisi esitligi

    #region Yol A — Countable olmayan AsEnumerable+Traversable (sayim opsiyonel)

    public function testNonCountableAsEnumerableUsesWalkNotCount(): void
    {
        // Kapı Countable ISTEMEZ. Sayim kisayolu atlanir; walk uzunluk farkini
        // yuruyuste yakalar → sonuc dogru (hiz farki, dogruluk farki degil).
        $a = $this->nonCountableEnumerable([1, 2, 3]);
        $b = $this->nonCountableEnumerable([1, 2, 3]);
        $c = $this->nonCountableEnumerable([1, 2]);
        $d = $this->nonCountableEnumerable([4, 5, 6]);

        $this->assertFalse($a instanceof \Countable, 'fixture Countable OLMAMALI (Yol A kaniti).');
        $this->assertTrue($this->val->equalsObjects($a, $b), 'Ayni icerik → esit.');
        $this->assertFalse($this->val->equalsObjects($a, $c), 'Farkli uzunluk → esit degil (walk).');
        $this->assertFalse($this->val->equalsObjects($a, $d), 'Ayni uzunluk, farkli icerik → esit degil.');
        $this->assertSame($this->val->getHashCodeObject($a), $this->val->getHashCodeObject($b));
    }

    #endregion Yol A — Countable olmayan AsEnumerable+Traversable (sayim opsiyonel)

    #region Reference comparer — 3 tipte de dal GIRMEZ (identity)

    /** @requires extension intl */
    public function testReferenceComparerStaysIdentityForAllThreeTypes(): void
    {
        $g = $this->grouping('a', [1]);
        $this->assertFalse($this->ref->equalsObjects($this->pq([['a', 1]]), $this->pq([['a', 1]])));
        $this->assertFalse($this->ref->equalsObjects($g, $this->grouping('a', [1])));
        $this->assertTrue($this->ref->equalsObjects($g, $g), 'Reference: ayni kimlik → true.');
        $this->assertFalse($this->ref->equalsObjects(new RangeIterator(1, 3), new RangeIterator(1, 3)));
    }

    #endregion Reference comparer — 3 tipte de dal GIRMEZ (identity)

    #region Ozineleme — 3 tip baska koleksiyonlarin icinde

    /** @requires extension intl */
    public function testThreeTypesNestedInsideNativeArray(): void
    {
        $this->assertTrue($this->val->equalsObjects(
            [$this->grouping('a', [1])],
            [$this->grouping('a', [1])]
        ));
        $this->assertFalse($this->val->equalsObjects(
            [$this->grouping('a', [1])],
            [$this->grouping('b', [1])]
        ), 'Ic ice Grouping: key ayagi ozinelemede de gecerli.');
        $this->assertFalse($this->val->equalsObjects(
            [$this->pq([['x', 1]])],
            [$this->pq([['y', 1]])]
        ));
    }

    #endregion Ozineleme — 3 tip baska koleksiyonlarin icinde

    #region Dongu korumasi — Grouping key'i kendini gosterirse patlamamali

    public function testGroupingSelfReferencingKeyFallsBackToIdentity(): void
    {
        // key = kendi Grouping → dongu korumasi identity'ye dusmeli; motor
        // COKMEMELI (sonsuz dongu yok, hash atmadan doner).
        $g = new Grouping();
        $g->add(1);
        $g->setKey($g);
        $this->assertTrue($this->val->equalsObjects($g, $g));
        $this->assertIsInt($this->val->getHashCodeObject($g));
    }

    #endregion Dongu korumasi — Grouping key'i kendini gosterirse patlamamali
}
