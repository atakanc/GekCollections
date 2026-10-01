<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\FixedArrayList;
use PHPUnit\Framework\TestCase;

/**
 * FixedArrayList: ListInterface + SplFixedArray tabanlı.
 */
class FixedArrayListTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $list = new FixedArrayList();
        $this->assertInstanceOf(ListInterface::class, $list);
        $this->assertSame(0, $list->count());
    }

    public function testConstructFromIterable(): void
    {
        $list = new FixedArrayList([1, 2, 3]);
        $this->assertSame(3, $list->count());
        $this->assertSame(1, $list[0]);
        $this->assertSame(3, $list[2]);
    }

    public function testAdd(): void
    {
        $list = new FixedArrayList();
        $list->add(10);
        $list->add(20);
        $this->assertSame(2, $list->count());
        $this->assertSame(10, $list[0]);
        $this->assertSame(20, $list[1]);
    }

    public function testAddRange(): void
    {
        $list = new FixedArrayList([1]);
        $list->addRange([2, 3, 4]);
        $this->assertSame(4, $list->count());
        $this->assertSame(4, $list[3]);
    }

    public function testInsert(): void
    {
        $list = new FixedArrayList([1, 3]);
        $list->insert(1, 2);
        $this->assertSame([1, 2, 3], $list->asEnumerable()->toArray());
    }

    public function testInsertOutOfRangeThrows(): void
    {
        $list = new FixedArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->insert(5, 99);
    }

    public function testInsertRange(): void
    {
        $list = new FixedArrayList([1, 3]);
        $list->insertRange(1, [2, 4]);
        $this->assertSame([1, 2, 4, 3], $list->asEnumerable()->toArray());
    }

    public function testRemoveAt(): void
    {
        $list = new FixedArrayList([1, 2, 3, 4]);
        $list->removeAt(1);
        $this->assertSame([1, 3, 4], $list->asEnumerable()->toArray());
    }

    public function testRemoveAtOutOfRangeThrows(): void
    {
        $list = new FixedArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->removeAt(5);
    }

    public function testRemoveRange(): void
    {
        $list = new FixedArrayList([1, 2, 3, 4, 5, 6]);
        $list->removeRange(1, 3);
        $this->assertSame([1, 5, 6], $list->asEnumerable()->toArray());
    }

    public function testRemoveAll(): void
    {
        $list = new FixedArrayList([1, 2, 3, 4, 5, 6]);
        $removed = $list->removeAll(fn($v) => $v % 2 === 0);
        $this->assertSame(3, $removed);
        $this->assertSame([1, 3, 5], $list->asEnumerable()->toArray());
    }

    public function testContains(): void
    {
        $list = new FixedArrayList([1, 2, 3]);
        $this->assertTrue($list->contains(2));
        $this->assertFalse($list->contains(99));
    }

    public function testRemove(): void
    {
        $list = new FixedArrayList([1, 2, 3, 2]);
        $this->assertTrue($list->remove(2));
        $this->assertSame([1, 3, 2], $list->asEnumerable()->toArray());
        $this->assertFalse($list->remove(99));
    }

    public function testIndexOf(): void
    {
        $list = new FixedArrayList(['a', 'b', 'c']);
        $this->assertSame(0, $list->indexOf('a'));
        $this->assertSame(2, $list->indexOf('c'));
    }

    public function testClear(): void
    {
        $list = new FixedArrayList([1, 2, 3]);
        $list->clear();
        $this->assertSame(0, $list->count());
    }

    public function testFirstOrNull(): void
    {
        $list = new FixedArrayList([1, 2, 3]);
        $this->assertSame(1, $list->firstOrNull());
        $this->assertSame(3, $list->firstOrNull(fn($v) => $v > 2));
        $this->assertNull($list->firstOrNull(fn($v) => $v > 100));
    }

    public function testLastOrNull(): void
    {
        $list = new FixedArrayList([1, 2, 3]);
        $this->assertSame(3, $list->lastOrNull());
        $this->assertSame(1, $list->lastOrNull(fn($v) => $v < 2));
    }

    public function testCountWithPredicate(): void
    {
        $list = new FixedArrayList([1, 2, 3, 4, 5, 6]);
        $this->assertSame(6, $list->count());
        $this->assertSame(3, $list->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testAsEnumerable(): void
    {
        $list = new FixedArrayList([1, 2, 3]);
        $en = $list->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(6, $en->sum());
    }

    public function testIterator(): void
    {
        $list = new FixedArrayList([10, 20, 30]);
        $collected = [];
        foreach ($list as $v) {
            $collected[] = $v;
        }
        $this->assertSame([10, 20, 30], $collected);
    }
}
