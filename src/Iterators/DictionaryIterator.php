<?php

namespace Gek\Collections\Iterators;

use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\Exceptions\InvalidOperationException;
use Iterator;

/**
 * @template TKey
 * @template TValue
 * @implements Iterator<array-key, mixed>
 *
 * Not: Deger tipi runtime moduna bagli (Normal→TValue, OnlyKeys→TKey,
 * OnlyValues→TValue). Statik olarak `mixed` en dogru annotation.
 */
class DictionaryIterator implements Iterator
{
    public const Normal = 1;

    public const OnlyKeys = 2;

    public const OnlyValues = 3;

    #region fields

    /** @var Dictionary<TKey, TValue> */
    protected Dictionary $_dictionary;

    protected ?Iterator $tempIterator = null;

    protected int $_getObjectRetType;



    #endregion fields

    #region ctor

    /**
     * @param Dictionary<TKey, TValue> $dictionary
     * @param int $getObjRetType
     */
    public function __construct(Dictionary $dictionary, int $getObjRetType = self::Normal)
    {
        $this->_dictionary = $dictionary;
        $this->_getObjectRetType = $getObjRetType;
    }

    #endregion ctor

    #region Iterator


    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return TKey|TValue
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->tempIterator?->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
         $this->tempIterator?->next();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return TKey|TValue
     */
    #[\Override]
    public function key(): mixed
    {
       return $this->tempIterator?->key();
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
        return (bool) $this->tempIterator?->valid();
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->tempIterator = $this->createTempIterator();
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
    public function count(): int
    {
        return $this->_dictionary->count();
    }

    #endregion Countable

    #region utils

    protected function createTempIterator():Iterator{
        $index = 0;
        while ($index < $this->_dictionary->_count){
            $entry = &$this->_dictionary->_entries[$index];
            if($entry["n"] >= -1){
                if($this->_getObjectRetType == self::Normal){
                    yield $entry["k"] => $entry["v"];
                }elseif ($this->_getObjectRetType == self::OnlyKeys){
                    yield $index => $entry["k"];
                }else{
                    yield $index => $entry["v"];
                }

            }
            $index++;

        }
    }

    #endregion utils

}