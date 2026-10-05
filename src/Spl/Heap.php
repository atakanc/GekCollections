<?php

namespace Gek\Collections\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;

/**
 * SPL `SplHeap` soyut sarmalayicisi (karsilastirma sozlesmesini subclass verir).
 *
 * @template TValue = mixed
 *
 * @extends \SplHeap<TValue>
 * @implements AsEnumerableInterface<TValue>
 */
abstract class Heap extends \SplHeap implements AsEnumerableInterface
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