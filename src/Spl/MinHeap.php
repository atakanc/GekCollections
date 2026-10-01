<?php

namespace Gek\Collections\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use SplMinHeap;

/**
 * SPL `SplMinHeap` sarmalayicisi.
 *
 * @template TValue = mixed
 *
 * @extends SplMinHeap<TValue>
 * @implements AsEnumerableInterface<TValue>
 */
class MinHeap extends SplMinHeap implements AsEnumerableInterface
{

    #region overrides

    public function count(): int
    {
        return parent::count();
    }

    #endregion overrides

    #region AsEnumerableInterface

    /**
     * @return \Gek\Collections\Enumerables\Contracts\EnumerableInterface<TValue>
     */
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this);
    }

    #endregion AsEnumerableInterface

}