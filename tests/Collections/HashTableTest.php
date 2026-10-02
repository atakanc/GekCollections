<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\HashTable;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * HashTable: DictionaryInterface + ArrayAccess (open addressing).
 */
class HashTableTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $ht = new HashTable();
        $this->assertInstanceOf(DictionaryInterface::class, $ht);
        $this->assertSame(0, $ht->count());
    }

    public function testConstructFromIterable(): void
    {
        $ht = new HashTable(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertSame(3, $ht->count());
        $this->assertSame(1, $ht['a']);
    }

    public function testAddKeyValue(): void
    {
        $ht = new HashTable();
        $ht->addKeyValue('x', 10);
        $ht->addKeyValue('y', 20);
        $this->assertSame(2, $ht->count());
        $this->assertTrue($ht->containsKey('x'));
        $this->assertSame(10, $ht['x']);
    }

    public function testTryAddKeyValue(): void
    {
        $ht = new HashTable();
        $this->assertTrue($ht->tryAddKeyValue('k', 1));
        $this->assertFalse($ht->tryAddKeyValue('k', 2));
        $this->assertSame(1, $ht['k']);
    }

    /**
     * Regresyon (F.5b): cift anahtar eklenmeye calisildiginda insert() eski
     * halde \http\Exception\InvalidArgumentException atacakti — bu sinif
     * "http" uzantisi yoksa hic yuklenemez (Class not found FATAL,
     * InvalidArgumentException DEGIL). artik Gek InvalidArgumentException.
     */
    public function testAddDuplicateKeyThrowsGekInvalidArgument(): void
    {
        $ht = new HashTable();
        $ht->addKeyValue('a', 1);
        $this->expectException(\Gek\Collections\Exceptions\InvalidArgumentException::class);
        $ht->addKeyValue('a', 2);
    }

    public function testAddKeyValuePair(): void
    {
        $ht = new HashTable();
        $ht->add(new KeyValuePair('a', 1));
        $this->assertSame(1, $ht['a']);
    }

    public function testAddNonKeyValuePairThrows(): void
    {
        $ht = new HashTable();
        $this->expectException(\Gek\Collections\Exceptions\InvalidArgumentException::class);
        $ht->add('not-a-kvp');
    }

    public function testContainsKeyAndValue(): void
    {
        $ht = new HashTable(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertTrue($ht->containsKey('a'));
        $this->assertFalse($ht->containsKey('z'));
        $this->assertTrue($ht->containsValue(2));
        $this->assertFalse($ht->containsValue(99));
    }

    public function testRemoveByKey(): void
    {
        $ht = new HashTable(['a' => 1, 'b' => 2]);
        $this->assertTrue($ht->removeByKey('a'));
        $this->assertFalse($ht->removeByKey('a'));
        $this->assertFalse($ht->removeByKey('z'));
        $this->assertSame(1, $ht->count());
    }

    public function testClear(): void
    {
        $ht = new HashTable(['a' => 1, 'b' => 2]);
        $ht->clear();
        $this->assertSame(0, $ht->count());
        $this->assertFalse($ht->containsKey('a'));
    }

    public function testClearThenReuse(): void
    {
        $ht = new HashTable(['a' => 1]);
        $ht->clear();
        $ht->addKeyValue('x', 99);
        $this->assertSame(1, $ht->count());
        $this->assertSame(99, $ht['x']);
    }

    public function testArrayAccess(): void
    {
        $ht = new HashTable();
        $ht['a'] = 1;
        $ht['b'] = 2;

        $this->assertTrue(isset($ht['a']));
        $this->assertFalse(isset($ht['z']));
        $this->assertSame(1, $ht['a']);

        $ht['a'] = 99;
        $this->assertSame(99, $ht['a']);

        unset($ht['a']);
        $this->assertFalse(isset($ht['a']));
        $this->assertSame(1, $ht->count());
    }

    public function testGetKeysAndValues(): void
    {
        $ht = new HashTable(['a' => 1, 'b' => 2, 'c' => 3]);
        $keys = $ht->getKeys()->toArray();
        $this->assertEqualsCanonicalizing(['a', 'b', 'c'], $keys);

        $values = $ht->getValues()->toArray();
        $this->assertEqualsCanonicalizing([1, 2, 3], $values);
    }

    public function testCountWithPredicate(): void
    {
        $ht = new HashTable(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4]);
        $this->assertSame(4, $ht->count());
        $this->assertSame(2, $ht->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testManyInsertionsAndLookups(): void
    {
        $ht = new HashTable();
        for ($i = 0; $i < 300; $i++) {
            $ht->addKeyValue("key-$i", $i);
        }
        $this->assertSame(300, $ht->count());
        for ($i = 0; $i < 300; $i += 30) {
            $this->assertSame($i, $ht["key-$i"]);
        }
        for ($i = 0; $i < 300; $i += 60) {
            $this->assertTrue($ht->removeByKey("key-$i"));
        }
        $this->assertSame(295, $ht->count());
    }

    public function testIterator(): void
    {
        $ht = new HashTable(['a' => 1, 'b' => 2, 'c' => 3]);
        $collected = [];
        foreach ($ht as $k => $v) {
            $collected[$k] = $v;
        }
        // .NET Hashtable sadakati: gezinti = FIZIKSEL KOVA SIRASI (ters) —
        // insertion order GARANTISI YOK (hash degerlerine bagli; F.5b).
        // Eski tam-sira asserti, eski hash fonksiyonunun (unpack+XOR) kova
        // yerlesimine bagliydi; F.5c crc32 gecisinde kirdi. Sozlesme yalnizca
        // icerik esitligidir.
        $this->assertEqualsCanonicalizing(['a' => 1, 'b' => 2, 'c' => 3], $collected);
        $this->assertCount(3, $collected);
    }

    public function testToArrayList(): void
    {
        $ht = new HashTable(['a' => 1, 'b' => 2]);
        $list = $ht->toList();
        $this->assertSame(2, $list->count());
        $this->assertInstanceOf(KeyValuePair::class, $list[0]);
    }
}
