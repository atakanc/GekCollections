<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\HashSet;
use Traversable;

/**
 * Tam join: her iki taraftaki eslesmeyenler de null ile korunur.
 * (F.27-G5b yeni yuzey.)
 *
 * Sozlesme (.NET FullJoin ile birebir), iki gecis:
 *  1. OUTER gezilir. Eslesme varsa cardinal carpim `resultSelector($o, $i)`;
 *     yoksa `resultSelector($o, null)`. Eslesen GRUPLAR kimligiyle isaretlenir.
 *  2. Lookup'taki HIC eslesmemis gruplar gezilir, her oge
 *     `resultSelector(null, $i)` olarak uretilir.
 *
 * Sira: once tum outer satirlari (outer giris sirasiyla), sonra eslesmemis
 * inner satirlari (inner giris sirasiyla).
 *
 * NEDEN Lookup::Create, CreateForJoin DEGIL:
 * CreateForJoin null anahtarli ogeleri lookup'a HIC almaz. FullJoin'de null
 * anahtarli bir inner ogesi hicbir seyyle eslesmez, AMA eslesmemis satir
 * olarak gorunmelidir. Bu yuzden Create kullanilir; eslesme icin null anahtar
 * yine KULLANILMAZ (asagidaki `$key === null` dali).
 *
 * ESLESEN GRUPLARIN TAKIBI: HashSet<Grouping>.
 *  - Ihtiyac olan sey grubun AITLIGI degil KIMLIGIDIR; bir grup bir kez
 *    eslesirse butun uyeleri eslesmis sayilir.
 *  - Varsayilan EqualityComparer::Default() object'leri referansla
 *    karsilastirdigi icin iki farkli Grouping asla esitlenmez (olculdu:
 *    ayni icerikli iki Grouping → equals false, hash farkli — probe
 *    g5b_hashset).
 *
 * KAE: key DUSER. NULL ANAHTAR: eslesme icin kullanilmaz; null anahtarli
 * dis oge `($o, null)`, null anahtarli ic oge `(null, $i)` satiri uretir.
 *
 * SAYIM: findCount varsayilan null. REVERSED: override YOK (yon-bagimli).
 *
 * CALLABLE IMZASI (DECISIONS 2.28 m1): seciciler yalnizca ($value, $key);
 * resultSelector ($outer|null, $inner|null).
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, mixed>
 */
final class FullJoinIterator implements EnumerableChainInterface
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
        // elementSelector NULL: grubun elemani ogenin KENDISI (bkz. sinif notu).
        $lookup = Lookup::Create(
            $this->inner,
            $this->innerKeySelector,
            null,
            $this->comparer
        );
        $resultSelector = $this->resultSelector;
        $outerKeySelector = $this->outerKeySelector;

        /** Eslesen gruplar: kimlikle takip (HashSet, varsayilan ec = referans). */
        $matched = new HashSet();

        // --- 1. gecis: outer (probe) ---
        foreach ($this->childIterable as $oKey => $oItem) {
            $key = $outerKeySelector($oItem, $oKey);
            // Null anahtar HICBIR SEYLE eslesmez (.NET: key is null ? null : ...).
            $g = $key === null ? null : $lookup->getGrouping($key, false);
            if ($g === null) {
                yield $resultSelector($oItem, null);
                continue;
            }
            $matched->add($g);
            foreach ($g as $elem) {
                yield $resultSelector($oItem, $elem);
            }
        }

        // --- 2. gecis: hic eslesmemis inner gruplari ---
        foreach ($lookup as $grouping) {
            if ($matched->contains($grouping)) {
                continue;
            }
            foreach ($grouping as $elem) {
                yield $resultSelector(null, $elem);
            }
        }
    }

    #endregion iteration
}
