<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\PriorityQueueInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\PriorityQueue;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * F.28 — PriorityQueue: quaternary min-heap (madde 1.9 REVİZYONU).
 *
 * Motor .NET `PriorityQueue<TElement,TPriority>` portudur; testler üç ayak:
 *  1) HEAP DOGRULUGU (invariant + brute-force altın model) — algoritma kilidi.
 *  2) YUZEY SOZLESMESI (bos kuyruk, try* ailesi, dequeue/enqueueDequeue,
 *     atomisite, comparer) — arayüz kilidi.
 *  3) KUTUPHANE KURALLARI (madde 4.2 tek sıra, 4.10 COW tur içi mutasyon,
 *     3.6/3.8/3.9 serileştirme, 4.12 taze tüketim) — proje kilidi.
 *
 * Eşit oncelikli ogeler arasindaki sıra TANIMLI DEGILDIR (heap siralamasi
 * kararli degil; .NET de garanti vermez) → o vakalarda icerik karsilastirmasi
 * (`assertEqualsCanonicalizing`), tam sıra kilitleri yalniz AÇIK onceliklerde.
 */
final class PriorityQueueTest extends TestCase
{
    #region yardimcilar

    /**
     * Heap ozelligini dogrudan denetler (private SoA dizileri reflection ile).
     * Her dugumun onceligi ebeveyninden KUCUK OLMAMALI (min-heap).
     */
    private static function assertHeapInvariant(PriorityQueue $q): void
    {
        $ref = new ReflectionClass($q);
        $elements = $ref->getProperty('elements');
        $priorities = $ref->getProperty('priorities');
        $sizeProp = $ref->getProperty('size');

        $prios = $priorities->getValue($q);
        $els = $elements->getValue($q);
        $size = $sizeProp->getValue($q);

        self::assertSame($size, count($els), 'size ile elements uzunlugu ayristi.');
        self::assertSame($size, count($prios), 'size ile priorities uzunlugu ayristi (SoA hizasi).');

        for ($i = 1; $i < $size; $i++) {
            self::assertLessThanOrEqual(
                $prios[$i],
                $prios[($i - 1) >> 2],
                "Heap ihlali: dugum {$i} ebeveyninden kucuk oncelige sahip."
            );
        }
    }

    /**
     * Brute-force altin model: her dequeue, o anki canli kumenin minimumunu
     * vermeli. Rastgele karisik enqueue/dequeue dizisi.
     */
    private static function assertMatchesBruteForceMin(PriorityQueue $q, int $ops, int $seed): void
    {
        mt_srand($seed);
        $live = [];

        for ($op = 0; $op < $ops; $op++) {
            if (mt_rand(0, 1) === 0 || $live === []) {
                $v = mt_rand(1, 500000);
                $live[] = $v;
                $q->enqueue($v, $v);
            } else {
                $expected = min($live);
                $got = $q->dequeue();
                self::assertSame(
                    $expected,
                    $got,
                    "op {$op}: dequeue o anki minimumu vermedi."
                );
                $k = array_search($expected, $live, true);
                unset($live[$k]);
                $live = array_values($live);
            }

            if ($op % 500 === 0) {
                self::assertHeapInvariant($q);
            }
        }

        self::assertSame($q->count(), count($live));
        self::assertHeapInvariant($q);
    }

    /**
     * @return list<array{0: mixed, 1: mixed}>
     */
    private static function pairs(PriorityQueue $q): array
    {
        return $q->toArray();
    }

    #endregion yardimcilar

    #region 1) kurulum

    /** @requires extension intl */
    public function testConstructEmpty(): void
    {
        $q = new PriorityQueue();
        self::assertInstanceOf(PriorityQueueInterface::class, $q);
        self::assertSame(0, $q->count());
    }

    /** @requires extension intl */
    public function testConstructNullEqualsEmpty(): void
    {
        // Queue/Stack kalibi (F.21-11a D5): null KABUL, `new PriorityQueue()` ile esdeger.
        $q = new PriorityQueue(null);
        self::assertSame(0, $q->count());
    }

    /** @requires extension intl */
    public function testConstructHeapifyOrdersByPriority(): void
    {
        $q = new PriorityQueue([
            ['a', 5],
            ['b', 1],
            ['c', 3],
            ['d', 2],
        ]);
        self::assertSame(4, $q->count());
        self::assertSame('b', $q->peek());
        self::assertHeapInvariant($q);
        self::assertSame(
            [['b', 1], ['d', 2], ['c', 3], ['a', 5]],
            self::pairs($q)
        );
    }

