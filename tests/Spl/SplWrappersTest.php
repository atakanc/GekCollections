<?php

namespace Gek\Collections\Tests\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Spl\MaxHeap;
use Gek\Collections\Spl\MinHeap;
use Gek\Collections\Spl\PriorityQueue;
use Gek\Collections\Spl\Stack;
use Gek\Collections\Spl\Queue;
use Gek\Collections\Spl\DoublyLinkedList;
use Gek\Collections\Spl\ObjectStorage;
use PHPUnit\Framework\TestCase;

/**
 * Spl wrapper'ları: asEnumerable + count override + temel SPL davranışı.
 */
class SplWrappersTest extends TestCase
{
    // ---- Stack -----------------------------------------------------------

    public function testSplStackPushPop(): void
    {
        $s = new Stack();
        $s->push(1);
        $s->push(2);
        $s->push(3);

        $this->assertSame(3, $s->count());
        $this->assertSame(3, $s->top());
        $this->assertSame(3, $s->pop());
        $this->assertSame(2, $s->pop());
        $this->assertSame(1, $s->count());
    }

    public function testSplStackAsEnumerable(): void
    {
        $s = new Stack();
        $s->push(10);
        $s->push(20);
        $s->push(30);

        $this->assertInstanceOf(AsEnumerableInterface::class, $s);
        $en = $s->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(60, $en->sum());
        $this->assertSame(3, $en->count());
    }

    public function testSplStackCountWithPredicate(): void
    {
        $s = new Stack();
        $s->push(1);
        $s->push(2);
        $s->push(3);
        $s->push(4);

        $this->assertSame(4, $s->count());
        $this->assertSame(2, $s->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    // ---- Queue -----------------------------------------------------------

    public function testSplQueueEnqueueDequeue(): void
    {
        $q = new Queue();
        $q->enqueue(1);
        $q->enqueue(2);
        $q->enqueue(3);

        $this->assertSame(3, $q->count());
        $this->assertSame(1, $q->dequeue());
        $this->assertSame(2, $q->dequeue());
        $this->assertSame(1, $q->count());
    }

    public function testSplQueueAsEnumerable(): void
    {
        $q = new Queue();
        $q->enqueue(10);
        $q->enqueue(20);

        $en = $q->asEnumerable();
        $this->assertSame(30, $en->sum());
        $this->assertSame(2, $en->count());
    }

    // ---- MinHeap ---------------------------------------------------------

    public function testMinHeapExtractsSmallest(): void
    {
        $h = new MinHeap();
        $h->insert(30);
        $h->insert(10);
        $h->insert(20);

        $this->assertSame(10, $h->extract());
        $this->assertSame(20, $h->extract());
        $this->assertSame(30, $h->extract());
        $this->assertSame(0, $h->count());
    }

    public function testMinHeapAsEnumerable(): void
    {
        // Not: SplMinHeap iterator'i destructive (extract eder).
        // Bu test sadece asEnumerable() donen tipini dogrular.
        $h = new MinHeap();
        $h->insert(5);
        $h->insert(3);
        $h->insert(1);

        $this->assertSame(3, $h->count());
        $en = $h->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
    }

    // ---- MaxHeap ---------------------------------------------------------

    public function testMaxHeapExtractsLargest(): void
    {
        $h = new MaxHeap();
        $h->insert(10);
        $h->insert(30);
        $h->insert(20);

        $this->assertSame(30, $h->extract());
        $this->assertSame(20, $h->extract());
        $this->assertSame(10, $h->extract());
    }

    public function testMaxHeapAsEnumerable(): void
    {
        $h = new MaxHeap();
        $h->insert(1);
        $h->insert(2);
        $h->insert(3);

        $en = $h->asEnumerable();
        $this->assertSame(6, $en->sum());
    }

    // ---- PriorityQueue ---------------------------------------------------

    public function testPriorityQueueRespectsPriority(): void
    {
        $pq = new PriorityQueue();
        $pq->insert('low', 1);
        $pq->insert('high', 10);
        $pq->insert('mid', 5);

        $this->assertSame('high', $pq->extract());
        $this->assertSame('mid', $pq->extract());
        $this->assertSame('low', $pq->extract());
    }

    public function testPriorityQueueAsEnumerable(): void
    {
        $pq = new PriorityQueue();
        $pq->insert('a', 1);
        $pq->insert('b', 2);

        $en = $pq->asEnumerable();
        $this->assertSame(2, $en->count());
    }

    // ---- DoublyLinkedList ------------------------------------------------

    public function testDoublyLinkedListPushPop(): void
    {
        $dll = new DoublyLinkedList();
        $dll->push(1);
        $dll->push(2);
        $dll->push(3);

        $this->assertSame(3, $dll->count());
        $this->assertSame(3, $dll->top());
        $this->assertSame(3, $dll->pop());
        $this->assertSame(2, $dll->count());
    }

    public function testDoublyLinkedListAsEnumerable(): void
    {
        $dll = new DoublyLinkedList();
        $dll->push(10);
        $dll->push(20);

        $en = $dll->asEnumerable();
        $this->assertSame(30, $en->sum());
    }

    // ---- ObjectStorage ---------------------------------------------------

    public function testObjectStorageAttachDetach(): void
    {
        $os = new ObjectStorage();
        $obj1 = new \stdClass();
        $obj2 = new \stdClass();

        $os->offsetSet($obj1);
        $os->offsetSet($obj2);

        $this->assertSame(2, $os->count());
        $this->assertTrue($os->offsetExists($obj1));

        $os->offsetUnset($obj1);
        $this->assertSame(1, $os->count());
        $this->assertFalse($os->offsetExists($obj1));
    }

    public function testObjectStorageAsEnumerable(): void
    {
        $os = new ObjectStorage();
        $obj = new \stdClass();
        $obj->value = 42;
        $os->offsetSet($obj);

        $en = $os->asEnumerable();
        $this->assertSame(1, $en->count());
    }

    public function testObjectStorageCountWithPredicate(): void
    {
        $os = new ObjectStorage();
        $a = new \stdClass(); $a->n = 1;
        $b = new \stdClass(); $b->n = 2;
        $c = new \stdClass(); $c->n = 3;
        $os->offsetSet($a);
        $os->offsetSet($b);
        $os->offsetSet($c);

        $this->assertSame(3, $os->count());
        $this->assertSame(2, $os->asEnumerable()->count(fn($o) => $o->n > 1));
    }
}
