<?php

namespace Gek\Collections\Enumerables\Iterators;

use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class SkipWhileIterator implements OuterIterator
{
    #region fields

    /** @var Iterator<TKey, TValue> */
    protected \Iterator $iterator;

    /** @var callable */
    protected $whereFn;

    protected bool $check = false;

    #endregion fields

    #region ctor

    /**
     * @param \Iterator<TKey, TValue> $iterator
     * @param callable $whereFn
     */
    public function __construct(\Iterator $iterator, callable $whereFn)
    {
        $this->iterator = $iterator;
        $this->whereFn = $whereFn;
    }

    #endregion ctor


    #region OuterIterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return mixed Can return any type.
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
     * @return mixed|null TKey on success, or null on failure.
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
        if ($this->check) {
            $whereFn = $this->whereFn;
            while ($this->check && $this->iterator->valid()) {
                if($whereFn($this->iterator->key(),$this->iterator->valid(),$this->iterator)){
                    $this->iterator->next();
                }else{
                    $this->check = false;
                }

            }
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
        $this->check = true;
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