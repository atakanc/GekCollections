<?php

namespace Gek\Collections\Enumerables\Iterators;

use Countable;
use Gek\Collections\Comparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\SecondIteratorInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\HashSet;
use Gek\Collections\Exceptions\InvalidOperationException;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class ExceptByIterator implements OuterIterator, SecondIteratorInterface
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    /** @var Iterator<TKey, TValue> */
    protected  Iterator $exceptedIterator;

    /** @var HashSet<mixed> */
    protected HashSet $hashSet;

    /**
     * @var callable
     */
    protected $selectorFn;

    #endregion fields

    #region ctor

    /**
     * ExceptIterator constructor.
     * @param Iterator<TKey, TValue> $iterator
     * @param Iterator<TKey, TValue> $exceptedIterator
     * @param callable $selectorFn
     * @param EqualityComparerInterface|null $equalityComparer
     * @throws InvalidOperationException
     */
    public function __construct(Iterator $iterator, Iterator $exceptedIterator, callable $selectorFn, EqualityComparerInterface|null $equalityComparer = null)
    {
        $this->selectorFn = $selectorFn;
        $this->iterator = $iterator;
        $this->exceptedIterator = $exceptedIterator;
        if($iterator instanceof Countable){
            $this->hashSet = new HashSet(capacity: $iterator->count(),comparer: $equalityComparer);
        }else{
            $this->hashSet = new HashSet(comparer: $equalityComparer);
        }
    }

    #endregion ctor

    #region Iterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return mixed Can return any type.
     * @since 5.0.0
     */
    #[\Override]
    public function current():mixed
    {
        return  $this->iterator->current();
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
        return $this->iterator->key();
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
        $selectorFn = $this->selectorFn;
        while ($this->iterator->valid()){
            if($this->hashSet->addSet($selectorFn($this->iterator->current(),$this->iterator->key(),$this))){
                return true;
            }
            $this->iterator->next();
        }
        return false;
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
        $this->exceptedIterator->rewind();
        $this->hashSet->clear();
        $selectorFn = $this->selectorFn;
        foreach ($this->exceptedIterator as $k => $itm){
            $this->hashSet->addSet($selectorFn($itm,$k,$this));
        }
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
        return $this->iterator;
    }

    #endregion OuterIterator

    #region SecondIteratorInterface

    #[\Override]
    public function getSecondIterator(): ?Iterator
    {
        return $this->exceptedIterator;
    }

    #endregion SecondIteratorInterface

}