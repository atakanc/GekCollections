<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Utils\KeyValuePair;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, mixed>
 *
 * Not: Her chunk bir `Enumerable` nesnesi; deger tipi runtime'da belirlenir.
 */
class ChunkIterator implements OuterIterator
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    /**
     * @var Iterator|null
     */
    protected ?Iterator $tempIterator = null;

    /**
     * @var int
     */
    protected int $size;

    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $iterator
     * @param int $size Her parçanın maksimum boyutu
     * @throws ArgumentOutOfRangeException $size 1'den küçükse
     */
    public function __construct(Iterator $iterator, int $size)
    {
        if ($size < 1) {
            // Enumerable::chunk() docblock'u bunu vaat ediyordu ama validasyon
            // hiç uygulanmamıştı; size<=0 sessizce "her parça 1 öğe" üretirdi.
            throw new ArgumentOutOfRangeException(
                 'Size must be at least 1.',
                argumentName: 'size'
            );
        }
        $this->iterator = $iterator;
        $this->size = $size;
    }

    #endregion ctor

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
        $this->tempIterator = null;
        $itFn =  function(Iterator $iterable, int $size){
        if ($iterable->valid()) {

            do {
                /** @var list<KeyValuePair<TKey, TValue>> $arr */
                $arr = array();
                $arr[] = new KeyValuePair($iterable->key(), $iterable->current());
                $i = 1;


                $iterable->next();
                for (; $i < $size && $iterable->valid(); $i++) {
                    $arr[] = new KeyValuePair($iterable->key(), $iterable->current());
                    $iterable->next();
                }

                yield new Enumerable(new KvpArrayIterator($arr));

            } while ($i >= $size && $iterable->valid());
        }
    };
        $this->iterator->rewind();
        $this->tempIterator = $itFn($this->iterator,$this->size);

    }

    /**
     * Returns the inner iterator for the current entry.
     * @link https://php.net/manual/en/outeriterator.getinneriterator.php
     * @return \Iterator|null The inner iterator for the current entry.
     */
    #[\Override]
    public function getInnerIterator(): ?\Iterator
    {
        return $this->iterator;
    }

    #endregion OuterIterator
}
