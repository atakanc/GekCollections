<?php

namespace Gek\Collections\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;

/**
 * SPL `SplDoublyLinkedList` sarmalayicisi.
 *
 * @template TValue = mixed
 *
 * @extends \SplDoublyLinkedList<TValue>
 * @implements AsEnumerableInterface<TValue>
 */
class DoublyLinkedList extends \SplDoublyLinkedList implements AsEnumerableInterface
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
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): EnumerableInterface
    {
        return new Enumerable($this, $equalityComparer, $comparer);
    }

    #endregion AsEnumerableInterface
}
