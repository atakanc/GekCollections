<?php

namespace Gek\Collections\Enumerables\Iterators;

use Countable;
use Gek\Collections\Iterators\ReversedCopyInterface;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Iterator;
use SeekableIterator;

/**
 * @template TKey
 * @template TValue
 * @implements Iterator<TKey, TValue>
 * @implements SeekableIterator<TKey, TValue>
 */
class KvpArrayIterator implements Iterator, ReversedCopyInterface, Countable, SeekableIterator
{

    #region fields

    /** @var list<KeyValuePair<TKey, TValue>> */
    protected array $kvpArray;

    protected int $pos = 0;

    #endregion fields

    #region ctor
    /**
     * @param list<KeyValuePair<TKey, TValue>> $kvpArray
     */
    public function __construct(array $kvpArray = [])
    {
        $this->kvpArray = $kvpArray;
    }

    #endregion ctor

    #region methods

    /**
     * @param KeyValuePair<TKey, TValue> $keyValuePair
     * @return self<TKey, TValue>
     */
    public function add(KeyValuePair $keyValuePair):self{
        $this->kvpArray[] = $keyValuePair;
        return $this;
    }

    /**
     * @param TKey $key
     * @param TValue $value
     * @return self<TKey, TValue>
     */
    public function addKeyValue(mixed $key, mixed $value):self{
        $kvp = new KeyValuePair($key,$value);
        $this->kvpArray[] = $kvp;
        return $this;
    }

    #endregion methods


    #region Iterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return TValue
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->kvpArray[$this->pos]->getValue();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->pos++;
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return TKey
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->kvpArray[$this->pos]->getKey();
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
        return $this->pos >= 0 && $this->pos < count($this->kvpArray);
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->pos = 0;
    }

    #endregion Iterator

    #region ReversedCopyInterface

    protected function createReversed():Iterator{
        if($this->count() === 0){
            return new \EmptyIterator();
        }
        $i = $this->count() - 1;
        for(;$i >= 0; $i--){
            yield $this->kvpArray[$i]->getKey() => $this->kvpArray[$i]->getValue();
        }
    }

    #[\Override]
    public function reversedCopy(): Iterator
    {
        return $this->createReversed();
    }

    #endregion ReversedCopyInterface

    #region Countable

    /**
     * Count elements of an object
     * @link https://php.net/manual/en/countable.count.php
     * @return int<0,max> The custom count as an integer.
     * <p>
     * The return value is cast to an integer.
     * </p>
     */
    #[\Override]
    public function count(): int
    {
        return count($this->kvpArray);
    }

    #endregion Countable

    #region SeekableIterator

    /**
     * Seeks to a position
     * @link https://php.net/manual/en/seekableiterator.seek.php
     * @param int $offset <p>
     * The position to seek to.
     * </p>
     * @return void
     */
    #[\Override]
    public function seek(int $offset): void
    {
        if($offset < 0 || $offset >= $this->count()){
            throw new ArgumentOutOfRangeException('Offset was out of range.', argumentName: 'offset');
        }
        $this->pos = $offset;
    }

    #endregion SeekableIterator
}