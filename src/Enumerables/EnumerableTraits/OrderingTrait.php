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
 * Siralama (ordering) operatorleri (trait bolunmesi).
 *
 * KOPYA NOTU: govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * sort* ailesi order* ALIAS'i (G3 karari; ESKI SortIterator silindi).
 * newOrderedEnumerable KERNEL metodu olarak sinifta KALIR — OrderingTrait'e
 * tasinmaz (kopyanin OrderingTrait'inden bilincli sapma; OrderedEnumerable
 * montaji G6c-3a K1+K2 karari, thenBy kapisi $iterable instanceof
 * OrderedIterator).
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait OrderingTrait
{
    /**
     * Bir dizinin öğelerini artan düzende sıralar.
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
     * Bir dizinin öğelerini azalan düzende sıralar.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için bir Comparer
     * @return OrderedEnumerableInterface<TValue> Öğeleri sıralanan bir OrderedEnumerable
     */
    #[\Override]
    public function orderDescending(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, null, $comparer, true));
    }

    /**
     * Belirli bir karşılaştırıcıyı kullanarak bir dizinin öğelerini artan düzende sıralar.
     *
     * (m1): seçici YALNIZCA ($value, $key) alır.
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
     * Belirli bir karşılaştırıcıyı kullanarak bir dizinin öğelerini azalan düzende sıralar.
     *
     * (m1): seçici YALNIZCA ($value, $key) alır.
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
     * Bir dizinin öğelerini abahtarına göre artan düzende sıralar.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için bir Comparer
     * @return OrderedEnumerableInterface<TValue> Öğeleri sıralanan bir OrderedEnumerable
     */
    #[\Override]
    public function orderByKey(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, static fn($v, $k) => $k, $comparer, false));
    }

    /**
     * Bir dizinin öğelerini abahtarına göre azalan düzende sıralar.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için bir Comparer
     * @return OrderedEnumerableInterface<TValue> Öğeleri sıralanan bir OrderedEnumerable
     */
    #[\Override]
    public function orderByKeyDescending(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, static fn($v, $k) => $k, $comparer, true));
    }

    /**
     * Bir dizideki öğelerin sırasını tersine çevirir.
     *
     * motor YENI zincir dugumu (chain ReverseIterator); sayim
     * devri COUNT_INHERIT olarak ESKI ile ayni.
     *
     * @return EnumerableInterface<TValue> Öğeleri giriş dizisininkilere ters sırada karşılık gelen bir dizi.
     */
    #[\Override]
    public function reverse(): EnumerableInterface
    {
        // sayim devri COUNT_INHERIT ->
        // ReverseIterator::findCount() = inheritCount.
        return $this->newEnumerable(new ReverseIterator($this->iterable));
    }

    /**
     * Ogeleri rastgele sirada yayar (key korunur). Siralama zincirini DUSER.
     *
     * Motor ShuffleIterator (tamponlar, karistirir);
     * sayim kisa yolu korunur, reversed override YOK (yon-bagli). PHP'nin
     * varsayilan PRNG'si; kriptografik degil.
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
        // ESKI SortIterator (asort + array_reverse) KALKTI; sort*
        // ailesi order* ALIAS'ina devreder (tek siralama motoru, key korur,
        // stabil). .
        return $this->order($compareFn);
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortDesc(?callable $compareFn = null): EnumerableInterface
    {
        // orderDescending alias'i (bkz. sort). ESKI array_reverse
        // tie-bozma davranisi KALKTI; artik stabil (tie yon uygulamaz).
        return $this->orderDescending($compareFn);
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortKey(?callable $compareFn = null): EnumerableInterface
    {
        // orderByKey alias'i (bkz. sort).
        return $this->orderByKey($compareFn);
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortKeyDesc(?callable $compareFn = null): EnumerableInterface
    {
        // orderByKeyDescending alias'i (bkz. sort).
        return $this->orderByKeyDescending($compareFn);
    }
}
