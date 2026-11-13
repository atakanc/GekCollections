<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Sag join: leftJoin'in ROL TAKASLI hali. (F.27-G5b yeni yuzey.)
 *
 * Sozlesme (.NET RightJoin ile birebir):
 *  - Roller degisir: OUTER lookup'a yuklenir, INNER gezilir.
 *  - Eslesme varsa: eslesen HER outer ogesi icin `resultSelector($outer,
 *    $inner)` — parametre sirasi DEGISMEZ, outer halen birinci parametredir.
 *  - Eslesme yoksa: TEK satir `resultSelector(null, $inner)`.
 *  - Sira: tamamen inner'in giris sirasi.
 *
 * Bu yuzden rightJoin, leftJoin'in argumanlarini ters vererek elde
 * EDILEMEZ: resultSelector'un parametre anlamlari sabit kalir, degisen sey
 * hangi kaynagin gezildigidir.
 *
 * KAE: key DUSER.
 *
 * TEK TUKETIM NOTU: build tarafi OUTER oldugu icin `childIterable`
 * tamponlanir (Lookup); zincirde outer bir generator ise tek gezintiyle
 * tuketilir (fabrika modeli her tuketimde taze motor kurar, kaynak siniri
 * korunur).
 *
 * NULL ANAHTAR: eslesme icin kullanilmaz (.NET paritesi).
 *
 * SAYIM: findCount varsayilan null. REVERSED: override YOK (yon-bagimli).
 *
 * CALLABLE IMZASI (DECISIONS 2.28 m1): seciciler yalnizca ($value, $key);
 * resultSelector ($outer|null, $inner).
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, mixed>
 */
final class RightJoinIterator implements EnumerableChainInterface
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
        // ROL TAKASI: lookup dis kaynaktan (child) kurulur, ic kaynak gezilir.
        $lookup = Lookup::CreateForJoin($this->childIterable, $this->outerKeySelector, $this->comparer);
        $resultSelector = $this->resultSelector;
        $innerKeySelector = $this->innerKeySelector;

        foreach ($this->inner as $iKey => $iItem) {
            $g = $lookup->getGrouping($innerKeySelector($iItem, $iKey), false);
            if ($g === null) {
                // Eslesme yok: ic oge null outer ile KORUNUR.
                yield $resultSelector(null, $iItem);
                continue;
            }
            foreach ($g as $elem) {
                yield $resultSelector($elem, $iItem);
            }
        }
    }

    #endregion iteration
}
