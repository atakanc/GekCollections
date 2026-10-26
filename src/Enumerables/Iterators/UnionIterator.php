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
class UnionIterator implements OuterIterator, SecondIteratorInterface
{

    #region field

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    /** @var Iterator<TKey, TValue> */
    protected Iterator $second;


    protected EqualityComparerInterface|EqualityComparer $comparer;

    /** @var HashSet<TValue> */
    protected HashSet $hashSet;

    protected ?Iterator $tempIterator = null;

    #endregion field

    #region ctor
    /**
     * UnionIterator constructor.
     * @param Iterator<TKey, TValue> $iterator
     * @param Iterator<TKey, TValue> $second
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|EqualityComparer|null $comparer
     */
    public function __construct(Iterator $iterator, Iterator $second, EqualityComparerInterface|EqualityComparer|null $comparer = null)
    {
        $this->iterator = $iterator;
        $this->second = $second;
        if($iterator instanceof \Countable){
            $this->hashSet = new HashSet(capacity: $iterator->count(),comparer: $comparer);
        }else{
            $this->hashSet = new HashSet(comparer: $comparer);
        }
    }

    #endregion ctor

    #region utils


    /**
     * F.23 D-b (madde 62 kardes-motor taramasi, E-2 P10 borcu): `foreach`
     * KALDIRILDI. rewind() her iki kaynagi zaten rewind eder; `foreach`
     * IKINCI bir rewind denemesidir. Kaynak generator ise ve bos ise o ilk
     * rewind onu KAPATIR — foreach "Cannot traverse an already closed
     * generator" firlatiyordu (latent bug: E-1 `5cc086d` Dict/HS'yi generator
     * yaptigindan beri bos koleksiyon -> union -> toArray ayni hatayi
     * veriyordu; union testleri bos-kaynak vaka uretmedigi icin gorunmedi).
     * while-valid-deseni (TakeLast `5abc4eb` ile ayni kalip) rewind'i tekrar
     * denemez; bos kaynak akis URETMEDEN kapanir.
     *
     * @return Iterator<TKey, TValue>
     */
    protected function createUnionIterator():Iterator{
        $this->hashSet->clear();
        while ($this->iterator->valid()){
            $k = $this->iterator->key();
            $v = $this->iterator->current();
            if($this->hashSet->addSet($v)){
                yield $k => $v;
            }
            $this->iterator->next();
        }
        while ($this->second->valid()){
            $k = $this->second->key();
            $v = $this->second->current();
            if($this->hashSet->addSet($v)){
                yield $k => $v;
            }
            $this->second->next();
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
        return $this->tempIterator?->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->tempIterator?->next();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->tempIterator?->key();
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
        return (bool)$this->tempIterator?->valid();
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