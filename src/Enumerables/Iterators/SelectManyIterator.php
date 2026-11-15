<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Her ogeyi bir alt akisa yansitir ve alt akislari tek akista duzlestirir.
 *
 * F.27-G6c-3b-2 goc (DECISIONS 2.29 G6c-3 KARARLARI): ESKI `OuterIterator`
 * tabanli surum (Iterator ctor + `rewind()` icinde `createTempIterator()`
 * kurulumu + `getInnerIterator()`) KALKTI; zincir sozlemesine gecildi
 * (`EnumerableChainInterface` + generator govde). Kazanimlar:
 *  - yeniden-tuketilebilirlik yapisal: govde her tuketimde `childIterable`
 *    uzerinden taze gezinir (ESKI nesne tek kullanimlik durum tasiyordu);
 *  - `getInnerIterator()` sahte sozlemesi kalkti (madde 2.21 — src'de sifir
 *    tuketici kanitiyla);
 *  - `findCount()`/`reversed()` kisayol sorgularina katilim.
 *
 * CALLABLE SOZLEMESI (DECISIONS 2.28 m1): secici YALNIZCA ($value, $key)
 * alir. ESKI motor ucuncu arguman olarak parent iterator'i geciriyordu;
 * src+tests+tools taramasi sifir tuketici gosterdigi icin kaldirildi.
 *
 * KAE: anahtarlar DUSER — iceriden gelen akisin anahtarlari okunmaz, cikis
 * 0,1,2... yeniden indekslenir (`yield $item`). Bu, ESKI davranisin
 * birebiridir (ESKI de `yield $item` diyordu).
 *
 * YON-BAGIMLIDIR: `reversed()` override EDILMEZ (varsayilan null). Dis akisi
 * ters cevirmek ic akislarin tersini vermez — [1,2] -> [a,b],[c] duz
 * [a,b,c]; dis ters -> [c,a,b] != [c,b,a].
 *
 * @template TKey
 * @template TValue
 * @template TSelected
 *
 * @implements EnumerableChainInterface<array-key, TSelected>
 */
class SelectManyIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var \Closure(TValue, mixed): iterable<TSelected> */
    protected \Closure $collectionSelector;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue> $source
     * @param (callable(TValue, mixed): iterable<TSelected>) $collectionSelector
     */
    public function __construct(iterable $source, callable $collectionSelector)
    {
        $this->setChildIterator($source);
        $this->collectionSelector = $collectionSelector(...);
    }

    #endregion ctor

    #region iteration

    /**
     * @return Traversable<array-key, TSelected>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $selector = $this->collectionSelector;
        foreach ($this->childIterable as $key => $value) {
            foreach ($selector($value, $key) as $item) {
                yield $item;
            }
        }
    }

    #endregion iteration
}
