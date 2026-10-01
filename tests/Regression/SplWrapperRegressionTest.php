<?php

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\QueueSpl;
use Gek\Collections\Spl\FixedArray;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Bu iki kusur paketin framework'ten ayrıştırılmasından beri vardı ve
 * Enumerable::__construct'ın genişletilmesi / count() override'ı ile giderildi:
 *
 *  1) Enumerable::__construct(Iterator) Very dar olduğu için IteratorAggregate
 *     olan \SplFixedArray reddediliyordu -> Spl\FixedArray::asEnumerable() TypeError.
 *  2) QueueSpl, count() override etmedigi icin CollectionTrait ->
 *     asEnumerable()->count() -> Countable hizli yolu -> QueueSpl::count()
 *     sonsuz oz-yinelemesi (bellek tasmasi).
 */
class SplWrapperRegressionTest extends TestCase
{
    public function testEnumerableConstructorAcceptsIterable(): void
    {
        $param = (new ReflectionMethod(Enumerable::class, '__construct'))->getParameters()[0];

        $this->assertSame('iterable', (string)$param->getType());
    }

    public function testFixedArrayAsEnumerableWorks(): void
    {
        $fa = new FixedArray(4);
        $fa[0] = 10;
        $fa[1] = 20;
        $fa[2] = 30;
        $fa[3] = 40;

        $this->assertSame(100, $fa->asEnumerable()->sum());
        $this->assertSame([20, 30, 40], $fa->asEnumerable()->where(fn($v) => $v > 15)->toArray());
        $this->assertSame(200, $fa->asEnumerable()->select(fn($v) => $v * 2)->sum());
        $this->assertSame(2, $fa->asEnumerable()->count(fn($v) => $v >= 30));
        $this->assertSame(4, $fa->count());
        $this->assertSame(25.0, $fa->asEnumerable()->average());
        $this->assertSame(40, $fa->asEnumerable()->max());
        $this->assertSame(10, $fa->asEnumerable()->min());
    }

    public function testFixedArrayAsEnumerableReturnsEnumerableInterface(): void
    {
        $fa = new FixedArray(2);
        $fa[0] = 1;
        $fa[1] = 2;

        $this->assertInstanceOf(Enumerable::class, $fa->asEnumerable());
    }

    public function testQueueSplCountDoesNotRecurse(): void
    {
        $q = new QueueSpl();
        $q->push('a');
        $q->push('b');
        $q->push('c');

        // Düz count SPL sayacını kullanmalı
        $this->assertSame(3, $q->count());

        // callable dalları asEnumerable üzerinden saymalı
        $this->assertSame(2, $q->asEnumerable()->count(fn($v) => $v !== 'b'));
        $this->assertSame(3, $q->count(), 'callable sayımdan sonra düz count korunmalı');
    }

    public function testQueueSplPeekAndClear(): void
    {
        $q = new QueueSpl();
        $q->push(1);
        $q->push(2);

        $this->assertSame(1, $q->peek());
        $this->assertSame(2, $q->count());

        $q->clear();
        $this->assertSame(0, $q->count());
    }

    public function testQueueSplAsEnumerableCountMatches(): void
    {
        $q = new QueueSpl();
        $q->push(5);
        $q->push(10);

        $this->assertSame(15, $q->asEnumerable()->sum());
        $this->assertSame(2, $q->asEnumerable()->count());
    }

    /**
     * Diğer tüm Spl wrapper'larda count() zaten override edilmişti;
     * QueueSpl ile aynı davranşa kavuştu.
     */
    public function testAllSplWrappersOverrideCount(): void
    {
        $classes = [
            \Gek\Collections\Spl\Stack::class,
            \Gek\Collections\Spl\Queue::class,
            \Gek\Collections\Spl\MaxHeap::class,
            \Gek\Collections\Spl\MinHeap::class,
            \Gek\Collections\Spl\FixedArray::class,
            \Gek\Collections\Spl\ObjectStorage::class,
            \Gek\Collections\Spl\DoublyLinkedList::class,
            \Gek\Collections\Spl\PriorityQueue::class,
            QueueSpl::class,
        ];

        foreach ($classes as $class) {
            $this->assertSame(
                $class,
                (new ReflectionMethod($class, 'count'))->getDeclaringClass()->getName(),
                "$class kendi count() metodu ile sonsuz özyinelemeyi kesmeli"
            );
        }
    }
}
