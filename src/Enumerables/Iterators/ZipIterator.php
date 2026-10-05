<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\SecondIteratorInterface;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class ZipIterator implements OuterIterator, SecondIteratorInterface
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    /** @var Iterator<TKey, TValue> */
    protected Iterator $second;

    /** @var Iterator<TKey, TValue>|null */
    protected ?Iterator $third = null;

    /** @var callable|null  */
    protected $resultSelector = null;

    protected ?Iterator $zipIterator = null;

    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $iterator
     * @param Iterator<TKey, TValue> $second
     * @param Iterator<TKey, TValue>|null $third
     * @param callable|null $resultSelector
     */
    public function __construct(Iterator $iterator, Iterator $second, ?Iterator $third, ?callable $resultSelector)
    {
        $this->iterator = $iterator;
        $this->second = $second;
        $this->third = $third;
        $this->resultSelector = $resultSelector;
    }

    #endregion ctor

    #region utils

    protected function twoIterator():Iterator{
        $this->iterator->rewind();
        $this->second->rewind();
        $index = 0;
        while ($this->iterator->valid() && $this->second->valid()){
            yield $index => [$this->iterator->current(),$this->second->current()];
            $this->iterator->next();
            $this->second->next();
            $index++;
        }
    }

    protected function twoWithResultIterator():Iterator{
        $resultSelector = $this->resultSelector;
        $this->iterator->rewind();
        $this->second->rewind();
        $index = 0;
        while ($this->iterator->valid() && $this->second->valid()){
            yield $index => $resultSelector($this->iterator->current(),$this->second->current());
            $this->iterator->next();
            $this->second->next();
            $index++;
        }
    }

    protected function threeIterator():Iterator{
        $this->iterator->rewind();
        $this->second->rewind();
        $this->third->rewind();
        $index = 0;
        while ($this->iterator->valid() && $this->second->valid() && $this->third->valid() ){
            yield $index => [$this->iterator->current(),$this->second->current(),$this->third->current()];
            $this->iterator->next();
            $this->second->next();
            $this->third->next();
            $index++;
        }
    }

    protected function threeWithResultIterator():Iterator{
        $resultSelector = $this->resultSelector;
        $this->iterator->rewind();
        $this->second->rewind();
        $this->third->rewind();
        $index = 0;
        while ($this->iterator->valid() && $this->second->valid() && $this->third->valid() ){
            yield $index => $resultSelector($this->iterator->current(),$this->second->current(), $this->third->current());
            $this->iterator->next();
            $this->second->next();
            $this->third->next();
            $index++;
        }
    }

    protected function createZipIterator():Iterator{
        if($this->third !== null){
            return $this->resultSelector !== null ?
                $this->threeWithResultIterator():
                $this->threeIterator();
        }
        return $this->resultSelector !== null ?
            $this->twoWithResultIterator():
            $this->twoIterator();
    }

    #endregion utils

    #region methods

    public function getThirdIterator(): ?Iterator
    {
        return $this->third;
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
        return $this->zipIterator->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->zipIterator->next();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return int|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): ?int
    {
        return $this->zipIterator->key();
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
        return $this->zipIterator->valid();
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->zipIterator = $this->createZipIterator();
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

    #region SecondIteratorInterface

    #[\Override]
    public function getSecondIterator(): ?Iterator
    {
        return $this->second;
    }

    #endregion SecondIteratorInterface

}