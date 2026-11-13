<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\HashSet;
use Traversable;

/**
 * KUME BIRLESIMI (selector'lu): iki akis, keySelector'in urettigi ANAHTAR
 * bakimindan tekillir; SONUC BENZERSIZ.
 *
 * UnionIterator'in selector'lu hali. Karsilastirma degerin kendisine degil,
 * keySelector'in urettigi anahtara gore yapilir; tekillik de bu anahtar
 * uzerinden uygulanir. Birinci akis ONCELIKLIDIR.
 *
 * selector cagrisi ($value, $key) sozlesmesindedir.
 *
 * YON-BAGIMLIDIR: `reversed()` override EDILMEZ (varsayilan null) — bkz.
 * UnionIterator sinif notu.
 *
 * DURUM TASIMAZ: HashSet getIterator() GOVDESINDE kurulur; motor ornegi
 * birden fazla kez okunabilir.
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class UnionByIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var iterable<TKey, TValue> */
    protected iterable $second;

    /** @var callable(TValue, TKey): mixed */
    protected $keySelector;

    protected ?EqualityComparerInterface $equalityComparer;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue> $first  Birinci (oncelikli) akis.
     * @param iterable<TKey, TValue> $second Ikinci akis.
     * @param callable(TValue, TKey): mixed $keySelector
     * @param EqualityComparerInterface|null $equalityComparer
     *        callable KABUL ETMEZ: hash uretimi de gerekir (HashSet).
     */
    public function __construct(
        iterable $first,
        iterable $second,
        callable $keySelector,
        ?EqualityComparerInterface $equalityComparer = null
    ) {
        $this->setChildIterator($first);
        $this->second = $second;
        $this->keySelector = $keySelector;
        $this->equalityComparer = $equalityComparer;
    }

    #endregion ctor

    #region chain

    /**
     * Sayim KISAYOLU YOKTUR (bkz. UnionIterator::findCount).
     *
     * @return null daima null
     */
    #[\Override]
    public function findCount(): ?int
    {
        return null;
    }

    #endregion chain

    #region iteration

    /**
     * @return Traversable<TKey, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $keySelector = $this->keySelector;
        $seen = new HashSet(null, $this->equalityComparer);

        foreach ($this->childIterable as $k => $v) {
            if ($seen->addSet($keySelector($v, $k))) {
                yield $k => $v;
            }
        }

        foreach ($this->second as $k => $v) {
            if ($seen->addSet($keySelector($v, $k))) {
                yield $k => $v;
            }
        }
    }

    #endregion iteration
}
