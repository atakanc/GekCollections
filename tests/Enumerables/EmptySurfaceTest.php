<?php

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * F.27-G6c-2a (K2) — Empty -> empty ad normalizasyonu kilidi
 * (DECISIONS 2.28 G6c-2 K2; madde 4.5 camelCase; v0.x BC serbesti).
 *
 * TUZAK (madde 85 karsiligi): PHP metot adlarini case-insensitive cozer ve
 * method_exists() DE case-insensitivedir — "sermaye Empty yok" method_exists
 * ile DOGRULANAMAZ (her iki yazim da true doner). Kanit kanonik ad:
 * ReflectionMethod::getName() tanimdaki yazimi dondurur.
 */
class EmptySurfaceTest extends TestCase
{
    public function testCanonicalNameIsCamelCase(): void
    {
        $m = new ReflectionMethod(Enumerable::class, 'empty');

        $this->assertSame('empty', $m->getName(), 'govde kanonik adi empty olmali');
        $this->assertTrue($m->isStatic());

        $i = new ReflectionMethod(EnumerableInterface::class, 'Empty');
        $this->assertSame('empty', $i->getName(), 'arayuz kanonik adi empty olmali');
    }

    public function testEmptyFlowBehavior(): void
    {
        $e = Enumerable::empty();

        $this->assertInstanceOf(EnumerableInterface::class, $e);
        $this->assertSame(0, $e->count());
        $this->assertSame([], $e->toArray());
        $this->assertSame(0, iterator_count($e->getIterator()));
    }

    /**
     * Case-insensitive cozum paritesi: ayni metnin her iki yazimla cagrilmasi
     * (PHP semantigi — ad gocu cagiran kodu KIRMADAN calisir; goc stil
     * normalizasyonudur, davranis aynidir).
     */
    public function testCaseInsensitiveResolutionParity(): void
    {
        $this->assertSame(
            Enumerable::empty()->toArray(),
            Enumerable::Empty()->toArray()
        );
    }
}