<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Enumerables\Iterators\ConcatIterator;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Iterators\ExceptByIterator;
use Gek\Collections\Enumerables\Iterators\ExceptIterator;
use Gek\Collections\Enumerables\Iterators\IntersectByIterator;
use Gek\Collections\Enumerables\Iterators\IntersectIterator;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\Enumerables\Iterators\MergeIterator;
use Gek\Collections\Enumerables\Iterators\UnionByIterator;
use Gek\Collections\Enumerables\Iterators\UnionIterator;
use Gek\Collections\Enumerables\Iterators\ZipIterator;

/**
 * Set + merge operators (trait split).
 *
 * @template TValue The type of the elements flowing through the stream
 *                  (declared by the using class).
 */
/*
 * Gelistirici anlatti — SetTrait (Türkçe).
 *
 * KOPYA NOTU: govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * SAYIM KANALI (K-N sourceCount, K-O merge): concat = toplam, zip = min,
 * merge = null (buildMap KURULUMDA O(n) gezinti + cakisma Throw erken atmasi
 * = LAZY ihlali; kopru COUNT_NONE idi → null parite).
 */
trait SetTrait
{
    /**
     * Appends one stream end-to-end to another; keys are DROPPED, there is
     * NO uniqueness (the stream is re-indexed 0,1,2...; use merge for a
     * keyed merge). Counting shortcut: the SUM when both sources are
     * countable.
     *
     * @param iterable<TValue> $second
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function concat(iterable $second): EnumerableInterface
    {
        // ConcatIterator dogrudan kurulur; sayim
        // kisayolu motorun findCount'unda (K-N sourceCount: toplam). Ikinci
        // kaynak ham iterable — motor her tuketimde yeniden gezer (parite).
        return $this->newEnumerable(new ConcatIterator([$this->iterable, $second]));
    }

    /**
     * Concatenates the specified sequences with the first one.
     *
     * @param iterable<TValue> ...$others The sequences to concatenate.
     * @return EnumerableInterface<TValue> An enumerable containing the
     *         concatenated elements
     */
    #[\Override]
    public function concatAll(iterable ...$others): EnumerableInterface
    {
        // ConcatIterator cok-kaynakli; sayim motor
        // findCount'unda (K-N: kaynaklarin toplami). Kaynaklar ham iterable.
        return $this->newEnumerable(
            new ConcatIterator(array_merge([$this->iterable], $others))
        );
    }

    /**
     * KEY-PRESERVING merge; conflict-policy aware.
     *
     * Difference from concat/union: keys are preserved and conflicts are
     * resolved with KeyConflict. It fully buffers (existing keys must be
     * visible for the policy to be meaningful); in return findCount knows
     * the count EXACTLY. No counting factory is built: full buffering would
     * make counting double work, dropping it to O(n) (the result stays
     * correct).
     *
     * @param iterable<TValue>                   $other
     * @param EqualityComparerInterface|null     $equalityComparer callable is NOT accepted
     * @param KeyConflict                        $onConflict
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function merge(
        iterable $other,
        ?EqualityComparerInterface $equalityComparer = null,
        KeyConflict $onConflict = KeyConflict::Throw
    ): EnumerableInterface {
        // MergeIterator dogrudan kurulur. Sayim
        // KAPALI (K-O findCount null) — LAZY korunur, cakisma Throw tuketimde
        // atar (parite). Ikinci kaynak ham iterable.
        return $this->newEnumerable(
            new MergeIterator($this->iterable, $other, $equalityComparer, $onConflict)
        );
    }

    /**
     * Produces the set union of two sequences using the specified
     * equality comparer.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function union(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // UnionIterator dogrudan; ikinci kaynak ham.
        return $this->newEnumerable(new UnionIterator($this->iterable, $second, $comparer));
    }

    /**
     * Produces the set union of two sequences according to a specified
     * key selector function.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(TValue, mixed): TKey) $keySelector The single-stream
     *        callable takes ($value, $key) only.
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function unionBy(iterable $second, callable $keySelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // UnionByIterator dogrudan; ikinci kaynak ham.
        return $this->newEnumerable(new UnionByIterator($this->iterable, $second, $keySelector, $comparer));
    }

    /**
     * Produces the set intersection of two sequences by using the specified
     * equality comparer.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function intersect(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // IntersectIterator dogrudan; ikinci kaynak ham.
        return $this->newEnumerable(new IntersectIterator($this->iterable, $second, $comparer));
    }

    /**
     * Produces the set intersection of two sequences according to a
     * specified key selector function.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(mixed, mixed, mixed): TKey) $keySelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function intersectBy(iterable $second, callable $keySelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // IntersectByIterator dogrudan; ikinci kaynak ham.
        return $this->newEnumerable(new IntersectByIterator($this->iterable, $second, $keySelector, $comparer));
    }

    /**
     * Produces the set difference of two sequences by using the specified
     * equality comparer.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function except(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // ExceptIterator dogrudan; ikinci kaynak ham
        // iterable (motor her tuketimde HashSet'i yeniden kurar — parite).
        return $this->newEnumerable(new ExceptIterator($this->iterable, $second, $comparer));
    }

    /**
     * Produces the set difference of two sequences according to a specified
     * key selector function.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(mixed, mixed, mixed): TKey) $selectorFn
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function exceptBy(iterable $second, callable $selectorFn, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // ExceptByIterator dogrudan; ikinci kaynak ham.
        return $this->newEnumerable(new ExceptByIterator($this->iterable, $second, $selectorFn, $comparer));
    }

    /**
     * Applies a function to the corresponding elements of two or three
     * sequences, producing a sequence of the results.
     *
     * @template TSecond
     * @template TThird = mixed
     * @template TResult = mixed
     * @param iterable<TSecond> $second
     * @param iterable<TThird>|null $third
     * @param (callable(TValue, TSecond, TThird): TResult)|null $resultSelector
     * @return EnumerableInterface<TResult>
     */
    #[\Override]
    public function zip(iterable $second, ?iterable $third = null, ?callable $resultSelector = null): EnumerableInterface
    {
        /*
         * ZipIterator dogrudan; sayim motor
         * findCount'unda (K-N sourceCount: min). Ikinci/ucuncu kaynak ham
         * iterable — motor her tuketimde yeniden gezer (generator ikinci
         * kaynakta ikinci tuketim throw; baseline paritesi korunur).
         * Tip-deristiren: resultSelector TResult uretir -> newTypedEnumerable.
         */
        return $this->newTypedEnumerable(new ZipIterator($this->iterable, $second, $third, $resultSelector));
    }
}
