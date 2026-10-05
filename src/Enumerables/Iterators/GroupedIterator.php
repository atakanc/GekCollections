<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, mixed>
 *
 * Not: Her eleman bir `Grouping` nesnesi; deger tipi runtime'da belirlenir.
 */
class GroupedIterator implements OuterIterator
{
    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $source;

    /**
     * @var callable
     */
    protected $keySelector;

    /**
     * @var callable
     */
    protected $elementSelector;

    /**
     * @var EqualityComparerInterface|null
     */
    protected EqualityComparerInterface|null $comparer = null;

    /** @var callable|null */
    protected $resultSelector;

    /** @var Iterator|null  */
    protected ?Iterator $tempIterator = null;

    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $source
     * @param callable $keySelector
     * @param callable $elementSelector
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|null $comparer
     * @param callable|null $resultSelector
     */
    public function __construct(Iterator $source, callable $keySelector, callable $elementSelector, EqualityComparerInterface|null $comparer = null, ?callable $resultSelector = null)
    {
        $this->source = $source;
        $this->keySelector = $keySelector;
        $this->elementSelector = $elementSelector;
        $this->comparer = $comparer;
        $this->resultSelector = $resultSelector;
    }

    #endregion ctor

    #region utils

    protected function createTempIterator(): Iterator{
        $lookup = Lookup::Create($this->source,$this->keySelector,$this->elementSelector,$this->comparer);
        if($this->resultSelector === null){
            $fn = function (Lookup $l){
              foreach ($l as $itm){
                  yield $itm->getKey() => $itm;
              }
            };
            return $fn($lookup);
        }
        return $lookup->applyResultSelector($this->resultSelector);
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
     * @return Iterator|null The inner iterator for the current entry.
     */
    #[\Override]
    public function getInnerIterator(): ?Iterator
    {
        return $this->source;
    }
    #endregion OuterIterator

}