<?php

declare(strict_types=1);
namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\HashSet;
use Traversable;

/**
 * Birinci akista olup IKINCI akista (secilen anahtar bakimindan) OLMAYAN
 * degerler, SONUC BENZERSIZ.
 *
 * KALIP (.NET System.Linq.ExceptByIterator ile BIREBIR ayni):
 *   set = new HashSet(second); foreach (first) if (set.Add(sel(x))) yield x;
 * `addSet()` tek cagrida hem "ikinci akista var mi?" kontrolu hem birinci
 * akistaki tekrarlarin elenmesini yapar.
 *
 * DIKKAT (API sekli): ikinci akis karsilastirilacak ANAHTARLARIN kendisini
 * tasir; selector yalnizca BIRINCI akisa uygulanir. .NET ExceptBy ile ayni.
 *
 * SEMANTIK: kume farki, coklu-kat (multiset) farki DEGIL — bkz.
 * ExceptIterator sinif notu.
 *
 * selector cagrisi ($value, $key) sozlesmesindedir.
 *
 * DURUM TASIMAZ: HashSet getIterator() GOVDESINDE kurulur.
 *
 * ANAHTARLAR: birinci akistan, ilk gorulen korunur.
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class ExceptByIterator implements EnumerableChainInterface
{
use EnumerableChainTrait;

#region fields

        /** @var iterable<TKey, TValue> */
    protected  iterable $exceptedIterator;


    protected ?EqualityComparerInterface $equalityComparer;

    /**
     * @var callable
     */
    protected $selectorFn;

    #endregion fields

    #region ctor

    /**
     * ExceptIterator constructor.
     * @param iterable<TKey, TValue> $iterator
     * @param iterable<TKey, TValue> $exceptedIterator
     * @param callable $selectorFn
     * @param EqualityComparerInterface|null $equalityComparer
     */
    public function __construct(iterable $iterator, iterable $exceptedIterator, callable $selectorFn, EqualityComparerInterface|null $equalityComparer = null)
    {
        $this->selectorFn = $selectorFn;
        $this->setChildIterator($iterator);
        $this->exceptedIterator = $exceptedIterator;
        $this->equalityComparer = $equalityComparer;
    }

    #endregion ctor


    public function getIterator(): Traversable
    {
        $hashSet = new HashSet($this->exceptedIterator,$this->equalityComparer);


        foreach ($this->childIterable as $k => $v) {
            if ($hashSet->addSet(($this->selectorFn)($v,$k))){
                yield $k => $v;
            }
        }

    }

    public function findCount(): ?int
    {
        return null;
    }
}