    /** @requires extension intl */
    public function testConstructFromTraversable(): void
    {
        $gen = (static function (): \Generator {
            yield ['x', 10];
            yield ['y', 5];
        })();
        $q = new PriorityQueue($gen);
        self::assertSame(2, $q->count());
        self::assertSame('y', $q->peek());
    }

    /** @requires extension intl */
    public function testConstructRejectsNonPairEntry(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PriorityQueue([['a', 1], 'bozuk']);
    }

    /** @requires extension intl */
    public function testConstructDoesNotMutateSourceArray(): void
    {
        $src = [['a', 2], ['b', 1]];
        new PriorityQueue($src);
        self::assertSame([['a', 2], ['b', 1]], $src, 'kaynak kopyalanir, referans tasinmaz.');
    }

    #endregion 1) kurulum

    #region 2) enqueue / dequeue / peek

    /** @requires extension intl */
    public function testEnqueueDequeueMinFirst(): void
    {
        $q = new PriorityQueue();
        $q->enqueue('dusuk', 1);
        $q->enqueue('yuksek', 100);
        $q->enqueue('orta', 50);

        self::assertSame(3, $q->count());
        self::assertSame('dusuk', $q->dequeue());
        self::assertSame('orta', $q->dequeue());
        self::assertSame('yuksek', $q->dequeue());
        self::assertSame(0, $q->count());
    }

    /** @requires extension intl */
    public function testEnqueueKeepsInvariantUnderLoad(): void
    {
        $q = new PriorityQueue();
        $vals = range(1, 2000);
        shuffle($vals);
        foreach ($vals as $v) {
            $q->enqueue($v, $v);
        }
        self::assertHeapInvariant($q);

        $prev = PHP_INT_MIN;
        while ($q->count() > 0) {
            $v = $q->dequeue();
            self::assertGreaterThanOrEqual($prev, $v, 'dequeue sirasi oncelik-artan olmali.');
            $prev = $v;
        }
    }

    /** @requires extension intl */
    public function testPeekDoesNotConsume(): void
    {
        $q = new PriorityQueue([['a', 2], ['b', 1]]);
        self::assertSame('b', $q->peek());
        self::assertSame('b', $q->peek());
        self::assertSame(2, $q->count(), 'peek kuyrugu tuketmemeli.');
    }

    /** @requires extension intl */
    public function testDequeueEmptyThrows(): void
    {
        $this->expectException(InvalidOperationException::class);
        (new PriorityQueue())->dequeue();
    }

    /** @requires extension intl */
    public function testPeekEmptyThrows(): void
    {
        // PQ-K6 (F.21-11b D4 kalibi): bos kuyruktan okuma durum hatasidir.
        $this->expectException(InvalidOperationException::class);
        (new PriorityQueue())->peek();
    }

    /** @requires extension intl */
    public function testTryDequeueEmptyReturnsNullPair(): void
    {
        $q = new PriorityQueue();
        $e = 'sentinel-el';
        $p = 'sentinel-pr';
        self::assertFalse($q->tryDequeue($e, $p));
        self::assertNull($e);
        self::assertNull($p);
    }

    /** @requires extension intl */
    public function testTryPeekEmptyReturnsFalse(): void
    {
        $q = new PriorityQueue();
        $e = 'x';
        $p = 'y';
        self::assertFalse($q->tryPeek($e, $p));
        self::assertNull($e);
        self::assertNull($p);
    }

    /** @requires extension intl */
    public function testTryDequeueReturnsElementAndPriority(): void
    {
        $q = new PriorityQueue([['is', 7]]);
        $e = null;
        $p = null;
        self::assertTrue($q->tryDequeue($e, $p));
        self::assertSame('is', $e);
        self::assertSame(7, $p);
        self::assertSame(0, $q->count());
    }

    /** @requires extension intl */
    public function testTryPeekReturnsElementAndPriority(): void
    {
        $q = new PriorityQueue([['is', 7], ['diger', 9]]);
        $e = null;
        $p = null;
        self::assertTrue($q->tryPeek($e, $p));
        self::assertSame('is', $e);
        self::assertSame(7, $p);
        self::assertSame(2, $q->count());
    }

    /** @requires extension intl */
    public function testClear(): void
    {
        $q = new PriorityQueue([['a', 1], ['b', 2]]);
        $q->clear();
        self::assertSame(0, $q->count());
        self::assertSame([], $q->toArray());

        // clear sonrasi yeniden kullanilabilir (size/SoA senkron).
        $q->enqueue('c', 3);
        self::assertSame(1, $q->count());
        self::assertSame('c', $q->dequeue());
        self::assertHeapInvariant($q);
    }

