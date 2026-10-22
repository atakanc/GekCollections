<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\ArrayList;
use Gek\Collections\Dictionary;
use Gek\Collections\HashSet;
use Gek\Collections\LinkedList;
use Gek\Collections\Queue;
use Gek\Collections\Stack;
use PHPUnit\Framework\TestCase;

/**
 * Adim F.1 sozlesme testleri: CollectionInterface::toArray().
 *
 * Dört semasi test edilir:
 *  1) Liste/kume tipleri: degerlerden olusan liste, anahtarlar dusurulur.
 *  2) Sozluk tipleri (Dictionary): list<array{0:key,1:value}> — anahtarlar
 *     PHP array anahtari OLARAK degil, ikilinin DEGER konumunda tasinir
 *     (object key testi). F.20d-2a: KVP semasi kaldirildi.
 *  3) ArrayList::toArray(true) — LSP uyumlu opsiyonel preserveKeys override'i.
 *  4) Queue: toArray FIFO sira (F.19-2'den beri CollectionInterface
 *     sozlesmesinin parcasidir; kuyrugu tuketmez).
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

    public function testLinkedListToArray(): void
    {
        $list = new LinkedList(['x', 'y', 'z']);
        $this->assertSame(['x', 'y', 'z'], $list->toArray());
    }

    public function testStackToArrayIsAccessOrder(): void
    {
        $stack = new Stack();
        $stack->push(1);
        $stack->push(2);
        $stack->push(3);

        // Stack::toArray semasi = erisim sirasi (pop/LIFO, tepe once).
        // ILKE (madde 4.2): toArray ile foreach ayni sirayi uretir; Stack'in
        // erisim sirasi LIFO oldugu icin cikis kapisi da LIFO'dur.
        // .NET paritesi: Stack<T>.ToArray() "in the same order Pop would return".
        $this->assertSame([3, 2, 1], $stack->toArray());

        // Sozlesme kilidi: cikis kapisi ile iterator ayni sirada.
        $viaForeach = [];
        foreach ($stack as $v) {
            $viaForeach[] = $v;
        }
        $this->assertSame($viaForeach, $stack->toArray());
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

    // ---- 2) Sozluk semasi: list<array{0:key,1:value}> (F.20d-2a) ---------

    public function testDictionaryToArrayReturnsPairLists(): void
    {
        $dict = new Dictionary(['a' => 1, 'b' => 2]);

        $pairs = $dict->toArray();
        $this->assertCount(2, $pairs);
        foreach ($pairs as $i => $pair) {
            $this->assertContains($i, [0, 1], 'PHP array anahtari sirali int olmali');
            // F.20d-2a: duz ikili — kutuphane tipi (KeyValuePair) sizamaz.
            $this->assertIsArray($pair);
            $this->assertSame([0, 1], array_keys($pair));
        }

        $byKey = [];
        foreach ($pairs as [$k, $v]) {
            $byKey[$k] = $v;
        }
        $this->assertSame(['a' => 1, 'b' => 2], $byKey);
    }

    public function testDictionaryToArrayPreservesObjectKeys(): void
    {
        // Sozlesmenin asil gerekcesi: PHP array anahtari object olamaz;
        // pair semasi object anahtari DEGER konumunda kaybetmeden tasir.
        $k1 = new \stdClass();
        $k1->name = 'first';
        $k2 = new \stdClass();
        $k2->name = 'second';

        $dict = new Dictionary();
        $dict->addKeyValue($k1, 'V1');
        $dict->addKeyValue($k2, 'V2');

        $pairs = $dict->toArray();
        $this->assertCount(2, $pairs);

        $keys = array_map(static fn(array $p) => $p[0], $pairs);
        $this->assertContains($k1, $keys);
        $this->assertContains($k2, $keys);

        $found = null;
        foreach ($pairs as [$k, $v]) {
            if ($k === $k1) {
                $found = $v;
            }
        }
        $this->assertSame('V1', $found);
    }

    public function testDictionaryToArrayEmpty(): void
    {
        $this->assertSame([], (new Dictionary())->toArray());
    }

    // ---- 4) Queue: toArray FIFO (CollectionInterface sozlesmesi) ---------

    public function testQueueToArrayIsFifoOrder(): void
    {
        $queue = new Queue(['ilk', 'orta', 'son']);
        $this->assertSame(['ilk', 'orta', 'son'], $queue->toArray());

        // F.5a sonu: SPL tabanli Queue; toArray kuyrugu tuketmemeli.
        $this->assertSame(3, $queue->count());
        $this->assertSame('ilk', $queue->peek());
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
