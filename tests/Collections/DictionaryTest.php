<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * Dictionary: DictionaryInterface + ArrayAccess + CollectionTrait.
 */
class DictionaryTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $d = new Dictionary();
        $this->assertInstanceOf(DictionaryInterface::class, $d);
        $this->assertSame(0, $d->count());
    }

    public function testConstructFromIterable(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertSame(3, $d->count());
        $this->assertSame(1, $d['a']);
        $this->assertSame(3, $d['c']);
    }

    public function testAddKeyValue(): void
    {
        $d = new Dictionary();
        $d->addKeyValue('x', 10);
        $d->addKeyValue('y', 20);
        $this->assertSame(2, $d->count());
        $this->assertTrue($d->containsKey('x'));
        $this->assertSame(10, $d['x']);
    }

    public function testAddKeyValueDuplicateThrows(): void
    {
        // F.7: duplicate key artik GekInvalidArgumentException (.NET ArgumentException
        // sadakati; HashTable ile tutarli).
        $d = new Dictionary();
        $d->addKeyValue('k', 1);
        $this->expectException(InvalidArgumentException::class);
        $d->addKeyValue('k', 2);
    }

    public function testTryAddKeyValue(): void
    {
        $d = new Dictionary();
        $this->assertTrue($d->tryAddKeyValue('k', 1));
        $this->assertFalse($d->tryAddKeyValue('k', 2));
        $this->assertSame(1, $d['k']);
        $this->assertSame(1, $d->count());
    }

    public function testAddKeyValuePair(): void
    {
        $d = new Dictionary();
        $d->add(new KeyValuePair('a', 1));
        $this->assertSame(1, $d['a']);
    }

    public function testAddNonKeyValuePairThrows(): void
    {
        // F.7: add() KVP disi item artik GekInvalidArgumentException (HashTable ile tutarli).
        $d = new Dictionary();
        $this->expectException(InvalidArgumentException::class);
        $d->add('not-a-kvp');
    }

    public function testAddRange(): void
    {
        $d = new Dictionary();
        $d->addRange(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertSame(3, $d->count());
    }

    public function testContainsKeyAndValue(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertTrue($d->containsKey('a'));
        $this->assertFalse($d->containsKey('z'));
        $this->assertTrue($d->containsValue(2));
        $this->assertFalse($d->containsValue(99));
    }

    /**
     * Madde 2.5 (X semantigi): contains yalnizca KeyValuePair kabul eder ve
     * TAM CIFt (anahtar + deger) arar. Anahtar sorgusu containsKey'in isi.
     */
    public function testContainsRequiresKeyValuePairAndMatchesFullPair(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);

        // Tam cift eslesir.
        $this->assertTrue($d->contains(new KeyValuePair('a', 1)));
        // Anahtar var, deger farkli -> cift YOK.
        $this->assertFalse($d->contains(new KeyValuePair('a', 999)));
        // Anahtar yok -> cift YOK.
        $this->assertFalse($d->contains(new KeyValuePair('z', 1)));

        // KVP-disi girdi reddedilir.
        $this->expectException(InvalidArgumentException::class);
        $d->contains('a');
    }

    /**
     * Madde 2.5 (X semantigi): remove yalnizca KeyValuePair kabul eder;
     * anahtar + deger birlikte eslesirse siler.
     */
    public function testRemoveRequiresKeyValuePairAndMatchesFullPair(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);

        // Yanlis deger -> hicbir sey silinmez.
        $this->assertFalse($d->remove(new KeyValuePair('a', 999)));
        $this->assertTrue($d->containsKey('a'));

        // Tam cift -> silinir.
        $this->assertTrue($d->remove(new KeyValuePair('a', 1)));
        $this->assertFalse($d->containsKey('a'));
        $this->assertSame(1, $d->count());

        // KVP-disi girdi reddedilir.
        $this->expectException(InvalidArgumentException::class);
        $d->remove('b');
    }

    public function testRemoveByKey(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);
        $this->assertTrue($d->removeByKey('a'));
        $this->assertFalse($d->removeByKey('a'));
        $this->assertFalse($d->removeByKey('z'));
        $this->assertSame(1, $d->count());
        $this->assertFalse($d->containsKey('a'));
    }

    public function testRemoveAndOutValue(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);
        $this->assertTrue($d->removeAndOutValue('a', $out));
        $this->assertSame(1, $out);

        $this->assertFalse($d->removeAndOutValue('z', $out));
        $this->assertNull($out);
    }

    public function testTryGetValue(): void
    {
        $d = new Dictionary(['a' => 10, 'b' => 20]);
        $this->assertTrue($d->tryGetValue('a', $v));
        $this->assertSame(10, $v);

        $this->assertFalse($d->tryGetValue('z', $v));
        $this->assertNull($v);
    }

    public function testClear(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $d->clear();
        $this->assertSame(0, $d->count());
        $this->assertFalse($d->containsKey('a'));
    }

    public function testClearThenReuse(): void
    {
        $d = new Dictionary(['a' => 1]);
        $d->clear();
        $d->addKeyValue('x', 99);
        $this->assertSame(1, $d->count());
        $this->assertSame(99, $d['x']);
    }

    public function testArrayAccess(): void
    {
        $d = new Dictionary();
        $d['a'] = 1;
        $d['b'] = 2;

        $this->assertTrue(isset($d['a']));
        $this->assertFalse(isset($d['z']));

        $this->assertSame(1, $d['a']);

        $d['a'] = 99;
        $this->assertSame(99, $d['a']);

        unset($d['a']);
        $this->assertFalse(isset($d['a']));
        $this->assertSame(1, $d->count());
    }

    /**
     * F.11-pre (2026-10-07) sozlesme: offsetGet YOKSA null doner (PHP native
     * array ruhu; .NET KeyNotFoundException'dan bilincli sapma — PHP
     * tarafinda indexer = null idiomi). Varlik ayrimi icin
     * isset/containsKey/tryGetValue.
     */
    public function testOffsetGetMissingReturnsNull(): void
    {
        $d = new Dictionary(['a' => 1]);
        $this->assertNull($d['missing']);
        $this->assertFalse(isset($d['missing']));
        $this->assertNull($d[null]); // null offset de null (asla atmaz)
    }

    public function testOffsetGetNullValueVsMissing(): void
    {
        // null VALUE serbest; 'yok' ile 'null-deger' offsetGet ile ayrilMAZ
        // (native array aynisi) — ayrim containsKey/tryGetValue'de.
        $d = new Dictionary();
        $d['var'] = null;
        $this->assertNull($d['var']);
        $this->assertTrue($d->containsKey('var'));
        $this->assertFalse($d->containsKey('yok'));
        $this->assertTrue($d->offsetExists('var'));
        $this->assertFalse($d->offsetExists('yok'));

        $v = 'x';
        $this->assertTrue($d->tryGetValue('var', $v));
        $this->assertNull($v);
        $this->assertFalse($d->tryGetValue('yok', $v));
        $this->assertNull($v);
    }

    public function testGetKeysAndValues(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);

        $keys = $d->getKeys()->toArray();
        $this->assertEqualsCanonicalizing(['a', 'b', 'c'], $keys);

        $values = $d->getValues()->toArray();
        $this->assertEqualsCanonicalizing([1, 2, 3], $values);
    }

    public function testCountWithPredicate(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4]);
        $this->assertSame(4, $d->count());
        $this->assertSame(2, $d->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testAsEnumerable(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);
        $en = $d->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(3, $en->sum());
    }

    public function testToArrayList(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);
        $list = $d->toList();
        $this->assertSame(2, $list->count());
        $this->assertInstanceOf(KeyValuePair::class, $list[0]);
    }

    public function testNullKeyThrows(): void
    {
        // F.7: null key artik GekInvalidArgumentException (tryInsert/addKeyValue tutarli).
        $d = new Dictionary();
        $this->expectException(InvalidArgumentException::class);
        $d->addKeyValue(null, 1);
    }

    public function testNegativeCapacityThrows(): void
    {
        // F.11-pre: capacity artik "bilgi amacili" (buyuma C tarafinda);
        // negatif deger yine de gecersiz giris olarak ATAR.
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Capacity must not be negative.');
        new Dictionary(null, -1);
    }

    public function testManyInsertionsAndLookups(): void
    {
        $d = new Dictionary();
        for ($i = 0; $i < 500; $i++) {
            $d->addKeyValue("key-$i", $i);
        }
        $this->assertSame(500, $d->count());
        for ($i = 0; $i < 500; $i += 50) {
            $this->assertSame($i, $d["key-$i"]);
        }
        for ($i = 0; $i < 500; $i += 100) {
            $this->assertTrue($d->removeByKey("key-$i"));
        }
        $this->assertSame(495, $d->count());
    }

    public function testIterator(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $collected = [];
        foreach ($d as $k => $v) {
            $collected[$k] = $v;
        }
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $collected);
    }
}
