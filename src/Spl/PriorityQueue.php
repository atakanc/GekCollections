<?php

namespace Gek\Collections\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;

/**
 * SPL `SplPriorityQueue` sarmalayicisi.
 *
 * @template TValue = mixed
 *
 * @extends \SplPriorityQueue<int, TValue>
 * @implements AsEnumerableInterface<TValue>
 */
class PriorityQueue extends \SplPriorityQueue implements AsEnumerableInterface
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
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this);
    }

    #endregion AsEnumerableInterface
}