<?php

namespace Gek\Collections\Tests\Utils;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\DefaultEqualityComparer;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * Comparer ve EqualityComparer testleri.
 */
class ComparerTest extends TestCase
{
    // ---- Comparer --------------------------------------------------------

    public function testComparerIsSingleton(): void
    {
        $this->assertSame(Comparer::Default(), Comparer::Default());
    }

    public function testComparerImplementsInterface(): void
    {
        $this->assertInstanceOf(ComparerInterface::class, Comparer::Default());
    }

    public function testCompareIntegers(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare(1, 1));
        $this->assertSame(-1, $c->compare(1, 2));
        $this->assertSame(1, $c->compare(2, 1));
    }

    public function testCompareFloats(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare(1.5, 1.5));
        $this->assertSame(-1, $c->compare(1.5, 2.5));
        $this->assertSame(1, $c->compare(2.5, 1.5));
    }

    public function testCompareStrings(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare('abc', 'abc'));
        $this->assertSame(-1, $c->compare('abc', 'def'));
        $this->assertSame(1, $c->compare('def', 'abc'));
    }

    public function testCompareNull(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare(null, null));
        $this->assertSame(-1, $c->compare(null, 1));
        $this->assertSame(1, $c->compare(1, null));
    }

    public function testCompareMixedTypes(): void
    {
        $c = Comparer::Default();
        // int vs float
        $this->assertSame(0, $c->compare(1, 1.0));
        $this->assertSame(-1, $c->compare(1, 2.0));
    }

    public function testComparerInvoke(): void
    {
        $c = Comparer::Default();
        $this->assertSame(-1, $c(1, 2));
        $this->assertSame(1, $c(2, 1));
        $this->assertSame(0, $c(1, 1));
    }

    public function testCompareComparableInterface(): void
    {
        $a = new class implements ComparableInterface {
            public function compareTo(mixed $other): int
            {
                return $this->value <=> $other->value;
            }
            public int $value = 10;
        };

        $b = new class implements ComparableInterface {
            public function compareTo(mixed $other): int
            {
                return $this->value <=> $other->value;
            }
            public int $value = 20;
        };

        $c = Comparer::Default();
        $this->assertSame(-1, $c->compare($a, $b));
        $this->assertSame(1, $c->compare($b, $a));
    }

    // ---- EqualityComparer ------------------------------------------------

    public function testEqualityComparerIsSingleton(): void
    {
        $this->assertSame(EqualityComparer::Default(), EqualityComparer::Default());
    }

    public function testDefaultEqualityComparerEqualsObjects(): void
    {
        $ec = EqualityComparer::Default();

        $this->assertTrue($ec->equalsObjects(1, 1));
        $this->assertFalse($ec->equalsObjects(1, 2));
        $this->assertTrue($ec->equalsObjects('a', 'a'));
        $this->assertFalse($ec->equalsObjects('a', 'b'));
        $this->assertTrue($ec->equalsObjects(1.5, 1.5));
        $this->assertFalse($ec->equalsObjects(1.5, 2.5));
        $this->assertTrue($ec->equalsObjects(true, true));
        $this->assertFalse($ec->equalsObjects(true, false));
        $this->assertTrue($ec->equalsObjects(null, null));
    }

    public function testDefaultEqualityComparerStrict(): void
    {
        $ec = EqualityComparer::Default();
        // === kullanılır: 1 !== '1'
        $this->assertFalse($ec->equalsObjects(1, '1'));
        $this->assertFalse($ec->equalsObjects(1, true));
    }

    public function testEqualityComparerInvoke(): void
    {
        $ec = EqualityComparer::Default();
        $this->assertTrue($ec(1, 1));
        $this->assertFalse($ec(1, 2));
    }

    public function testGetHashCodeObjectConsistency(): void
    {
        $ec = EqualityComparer::Default();

        // Aynı değer aynı hash'i üretmeli
        $this->assertSame($ec->getHashCodeObject(42), $ec->getHashCodeObject(42));
        $this->assertSame($ec->getHashCodeObject('hello'), $ec->getHashCodeObject('hello'));
        $this->assertSame($ec->getHashCodeObject(3.14), $ec->getHashCodeObject(3.14));
        $this->assertSame($ec->getHashCodeObject(true), $ec->getHashCodeObject(true));
        $this->assertSame($ec->getHashCodeObject(null), $ec->getHashCodeObject(null));
    }

    public function testGetHashCodeObjectDifferentValues(): void
    {
        $ec = EqualityComparer::Default();

        // Farklı değerler genellikle farklı hash üretir (garanti değil ama pratikte)
        $this->assertNotSame($ec->getHashCodeObject(1), $ec->getHashCodeObject(2));
        $this->assertNotSame($ec->getHashCodeObject('a'), $ec->getHashCodeObject('b'));
    }

    public function testGetHashCodeObjectReturnsInt(): void
    {
        $ec = EqualityComparer::Default();
        $this->assertIsInt($ec->getHashCodeObject(42));
        $this->assertIsInt($ec->getHashCodeObject('test'));
        $this->assertIsInt($ec->getHashCodeObject(3.14));
        $this->assertIsInt($ec->getHashCodeObject(true));
        $this->assertIsInt($ec->getHashCodeObject(null));
        $this->assertIsInt($ec->getHashCodeObject([1, 2, 3]));
    }

    public function testEqualsMethod(): void
    {
        $ec = EqualityComparer::Default();
        $this->assertTrue($ec->equals($ec));
        $this->assertTrue($ec->equals(new DefaultEqualityComparer()));
        $this->assertFalse($ec->equals("string"));
        $this->assertFalse($ec->equals(42));
    }

    public function testGetHashCode(): void
    {
        $ec = EqualityComparer::Default();
        $this->assertIsInt($ec->getHashCode());
        // Aynı sınıf aynı hash'i üretmeli
        $this->assertSame($ec->getHashCode(), (new DefaultEqualityComparer())->getHashCode());
    }

    // ---- Custom Comparer -------------------------------------------------

    public function testCustomComparer(): void
    {
        $ci = new class implements ComparerInterface {
            public function compare(mixed $a, mixed $b): int
            {
                return strlen((string)$a) <=> strlen((string)$b);
            }
            public function __invoke(mixed $a, mixed $b): int
            {
                return $this->compare($a, $b);
            }
            public function equals(mixed $other): bool
            {
                return false;
            }
            public function getHashCode(): int
            {
                return 0;
            }
        };

        $this->assertSame(-1, $ci->compare('a', 'abc'));
        $this->assertSame(1, $ci->compare('abc', 'a'));
        $this->assertSame(0, $ci->compare('ab', 'cd'));
    }

    // ---- KeyValuePair equality -------------------------------------------

    public function testKeyValuePairEquals(): void
    {
        $a = new KeyValuePair('key', 'value');
        $b = new KeyValuePair('key', 'value');
        $c = new KeyValuePair('key', 'other');
        $d = new KeyValuePair('other', 'value');

        $this->assertTrue($a->equals($b));
        $this->assertFalse($a->equals($c));
        $this->assertFalse($a->equals($d));
        $this->assertFalse($a->equals("not-a-kvp"));
    }

    public function testKeyValuePairHashCode(): void
    {
        $a = new KeyValuePair('key', 'value');
        $b = new KeyValuePair('key', 'value');

        $this->assertSame($a->getHashCode(), $b->getHashCode());
    }

    public function testKeyValuePairGetSet(): void
    {
        $kvp = new KeyValuePair('k', 'v');
        $this->assertSame('k', $kvp->getKey());
        $this->assertSame('v', $kvp->getValue());

        $kvp->setKey('k2');
        $kvp->setValue('v2');
        $this->assertSame('k2', $kvp->getKey());
        $this->assertSame('v2', $kvp->getValue());
    }
}