    /** @requires extension intl */
    public function testDrainedQueueIsReusable(): void
    {
        $q = new PriorityQueue([['a', 1], ['b', 2]]);
        $q->dequeue();
        $q->dequeue();
        self::assertSame(0, $q->count());

        $q->enqueue('c', 5);
        $q->enqueue('d', 4);
        self::assertHeapInvariant($q);
        self::assertSame('d', $q->dequeue());
    }

    #endregion 2) enqueue / dequeue / peek

    #region 3) dequeueEnqueue / enqueueDequeue (top-K motoru)

    /** @requires extension intl */
    public function testDequeueEnqueueReturnsOldMin(): void
    {
        $q = new PriorityQueue([['a', 5], ['b', 10], ['c', 1]]);
        $removed = $q->dequeueEnqueue('d', 7);

        self::assertSame('c', $removed, 'en dusuk oncelikli oge cikmali.');
        self::assertSame(3, $q->count(), 'sayi degismemeli (1 cikar 1 girer).');
        self::assertHeapInvariant($q);
        self::assertSame('a', $q->peek());
    }

    /** @requires extension intl */
    public function testDequeueEnqueueWithSmallerPriorityStaysRoot(): void
    {
        $q = new PriorityQueue([['a', 5], ['b', 10]]);
        $removed = $q->dequeueEnqueue('c', 1);
        self::assertSame('a', $removed);
        self::assertSame('c', $q->peek());
        self::assertHeapInvariant($q);
    }

    /** @requires extension intl */
    public function testDequeueEnqueueEmptyThrows(): void
    {
        $this->expectException(InvalidOperationException::class);
        (new PriorityQueue())->dequeueEnqueue('a', 1);
    }

    /** @requires extension intl */
    public function testEnqueueDequeueReturnsMinWhenNewerIsBigger(): void
    {
        $q = new PriorityQueue([['a', 5], ['b', 10]]);
        $got = $q->enqueueDequeue('c', 100);

        self::assertSame('a', $got, 'kok (en dusuk) donmeli.');
        self::assertSame(2, $q->count());
        self::assertHeapInvariant($q);
    }

    /** @requires extension intl */
    public function testEnqueueDequeueReturnsOwnElementWhenSmallest(): void
    {
        // .NET davranisi: yeni oge kokten kucukse eklenip hemen geri alinir;
        // heap DEGISMEZ.
        $q = new PriorityQueue([['a', 5], ['b', 10]]);
        $got = $q->enqueueDequeue('c', 1);

        self::assertSame('c', $got);
        self::assertSame(2, $q->count());
        self::assertSame('a', $q->peek());
        self::assertHeapInvariant($q);
    }

    /** @requires extension intl */
    public function testEnqueueDequeueOnEmptyReturnsElementWithoutThrowing(): void
    {
        // PQ-K6 ayrimi: dequeueEnqueue bos'ta ATAR, enqueueDequeue ATMAZ
        // (.NET paritesi — insert-then-extract her zaman gecerlidir).
        $q = new PriorityQueue();
        self::assertSame('a', $q->enqueueDequeue('a', 1));
        self::assertSame(0, $q->count());
    }

    /** @requires extension intl */
    public function testTopKMatchesSortedSet(): void
    {
        // Madde 1.9'un asil gerekcesi: bir akistan en buyuk K (O(n log K)).
        $data = range(1, 5000);
        shuffle($data);
        $k = 10;

        $q = new PriorityQueue();
        $i = 0;
        for (; $i < $k; $i++) {
            $q->enqueue($data[$i], $data[$i]);
        }
        $total = count($data);
        for (; $i < $total; $i++) {
            if ($data[$i] > $q->peek()) {
                $q->dequeueEnqueue($data[$i], $data[$i]);
            }
        }

        $heapTop = [];
        while ($q->count() > 0) {
            $heapTop[] = $q->dequeue();
        }
        sort($data);
        self::assertSame(array_slice($data, -$k), $heapTop);
    }

    #endregion 3) dequeueEnqueue / enqueueDequeue

    #region 4) enqueueRange + atomisite

    /** @requires extension intl */
    public function testEnqueueRangeOnEmptyUsesHeapify(): void
    {
        $q = new PriorityQueue();
        $q->enqueueRange([['a', 9], ['b', 4], ['c', 7]]);
        self::assertSame(3, $q->count());
        self::assertHeapInvariant($q);
        self::assertSame('b', $q->peek());
    }

    /** @requires extension intl */
    public function testEnqueueRangeOnNonEmpty(): void
    {
        $q = new PriorityQueue([['x', 1]]);
        $q->enqueueRange([['y', 5], ['z', 0]]);
        self::assertSame(3, $q->count());
        self::assertHeapInvariant($q);
        self::assertSame('z', $q->peek());
    }

