<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\RepeatIterator;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Iterator;
use IteratorAggregate;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Traversable;

/**
 * F.27-G6d — RepeatIterator: CHAIN modeli (K3) + sinir sozlemesi fixi (K1) +
 * count<0 throw (K2) + reversedCopy O(1) (K4) + final (K5) + AsEnumerable
 * YOK (K6). RangeIterator G6c-2b (RangeGenerationTest) paritesi.
 *
 * ESKI probe baseline kilitleri: `workspace/g6d_repeat_probe.php` (28 vaka;
 * 8 FARK TAMAMI BEKLENTI = 4 canli bug duzeltmesi, 0 BEKLENMEYEN). Buglar:
 *  BUG 1 reverse() her zaman THROW (reversedCopy -> offsetGet(0) tuzağı),
 *  BUG 2 offsetGet(0) atiyor / offsetGet(count) atmiyordu,
 *  BUG 3 tip kontrolsuz offsetGet/offsetExists (1.5/null/true gecerliydi),
 *  BUG 4 repeat(x,-1)->count() === -1 (sessiz yanlis sonuc).
 */
final class RepeatGenerationTest extends TestCase
{
    #region A) CHAIN modeli (K3 — M2 paritesi)

    public function testRepeatIteratorIsChainNotIterator(): void
    {
        $r = new RepeatIterator('x', 3);

        self::assertInstanceOf(EnumerableChainInterface::class, $r);
        self::assertInstanceOf(IteratorAggregate::class, $r);
        self::assertNotInstanceOf(Iterator::class, $r, 'K3: Iterator protokoli dustu (mutable-index bug kokeni).');
    }

    public function testRepeatIteratorIsFinal(): void
    {
        // K5: final (RangeIterator/emsal motorlar final; alt sinif taramasi 0).
        self::assertTrue((new ReflectionClass(RepeatIterator::class))->isFinal());
    }

    public function testRepeatIteratorExposesNoAsEnumerable(): void
    {
        // K6: AsEnumerableInterface EKLENMEZ (kanitsiz yuzey — 2.20/2.24/2.26/2.27
        // emsal zinciri). RangeIterator'daki varligi count($fn) delege dalii
        // yuzunden; RepeatIterator'da o dal yok.
        self::assertNotInstanceOf(AsEnumerableInterface::class, new RepeatIterator('x', 3));
    }

    public function testRepeatIteratorFindCountIsCount(): void
    {
        self::assertSame(4, (new RepeatIterator('x', 4))->findCount());
        self::assertSame(0, (new RepeatIterator('x', 0))->findCount());
    }

    public function testRepeatIteratorReversedChainShortcutIsNull(): void
    {
        // Ureticinin child'i yok; reversed() trait varsayilani null
        // (ters akis ReversedCopyInterface ile uretilir, zincir kisayolu degil).
        self::assertNull((new RepeatIterator('x', 3))->reversed());
    }

    public function testGetIteratorProducesFreshGenerator(): void
    {
        $r  = new RepeatIterator('x', 4);
        $g1 = $r->getIterator();
        $g2 = $r->getIterator();

        self::assertInstanceOf(Traversable::class, $g1);
        $acc = [];
        foreach ($g1 as $v) {
            $acc[] = $v;
        }
        self::assertSame(['x', 'x', 'x', 'x'], $acc);
        self::assertSame(['x', 'x', 'x', 'x'], iterator_to_array($g2), 'g2 taze kalmali.');
    }

    public function testKeysArePositions(): void
    {
        $keys = [];
        foreach (new RepeatIterator('x', 3) as $k => $v) {
            $keys[] = $k;
        }
        self::assertSame([0, 1, 2], $keys);
    }

