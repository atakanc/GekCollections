<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Stack;
use PHPUnit\Framework\TestCase;

/**
 * Stack: CollectionInterface + LIFO (push/pop/peek).
 */
class StackTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $s = new Stack();
        $this->assertInstanceOf(CollectionInterface::class, $s);
        $this->assertSame(0, $s->count());
    }

    public function testConstructFromIterable(): void
    {
        $s = new Stack([1, 2, 3]);
        $this->assertSame(3, $s->count());
        // Son eklenen (3) tepede
        $this->assertSame(3, $s->peek());
    }

    public function testPushPop(): void
    {
        $s = new Stack();
        $s->push(1);
        $s->push(2);
        $s->push(3);

        $this->assertSame(3, $s->pop());
        $this->assertSame(2, $s->pop());
        $this->assertSame(1, $s->pop());
        $this->assertSame(0, $s->count());
    }

    public function testPeek(): void
    {
        $s = new Stack([1, 2, 3]);
        $this->assertSame(3, $s->peek());
        // peek öğeyi çıkarmaz
        $this->assertSame(3, $s->count());
    }

    public function testPeekEmptyThrows(): void
    {
        $s = new Stack();
        $this->expectException(InvalidOperationException::class);
        $s->peek();
    }

    public function testPopEmptyThrows(): void
    {
        $s = new Stack();
        $this->expectException(InvalidOperationException::class);
        $s->pop();
    }

    public function testTryPeek(): void
    {
        $s = new Stack([1, 2]);
        $this->assertTrue($s->tryPeek($v));
        $this->assertSame(2, $v);

        $s->clear();
        $this->assertFalse($s->tryPeek($v));
        $this->assertNull($v);
    }

    public function testTryPop(): void
    {
        $s = new Stack([1, 2]);
        $this->assertTrue($s->tryPop($v));
        $this->assertSame(2, $v);
        $this->assertSame(1, $s->count());

        $s->clear();
        $this->assertFalse($s->tryPop($v));
        $this->assertNull($v);
    }

    public function testAddIsPush(): void
    {
        $s = new Stack();
        $s->add(10);
        $this->assertSame(10, $s->peek());
    }

    public function testAddRange(): void
    {
        $s = new Stack([1]);
        $s->addRange([2, 3]);
        $this->assertSame(3, $s->count());
        $this->assertSame(3, $s->peek());
    }

    public function testContains(): void
    {
        $s = new Stack([1, 2, 3]);
        $this->assertTrue($s->contains(2));
        $this->assertFalse($s->contains(99));
    }

    public function testRemove(): void
    {
        $s = new Stack([1, 2, 3, 2]);
        $this->assertTrue($s->remove(2));
        $this->assertSame(3, $s->count());
        $this->assertFalse($s->remove(99));
    }

    public function testClear(): void
    {
        $s = new Stack([1, 2, 3]);
        $s->clear();
        $this->assertSame(0, $s->count());
    }

    public function testCountWithPredicate(): void
    {
        $s = new Stack([1, 2, 3, 4, 5, 6]);
        $this->assertSame(6, $s->count());
        $this->assertSame(3, $s->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testToArray(): void
    {
        $s = new Stack([1, 2, 3]);
        // toArray() internal array'i (push sırası) döndürür
        $this->assertSame([1, 2, 3], $s->toArray());
    }

    public function testIteratorIsLifo(): void
    {
        $s = new Stack([1, 2, 3]);
        $collected = [];
        foreach ($s as $v) {
            $collected[] = $v;
        }
        $this->assertSame([3, 2, 1], $collected);
    }

    public function testAsEnumerable(): void
    {
        $s = new Stack([1, 2, 3]);
        $en = $s->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(6, $en->sum());
    }

    public function testJsonSerialize(): void
    {
        $s = new Stack([1, 2, 3]);
        $this->assertSame('[1,2,3]', json_encode($s));
    }

    public function testSerializeRoundTrip(): void
    {
        $s = new Stack([1, 2, 3]);
        $restored = unserialize(serialize($s));
        $this->assertInstanceOf(Stack::class, $restored);
        $this->assertSame(3, $restored->count());
        $this->assertSame(3, $restored->peek());
    }
}
