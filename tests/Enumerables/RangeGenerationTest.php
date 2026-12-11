<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\RangeIterator;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Iterator;
use IteratorAggregate;
use PHPUnit\Framework\TestCase;
use Traversable;

/**
 * F.27-G6c-2b — Uretim ailesi: range step (K4) + infiniteSequence (K3) +
 * RangeIterator CHAIN modeli (M2) + olu override silimi (O1) + count<0 throw (C1).
 *
 * ESKI probe baseline kilitleri: `workspace/g6c2b_probe.php` (62 vaka,
 * 27 FARK TAMAMI BEKLENTI, 0 BEKLENMEYEN). Bu dosya ayni davranislari
 * kalici phpunit kilidine cevirir.
 */
final class RangeGenerationTest extends TestCase
{
    #region A) RangeIterator CHAIN modeli (M2)

    public function testRangeIteratorIsChainNotIterator(): void
    {
        $r = new RangeIterator(1, 3);

        self::assertInstanceOf(EnumerableChainInterface::class, $r);
        self::assertInstanceOf(IteratorAggregate::class, $r);
        self::assertNotInstanceOf(Iterator::class, $r, 'M2: Iterator protokoli dustu (mutable-index bug kokeni).');
        self::assertTrue((new \ReflectionClass($r))->isFinal(), 'M2: final (kopya hizasi).');
    }

    public function testRangeIteratorFindCountIsCount(): void
    {
        self::assertSame(4, (new RangeIterator(5, 4))->findCount());
        self::assertSame(0, (new RangeIterator(5, 0))->findCount());
    }

    public function testRangeIteratorReversedIsNull(): void
    {
        // Ureticinin child'i yok; reversed() trait varsayilani null (ters akis
        // ReversedCopyInterface ile uretilir, zincir kisayolu degil).
        self::assertNull((new RangeIterator(1, 3))->reversed());
    }

    public function testGetIteratorProducesFreshGenerator(): void
    {
        $r = new RangeIterator(10, 4);
        $g1 = $r->getIterator();
        $g2 = $r->getIterator();

        self::assertInstanceOf(Traversable::class, $g1);
        // Iki taze generator bagimsiz: birini tuketmek digerini etkilemez.
        $it1 = $g1;
        $it1->current();
        $acc = [];
        foreach ($it1 as $v) {
            $acc[] = $v;
        }
        self::assertSame([10, 11, 12, 13], $acc);
        self::assertSame([10, 11, 12, 13], iterator_to_array($g2), 'g2 taze kalmali.');
    }

    public function testNestedConsumptionIsCorrect(): void
    {
        // M2 KAPANIŞ KILIDI: ESKI Iterator modelinde bu 1x4=4 uretiyordu
        // (durum paylasimi); CHAIN modeli 4x4=16 dogru degeri verir.
        $r = new RangeIterator(10, 4);
        $e1 = new Enumerable($r);
        $e2 = new Enumerable($r);
        $dis = [];
        $ic = 0;
        foreach ($e1 as $v) {
            $dis[] = $v;
            foreach ($e2 as $v2) {
                $ic++;
            }
        }
        self::assertSame([10, 11, 12, 13], $dis);
        self::assertSame(16, $ic, 'Ic ice tuketim 4x4=16 (mutable-index bug kapandi).');
    }

    public function testParallelIteratorsAreIndependent(): void
    {
        // M2 KAPANIŞ KILIDI: ESKI modelde A=[100,101,103] B=[100,102,104]
        // (durum paylasimi); CHAIN modeli ikisinde de tam araligi verir.
        $r = new RangeIterator(100, 5);
        $itA = (new Enumerable($r))->getIterator();
        $itB = (new Enumerable($r))->getIterator();
        $A = [];
        $B = [];
        $itA->rewind();
        $itB->rewind();
        while ($itA->valid() && $itB->valid()) {
            $A[] = $itA->current();
            $B[] = $itB->current();
            $itA->next();
            $itB->next();
        }
        self::assertSame([100, 101, 102, 103, 104], $A);
        self::assertSame([100, 101, 102, 103, 104], $B, 'Paralel iteratorlar bagimsiz (bug kapandi).');
    }

    #endregion A) RangeIterator CHAIN modeli

    #region B) Olu override silimi (O1)

    public function testDeadOverridesRemoved(): void
    {
        // O1: sum/min/max/average/containsItem olu override'lari silindi
        // (sifir tuketici; Enumerable terminalleri kendi govdesinde hesaplar).
        $r = new RangeIterator(5, 4);
        foreach (['sum', 'min', 'max', 'average', 'containsItem'] as $m) {
            self::assertFalse(
                method_exists($r, $m),
                "RangeIterator::{$m}() olu override idi, silinmeli (O1)."
            );
        }
    }

    /** @requires extension intl */
    public function testEnumerableTerminalsStillWork(): void
    {
        // Olu override silinse de Enumerable uzerinden ayni sonuclar (parite).
        $e = new Enumerable(new RangeIterator(5, 4));
        self::assertSame(26, $e->sum());
        self::assertSame(6.5, $e->average());
        self::assertSame(5, $e->min());
        self::assertSame(8, $e->max());
        self::assertTrue($e->containsItem(7));
        self::assertFalse($e->containsItem(99));
    }

    #endregion B) Olu override silimi

    #region C) count<0 throw (C1)

    public function testNegativeCountThrows(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        new RangeIterator(0, -1);
    }

    public function testNegativeCountStaticRangeThrows(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        Enumerable::range(0, -1);
    }

