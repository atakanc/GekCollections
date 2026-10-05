<?php
namespace Gek\Collections;

use Countable;
use Exception;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\CollectionTrait;
use Gek\Collections\Iterators\HashSetIterator;
use Gek\Collections\Utils\BitHelper;
use Gek\Collections\Utils\HashHelpers;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Iterator;
use IteratorAggregate;
use JsonSerializable;
use Serializable;

/**
 * Benzersiz ogeler kumesi (hash tabanli). .NET HashSet<T> karsiligi.
 *
 * @template TValue Kumeyi olusturan ogelerin turu.
 *
 * @implements SetInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class HashSet implements SetInterface, IteratorAggregate, Serializable, JsonSerializable
{
    use CollectionTrait;

    #region consts

    private const ShrinkThreshold = 3;
    private const  StartOfFreeList = -3;

    #endregion consts

    #region fields

    /** @var array<int,int>|int[]|null */
    protected ?array $_buckets = null;

    /** @var array<int, array{h: int, n: int, v: TValue|null}>|null */
    protected ?array $_entries = null;

    /** @var int */
    protected int $_count = 0;

    protected int $_freeList = 0;

    protected int $_version = 0;

    protected int $_freeCount = 0;

    protected EqualityComparerInterface|null $_comparer = null;


    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null   $collection
     * @param int                     $capacity
     * @param EqualityComparerInterface|null $comparer
     * @throws InvalidOperationException
     */
    public function __construct(?iterable $collection = null, int $capacity = 0, ?EqualityComparerInterface $comparer = null)
    {
        if ($comparer === null) {
            $comparer = EqualityComparer::Default();
        }
        $this->_comparer = $comparer;

        if ($collection === null) {
            if ($capacity < 0) {
                throw new ArgumentOutOfRangeException('Capacity must not be negative.', argumentName: 'capacity');
            }

            if ($capacity > 0) {
                $this->initialize($capacity);
            }
        } else {
            if ($collection instanceof self && self::equalityComparersAreEqual($this, $collection)) {
                $this->constructFrom($collection);
            } else {
                if ($collection instanceof Countable) {
                    $count = $collection->count();
                    if ($count > 0) {
                        $this->initialize($count);
                    }
                }
                $this->unionWith($collection);
                if ($this->_count > 0 && count($this->_entries) / $this->_count > self::ShrinkThreshold) {
                    $this->trimExcess();
                }
            }
        }

    }

    #endregion ctor

    #region utils

    /**
     * @param iterable<TValue> $other
     * @return void
     * @throws InvalidOperationException
     */
    protected function symmetricExceptWithIterable(iterable $other): void
    {
        $originalCount = $this->_count;
        $intArrayLength = BitHelper::ToIntArrayLength($originalCount);

        $itemsToRemoveArr = array_fill(0,$intArrayLength,0);
        $itemsToRemove = new BitHelper($itemsToRemoveArr);

        $itemsAddedFromOtherArr = array_fill(0,$intArrayLength,0);
        $itemsAddedFromOther = new BitHelper($itemsAddedFromOtherArr);

        foreach ($other as $item) {

            if ($this->addIfNotPresent($item, $location)) {
                $itemsAddedFromOther->markBit($location);
            } else {
                if ($location < $originalCount && !$itemsAddedFromOther->isMarked($location)) {
                    $itemsToRemove->markBit($location);
                }
            }
        }

        for ($i = 0; $i < $originalCount; $i++) {
            if ($itemsToRemove->isMarked($i)) {
                $this->remove($this->_entries[$i]["v"]);
            }
        }

    }

    /**
     * @param HashSet<TValue> $other
     * @return void
     * @throws InvalidOperationException
     */
    protected function symmetricExceptWithUniqueHashSet(self $other): void
    {
        // $other, $this ile aynı nesne olabilir (self-aliasing). Bu durumda
        // iterasyon sırasında koleksiyonun mutasyona uğraması veri kaybına
        // yol açar; bu yüzden önce snapshot alınır.
        $items = iterator_to_array($other->createIterator(), false);
        foreach ($items as $item) {
            if (!$this->remove($item)) {
                $this->addIfNotPresent($item, $_);
            }
        }
    }

    /**
     * @param HashSet<TValue> $other
     * @return bool
     * @throws InvalidOperationException
     */
    protected function isSubsetOfHashSetWithSameComparer(self $other): bool
    {
        foreach ($this as $item) {
            if (!$other->contains($item)) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param iterable<TValue> $other
     * @param bool $returnIfUnfound
     * @return int[] 0: UniqueCount, 1 : UnfoundCount
     * @throws InvalidOperationException
     */
    protected function checkUniqueAndUnfoundElements(iterable $other, bool $returnIfUnfound): array
    {
        if ($this->_count == 0) {
            $numElementsInOther = 0;

            /** @noinspection PhpLoopNeverIteratesInspection */
            foreach ($other as $ignored) {
                $numElementsInOther++;
                break;
            }
            return [0, $numElementsInOther];
        }
        assert(($this->_buckets != null) && ($this->_count > 0), "_buckets was null but count greater than 0");
        $originalCount = $this->_count;
        $intArrayLength = BitHelper::ToIntArrayLength($originalCount);

        $bitArr = array_fill(0,$intArrayLength,0);
        $bitHelper = new BitHelper($bitArr);


        $unfoundCount = 0; // count of items in other not found in this
        $uniqueFoundCount = 0; // count of unique items in other found in this

        foreach ($other as $itm) {
            $index = $this->findItemIndex($itm);
            if ($index >= 0) {
                if (!$bitHelper->isMarked($index)) {
                    $bitHelper->markBit($index);
                    $uniqueFoundCount++;
                }
            } else {
                $unfoundCount++;
                if ($returnIfUnfound) {
                    break;
                }
            }
        }
        return [$uniqueFoundCount, $unfoundCount];

    }

    /**
     * @return Iterator<int, TValue>
     * @internal
     */
    public function createIterator(): Iterator
    {
        $index = 0;
        $count = $this->_count;

        while ($index < $count) {
            $entry = &$this->_entries[$index];
            if ($entry["n"] >= -1) {
                // Anahtar olarak öğenin hash kodu üretilir.
                yield $entry["h"] => $entry["v"];
            }
            $index++;
        }

    }

    /**
     * @param HashSet<TValue> $source
     * @return void
     * @throws InvalidOperationException
     */
    protected function constructFrom(self $source): void
    {
        if ($source->count() == 0) {
            return;
        }
        $capacity = $source->_buckets === null ? 0 : count($source->_buckets);
        $threshold = HashHelpers::ExpandPrime($source->count() + 1);

        if ($threshold >= $capacity) {
            // Diziler PHP'de değer tipi gibi davranır (copy-on-write);
            // clone diziler için geçersizdir ve " __clone method called on
            // non-object" hatası fırlatırdı. Düz atama yeterli ve doğru.
            $this->_buckets = $source->_buckets;
            $this->_entries = $source->_entries;
            $this->_freeList = $source->_freeList;
            $this->_freeCount = $source->_freeCount;
            $this->_count = $source->_count;
        } else {
            $this->initialize($source->count());
            $entries = $source->_entries;
            for ($i = 0; $i < $source->_count; $i++) {

                $entry = $entries[$i];
                if ($entry["n"] >= -1) {
                    $this->addIfNotPresent($entry["v"], $_);
                }

            }
        }
        assert($this->count() == $source->count());
    }

    /**
     * @param int $capacity
     * @return int
     */
    protected function initialize(int $capacity): int
    {
        $size = HashHelpers::GetPrime($capacity);
        $buckets = array_fill(0,$size,0);
        $entries = array_fill(0,$size,["h" => 0, "n" => 0, "v" => null]);

        $this->_freeList = -1;
        $this->_buckets = $buckets;
        $this->_entries = $entries;

        return $size;
    }

    /**
     * @param TValue $value
     * @param int    $location Bulunan/eklenen slot indeksi (cikti).
     * @return bool
     * @throws InvalidOperationException
     */
    public function addIfNotPresent(mixed $value, &$location): bool
    {


        if ($this->_buckets == null) {
            $this->initialize(0);
        }
        assert($this->_buckets != null);

        assert($this->_entries != null, "expected entries to be non-null");
        $comparer = $this->_comparer;
        $collisionCount = 0;


        assert($comparer !== null);
        $hashCode = $value !== null ? $comparer->getHashCodeObject($value) : 0;


        $bucket = &$this->getBucketRef($hashCode);


        $i = $bucket - 1; // Value in _buckets is 1-based


        while ($i >= 0) {

            $entry = &$this->_entries[$i];
            if ($entry["h"] == $hashCode && $comparer->equalsObjects($entry["v"], $value)) {
                $location = $i;
                return false;
            }

            $i = $entry["n"];


            $collisionCount++;
            if ($collisionCount > count($this->_entries)) {
                // The chain of entries forms a loop, which means a concurrent update has happened.
                throw new InvalidOperationException('Internal invariant violated: collision chain exceeds entry count (possible structural corruption).');
            }
        }



        if ($this->_freeCount > 0) {
            $index = $this->_freeList;
            $this->_freeCount--;
            assert((self::StartOfFreeList - $this->_entries[$this->_freeList]["n"]) >= -1, "shouldn't overflow because `next` cannot underflow");
            $this->_freeList = self::StartOfFreeList - $this->_entries[$this->_freeList]["n"];
        } else {
            $count = $this->_count;
            if ($count == count($this->_entries)) {
                $this->resize();
                $bucket = &$this->getBucketRef($hashCode);
            }
            $index = $count;
            $this->_count = $count + 1;
            //$entries = $this->_entries;
        }

        $entry = &$this->_entries[$index];
        $entry["h"] = $hashCode;
        $entry["n"] = $bucket - 1; // Value in _buckets is 1-based
        $entry["v"] = $value;
        $bucket = $index + 1;
        $this->_version++;
        $location = $index;
        return true;
    }

    protected function resize(?int $newSize = null, bool $forceNewHashCodes = false): void
    {
        if ($newSize === null) {
            $newSize = HashHelpers::ExpandPrime($this->_count);
        }

        assert($this->_entries != null, "_entries should be non-null");
        assert($newSize >= count($this->_entries));
        $count = $this->_count;

        $entries = array_pad($this->_entries,$newSize,["h" => 0, "n" => 0, "v" => null]);



        if ($forceNewHashCodes) {
            for ($i = 0; $i < $count; $i++) {
                $entry = &$entries[$i];
                if ($entry["n"] >= -1) {
                    $entry["h"] = $entry["v"] != null ? $this->_comparer->getHashCodeObject($entry["v"]) : 0;
                }
            }
        }

        $this->_buckets = array_fill(0,$newSize,0);

        for ($i = 0; $i < $count; $i++) {
            $entry = &$entries[$i];
            if ($entry["n"] >= -1) {
                $bucket = &$this->getBucketRef($entry["h"]);
                $entry["n"] = $bucket - 1; // Value in _buckets is 1-based
                $bucket = $i + 1;
            }
        }

        $this->_entries = $entries;

    }

    protected function &getBucketRef(int $hashCode): int
    {
        if ($hashCode < 0) {
            $hashCode = $hashCode & 0x7FFFFFFFFFFFFFFF;
        }
        return $this->_buckets[$hashCode % count($this->_buckets)];
    }

    /**
     * @param self<TValue> $set1
     * @param self<TValue> $set2
     */
    protected static function equalityComparersAreEqual(self $set1, self $set2): bool
    {
        return $set1->_comparer->equals($set2->_comparer);
    }

    /**
     * @param HashSet<TValue> $other
     * @return void
     * @throws InvalidOperationException
     */
    protected function intersectWithHashSetWithSameComparer(self $other): void
    {
        for ($i = 0; $i < $this->_count; $i++) {
            $entry = $this->_entries[$i];
            if ($entry["n"] >= -1) {
                $item = $entry["v"];
                if (!$other->contains($item)) {
                    $this->remove($item);
                }
            }
        }
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     * @throws InvalidOperationException
     */
    protected function intersectWithIterable(iterable $other): void
    {


        $founded = [];

        foreach ($other as $item) {
            $index = $this->findItemIndex($item);
            if ($index >= 0) {
                $founded[$index] = true;
            }
        }

        if (empty($founded)) {
            $this->clear();
            return;
        }

        $originalCount = $this->_count;

        for ($i = 0; $i < $originalCount; $i++) {
            $entry = &$this->_entries[$i];
            if ($entry["n"] >= -1 && !isset($founded[$i])) {
                $this->remove($entry["v"]);
            }
        }

    }

    #endregion utils

    #region methods

    public function trimExcess(): void
    {
        $capacity = $this->_count;
        $newSize = HashHelpers::GetPrime($capacity);
        $oldEntries = $this->_entries;
        $currentCapacity = $oldEntries === null ? 0 : count($oldEntries);
        if ($newSize >= $currentCapacity) {
            return;
        }
        $oldCount = $this->_count;
        $this->_version++;
        $this->initialize($newSize);
        $count = 0;

        for ($i = 0; $i < $oldCount; $i++) {
            $hashCode = $oldEntries[$i]["h"]; // At this point, we know we have entries.
            if ($oldEntries[$i]["n"] >= -1) {
                $entry = &$this->_entries[$count];
                $entry = $oldEntries[$i];
                $bucket =  &$this->getBucketRef($hashCode);
                $entry["n"] = $bucket - 1; // Value in _buckets is 1-based
                $bucket = $count + 1;
                $count++;
            }
        }

        $this->_count = $capacity;
        $this->_freeCount = 0;
    }

    /**
     * @param callable $match
     * @return int
     * @throws InvalidOperationException
     * @noinspection PhpUnused
     */
    public function removeWhere(callable $match): int
    {
        $numRemoved = 0;
        for ($i = 0; $i < $this->_count; $i++) {
            $entry = &$this->_entries[$i];
            if ($entry["n"] >= -1) {

                if ($match($entry["v"])) {

                    if ($this->remove($entry["v"])) {
                        $numRemoved++;
                    }
                }
            }
        }
        return $numRemoved;
    }

    /**
     * @return EqualityComparerInterface
     * @noinspection PhpUnused
     */
    public function getComparer(): EqualityComparerInterface
    {
        return $this->_comparer ?? EqualityComparer::Default();
    }

    /**
     * @noinspection PhpUnused
     * @param int $capacity
     * @return int
     */
    public function ensureCapacity(int $capacity): int
    {
        $currentCapacity = $this->_entries == null ? 0 : count($this->_entries);
        if ($currentCapacity >= $capacity) {
            return $currentCapacity;
        }

        if ($this->_buckets == null) {
            return $this->initialize($capacity);
        }

        $newSize = HashHelpers::GetPrime($capacity);
        $this->resize($newSize);
        return $newSize;
    }

    #endregion methods

    #region SetInterface
    /**
     * Belirtilen dizideki kaç öğenin bir koşulu karşıladığını gösteren bir sayı döndürür.
     *
     * @return int Testi geçen öğe sayısı
     */
    #[\Override]
    public function count(): int
    {
        // remove() silinen slotlari fiziksel olarak geri kazanmaz;
        // _freeCount kadar slot yeniden kullanim icin serbesttir.
        // Gercek dolu ogе sayisi = _count - _freeCount
        return $this->_count - $this->_freeCount;
    }



    /**
     * @param TValue $item
     * @return void
     * @throws InvalidOperationException
     */
    #[\Override]
    public function add(mixed $item): void
    {
        $this->addIfNotPresent($item, $_);
    }

    /**
     * @param iterable<TValue> $items
     * @return void
     * @throws InvalidOperationException
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $item) {
            $this->addIfNotPresent($item, $_);
        }

    }


    /**
     * @param TValue $item
     * @return bool
     * @throws InvalidOperationException
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        return $this->findItemIndex($item) >= 0;
    }

    /**
     * @param TValue $item
     * @return int
     * @throws InvalidOperationException
     */
    protected function findItemIndex(mixed $item): int
    {

        if ($this->_buckets != null) {

            assert($this->_entries != null, "Expected _entries to be initialized");
            $collisionCount = 0;
            $comparer = $this->_comparer;
            assert($comparer !== null);
            $hashCode = $item !== null ? $comparer->getHashCodeObject($item) : 0;
            $i = $this->getBucketRef($hashCode) - 1;
            while ($i >= 0) {
                $entry = &$this->_entries[$i];
                if ($entry["h"] == $hashCode && $comparer->equalsObjects($entry["v"], $item)) {
                    return $i;
                }
                $i = $entry["n"];

                $collisionCount++;
                if ($collisionCount > count($this->_entries)) {
                    // The chain of entries forms a loop, which means a concurrent update has happened.
                    throw new InvalidOperationException('Internal invariant violated: collision chain exceeds entry count (possible structural corruption).');
                }

            }

        }
        return -1;
    }

    /**
     * @param TValue $item
     * @return bool
     * @throws InvalidOperationException
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        if ($this->_buckets != null) {

            assert($this->_entries != null, "entries should be non-null");

            $collisionCount = 0;
            $last = -1;

            $comparer = $this->_comparer;

            $hashCode = $item !== null ? $comparer->getHashCodeObject($item) :
                0;

            $bucket = &$this->getBucketRef($hashCode);
            $i = $bucket - 1; // Value in buckets is 1-based

            while ($i >= 0) {
                $entry = &$this->_entries[$i];

                if ($entry["h"] == $hashCode && $comparer->equalsObjects($entry["v"], $item)) {
                    if ($last < 0) {
                        $bucket = $entry["n"] + 1; // Value in buckets is 1-based
                    } else {
                        $this->_entries[$last]["n"] = $entry["n"];
                    }

                    assert((self::StartOfFreeList - $this->_freeList) < 0, "shouldn't underflow because max hashtable length is MaxPrimeArrayLength = 0x7FEFFFFD(2146435069) _freelist underflow threshold 2147483646");
                    $entry["n"] = self::StartOfFreeList - $this->_freeList;


                    $this->_freeList = $i;
                    $this->_freeCount++;
                    return true;
                }

                $last = $i;
                $i = $entry["n"];

                $collisionCount++;
                if ($collisionCount > count($this->_entries)) {
                    // The chain of entries forms a loop; which means a concurrent update has happened.
                    // Break out of the loop and throw, rather than looping forever.
                    throw new InvalidOperationException('Internal invariant violated: collision chain exceeds entry count (possible structural corruption).');
                }
            }
        }

        return false;
    }


    /**
     * @return EnumerableInterface<TValue>
     * @throws Exception
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this->getIterator());
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (CollectionInterface::toArray).
     *
     * Kume semantigi geregi anahtarlar her zaman dusurulur: HashSet'in
     * iterator'i anahtar olarak hash kodunu uretir (bkz. createIterator) ve
     * bu degerler array icinde anlam tasimaz.
     *
     * @return list<TValue>
     */
    #[\Override]
    public function toArray(): array
    {
        return iterator_to_array($this->getIterator(), false);
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        $count = $this->_count;
        if ($count > 0) {
            assert($this->_buckets != null, "_buckets should be non-null");
            assert($this->_entries != null, "_entries should be non-null");

            $bc = count($this->_buckets);
            $this->_buckets = array_fill(0,$bc,0) ;
            $this->_count = 0;
            $this->_freeList = -1;
            $this->_freeCount = 0;
            $ec = count($this->_entries);
            $this->_entries = array_fill(0,$ec,["h" => 0, "n" => 0, "v" => null])  ;

        }
    }

    /**
     * @param TValue $item
     * @return bool
     * @throws InvalidOperationException
     */
    #[\Override]
    public function addSet(mixed $item): bool
    {
        return $this->addIfNotPresent($item, $_);
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     * @throws InvalidOperationException
     */
    #[\Override]
    public function exceptWith(iterable $other): void
    {
        if ($this->_count == 0) {
            return;
        }

        if ($other === $this) {
            $this->clear();
            return;
        }

        foreach ($other as $item) {
            $this->remove($item);
        }

    }

    /**
     * @param iterable<TValue> $other
     * @return void
     * @throws InvalidOperationException
     */
    #[\Override]
    public function intersectWith(iterable $other): void
    {
        if ($this->_count == 0 || $other === $this) {
            return;
        }

        if (is_array($other) && count($other) == 0) {
            $this->clear();
            return;
        }

        if ($other instanceof Countable) {
            if ($other->count() == 0) {
                $this->clear();
                return;
            }

            if ($other instanceof self && $this->equalityComparersAreEqual($this, $other)) {
                $this->intersectWithHashSetWithSameComparer($other);
                return;
            }
        }

        $this->intersectWithIterable($other);
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     * @throws InvalidOperationException
     */
    #[\Override]
    public function isProperSubsetOf(iterable $other): bool
    {
        if ($other === $this) {
            return false;
        }
        if ($other instanceof Countable) {
            if ($other->count() == 0) {
                return false;
            }
            if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
                if ($this->count() >= $other->count()) {
                    return false;
                }
                return $this->isSubsetOfHashSetWithSameComparer($other);
            }
        }
        list($uniqueCount, $unfoundCount) = $this->checkUniqueAndUnfoundElements($other, returnIfUnfound: false);
        return $uniqueCount == $this->count() && $unfoundCount > 0;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     * @throws InvalidOperationException
     */
    #[\Override]
    public function isProperSupersetOf(iterable $other): bool
    {
        if ($this->count() == 0 || $other === $this) {
            return false;
        }

        if ($other instanceof Countable) {
            if ($other->count() == 0) {
                return true;
            }
            if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
                if ($other->count() >= $this->count()) {
                    return false;
                }
                return $other->isSubsetOfHashSetWithSameComparer($this);
            }

        }

        $rCnt = 0;
        if ($other instanceof EnumerableInterface && $other->tryGetNonEnumeratedCount($rCnt)) {
            if ($rCnt == 0) {
                return true;
            }
        }

        list($uniqueCount, $unfoundCount) = $this->checkUniqueAndUnfoundElements($other, returnIfUnfound: true);
        return $uniqueCount < $this->count() && $unfoundCount == 0;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     * @throws InvalidOperationException
     */
    #[\Override]
    public function isSubsetOf(iterable $other): bool
    {
        if ($this->count() == 0 || $other === $this) {
            return true;
        }
        if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
            if ($this->count() > $other->count()) {
                return false;
            }
            return $this->isSubsetOfHashSetWithSameComparer($other);
        }
        list($uniqueCount, $unfoundCount) = $this->checkUniqueAndUnfoundElements($other, returnIfUnfound: false);
        return $uniqueCount == $this->count() && $unfoundCount >= 0;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     * @throws InvalidOperationException
     */
    #[\Override]
    public function isSupersetOf(iterable $other): bool
    {
        if ($other === $this) {
            return true;
        }
        if ($other instanceof Countable) {
            if ($other->count() == 0) {
                return true;
            }
            if ($other instanceof self
                && self::equalityComparersAreEqual($this, $other)
                && $other->count() > $this->count()) {
                return false;
            }
        }

        foreach ($other as $item) {
            if (!$this->contains($item)) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     * @throws InvalidOperationException
     */
    #[\Override]
    public function overlaps(iterable $other): bool
    {
        if ($this->_count == 0) {
            return false;
        }
        if ($other === $this) {
            return true;
        }

        foreach ($other as $item) {
            if ($this->contains($item)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     * @throws InvalidOperationException
     */
    #[\Override]
    public function setEquals(iterable $other): bool
    {
        if ($other === $this) {
            return true;
        }

        if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
            if ($this->count() != $other->count()) {
                return false;
            }
            return $this->isSubsetOfHashSetWithSameComparer($other);
        } else {
            if ($this->count() == 0 && $other instanceof Countable && $other->count() > 0) {
                return false;
            }
            list($uniqueCount, $unfoundCount) = $this->checkUniqueAndUnfoundElements($other, returnIfUnfound: true);
            return $uniqueCount == $this->count() && $unfoundCount == 0;
        }

    }

    /**
     * @param iterable<TValue> $other
     * @return void
     * @throws InvalidOperationException
     */
    #[\Override]
    public function symmetricExceptWith(iterable $other): void
    {
        if ($this->_count == 0) {
            $this->unionWith($other);
            return;
        }
        if ($other === $this) {
            $this->clear();
            return;
        }

        if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
            $this->symmetricExceptWithUniqueHashSet($other);
        } else {
            $this->symmetricExceptWithIterable($other);
        }

    }

    /**
     * @param iterable<TValue> $other
     * @return void
     * @throws InvalidOperationException
     */
    #[\Override]
    public function unionWith(iterable $other): void
    {
        foreach ($other as $item) {
            $this->addIfNotPresent($item, $_);
        }
    }

    /**
     * @param TValue     $equalValue
     * @param TValue|null $actualValue  Esit kayitli deger; bulunamazsa null (cikti).
     * @return bool
     * @throws InvalidOperationException
     */
    public function tryGetValue(mixed $equalValue, mixed &$actualValue): bool
    {
        if ($this->_buckets != null) {
            $index = $this->findItemIndex($equalValue);
            if ($index >= 0) {
                $actualValue = $this->_entries[$index]["v"];
                return true;
            }
        }

        $actualValue = null;
        return false;
    }

    #endregion SetInterface

    #region IteratorAggregate

    /**
     * Retrieve an external iterator
     * @link https://php.net/manual/en/iteratoraggregate.getiterator.php
     * @return Iterator<int, TValue>
     * @throws Exception on failure.
     */
    #[\Override]
    public function getIterator(): Iterator
    {
        return new HashSetIterator($this);
    }

    #endregion IteratorAggregate

    #region Serializable

    /**
     * String representation of object.
     * @link https://php.net/manual/en/serializable.serialize.php
     * @return string|null The string representation of the object or null
     * @throws Exception Returning other type than string or null
     */
    #[\Override]
    public function serialize()
    {
        return serialize($this->__serialize());
    }

    /**
     * Constructs the object.
     * @link https://php.net/manual/en/serializable.unserialize.php
     * @param string $data The string representation of the object.
     * @return void
     */
    #[\Override]
    public function unserialize(string $data)
    {
        $this->__unserialize(unserialize($data));
    }

    /**
     * Returns array containing all the necessary state of the object.
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __serialize(): array
    {
        $data = [];
        foreach ($this as $itm){
            $data[] = $itm;
        }

        return [
            'c' => $this->_count,
            'cmp' => $this->_comparer !== null ? get_class($this->_comparer) : null,
            'd' => $data
        ];
    }

    /**
     * Restores the object state from the given data array.
     * @param array<string, mixed> $data
     * @throws InvalidOperationException
     * @link https://wiki.php.net/rfc/custom_object_serialization
     * @since 7.4
     */
    public function __unserialize(array $data): void
    {
        $cmp = $data["cmp"];
        $this->_comparer = $cmp != null ? new $cmp : EqualityComparer::Default();
        $c = $data["c"] ?? 0;
        $this->initialize($c);
        foreach ($data['d'] as $item){
            $this->addIfNotPresent($item,$_);
        }
    }

    #endregion Serializable

    #region JsonSerializable

    /**
     * Specify data which should be serialized to JSON
     * @link https://php.net/manual/en/jsonserializable.jsonserialize.php
     * @return mixed data which can be serialized by <b>json_encode</b>,
     * which is a value of any type other than a resource.
     * @since 5.4
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        $data = [];
        foreach ($this as $item){
            $data[] = $item;
        }
        return $data;
    }

    #endregion JsonSerializable

}