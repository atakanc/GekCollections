<?php

namespace Gek\Collections\Enumerables\Iterators;

use Iterator;
use OuterIterator;
use Traversable;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class SelectManyIterator implements OuterIterator
{
    #region fields

    /** @var Iterator<TKey, mixed> */
    protected Iterator $iterator;

    /** @var callable */
    protected $collectionSelector;

    protected Iterator|null $tempIterator = null;



    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, mixed> $iterator
     * @param callable $collectionSelector
     */
    public function __construct(Iterator $iterator, callable $collectionSelector)
    {
        $this->iterator = $iterator;
        $this->collectionSelector = $collectionSelector;
    }

    #endregion ctor

    #region utils
    /**
     * @return \Generator<int, TValue, mixed, void>
     */
    protected function createTempIterator(){
        $collectionSelector = $this->collectionSelector;
        foreach ($this->iterator as $k => $v){
            foreach ($collectionSelector($v,$k,$this->iterator) as $item){
                yield $item;
            }
        }
    }
    #endregion utils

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
        return $this->tempIterator->valid();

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
        $this->tempIterator = $this->createTempIterator();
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