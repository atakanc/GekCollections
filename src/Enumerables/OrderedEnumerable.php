<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables;

use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface;
use Gek\Collections\Enumerables\Iterators\OrderedIterator;
use Gek\Collections\Exceptions\InvalidOperationException;

/**
 * Coklu-kritere (thenBy/thenByDescending) destekli siralanabilir akis.
 *
 * F.27-G6c-3 KOPYA MODELI (DECISIONS 2.29 G6c-3 KARARLARI K1 + K2):
 * siralama durumu `_sortSpecs` listesinde degil, `iterable` alanindaki
 * `OrderedIterator` ornegindedir. `thenBy` kapisi artik `$iterable
 * instanceof OrderedIterator` kontroludur; `_sortSpecs`, `_baseFactory` ve
 * `buildFactory` KALKTI (fabrika zincirini yeniden kurmaya gerek kalmadi —
 * OrderedIterator'in kendi `createOrderedIterator` zinciri yeterli).
 *
 * TIP DURUSTLUGU (K1 — newEnumerable override): `thenBy` yalnizca `order*`
 * ve `thenBy*` zincirinde cagrilabilir. Varsayilan `new static` davranisi
 * tipin OrderedEnumerable olarak kalmasina ve arayuzun "thenBy eklenebilir"
 * diye yalan soylemesine yol acardi. Override ile aradan gecan HER operator
 * `thenBy` yetkisini dusurur — .NET ile ayni kural: OrderBy
 * IOrderedEnumerable dondurur, OrderBy(...).Where(...) IEnumerable.
 *
 * NOT: Siralamanin KENDISI dusmez. order()->where(...) henuz sirali akitir
 * (where siralamayi korur); dusen sey `thenBy` EKLEME yetegisidir.
 *
 * K2 — IMMUTABILITE: `thenBy` ayni nesneyi mutate edip `$this` dondurmaz;
 * `new static` ile YENI nesne doner. Eski mutasyon semantigi bir zincirin
 * iki kez kullanildiginda iki turu kiriyordu (kilit tersine cevrildi +
 * pozitif kontrol: iki zincir birbirinden bagimsiz).
 *
 * @template TValue
 *
 * @extends Enumerable<TValue>
 * @implements OrderedEnumerableInterface<TValue>
 */
class OrderedEnumerable extends Enumerable implements OrderedEnumerableInterface
{
    #region utils

    /**
     * Ara operatorler icin DUZ akis uretir (siralama zinciri burada kopar).
     *
     * Sayim kisayolu bilincli olarak dusurulmez: `new Enumerable(...)`
     * kaynagin sayilabilirligini kendisi cozer (OrderedIterator Countable
     * degil → findCount null → tam sayim). Sayim YANLIS olmaz, yalnizca
     * O(n)'e duser.
     *
     * @param iterable<array-key, TValue>|\Closure $source
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    protected function newEnumerable(iterable|\Closure $source): EnumerableInterface
    {
        return new Enumerable($source);
    }

    #endregion utils

    #region OrderedEnumerableInterface

    /**
     * Mevcut siralamaya IKINCIL bir kritik ekler (artan).
     *
     * Yalnizca order / thenBy zincirinden gelen akislarda calisir; aradan
     * baska bir operator girdiyse `iterable` artik OrderedIterator DEGILDIR
     * ve InvalidOperationException atilir (bkz. sinif notu, K1).
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|callable|null  $comparer
     *
     * @return OrderedEnumerableInterface<TValue>
     *
     * @throws InvalidOperationException akis siralama zincirinde degilse
     */
    #[\Override]
    public function thenBy(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        if ($this->iterable instanceof OrderedIterator) {
            // F.27-G6c-3b-5: sayim fabrikasi argumani KALKTI (ctor tek
            // parametre). Sayim kisayolu OrderedIterator'in findCount() ->
            // inheritCount() zincirinden resolveCount() kapi 1 ile canli okunur.
            return new static(
                $this->iterable->createOrderedIterator($selectorFn, $comparer, false)
            );
        }

        throw new InvalidOperationException(
            'thenBy can only follow order/orderBy/thenBy; an intermediate operator ended the ordering chain.'
        );
    }

    /**
     * Mevcut siralamaya IKINCIL bir kritik ekler (azalan).
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|callable|null  $comparer
     *
     * @return OrderedEnumerableInterface<TValue>
     *
     * @throws InvalidOperationException akis siralama zincirinde degilse
     */
    #[\Override]
    public function thenByDescending(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        if ($this->iterable instanceof OrderedIterator) {
            // F.27-G6c-3b-5: sayim fabrikasi argumani KALKTI (bkz. thenBy).
            return new static(
                $this->iterable->createOrderedIterator($selectorFn, $comparer, true)
            );
        }

        throw new InvalidOperationException(
            'thenByDescending can only follow order/orderBy/thenBy; an intermediate operator ended the ordering chain.'
        );
    }

    #endregion OrderedEnumerableInterface
}
