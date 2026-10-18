<?php

namespace Gek\Collections\Tests\Collections;

use ArrayIterator;
use Gek\Collections\Contracts\QueueInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Queue;
use PHPUnit\Framework\TestCase;

/**
 * Queue: QueueInterface + FIFO (enqueue/dequeue/peek).
 *
 * F.5a: dizi tabanli `array_shift` surumu silindi (O(n) dequeue).
 * F.19-2 (DECISIONS 1.8): sinif composition'a gecti — `extends SplQueue`
 * birakildi, kendi storage + head index geldi (dequeue O(1) amortize).
 * Arayuz artik `CollectionInterface`'ten turer: add/addRange/contains/remove
 * MEVCUT (onceki "DAR arayuz" karari LSP duvarinin kaldirilmasiyla gectersiz
 * lasti).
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

    // ---- F.19-2: composition + CollectionInterface sozlesmeleri (DECISIONS 1.8) ----

    public function testCompositionSurface(): void
    {
        $q = new Queue();

        // Mirasla gelen yuzeyler KALKTI (DECISIONS 1.8 dort ihlal)
        $this->assertNotInstanceOf(\SplQueue::class, $q);
        $this->assertNotInstanceOf(\SplDoublyLinkedList::class, $q);
        $this->assertNotInstanceOf(\Iterator::class, $q);
        $this->assertNotInstanceOf(\ArrayAccess::class, $q);

        // Zorunlu set (DECISIONS 4.1) + yeni arayuz hiyerarsisi (madde 1.8)
        $this->assertInstanceOf(QueueInterface::class, $q);
        $this->assertInstanceOf(\Gek\Collections\Contracts\CollectionInterface::class, $q);
        $this->assertInstanceOf(\Countable::class, $q);
        $this->assertInstanceOf(\IteratorAggregate::class, $q);
        $this->assertInstanceOf(\JsonSerializable::class, $q);
    }

    public function testAddIsAliasForEnqueue(): void
    {
        $q = new Queue();
        $q->add(1);
        $q->add(2);
        $this->assertSame(1, $q->dequeue());
        $this->assertSame(2, $q->dequeue());
    }

    public function testAddRange(): void
    {
        $q = new Queue();
        $q->addRange([1, 2]);
        $q->addRange(new ArrayIterator([3]));
        $this->assertSame([1, 2, 3], $q->toArray());
    }

    public function testContainsUsesDefaultEquality(): void
    {
        $q = new Queue([1, '1', 2]);
        $this->assertTrue($q->contains(1));
        $this->assertTrue($q->contains('1'));   // varsayilan ===: ayri uyeler, ikisi de var
        $this->assertFalse($q->contains(3));
        $this->assertFalse($q->contains(true)); // 1 ile koleksiyon degil (strict)
    }

    public function testRemoveFollowsAccessDirection(): void
    {
        // YON KURALI (madde 1.8): dequeue tarafi (head) yonunde ILK eslesen.
        $a = 'a';
        $q = new Queue([$a, 'b', $a]);

        $this->assertTrue($q->remove($a));
        // Ilk 'a' cikti; kalanlarin sirasi korundu: [b, a]
        $this->assertSame(['b', 'a'], $q->toArray());
        $this->assertSame('b', $q->dequeue());
    }

    public function testRemoveNotFoundReturnsFalse(): void
    {
        $q = new Queue([1, 2]);
        $this->assertFalse($q->remove(99));
        $this->assertSame(2, $q->count());
    }

    public function testDequeueEmptyThrows(): void
    {
        $q = new Queue();
        // .NET Queue<T>.Dequeue() paritesi: bos kuyruk durum hatasi.
        $this->expectException(InvalidOperationException::class);
        $q->dequeue();
    }

    public function testJsonSerialize(): void
    {
        $q = new Queue([1, 2, 3]);
        $this->assertSame([1, 2, 3], $q->jsonSerialize());
        // DECISIONS 4.1 gerekcesi: JsonSerializable yoksa json_encode sessiz {} uretirir.
        $this->assertSame('[1,2,3]', json_encode($q));
    }

    public function testForeachDoesNotConsume(): void
    {
        $q = new Queue([1, 2, 3]);
        $first = iterator_to_array($q->getIterator(), false);
        $second = iterator_to_array($q->getIterator(), false);
        $this->assertSame([1, 2, 3], $first);
        $this->assertSame([1, 2, 3], $second);
        $this->assertSame(3, $q->count());
    }

    public function testAsEnumerableCountDoesNotRecurse(): void
    {
        // Eski SplWrapperRegressionTest::testQueueCountDoesNotRecurse mirasi:
        // Enumerable'in Countable hizli yolu Queue::count() ile sonlanmali.
        $q = new Queue(['a', 'b', 'c']);
        $this->assertSame(3, $q->count());
        $this->assertSame(2, $q->asEnumerable()->count(fn($v) => $v !== 'b'));
        $this->assertSame(3, $q->count(), 'callable sayimdan sonra duz count korunmali');
    }

    public function testCompactionKeepsFifoInvariant(): void
    {
        // Tembel sikistirma (head >= 64 ve head*2 >= n) sonrasi tutarlilik.
        $q = new Queue();
        for ($i = 0; $i < 200; $i++) {
            $q->enqueue($i);
        }
        for ($i = 0; $i < 150; $i++) {
            $this->assertSame($i, $q->dequeue());
        }
        for ($i = 200; $i < 250; $i++) {
            $q->enqueue($i);
        }

        $this->assertSame(100, $q->count());
        $this->assertSame(150, $q->peek());

        $expected = array_merge(range(150, 199), range(200, 249));
        $this->assertSame($expected, $q->toArray());

        // Tam tuketim sirasi da FIFO kalmali.
        foreach ($expected as $v) {
            $this->assertSame($v, $q->dequeue());
        }
        $this->assertSame(0, $q->count());
    }

    public function testClearAfterPartialDrain(): void
    {
        $q = new Queue(range(1, 100));
        $q->dequeue();
        $q->clear();
        $this->assertSame(0, $q->count());
        $this->assertNull($q->peek());
        $q->enqueue('yeniden');
        $this->assertSame(['yeniden'], $q->toArray());
    }
}
