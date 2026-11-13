<?php

declare(strict_types=1);
namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\HashSet;
use Traversable;

/**
 * Birinci akista olup IKINCI akista OLMAYAN degerler, SONUC BENZERSIZ.
 *
 * KALIP (.NET System.Linq.ExceptIterator ile BIREBIR ayni):
 *   set = new HashSet(second); foreach (first) if (set.Add(x)) yield x;
 * `addSet()` tek cagrida iki isi gorur: "ikinci akista var mi?" ve
 * "birinci akistaki tekrarlari ele". Ayri bir yayin-seti GEREKMEZ.
 *
 * SEMANTIK: kume farki, coklu-kat (multiset) farki DEGIL. Yani `except`
 * "ikinci akistan birer kez cikar"maz; "ikinci akista hic bulunmamali"
 * der. [1,2,2,2,3].except([2,2]) -> [1,3] (2 tamamen gider). Bu .NET'in
 * davranisidir; olcuyle dogrulanmistir.
 *
 * DURUM TASIMAZ: HashSet getIterator() GOVDESINDE kurulur, disarinda degil.
 * Her gezinti kendi setini sifirdan insa eder, dolayisiyla ayni motor
 * ornegi iki kez okundugunda ayni sonucu verir.
 *
 * ANAHTARLAR: birinci akistan, ilk gorulen korunur.
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class ExceptIterator implements EnumerableChainInterface
{
use EnumerableChainTrait;

#region fields

    /** @var iterable<TKey, TValue> */
    protected iterable $exceptedIterator;


    protected ?EqualityComparerInterface $equalityComparer;


    #endregion fields

    #region ctor
    /**
     * ExceptIterator constructor.
     * @param iterable<TKey, TValue> $iterator
     * @param iterable<TKey, TValue> $exceptedIterator
     * @param EqualityComparerInterface|null $equalityComparer
     */
    public function __construct(iterable $iterator, iterable $exceptedIterator, EqualityComparerInterface|null $equalityComparer = null)
    {
        $this->setChildIterator($iterator);
        $this->exceptedIterator = $exceptedIterator;
$this->equalityComparer = $equalityComparer;

    }

    #endregion ctor


    public function getIterator(): Traversable
    {
        $hashSet = new HashSet($this->exceptedIterator,$this->equalityComparer);
        foreach ($this->childIterable as $k => $v) {
            if ($hashSet->addSet($v)){
                yield $k => $v;
            }
        }
    }

    public function findCount(): ?int
    {
        return null;
    }
}