    /** @requires extension intl */
    public function testEnqueueRangeIsAtomicOnBadEntry(): void
    {
        // F.21-9b emsali: bozuk girdide kuyruk HIC degismemeli (kismi ekleme yok).
        $q = new PriorityQueue([['a', 1]]);
        try {
            $q->enqueueRange([['b', 2], 'bozuk']);
            self::fail('InvalidArgumentException bekleniyordu.');
        } catch (InvalidArgumentException) {
            // beklenen
        }
        self::assertSame(1, $q->count(), 'atomisite: kismi ekleme yapilmamali.');
        self::assertSame('a', $q->peek());
    }

    /** @requires extension intl */
    public function testEnqueueRangeEmptyIterableIsNoop(): void
    {
        $q = new PriorityQueue([['a', 1]]);
        $q->enqueueRange([]);
        self::assertSame(1, $q->count());
    }

    #endregion 4) enqueueRange + atomisite

    #region 5) heap dogrulugu (brute-force altin model)

    /** @requires extension intl */
    public function testMixedOperationsMatchBruteForceMin(): void
    {
        self::assertMatchesBruteForceMin(new PriorityQueue(), 3000, 42);
    }

    /** @requires extension intl */
    public function testMixedOperationsMatchBruteForceMinSecondSeed(): void
    {
        self::assertMatchesBruteForceMin(new PriorityQueue(), 3000, 1337);
    }

    /** @requires extension intl */
    public function testDuplicatePrioritiesAreAllReturned(): void
    {
        // Eşit oncelik: sıra TANIMLI degil, ama HICBIR oge kaybolmamali.
        $q = new PriorityQueue();
        for ($i = 0; $i < 50; $i++) {
            $q->enqueue("oge-{$i}", 7);
        }
        self::assertSame(50, $q->count());
        self::assertHeapInvariant($q);

        $got = [];
        while ($q->count() > 0) {
            $got[] = $q->dequeue();
        }
        self::assertCount(50, $got);
        self::assertEqualsCanonicalizing(
            array_map(static fn(int $i): string => "oge-{$i}", range(0, 49)),
            $got
        );
    }

    /** @requires extension intl */
    public function testNegativeAndFloatPriorities(): void
    {
        $q = new PriorityQueue([
            ['a', 1.5],
            ['b', -3.5],
            ['c', 0.0],
            ['d', -3.25],
        ]);
        self::assertSame('b', $q->dequeue());
        self::assertSame('d', $q->dequeue());
        self::assertSame('c', $q->dequeue());
        self::assertSame('a', $q->dequeue());
    }

    /** @requires extension intl */
    public function testNullPriorityAndNullElement(): void
    {
        // Kuyruk deger/null ayrimi tasimaz; null oncelik ve null oge saklanabilir.
        $q = new PriorityQueue();
        $q->enqueue(null, 5);
        $q->enqueue('deger', null);
        self::assertSame(2, $q->count());
        self::assertSame('deger', $q->peek(), 'null oncelik varsayilandan kucuktur (<).');
        self::assertHeapInvariant($q);
    }

    /** @requires extension intl */
    public function testObjectElements(): void
    {
        $a = new \stdClass();
        $b = new \stdClass();
        $q = new PriorityQueue();
        $q->enqueue($a, 2);
        $q->enqueue($b, 1);
        self::assertSame($b, $q->dequeue());
        self::assertSame($a, $q->dequeue());
    }

    #endregion 5) heap dogrulugu

    #region 6) comparer (PQ-K5: yon comparer'dan gelir)

    public function testGetComparerDefaultsToOrdinal(): void
    {
        // F.35 (kullanici karari 23.12.2026): varsayilan siralayici ordinal.
        // Eski kilit invariant() idi; yon degisti, kilit tersine cevrildi.
        // Ordinal artik singleton — assertSame kimligi anlamlı.
        self::assertSame(Comparer::ordinal(), (new PriorityQueue())->getComparer());
    }

    public function testDefaultComparerDoesNotRequireIntl(): void
    {
        // Varsayilan kuyruk intl istememeli. Karsilastirilan sey ELEMENT
        // degil ONEMLILIK (priority); ordinal bayt sirasi '1' < '2' verir.
        $q = new PriorityQueue([['x', '2'], ['y', '1']]);
        self::assertSame([['y', '1'], ['x', '2']], self::pairs($q));
    }