    public function testZeroCountIsValid(): void
    {
        // C1 siniri: negatif ATIYOR, sifir GECERLI (bos akis).
        self::assertSame([], Enumerable::range(5, 0)->toArray());
        self::assertSame(0, (new RangeIterator(5, 0))->count());
    }

    #endregion C) count<0 throw

    #region D) range step (K4)

    public function testStepDefaultParity(): void
    {
        // step=1 varsayilani ESKI davranisin birebiridir (parite kilidi).
        self::assertSame([5, 6, 7, 8], Enumerable::range(5, 4)->toArray());
        self::assertSame([5, 6, 7, 8], Enumerable::range(5, 4, 1)->toArray());
        self::assertSame([-3, -2, -1, 0], Enumerable::range(-3, 4)->toArray());
        self::assertSame([], Enumerable::range(0, 0)->toArray());
    }

    public function testStepPositive(): void
    {
        self::assertSame([2, 5, 8, 11], Enumerable::range(2, 4, 3)->toArray());
        self::assertSame([0, 10, 20], Enumerable::range(0, 3, 10)->toArray());
    }

    public function testStepNegative(): void
    {
        // Azalan aralik: start, start-|step|, ...
        self::assertSame([10, 8, 6, 4], Enumerable::range(10, 4, -2)->toArray());
        self::assertSame([3, 2, 1, 0], Enumerable::range(3, 4, -1)->toArray());
    }

    public function testStepZeroThrows(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        Enumerable::range(1, 5, 0);
    }

    public function testStepOffsetGet(): void
    {
        $r = new RangeIterator(2, 4, 3);
        self::assertSame(2, $r[0]);
        self::assertSame(5, $r[1]);
        self::assertSame(11, $r[3]);
    }

    public function testStepOffsetGetOutOfRange(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        new RangeIterator(2, 4, 3)[4];
    }

    public function testStepKeysArePositions(): void
    {
        // Anahtar sozlesmesi: anahtar KONUM (0..count-1), deger start+konum*step.
        self::assertSame([0, 1, 2, 3], array_keys(iterator_to_array((new RangeIterator(2, 4, 3))->getIterator())));
        self::assertSame([0, 1, 2, 3], Enumerable::range(2, 4, 3)->keys()->toArray());
    }

    public function testStepReversedCopy(): void
    {
        // Ters akis: konum count-1..0, deger start+konum*step.
        $r = new RangeIterator(2, 4, 3);
        $out = [];
        foreach ($r->reversedCopy() as $k => $v) {
            $out[$k] = $v;
        }
        self::assertSame([3 => 11, 2 => 8, 1 => 5, 0 => 2], $out);
    }

    public function testStepCountChannel(): void
    {
        // Sayim kanali step'ten bagimsiz: her zaman count.
        $c = 0;
        self::assertTrue(Enumerable::range(2, 4, 3)->tryGetNonEnumeratedCount($c));
        self::assertSame(4, $c);
    }

    public function testStepWithChainOperators(): void
    {
        // step + zincir: where/sum dogru degerler uzerinde calisir (2+5+8+11=26).
        self::assertSame(26, Enumerable::range(2, 4, 3)->sum());
        self::assertSame([5, 8, 11], Enumerable::range(2, 4, 3)->where(static fn(int $v): bool => $v > 2)->toArray());
    }

    public function testCountPredicateStillWorks(): void
    {
        // count($fn) ESKI davranis: asEnumerable->count($fn)'e delege (D24 kilidi).
        self::assertSame(5, (new RangeIterator(1, 10))->count(static fn($v): bool => $v % 2 === 0));
        self::assertSame(10, (new RangeIterator(1, 10))->count());
    }

    #endregion D) range step

    #region E) infiniteSequence (K3)

    public function testInfiniteSequenceDefaultIsIndex(): void
    {
        self::assertSame([0, 1, 2, 3, 4], Enumerable::infiniteSequence()->take(5)->toArray());
    }

    public function testInfiniteSequenceCustomGenerator(): void
    {
        $sq = Enumerable::infiniteSequence(static fn(int $i): int => $i ** 2);
        self::assertSame([0, 1, 4, 9], $sq->take(4)->toArray());
    }

    public function testInfiniteSequenceWithWhere(): void
    {
        // Sonlandirma: where + take (erken cikisli operatorler).
        $even = Enumerable::infiniteSequence()
            ->where(static fn(int $i): bool => $i % 2 === 0)
            ->take(4);
        self::assertSame([0, 2, 4, 6], $even->toArray());
    }

    public function testInfiniteSequenceCountIsNull(): void
    {
        // SAYIM BILINCLI NULL (K3): uretim sayiya bagli olmamalidir.
        $c = 0;
        self::assertFalse(Enumerable::infiniteSequence()->tryGetNonEnumeratedCount($c));
    }

    public function testInfiniteSequenceReconsumable(): void
    {
        // GeneratorIterator FACTORY deseni: her gezinti sayaci sifirdan baslatir.
        $e = Enumerable::infiniteSequence(static fn(int $i): int => $i * 10);
        $t1 = $e->take(3)->toArray();
        $t2 = $e->take(3)->toArray();
        self::assertSame([0, 10, 20], $t1);
        self::assertSame([0, 10, 20], $t2, 'Factory deseni: ikinci tuketim ayni (sayac sifirdan).');
    }

    public function testInfiniteSequenceTakeWhile(): void
    {
        $e = Enumerable::infiniteSequence()->takeWhile(static fn(int $i): bool => $i < 5);
        self::assertSame([0, 1, 2, 3, 4], $e->toArray());
    }

    #endregion E) infiniteSequence
}
