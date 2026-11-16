<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Tests\Enumerables\Fixtures\CountChannelFakeEnumerable;
use PHPUnit\Framework\TestCase;

/**
 * F.27-G6c-3b-5 — sayim kanali uc-kapi kilidi (DECISIONS 2.29 G6c-3b-5).
 *
 * resolveCount() sirasi (ILK-ESESEN-KAZANIR + DUR kurali):
 *   1. EnumerableChainInterface -> findCount()
 *   2. EnumerableInterface      -> tryGetNonEnumeratedCount()
 *   3. is_countable             -> count()
 * Bir kapi eslesip sayim URETEMEZSE (null/false) sonraki kapuya dusulmez;
 * tuketici tam gezintiye iner.
 *
 * Fixtures/CountChannelFakeEnumerable 115 metodu BadMethodCallException ile
 * patlatir; boylece kanalin `count()` DEGIL `tryGetNonEnumeratedCount()`
 * cagirdigi KANITLANIR (count() cagrilsa test patlardı).
 */
final class CountChannelTest extends TestCase
{
    #region kapi 2: EnumerableInterface

    public function testGate2UsesTryGetNotCount(): void
    {
        $fake = new CountChannelFakeEnumerable();
        $fake->items = ['a', 'b', 'c'];
        $fake->tryResult = true;
        $fake->tryValue = 7; // icerikten FARKLI: kanal gercekten tryGet okuyor

        $e = new Enumerable($fake);
        $n = 0;
        // count() patlardi (BadMethodCall); kanal tryGet ile 7 donduruyor.
        $this->assertTrue($e->tryGetNonEnumeratedCount($n), 'kapi 2 tryGet ile yakalamali');
        $this->assertSame(7, $n, 'tryGet degeri kullanilmali (icerik degil)');
        $this->assertSame(7, $e->count(), 'count() da kanali kullanmali, patlamamali');
        $this->assertGreaterThanOrEqual(2, $fake->tryCalls, 'kanal en az iki kez tryGet cagirmali');
    }

    public function testGate2FalseStopsAndFallsBackToFullWalk(): void
    {
        $fake = new CountChannelFakeEnumerable();
        $fake->items = ['a', 'b', 'c'];
        $fake->tryResult = false; // kapi eslesti ama sayim URETEEDI -> DUR

        $e = new Enumerable($fake);
        $n = 0;
        $this->assertFalse($e->tryGetNonEnumeratedCount($n), 'tryGet false -> try false (DUR)');
        // DUR: sonraki kapuya dusmedi; tuketici tam gezintiyle dogru saydi.
        $this->assertSame(3, $e->count(), 'tam gezinti icerigi saymali');
    }

    #endregion kapi 2

    #region kapi 1: zincir dugumu once gelir

    public function testGate1ChainTakesPrecedenceOverCountable(): void
    {
        // take(2) zincir dugumu (kapi 1 findCount=2); child dizi sayilabilir
        // ama kapi 1 once geldigi icin zincir sayimi (2) kullanilmali.
        $e = (new Enumerable([1, 2, 3, 4, 5]))->take(2);
        $this->assertInstanceOf(EnumerableChainInterface::class, $this->readIterable($e));
        $n = 0;
        $this->assertTrue($e->tryGetNonEnumeratedCount($n));
        $this->assertSame(2, $n, 'kapi 1 zincir findCount degeri (min(child,n))');
    }

    public function testGate1NullStopsWithoutFallingToCountable(): void
    {
        // where() zincir dugumu findCount override ETMEZ (null). Child dizi
        // sayilabilir OLSA DA kapi 1 null donerse DUR kurali isler; sayim
        // tam gezintiye iner (try=false). ESKI _countFn devrinde de false idi.
        $e = (new Enumerable([1, 2, 3]))->where(static fn(int $v): bool => $v > 0);
        $n = 0;
        $this->assertFalse($e->tryGetNonEnumeratedCount($n), 'kapi 1 null -> DUR (is_countable a dusmez)');
        $this->assertSame(3, $e->count(), 'tam gezinti dogru sayar');
    }

    #endregion kapi 1

    #region kapi 3: is_countable

    public function testGate3CountableCollectionIsLive(): void
    {
        // Kapı 3 CANLI: ayni akis iki sayim arasinda kaynak buyurse farki
        // gosterir (countFactoryOf snapshotu degil, her sorguda yeniden okur).
        $coll = new \Gek\Collections\ArrayList([1, 2, 3]);
        $e = $coll->asEnumerable();
        $n1 = 0;
        $this->assertTrue($e->tryGetNonEnumeratedCount($n1));
        $this->assertSame(3, $n1);
        $coll->add(4);
        $n2 = 0;
        $this->assertTrue($e->tryGetNonEnumeratedCount($n2));
        $this->assertSame(4, $n2, 'kapı 3 sayimi CANLI olmali');
    }

    #endregion kapi 3

    #region yardimci

    /** Enumerable'in korumalı $iterable alanini reflection ile okur. */
    private function readIterable(Enumerable $e): mixed
    {
        // PHP 8.1+ setAccessible() gereksiz (8.5'te deprecated).
        return (new \ReflectionProperty(Enumerable::class, 'iterable'))->getValue($e);
    }

    #endregion yardimci
}
