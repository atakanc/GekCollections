<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use ArrayAccess;
use Countable;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\GroupingInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Exceptions\NotSupportedException;
use IteratorAggregate;
use Traversable;

/**
 * A single group produced by `groupBy`. Read-only after construction (the
 * Lookup only adds during construction); the snapshot/live-iteration
 * discussion is therefore meaningless here.
 *
 * @template TKey
 * @template TValue
 * @implements GroupingInterface<TKey, TValue>
 * @implements AsEnumerableInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 * @implements ArrayAccess<int, TValue>
 */
final class Grouping implements GroupingInterface, AsEnumerableInterface, Countable, IteratorAggregate, ArrayAccess
{
    #region fields

    protected mixed $key = null;
    protected int $hashCode = 0;

    /** @var list<TValue> */
    protected array $elements  = [];
    /** @var Grouping<TKey, TValue>|null */
    protected ?Grouping $hashNext = null;

    /** @var Grouping<TKey, TValue>|null */
    protected ?Grouping $next = null;

    #endregion fields

    #region methods

    public function add(mixed $element):void{
        $this->elements[] = $element;
    }

    /** @return Grouping<TKey, TValue>|null */
    public function getNext(): ?Grouping { return $this->next; }
    /** @param Grouping<TKey, TValue>|null $next */
    public function setNext(?Grouping $next): void { $this->next = $next; }
    public function getHashCode(): int { return $this->hashCode; }
    public function setHashCode(int $hashCode): void { $this->hashCode = $hashCode; }
    /** @return Grouping<TKey, TValue>|null */
    public function getHashNext(): ?Grouping { return $this->hashNext; }
    /** @param Grouping<TKey, TValue>|null $hashNext */
    public function setHashNext(?Grouping $hashNext): void { $this->hashNext = $hashNext; }
    public function setKey(mixed $key): void { $this->key = $key; }

    #endregion methods

    #region GroupingInterface
    #[\Override]
    public function getKey(): mixed
    {
        return $this->key;
    }

    #endregion GroupingInterface

    #region AsEnumerableInterface

    /**
     * @return \Gek\Collections\Enumerables\Contracts\EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        /*
         * Zincir karsilastirici TASIMAZ.
         * Ozel esitlik/siralama gereken operasyon bunu per-call parametre ile alir;
         * koleksiyonun kendi karsilastiricisi gerekiyorsa acikca gecirilir:
         *   $set->asEnumerable()->distinct($set->getComparer())
         */
        return new Enumerable($this);
    }

    #endregion AsEnumerableInterface

    #region IteratorAggregate

    /**
     * Yields the group's elements in access order, UNKEYED (PHP 0,1,2...).
     *
     * The generator body lives inside the collection; every consumption
     * produces a fresh producer (IteratorAggregate instead of Iterator). The
     * group key does NOT travel in the stream; use getKey() when needed.
     * This is deliberately the same as Lookup's getIterator pattern.
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        yield from $this->elements;
    }

    #endregion IteratorAggregate

    #region overrides

    /**
     * Counts the number of elements in the sequence that satisfy a condition.
     *
     * @param callable|null $fn A function to test each element for a condition.
     * @return int The number of elements that pass the test
     */
    #[\Override]
    public function count(?callable $fn = null): int
    {
        if($fn === null){
            return count($this->elements);
        }
        return $this->asEnumerable()->count($fn);
    }

    /**
     * Determines whether any element of a sequence satisfies a condition.
     *
     * @param callable|null $fn A function to test each element for a condition.
     * @return bool true if the source sequence is not empty and at least one
     *         element passes the test; otherwise, false.
     */
    public function any(?callable $fn = null): bool
    {
        if($fn === null){
            return !empty($this->elements);
        }
        return $this->asEnumerable()->any($fn);
    }




    public function first(?callable $whereFn = null): mixed
    {
        if ($whereFn === null && !empty($this->elements)) {
            return $this->elements[0];
        }
        return $this->asEnumerable()->first($whereFn);
    }

    public function firstOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed
    {
        if ($whereFn === null) {
            if (!empty($this->elements)) {
                return $this->elements[0];
            }
            return $defaultValue;
        }
        return $this->asEnumerable()->firstOrDefault($defaultValue, $whereFn);
    }


    public function last(?callable $whereFn = null): mixed
    {
        if ($whereFn === null && !empty($this->elements)) {
            return $this->elements[count($this->elements) - 1];
        }
        return $this->asEnumerable()->last($whereFn);
    }

    public function lastOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed
    {
        if ($whereFn === null) {
            if (!empty($this->elements)) {
                return $this->elements[count($this->elements) - 1];
            }
            return $defaultValue;
        }
        return $this->asEnumerable()->lastOrDefault($defaultValue, $whereFn);
    }


    /**
     * Tries to determine the number of elements in a sequence without forcing
     * an enumeration.
     *
     * @param int $count When this method returns, contains the number of
     *        elements in the source, or 0 if the count cannot be determined
     *        without enumeration.
     * @return bool true if the source count can be determined without
     *         enumeration; otherwise, false.
     */
    public function tryGetNonEnumeratedCount(int &$count): bool
    {
        $count = count($this->elements);
        return true;
    }



    #endregion overrides

    #region ArrayAccess


    /**
     * Does the given index exist in the group?
     *
     * Type tightening (copy pattern): only INT and [0, count) are valid. The
     * type check is MANDATORY: because `null < 2` is true in PHP, without
     * the guard isset($g[null]) would wrongly return true (old probes E5/E6/E7:
     * null/'0'/0.5 offsets used to produce true).
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return is_int($offset) && $offset < count($this->elements) && $offset >= 0;
    }

    /**
     * Gets the value at the given index.
     *
     * Type tightening: any non-int offset is out of range (previously '0'
     * passed the loose comparison and reached elements['0']; now it throws
     * a consistent ArgumentOutOfRangeException instead).
     *
     * @param mixed $offset int index
     * @return mixed
     *
     * @throws ArgumentOutOfRangeException for any offset that is not an int
     *         or is outside the [0, count) range.
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        if(!is_int($offset) || $offset < 0 || $offset >= count($this->elements)){
            throw new ArgumentOutOfRangeException('Offset was out of range.', argumentName: 'offset');
        }
        return $this->elements[$offset];
    }

    /**
     * Offset to set
     * @link https://php.net/manual/en/arrayaccess.offsetset.php
     * @param int $offset
     * The offset to assign the value.
     * @param mixed $value
     * The value to set.
     * @return void
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new NotSupportedException('This collection does not support modification.');
    }

    /**
     * Offset to unset
     * @link https://php.net/manual/en/arrayaccess.offsetunset.php
     * @param int $offset
     * The offset to unset.
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        throw new NotSupportedException('This collection does not support removing elements.');
    }

    #endregion ArrayAccess

}
