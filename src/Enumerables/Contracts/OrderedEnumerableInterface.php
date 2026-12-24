<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Contracts;

use Gek\Collections\Contracts\ComparerInterface;

/**
 * Cok anahtarli siralama zinciri sozlesmesi (`thenBy/thenByDescending`).
 *
 * @template TValue
 *
 * @extends EnumerableInterface<TValue>
 */
interface OrderedEnumerableInterface extends EnumerableInterface
{
    /**
     * Performs a subsequent ordering of the elements in a sequence in
     * ascending order by using a specified comparer.
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    public function thenBy(callable $selectorFn,ComparerInterface|callable|null $comparer = null):OrderedEnumerableInterface;


    /**
     * Performs a subsequent ordering of the elements in a sequence in
     * descending order by using a specified comparer.
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    public function thenByDescending(callable $selectorFn,ComparerInterface|callable|null $comparer = null):OrderedEnumerableInterface;

}