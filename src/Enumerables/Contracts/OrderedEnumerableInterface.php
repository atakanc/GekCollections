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
     * Belirli bir karşılaştırıcıyı kullanarak bir sıradaki öğelerin artan düzende sıralanmasını gerçekleştirir.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    public function thenBy(callable $selectorFn,ComparerInterface|callable|null $comparer = null):OrderedEnumerableInterface;


    /**
     * Belirli bir karşılaştırıcıyı kullanarak sıradaki öğelerin sırasını azalan düzende gerçekleştirir.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    public function thenByDescending(callable $selectorFn,ComparerInterface|callable|null $comparer = null):OrderedEnumerableInterface;

}