    public function testDefaultComparerOrdersStringsByByte(): void
    {
        // AYIRICI VAKA: 'B' (0x42) < 'a' (0x61) bayt sirasinda; ICU
        // kolasyonunda 'a' once gelir. Varsayilanin ordinal oldugunun kilidi.
        $q = new PriorityQueue([['x', 'a'], ['y', 'B']]);
        self::assertSame([['y', 'B'], ['x', 'a']], self::pairs($q));
    }

    /** @requires extension intl */
    public function testComparerInterfaceIsHonoured(): void
    {
        // TERS comparer → max-heap semantigi (ayri MaxPriorityQueue sinifina gerek yok).
        $desc = new class () implements ComparerInterface {
            #[\Override]
            public function compare(mixed $a, mixed $b): int
            {
                return $b <=> $a;
            }

            #[\Override]
            public function __invoke(mixed $a, mixed $b): int
            {
                return $this->compare($a, $b);
            }
        };

        $q = new PriorityQueue([['a', 1], ['b', 3], ['c', 2]], $desc);
        self::assertSame($desc, $q->getComparer());
        self::assertSame('b', $q->dequeue());
        self::assertSame('c', $q->dequeue());
        self::assertSame('a', $q->dequeue());
    }

    /** @requires extension intl */
    public function testCallableComparerIsWrapped(): void
    {
        // madde 2.11: SIRALAMA tarafinda ctor callable SERBEST → CallableComparer.
        $q = new PriorityQueue(
            [['a', 1], ['b', 3], ['c', 2]],
            static fn(mixed $x, mixed $y): int => $y <=> $x
        );
        self::assertInstanceOf(ComparerInterface::class, $q->getComparer());
        self::assertSame('b', $q->dequeue());
        self::assertSame('c', $q->dequeue());
        self::assertSame('a', $q->dequeue());
    }

    /** @requires extension intl */
    public function testStringPrioritiesWithOrdinalComparer(): void
    {
        $q = new PriorityQueue(
            [['x', 'banana'], ['y', 'apple'], ['z', 'cherry']],
            Comparer::ordinal()
        );
        self::assertSame('y', $q->dequeue());
        self::assertSame('x', $q->dequeue());
        self::assertSame('z', $q->dequeue());
    }

    #endregion 6) comparer

    #region 7) madde 4.2 — tek disa aktarim sirasi (PQ-K3)

    /** @requires extension intl */
    public function testToArrayIsDequeueOrder(): void
    {
        $q = new PriorityQueue([['a', 3], ['b', 1], ['c', 2]]);
        $snapshot = self::pairs($q);
        self::assertSame([['b', 1], ['c', 2], ['a', 3]], $snapshot);

        // toArray kuyrugu tuketmez.
        self::assertSame(3, $q->count());
        self::assertSame($snapshot, self::pairs($q), 'toArray yan etkisiz olmali.');
    }

    /** @requires extension intl */
    public function testForeachToArrayJsonShareOneOrder(): void
    {
        // madde 4.2: foreach == toArray == asEnumerable == jsonSerialize.
        $q = new PriorityQueue([['a', 3], ['b', 1], ['c', 2]]);

        $foreach = [];
        foreach ($q as $item) {
            $foreach[] = $item;
        }
        self::assertSame(['b', 'c', 'a'], $foreach);

        $enum = [];
        foreach ($q->asEnumerable() as $item) {
            $enum[] = $item;
        }
        self::assertSame($foreach, $enum, 'asEnumerable foreach ile ayni sirada olmali.');

        // json ikilileri: [element, priority]; element sirasi foreach ile birebir.
        $json = json_decode(json_encode($q), true);
        $jsonElements = array_map(static fn(array $p): mixed => $p[0], $json);
        self::assertSame($foreach, $jsonElements, 'jsonSerialize eleman sirasi foreach ile ayni olmali.');
    }

    /** @requires extension intl */
    public function testJsonSerializeShape(): void
    {
        $q = new PriorityQueue([['a', 3], ['b', 1]]);
        self::assertSame([['b', 1], ['a', 3]], $q->jsonSerialize());
        self::assertSame('[["b",1],["a",3]]', json_encode($q));
    }

    /** @requires extension intl */
    public function testIteratorKeysAreSequential(): void
    {
        // ANAHTAR SEMANTIGI: ureticinin kendi 0..n-1 sayaci (Queue/Stack emsali).
        $q = new PriorityQueue([['a', 2], ['b', 1]]);
        self::assertSame([0, 1], array_keys(iterator_to_array($q->getIterator(), true)));
        self::assertSame(array_keys($q->toArray()), array_keys(iterator_to_array($q->getIterator(), true)));
    }

