<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface;
use Gek\Collections\Enumerables\Iterators\OrderedIterator;
use Gek\Collections\Enumerables\Iterators\ReverseIterator;
use Gek\Collections\Enumerables\Iterators\ShuffleIterator;

/**
 * Ordering operators (trait split).
 *
 * @template TValue The type of the elements flowing through the stream
 *                  (declared by the using class).
 */
/*
 * Gelistirici anlatti — OrderingTrait (Türkçe).
 *
 * KOPYA NOTU: govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * sort* ailesi order* ALIAS'i (G3 karari; ESKI SortIterator silindi).
 * newOrderedEnumerable KERNEL metodu olarak sinifta KALIR — OrderingTrait'e
 * tasinmaz (kopyanin OrderingTrait'inden bilincli sapma; OrderedEnumerable
 * montaji G6c-3a K1+K2 karari, thenBy kapisi $iterable instanceof
 * OrderedIterator).
 */
trait OrderingTrait
{
    /**
     * Sorts the elements of a sequence in ascending order.
     *
     * @param ComparerInterface|(callable(TValue, TValue): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function order(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, null, $comparer, false));
    }

    /**
     * Sorts the elements of a sequence in descending order.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer A comparer used to compare keys
     * @return OrderedEnumerableInterface<TValue> An ordered enumerable of the sorted elements
     */
    #[\Override]
    public function orderDescending(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, null, $comparer, true));
    }

    /**
     * Sorts the elements of a sequence in ascending order by using a
     * specified comparer.
     *
     * The selector takes ($value, $key) only.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function orderBy(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, $selectorFn, $comparer, false));
    }

    /**
     * Sorts the elements of a sequence in descending order by using a
     * specified comparer.
     *
     * The selector takes ($value, $key) only.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function orderByDescending(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, $selectorFn, $comparer, true));
    }

    /**
     * Sorts the elements of a sequence in ascending order by its keys.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer A comparer used to compare keys
     * @return OrderedEnumerableInterface<TValue> An ordered enumerable of the sorted elements
     */
    #[\Override]
    public function orderByKey(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, static fn($v, $k) => $k, $comparer, false));
    }

    /**
     * Sorts the elements of a sequence in descending order by its keys.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer A comparer used to compare keys
     * @return OrderedEnumerableInterface<TValue> An ordered enumerable of the sorted elements
     */
    #[\Override]
    public function orderByKeyDescending(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, static fn($v, $k) => $k, $comparer, true));
    }

    /**
     * Inverts the order of the elements in a sequence.
     *
     * The engine is a new chain node (ReverseIterator); the counting
     * contract stays COUNT_INHERIT, same as before.
     *
     * @return EnumerableInterface<TValue> A sequence of elements corresponding to
     *         the elements of the source sequence in reverse order
     */
    #[\Override]
    public function reverse(): EnumerableInterface
    {
        // sayim devri COUNT_INHERIT ->
        // ReverseIterator::findCount() = inheritCount.
        return $this->newEnumerable(new ReverseIterator($this->iterable));
    }

    /**
     * Randomly shuffles the elements of a sequence (keys are preserved).
     * DROPS the ordering chain.
     *
     * Engine: ShuffleIterator (buffers, shuffles). The counting shortcut is
     * preserved; no reversed override (direction-dependent). PHP's default
     * PRNG; not cryptographic.
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function shuffle(): EnumerableInterface
    {
        // sayim devri COUNT_INHERIT ->
        // ShuffleIterator::findCount() = inheritCount.
        return $this->newEnumerable(new ShuffleIterator($this->iterable));
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sort(?callable $compareFn = null): EnumerableInterface
    {
        /*
         * ESKI SortIterator (asort + array_reverse) KALKTI; sort*
         * ailesi order* ALIAS'ina devreder (tek siralama motoru, key korur,
         * stabil).
         */
        return $this->order($compareFn);
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortDesc(?callable $compareFn = null): EnumerableInterface
    {
        /*
         * orderDescending alias'i (bkz. sort). ESKI array_reverse
         * tie-bozma davranisi KALKTI; artik stabil (tie yon uygulamaz).
         */
        return $this->orderDescending($compareFn);
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortKey(?callable $compareFn = null): EnumerableInterface
    {
        /* orderByKey alias'i (bkz. sort). */
        return $this->orderByKey($compareFn);
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortKeyDesc(?callable $compareFn = null): EnumerableInterface
    {
        /* orderByKeyDescending alias'i (bkz. sort). */
        return $this->orderByKeyDescending($compareFn);
    }
}
