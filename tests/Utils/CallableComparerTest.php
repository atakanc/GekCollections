<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Utils;

use Gek\Collections\CallableComparer;
use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Exceptions\NotSupportedException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * CallableComparer + Comparer::createFromCallable + Comparer::normalize
 * (DECISIONS 2.11).
 */
class CallableComparerTest extends TestCase
{
    // ---- CallableComparer: temel sarmalama -------------------------------

    public function testCallableComparerImplementsInterface(): void
    {
        $c = new CallableComparer(fn($a, $b) => $a <=> $b);
        $this->assertInstanceOf(ComparerInterface::class, $c);
    }

    public function testCompareDelegatesToCallable(): void
    {
        $c = new CallableComparer(fn($a, $b) => strlen((string) $a) <=> strlen((string) $b));
        $this->assertSame(-1, $c->compare('a', 'abc'));
        $this->assertSame(1, $c->compare('abc', 'a'));
        $this->assertSame(0, $c->compare('ab', 'cd'));
    }

    public function testInvokeMatchesCompare(): void
    {
        $c = new CallableComparer(fn($a, $b) => $a <=> $b);
        $this->assertSame($c->compare(1, 2), $c(1, 2));
        $this->assertSame(-1, $c(1, 2));
        $this->assertSame(1, $c(2, 1));
        $this->assertSame(0, $c(1, 1));
    }

    public function testAcceptsNonClosureCallable(): void
    {
        // callable bir string (isimlendirilmis fonksiyon) de olabilir
        $c = new CallableComparer('strcmp');
        $this->assertLessThan(0, $c->compare('a', 'b'));
        $this->assertGreaterThan(0, $c->compare('b', 'a'));
        $this->assertSame(0, $c->compare('a', 'a'));
    }

    // ---- Comparer::createFromCallable ------------------------------------

    public function testCreateFromCallableReturnsCallableComparer(): void
    {
        $c = Comparer::createFromCallable(fn($a, $b) => $a <=> $b);
        $this->assertInstanceOf(CallableComparer::class, $c);
        $this->assertSame(-1, $c->compare(1, 2));
    }

    // ---- Comparer::normalize: SARALAMA ONCELIGI (kritik) -----------------

    public function testNormalizeNullReturnsDefault(): void
    {
        $default = Comparer::ordinal();
        $this->assertSame($default, Comparer::normalize(null, $default));
    }

    /** @requires extension intl */
    public function testNormalizeComparerInterfaceReturnedAsIs(): void
    {
        $cmp = Comparer::ordinal();
        $default = Comparer::invariant();
        // ComparerInterface aynen doner, sarilmaz
        $this->assertSame($cmp, Comparer::normalize($cmp, $default));
    }

    public function testNormalizeCallableIsWrapped(): void
    {
        $default = Comparer::ordinal();
        $fn = fn($a, $b) => $a <=> $b;
        $result = Comparer::normalize($fn, $default);
        $this->assertInstanceOf(CallableComparer::class, $result);
        $this->assertSame(-1, $result->compare(1, 2));
    }

    /**
     * KRITIK: hem ComparerInterface uygulayan hem __invoke iceren bir nesne
     * callable SAYILIR. normalize() once instanceof'a bakmali; yoksa bu nesne
     * gereksiz yere CallableComparer'a sarilir.
     */
    public function testNormalizePrefersInstanceOfOverCallable(): void
    {
        $dual = new class implements ComparerInterface {
            public int $compareCalls = 0;

            public function compare(mixed $a, mixed $b): int
            {
                $this->compareCalls++;
                return $a <=> $b;
            }

            public function __invoke(mixed $a, mixed $b): int
            {
                return $this->compare($a, $b);
            }
        };

        // Nesne gercekten callable olmali (oncelik testinin anlamli olmasi icin)
        $this->assertTrue(is_callable($dual), 'test onkosulu: nesne callable olmali');

        $default = Comparer::ordinal();
        $result = Comparer::normalize($dual, $default);

        // Ayni nesne aynen donmeli, CallableComparer'a sarilmamali
        $this->assertSame($dual, $result);
        $this->assertNotInstanceOf(CallableComparer::class, $result);

        // compare() dogrudan cagrilir (sarmalama yok)
        $result->compare(1, 2);
        $this->assertSame(1, $dual->compareCalls);
    }

    // ---- __serialize: fail-fast kilidi (madde 3.9) -----------------------

    public function testSerializeThrows(): void
    {
        $c = new CallableComparer(fn($a, $b) => $a <=> $b);
        $this->expectException(NotSupportedException::class);
        $this->expectExceptionMessage('cannot be serialized');
        serialize($c);
    }

    public function testSerializeMessagePointsToNamedClass(): void
    {
        $c = new CallableComparer(fn($a, $b) => $a <=> $b);
        try {
            serialize($c);
            $this->fail('NotSupportedException bekleniyordu');
        } catch (NotSupportedException $e) {
            $this->assertStringContainsString('named ComparerInterface class', $e->getMessage());
        }
    }

    // ---- Yapi kilidi: __serialize imzasi ---------------------------------

    public function testSerializeMethodSignature(): void
    {
        $m = new ReflectionMethod(CallableComparer::class, '__serialize');
        $this->assertSame(0, $m->getNumberOfParameters());
        $ret = $m->getReturnType();
        $this->assertInstanceOf(ReflectionNamedType::class, $ret);
        $this->assertSame('array', $ret->getName());
    }
}
