<?php

namespace Gek\Collections\Spl;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use SplObjectStorage;

/**
 * SPL `SplObjectStorage` sarmalayicisi. SplObjectStorage yalnizca `object`
 * kabul ettigi icin `TValue` `object` alt kumesine sinirlidir.
 *
 * @template TValue of object = object
 *
 * @extends SplObjectStorage<TValue, mixed>
 * @implements AsEnumerableInterface<TValue>
 */
class ObjectStorage extends SplObjectStorage implements AsEnumerableInterface
{
    #region overrides

    #[\Override]
    public function count(int $flags = COUNT_NORMAL): int
    {
        return parent::count($flags);
    }

    #endregion overrides

    #region AsEnumerableInterface

    /**
     * SplObjectStorage yalnızca `object` taşıdığından akış `object` türetir;
     * `TValue`, çağıranın seçtiği daha dar `object` alt kümesi olabilir. Bu
     * yüzden PHPStan `Enumerable<object>`'i `EnumerableInterface<TValue>`'ye
     * kendiliğinden yazamaz — bağlam notu ile sabitlenir. Çalışma zamanı
     * davranışı değişmez.
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): EnumerableInterface
    {
        /** @var Enumerable<TValue> $enumerable */
        $enumerable = new Enumerable($this, $equalityComparer, $comparer);

        return $enumerable;
    }

    #endregion AsEnumerableInterface
}