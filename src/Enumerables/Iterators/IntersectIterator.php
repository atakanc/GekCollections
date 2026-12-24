<?php

declare(strict_types=1);
namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\HashSet;
use Traversable;

/**
 * Iki akisin KESISIMI: her iki akista da bulunan degerler, SONUC BENZERSIZ.
 *
 * KALIP (.NET System.Linq.IntersectIterator ile BIREBIR ayni):
 *   set = new HashSet(second); foreach (first) if (set.Remove(x)) yield x;
 * `remove()` tek cagrida iki isi gorur: "ikinci akista tuketilmemis bir
 * eslesme var mi?" ve "o eslesmeyi tuket". Ayri bir yayin-seti GEREKMEZ;
 * sonuc dogal olarak benzersizdir.
 *
 * SEMANTICS: set intersection. Duplicates in both streams are made
 * unique: the repeat count in the second stream does NOT grow the result
 * tekillir), birinci akistaki tekrarlar ise remove() ile tuketilir.
 *   [2,2,2].intersect([2])         -> [2]
 *   [1,2,2,3,2].intersect([2,3,3]) -> [2,3]
 *
 * DURUM TASIMAZ: HashSet getIterator() GOVDESINDE kurulur. Her gezinti
 * kendi setini ikinci akistan sifirdan insa eder; ayni motor ornegi iki kez
 * okundugunda ayni sonucu verir.
 *
 * ANAHTARLAR: birinci akistan, ilk gorulen korunur.
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class IntersectIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region field


    /** @var iterable<TKey, TValue> */
    protected iterable $secondIterator;


    protected ?EqualityComparerInterface $equalityComparer;


    #endregion field

    #region ctor
    /**
     * IntersectIterator constructor.
     * @param iterable<TKey, TValue> $iterator
     * @param iterable<TKey, TValue> $second
     * @param EqualityComparerInterface|null $comparer
     */
    public function __construct(iterable $iterator, iterable $second, ?EqualityComparerInterface $comparer = null)
    {
        $this->setChildIterator($iterator);
        $this->secondIterator = $second;
$this->equalityComparer = $comparer;

    }

    #endregion ctor

    public function getIterator(): Traversable
    {
        /*
         * .NET IntersectIterator kalibi: TEK HashSet + remove().
         * remove() tek cagrida iki isi gorur: "ikinci akista henuz tuketilmis
         * bir eslesme var mi?" + "eslesmeyi tuket". Bu yuzden ayri bir
         * yayin-seti GEREKMEZ; sonuc dogal olarak benzersizdir ve hash
         * aramasi ile bellek kullanimi yariya iner.
         */
        $members = new HashSet($this->secondIterator, $this->equalityComparer);

        foreach ($this->childIterable as $k => $v) {
            if ($members->remove($v)) {
                yield $k => $v;
            }
        }
    }

    public function findCount(): ?int
    {
        return null;
    }

    
}