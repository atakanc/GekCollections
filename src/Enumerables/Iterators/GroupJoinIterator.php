<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * groupJoin motoru: her dis oge icin BIR KEZ calisir; resultSelector'a
 * eslesen ic ogelerin grubunu verir. (F.27-G5b goc: ESKI OuterIterator +
 * SecondIteratorInterface + rewind-durum modeli birakildi; artik zincir
 * dugumu, durum tasimaz.)
 *
 * KARDINALITE: join'dan farki — cardinal carpim URETMEZ; dis akisla birebir
 * ayni uzunlukta sonuc verir. Eslesme yoksa resultSelector'a BOS grup
 * gecer (Lookup offsetGet eslesmeyende paylasilan bos akis dondurur —
 * F.27-G5a KC karari; sayim/gezinti guvenlidir).
 *
 * KAE: key DUSER. resultSelector'un ikinci parametresi bir AKISTIR (Grouping
 * veya bos akis), tek deger degil.
 *
 * NULL ANAHTAR: eslesme icin kullanilmaz (.NET paritesi; CreateForJoin null
 * anahtarli ic ogeleri almaz, null dis anahtar eslesmez → bos grup).
 *
 * SAYIM: findCount varsayilan null (dis uzunluk sayilabilir olsa da grup
 * icerigi tam gezinti ister; ESKI parite — sayim kisayolu YOK).
 * REVERSED: override YOK (join YON-BAGIMLIDIR).
 *
 * CALLABLE IMZASI (DECISIONS 2.28 m1): outerKeySelector/innerKeySelector
 * yalnizca ($value, $key); resultSelector ($outer, $grupAkisi).
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, mixed>
 */
final class GroupJoinIterator implements EnumerableChainInterface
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
            // offsetGet: eslesme yoksa paylasilan bos akis (KC) — resultSelector
            // her dis oge icin TAM BIR KEZ calisir.
            yield $resultSelector($oItem, $lookup[$outerKeySelector($oItem, $oKey)]);
        }
    }

    #endregion iteration
}
