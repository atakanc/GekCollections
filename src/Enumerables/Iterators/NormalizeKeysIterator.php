<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Utils\KeyValuePair;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<int, mixed>
 *
 * Not: preserveOldKeys bayragina gore TValue veya KeyValuePair dondurur.
 */
class NormalizeKeysIterator implements OuterIterator
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    protected bool $preverseOldKeys = false;

    protected int $index = 0;

    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $iterator
     * @param bool $preverseOldKeys
     */
    public function __construct(Iterator $iterator, bool $preverseOldKeys)
    {
        $this->iterator = $iterator;
        $this->preverseOldKeys = $preverseOldKeys;
    }

    #endregion ctor

    #region OuterIterator


    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return mixed|KeyValuePair Can return any type.
     */
    #[\Override]
    public function current(): mixed
    {
        if($this->preverseOldKeys){
            return new KeyValuePair($this->iterator->key(),$this->iterator->current());
        }
        return $this->iterator->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->iterator->next();
        $this->index++;
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return int|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->index;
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
        return $this->iterator->valid();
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
        $this->index = 0;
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