    /** @requires extension intl */
    public function testIteratorDoesNotConsumeQueue(): void
    {
        $q = new PriorityQueue([['a', 1], ['b', 2]]);
        $first = iterator_to_array($q->getIterator(), false);
        $second = iterator_to_array($q->getIterator(), false);
        self::assertSame($first, $second, 'iki taze iterator ayni icerigi uretmeli.');
        self::assertSame(2, $q->count());
    }

    /** @requires extension intl */
    public function testInLoopMutationDoesNotAffectCurrentTour(): void
    {
        // madde 4.10 (COW takma ad): tur ici mutasyon bu tura YANSIMAZ,
        // exception YOK. Queue/Stack I-2 probe'unun PriorityQueue karsiligi.
        $q = new PriorityQueue([['a', 1], ['b', 2], ['c', 3]]);
        $seen = [];
        foreach ($q as $item) {
            $seen[] = $item;
            $q->clear(); // tur ici yikim
        }
        self::assertSame(['a', 'b', 'c'], $seen, 'tur COW gorunumle tamamlanmali.');
        self::assertSame(0, $q->count());
    }

    /** @requires extension intl */
    public function testInLoopDequeueDoesNotAffectCurrentTour(): void
    {
        $q = new PriorityQueue([['a', 1], ['b', 2], ['c', 3]]);
        $seen = [];
        foreach ($q as $item) {
            $seen[] = $item;
            $q->dequeue();
        }
        self::assertSame(['a', 'b', 'c'], $seen);
        self::assertSame(0, $q->count());
    }

    #endregion 7) madde 4.2

    #region 8) asEnumerable sozlesmesi

    /** @requires extension intl */
    public function testAsEnumerableReturnsFreshConcreteEnumerable(): void
    {
        $q = new PriorityQueue([['a', 1]]);
        $first = $q->asEnumerable();
        $second = $q->asEnumerable();

        self::assertInstanceOf(EnumerableInterface::class, $first);
        self::assertNotSame($first, $second, 'her cagri TAZE ornek (durum paylasimi yok).');
    }

    public function testAsEnumerableNativeReturnTypeIsInterface(): void
    {
        // K1-A kilidi (G6c-3c paritesi): native donus tipi arayuz, somut
        // bilgi docblock'ta.
        $method = new \ReflectionMethod(PriorityQueue::class, 'asEnumerable');
        self::assertSame(EnumerableInterface::class, (string) $method->getReturnType());
    }

    /** @requires extension intl */
    public function testAsEnumerableCountIsNonEnumerated(): void
    {
        // Sayim O(1) kanali: koleksiyonun kendi Countable kapisindan gecmeli
        // (madde 86d — sayim sorgusu akis gezmesin).
        $q = new PriorityQueue([['a', 1], ['b', 2], ['c', 3]]);
        $e = $q->asEnumerable();

        $count = 0; // ref parametresi int — null OLMAZ (handover kurali)
        self::assertTrue($e->tryGetNonEnumeratedCount($count));
        self::assertSame(3, $count);
        self::assertSame(3, $e->count());
        self::assertSame(3, $q->count(), 'count() zinciri tuketmemeli.');
    }

    /** @requires extension intl */
    public function testAsEnumerableDoubleConsumption(): void
    {
        $q = new PriorityQueue([['a', 3], ['b', 1], ['c', 2]]);
        $e = $q->asEnumerable();

        $first = [];
        foreach ($e as $v) {
            $first[] = $v;
        }
        $second = [];
        foreach ($e as $v) {
            $second[] = $v;
        }
        self::assertSame($first, $second, 'cift tuketim paritesi (madde 4.12).');
        self::assertSame(['b', 'c', 'a'], $first);
    }

    /** @requires extension intl */
    public function testEnumerableChainWorks(): void
    {
        $q = new PriorityQueue();
        foreach ([['job-a', 5], ['job-b', 1], ['job-c', 3], ['job-d', 9]] as [$j, $p]) {
            $q->enqueue($j, $p);
        }
        $names = $q->asEnumerable()
            ->where(static fn(string $j): bool => $j !== 'job-c')
            ->select(static fn(string $j): string => strtoupper($j))
            ->toArray();

        self::assertSame(['JOB-B', 'JOB-A', 'JOB-D'], array_values($names));
    }

    #endregion 8) asEnumerable sozlesmesi

    #region 9) serilestirme (madde 3.6 / 3.8 / 3.9)

    /** @requires extension intl */
    public function testSerializationRoundTrip(): void
    {
        $q = new PriorityQueue([['a', 3], ['b', 1], ['c', 2]]);
        $restored = unserialize(serialize($q));

        self::assertInstanceOf(PriorityQueue::class, $restored);
        self::assertSame(3, $restored->count());
        self::assertSame(self::pairs($q), self::pairs($restored));
        self::assertHeapInvariant($restored);
    }