    public function testNestedConsumptionIsCorrect(): void
    {
        // K3 KAPANIŞ KILIDI: ESKI Iterator modelinde durum paylasimi ic ice
        // tuketimi kirabilirdi; CHAIN modeli 3x3=9 dogru degerini verir.
        $r  = new RepeatIterator('x', 3);
        $e1 = new Enumerable($r);
        $e2 = new Enumerable($r);
        $dis = [];
        $ic  = 0;
        foreach ($e1 as $v) {
            $dis[] = $v;
            foreach ($e2 as $v2) {
                $ic++;
            }
        }
        self::assertSame(['x', 'x', 'x'], $dis);
        self::assertSame(9, $ic, 'Ic ice tuketim 3x3=9 (durum tasimayan model).');
    }

    public function testParallelIteratorsAreIndependent(): void
    {
        // K3 KAPANIŞ KILIDI: ayni kaynaktan iki iterator paralel ilerlerken
        // birbirinin durumunu bozmaz (ESKI $index alani paylasimliydi).
        $r   = new RepeatIterator('x', 5);
        $itA = (new Enumerable($r))->getIterator();
        $itB = (new Enumerable($r))->getIterator();
        $A   = [];
        $B   = [];
        $itA->rewind();
        $itB->rewind();
        while ($itA->valid() && $itB->valid()) {
            $A[] = $itA->current();
            $B[] = $itB->current();
            $itA->next();
            $itB->next();
        }
        self::assertCount(5, $A);
        self::assertCount(5, $B, 'Paralel iteratorlar bagimsiz.');
    }

    public function testReconsumable(): void
    {
        $e = new Enumerable(new RepeatIterator('x', 3));
        self::assertSame(['x', 'x', 'x'], $e->toArray());
        self::assertSame(['x', 'x', 'x'], $e->toArray(), 'Ikinci tuketim ayni sonucu vermeli.');
    }

    #endregion A) CHAIN modeli

    #region B) Sinir sozlemesi (K1 — BUG 2 + BUG 3 duzeltmesi)

    public function testOffsetGetZeroIsValid(): void
    {
        // BUG 2 kilidi: ESKI `$offset <= 0` guard'i offsetGet(0)'i atiyordu;
        // 0 meşru indekstir.
        self::assertSame('x', (new RepeatIterator('x', 3))->offsetGet(0));
    }

    public function testOffsetGetLastIndexIsValid(): void
    {
        self::assertSame('x', (new RepeatIterator('x', 3))->offsetGet(2));
    }

    public function testOffsetGetCountThrows(): void
    {
        // BUG 2 kilidi: ESKI `$offset > $this->count` guard'i offsetGet(count)'u
        // GECIRIYORDU; dogru aralik [0, count-1].
        $this->expectException(ArgumentOutOfRangeException::class);
        (new RepeatIterator('x', 3))->offsetGet(3);
    }

    public function testOffsetGetNegativeThrows(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        (new RepeatIterator('x', 3))->offsetGet(-1);
    }

    public function testOffsetGetNonIntThrows(): void
    {
        // BUG 3 kilidi: ESKI kod offsetGet(1.5)/offsetGet(true) deger
        // donduruyordu; is_int korumasi (RangeIterator paritesi).
        $r = new RepeatIterator('x', 3);
        foreach ([1.5, null, true, '1', 'x'] as $bad) {
            $threw = false;
            try {
                $r->offsetGet($bad);
            } catch (ArgumentOutOfRangeException) {
                $threw = true;
            }
            self::assertTrue($threw, 'offsetGet(' . var_export($bad, true) . ') throw etmeli.');
        }
    }

    public function testOffsetExistsMatrix(): void
    {
        // BUG 3 kilidi: offsetExists yalniz INT + [0, count) gercekleri.
        $r = new RepeatIterator('x', 3);

        self::assertTrue($r->offsetExists(0));
        self::assertTrue($r->offsetExists(2));
        self::assertFalse($r->offsetExists(3));
        self::assertFalse($r->offsetExists(-1));
        self::assertFalse($r->offsetExists(1.5), 'float artk false (ESKI: true).');
        self::assertFalse($r->offsetExists(null), 'null artk false (ESKI: true).');
        self::assertFalse($r->offsetExists(true));
        self::assertFalse($r->offsetExists('1'));
    }

