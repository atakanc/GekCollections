<?php

namespace Gek\Collections;

use Countable;
use Exception;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\CollectionTrait;
use Gek\Collections\Enumerables\Iterators\KvpArrayIterator;
use Gek\Collections\Iterators\HashTableIterator;
use Gek\Collections\Utils\HashHelpers;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Iterator;
use IteratorAggregate;
use Traversable;

/**
 * .NET `Hashtable` portu: .NET'te NON-GENERIC (degerler `object`).
 * Bu sadakat icin PHPStan generic beyani YAPILMADI; tum akislar `mixed`
 * ile sabitlendi (F.5b, 2026-10-01). Tip akisi isteniyorsa
 * `Dictionary<TKey,TValue>` (generic; .NET `Dictionary<TKey,TValue>`) kullanilir.
 *
 * @implements DictionaryInterface<mixed, mixed>
 * @implements IteratorAggregate<mixed, mixed>
 */
class HashTable implements DictionaryInterface, IteratorAggregate
{
    use CollectionTrait;

    protected const InternalAccessPerms = [HashTableIterator::class];

    private const InitialSize = 3;

    #region fields

    /** @var array<int, array{k: mixed, v: mixed, hc: int}>|null */
    protected ?array $_buckets = null;

    protected int $_count = 0;

    // Hash tablosunda ayarlanan toplam çarpışma biti sayısı
    protected int $_occupancy = 0;

    protected int $_loadsize = 0;

    protected float $_loadFactor = 0.0;

    protected EqualityComparerInterface $_keycomparer;

    /** @var EnumerableInterface<mixed>|null */
    protected ?EnumerableInterface $_keys = null;

    /** @var EnumerableInterface<mixed>|null */
    protected ?EnumerableInterface $_values = null;

    #endregion fields

    #region ctor

    /**
     * @throws InvalidOperationException
     */
    /**
     * @param iterable<mixed, mixed>|null $collection
     */
    public function __construct(?iterable $collection = null, int $capacity = 0, float $loadFactor = 1.0, ?EqualityComparerInterface $equalityComparer = null)
    {
        if ($capacity < 0) {
            throw new ArgumentOutOfRangeException('Capacity must not be negative.', argumentName: 'capacity');
        }
        if (!($loadFactor >= 0.1 && $loadFactor <= 1.0)) {
            throw new ArgumentOutOfRangeException('Load factor must be between 0.1 and 1.0.', argumentName: 'loadFactor');
        }

        if ($equalityComparer === null) {
            $equalityComparer = EqualityComparer::Default();
        }
        $this->_keycomparer = $equalityComparer;

        if ($collection !== null) {
            $count = 0;
            if ($collection instanceof EnumerableInterface && $collection->tryGetNonEnumeratedCount($count)) {
                $capacity = $count;
            } else {
                if (!($collection instanceof Countable)) {
                    $temp = new KvpArrayIterator();
                    foreach ($collection as $k => $v) {
                        $temp->addKeyValue($k, $v);
                    }
                    $collection = $temp;
                }
                $capacity = $collection->count();
            }
        }

        // Performans çalışmasına dayalı olarak bu tablo için en uygun yük faktörü 0,72'dir.
        $this->_loadFactor = 0.72 * $loadFactor;

        $rawsize = (int)($capacity / $this->_loadFactor);

        if ($rawsize > PHP_INT_MAX) {
            throw new InvalidArgumentException('Capacity exceeds the maximum supported size.', argumentName: 'capacity');
        }
        $hashsize = ($rawsize > self::InitialSize) ?
            HashHelpers::GetPrime($rawsize) :
            self::InitialSize;
        $this->_buckets = array_fill(0, $hashsize, ["k" => null, "v" => null, "hc" => 0]);
        $this->_loadsize = (int)($this->_loadFactor * $hashsize);
        assert($this->_loadsize < $hashsize, "Invalid hashtable loadsize!");

        if ($collection !== null) {
            foreach ($collection as $k => $v) {
                $this->tryAddKeyValue($k, $v);
            }
        }


    }

    #endregion ctor

    #region utils

    protected function expand():void{
        $rawsize = HashHelpers::ExpandPrime(count($this->_buckets));
        $this->rehash($rawsize);
    }

