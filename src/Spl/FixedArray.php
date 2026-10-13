<?php

namespace Gek\Collections\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;

/**
 * SPL `SplFixedArray` sarmalayicisi.
 *
 * @template TValue = mixed
 *
 * @extends \SplFixedArray<TValue|null>
 * @implements AsEnumerableInterface<TValue>
 */
class FixedArray extends \SplFixedArray implements AsEnumerableInterface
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
        // SplFixedArray bos slotlarda null tasiyabilir (TValue|null);
        // asEnumerable sozlesmesi TValue adlandirir (ObjectStorage ile ayni desen).
        /** @var Enumerable<TValue> $enumerable */
        $enumerable = new Enumerable($this, $equalityComparer, $comparer);

        return $enumerable;
    }

    #endregion AsEnumerableInterface

}