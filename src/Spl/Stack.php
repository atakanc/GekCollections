<?php

namespace Gek\Collections\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use SplStack;

/**
 * SPL `SplStack` sarmalayicisi.
 *
 * @template TValue = mixed
 *
 * @extends SplStack<TValue>
 * @implements AsEnumerableInterface<TValue>
 */
class Stack extends SplStack implements AsEnumerableInterface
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
     * @return \Gek\Collections\Enumerables\Contracts\EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this);
    }

    #endregion AsEnumerableInterface

}