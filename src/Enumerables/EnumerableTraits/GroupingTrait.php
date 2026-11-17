<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Iterators\GroupedIterator;
use Gek\Collections\Enumerables\Iterators\Grouping;
use Gek\Collections\Enumerables\Contracts\GroupingInterface;
use Gek\Collections\Utils\KeyValuePair;

/**
 * Gruplama operatorleri (F.27-G6c-3d-3 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT (sozlesme dogru + test
 * kilidi) govdelerin birebir tasimasidir; kopya yalniz trait siniri referansi.
 *
 * GroupedIterator zincir dugumu durum TASIMAZ (her tuketimde taze Lookup);
 * resultSelector akis ANAHTARI = grup anahtari (KE karari, G5a). countBy/
 * aggregateBy = groupBy + resultSelector kompozisyonu (KA).
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait GroupingTrait
{
    /**
     * Bir dizinin öğelerini belirtilen bir tuş seçici işlevine göre gruplandırır ve her gruptan ve anahtarından bir sonuç değeri oluşturur. Anahtar değerler, belirtilen bir karşılaştırıcı kullanılarak karşılaştırılır ve her grubun öğeleri, belirtilen bir işlev kullanılarak tahmin edilir.
     *
     * F.27-G5a (DECISIONS 2.28 m1 + KE karari):
     *  - callable'lar YALNIZCA ($value, $key) alir (3. parametre kaldirildi).
     *  - $elementSelector NULL ISE oge'nin kendisi gruba eklenir (motor
     *    karsilar; ESKI `fn($i) => $i` sarmalayicisi kalkti).
     *  - resultSelector verilirse akisin ANAHTARI grup anahtari olmaya
     *    devam eder (ESKI applyResultSelector yolu PHP sayac anahtari
     *    uretiyor, toArray(true) grup anahtarini kaybediyordu — kusurdu).
     *  - Motor durum TASIMAZ: her tuketimde taze Lookup (G4 kalibi).
     *
     * @template TKey
     * @template TElement
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param (callable(TValue, mixed): TElement)|null $elementSelector
     * @param (callable(TKey, GroupingInterface<TKey, TElement>): mixed)|null $resultSelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<\Gek\Collections\Enumerables\Contracts\GroupingInterface<TKey, TElement>>
     */
    #[\Override]
    public function groupBy(callable $keySelector, ?callable $elementSelector = null, ?callable $resultSelector = null, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // F.27-G6c-3b-4 govde gocu: GroupedIterator dogrudan kurulur. Sayim
        // devri: kopru COUNT_NONE (try=false) → motor findCount() varsayilan
        // null (grup sayisi ancak tam gezintide bilinir) — PARITE. Motor
        // durum tasimaz: her tuketimde taze Lookup (getIterator icinde).
        return $this->newTypedEnumerable(
            new GroupedIterator($this->iterable, $keySelector, $elementSelector, $comparer, $resultSelector)
        );
    }

    /**
     * Anahtar basina (key, count) ciftleri uretir (key uretir).
     *
     * F.27-G5a yeni yuzeyi (kopya kalibi): ayri motor URETMEZ — groupBy +
     * resultSelector kompozisyonudur. Gruplama (hash kovalari, ilk-gorunme
     * sirasi, ec uygulamasi) tek yerde, GroupedIterator'da yasir.
     *
     * KAE: akis anahtari GRUP ANAHTARIDIR, sayac degil; boylece
     * `countBy(...)->toArray(true)` -> ['tek'=>2,'cift'=>2] calisir.
     *
     * @template TKey
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<KeyValuePair<TKey, int>>
     */
    #[\Override]
    public function countBy(callable $keySelector, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface
    {
        // F.27-G6c-3b-4 govde gocu: groupBy ile ayni motor/kalip; sayim
        // paritesi (null → null). resultSelector kompozisyonu aynen kaldi.
        return $this->newTypedEnumerable(new GroupedIterator(
            $this->iterable,
            $keySelector,
            null,
            $equalityComparer,
            static fn(mixed $key, Grouping $grouping): KeyValuePair
                => new KeyValuePair($key, $grouping->count())
        ));
    }

    /**
     * Anahtar basina biriktirme yapar (key uretir).
     *
     * F.27-G5a yeni yuzeyi (kopya kalibi): groupBy + resultSelector
     * kompozisyonu; ayri motor yok.
     *
     * accumulator her grup icin $seed'den baslar; ucuncu parametre olarak
     * GRUP ANAHTARI alir (elemanin akis anahtari DEGIL — Grouping yalnizca
     * deger biriktirir, elemanin geldigi anahtari saklamaz).
     *
     * @template TKey
     * @template TAccumulate
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param TAccumulate $seed Grup basina baslangic degeri.
     * @param (callable(TAccumulate, TValue, mixed): TAccumulate) $accumulator
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<KeyValuePair<TKey, TAccumulate>>
     */
    #[\Override]
    public function aggregateBy(
        callable $keySelector,
        mixed $seed,
        callable $accumulator,
        ?EqualityComparerInterface $equalityComparer = null
    ): EnumerableInterface {
        // F.27-G6c-3b-4 govde gocu: groupBy ile ayni motor/kalip; sayim
        // paritesi (null → null). resultSelector biriktirme mantigi aynen kaldi.
        return $this->newTypedEnumerable(new GroupedIterator(
            $this->iterable,
            $keySelector,
            null,
            $equalityComparer,
            static function (mixed $key, Grouping $grouping) use ($seed, $accumulator): KeyValuePair {
                $result = $seed;
                foreach ($grouping as $element) {
                    $result = $accumulator($result, $element, $key);
                }

                return new KeyValuePair($key, $result);
            }
        ));
    }
}
