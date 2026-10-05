<?php

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\Stack;
use Iterator;

/**
 * @template TValue
 * @implements Iterator<int, TValue>
 */
class StackIterator implements Iterator, Countable
{
    #region fields

    /** @var Stack<TValue> */
    protected Stack $stack;

    protected ?Iterator $tempIterator = null;

    #endregion fields

    #region ctor

    /**
     * @param Stack<TValue> $stack
     */
    public function __construct(Stack $stack)
    {
        $this->stack = $stack;
    }

    #endregion ctor

    #region methods

    /**
     * @return Stack<TValue>
     */
    public function getStack(): Stack
    {
        return $this->stack;
    }

    #endregion methods

    #region Iterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return TValue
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
     * @return int
     */
    #[\Override]
    public function key(): int
    {
        return (int) $this->tempIterator?->key();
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
        return (bool)$this->tempIterator?->valid();
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->tempIterator = $this->stack->createIterator();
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
        return $this->stack->count();
    }

    #endregion Countable

}