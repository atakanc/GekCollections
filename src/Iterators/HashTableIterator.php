<?php

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\HashTable;
use Gek\Collections\Exceptions\InvalidOperationException;
use Iterator;

/**
 * .NET `Hashtable` non-generic oldugu icin (F.5b) bu iterator da generic
 * degil; tum akislar mixed.
 *
 * @implements Iterator<mixed, mixed>
 */
class HashTableIterator implements Iterator, Countable
{
    public const Normal = 1;

    public const OnlyKeys = 2;

    public const OnlyValues = 3;

    #region fields

    /** @var HashTable<mixed, mixed> */
    protected HashTable $_hashtable;

    protected int $_bucket;

    protected bool $_current = false;

    protected int $_getObjectRetType;
    protected mixed $_currentKey = null;
    protected mixed $_currentValue = null;

    protected int $_index = 0;

    #endregion fields

    #region ctor

    /**
     * @param HashTable<mixed, mixed> $hashtable
     * @param int $getObjRetType
     */
    public function __construct(HashTable $hashtable, int $getObjRetType = self::Normal)
    {
        $this->_hashtable = $hashtable;
        $this->_getObjectRetType = $getObjRetType;
        $this->_bucket = count($hashtable->getBuckets());
    }

    #endregion ctor

    #region Iterator


    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return mixed
     */
    #[\Override]
    public function current(): mixed
    {
        if(!$this->_current){
            throw new InvalidOperationException('There is no current entry.');
        }
        if($this->_getObjectRetType == self::OnlyKeys){
            return $this->_currentKey;
        }
        return $this->_currentValue;
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        while ($this->_bucket > 0)
        {
            $this->_bucket--;
            $keyv = $this->_hashtable->getBuckets()[$this->_bucket]["k"];
            if ($keyv !== null)
            {
                $this->_currentKey = $keyv;
                $this->_currentValue = $this->_hashtable->getBuckets()[$this->_bucket]["v"];
                $this->_current = true;
                $this->_index++;
                return;
            }
        }
        $this->_current = false;
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed
     */
    #[\Override]
    public function key(): mixed
    {
        if(!$this->_current){
            throw new InvalidOperationException('There is no current entry.');
        }
        if($this->_getObjectRetType !== self::Normal){
            return $this->_index;
        }
        return $this->_currentKey;
    }

    /**
     * Checks if current position is valid
     * @link https://php.net/manual/en/iterator.valid.php
     * @return bool The return value will be casted to boolean and then evaluated.
     * Returns true on success or false on failure.
     */
    #[\Override]
    public function valid(): bool
    {
        return $this->_current;
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->_index = 0;
        $this->_bucket = count($this->_hashtable->getBuckets());
        $this->_current = false;
        $this->_currentKey = null;
        $this->_currentValue = null;
        while ($this->_bucket > 0)
        {
            $this->_bucket--;
            $keyv = $this->_hashtable->getBuckets()[$this->_bucket]["k"];
            if ($keyv !== null)
            {
                $this->_currentKey = $keyv;
                $this->_currentValue = $this->_hashtable->getBuckets()[$this->_bucket]["v"];
                $this->_current = true;
                return;
            }
        }
    }

    #endregion Iterator

    #region Countable

    /**
     * Count elements of an object
     * @link https://php.net/manual/en/countable.count.php
     * @return int<0,max> The custom count as an integer.
     * <p>
     * The return value is cast to an integer.
     * </p>
     */
    #[\Override]
    public function count(): int
    {
        return $this->_hashtable->count();
    }

    #endregion Countable

}