<?php

namespace Gek\Collections\Enumerables\Iterators;

use OuterIterator;
use Iterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class DefaultIfEmptyIterator implements OuterIterator
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    /**
     * @var mixed
     */
    protected mixed $defaultValue;

    /**
     * @var mixed|null
     */
    protected mixed $defaultKey = null;

    /**
     * @var int|null
     */
    protected ?int $defIndex = null;



    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $iterator
     * @param TValue $defaultValue
     * @param TKey|null $defaultKey
     */
    public function __construct(Iterator $iterator, mixed $defaultValue, mixed $defaultKey = null)
    {
        $this->iterator = $iterator;
        $this->defaultValue = $defaultValue;
        $this->defaultKey = $defaultKey ?? 0;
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
        if($this->defIndex !== null){
            return $this->defaultValue;
        }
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
        if($this->defIndex !== null){
             $this->defIndex++;
        }else{
            $this->iterator->next();
        }

    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): mixed
    {
        if($this->defIndex !== null){
            return $this->defaultKey ?? $this->defIndex;
        }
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
        if($this->defIndex !== null){
            return $this->defIndex === 0;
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
        $this->defIndex = null;
        if(!$this->iterator->valid()){
            $this->defIndex = 0;
        }
    }

    /**
     * Returns the inner iterator for the current entry.
     * @link https://php.net/manual/en/outeriterator.getinneriterator.php
     * @return \Iterator|null The inner iterator for the current entry.
     */
    #[\Override]
    public function getInnerIterator(): ?\Iterator
    {
        return $this->iterator;
    }

    #endregion OuterIterator

}