    protected function rehash(?int $newsize = null):void{
        if($newsize === null){
            $newsize = count($this->_buckets);
        }

        $this->_occupancy = 0;

        /** @var array<int, array{k: mixed, v: mixed, hc: int}> $newBuckets */
        $newBuckets = array_fill(0,$newsize,["k" => null,"v" => null,"hc" => 0]);


            for ($nb = 0; $nb < count($this->_buckets); $nb++)
            {
                $oldb = $this->_buckets[$nb];
                if (($oldb["k"] != null) && ($oldb["k"] != $this->_buckets))
                {
                    $hashcode = $oldb["hc"] & 0x7FFFFFFFFFFFFFFF;
                    $this->putEntry($newBuckets, $oldb["k"], $oldb["v"], $hashcode);
                }
            }

        $this->_buckets = $newBuckets;
        $this->_loadsize = (int)($this->_loadFactor * $newsize);
        assert($this->_loadsize < $newsize, "Our current implementation means this is not possible.");
    }

    /**
     * @param int $seed
     * @param int $incr
     */
    protected function initHash(mixed $key, int $hashsize, &$seed, &$incr): int
    {
        $hashcode = $this->_keycomparer->getHashCodeObject($key) & 0x7FFFFFFFFFFFFFFF;
        $seed = $hashcode;

        // Eski hali: (1 + floor(($seed * HashPrime) % ($hashsize - 1))) & mask
        // iki sorun vardi:
        //   1) $seed * HashPrime PHP_INT_MAX'i asabiliyor, float'a tasiyordu;
        //      floor() float donduruyor; & isaretcisi implicit float->int
        //      deprecation'i uretiyordu (PHP 8.1+).
        //   2) float precision kaybı -> yanlış incr (bucket adim) degeri.
        // Modulus dagilimi ile tam-int aritmetige cevrildi:
        //   (a * b) % m === ((a % m) * (b % m)) % m   [m > 0 ise]
        // Boylece ara degerler daima 0..m-1 araliginda kalir, overflow olmaz.
        $m = $hashsize - 1;
        $incr = (1 + ((($seed % $m) * (HashHelpers::HashPrime % $m)) % $m)) & 0x7FFFFFFFFFFFFFFF;
        return $hashcode;
    }

    /**
     * @throws InvalidOperationException
     */
    protected function insert(mixed $key, mixed $nvalue, bool $add): void
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        if ($this->_count >= $this->_loadsize) {
            $this->expand();
        } else if ($this->_occupancy > $this->_loadsize && $this->_count > 100) {
            $this->rehash();
        }

        $hashcode = $this->initHash($key, count($this->_buckets), $seed, $incr);
        $ntry = 0;
        $emptySlotNumber = -1;
        $bucketNumber = $seed % count($this->_buckets);
        do {
            // Set emptySlot number to current bucket if it is the first available bucket that we have seen
            // that once contained an entry and also has had a collision.
            // We need to search this entire collision chain because we have to ensure that there are no
            // duplicate entries in the table.
            if ($emptySlotNumber == -1 && ($this->_buckets[$bucketNumber]["k"] == $this->_buckets) && ($this->_buckets[$bucketNumber]["hc"] < 0))
                $emptySlotNumber = $bucketNumber;

            // Insert the key/value pair into this bucket if this bucket is empty and has never contained an entry
            // OR
            // This bucket once contained an entry but there has never been a collision
            if (($this->_buckets[$bucketNumber]["k"] == null) ||
                ($this->_buckets[$bucketNumber]["k"] == $this->_buckets && (($this->_buckets[$bucketNumber]["hc"] & PHP_INT_MIN) == 0))) {
                // If we have found an available bucket that has never had a collision, but we've seen an available
                // bucket in the past that has the collision bit set, use the previous bucket instead
                if ($emptySlotNumber != -1) // Reuse slot
                {
                    $bucketNumber = $emptySlotNumber;
                }


                $this->_buckets[$bucketNumber]["v"] = $nvalue;
                $this->_buckets[$bucketNumber]["k"] = $key;
                $this->_buckets[$bucketNumber]["hc"] |= $hashcode;
                $this->_count++;
                return;
            }


             if ((($this->_buckets[$bucketNumber]["hc"] & 0x7FFFFFFFFFFFFFFF) == $hashcode) &&
                $this->_keycomparer->equalsObjects($this->_buckets[$bucketNumber]["k"], $key)) {
                if ($add) {
                    throw new InvalidArgumentException('An item with the same key has already been added.', argumentName: 'key');
                }

                $this->_buckets[$bucketNumber]["v"] = $nvalue;
                return;
            }

            // The current bucket is full, and we have therefore collided.  We need to set the collision bit
            // unless we have remembered an available slot previously.
            if ($emptySlotNumber == -1) {// We don't need to set the collision bit here since we already have an empty slot
                if ($this->_buckets[$bucketNumber]["hc"] >= 0) {
                    // PHP_INT_MIN = 64-bit isaret biti (sign bit) maskesi.
                    // 0x8000000000000000 literali float oldugu icin bitwise
                    // operatorde implicit float->int uyarisi uretiyordu.
                    $this->_buckets[$bucketNumber]["hc"] |= PHP_INT_MIN;
                    $this->_occupancy++;
                }
            }

            $bucketNumber = ($bucketNumber + $incr) % count($this->_buckets);
        } while (++$ntry < count($this->_buckets));

