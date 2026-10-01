<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\LinkedList;
use Gek\Collections\Utils\LinkedListNode;
use PHPUnit\Framework\TestCase;

/**
 * LinkedList: CollectionInterface + IteratorAggregate + JsonSerializable + Serializable.
 */
class LinkedListTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $ll = new LinkedList();
        $this->assertInstanceOf(CollectionInterface::class, $ll);
        $this->assertSame(0, $ll->count());
        $this->assertNull($ll->getFirst());
        $this->assertNull($ll->getLast());
    }

    public function testConstructFromIterable(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $this->assertSame(3, $ll->count());
        $this->assertSame([1, 2, 3], $ll->toArray());
    }

    public function testAddLast(): void
    {
        $ll = new LinkedList();
        $node = $ll->addLast(10);
        $this->assertInstanceOf(LinkedListNode::class, $node);
        $this->assertSame(10, $node->getValue());
        $this->assertSame(1, $ll->count());
        $this->assertSame(10, $ll->getFirst()->getValue());
        $this->assertSame(10, $ll->getLast()->getValue());
    }

    public function testAddFirst(): void
    {
        $ll = new LinkedList([2, 3]);
        $ll->addFirst(1);
        $this->assertSame([1, 2, 3], $ll->toArray());
    }

    public function testAddAfter(): void
    {
        $ll = new LinkedList([1, 3]);
        $target = $ll->find(1);
        $ll->addAfter($target, 2);
        $this->assertSame([1, 2, 3], $ll->toArray());
    }

    public function testAddBefore(): void
    {
        $ll = new LinkedList([2, 3]);
        $target = $ll->find(2);
        $ll->addBefore($target, 1);
        $this->assertSame([1, 2, 3], $ll->toArray());
    }

    public function testAddAfterNode(): void
    {
        $ll = new LinkedList([1, 3]);
        $target = $ll->find(1);
        $newNode = new LinkedListNode(2);
        $ll->addAfterNode($target, $newNode);
        $this->assertSame([1, 2, 3], $ll->toArray());
    }

    public function testAddBeforeNode(): void
    {
        $ll = new LinkedList([2, 3]);
        $target = $ll->find(2);
        $newNode = new LinkedListNode(1);
        $ll->addBeforeNode($target, $newNode);
        $this->assertSame([1, 2, 3], $ll->toArray());
    }

    public function testAddFirstNode(): void
    {
        $ll = new LinkedList([2, 3]);
        $newNode = new LinkedListNode(1);
        $ll->addFirstNode($newNode);
        $this->assertSame([1, 2, 3], $ll->toArray());
    }

    public function testAddLastNode(): void
    {
        $ll = new LinkedList([1, 2]);
        $newNode = new LinkedListNode(3);
        $ll->addLastNode($newNode);
        $this->assertSame([1, 2, 3], $ll->toArray());
    }

    public function testAddNodeAlreadyAttachedThrows(): void
    {
        $ll1 = new LinkedList([1]);
        $node = $ll1->getFirst();

        $ll2 = new LinkedList();
        $this->expectException(InvalidOperationException::class);
        $ll2->addLastNode($node);
    }

    public function testFind(): void
    {
        $ll = new LinkedList([10, 20, 30]);
        $node = $ll->find(20);
        $this->assertNotNull($node);
        $this->assertSame(20, $node->getValue());

        $this->assertNull($ll->find(99));
    }

    public function testFindLast(): void
    {
        $ll = new LinkedList([10, 20, 10]);
        $node = $ll->findLast(10);
        $this->assertNotNull($node);
        $this->assertSame(10, $node->getValue());
        // Son 10 olmalı (index 2)
        $this->assertSame($ll->getLast(), $node);
    }

    public function testRemoveNode(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $node = $ll->find(2);
        $ll->removeNode($node);
        $this->assertSame([1, 3], $ll->toArray());
        $this->assertSame(2, $ll->count());
    }

    public function testRemoveFirst(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $ll->removeFirst();
        $this->assertSame([2, 3], $ll->toArray());
    }

    public function testRemoveLast(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $ll->removeLast();
        $this->assertSame([1, 2], $ll->toArray());
    }

    public function testRemoveFirstEmptyThrows(): void
    {
        $ll = new LinkedList();
        $this->expectException(InvalidOperationException::class);
        $ll->removeFirst();
    }

    public function testRemoveLastEmptyThrows(): void
    {
        $ll = new LinkedList();
        $this->expectException(InvalidOperationException::class);
        $ll->removeLast();
    }

    public function testRemoveByValue(): void
    {
        $ll = new LinkedList([1, 2, 3, 2]);
        $this->assertTrue($ll->remove(2));
        $this->assertSame([1, 3, 2], $ll->toArray());
        $this->assertFalse($ll->remove(99));
    }

    public function testContains(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $this->assertTrue($ll->contains(2));
        $this->assertFalse($ll->contains(99));
    }

    public function testClear(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $ll->clear();
        $this->assertSame(0, $ll->count());
        $this->assertNull($ll->getFirst());
    }

    public function testAddRange(): void
    {
        $ll = new LinkedList([1]);
        $ll->addRange([2, 3, 4]);
        $this->assertSame([1, 2, 3, 4], $ll->toArray());
    }

    public function testCountWithPredicate(): void
    {
        $ll = new LinkedList([1, 2, 3, 4, 5, 6]);
        $this->assertSame(6, $ll->count());
        $this->assertSame(3, $ll->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testAny(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $this->assertTrue($ll->any());
        $this->assertTrue($ll->any(fn($v) => $v > 1));
        $this->assertFalse($ll->any(fn($v) => $v > 100));

        $empty = new LinkedList();
        $this->assertFalse($empty->any());
    }

    public function testFirstOrNull(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $this->assertSame(1, $ll->firstOrNull());
        $this->assertSame(3, $ll->firstOrNull(fn($v) => $v > 2));
        $this->assertNull($ll->firstOrNull(fn($v) => $v > 100));
    }

    public function testLastOrNull(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $this->assertSame(3, $ll->lastOrNull());
        $this->assertSame(1, $ll->lastOrNull(fn($v) => $v < 2));
        $this->assertNull($ll->lastOrNull(fn($v) => $v > 100));
    }

    public function testReverse(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $this->assertSame([3, 2, 1], $ll->reverse()->toArray());
    }

    public function testSort(): void
    {
        $ll = new LinkedList([3, 1, 2]);
        $this->assertSame([1, 2, 3], $ll->asEnumerable()->sort()->toArray());
    }

    public function testSortDesc(): void
    {
        $ll = new LinkedList([1, 3, 2]);
        $this->assertSame([3, 2, 1], $ll->asEnumerable()->sortDesc()->toArray());
    }

    public function testToArrayList(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $al = $ll->toArrayList();
        $this->assertInstanceOf(ArrayList::class, $al);
        $this->assertSame([1, 2, 3], $al->toArray());
    }

    public function testToSplFixedArray(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $fa = $ll->toSplFixedArray();
        $this->assertInstanceOf(\SplFixedArray::class, $fa);
        $this->assertSame([1, 2, 3], $fa->toArray());
    }

    public function testForEach(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $sum = 0;
        $ll->forEach(function ($v) use (&$sum) { $sum += $v; });
        $this->assertSame(6, $sum);
    }

    public function testJsonSerialize(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $this->assertSame('[1,2,3]', json_encode($ll));
    }

    public function testSerializeRoundTrip(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $restored = unserialize(serialize($ll));
        $this->assertInstanceOf(LinkedList::class, $restored);
        $this->assertSame([1, 2, 3], $restored->toArray());
    }

    public function testIterator(): void
    {
        $ll = new LinkedList([10, 20, 30]);
        $collected = [];
        foreach ($ll as $v) {
            $collected[] = $v;
        }
        $this->assertSame([10, 20, 30], $collected);
    }

    public function testAsEnumerable(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $en = $ll->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(6, $en->sum());
    }
}
