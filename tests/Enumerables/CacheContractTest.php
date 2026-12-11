<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\CachedIterator;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use PHPUnit\Framework\TestCase;

/**
 * F.27-G6c-3b-6 — cache() hedef model + CachedIterator zincir dugumu kilidi.
 *
 * Kopya model (DECISIONS 2.29 G6c-3b-6): closure + `$shared` memoize numarasi
 * KALKTI; CachedIterator bir EnumerableChainInterface dugumudur ve paylasilan
 * ornek `$iterable` alaninin kendisidir. Cache durumu sozlesmesi:
 *  - SON-URETICILER (count/entryAt/rangeIterator/reversedCopy): cache yoksa
 *    InvalidOperationException (sessiz tamponlama YOK).
 *  - KISAYOLLAR (findCount/reversed): cache yoksa NOTR null; sonuc yine dogru,
 *    sadece yavas.
 *
 * Bilincli semantik degisim (kullanici karari 16.11): cache(true) CAGRI
 * ANINDA tamponlar (ESKI G6c-3a arasi: ilk gezinimde). Iki zamanlama da
 * asagida kilitlenir.
 */
final class CacheContractTest extends TestCase
{
    #region zamanlama: lazy / eager

    public function testCacheLazyPopulatesOnFirstTraversal(): void
    {
        $walks = 0;
        $src = new class ($walks) implements \IteratorAggregate {
            /** @param int-ref $walks */
            public function __construct(private int &$walks) {}
            public function getIterator(): \Traversable
            {
                $this->walks++;
                yield 1;
                yield 2;
                yield 3;
            }
        };
        $c = (new Enumerable($src))->cache();
        $this->assertSame(0, $walks, 'cache() cagrisi kaynagi GEZMEMELI (lazy)');
        $this->assertSame([1, 2, 3], $c->toArray());
        $this->assertSame(1, $walks, 'ilk gezinim kaynagi tam persin');
        $this->assertSame([1, 2, 3], $c->toArray(), 'ikinci gezinim tampondan okumali');
        $this->assertSame(1, $walks, 'kaynak IKINCI kez gezilmemeli (memoize)');
    }

    public function testCacheEagerPopulatesAtCallTime(): void
    {
        // BILINCLI SEMANTIK DEGISIMI: executeIterator=true cagri aninda tamponlar.
        $walks = 0;
        $src = new class ($walks) implements \IteratorAggregate {
            /** @param int-ref $walks */
            public function __construct(private int &$walks) {}
            public function getIterator(): \Traversable
            {
                $this->walks++;
                yield 'a';
                yield 'b';
            }
        };
        $c = (new Enumerable($src))->cache(true);
        $this->assertSame(1, $walks, 'cache(true) KURULUMDA tamponlamali (eager)');
        $this->assertSame(['a', 'b'], $c->toArray());
        $this->assertSame(1, $walks, 'tampon hazir; kaynak yeniden gezilmez');
    }

    public function testCacheEagerOnConsumedGeneratorThrows(): void
    {
        // F.23 D-b paritesi: tuketilmis generator eager tamponlamada Throwable.
        $gen = (static function () { yield 1; yield 2; })();
        foreach ($gen as $_x) { /* tuketildi */ }
        $this->expectException(\Throwable::class);
        (new Enumerable($gen))->cache(true);
    }

    #endregion zamanlama

    #region sayim kanali (findCount)

    public function testCacheCountShortcutNullBeforePopulatedLiveAfter(): void
    {
        $c = Enumerable::wrap([1, 2, 3])->cache();
        $n = 0;
        $this->assertFalse($c->tryGetNonEnumeratedCount($n), 'cache dolmadan sayim NOTR (findCount null)');
        $this->assertSame(3, $c->count(), 'sayim tam gezintiyle dogru (kisa yol yokken de)');
        $this->assertTrue($c->tryGetNonEnumeratedCount($n), 'cache dolunca kisa yol ACILIR');
        $this->assertSame(3, $n);
    }

    public function testCacheEagerCountShortcutImmediate(): void
    {
        $c = Enumerable::wrap([1, 2, 3, 4])->cache(true);
        $n = 0;
        $this->assertTrue($c->tryGetNonEnumeratedCount($n), 'eager cache sayimi hemen bilir');
        $this->assertSame(4, $n);
    }

    #endregion sayim kanali

    #region son-ureticiler: populate-oncesi throw

    public function testTerminalSurfaceThrowsBeforePopulated(): void
    {
        $it = new CachedIterator([1, 2, 3]);
        $this->assertFalse($it->isCached());
        $this->expectException(InvalidOperationException::class);
        $it->count();
    }

    public function testEntryAtThrowsBeforePopulated(): void
    {
        $it = new CachedIterator([1, 2, 3]);
        $this->expectException(InvalidOperationException::class);
        $it->entryAt(0);
    }

    public function testRangeIteratorThrowsBeforePopulated(): void
    {
        $it = new CachedIterator([1, 2, 3]);
        $this->expectException(InvalidOperationException::class);
        $it->rangeIterator(0);
    }

    public function testReversedCopyThrowsBeforePopulated(): void
    {
        $it = new CachedIterator([1, 2, 3]);
        $this->expectException(InvalidOperationException::class);
        $it->reversedCopy();
    }

    #endregion son-ureticiler

    #region son-ureticiler: populate-sonrasi dogru sonuc

