<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Bos akisa tek bir varsayilan deger enjekte eden sarici
 * (Enumerable::defaultIfEmpty motoru).
 *
 * F.27-G2: ESKI OuterIterator + `defIndex` durum makinesi yerine zincir
 * sozlesmesi + IteratorAggregate. Generator modeli, bosluk kontrolunu akis
 * sirasinda `$isEmpty` yereliyle yapar; ayri durum alanina gerek kalmaz.
 *
 * KISAYOLLAR:
 *  - findCount: child sayilabilirse (cnt > 0 ? cnt : 1); degilse null.
 *  - reversed : override YOK (null). Motor YON-BAGIMLIDIR.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class DefaultIfEmptyIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    private readonly mixed $defaultValue;

    private readonly mixed $defaultKey;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, mixed> $iterator
     * @param mixed                      $defaultValue
     * @param mixed|null                 $defaultKey
     */
    public function __construct(iterable $iterator, mixed $defaultValue, mixed $defaultKey = null)
    {
        $this->setChildIterator($iterator);
        $this->defaultValue = $defaultValue;
        $this->defaultKey = $defaultKey ?? 0;
    }

    #endregion ctor

    #region chain

    /**
     * Sayim kisa yolu: child sayilabilirse (cnt > 0 ? cnt : 1).
     */
    #[\Override]
    public function findCount(): ?int
    {
        $cnt = $this->inheritCount();
        if ($cnt === null) {
            return null;
        }

        return $cnt > 0 ? $cnt : 1;
    }

    #endregion chain

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        $isEmpty = true;
        foreach ($this->childIterable as $k => $v) {
            $isEmpty = false;
            yield $k => $v;
        }

        if ($isEmpty) {
            yield $this->defaultKey => $this->defaultValue;
        }
    }

    #endregion IteratorAggregate
}
