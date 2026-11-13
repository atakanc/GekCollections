<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Sol join: her dis oge EN AZ BIR KEZ uretilir. (F.27-G5b yeni yuzey.)
 *
 * Sozlesme (.NET LeftJoin ile birebir):
 *  - inner kaynak hash kovalarina yuklenir (build), outer streaming gezilir
 *    (probe).
 *  - Eslesme varsa: eslesen HER inner ogesi icin bir satir
 *    `resultSelector($outer, $inner)` (cardinal carpim, inner join gibi).
 *  - Eslesme yoksa: TEK satir `resultSelector($outer, null)`.
 *  - Sira: tamamen outer'in giris sirasi.
 *
 * KAE: key DUSER. Sonuc, iki kaynagin anahtarini tasiyamaz; ihtiyac olan
 * seyler resultSelector'da DEGER olarak uretilir.
 *
 * NULL ANAHTAR: eslesme icin kullanilmaz (.NET paritesi) — null anahtarli
 * dis oge eslesmez ve `($outer, null)` satiri uretir.
 *
 * SAYIM: findCount varsayilan null (cardinal carpim + null dolgular).
 * REVERSED: override YOK (join YON-BAGIMLIDIR).
 *
 * CALLABLE IMZASI (DECISIONS 2.28 m1): seciciler yalnizca ($value, $key);
 * resultSelector ($outer, $inner|null).
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, mixed>
 */
final class LeftJoinIterator implements EnumerableChainInterface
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
                // Eslesme yok: dis oge null inner ile KORUNUR.
                yield $resultSelector($oItem, null);
                continue;
            }
            foreach ($g as $elem) {
                yield $resultSelector($oItem, $elem);
            }
        }
    }

    #endregion iteration
}
