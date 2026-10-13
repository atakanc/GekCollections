<?php

namespace Gek\Collections\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use SplMaxHeap;

/**
 * SPL `SplMaxHeap` sarmalayicisi.
 *
 * @template TValue = mixed
 *
 * @extends SplMaxHeap<TValue>
 * @implements AsEnumerableInterface<TValue>
 */
class MaxHeap extends SplMaxHeap implements AsEnumerableInterface
{

    #region overrides

    #[\Override]
    public function count(): int
    {
        return parent::count();
    }

    #endregion overrides

    #region AsEnumerableInterface

    /**
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): EnumerableInterface
    {
        return new Enumerable($this, $equalityComparer, $comparer);
    }

    #endregion AsEnumerableInterface

}