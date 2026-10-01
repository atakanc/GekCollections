<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\QueueInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Queue;
use PHPUnit\Framework\TestCase;

/**
 * Queue: QueueInterface + FIFO (enqueue/dequeue/peek).
 *
 * F.5a: sinif artik SPL tabanli (eski dizi tabanli surum silindi; QueueSpl
 * isim devri ile Gek\Queue oldu). Arayuz DAR oldugu icin add/addRange/
 * contains/remove metotlari YOK (F.5a karari — .NET sadagi).
 */
class QueueTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $q = new Queue();
        $this->assertInstanceOf(QueueInterface::class, $q);
        $this->assertSame(0, $q->count());
    }

    public function testConstructFromIterable(): void
    {
        $q = new Queue([1, 2, 3]);
        $this->assertSame(3, $q->count());
        // İlk eklenen (1) başta
        $this->assertSame(1, $q->peek());
    }

    public function testEnqueueDequeue(): void
    {
        $q = new Queue();
        $q->enqueue(1);
        $q->enqueue(2);
        $q->enqueue(3);

        $this->assertSame(1, $q->dequeue());
        $this->assertSame(2, $q->dequeue());
        $this->assertSame(3, $q->dequeue());
        $this->assertSame(0, $q->count());
    }

    public function testPeek(): void
    {
        $q = new Queue([1, 2, 3]);
        $this->assertSame(1, $q->peek());
        // peek öğeyi çıkarmaz
        $this->assertSame(3, $q->count());
    }

    public function testPeekEmptyReturnsNull(): void
    {
        $q = new Queue();
        $this->assertNull($q->peek());
    }

    public function testClear(): void
    {
        $q = new Queue([1, 2, 3]);
        $q->clear();
        $this->assertSame(0, $q->count());
    }

    public function testCountWithPredicate(): void
    {
        $q = new Queue([1, 2, 3, 4, 5, 6]);
        $this->assertSame(6, $q->count());
        $this->assertSame(3, $q->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testIteratorIsFifo(): void
    {
        $q = new Queue([1, 2, 3]);
        $collected = [];
        foreach ($q as $v) {
            $collected[] = $v;
        }
        $this->assertSame([1, 2, 3], $collected);
    }

    public function testAsEnumerable(): void
    {
        $q = new Queue([1, 2, 3]);
        $en = $q->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(6, $en->sum());
    }
}