        if ($emptySlotNumber != -1) {

            $this->_buckets[$emptySlotNumber]["v"] = $nvalue;
            $this->_buckets[$emptySlotNumber]["k"] = $key;
            $this->_buckets[$emptySlotNumber]["hc"] |= $hashcode;
            $this->_count++;
            return;
        }

        throw new InvalidOperationException('Insertion failed: load factor is too high or the hash function returned an invalid slot.');


    }

    /**
     * @param array<int, array{k: mixed, v: mixed, hc: int}> $newBuckets
     */
    protected function putEntry(array &$newBuckets, mixed $key, mixed $nvalue, int $hashcode): void
    {
        assert($hashcode >= 0, "hashcode >= 0");
        $seed = $hashcode & 0x7FFFFFFFFFFFFFFF;
        // Overflow korumasi: (a*b) % m yerine dagilim formu kullanilir. Eski hali
        // $seed * HashPrime PHP_INT_MAX'i asip float'a tasiyabiliyordu (yanlis incr).
        $nm = count($newBuckets) - 1;
        $incr = 1 + ((($seed % $nm) * (HashHelpers::HashPrime % $nm)) % $nm);
        $bucketNumber = ($seed % count($newBuckets));
        while (true) {
            if (($newBuckets[$bucketNumber]["k"] == null) || ($newBuckets[$bucketNumber]["k"] == $this->_buckets)) {
                $newBuckets[$bucketNumber]["v"] = $nvalue;
                $newBuckets[$bucketNumber]["k"] = $key;
                $newBuckets[$bucketNumber]["hc"] |= $hashcode;
                return;
            }

            if ($newBuckets[$bucketNumber]["hc"] >= 0) {
                $newBuckets[$bucketNumber]["hc"] |= PHP_INT_MIN;
                $this->_occupancy++;
            }
            $bucketNumber = ($bucketNumber + $incr) % count($newBuckets);
        }
    }

    #endregion utils

    #region methods


    /**
     * @return EqualityComparerInterface
     * @noinspection PhpUnused
     */
    public function getEqualityComparer(): EqualityComparerInterface
    {
        return $this->_keycomparer;
    }

    /**
     * @param mixed $value
     * @return bool
     * @noinspection PhpUnused
     */
    public function containsValue(mixed $value): bool
    {
        if ($value == null) {
            for ($i = count($this->_buckets); --$i >= 0;) {
                if ($this->_buckets[$i]["k"] != null && $this->_buckets[$i]["k"] != $this->_buckets && $this->_buckets[$i]["v"] === null)
                    return true;
            }
        } else {
            $ec = EqualityComparer::Default();
            for ($i = count($this->_buckets); --$i >= 0;) {
                $val = $this->_buckets[$i]["v"];

                if ($val != null && $ec->equalsObjects($val, $value)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * is utilized for reading data from inaccessible members.
     * @internal
     * @param string $name
     * @return mixed
     * @link https://php.net/manual/en/language.oop5.overloading.php#language.oop5.overloading.members
     */
    public function __get(string $name)
    {
        $trace = debug_backtrace();
        if(isset($trace[1]['class']) && in_array($trace[1]['class'], self::InternalAccessPerms)) {
            return $this->$name;
        }
        trigger_error('Cannot access protected property ' . __CLASS__ . '::$' . $name, E_USER_ERROR);


    }

    /**
     * @internal
     * @return array|null
     */
    /**
     * @return array<int, array{k: mixed, v: mixed, hc: int}>|null
     */
    public function getBuckets(): ?array
    {
        return $this->_buckets;
    }


    #endregion methods

    #region DictionaryInterface

    /**
     * @param mixed $item
     * @return bool
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        return $this->removeByKey($item);
    }

    /**
     * @param mixed $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        return $this->containsKey($item);
    }

    /**
     * @param mixed $item
     * @return void
     * @throws InvalidOperationException
     */
    #[\Override]
    public function add(mixed $item): void
    {
        if (!($item instanceof KeyValuePair)) {
            throw new InvalidArgumentException('Item must be a KeyValuePair.', argumentName: 'item');
        }
        $this->addKeyValue($item->getKey(), $item->getValue());
    }

    /**
     * @param iterable<mixed, mixed> $items
     * @return void
     * @throws InvalidOperationException
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $k => $v) {
            $this->addKeyValue($k, $v);
        }
    }

    /**
     * @return EnumerableInterface<mixed>
     * @throws Exception
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this->getIterator());
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        for ($i = 0; $i < count($this->_buckets); $i++) {
            $this->_buckets[$i]["hc"] = 0;
            $this->_buckets[$i]["k"] = null;
            $this->_buckets[$i]["v"] = null;
        }

        $this->_count = 0;
        $this->_occupancy = 0;
    }

    /**
     * Whether a offset exists
     * @link https://php.net/manual/en/arrayaccess.offsetexists.php
     * @param mixed $offset <p>
     * An offset to check for.
     * </p>
     * @return bool true on success or false on failure.
     * </p>
     * <p>
     * The return value will be casted to boolean if non-boolean was returned.
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return $this->containsKey($offset);
    }

    /**
     * Offset to retrieve
     * @link https://php.net/manual/en/arrayaccess.offsetget.php
     * @param mixed $offset <p>
     * The offset to retrieve.
     * </p>
     * @return mixed Can return all value types.
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        if ($offset === null) {
            throw new InvalidArgumentException('Offset must not be null.', argumentName: 'offset');
        }
        $key = $offset;

        $lbuckets = $this->_buckets;
        $hashcode = $this->initHash($offset, count($lbuckets), $seed, $incr);
        $ntry = 0;


        $bucketNumber = ($seed % count($lbuckets));
        do {
            $b = $lbuckets[$bucketNumber];


            if ($b["k"] == null) {
                return null;
            }

            if ((($b["hc"] & 0x7FFFFFFFFFFFFFFF) == $hashcode) &&
                $this->_keycomparer->equalsObjects($b["k"], $key)) {
                return $b["v"];
            }
            $bucketNumber = (($bucketNumber + $incr) % count($lbuckets));
        } while ($b["hc"] < 0 && ++$ntry < count($lbuckets));
        return null;
    }

    /**
     * Offset to set
     * @link https://php.net/manual/en/arrayaccess.offsetset.php
     * @param mixed $offset <p>
     * The offset to assign the value to.
     * </p>
     * @param mixed $value <p>
     * The value to set.
     * </p>
     * @return void
     * @throws InvalidOperationException
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->insert($offset,$value,false);
    }

    /**
     * Offset to unset
     * @link https://php.net/manual/en/arrayaccess.offsetunset.php
     * @param mixed $offset <p>
     * The offset to unset.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        $this->removeByKey($offset);
    }

    /**
     * @param mixed $key
     * @param mixed $value
     * @return void
     * @throws InvalidOperationException
     */
    #[\Override]
    public function addKeyValue(mixed $key, mixed $value): void
    {
        $this->insert($key, $value, true);
    }

    /**
     * @param mixed $key
     * @param mixed $value
     * @return bool
     * @throws InvalidOperationException
     */
    #[\Override]
    public function tryAddKeyValue(mixed $key, mixed $value): bool
    {
        if ($this->containsKey($key)) {
            return false;
        }
        $this->insert($key, $value, true);
        return true;
    }

    /**
     * @param mixed $key
     * @return bool
     */
    #[\Override]
    public function containsKey(mixed $key): bool
    {
        if ($key === null) {
            return false;
        }
        $lbuckets = $this->_buckets;
        $hashcode = $this->initHash($key, count($lbuckets), $seed, $incr);
        $ntry = 0;


        $bucketNumber = ($seed % count($lbuckets));
        do {
            $b = $lbuckets[$bucketNumber];
            if ($b["k"] == null) {
                return false;
            }

            if ((($b["hc"] & 0x7FFFFFFFFFFFFFFF) == $hashcode) &&
                $this->_keycomparer->equalsObjects($b["k"], $key)) {
                return true;
            }

            $bucketNumber = (($bucketNumber + $incr) % count($lbuckets));
        } while ($b["hc"] < 0 && ++$ntry < count($lbuckets));
        return false;
    }

    /**
     * @return int
     * @throws Exception
     */
    #[\Override]
    public function count(): int
    {
        return $this->_count;
    }

    /**
     * @param mixed $key
     * @return bool
     */
    #[\Override]
    public function removeByKey(mixed $key): bool
    {
        $hashcode = $this->initHash($key, count($this->_buckets), $seed, $incr);
        $ntry = 0;
        $bn = ($seed % count($this->_buckets));  // bucketNumber
        do {

            $b = $this->_buckets[$bn];
            if ((($b["hc"] & 0x7FFFFFFFFFFFFFFF) == $hashcode) &&
                $this->_keycomparer->equalsObjects($b["k"], $key)) {

                // Clear hash_coll field, then key, then value
                $this->_buckets[$bn]["hc"] &= PHP_INT_MIN;
                if ($this->_buckets[$bn]["hc"] != 0) {
                    $this->_buckets[$bn]["k"] = $this->_buckets;
                } else {
                    $this->_buckets[$bn]["k"] = null;
                }
                $this->_buckets[$bn]["v"] = null;  // Free object references sooner & simplify ContainsValue.
                $this->_count--;
                return true;
            }
            $bn = ($bn + $incr) % count($this->_buckets);
        } while ($b["hc"] < 0 && ++$ntry < count($this->_buckets));
        return false;
    }

    /**
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public function getKeys(): iterable|EnumerableInterface
    {
        if($this->_keys === null){
            $this->_keys = new Enumerable(new HashTableIterator($this,HashTableIterator::OnlyKeys));
        }
        return $this->_keys;
    }

    /**
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public function getValues(): iterable|EnumerableInterface
    {
        if($this->_values === null){
            $this->_values = new Enumerable(new HashTableIterator($this,HashTableIterator::OnlyValues));
        }
        return $this->_values;
    }

    /**
     * @return ListInterface<KeyValuePair<mixed, mixed>>
     */
    #[\Override]
    public function toList(): ListInterface
    {
        return $this->asEnumerable()->select(fn($v,$k) => new KeyValuePair($k,$v) )
            ->toArrayList();
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (CollectionInterface::toArray).
     *
     * SOZLESME KARARI (Adim F.1): PHP array anahtari yalnizca `int|string`
     * tasir; `HashTable` object/float/resource dahil her turde anahtar
     * tutabildigi icin anahtarlar KORUNAMAZ. Her girdi bir `KeyValuePair`
     * olarak sirali (0,1,2,...) int anahtarli diziye donusturulur.
     *
     * Kova taramasi: dolu kova, `k` alani null olmayan ve "kullanimdisi
     * sentinel"i (`$this->_buckets`, silinirken atanir) olmayan kovadir —
     * containsValue() ile ayni kriter.
     *
     * @return list<KeyValuePair<mixed, mixed>>
     */
    #[\Override]
    public function toArray(): array
    {
        $result = [];
        $bucketCount = $this->_buckets === null ? 0 : count($this->_buckets);
        for ($i = 0; $i < $bucketCount; $i++) {
            $key = $this->_buckets[$i]["k"];
            if ($key !== null && $key !== $this->_buckets) {
                $result[] = new KeyValuePair($key, $this->_buckets[$i]["v"]);
            }
        }
        return $result;
    }



    #endregion DictionaryInterface

    #region IteratorAggregate

    /**
     * Retrieve an external iterator
     * @link https://php.net/manual/en/iteratoraggregate.getiterator.php
     * @return HashTableIterator<mixed, mixed>
     * @throws Exception on failure.
     */
    #[\Override]
    public function getIterator(): Traversable|Iterator
    {
        return new HashTableIterator($this);
    }

    #endregion IteratorAggregate

}