<?php

namespace Gek\Collections\Enumerables\Iterators;

use Closure;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class SelectIterator implements OuterIterator
{

    #region field

    /** @var Iterator<TKey, mixed> */
    protected Iterator $iterator;

    /**
     * @var callable
     */
    protected  $selectFn;

    /** @var callable|null  */
    protected $keySelectorFn = null;

    #endregion field

    #region ctor

    /**
     * SelectIterator constructor.
     * @param Iterator<TKey, mixed> $iterator
     * @param callable $selectFn
     * @param callable|null $keySelectorFn
     */
    public function __construct(Iterator $iterator, callable $selectFn, ?callable $keySelectorFn = null)
    {
        $this->iterator = $iterator;
        $this->selectFn = $selectFn;
        $this->keySelectorFn = $keySelectorFn;
    }

    #endregion ctor

    #region OuterIterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return mixed Can return any type.
     * @since 5.0.0
     */
    #[\Override]
    public function current():mixed
    {
        $selectFn = $this->selectFn;
        return $selectFn(
            $this->iterator->current(),
            $this->iterator->key(),
            $this->iterator
        );
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     * @since 5.0.0
     */
    #[\Override]
    public function next():void
    {
        $this->iterator->next();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed scalar on success, or null on failure.
     * @since 5.0.0
     */
    #[\Override]
    public function key():mixed
    {
        if($this->keySelectorFn === null){
            return $this->iterator->key();
        }
        $keySelectorFn = $this->keySelectorFn;
        return $keySelectorFn(
            $this->iterator->current(),
            $this->iterator->key(),
            $this->iterator
        );

    }

    /**
     * Checks if current position is valid
     * @link https://php.net/manual/en/iterator.valid.php
     * @return bool The return value will be casted to boolean and then evaluated.
     * Returns true on success or false on failure.
     * @since 5.0.0
     */
    #[\Override]
    public function valid():bool
    {
        return $this->iterator->valid();
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     * @since 5.0.0
     */
    #[\Override]
    public function rewind():void
    {
        $this->iterator->rewind();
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