<?php

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\ArrayList;
use Gek\Collections\Dictionary;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\HashSet;
use Gek\Collections\LinkedList;
use Gek\Collections\Stack;
use Gek\Collections\Queue;
use PHPUnit\Framework\TestCase;

/**
 * Edge case ve stress testleri: büyük veri setleri, sınır değerler,
 * tekrarlı işlemler, boş koleksiyonlar.
 */
class StressAndEdgeCaseTest extends TestCase
{
    private const LARGE_SIZE = 10000;

    // ---- Dictionary stress -----------------------------------------------

    public function testDictionary10kInsertLookupRemove(): void
    {
        $d = new Dictionary();

        // 10k insert
        for ($i = 0; $i < self::LARGE_SIZE; $i++) {
            $d->addKeyValue("key-$i", $i * 2);
        }
        $this->assertSame(self::LARGE_SIZE, $d->count());

        // 10k lookup (her 10. eleman)
        for ($i = 0; $i < self::LARGE_SIZE; $i += 10) {
            $this->assertSame($i * 2, $d["key-$i"]);
        }

        // 10k remove (her 10. eleman)
        for ($i = 0; $i < self::LARGE_SIZE; $i += 10) {
            $this->assertTrue($d->removeByKey("key-$i"));
        }
        $this->assertSame(self::LARGE_SIZE - 1000, $d->count());

        // Kaldırılanlar yok, kalanlar var
        $this->assertFalse($d->containsKey("key-0"));
        $this->assertTrue($d->containsKey("key-1"));
    }

    public function testDictionaryOverwriteViaOffsetSet(): void
    {
        $d = new Dictionary();
        $d['k'] = 1;
        $d['k'] = 2;
        $d['k'] = 3;

        $this->assertSame(1, $d->count());
        $this->assertSame(3, $d['k']);
    }

    public function testDictionaryManyCollisions(): void
    {
        // Benzer ama benzersiz anahtarlar (hash çarpismasi olusturur)
        $d = new Dictionary();
        for ($i = 0; $i < 500; $i++) {
            $key = "a" . str_repeat("b", $i % 5) . "c$i";
            $d->addKeyValue($key, $i);
        }
        $this->assertSame(500, $d->count());
        // Her anahtara erisilebilir
        for ($i = 0; $i < 500; $i += 50) {
            $key = "a" . str_repeat("b", $i % 5) . "c$i";
            $this->assertSame($i, $d[$key]);
        }
    }

    // ---- Dictionary (yeni motor) stress ---------------------------------
    // F.11-pre: HashTable sinifi silindi; stresi Dictionary (native array
    // backing motor) uzerine tasinir.

    public function testDictionary10kInsertLookup(): void
    {
        $ht = new Dictionary();

        for ($i = 0; $i < self::LARGE_SIZE; $i++) {
            $ht->addKeyValue("ht-$i", $i);
        }
        $this->assertSame(self::LARGE_SIZE, $ht->count());

        for ($i = 0; $i < self::LARGE_SIZE; $i += 100) {
            $this->assertSame($i, $ht["ht-$i"]);
        }
    }

    public function testDictionaryRemoveAndReinsert(): void
    {
        $ht = new Dictionary();
        for ($i = 0; $i < 1000; $i++) {
            $ht->addKeyValue("k$i", $i);
        }

        // Yarısını sil
        for ($i = 0; $i < 500; $i++) {
            $ht->removeByKey("k$i");
        }
        $this->assertSame(500, $ht->count());

        // Farklı değerlerle geri ekle
        for ($i = 0; $i < 500; $i++) {
            $ht->addKeyValue("k$i", $i + 10000);
        }
        $this->assertSame(1000, $ht->count());
        $this->assertSame(10000, $ht['k0']);
    }

    // ---- HashSet stress --------------------------------------------------

    public function testHashSet10kElements(): void
    {
        $hs = new HashSet();
        for ($i = 0; $i < self::LARGE_SIZE; $i++) {
            $hs->add($i);
        }
        $this->assertSame(self::LARGE_SIZE, $hs->count());

        // Tekrar ekle (count değişmemeli)
        for ($i = 0; $i < 1000; $i++) {
            $hs->add($i);
        }
        $this->assertSame(self::LARGE_SIZE, $hs->count());

        // 1000 tane sil
        for ($i = 0; $i < 1000; $i++) {
            $this->assertTrue($hs->remove($i));
        }
        $this->assertSame(self::LARGE_SIZE - 1000, $hs->count());
    }

    // ---- ArrayList stress ------------------------------------------------

    public function testArrayList10kOperations(): void
    {
        $list = new ArrayList();
        for ($i = 0; $i < self::LARGE_SIZE; $i++) {
            $list->add($i);
        }
        $this->assertSame(self::LARGE_SIZE, $list->count());

        // Ortadan insert
        $list->insert(5000, -1);
        $this->assertSame(self::LARGE_SIZE + 1, $list->count());
        $this->assertSame(-1, $list[5000]);

        // removeAll
        $removed = $list->removeAll(fn($v) => $v % 1000 === 0);
        $this->assertSame(10, $removed);
    }

