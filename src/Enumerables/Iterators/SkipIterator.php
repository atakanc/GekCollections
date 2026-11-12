<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Bastan N oge atlayan tembel sarici (Enumerable::skip motoru).
 *
 * F.27-G2: ESKI OuterIterator tabanli hali yerine zincir sozlesmesi +
 * IteratorAggregate. ESKI `valid()` govdesi `while` icinde `next()`
 * cagrirarak yan-etki tasiyordu; generator modeli bunu yapisal olarak
 * imkansiz kilar.
 *
 * KISAYOLLAR:
 *  - findCount: max(child - count, 0) — sayim TAM BILINIR.
 *  - reversed : override YOK (null). Motor YON-BAGIMLIDIR: ters akista
 *    skip'in karsiligi takeLast'tir.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class SkipIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    private readonly int $count;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, mixed> $iterator
     */
    public function __construct(iterable $iterator, int $count)
    {
        $this->setChildIterator($iterator);
        $this->count = $count;
    }

    #endregion ctor

    #region methods

    public function getSkipCount(): int
    {
        return $this->count;
    }

    #endregion methods

    #region chain

    /**
     * Sayim kisa yolu: max(child - count, 0).
     */
    #[\Override]
    public function findCount(): ?int
    {
        if ($this->count <= 0) {
            return $this->inheritCount();
        }
        $cnt = $this->inheritCount();

        return $cnt === null ? null : max($cnt - $this->count, 0);
    }

    #endregion chain

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        if ($this->count <= 0) {
            yield from $this->childIterable;
            return;
        }

        $skipped = 0;
        foreach ($this->childIterable as $k => $v) {
            if ($skipped < $this->count) {
                $skipped++;
                continue;
            }
            yield $k => $v;
        }
    }

    #endregion IteratorAggregate
}
