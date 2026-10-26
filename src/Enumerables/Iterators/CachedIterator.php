<?php

namespace Gek\Collections\Enumerables\Iterators;

use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class CachedIterator implements OuterIterator
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    protected ?Iterator $cachedIterator = null;


    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $iterator
     * @param bool $executeIterator
     */
    public function __construct(Iterator $iterator, bool $executeIterator = false)
    {

        $this->iterator = $iterator;
        if($executeIterator){
            $this->createCachedIterator();
        }
    }

    #endregion ctor

    #region utils

    /**
     * F.23 D-b (madde 62 kardes-motor taramasi): `foreach` KALDIRILDI, acik
     * rewind + while-valid geldi (Union/TakeLast kalibi). `foreach`'in gizli
     * rewind'i, tuketilmis generator kaynakta `reCache()`/`clearCache()`+
     * rewind yolunu "Cannot traverse an already closed generator" ile
     * patlatiyordu (kesif R4/R5). Acik rewind ayni vakada kütüphanenin tek-
     * tuketim semantigina uygun `Throwable` atar; rewind edilebilir kaynakta
     * (ArrayIterator ve koleksiyonlar) reCache yeniden tamponlar — davranis
     * esdegerligi testli.
     *
     * @return void
     */
    protected function createCachedIterator():void{
        $this->iterator->rewind();
        $this->cachedIterator = new KvpArrayIterator();
        while ($this->iterator->valid()){
            $this->cachedIterator->addKeyValue($this->iterator->key(), $this->iterator->current());
            $this->iterator->next();
        }
    }

    #endregion utils

    #region methods

    public function clearCache():void{
        $this->cachedIterator = null;
    }

    public function isCached():bool{
        return $this->cachedIterator !== null;
    }


    public function reCache():void{
        $this->cachedIterator = null;
        $this->createCachedIterator();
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
        return $this->cachedIterator->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->cachedIterator->next();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->cachedIterator->key();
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
        return $this->cachedIterator->valid();
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        if($this->cachedIterator === null){
            $this->createCachedIterator();
        }
        $this->cachedIterator->rewind();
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