    public function testElementByKeyZeroWorks(): void
    {
        // BUG 1/2 yan ayağı: ElementTrait ArrayAccess tuketicisi
        // offsetExists+offsetGet kullanir; elementByKey(0) ESKI kodda patliyordu.
        self::assertSame('x', Enumerable::repeat('x', 3)->elementByKey(0));
        self::assertSame('x', Enumerable::repeat('x', 3)->elementByKey(2));
    }

    #endregion B) Sinir sozlemesi

    #region C) count<0 throw (K2 — BUG 4 duzeltmesi, C1 paritesi)

    public function testNegativeCountThrows(): void
    {
        // BUG 4 kilidi: ESKI kod sessiz geciyordu; repeat(x,-1)->count() === -1
        // (docblock int<0,max> yalan) + sessiz bos akis.
        $this->expectException(ArgumentOutOfRangeException::class);
        new RepeatIterator('x', -1);
    }

    public function testNegativeCountStaticRepeatThrows(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        Enumerable::repeat('x', -1);
    }

    public function testZeroCountIsValid(): void
    {
        // K2 siniri: negatif ATIYOR, sifir GECERLI (bos akis).
        self::assertSame([], Enumerable::repeat('x', 0)->toArray());
        self::assertSame(0, (new RepeatIterator('x', 0))->count());
    }

    #endregion C) count<0 throw

    #region D) reverse paritesi (K4 — BUG 1 duzeltmesi)

    public function testReverseWorks(): void
    {
        // BUG 1 kilidi: ESKI reversedCopy() -> offsetGet(0) cagrisi nedeniyle
        // repeat(...)->reverse() HER ZAMAN throw veriyordu (probe R5).
        self::assertSame(['x', 'x', 'x'], Enumerable::repeat('x', 3)->reverse()->toArray());
    }

    public function testReverseEmpty(): void
    {
        self::assertSame([], Enumerable::repeat('x', 0)->reverse()->toArray());
    }

    public function testReversedCopyKeysArePositions(): void
    {
        // Anahtar sozlemesi: ters akista da konum bastan sayilir (RangeIterator
        // paritesi) — tekrarlayicida deger sabit, tek fark anahtar sirasi.
        $keys = [];
        foreach ((new RepeatIterator('x', 3))->reversedCopy() as $k => $v) {
            $keys[] = $k;
        }
        self::assertSame([2, 1, 0], $keys);
    }

    public function testOldCreateReversedSurfaceGone(): void
    {
        // K4: eski protected createReversed() yardimcisi silindi; tek giris
        // reversedCopy() (yuzey kilidi).
        self::assertFalse(
            method_exists(RepeatIterator::class, 'createReversed'),
            'createReversed() eski yardimci — reversedCopy() tek kaynak.'
        );
    }

    #endregion D) reverse paritesi

    #region E) Sayim kanali + zincir paritesi

    public function testCountChannelO1(): void
    {
        $e  = new Enumerable(new RepeatIterator('x', 5));
        $c  = -1;
        $ok = $e->tryGetNonEnumeratedCount($c);
        self::assertTrue($ok);
        self::assertSame(5, $c);
    }

    public function testChainOperatorsParity(): void
    {
        // Probe R11 paritesi: zincir operatorleri ESKI davranisi korur.
        self::assertSame(5, Enumerable::repeat(2, 5)->where(static fn($v) => $v === 2)->count());
        self::assertSame(['x', 'x'], Enumerable::repeat('x', 5)->take(2)->toArray());
        self::assertSame([4, 4, 4], Enumerable::repeat(2, 3)->select(static fn($v) => $v * 2)->toArray());
        self::assertSame([7], Enumerable::repeat(7, 4)->distinct()->toArray());
    }

    public function testValueMayBeNull(): void
    {
        // null deger meşru tekrar nesnesidir (deger != varlik).
        $e = new Enumerable(new RepeatIterator(null, 3));
        self::assertSame([null, null, null], $e->toArray());
        self::assertSame(3, $e->count());
    }

    #endregion E) Sayim kanali + zincir paritesi
}
