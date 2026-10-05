<?php

namespace Gek\Collections\Enumerables\Iterators;

use Countable;
use Gek\Collections\Comparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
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
class DistinctByIterator implements OuterIterator
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    /** @var HashSet<mixed> */
    protected HashSet $hashSet;




    /**
     * @var callable
     */
    protected $selectorFn;

    #endregion fields

    #region ctor

    /**
     * DistinctByIterator constructor.
     * @param Iterator<TKey, TValue> $iterator
     * @param callable $selectorFn
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|null $equalityComparer
     * @throws InvalidOperationException
     */
    public function __construct(Iterator $iterator, callable $selectorFn , EqualityComparerInterface|null $equalityComparer = null)
    {
        $this->iterator = $iterator;
        $this->selectorFn = $selectorFn;
        if($iterator instanceof Countable){
            $this->hashSet = new HashSet(capacity: $iterator->count(),comparer: $equalityComparer);
        }else{
            $this->hashSet = new HashSet(comparer: $equalityComparer);
        }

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
        return $this->iterator->current();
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
        $selFn = $this->selectorFn;
        while ($this->iterator->valid()){
            if($this->hashSet->addSet($selFn($this->iterator->current(),$this->iterator->key(),$this->iterator))){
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
        $this->hashSet->clear();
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