    // ---- LinkedList stress -----------------------------------------------

    public function testLinkedList1kOperations(): void
    {
        $ll = new LinkedList();
        for ($i = 0; $i < 1000; $i++) {
            $ll->addLast($i);
        }
        $this->assertSame(1000, $ll->count());

        // find
        $node = $ll->find(500);
        $this->assertNotNull($node);
        $this->assertSame(500, $node->value);

        // removeFirst / removeLast
        $ll->removeFirst();
        $ll->removeLast();
        $this->assertSame(998, $ll->count());
        $this->assertSame(1, $ll->getFirst()->value);
        $this->assertSame(998, $ll->getLast()->value);
    }

    // ---- Stack / Queue stress --------------------------------------------

    public function testStack10kPushPop(): void
    {
        $s = new Stack();
        for ($i = 0; $i < self::LARGE_SIZE; $i++) {
            $s->push($i);
        }
        $this->assertSame(self::LARGE_SIZE, $s->count());

        // LIFO: son eklenen (9999) ilk çıkar
        $this->assertSame(self::LARGE_SIZE - 1, $s->pop());
        $this->assertSame(self::LARGE_SIZE - 2, $s->pop());
        $this->assertSame(self::LARGE_SIZE - 2, $s->count());
    }

    public function testQueue10kEnqueueDequeue(): void
    {
        $q = new Queue();
        for ($i = 0; $i < self::LARGE_SIZE; $i++) {
            $q->enqueue($i);
        }
        $this->assertSame(self::LARGE_SIZE, $q->count());

        // FIFO: ilk eklenen (0) ilk çıkar
        $this->assertSame(0, $q->dequeue());
        $this->assertSame(1, $q->dequeue());
        $this->assertSame(self::LARGE_SIZE - 2, $q->count());
    }

    // ---- Enumerable stress -----------------------------------------------

    public function testEnumerable10kSum(): void
    {
        // 1+2+...+10000 = 50005000
        $this->assertEquals(50005000, Enumerable::range(1, self::LARGE_SIZE)->sum());
    }

    public function testEnumerable10kWhereSelect(): void
    {
        $result = Enumerable::range(1, self::LARGE_SIZE)
            ->where(fn($v) => $v % 2 === 0)
            ->select(fn($v) => $v * 2)
            ->toArray();

        $this->assertSame(self::LARGE_SIZE / 2, count($result));
        $this->assertSame(4, $result[0]);
        $this->assertSame(self::LARGE_SIZE * 2, $result[self::LARGE_SIZE / 2 - 1]);
    }

    public function testEnumerable10kDistinct(): void
    {
        $data = [];
        for ($i = 0; $i < self::LARGE_SIZE; $i++) {
            $data[] = $i % 100; // 0-99 arası, her biri 100 kez
        }

        $result = Enumerable::wrap($data)->distinct()->toArray();
        $this->assertSame(100, count($result));
    }

    /** @requires extension intl */
    public function testEnumerable10kOrderBy(): void
    {
        $data = [];
        for ($i = 0; $i < 5000; $i++) {
            $data[] = rand(0, 100000);
        }

        $sorted = Enumerable::wrap($data)->order()->toArray();
        $this->assertSame(5000, count($sorted));
        // Sirali mi? Her eleman oncedekine buyuk esit
        for ($i = 1; $i < count($sorted); $i++) {
            $this->assertGreaterThanOrEqual($sorted[$i - 1], $sorted[$i]);
        }
    }

    // ---- Boş koleksiyon edge cases ---------------------------------------

    public function testEmptyCollections(): void
    {
        $this->assertSame(0, (new ArrayList())->count());
        $this->assertSame(0, (new Dictionary())->count());
        $this->assertSame(0, (new HashSet())->count());
        $this->assertSame(0, (new LinkedList())->count());
        $this->assertSame(0, (new Stack())->count());
        $this->assertSame(0, (new Queue())->count());
    }

    public function testEmptyEnumerableOperations(): void
    {
        $e = Enumerable::empty();
        $this->assertSame(0, $e->count());
        $this->assertSame(0, $e->sum());
        // F.27-G6a (K3): average/min/max bos akista ATAR.
        $this->expectException(\Gek\Collections\Exceptions\InvalidOperationException::class);
        $e->average();
    }

