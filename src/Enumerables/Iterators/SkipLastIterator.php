<?php

namespace Gek\Collections\Enumerables\Iterators;

use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class SkipLastIterator implements OuterIterator
{
    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    protected int $count;

    protected ?Iterator $tempIterator = null;

    protected int $limitCount = 0;

    protected int $index = 0;

    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $iterator
     * @param int $count
     */
    public function __construct(Iterator $iterator, int $count)
    {
        $this->iterator = $iterator;
        $this->count = $count;
    }

    #endregion ctor

    #region methods

    /**
     * @return int
     */
    public function getSkipCount():int{
        return $this->count;
    }

    #endregion methods

    #region OuterIterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return mixed Can return any type.
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->tempIterator->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->tempIterator->next();
        $this->index++;
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->tempIterator->key();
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
        return $this->tempIterator->valid() && $this->index < $this->limitCount;
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->tempIterator = null;
        $this->limitCount = 0;
        $this->index = 0;
        $this->iterator->rewind();
        if($this->iterator instanceof \Countable){
            $this->tempIterator = $this->iterator;
            $this->limitCount = $this->iterator->count() - $this->count;
        }else{
            $this->tempIterator = new KvpArrayIterator();
            while ($this->iterator->valid()){
                $this->tempIterator->addKeyValue($this->iterator->key(),$this->iterator->current());
                $this->iterator->next();
            }
            $this->limitCount = $this->tempIterator->count() - $this->count;
        }

    }

    /**
     * Returns the inner iterator for the current entry.
     * @link https://php.net/manual/en/outeriterator.getinneriterator.php
     * @return Iterator|null The inner iterator for the current entry.
     */
    #[\Override]
    public function getInnerIterator(): ?Iterator
    {
        return $this->iterator;
    }

    #endregion OuterIterator

}