<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\LinkedList;
use Gek\Collections\Utils\LinkedListNode;
use PHPUnit\Framework\TestCase;

/**
 * LinkedList: CollectionInterface + IteratorAggregate + JsonSerializable.
 *
 * F.21-2 (24.10): node 7.1 yuzeyi (public property + link/detach), canli
 * iterasyon (madde 4.10 revizyonu), __clone (madde 11), serialize sozlesmesi
 * (madde 3.1/3.6/3.8), yuzey daraltmasi (firstOrNull/lastOrNull/sortKey/
 * sortKeyDesc/reverse kalkti; reverse → reversed).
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
        $this->assertSame(10, $node->value);
        $this->assertSame(1, $ll->count());
        $this->assertSame(10, $ll->getFirst()->value);
        $this->assertSame(10, $ll->getLast()->value);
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
        $this->assertSame(20, $node->value);

        $this->assertNull($ll->find(99));
    }

    public function testFindLast(): void
    {
        $ll = new LinkedList([10, 20, 10]);
        $node = $ll->findLast(10);
        $this->assertNotNull($node);
        $this->assertSame(10, $node->value);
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

    public function testClearDetachesNodes(): void
    {
        // P-2: clear, dugumlerin list pointer'ini temizler — ayrilan dugum
        // baska listeye serbestce eklenebilir ("already attached" degil).
        // Deger KORUNUR (detach yalniz list temizler — F.21-2 karari; test
        // beklentisi ezberden degil karsit kanitla: node->value 1 olarak
        // kalmali, addLastNode degeri oldugu gibi tasir).
        $ll = new LinkedList([1, 2, 3]);
        $node = $ll->getFirst();
        $ll->clear();
        $this->assertNull($node->list);
        $this->assertSame(1, $node->value, 'clear degeri silmez (detach: yalniz list).');

        $other = new LinkedList();
        $other->addLastNode($node);
        $this->assertSame([1], $other->toArray());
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

    public function testReversed(): void
    {
        $ll = new LinkedList([1, 2, 3]);
        $this->assertSame([3, 2, 1], $ll->reversed()->toArray());
    }

    public function testReversedEnumerableChain(): void
    {
        // F.21-2 bug duzeltmesi: ReverseIterator::rewind() uretilen iterator'a
        // rewind cagirmiyordu; akis BOS donuyordu.
        // F.22 E-2: LinkedListIterator + ReversedCopyInterface yuzeyi dustu —
        // reverse artik ReverseIterator govde tamponu (temp dizi) uzerinden
        // calisir; davranis ayni, hiz duser (bilincli, kullanici karari 26.10).
        $ll = new LinkedList([1, 2, 3]);
        $this->assertSame([3, 2, 1], $ll->asEnumerable()->reverse()->toArray());
    }

    /** @requires extension intl */
    public function testSort(): void
    {
        $ll = new LinkedList([3, 1, 2]);
        $this->assertSame([1, 2, 3], $ll->asEnumerable()->sort()->toArray());
    }

    /** @requires extension intl */
    public function testSortDesc(): void
    {
        $ll = new LinkedList([1, 3, 2]);
        $this->assertSame([3, 2, 1], $ll->asEnumerable()->sortDesc()->toArray());
    }

    public function testDirectConversionParity(): void
    {
        // F.25-B gocu: LinkedList::toArrayList kalkti (madde 2.17 revizyon —
        // terminal yuzey Enumerable'da toplanir). Madde 1.4'un kanit RUHU
        // yasatilir: dogrudan donusumun kullanim yolu ctor'dur (zincir
        // maliyeti yok); parite kilidi: ctor girdisi foreach sirasiyla birebir.
        $ll = new LinkedList([1, 2, 3]);
        $al = new ArrayList($ll);
        $this->assertSame($ll->toArray(), $al->toArray(), 'ctor paritesi');
        $this->assertSame([1, 2, 3], $al->toArray());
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

    #region F.21-2 — canli iterasyon (madde 4.10 revizyonu)

    public function testLiveIterationSeesAddDuringLoop(): void
    {
        // 4.10 revizyonu: iterasyon CANLIDIR — tur ici addLast gorunur.
        $ll = new LinkedList([1, 2, 3]);
        $seen = [];
        $guard = 0;
        foreach ($ll as $v) {
            $seen[] = $v;
            if ($v === 1) {
                $ll->addLast(99);
            }
            $this->assertLessThan(10, ++$guard, 'sonsuz dongu guard');
        }
        $this->assertSame([1, 2, 3, 99], $seen);
    }

    public function testRemoveDuringIterationCompletes(): void
    {
        // S5 tamiri: detach next/prev KORUR — tur silinen dugumun uzerinden
        // TAMAMLANIR (eski invalidate: [1,2,3] sessiz kirpilma).
        $ll = new LinkedList([1, 2, 3, 4, 5]);
        $seen = [];
        $guard = 0;
        foreach ($ll as $v) {
            $seen[] = $v;
            if ($v === 3) {
                $ll->remove(3);
            }
            $this->assertLessThan(20, ++$guard, 'sonsuz dongu guard');
        }
        $this->assertSame([1, 2, 3, 4, 5], $seen);
        $this->assertSame([1, 2, 4, 5], $ll->toArray());
    }

    public function testNestedIterationWorks(): void
    {
        // IteratorAggregate + ayri iterator: ayni listede ic ice foreach
        // 3x3 = 9 icerme uretir (self-Iterator RED gerekcesi — kanit kilidi).
        $ll = new LinkedList([1, 2, 3]);
        $out = 0;
        foreach ($ll as $a) {
            foreach ($ll as $b) {
                $out += $a * 10 + $b;
            }
        }
        $this->assertSame(198, $out);
    }

    #endregion

    #region F.21-2 — clone (madde 11)

    public function testCloneIndependence(): void
    {
        // C-1: PHP sig kopyada klonun halkasi orijinalle ayni dugumleri
        // paylasirdi; klon mutasyonu orijinali bozardi.
        $orig = new LinkedList([1, 2, 3]);
        $clone = clone $orig;
        $clone->addLast(99);

        $this->assertSame([1, 2, 3], $orig->toArray(), 'klon mutasyonu orijinali etkilemez');
        $this->assertSame([1, 2, 3, 99], $clone->toArray());
        $this->assertSame(3, $orig->count());
        $this->assertSame(4, $clone->count());
    }

    public function testCloneRingIntegrity(): void
    {
        $orig = new LinkedList([1, 2, 3]);
        $clone = clone $orig;

        // Dugumler paylasilmaz; list pointer'lari kendi listesini gosterir.
        $this->assertNotSame($orig->getFirst(), $clone->getFirst());
        $this->assertSame($clone, $clone->getFirst()->list);
        $this->assertSame($orig, $orig->getFirst()->list);

        // Halka invariantlari klonun icinde de gecerli.
        $n = $clone->getFirst();
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame($n, $n->next->prev);
            $this->assertSame($n, $n->prev->next);
            $n = $n->next;
        }
        $this->assertSame($clone->getFirst(), $clone->getLast()->next);
    }

    public function testCloneSharesElementObjects(): void
    {
        // Madde 11: derin kopya yok — eleman nesneleri referans tasinir.
        $elem = new \stdClass();
        $orig = new LinkedList([$elem]);
        $clone = clone $orig;
        $this->assertSame($elem, $clone->getFirst()->value);
        $this->assertNotSame($orig->getFirst(), $clone->getFirst());
    }

    public function testCloneEmpty(): void
    {
        $clone = clone new LinkedList();
        $this->assertSame(0, $clone->count());
        $this->assertNull($clone->getFirst());
    }

    #endregion

    #region F.21-2 — serialize sozlesmesi (madde 3.1/3.6/3.8)

    public function testSerializableInterfaceRemoved(): void
    {
        $ll = new LinkedList();
        $this->assertFalse(
            is_subclass_of($ll, \Serializable::class),
            'Serializable kaldirilmali (madde 3.1).'
        );
        $this->assertFalse(method_exists($ll, 'serialize'));
        $this->assertFalse(method_exists($ll, 'unserialize'));
    }

    public function testSerializeCarriesVersionLabel(): void
    {
        $payload = (new LinkedList([1, 2]))->__serialize();
        $this->assertSame(['v' => 1, 'd' => [1, 2]], $payload);
    }

    /** @return array<string, array{array<string,mixed>}> */
    public static function corruptPayloadProvider(): array
    {
        return [
            'bos payload' => [[]],
            'v yok' => [['d' => [1, 2]]],
            'd yok' => [['v' => 1]],
            'd array degil' => [['v' => 1, 'd' => 'fena']],
            'v surumu taninmiyor' => [['v' => 99, 'd' => [1]]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('corruptPayloadProvider')]
    public function testUnserializeCorruptPayloadThrows(array $payload): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new LinkedList())->__unserialize($payload);
    }

    #endregion

    #region F.21-2 — yuzey kilitleri

    public function testNodeSurfaceLocks(): void
    {
        // 7.1: magic method'lar kaldirildi; final sinif; baglanti kapilari
        // link/detach (@internal), geri-donusum yok.
        $rc = new \ReflectionClass(LinkedListNode::class);
        $this->assertTrue($rc->isFinal(), 'LinkedListNode final olmali.');
        foreach (['__get', '__set', '__call', '__isset'] as $magic) {
            $this->assertFalse(
                $rc->hasMethod($magic),
                "magic $magic kaldirilmali (madde 7.1)."
            );
        }
        foreach (['getValue', 'setValue', 'getList', 'getNext', 'getPrev', 'invalidate'] as $old) {
            $this->assertFalse(
                $rc->hasMethod($old),
                "eski yuzey $old kaldirilmali (7.1: property + link/detach)."
            );
        }
        $this->assertTrue($rc->hasMethod('link'));
        $this->assertTrue($rc->hasMethod('detach'));

        // Asimetrik gorunurluk: value public-set, baglanti alanlari salt-okunur.
        // (PHP 8.4 API: ReflectionProperty::isPrivateSet() — probe ile dogrulandi.)
        $this->assertTrue($rc->getProperty('value')->isPublic());
        $this->assertFalse($rc->getProperty('value')->isPrivateSet());
        foreach (['list', 'next', 'prev'] as $ro) {
            $prop = $rc->getProperty($ro);
            $this->assertTrue($prop->isPublic(), "$ro okunabilir olmali");
            $this->assertTrue($prop->isPrivateSet(), "$ro private(set) olmali.");
        }
    }

    public function testNodeValueIsWritable(): void
    {
        // .NET paritesi: LinkedListNode<T>.Value get/set.
        $ll = new LinkedList([1]);
        $node = $ll->getFirst();
        $node->value = 42;
        $this->assertSame([42], $ll->toArray());
        $this->assertSame(42, $ll->find(42)?->value);
    }

    public function testDetachedNodeKeepsChainButLosesList(): void
    {
        // S5: detach yalniz list/value temizler; next/prev canli iterasyon
        // icin korunur.
        $ll = new LinkedList([1, 2, 3]);
        $node = $ll->find(2);
        $next = $node->next;
        $ll->removeNode($node);
        $this->assertNull($node->list);
        $this->assertSame(2, $node->value, 'value KORUNUR (.NET paritesi; detach yalniz list).');
        $this->assertSame($next, $node->next, 'next KORUNUR (canli iterasyon)');
    }

    public function testRemovedSurfaceLocks(): void
    {
        // F.21-2 yuzey daraltmasi: Enumerable kisayollari kalkti, reverse ->
        // reversed (alias YOK, 2.20 kalibi).
        $ll = new LinkedList();
        // F.25-B: toArrayList de kalkti (terminal yuzey Enumerable'da).
        foreach (['firstOrNull', 'lastOrNull', 'sortKey', 'sortKeyDesc', 'reverse', 'toArrayList'] as $gone) {
            $this->assertFalse(
                method_exists($ll, $gone),
                "$gone kalkmali - Enumerable gecisi asEnumerable() ile sinirli."
            );
        }
        $this->assertTrue(method_exists($ll, 'reversed'));
        // F.27-G6a (K1): OrNull ailesi Enumerable'dan da kalkti.
        $this->assertFalse(method_exists($ll->asEnumerable(), 'firstOrNull'));
        // Pozitif kontrol: Entry ailesi duruyor.
        $this->assertTrue(method_exists($ll->asEnumerable(), 'firstEntry'));
    }

    public function testIteratorSurfaceLocks(): void
    {
        // 2.21: sahte-OuterIterator kalkti. F.22 E-2: LinkedListIterator sinifi
        // SILINDI (madde 4.12 uretici govde) — Countable yuzeyi de yapisal dustu
        // (kullanici karari 26.10); sayim kanali artik koleksiyonun canli
        // count()'udur (countFn).
        $this->assertFalse(
            class_exists('Gek\\Collections\\Iterators\\LinkedListIterator'),
            'LinkedListIterator sinifi kaldirilmali (F.22 E-2).'
        );
        $it = (new LinkedList([1, 2, 3]))->getIterator();
        $this->assertInstanceOf(\Generator::class, $it, 'govde uretici olmali.');
        $this->assertFalse($it instanceof \OuterIterator, 'sahte-OuterIterator kalkmali (2.21).');
        $this->assertFalse(method_exists($it, 'getInnerIterator'));
        $this->assertFalse($it instanceof \Countable, 'Countable yuzeyi dustu (bilincli).');
        $this->assertFalse(
            $it instanceof \Gek\Collections\Iterators\ReversedCopyInterface,
            'ReversedCopyInterface yuzeyi dustu (bilincli — kullanici karari 26.10).'
        );
        $this->assertCount(3, new LinkedList([1, 2, 3]), 'sayim koleksiyon kanalindan.');
    }

    public function testEnumerableDoubleConsumption(): void
    {
        // F.22 E-2 gocu: onceki hali sinif-iterator'un rewind edilebilirligine
        // dayanirdi. Simdi fabrika modeli (asEnumerable → new Enumerable($this))
        // her tuketimde taze uretir — zincir yeniden-uretilebilir.
        $en = (new LinkedList([1, 2, 3]))->asEnumerable();
        $this->assertSame(3, $en->count());
        $this->assertSame(3, $en->count());
        $this->assertSame([1, 2, 3], $en->toArray());
        $this->assertSame([1, 2, 3], $en->toArray());
    }

    #endregion

    #region F.22 E-2: Faz C — uretici govde + reversed() countFn + anahtar paritesi

    public function testIteratorKeysMatchArrayKeys(): void
    {
        // Anahtar paritesi (Stack I-3 emsali): foreach anahtarlari 0..n-1.
        $ll = new LinkedList(['a', 'b', 'c']);
        $keys = [];
        foreach ($ll as $k => $v) {
            $keys[] = $k;
        }
        $this->assertSame([0, 1, 2], $keys);
    }

    public function testIteratorSingleConsumption(): void
    {
        // 4.12 sozlesmesi (Stack `testGeneratorSingleConsumption` emsali):
        // ayni uretici ikinci turda KAPALI — taze gorus taze getIterator() ile.
        // expectException SONDA (GUIDELINES madde 61).
        $ll = new LinkedList([1, 2, 3]);
        $it = $ll->getIterator();
        $this->assertSame([1, 2, 3], iterator_to_array($it));
        $this->assertSame([1, 2, 3], iterator_to_array($ll->getIterator()), 'taze uretim tam akis');
        $this->expectException(\Throwable::class);
        iterator_to_array($it);
    }

    public function testReversedDoubleConsumptionAndCountO1(): void
    {
        // reversed() artik closure uretici + countFn (SortedSet `486e13a`
        // emsali): ayni akis iki kez tuketilebilir, sayim O(1).
        $ll = new LinkedList([1, 2, 3]);
        $rev = $ll->reversed();
        $this->assertSame([3, 2, 1], $rev->toArray());
        $this->assertSame([3, 2, 1], $rev->toArray(), 'akis yeniden-uretilebilir');
        $this->assertSame(3, $rev->count());
        $c = 0;
        $this->assertTrue($rev->tryGetNonEnumeratedCount($c) && $c === 3, 'sayim O(1) olmali');
    }

    public function testReversedKeysDescend(): void
    {
        // Eski LinkedListIterator(reversedMode) anahtar semantigi korunur:
        // anahtarlar count-1'den 0'a azalan (degerle ters orantili).
        $ll = new LinkedList(['x', 'y', 'z']);
        $keys = [];
        foreach ($ll->reversed() as $k => $v) {
            $keys[$k] = $v;
        }
        $this->assertSame([2, 1, 0], array_keys($keys));
        $this->assertSame(['z', 'y', 'x'], array_values($keys));
    }

    public function testReversedEmptyAndSingleChainSafe(): void
    {
        // Madde 60: bos/tek halka zincir guvenligi.
        $empty = new LinkedList();
        $this->assertSame([], $empty->reversed()->toArray());
        $this->assertSame(0, $empty->reversed()->count());
        $this->assertSame([], $empty->asEnumerable()->reverse()->toArray());
        $this->assertSame([], $empty->asEnumerable()->takeLast(3)->toArray());
        $this->assertSame([9], (new LinkedList([9]))->reversed()->toArray());
    }

    public function testReversedLiveRingSemantics(): void
    {
        // CANLI semantik paritesi (madde 4.10 revizyonu): ters akis da halkayi
        // canli tarar — tur ici addFirst ters akista gorunur (ileri akista
        // addLast gorunmesinin kardeşi). Baslangic dugumu referansi bitisi
        // kurar (F.21-2 I-3).
        $ll = new LinkedList([2, 3]);
        $seen = [];
        $guard = 0;
        foreach ($ll->reversed() as $v) {
            $seen[] = $v;
            if ($v === 3) {
                $ll->addFirst(1);
            }
            $this->assertLessThan(10, ++$guard, 'sonsuz dongu guard');
        }
        $this->assertSame([3, 2, 1], $seen);
    }

    public function testAsEnumerableParallelConsumersIndependent(): void
    {
        // Iki paralel tuketici ayni iterator ornegini paylasmaz (E-1 D4 emsali).
        $ll = new LinkedList([1, 2, 3, 4, 5]);
        $en = $ll->asEnumerable();
        $it1 = $en->getIterator();
        $it1->current();
        $it1->next();
        $seen = [];
        foreach ($en as $v) {
            $seen[] = $v;
        }
        $this->assertSame([1, 2, 3, 4, 5], $seen, 'ikinci tuketici bastan baslar');
    }

    #endregion
}
