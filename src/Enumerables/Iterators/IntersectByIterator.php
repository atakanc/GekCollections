<?php

declare(strict_types=1);
namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\HashSet;
use Traversable;

/**
 * Iki akisin KESISIMI: her iki akista da bulunan degerler (secilen anahtar
 * bakimindan), SONUC BENZERSIZ.
 *
 * KALIP (.NET System.Linq.IntersectByIterator ile BIREBIR ayni):
 *   set = new HashSet(second); foreach (first) if (set.Remove(sel(x))) yield x;
 * `remove()` tek cagrida hem uyelik kontrolu hem eslesme tuketimi yapar;
 * ayri yayin-seti GEREKMEZ.
 *
 * DIKKAT (API sekli): ikinci akis karsilastirilacak ANAHTARLARIN kendisini
 * tasir; selector yalnizca BIRINCI akisa uygulanir. .NET IntersectBy ile
 * ayni. Yanlis kullanim: intersectBy($src, $degerler, $sel) — ikinci akis
 * $sel'in urettigi anahtarlarla ayni tipte olmali.
 *
 * selector cagrisi ($value, $key) sozlesmesindedir.
 *
 * DURUM TASIMAZ: HashSet getIterator() GOVDESINDE kurulur; her gezinti
 * ikinci akistan sifirdan set insa eder.
 *
 * ANAHTARLAR: birinci akistan, ilk gorulen korunur.
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class IntersectByIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;
    #region field

    /** @var iterable<TKey, TValue> */
    protected iterable $secondIterator;


    protected ?EqualityComparerInterface $comparer;


    /** @var callable */
    protected $keySelector;

    #endregion field

    #region ctor
    /**
     * IntersectIterator constructor.
     * @param iterable<TKey, TValue> $iterator
     * @param iterable<TKey, TValue> $second
     * @param callable $keySelector
     * @param EqualityComparerInterface|null $comparer
     */
    public function __construct(iterable $iterator, iterable $second, callable $keySelector, ?EqualityComparerInterface $comparer = null)
    {
        $this->setChildIterator($iterator);
        $this->secondIterator = $second;
        $this->keySelector = $keySelector;
        $this->comparer = $comparer;
    }

    #endregion ctor

    public function getIterator(): Traversable
    {
        // .NET IntersectByIterator kalibi: TEK HashSet + remove().
        // remove() tek cagrida iki isi gorur: "bu anahtarla henuz tuketilmemis
        // bir eslesme var mi?" + "eslesmeyi tuket". Ayri yayin-seti gerekmez.
        $members = new HashSet($this->secondIterator, $this->comparer);

        foreach ($this->childIterable as $k => $v) {
            if ($members->remove(($this->keySelector)($v, $k))) {
                yield $k => $v;
            }
        }
    }

    public function findCount(): ?int
    {
        return null;
    }

    
}