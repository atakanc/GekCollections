<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Exceptions\InvalidArgumentException;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class CastIterator implements OuterIterator
{
    #region fields

    /** @var Iterator<TKey, mixed> */
    protected Iterator $iterator;

    protected ?string $typeName = null;

    /**
     * @var callable
     */
    protected $castFn;

    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, mixed> $iterator
     * @param string|callable $typeName
     */
    public function __construct(Iterator $iterator, string|callable $typeName)
    {
        $this->iterator = $iterator;
        if (!is_callable($typeName)) {
            $this->typeName = $typeName;
            switch ($typeName) {
                case "int":
                case "integer":
                    $this->castFn = "intval";
                    break;
                case "float":
                case "double":
                    $this->castFn = "floatval";
                    break;
                case "string":
                    $this->castFn = "strval";
                    break;
                case "bool":
                case "boolean":
                    $this->castFn = "boolval";
                    break;
                case "object":
                    $this->castFn = fn($t) => (object)$t;
                    break;
                case "array":
                    $this->castFn = fn($t) => (array)$t;
                    break;
                default:
                    if(class_exists($typeName)){
                        $this->castFn = fn($t) => new $typeName($t);
                    }else{
                        throw new InvalidArgumentException(sprintf('Invalid type name: %s.', $typeName), argumentName: 'typeName');
                    }
                    break;
            }
        }else{
            $this->castFn = $typeName;
        }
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
        $castFn = $this->castFn;
        return $castFn($this->iterator->current());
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
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->iterator->key();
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