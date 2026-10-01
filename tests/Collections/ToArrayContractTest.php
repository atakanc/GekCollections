<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\ArrayList;
use Gek\Collections\Dictionary;
use Gek\Collections\FixedArrayList;
use Gek\Collections\HashSet;
use Gek\Collections\HashTable;
use Gek\Collections\LinkedList;
use Gek\Collections\ObjectStorageSet;
use Gek\Collections\Queue;
use Gek\Collections\QueueSpl;
use Gek\Collections\Stack;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * Adim F.1 sozlesme testleri: CollectionInterface::toArray().
 *
 * Dört semasi test edilir:
 *  1) Liste/kume tipleri: degerlerden olusan liste, anahtarlar dusurulur.
 *  2) Sozluk tipleri (Dictionary, HashTable): list<KeyValuePair> — anahtarlar
 *     PHP array anahtari OLARAK degil, KVP icinde tasinir (object key testi).
 *  3) ArrayList::toArray(true) — LSP uyumlu opsiyonel preserveKeys override'i.
 *  4) Queue/QueueSpl: sozlesme-disi pratik toArray (FIFO sira).
 */
final class ToArrayContractTest extends TestCase
{
    // ---- 1) Liste / kume semasi ------------------------------------------

    public function testArrayListToArray(): void
    {
        $list = new ArrayList(['a', 'b', 'c']);
        $this->assertSame(['a', 'b', 'c'], $list->toArray());
    }

    public function testArrayListToArrayPreserveKeysOverride(): void
    {
        // ArrayList, arayuz sozlesmesine ek `preserveKeys` parametresi sunar.
        $list = new ArrayList([1, 2, 3]);
        $this->assertSame([0 => 1, 1 => 2, 2 => 3], $list->toArray(true));
        $this->assertSame([1, 2, 3], $list->toArray(false));
    }

    public function testFixedArrayListToArrayDropsEmptySlots(): void
    {
        // Kapasite 8 ayrildi, yalnizca 3 oge eklendi: iterator (ListIterator)
        // yalnizca listCount kadar uretir; toArray bos slotları almaz.
        $list = new FixedArrayList(null, 8);
        $list->add(1);
        $list->add(2);
        $list->add(3);

        $result = $list->toArray();
        $this->assertSame([1, 2, 3], $result);
        $this->assertCount(3, $result);
    }

    public function testLinkedListToArray(): void
    {
        $list = new LinkedList(['x', 'y', 'z']);
        $this->assertSame(['x', 'y', 'z'], $list->toArray());
    }

    public function testStackToArrayKeepsPushOrder(): void
    {
        $stack = new Stack();
        $stack->push(1);
        $stack->push(2);
        $stack->push(3);

        // Stack::toArray semasi: push sirasi (liste); pop/peek LIFO'sindan bagimsiz.
        $this->assertSame([1, 2, 3], $stack->toArray());
    }

    public function testHashSetToArrayDropsHashKeys(): void
    {
        $set = new HashSet([1, 2, 3]);
        $result = $set->toArray();

        // Anahtarlar dusurulur: HashSet iterator'i hash kodunu anahtar uretir;
        // toArray bunlari tasiyamaz (sozlesme geregi).
        $this->assertSame([0, 1, 2], array_keys($result));
        $this->assertEqualsCanonicalizing([1, 2, 3], $result);
    }

    public function testObjectStorageSetToArray(): void
    {
        $a = new \stdClass();
        $b = new \stdClass();
        $set = new ObjectStorageSet([$a, $b]);

        $result = $set->toArray();
        $this->assertCount(2, $result);
        $this->assertContains($a, $result);
        $this->assertContains($b, $result);
        // Anahtarlar dusurulur (SPL sayaci anlamsiz olurdu).
        $this->assertSame([0, 1], array_keys($result));
    }

    // ---- 2) Sozluk semasi: list<KeyValuePair> ----------------------------

    public function testDictionaryToArrayReturnsKeyValuePairs(): void
    {
        $dict = new Dictionary(['a' => 1, 'b' => 2]);

        $pairs = $dict->toArray();
        $this->assertCount(2, $pairs);
        foreach ($pairs as $i => $pair) {
            $this->assertContains($i, [0, 1], 'PHP array anahtari sirali int olmali');
            $this->assertInstanceOf(KeyValuePair::class, $pair);
        }

        $byKey = [];
        foreach ($pairs as $pair) {
            $byKey[$pair->getKey()] = $pair->getValue();
        }
        $this->assertSame(['a' => 1, 'b' => 2], $byKey);
    }

    public function testDictionaryToArrayPreservesObjectKeys(): void
    {
        // Sozlesmenin asil gerekcesi: PHP array anahtari object olamaz;
        // KVP semasi object anahtari kaybetmeden tasir.
        $k1 = new \stdClass();
        $k1->name = 'first';
        $k2 = new \stdClass();
        $k2->name = 'second';

        $dict = new Dictionary();
        $dict->addKeyValue($k1, 'V1');
        $dict->addKeyValue($k2, 'V2');

        $pairs = $dict->toArray();
        $this->assertCount(2, $pairs);

        $keys = array_map(static fn(KeyValuePair $p) => $p->getKey(), $pairs);
        $this->assertContains($k1, $keys);
        $this->assertContains($k2, $keys);

        $found = null;
        foreach ($pairs as $pair) {
            if ($pair->getKey() === $k1) {
                $found = $pair->getValue();
            }
        }
        $this->assertSame('V1', $found);
    }

    public function testDictionaryToArrayEmpty(): void
    {
        $this->assertSame([], (new Dictionary())->toArray());
    }

    public function testHashTableToArrayReturnsKeyValuePairs(): void
    {
        $table = new HashTable(['x' => 10, 'y' => 20]);

        $pairs = $table->toArray();
        $this->assertCount(2, $pairs);
        foreach ($pairs as $pair) {
            $this->assertInstanceOf(KeyValuePair::class, $pair);
        }

        $byKey = [];
        foreach ($pairs as $pair) {
            $byKey[$pair->getKey()] = $pair->getValue();
        }
        $this->assertSame(['x' => 10, 'y' => 20], $byKey);
    }

    public function testHashTableToArrayEmpty(): void
    {
        $this->assertSame([], (new HashTable())->toArray());
    }

    // ---- 4) Queue: sozlesme disi pratik konfor ---------------------------

    public function testQueueToArrayIsFifoOrder(): void
    {
        $queue = new Queue(['ilk', 'orta', 'son']);
        $this->assertSame(['ilk', 'orta', 'son'], $queue->toArray());
    }

    public function testQueueSplToArrayIsFifoOrder(): void
    {
        $queue = new QueueSpl();
        $queue->enqueue('a');
        $queue->enqueue('b');

        $this->assertSame(['a', 'b'], $queue->toArray());
        // toArray kuyrugu tuketmemeli.
        $this->assertSame(2, $queue->count());
        $this->assertSame('a', $queue->peek());
    }

    // ---- 3) Arayuz genelinde erisilebilirlik ------------------------------

    public function testToArrayIsDeclaredOnCollectionInterface(): void
    {
        $ref = new \ReflectionMethod(\Gek\Collections\Contracts\CollectionInterface::class, 'toArray');
        $this->assertTrue($ref->isPublic());
        $this->assertSame('array', (string)$ref->getReturnType());
        // Arayuz imzasi parametresiz; konfor parametreleri somut siniflardadir.
        $this->assertSame(0, $ref->getNumberOfParameters());
    }
}
