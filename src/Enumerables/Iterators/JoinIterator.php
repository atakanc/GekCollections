<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Inner join motoru: eslesen anahtarlara gore iki akisi iliskilendirir.
 * (F.27-G5b goc: ESKI OuterIterator + SecondIteratorInterface + rewind-durum
 * modeli birakildi; artik zincir dugumu, durum tasimaz.)
 *
 * MIMARI: build/probe hash-join. Inner kaynak hash kovalarina yuklenir
 * (build, Lookup::CreateForJoin), outer kaynak streaming gezilir (probe).
 *
 * KAE: key DUSER. Sonuc satiri iki kaynagin anahtarini tasiyamaz; ihtiyac
 * olan alanlar resultSelector'da DEGER olarak uretilir.
 *
 * NULL ANAHTAR: eslesme icin HICBIR ZAMAN kullanilmaz (.NET ile ayni) —
 * CreateForJoin null anahtarli ic ogeleri lookup'a hic almaz, null anahtarli
 * dis oge ise hicbir grupla eslesmez.
 *
 * SIRA: tamamen outer'in giris sirasi; eslesen her ic oge icin bir satir
 * (cardinal carpim).
 *
 * SAYIM: findCount varsayilan null'da kalir (trait) — cardinal carpim
 * sayiyi ongorulemez. REVERSED: override YOK (join YON-BAGIMLIDIR; child'i
 * ters cevmek ayni satirlari uretmez).
 *
 * CALLABLE IMZASI (DECISIONS 2.28 m1): outerKeySelector/innerKeySelector
 * yalnizca ($value, $key); resultSelector ($outer, $inner).
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, mixed>
 */
final class JoinIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var iterable<mixed, mixed> */
    protected iterable $inner;

    /** @var (callable(mixed, mixed): mixed) */
    protected $outerKeySelector;

    /** @var (callable(mixed, mixed): mixed) */
    protected $innerKeySelector;

    /** @var (callable(mixed, mixed): mixed) */
    protected $resultSelector;

    protected EqualityComparerInterface|null $comparer;

    #endregion fields

    #region ctor

    /**
     * @param iterable<mixed, mixed> $outer
     * @param iterable<mixed, mixed> $inner
     * @param (callable(mixed, mixed): mixed) $outerKeySelector
     * @param (callable(mixed, mixed): mixed) $innerKeySelector
     * @param (callable(mixed, mixed): mixed) $resultSelector
     * @param EqualityComparerInterface|null $comparer
     */
    public function __construct(
        iterable $outer,
        iterable $inner,
        callable $outerKeySelector,
        callable $innerKeySelector,
        callable $resultSelector,
        EqualityComparerInterface|null $comparer
    ) {
        $this->setChildIterator($outer);
        $this->inner = $inner;
        $this->outerKeySelector = $outerKeySelector;
        $this->innerKeySelector = $innerKeySelector;
        $this->resultSelector = $resultSelector;
        $this->comparer = $comparer;
    }

    #endregion ctor

    #region iteration

    /**
     * @return Traversable<array-key, mixed>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $lookup = Lookup::CreateForJoin($this->inner, $this->innerKeySelector, $this->comparer);
        $resultSelector = $this->resultSelector;
        $outerKeySelector = $this->outerKeySelector;

        foreach ($this->childIterable as $oKey => $oItem) {
            $g = $lookup->getGrouping($outerKeySelector($oItem, $oKey), false);
            if ($g === null) {
                // Eslesmeyen dis oge hicbir sey uretmez (inner join).
                continue;
            }
            foreach ($g as $elem) {
                yield $resultSelector($oItem, $elem);
            }
        }
    }

    #endregion iteration
}