    public function testTerminalSurfacesAfterPopulate(): void
    {
        $it = new CachedIterator(['a' => 1, 'b' => 2, 'c' => 3], executeIterator: true);
        $this->assertTrue($it->isCached());
        $this->assertSame(3, $it->count());
        $this->assertSame(['a', 1], $it->entryAt(0), 'entryAt anahtari AYNEN korur');
        $this->assertSame(['c', 3], $it->entryAt(-1), 'entryAt negatif indeks sondan sayar');
        $this->assertSame(
            ['b' => 2, 'c' => 3],
            iterator_to_array($it->rangeIterator(1, 2), true),
            'rangeIterator dilimi anahtar KORUYARAK verir'
        );
        $this->assertSame([], iterator_to_array($it->rangeIterator(99), true), 'aralik disi dilim BOS akistir (throw degil)');
        $this->assertSame(
            ['c' => 3, 'b' => 2, 'a' => 1],
            iterator_to_array($it->reversedCopy(), true),
            'reversedCopy anahtar KORUYARAK ters akitir'
        );
    }

    public function testEntryAtOutOfRangeThrows(): void
    {
        $it = new CachedIterator([1, 2, 3], executeIterator: true);
        $this->expectException(ArgumentOutOfRangeException::class);
        $it->entryAt(5);
    }

    #endregion son-ureticiler

    #region anahtar tipi korunumu (madde 4.12 + kopya depolama karari)

    public function testCachePreservesObjectKeys(): void
    {
        // PHP DIZISI object anahtari int|string'e zorlardı; list-kayit deposu
        // anahtar tipini AYNEN tasir. Kaynak generator olmali (dizi-literal'i
        // object anahtar TASIYAMAZ — "Cannot access offset of type stdClass").
        $k1 = new \stdClass();
        $k2 = new \stdClass();
        $src = new class ($k1, $k2) implements \IteratorAggregate {
            public function __construct(private \stdClass $k1, private \stdClass $k2) {}
            public function getIterator(): \Traversable
            {
                yield $this->k1 => 'x';
                yield $this->k2 => 'y';
            }
        };
        $c = (new Enumerable($src))->cache();
        $seen = [];
        foreach ($c as $k => $v) {
            $this->assertInstanceOf(\stdClass::class, $k, 'anahtar object olarak geri gelmeli');
            $seen[spl_object_id($k)] = $v;
        }
        $this->assertSame(['x', 'y'], array_values($seen));
        $this->assertArrayHasKey(spl_object_id($k1), $seen, 'object anahtar tipi KAYBOLMADI');
        $this->assertArrayHasKey(spl_object_id($k2), $seen);
    }

    #endregion anahtar tipi korunumu

    #region reversed kisa yolu + zincir butunlugu

    public function testCachedMotorIsChainNode(): void
    {
        $it = new CachedIterator([1, 2, 3]);
        $this->assertInstanceOf(EnumerableChainInterface::class, $it);
        $this->assertNull($it->reversed(), 'cache dolmadan reversed NOTR (null)');
        $this->assertNull($it->findCount(), 'cache dolmadan findCount NOTR (null)');
        iterator_to_array($it->getIterator(), false); // tamponu doldur
        $this->assertNotNull($it->reversed(), 'cache dolunca reversed tamponsuz ters akitir');
        $this->assertSame(3, $it->findCount());
    }

    public function testReverseOverCacheUsesShortcut(): void
    {
        // cache(true) + reverse(): ters akis tamponun ters gorunumudur.
        $c = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3])->cache(true);
        $this->assertSame(
            ['c' => 3, 'b' => 2, 'a' => 1],
            $c->reverse()->toArray(true)
        );
    }

    public function testCacheDoubleConsumptionWithGeneratorSource(): void
    {
        // Ana vaka: tek-tuketim generator cache ile cok-tuketimli olur.
        $gen = (static function () { yield 1; yield 2; yield 3; })();
        $c = (new Enumerable($gen))->cache();
        $this->assertSame([1, 2, 3], $c->toArray());
        $this->assertSame([1, 2, 3], $c->toArray(), 'generator kaynak cache ile yeniden okunabilir');
    }

    /** @requires extension intl */
    public function testCacheTypeNarrowingAfterOrder(): void
    {
        // K1 paritesi: order()->cache() duz Enumerable dondurur (thenBy duser).
        $c = Enumerable::wrap([3, 1, 2])->order()->cache();
        $this->assertNotInstanceOf(
            \Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface::class,
            $c
        );
        $this->assertSame([1, 2, 3], $c->toArray());
    }

    #endregion reversed kisa yolu

    #region kopru kalinti kontrolu

    public function testBridgeHelpersAreGone(): void
    {
        // G6c-3b-6 KOPRU YIKIMI: factoryOf/iteratorize fiziksel olarak yok.
        $rc = new \ReflectionClass(Enumerable::class);
        $this->assertFalse($rc->hasMethod('factoryOf'), 'factoryOf geri gelmesin');
        $this->assertFalse($rc->hasMethod('iteratorize'), 'iteratorize geri gelmesin');
        $this->assertFalse($rc->hasMethod('derive'), 'derive geri gelmesin');
        $this->assertFalse($rc->hasMethod('countFactoryOf'), 'countFactoryOf geri gelmesin');
        $this->assertFalse($rc->hasProperty('_countFn'), '_countFn alani geri gelmesin');
    }

    #endregion kopru kalinti kontrolu
}
