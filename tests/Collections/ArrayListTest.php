<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * ArrayList: ListInterface + ArrayAccess + JsonSerializable + Serializable.
 */
class ArrayListTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $list = new ArrayList();
        $this->assertInstanceOf(ListInterface::class, $list);
        $this->assertSame(0, $list->count());
        $this->assertSame([], $list->toArray());
    }

    public function testConstructFromArray(): void
    {
        $list = new ArrayList([10, 20, 30]);
        $this->assertSame(3, $list->count());
        $this->assertSame([10, 20, 30], $list->toArray());
    }

    public function testConstructFromGenerator(): void
    {
        $gen = (function () { yield 1; yield 2; yield 3; })();
        $list = new ArrayList($gen);
        $this->assertSame([1, 2, 3], $list->toArray());
    }

    public function testAddAndContains(): void
    {
        $list = new ArrayList();
        $list->add('a');
        $list->add('b');
        $this->assertSame(2, $list->count());
        $this->assertTrue($list->contains('a'));
        $this->assertFalse($list->contains('z'));
    }

    public function testAddRangeAppends(): void
    {
        $list = new ArrayList([1, 2]);
        $list->addRange([3, 4, 5]);
        $this->assertSame([1, 2, 3, 4, 5], $list->toArray());
    }

    public function testAddRangeFromGenerator(): void
    {
        $list = new ArrayList();
        $gen = (function () { yield 10; yield 20; })();
        $list->addRange($gen);
        $this->assertSame([10, 20], $list->toArray());
    }

    public function testClear(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $list->clear();
        $this->assertSame(0, $list->count());
        $this->assertSame([], $list->toArray());
    }

    public function testRemove(): void
    {
        $list = new ArrayList([1, 2, 3, 2]);
        $this->assertTrue($list->remove(2));
        $this->assertSame([1, 3, 2], $list->toArray());
        $this->assertFalse($list->remove(99));
        $this->assertSame([1, 3, 2], $list->toArray());
    }

    public function testIndexOf(): void
    {
        $list = new ArrayList(['a', 'b', 'c', 'b']);
        $this->assertSame(0, $list->indexOf('a'));
        $this->assertSame(1, $list->indexOf('b'));
        $this->assertSame(-1, $list->indexOf('z'));
    }

    public function testInsert(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $list->insert(1, 99);
        $this->assertSame([1, 99, 2, 3], $list->toArray());

        $list->insert(0, -1);
        $this->assertSame([-1, 1, 99, 2, 3], $list->toArray());

        $list->insert(5, 100);
        $this->assertSame([-1, 1, 99, 2, 3, 100], $list->toArray());
    }

    public function testInsertOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->insert(5, 99);
    }

    public function testInsertRange(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $list->insertRange(1, [10, 20]);
        $this->assertSame([1, 10, 20, 2, 3], $list->toArray());
    }

    public function testRemoveAt(): void
    {
        $list = new ArrayList([1, 2, 3, 4]);
        $list->removeAt(1);
        $this->assertSame([1, 3, 4], $list->toArray());
    }

    public function testRemoveAtOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->removeAt(5);
    }

    public function testRemoveRange(): void
    {
        $list = new ArrayList([1, 2, 3, 4, 5, 6]);
        $list->removeRange(1, 3);
        $this->assertSame([1, 5, 6], $list->toArray());
    }

    public function testRemoveRangeInvalidCountThrows(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list->removeRange(1, 5);
    }

    public function testRemoveAll(): void
    {
        $list = new ArrayList([1, 2, 3, 4, 5, 6]);
        $removed = $list->removeAll(fn($v) => $v % 2 === 0);
        $this->assertSame(3, $removed);
        $this->assertSame([1, 3, 5], $list->toArray());
    }

    public function testRemoveAllNoneMatch(): void
    {
        $list = new ArrayList([1, 3, 5]);
        $removed = $list->removeAll(fn($v) => $v > 100);
        $this->assertSame(0, $removed);
        $this->assertSame([1, 3, 5], $list->toArray());
    }

    public function testArrayAccess(): void
    {
        $list = new ArrayList([10, 20, 30]);

        $this->assertTrue(isset($list[0]));
        $this->assertTrue(isset($list[2]));
        $this->assertFalse(isset($list[3]));
        $this->assertFalse(isset($list[-1]));

        $this->assertSame(10, $list[0]);
        $this->assertSame(30, $list[2]);

        $list[1] = 99;
        $this->assertSame(99, $list[1]);

        unset($list[0]);
        $this->assertSame([99, 30], $list->toArray());
    }

    public function testOffsetGetOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2]);
        $this->expectException(ArgumentOutOfRangeException::class);
        $list[5];
    }

    /**
     * F.16: CollectionInterface::containsItem kaldirildi (K-1 karari c:
     * Enumerable != Collection). Karsilastirmali sorgunun evi artik
     * Enumerable::containsItem — koleksiyonlar icin onerilen yol.
     */
    public function testEnumerableContainsItemWithComparer(): void
    {
        $list = new ArrayList(['a', 'B', 'c']);

        // Varsayilan karsilastirma: case-sensitive, contains semantigi.
        $this->assertTrue($list->asEnumerable()->containsItem('a'));
        $this->assertFalse($list->asEnumerable()->containsItem('A'));

        $ci = new class implements \Gek\Collections\Contracts\EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return strtolower((string)$x) === strtolower((string)$y);
            }
            public function getHashCodeObject(mixed $obj): int
            {
                return crc32(strtolower((string)$obj));
            }
            public function __invoke(mixed $x, mixed $y): bool
            {
                return $this->equalsObjects($x, $y);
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

        $this->assertTrue($list->asEnumerable()->containsItem('A', $ci));
        $this->assertTrue($list->asEnumerable()->containsItem('C', $ci));
        $this->assertFalse($list->asEnumerable()->containsItem('Z', $ci));
    }
    public function testElementAtOrNull(): void
    {
        $list = new ArrayList([10, 20, 30]);
        $this->assertSame(20, $list->elementAtOrNull(1));
        $this->assertNull($list->elementAtOrNull(99));

        $kvp = $list->elementAtOrNull(2, true);
        $this->assertInstanceOf(KeyValuePair::class, $kvp);
        $this->assertSame(2, $kvp->getKey());
        $this->assertSame(30, $kvp->getValue());
    }

    public function testFirstOrNull(): void
    {
        $list = new ArrayList([1, 2, 3, 4]);
        $this->assertSame(1, $list->firstOrNull());
        $this->assertSame(3, $list->firstOrNull(fn($v) => $v > 2));
        $this->assertNull($list->firstOrNull(fn($v) => $v > 100));

        $kvp = $list->firstOrNull(fn($v) => $v === 3, true);
        $this->assertInstanceOf(KeyValuePair::class, $kvp);
        $this->assertSame(2, $kvp->getKey());
        $this->assertSame(3, $kvp->getValue());
    }

    public function testFirstOrNullEmpty(): void
    {
        $list = new ArrayList();
        $this->assertNull($list->firstOrNull());
        $this->assertNull($list->firstOrNull(fn($v) => true));
    }

    public function testLastOrNull(): void
    {
        $list = new ArrayList([1, 2, 3, 4]);
        $this->assertSame(4, $list->lastOrNull());
        $this->assertSame(2, $list->lastOrNull(fn($v) => $v < 3));
        $this->assertNull($list->lastOrNull(fn($v) => $v > 100));
    }

    public function testLastOrNullEmpty(): void
    {
        $list = new ArrayList();
        $this->assertNull($list->lastOrNull());
    }

    public function testCountWithPredicate(): void
    {
        $list = new ArrayList([1, 2, 3, 4, 5, 6]);
        $this->assertSame(6, $list->count());
        $this->assertSame(3, $list->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testAsEnumerable(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $this->assertInstanceOf(AsEnumerableInterface::class, $list);
        $en = $list->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(6, $en->sum());
    }

    public function testJsonSerialize(): void
    {
        $list = new ArrayList(['a', 1, true]);
        $this->assertSame('["a",1,true]', json_encode($list));
    }

    public function testSerializeRoundTrip(): void
    {
        $list = new ArrayList([1, 2, 3, 'x']);
        $serialized = serialize($list);
        $restored = unserialize($serialized);

        $this->assertInstanceOf(ArrayList::class, $restored);
        $this->assertSame([1, 2, 3, 'x'], $restored->toArray());
    }

    public function testIterator(): void
    {
        $list = new ArrayList([10, 20, 30]);
        $collected = [];
        foreach ($list as $k => $v) {
            $collected[$k] = $v;
        }
        $this->assertSame([10, 20, 30], $collected);
    }

    public function testIteratorLiveAddInvisibleToIteration(): void
    {
        // Madde 4.10: SNAPSHOT — ArrayList'in canli iterasyon sapmasi
        // kaldirildi. Iterasyon basladigi andaki görüntüyü gezer; sirasindaki
        // add iterasyona YANSIMAZ (PHP native array semantigi).
        $list = new ArrayList([1, 2, 3]);
        $seen = [];
        foreach ($list as $v) {
            $seen[] = $v;
            if ($v === 1) {
                $list->add(99);
            }
        }
        $this->assertSame([1, 2, 3], $seen, '99 gorulmez (snapshot)');
        $this->assertSame([1, 2, 3, 99], $list->toArray(), 'canli liste mutasyonu tasiyor');
    }
}
