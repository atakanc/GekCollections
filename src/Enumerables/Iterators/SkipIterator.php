<?php

namespace Gek\Collections\Enumerables\Iterators;

use Iterator;
use OuterIterator;

/**
 * Bastan N oge atlayan tembel sarici (Enumerable::skip motoru).
 *
 * @template TKey of array-key
 * @template TValue
 *
 * @implements OuterIterator<TKey, TValue>
 */
class SkipIterator implements OuterIterator
{
    #region fields

    /**
     * @var Iterator<TKey, TValue>
     */
    protected Iterator $iterator;

    /**
     * @var int
     */
    protected int $count;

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
     * @return TValue
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->iterator->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->iterator->next();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return TKey|null
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->iterator->key();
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
        while ($this->index < $this->count && $this->iterator->valid()){
            $this->iterator->next();
            $this->index++;
        }
        return $this->iterator->valid();
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->iterator->rewind();
        $this->index = 0;
    }

    /**
     * Returns the inner iterator for the current entry.
     * @link https://php.net/manual/en/outeriterator.getinneriterator.php
     * @return Iterator<TKey, TValue>|null The inner iterator for the current entry.
     */
    #[\Override]
    public function getInnerIterator(): ?Iterator
    {
        return $this->iterator;
    }

    #endregion OuterIterator

}