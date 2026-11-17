<?php

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\LookupInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\Grouping;
use Gek\Collections\Enumerables\Iterators\Lookup;
use Gek\Collections\StringEqualityComparer;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * F.27-G6c-2a (K8) — toLookup yuzeyi: Lookup::Create terminali
 * (DECISIONS 2.28 G6c-2 K8; baseline probe g6c2a_probe TL1-TL14).
 */
class ToLookupTest extends TestCase
{
    /**
     * @return array{0: LookupInterface<string, string>, 1: list<string>}
     */
    private function makeLookup(): array
    {
        $src = ['a', 'ab', 'b'];
        $lookup = (new Enumerable($src))->toLookup(static fn($v) => strlen($v) === 1 ? 'one' : 'two');

        return [$lookup, $src];
    }

    public function testConcreteTypeAndInterfaces(): void
    {
        [$lookup] = $this->makeLookup();

        $this->assertSame(Lookup::class, get_class($lookup));
        $this->assertInstanceOf(LookupInterface::class, $lookup);
        $this->assertInstanceOf(\Countable::class, $lookup);
        $this->assertInstanceOf(\ArrayAccess::class, $lookup);
    }

    public function testGroupContent(): void
    {
        [$lookup] = $this->makeLookup();

        $this->assertSame(['a', 'b'], iterator_to_array($lookup['one']));
        $this->assertSame(['ab'], iterator_to_array($lookup['two']));
    }

    public function testCountAndContains(): void
    {
        [$lookup] = $this->makeLookup();

        $this->assertCount(2, $lookup);
        $this->assertTrue($lookup->contains('one'));
        $this->assertFalse($lookup->contains('three'));
    }

    /**
     * Yok-erisim: bos akis + paylasim kimligi (Lookup::$emptyStream;
     * Enumerable::empty() ad gocu sonrasi da kilitli — E3/E6 vakalari).
     */
    public function testMissReturnsSharedEmptyStream(): void
    {
        [$lookup] = $this->makeLookup();

        $a = $lookup['yok1'];
        $b = $lookup['yok2'];

        $this->assertCount(0, $a);
        $this->assertSame($a, $b, 'yok-erisimleri ayni paylasilan bos akisi dondurur');
        $this->assertInstanceOf(EnumerableInterface::class, $a);
    }

    public function testElementSelector(): void
    {
        $lookup = (new Enumerable([1, 2, 3]))
            ->toLookup(static fn($v) => $v % 2, static fn($v) => $v * 10);

        $this->assertSame([10, 30], iterator_to_array($lookup[1]));
        $this->assertSame([20], iterator_to_array($lookup[0]));
    }

    public function testEqualityComparerAppliesToKeys(): void
    {
        $ci = StringEqualityComparer::ordinalIgnoreCase();

        $lookup = (new Enumerable(['a', 'A', 'b']))
            ->toLookup(static fn($v) => $v, null, $ci);

        $this->assertCount(2, $lookup);
        $this->assertSame(['a', 'A'], iterator_to_array($lookup['a']));
    }

    /**
     * NULL ANAHTAR TASINIR (TL8 kilidi): CreateForJoin'in kavrama-disi
     * dalindan farkli — .NET Lookup paritesi, cakisma politikasi yoktur.
     */
    public function testNullKeyIsCarried(): void
    {
        $lookup = (new Enumerable([1, 2]))->toLookup(static fn($v) => null);

        $this->assertCount(1, $lookup);
        $this->assertSame([1, 2], iterator_to_array($lookup[null]));
    }

    /**
     * Iki kez gezinti PARITE (Lookup stateless-gezilebilir; Grouping taze).
     */
    public function testTwoTraversalsParity(): void
    {
        $lookup = (new Enumerable([1, 2, 3]))->toLookup(static fn($v) => $v % 2);

        $this->assertSame(
            iterator_to_array($lookup[1]),
            iterator_to_array($lookup[1])
        );
    }

    /**
     * groupBy (lazy akis) ile offsetGet kapısından içerik paritesi (TL10).
     * KAPI NOTU: Grouping ArrayAccess uyguladigi icin iterator_to_array()
     * ARRAY dalina duser — kiyas acik foreach/offsetGet ile yapilir.
     */
    public function testParityWithGroupBy(): void
    {
        $src = ['a', 'ab', 'b', 'cd'];
        $keyFn = static fn($v) => strlen($v);

        $lookup = (new Enumerable($src))->toLookup($keyFn);
        $groups = (new Enumerable($src))->groupBy($keyFn);

        $ok = true;
        $seenKeys = [];
        foreach ($groups as $k => $g) {
            $seenKeys[] = $k;
            $rowGb = [];
            foreach ($g as $v) {
                $rowGb[] = $v;
            }
            $rowLk = [];
            foreach ($lookup[$k] as $v) {
                $rowLk[] = $v;
            }
            if ($rowGb !== $rowLk) {
                $ok = false;
            }
        }

        $this->assertTrue($ok, 'groupBy ile offsetGet icerik paritesi');
        $this->assertSame([1, 2], $seenKeys, 'groupBy akisi GRUP ANAHTARI tasir (KE karari)');
    }

    /**
     * KEISIF kilidi (TL14): Lookup uzerinde foreach SAYAC anahtari uretir;
     * grup-anahtarli erisim offsetGet iledir. toLookup'un LookupInterface
     * donmesinin gerekcesi bu iki kapinin ayri olmasidir.
     */
    public function testForeachUsesCounterKeys(): void
    {
        $lookup = (new Enumerable(['a', 'ab', 'b', 'cd']))
            ->toLookup(static fn($v) => strlen($v));

        $keys = [];
        foreach ($lookup as $k => $g) {
            $keys[] = $k;
            $this->assertInstanceOf(Grouping::class, $g);
        }

        $this->assertSame([0, 1], $keys);
    }

    /**
     * Reflection imza kilidi (madde 2.26 kalibi): arayuz + govde paritesi.
     */
    public function testSignatureLock(): void
    {
        foreach ([Enumerable::class, EnumerableInterface::class] as $class) {
            $m = (new ReflectionClass($class))->getMethod('toLookup');
            $params = array_map(static fn($p) => $p->getName(), $m->getParameters());

            $this->assertSame(
                ['keySelector', 'elementSelector', 'equalityComparer'],
                $params,
                $class . ' parametre listesi'
            );
            $this->assertFalse($m->getParameters()[0]->isDefaultValueAvailable());
            $this->assertTrue($m->getParameters()[1]->isDefaultValueAvailable());
            $this->assertTrue($m->getParameters()[2]->isDefaultValueAvailable());
        }
    }
}