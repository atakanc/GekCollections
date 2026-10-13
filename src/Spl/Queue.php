<?php

namespace Gek\Collections\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use SplQueue;

/**
 * SPL `SplQueue` sarmalayicisi. SPL tabani `mixed` tasir; `@template TValue`
 * yalnizca kullaniciya akacak tipi adlandirir (varsayilan `mixed`).
 *
 * @template TValue = mixed
 *
 * @extends SplQueue<TValue>
 * @implements AsEnumerableInterface<TValue>
 */
class Queue extends SplQueue implements AsEnumerableInterface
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