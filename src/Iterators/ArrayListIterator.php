<?php

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\ArrayList;
use Iterator;

/**
 * @template TValue
 * @implements Iterator<int, TValue>
 */
class ArrayListIterator implements Iterator, Countable
{
    #region fields

    /** @var ArrayList<TValue> */
    protected ArrayList $arrayList;

    protected int $position = 0;

    #endregion fields

    #region ctor

    /**
     * @param ArrayList<TValue> $arrayList
     */
    public function __construct(ArrayList $arrayList)
    {
        $this->arrayList = $arrayList;
    }


    #endregion ctor

    #region Iterator

    /**
     * @return TValue
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->arrayList[$this->position];
    }

    #[\Override]
    public function next(): void
    {
        ++$this->position;
    }

    /**
     * @return int
     */
    #[\Override]
    public function key(): int
    {
        return $this->position;
    }

    #[\Override]
    public function valid(): bool
    {
        return $this->position < $this->arrayList->count();
    }

    #[\Override]
    public function rewind(): void
    {
        $this->position = 0;
    }

    #endregion Iterator

    #region Countable

    #[\Override]
    public function count(): int
    {
        return $this->arrayList->count();
    }

    #endregion Countable
}