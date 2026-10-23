<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Iterators\ReversedCopyInterface;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class ReverseIterator implements OuterIterator
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    protected ?Iterator $tempIterator = null;

    #endregion fields

    #region ctor

    /**
     * ReverseIterator constructor.
     * @param Iterator<TKey, TValue> $iterator
     */
    public function __construct(Iterator $iterator)
    {
        $this->iterator = $iterator;
    }

    #endregion ctor

    #region utils

    protected function createTempIterator():Iterator{
        if($this->iterator instanceof ReversedCopyInterface){
            return $this->iterator->reversedCopy();
        }
        $itr = new KvpArrayIterator();
        foreach ($this->iterator as $k => $v){
            $itr->addKeyValue($k,$v);
        }
        return $itr->reversedCopy();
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
        // F.21-2 bug duzeltmesi: uretilen gecici iterator'a rewind CAGRILMIYORDI.
        // `reversedCopy()` generator dondururse ilk eleman yine uretilirdi
        // (generator foreach ile sarmalanir), ancak sinif-iterator dondururse
        // (LinkedListIterator) iterator hic konumlanmaz, akis BOŞ donerdi:
        // `(new LinkedList([1,2,3]))->asEnumerable()->reverse()` -> [].
        // rewind() cagrisi her iki implementasyonda da guvenlidir (idempotent
        // siniflar + generator'da no-op degil; generator rewind ilk tureme
        // esdegerdir).
        $this->tempIterator->rewind();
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