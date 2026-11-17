<?php

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\CollectionType;
use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\HashSet;
use Gek\Collections\StringEqualityComparer;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * F.27-G6c-2a (K1) — toHashSet yuzeyi: toCollection(HashSet) paritesi
 * (DECISIONS 2.28 G6c-2 K1; baseline probe g6c2a_probe TH1-TH12).
 *
 * Kalip notlari: dongude expectException YOK; koleksiyon karsilastirmasi
 * assertSame(a->toArray(), b->toArray()).
 */
class ToHashSetTest extends TestCase
{
    public function testConcreteTypeIsHashSet(): void
    {
        $set = (new Enumerable(['b', 'a']))->toHashSet();

        // get_class: tam sinif, alt sinif/sarmalayici sizamaz (K1-A docblock
        // somut HashSet; native donus SetInterface).
        $this->assertSame(HashSet::class, get_class($set));
        $this->assertInstanceOf(SetInterface::class, $set);
    }

    public function testDuplicatesRemovedFirstSeenOrder(): void
    {
        $set = (new Enumerable(['b', 'a', 'b', 'c']))->toHashSet();

        $this->assertSame(['b', 'a', 'c'], $set->toArray());
    }

    public function testKeysDropped(): void
    {
        $set = (new Enumerable(['x' => 1, 'y' => 1, 'z' => 2]))->toHashSet();

        $this->assertSame([1, 2], array_values($set->toArray()));
    }

    public function testEqualityComparerReachesConstructor(): void
    {
        $ci = StringEqualityComparer::ordinalIgnoreCase();

        $set = (new Enumerable(['a', 'A', 'b']))->toHashSet($ci);

        $this->assertCount(2, $set);
    }

    public function testEmptyFlowProducesEmptySet(): void
    {
        $this->assertCount(0, Enumerable::empty()->toHashSet());
    }

    /**
     * Fabrika modeli: ayni Enumerable iki kez toHashSet'e girebilir.
     */
    public function testRepeatConsumption(): void
    {
        $e = new Enumerable([1, 2, 2]);

        $first = $e->toHashSet()->toArray();
        $second = $e->toHashSet()->toArray();

        $this->assertSame($first, $second);
    }

    public function testAfterChain(): void
    {
        $set = (new Enumerable([1, 2, 3, 4]))
            ->where(static fn($v) => $v > 1)
            ->toHashSet();

        $this->assertSame([2, 3, 4], $set->toArray());
    }

    /**
     * K1 parite kilidi: toHashSet($ec) = toCollection(HashSet, [ec]) —
     * icerik + somut tip + varsayilan yol.
     */
    public function testParityWithToCollection(): void
    {
        $e = new Enumerable(['b', 'a', 'b']);

        $via = $e->toCollection(CollectionType::HashSet);
        $direct = $e->toHashSet();

        $this->assertSame($via->toArray(), $direct->toArray());
        $this->assertSame(get_class($via), get_class($direct));

        $ci = StringEqualityComparer::ordinalIgnoreCase();
        $viaEc = $e->toCollection(CollectionType::HashSet, ['equalityComparer' => $ci]);
        $directEc = $e->toHashSet($ci);

        $this->assertSame($viaEc->toArray(), $directEc->toArray());
    }

    /**
     * Varsayilan EC identity: ayni nesne iki kez → 1 kayit (madde 2.16).
     */
    public function testObjectIdentityDefaultComparer(): void
    {
        $o1 = new \stdClass();
        $o2 = new \stdClass();

        $set = (new Enumerable([$o1, $o2, $o1]))->toHashSet();

        $this->assertCount(2, $set);
    }

    /**
     * callable EC kabul EDILMEZ (madde 2.11 — hash hedefi, arayuz zorunlu).
     * Tip seviyesi kilit: TypeError (mesaj bagimiligi YOK, madde 83).
     */
    public function testCallableEqualityComparerThrowsTypeError(): void
    {
        $e = new Enumerable([1]);

        try {
            $e->toHashSet(static fn($a, $b) => $a === $b);
            $this->fail('callable equalityComparer TypeError atmali (2.11).');
        } catch (\TypeError $ex) {
            $this->addToAssertionCount(1);
        }
    }

    /**
     * Reflection imza kilidi (madde 2.26 kalibi): arayuz + govde paritesi.
     */
    public function testSignatureLock(): void
    {
        foreach ([Enumerable::class, EnumerableInterface::class] as $class) {
            $m = (new ReflectionClass($class))->getMethod('toHashSet');
            $params = array_map(static fn($p) => $p->getName(), $m->getParameters());

            $this->assertSame(['equalityComparer'], $params, $class . ' parametre listesi');
            $this->assertTrue($m->getParameters()[0]->isDefaultValueAvailable());
            $this->assertNull($m->getParameters()[0]->getDefaultValue());
        }
    }
}