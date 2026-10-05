<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\SecondIteratorInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\HashSet;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class IntersectByIterator implements OuterIterator, SecondIteratorInterface
{
    #region field

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    /** @var Iterator<TKey, TValue> */
    protected Iterator $secondIterator;

    /** @var HashSet<mixed> */
    protected HashSet $hashSet;


    /** @var callable */
    protected $keySelector;

    #endregion field

    #region ctor
    /**
     * IntersectIterator constructor.
     * @param Iterator<TKey, TValue> $iterator
     * @param Iterator<TKey, TValue> $second
     * @param EqualityComparerInterface|null $comparer
     */
    public function __construct(Iterator $iterator, Iterator $second, callable $keySelector, ?EqualityComparerInterface $comparer = null)
    {
        $this->iterator = $iterator;
        $this->secondIterator = $second;
        $this->keySelector = $keySelector;
        if($iterator instanceof \Countable){
            $this->hashSet = new HashSet(capacity: $iterator->count(),comparer: $comparer);
        }else{
            $this->hashSet = new HashSet(comparer: $comparer);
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

        $keySelector = $this->keySelector;
        while ($this->iterator->valid()){
            if($this->hashSet->contains($keySelector($this->iterator->current(),$this->iterator->key(),$this->iterator))){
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

        foreach ($this->secondIterator as $item){
            $this->hashSet->addSet($item);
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
        return $this->secondIterator;
    }

    #endregion SecondIteratorInterface

}