    /** @requires extension intl */
    public function testSerializationPayloadShape(): void
    {
        // Madde 3.4: ic temsil (heap dizilimi, size) payload'a GIRMEZ;
        // yalniz v + d (ve gerekiyorsa c).
        $payload = (new PriorityQueue([['a', 3], ['b', 1]]))->__serialize();
        self::assertSame(['v', 'd'], array_keys($payload));
        self::assertSame(1, $payload['v']);
        self::assertSame([['b', 1], ['a', 3]], $payload['d']);
    }

    /** @requires extension intl */
    public function testSerializationPayloadIsDeterministic(): void
    {
        // Ayni icerik = ayni payload: farkli ekleme siralari farkli heap
        // dizilimi uretir ama payload sirali oldugu icin ayni kalmali.
        $a = new PriorityQueue([['x', 1], ['y', 2]]);
        $b = new PriorityQueue([['y', 2], ['x', 1]]);
        self::assertSame(serialize($a), serialize($b));
    }

    /** @requires extension intl */
    public function testDefaultComparerIsNotSerialized(): void
    {
        // Madde 3.9: varsayilan karsilastirici payload'a girmez (Queue/SortedSet
        // ile ayni sozlesme). F.35: varsayilan artik ordinal.
        $payload = (new PriorityQueue([['a', 1]]))->__serialize();
        self::assertArrayNotHasKey('c', $payload);
    }

    /** @requires extension intl */
    public function testCustomComparerSurvivesRoundTrip(): void
    {
        // F.35: ordinal ARTIK varsayilan oldugu icin payload'a girmez; bu
        // test ozel karsilastiricinin payload'a girdigini kanitlamak icin
        // gercekten ozel bir comparer istiyor: invariant().
        $q = new PriorityQueue([['a', 1], ['b', 2]], Comparer::invariant());
        $payload = $q->__serialize();
        self::assertArrayHasKey('c', $payload);
        self::assertInstanceOf(ComparerInterface::class, $payload['c']);

        $restored = unserialize(serialize($q));
        // Comparer::__unserialize taze nesne uretir — singleton kimligi
        // round-trip'te KORUNMAZ (bilincli kirilma, madde 3.9 belge notu).
        // Bu yuzden kimlik degil DAVRANIS dogrulanir: invariant'da 'a'(97)
        // ile 'B'(66) siralamasi ICU kolasyonuna gore -1; ordinal'da 1.
        self::assertInstanceOf(ComparerInterface::class, $restored->getComparer());
        self::assertSame(-1, $restored->getComparer()->compare('a', 'B'));
        self::assertSame(self::pairs($q), self::pairs($restored));
    }

