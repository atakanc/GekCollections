<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Utils\KeyValuePair;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class OrderedIterator implements OuterIterator
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $source;

    /** @var OrderedIterator<TKey, TValue>|null */
    protected ?OrderedIterator $parent = null;

    /** @var callable|null  */
    protected $keySelector = null;

    /** @var ComparerInterface|\Gek\Collections\Contracts\ComparerInterface|callable */
    protected $comparer;

    protected bool $descending;

    protected ?Iterator $tempIterator = null;



    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $source
     * @param callable|null $keySelector
     * @param callable|ComparerInterface|null $comparer
     * @param bool $descending
     */
    public function __construct(Iterator $source, ?callable $keySelector, callable|ComparerInterface|null $comparer, bool $descending)
    {
        $this->source = $source;
        $this->keySelector = $keySelector;
        $this->comparer = $comparer ?? Comparer::Default();
        $this->descending = $descending;
    }

    #endregion ctor

    #region methods

    /**
     * @param IterableSorter|null $next
     * @return IterableSorter
     */
    public function getIterableSorter(?IterableSorter $next):IterableSorter{
        $sorter = new IterableSorter(
            $this->keySelector,
            $this->comparer,
            $this->descending,
            $next
        );
        if($this->parent !== null){
            $sorter = $this->parent->getIterableSorter($sorter);
        }
        return $sorter;
    }

    /**
     * @return OrderedIterator<TKey, TValue>
     */
    public function createOrderedIterator(callable $keySelector, callable|ComparerInterface|null $comparer, bool $descending ):OrderedIterator{
        $result = new OrderedIterator($this->source,$keySelector,$comparer,$descending);
        $result->parent = $this;
        return $result;
    }

    #endregion methods

    #region utils

    protected function getTempIterator():Iterator{
        $buffer = array();
        $count = 0;
        foreach ($this->source as $k => $v){
            $buffer[] = new KeyValuePair($k,$v);
            $count++;
        }
        $sorter = $this->getIterableSorter(null);
        $map = $sorter->sort($buffer,$count);
        $sorter = null;
        for($i = 0; $i < $count; $i++){
            $cur = $buffer[$map[$i]];
            yield $cur->getKey() => $cur->getValue();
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
        $this->tempIterator = $this->getTempIterator();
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
