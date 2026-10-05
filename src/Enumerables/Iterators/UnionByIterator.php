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
class UnionByIterator  implements OuterIterator, SecondIteratorInterface
{

    #region field

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    /** @var Iterator<TKey, TValue> */
    protected Iterator $second;



    /** @var HashSet<mixed> */
    protected HashSet $hashSet;

    protected ?Iterator $tempIterator = null;

    /** @var callable */
    protected $keySelector;

    #endregion field

    #region ctor
    /**
     * UnionIterator constructor.
     * @param Iterator<TKey, TValue> $iterator
     * @param Iterator<TKey, TValue> $second
     * @param callable $keySelector
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|EqualityComparer|null $comparer
     */
    public function __construct(Iterator $iterator, Iterator $second,callable $keySelector, EqualityComparerInterface|EqualityComparer|null $comparer = null)
    {
        $this->iterator = $iterator;
        $this->second = $second;
        if($iterator instanceof \Countable){
            $this->hashSet = new HashSet(capacity: $iterator->count(),comparer: $comparer);
        }else{
            $this->hashSet = new HashSet(comparer: $comparer);
        }
        $this->keySelector = $keySelector;
    }

    #endregion ctor

    #region utils


    protected function createUnionIterator():Iterator{
        $keySelector = $this->keySelector;
        $this->hashSet->clear();
        foreach ($this->iterator as $k => $v){
            if($this->hashSet->addSet($keySelector($v,$k,$this->iterator))){
                yield $k => $v;
            }
        }
        foreach ($this->second as $k => $v){
            if($this->hashSet->addSet($keySelector($v,$k,$this->second))){
                yield $k => $v;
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
        $this->iterator->rewind();
        $this->second->rewind();
        $this->tempIterator = $this->createUnionIterator();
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