    /** @requires extension intl */
    public function testCallableComparerRejectsSerialization(): void
    {
        // madde 2.11: callable ile kurulan kuyruk serilestirilemez.
        $q = new PriorityQueue(
            [['a', 1]],
            static fn(mixed $x, mixed $y): int => $x <=> $y
        );
        $this->expectException(\Gek\Collections\Exceptions\NotSupportedException::class);
        serialize($q);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function corruptPayloadProvider(): iterable
    {
        yield 'bos payload' => [[]];
        yield 'v yok' => [['d' => []]];
        yield 'd yok' => [['v' => 1]];
        yield 'v bilinmeyen surum' => [['v' => 99, 'd' => []]];
        yield 'v dizi-degil' => [['v' => 'bir', 'd' => []]];
        yield 'd dizi-degil' => [['v' => 1, 'd' => 'abc']];
    }

    /**
     * @dataProvider corruptPayloadProvider
     *
     * @param array<string, mixed> $payload
      * @requires extension intl
     */
    public function testCorruptPayloadThrows(array $payload): void
    {
        // Madde 3.8: ham TypeError sizintisi yerine tanimli istisna.
        $this->expectException(InvalidArgumentException::class);
        (new PriorityQueue())->__unserialize($payload);
    }

    /** @requires extension intl */
    public function testCorruptComparerPayloadThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PriorityQueue())->__unserialize([
            'v' => 1,
            'd' => [],
            'c' => 'comparer-olamaz',
        ]);
    }

    /** @requires extension intl */
    public function testCorruptPairInPayloadThrows(): void
    {
        // Payload dis girdi: "d" ikili yapisi da dogrulanmali (madde 3.8 —
        // sessiz bozuk yapi yerine exception).
        $this->expectException(InvalidArgumentException::class);
        (new PriorityQueue())->__unserialize([
            'v' => 1,
            'd' => [['a', 1], 'bozuk'],
        ]);
    }

    /** @requires extension intl */
    public function testUnserializeRebuildsHeapFromUnorderedData(): void
    {
        // Bozuk/dagirik "d" payload'i bile gecerli heap kurmali (heapify).
        $q = new PriorityQueue();
        $q->__unserialize([
            'v' => 1,
            'd' => [['a', 9], ['b', 2], ['c', 5], ['d', 1]],
        ]);
        self::assertHeapInvariant($q);
        self::assertSame('d', $q->peek());
    }

    #endregion 9) serilestirme

    #region 10) yuzey kilidi

    public function testSurfaceLocks(): void
    {
        $ref = new ReflectionClass(PriorityQueue::class);

        // PQ-K2: CollectionInterface UYGULAMAZ (add/contains/remove tanimsiz).
        self::assertFalse(
            $ref->implementsInterface(\Gek\Collections\Contracts\CollectionInterface::class),
            'PriorityQueue CollectionInterface uygulamamali (PQ-K2).'
        );
        self::assertTrue($ref->implementsInterface(PriorityQueueInterface::class));
        self::assertTrue($ref->implementsInterface(\Countable::class));
        self::assertTrue($ref->implementsInterface(\IteratorAggregate::class));
        self::assertTrue($ref->implementsInterface(\JsonSerializable::class));
        self::assertTrue($ref->implementsInterface(\Gek\Collections\Enumerables\Contracts\AsEnumerableInterface::class));

        // SPL miras YOK (madde 1.6) — parent SplHeap/SplPriorityQueue olmamali.
        self::assertFalse(
            is_subclass_of(PriorityQueue::class, \SplPriorityQueue::class, true),
            'SplPriorityQueue miras alinamaz (madde 1.6).'
        );
        self::assertFalse(
            is_subclass_of(PriorityQueue::class, \SplHeap::class, true),
            'SplHeap miras alinamaz (madde 1.6).'
        );
        self::assertFalse($ref->getParentClass(), 'Sinifin parent\'i olmamali.');

        // ArrayAccess YOK (oncelik kuyruguna indeks erisimi semantik olarak
        // anlamsiz — Queue emsali).
        self::assertFalse($ref->implementsInterface(\ArrayAccess::class));

        // Iterator DEGIL, IteratorAggregate (madde 4.1).
        self::assertFalse($ref->implementsInterface(\Iterator::class));

        // Motor sabitleri: quaternary (PQ-K7).
        $arity = $ref->getConstant('ARITY');
        $log2 = $ref->getConstant('LOG2_ARITY');
        self::assertSame(4, $arity);
        self::assertSame(2, $log2);
        self::assertSame($arity, 1 << $log2, 'Arity 2\'nin kuvveti olmali (bit-shift temeli).');
    }

    public function testInterfaceDeclaresOnlyPriorityContract(): void
    {
        // PQ-K2: arayuzde add/contains/remove OLMAMALI.
        $ref = new ReflectionClass(PriorityQueueInterface::class);
        $names = array_map(
            static fn(\ReflectionMethod $m): string => $m->getName(),
            $ref->getMethods()
        );

        foreach (['enqueue', 'dequeue', 'peek', 'tryDequeue', 'tryPeek', 'dequeueEnqueue', 'enqueueDequeue', 'enqueueRange', 'getComparer'] as $expected) {
            self::assertContains($expected, $names, "PriorityQueueInterface::{$expected} tanimli olmali.");
        }
        foreach (['add', 'addRange', 'contains', 'remove', 'clear', 'toArray'] as $forbidden) {
            self::assertNotContains(
                $forbidden,
                $names,
                "PriorityQueueInterface::{$forbidden} OLMAMALI (PQ-K2 — koleksiyon sozlesmesi tanimsiz)."
            );
        }
    }

    #endregion 10) yuzey kilidi

    #region 11) buyuk olcek dayanikliligi

    /** @requires extension intl */
    public function testFiftyThousandEnqueueDequeueFullDrain(): void
    {
        $q = new PriorityQueue();
        $vals = range(1, 50000);
        shuffle($vals);
        foreach ($vals as $v) {
            $q->enqueue($v, $v);
        }
        self::assertHeapInvariant($q);

        $prev = PHP_INT_MIN;
        $n = 0;
        while ($q->count() > 0) {
            $v = $q->dequeue();
            self::assertGreaterThan($prev, $v);
            $prev = $v;
            $n++;
        }
        self::assertSame(50000, $n);
        self::assertSame(0, $q->count());
        self::assertSame([], $q->toArray());
    }

    #endregion 11) buyuk olcek dayanikliligi
}
