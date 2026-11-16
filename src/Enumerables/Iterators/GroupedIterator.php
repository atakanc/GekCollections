<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * `groupBy` motoru: kaynagi grup anahtarina gore gruplar. (F.27-G5a goc.)
 *
 * TAM-BUFFERING OPERATOR: grup sayisini (ve her grubun uyelerini) bilmek
 * icin kaynagin tamamini gormek gerekir. Bu yuzden getIterator() her
 * cagrida Lookup::Create ile sifirdan gruplar; Lookup nesnesi alan olarak
 * SAKLANMAZ. Alan olarak saklansaydi motor durum tasirdi: ayni ornek iki
 * kez gezildiginde ikinci gezinti bos doner, ic ice iki gezinti birbirini
 * bozardi. (ESKI motor bu hatayi tasiyordu: rewind'da tempIterator kurulumu
 * + OuterIterator sahte-uygulamasi — F.26-F1 yan kaydi burada kapandi.)
 *
 * KAE YERLESI: akisin ANAHTARI grup anahtari, DEGERI `Grouping` nesnesi
 * (resultSelector verilirse onun ciktilari). Gruplar ilk-gorunme
 * (insertion) sirasiyla verilir.
 *
 * resultSelector sozlesmesi (F.27-G5a, KE karari): ($key, $grouping) alir;
 * akis ANAHTARI her durumda GRUP ANAHTARIDIR — ESKI motor resultSelector
 * yolunda applyResultSelector kullaniyor, anahtarsiz yield yuzunden PHP
 * sayac anahtari uretiyor ve `toArray(true)` grup anahtarini KAYBEDIYORDU.
 * Gerekce ayrintisi asagidaki groupPairs notunda.
 *
 * elementSelector NULL ISE OGE'NIN KENDISI gruba eklenir. Bu sozlesme
 * motor tarafinda tasinir; Lookup::Create ayni dali destekler, bu yuzden
 * buradan `null` oldugu gibi gecirilir (cagiranin kimlik callable
 * uydurmasina gerek yok — ESKI `fn($i) => $i` sarmalayicisi kalkti).
 *
 * findCount varsayilan null'da kalir (trait): grup sayisi ancak tam
 * gezintide bilinir, child'in sayisiyla ilgisi yoktur. reversed override
 * EDILMEZ (yon-bagimli motorlar listesi — bkz. EnumerableChainTrait):
 * gruplari tersine cevirmek, her grubun ici ve ilk-gorunme sirasi
 * bakimindan ayni sonucu vermez.
 *
 * @template TKey
 * @template TValue
 * @template TElement = TValue elementSelector'in urettigi tip (null ise
 *         oge'nin kendisi → TValue). F.27-G6c-3b-4: govde gocunden once
 *         motor ctor'u `Iterator` cocuguyla kuruluyor, template'ler mixed'e
 *         cozuluyordu; hedef modelde `$this->iterable` somut `TValue` tasidigi
 *         icin resultSelector'un `Grouping<TKey, TElement>` sozlesmesi artik
 *         baglanabilir (PHPStan argument.type kaniti).
 * @implements EnumerableChainInterface<TKey, mixed>
 *
 * Not: Her eleman bir `Grouping` nesnesi (veya resultSelector ciktilari);
 * deger tipi runtime'da belirlenir, bu yuzden daraltilamaz.
 */
final class GroupedIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var (callable(TValue, mixed): TKey) */
    protected $keySelector;

    /** @var (callable(TValue, mixed): TElement)|null */
    protected $elementSelector;

    protected EqualityComparerInterface|null $comparer = null;

    /** @var (callable(TKey, Grouping<TKey, TElement>): mixed)|null */
    protected $resultSelector;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, TValue> $source
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param (callable(TValue, mixed): TElement)|null $elementSelector null ise oge'nin kendisi
     * @param EqualityComparerInterface|null $comparer
     * @param (callable(TKey, Grouping<TKey, TElement>): mixed)|null $resultSelector
     */
    public function __construct(
        iterable $source,
        callable $keySelector,
        ?callable $elementSelector = null,
        EqualityComparerInterface|null $comparer = null,
        ?callable $resultSelector = null
    ) {
        $this->setChildIterator($source);
        $this->keySelector = $keySelector;
        $this->elementSelector = $elementSelector;
        $this->comparer = $comparer;
        $this->resultSelector = $resultSelector;
    }

    #endregion ctor

    #region iteration

    /**
     * @return Traversable<array-key, mixed> grup anahtari => Grouping (veya resultSelector ciktilari)
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $lookup = Lookup::Create(
            $this->childIterable,
            $this->keySelector,
            $this->elementSelector,
            $this->comparer
        );

        return $this->groupPairs($lookup);
    }

    /**
     * Gruplari [grup anahtari => Grouping | resultSelector ciktilari] olarak yayar.
     *
     * Govdede `return` ile `yield` karismaz; bu yuzden uretici govde ayri
     * bir metotta (FlattenIterator/Enumerable kalibi).
     *
     * KAE NEDEN BURADA, Lookup::applyResultSelector ILE DEGIL:
     * applyResultSelector ANAHTARSIZ yield eder, dolayisiyla PHP sayac
     * anahtari uretir. O yol kullanilsaydi countBy/aggregateBy sonucunda
     * akis anahtari 0,1,2... olur ve `toArray(true)` grup anahtarini
     * KAYBEDERDI (F.27-G5a KE karari: ESKI kusur birakildi).
     *
     * resultSelector grup anahtarini da Grouping'i de alir; anahtari buradan
     * gecirmek, selector'un `$grouping->getKey()` cagirmasina gerek
     * birakmadigi icin ayni zamanda daha ucuz.
     *
     * @param Lookup<TKey, mixed> $lookup
     *
     * @return Traversable<TKey, mixed>
     *
     * DEGER `TValue` DEGIL `mixed`: resultSelector VARSA onun sonucu, YOKSA
     * Grouping'in KENDISI verilir (asagidaki uclemli dal). Govde iki farkli
     * tip uretiyor, bu yuzden deger tipi daraltilamaz.
     */
    private function groupPairs(Lookup $lookup): Traversable
    {
        $resultSelector = $this->resultSelector;

        foreach ($lookup as $grouping) {
            $key = $grouping->getKey();
            yield $key => ($resultSelector === null ? $grouping : $resultSelector($key, $grouping));
        }
    }

    #endregion iteration
}
