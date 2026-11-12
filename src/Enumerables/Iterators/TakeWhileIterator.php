<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Kosul false olana kadar oge alan tembel sarici (Enumerable::takeWhile motoru).
 *
 * F.27-G2: ESKI OuterIterator tabanli hali yerine zincir sozlesmesi +
 * IteratorAggregate. ESKI `valid()` govdesi predicate'i `($current, $key,
 * $iterator)` ile cagirmisti; yeni sozlesme (DECISIONS 2.28 madde 1)
 * `($value, $key)` iki parametredir.
 *
 * ILK OGE KOSULU: predicate ilk elemanda false verirse akis HIC baslamaz
 * (.NET TakeWhile ile ayni). Kosul bir kez false oldugunda akis durur.
 *
 * KISAYOLLAR:
 *  - findCount: override YOK (null). Eleme yaptigi icin sayim bilinemez.
 *  - reversed : override YOK (null). Motor YON-BAGIMLIDIR.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class TakeWhileIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var (callable(mixed, mixed): bool) */
    private readonly mixed $predicate;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, mixed>         $iterator
     * @param (callable(mixed, mixed): bool)     $predicate
     */
    public function __construct(iterable $iterator, callable $predicate)
    {
        $this->setChildIterator($iterator);
        $this->predicate = $predicate;
    }

    #endregion ctor

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        $fn = $this->predicate;

        foreach ($this->childIterable as $k => $v) {
            if (!$fn($v, $k)) {
                return;
            }
            yield $k => $v;
        }
    }

    #endregion IteratorAggregate
}
