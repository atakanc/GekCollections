<?php

namespace Gek\Collections\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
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
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this);
    }

    #endregion AsEnumerableInterface

}