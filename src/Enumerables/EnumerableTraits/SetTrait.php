<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Enumerables\Iterators\ConcatIterator;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Iterators\ExceptByIterator;
use Gek\Collections\Enumerables\Iterators\ExceptIterator;
use Gek\Collections\HashSet;
use Gek\Collections\Enumerables\Iterators\IntersectByIterator;
use Gek\Collections\Enumerables\Iterators\IntersectIterator;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\Enumerables\Iterators\MergeIterator;
use Gek\Collections\Enumerables\Iterators\UnionByIterator;
use Gek\Collections\Enumerables\Iterators\UnionIterator;
use Gek\Collections\Enumerables\Iterators\ZipIterator;

/**
 * Kume + birlesme (set/merge) operatorleri (F.27-G6c-3d-2 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * SAYIM KANALI (K-N sourceCount, K-O merge): concat = toplam, zip = min,
 * merge = null (buildMap KURULUMDA O(n) gezinti + cakisma Throw erken atmasi
 * = LAZY ihlali; kopru COUNT_NONE idi → null parite).
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait SetTrait
{
    /**
     * Iki akisi uca uca ekler; anahtarlar DUSER, TEKILLIK YOKTUR
     * (F.27-G4 sozlesme gocui: ESKI anahtar-koruma birakildi, akis
     * 0,1,2... yeniden indekslenir; anahtarli birlesme isteyen merge
     * kullanir). Sayim kisa yolu (karar 7): iki kaynak da sayilabilirse
     * TOPLAM.
     *
     * @param iterable<TValue> $second
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function concat(iterable $second): EnumerableInterface
    {
        // F.27-G6c-3b-3 govde gocu: ConcatIterator dogrudan kurulur; sayim
        // kisayolu motorun findCount'unda (K-N sourceCount: toplam). Ikinci
        // kaynak ham iterable — motor her tuketimde yeniden gezer (parite).
        return $this->newEnumerable(new ConcatIterator([$this->iterable, $second]));
    }

    /**
     * Belirtilen dizileri ilk diziyle birleştirir.
     *
     * @param iterable<TValue> ...$others İlk diziyle birleştirilecek diziler.
     * @return EnumerableInterface<TValue> Dizilerin birleştirilmiş öğelerini içeren bir \Gek\Collections\Enumerables\Enumerable
     */
    #[\Override]
    public function concatAll(iterable ...$others): EnumerableInterface
    {
        // F.27-G6c-3b-3 govde gocu: ConcatIterator cok-kaynakli; sayim motor
        // findCount'unda (K-N: kaynaklarin toplami). Kaynaklar ham iterable.
        return $this->newEnumerable(
            new ConcatIterator(array_merge([$this->iterable], $others))
        );
    }

    /**
     * ANAHTAR-KORUYAN birlesme; cakisma politikalidir (F.27-G4 yeni yuzey).
     *
     * concat/union'dan farki: anahtar korunur ve cakisma KeyConflict ile
     * cozulur. Tam-buffering yapar (politikanin anlamli olmasi icin mevcut
     * anahtarlar gorulmelidir); karsiliginda findCount sayiyi KESIN bilir.
     * Sayim fabrikasi KURULMAZ (karar 7): tam-buffering sayimi cift-is
     * uretiririrdi, sayim O(n)'e duser (sonuc yine dogru).
     *
     * @param iterable<TValue>                   $other
     * @param EqualityComparerInterface|null     $equalityComparer callable KABUL ETMEZ
     * @param KeyConflict                        $onConflict
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function merge(
        iterable $other,
        ?EqualityComparerInterface $equalityComparer = null,
        KeyConflict $onConflict = KeyConflict::Throw
    ): EnumerableInterface {
        // F.27-G6c-3b-3 govde gocu: MergeIterator dogrudan kurulur. Sayim
        // KAPALI (K-O findCount null) — LAZY korunur, cakisma Throw tuketimde
        // atar (parite). Ikinci kaynak ham iterable.
        return $this->newEnumerable(
            new MergeIterator($this->iterable, $other, $equalityComparer, $onConflict)
        );
    }

    /**
     * Verilen dizi ile küme birleşimini içeren \Gek\Collections\Enumerables\Enumerable oluşturur.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function union(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // F.27-G6c-3b-3 govde gocu: UnionIterator dogrudan; ikinci kaynak ham.
        return $this->newEnumerable(new UnionIterator($this->iterable, $second, $comparer));
    }

    /**
     * Belirtilen bir  seçici işlevine göre iki dizinin küme birleşimini üretir.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(TValue, mixed): TKey) $keySelector F.27-G4 (DECISIONS 2.28 m1): tek-akis callable YALNIZCA ($value, $key) alir.
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function unionBy(iterable $second, callable $keySelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // F.27-G6c-3b-3 govde gocu: UnionByIterator dogrudan; ikinci kaynak ham.
        return $this->newEnumerable(new UnionByIterator($this->iterable, $second, $keySelector, $comparer));
    }

    /**
     * Değerleri karşılaştırmak için belirtilen EqualityComparer kullanarak iki dizinin küme kesişimini üretir .
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function intersect(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // F.27-G6c-3b-3 govde gocu: IntersectIterator dogrudan; ikinci kaynak ham.
        return $this->newEnumerable(new IntersectIterator($this->iterable, $second, $comparer));
    }

    /**
     * Belirtilen bir tuş seçici işlevine göre iki dizinin küme kesişimini üretir.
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
        // F.27-G6c-3b-3 govde gocu: IntersectByIterator dogrudan; ikinci kaynak ham.
        return $this->newEnumerable(new IntersectByIterator($this->iterable, $second, $keySelector, $comparer));
    }

    /**
     * Değerleri karşılaştırmak için belirtilen EqualityComparer öğesini kullanarak iki dizinin  küme farkını üretir.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function except(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // F.27-G6c-3b-3 govde gocu: ExceptIterator dogrudan; ikinci kaynak ham
        // iterable (motor her tuketimde HashSet'i yeniden kurar — parite).
        return $this->newEnumerable(new ExceptIterator($this->iterable, $second, $comparer));
    }

    /**
     * Belirli bir  seçici işlevine göre iki dizinin küme farkını üretir.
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
        // F.27-G6c-3b-3 govde gocu: ExceptByIterator dogrudan; ikinci kaynak ham.
        return $this->newEnumerable(new ExceptByIterator($this->iterable, $second, $selectorFn, $comparer));
    }

    /**
     * Sonuçların bir dizisini üreterek, iki ya da üç dizinin karşılık gelen öğelerine belirtilen bir işlevi uygular.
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
        // F.27-G6c-3b-3 govde gocu: ZipIterator dogrudan; sayim motor
        // findCount'unda (K-N sourceCount: min). Ikinci/ucuncu kaynak ham
        // iterable — motor her tuketimde yeniden gezer (generator ikinci
        // kaynakta ikinci tuketim throw; baseline paritesi korunur).
        // Tip-deristiren: resultSelector TResult uretir -> newTypedEnumerable.
        return $this->newTypedEnumerable(new ZipIterator($this->iterable, $second, $third, $resultSelector));
    }
}
