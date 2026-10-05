<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\SecondIteratorInterface;
use Iterator;
use OuterIterator;
use Traversable;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class JoinIterator implements OuterIterator, SecondIteratorInterface
{

    #region fields

    /** @var Iterator<TKey, mixed> */
    protected Iterator $outer;

    /** @var Iterator<TKey, mixed> */
    protected Iterator $inner;

    /** @var callable */
    protected $outerKeySelector;

    /** @var callable */
    protected $innerKeySelector;

    /** @var callable */
    protected $resultSelector;

    /** @var EqualityComparerInterface|null  */
    protected EqualityComparerInterface|null $comparer;

    /** @var Iterator|null  */
    protected ?Iterator $tempIterator = null;

    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, mixed> $outer
     * @param Iterator<TKey, mixed> $inner
     * @param callable $outerKeySelector
     * @param callable $innerKeySelector
     * @param callable $resultSelector
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|null $comparer
     */
    public function __construct(Iterator $outer, Iterator $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, EqualityComparerInterface|null $comparer)
    {
        $this->outer = $outer;
        $this->inner = $inner;
        $this->outerKeySelector = $outerKeySelector;
        $this->innerKeySelector = $innerKeySelector;
        $this->resultSelector = $resultSelector;
        $this->comparer = $comparer;
    }

    #endregion ctor

    #region utils

    public function createTempIterator(): Iterator{
        $lookup = Lookup::CreateForJoin($this->inner, $this->innerKeySelector, $this->comparer);
        $resultSelector = $this->resultSelector;
        $outerKeySelector = $this->outerKeySelector;
        foreach ($this->outer as $oKey => $oItem){
            $g = $lookup->getGrouping($outerKeySelector($oItem,$oKey,$this->outer),false);
            if($g !== null){
                foreach ($g as $elem){
                    yield $resultSelector($oItem,$elem);
                }
            }
        }
    }

    #endregion utils

    #region Methods

    /**
     * @return Iterator<TKey, mixed>
     */
    public function getInner(): Traversable{
        return $this->inner;
    }

    /**
     * @return Iterator<TKey, mixed>
     */
    public function getOuter(): Traversable{
        return $this->outer;
    }

    #endregion Methods

    #region Iterator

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

    #endregion Iterator

    #region OuterIterator

    /**
     * Returns the inner iterator for the current entry.
     * @link https://php.net/manual/en/outeriterator.getinneriterator.php
     * @return Iterator|null The inner iterator for the current entry.
     */
    #[\Override]
    public function getInnerIterator(): ?Iterator
    {
        return $this->outer;
    }

    #endregion OuterIterator

    #region SecondIteratorInterface

    #[\Override]
    public function getSecondIterator(): ?Iterator
    {
        return $this->inner;
    }

    #endregion SecondIteratorInterface

}