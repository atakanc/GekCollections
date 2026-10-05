<?php

namespace Gek\Collections\Enumerables\Iterators;

use ArrayAccess;
use Countable;
use Gek\Collections\Iterators\ReversedCopyInterface;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\NotSupportedException;
use Iterator;

/**
 * @template TValue
 * @implements Iterator<int, TValue>
 * @implements ArrayAccess<int, TValue>
 */
class RepeatIterator implements Iterator, Countable, ArrayAccess,ReversedCopyInterface
{
    #region fields

    protected mixed $value;

    protected int $count;

    protected int $index = 0;

    #endregion fields

    #region ctor

    /**
     * @param TValue $value
     * @param int $count
     */
    public function __construct(mixed $value, int $count)
    {
        $this->value = $value;
        $this->count = $count;
    }

    #endregion ctor

    #region Iterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return TValue
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->value;
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->index++;
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return int TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): int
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
        return $this->index < $this->count;
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->index = 0;
    }

    #endregion Iterator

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
        return $this->count;
    }

    #endregion Countable

    #region ArrayAccess

    /**
     * Whether a offset exists
     * @link https://php.net/manual/en/arrayaccess.offsetexists.php
     * @param mixed $offset <p>
     * An offset to check for.
     * </p>
     * @return bool true on success or false on failure.
     * </p>
     * <p>
     * The return value will be casted to boolean if non-boolean was returned.
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return $offset >= 0 && $offset < $this->count;
    }

    /**
     * Offset to retrieve
     * @link https://php.net/manual/en/arrayaccess.offsetget.php
     * @param mixed $offset <p>
     * The offset to retrieve.
     * </p>
     * @return mixed Can return all value types.
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        if($offset <= 0 || $offset > $this->count){
            throw new ArgumentOutOfRangeException('Offset was out of range.', argumentName: 'offset');
        }
        return $this->value;
    }

    /**
     * Offset to set
     * @link https://php.net/manual/en/arrayaccess.offsetset.php
     * @param int $offset <p>
     * The offset to assign the value to.
     * </p>
     * @param mixed $value <p>
     * The value to set.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new NotSupportedException('This collection does not support modification.');
    }

    /**
     * Offset to unset
     * @link https://php.net/manual/en/arrayaccess.offsetunset.php
     * @param int $offset <p>
     * The offset to unset.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        throw new NotSupportedException('This collection does not support removing elements.');
    }

    #endregion ArrayAccess

    #regiom ReversedCopyInterface

    protected function createReversed():Iterator{
        if($this->count <= 0){
            return new \EmptyIterator();
        }
        $i = $this->count - 1;
        for (;$i >= 0; $i--){
            yield $i => $this->offsetGet($i);
        }
    }

    #[\Override]
    public function reversedCopy(): Iterator
    {
        return $this->createReversed();
    }

    #endregiom ReversedCopyInterface

}