    public function testEmptyEnumerableOperationsSafe(): void
    {
        // F.27-G6a: bos akista guvenli yuzeyler + Entry ailesi (gercek default).
        $e = Enumerable::empty();
        $this->assertSame(0, $e->count());
        $this->assertSame(0, $e->sum());
        $this->assertFalse($e->any());
        $this->assertTrue($e->all(fn($v) => false));
        $this->assertSame([0, 'x'], $e->firstEntryOrDefault([0, 'x']));
        $this->assertSame([0, 'x'], $e->lastEntryOrDefault([0, 'x']));
        $this->assertSame([0, 'x'], $e->singleEntryOrDefault([0, 'x']));
        $this->assertSame([], $e->toArray());
        $this->assertSame([], $e->where(fn($v) => true)->toArray());
        $this->assertSame([], $e->select(fn($v) => $v)->toArray());
        $this->assertSame([], $e->distinct()->toArray());
        $this->assertSame([], $e->reverse()->toArray());
        $this->assertSame([], $e->skip(5)->toArray());
        $this->assertSame([], $e->take(5)->toArray());
    }

    // ---- Tek eleman edge cases -------------------------------------------

    public function testSingleElementCollections(): void
    {
        $al = new ArrayList([42]);
        $this->assertSame(42, $al[0]);
        $this->assertSame(42, $al->find());
        $this->assertSame(42, $al->findLast());
        $this->assertTrue($al->remove(42));
        $this->assertSame(0, $al->count());

        $s = new Stack([42]);
        $this->assertSame(42, $s->peek());
        $this->assertSame(42, $s->pop());
        $this->assertSame(0, $s->count());

        $q = new Queue([42]);
        $this->assertSame(42, $q->peek());
        $this->assertSame(42, $q->dequeue());
        $this->assertSame(0, $q->count());

        $ll = new LinkedList([42]);
        $this->assertSame(42, $ll->getFirst()->value);
        $this->assertSame($ll->getFirst(), $ll->getLast());
        $ll->removeFirst();
        $this->assertSame(0, $ll->count());
    }

    // ---- Tekrarlı işlemler -----------------------------------------------

    public function testRepeatedClearAndReuse(): void
    {
        $d = new Dictionary();
        for ($round = 0; $round < 5; $round++) {
            for ($i = 0; $i < 100; $i++) {
                $d->addKeyValue("r{$round}-$i", $i);
            }
            $this->assertSame(100, $d->count());
            $d->clear();
            $this->assertSame(0, $d->count());
        }
    }

    public function testRepeatedAddRemoveHashSet(): void
    {
        $hs = new HashSet();
        for ($round = 0; $round < 10; $round++) {
            for ($i = 0; $i < 500; $i++) {
                $hs->add($i);
            }
            $this->assertSame(500, $hs->count());
            for ($i = 0; $i < 500; $i += 2) {
                $hs->remove($i);
            }
            $this->assertSame(250, $hs->count());
            $hs->clear();
        }
        $this->assertSame(0, $hs->count());
    }

    // ---- Özel karakter / Unicode -----------------------------------------

    public function testUnicodeKeys(): void
    {
        $d = new Dictionary();
        $d->addKeyValue('merhaba', 1);
        $d->addKeyValue('dünya', 2);
        $d->addKeyValue('日本語', 3);
        $d->addKeyValue('🎉', 4);

        $this->assertSame(4, $d->count());
        $this->assertSame(1, $d['merhaba']);
        $this->assertSame(2, $d['dünya']);
        $this->assertSame(3, $d['日本語']);
        $this->assertSame(4, $d['🎉']);
    }

    public function testUnicodeValues(): void
    {
        $hs = new HashSet();
        $hs->add('merhaba');
        $hs->add('dünya');
        $hs->add('🎉');

        $this->assertSame(3, $hs->count());
        $this->assertTrue($hs->contains('dünya'));
        $this->assertTrue($hs->contains('🎉'));
    }

    // ---- Sınır değerler ---------------------------------------------------

    /** @requires extension intl */
    public function testNegativeNumbers(): void
    {
        $al = new ArrayList([-1, -2, -3]);
        $this->assertSame(-1, $al[0]);
        $this->assertTrue($al->contains(-2));
        $this->assertSame(-6, Enumerable::wrap($al)->sum());
        $this->assertSame(-1, Enumerable::wrap($al)->max());
        $this->assertSame(-3, Enumerable::wrap($al)->min());
    }

    public function testZeroAndEmptyString(): void
    {
        $d = new Dictionary();
        $d->addKeyValue(0, 'zero');
        $d->addKeyValue('', 'empty');
        $d->addKeyValue(false, 'false');

        $this->assertSame(3, $d->count());
        $this->assertSame('zero', $d[0]);
        $this->assertSame('empty', $d['']);
        $this->assertSame('false', $d[false]);
    }

    public function testLargeNumbers(): void
    {
        $big = PHP_INT_MAX;
        $hs = new HashSet([$big, PHP_INT_MIN, 0]);
        $this->assertSame(3, $hs->count());
        $this->assertTrue($hs->contains($big));
        $this->assertTrue($hs->contains(PHP_INT_MIN));
    }
}
