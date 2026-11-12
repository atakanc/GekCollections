<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Sondan N oge atlayan sarici (Enumerable::skipLast motoru).
 *
 * F.27-G2: ESKI hali `OuterIterator` idi ve `rewind()` icinde Countable
 * olmayan kaynagin TAMAMINI `KvpArrayIterator`'e tamponluyordu. Yeni model
 * N-oge GECIKMELI kuyruk kullanir: bellek O(N), sonsuz akista calisir.
 *
 * ALGORITMA (N-oge gecikmeli kuyruk): her yeni eleman geldiginde kuyruktan
 * cikan (N adim onceki) eleman yield edilir. Akis M elemanda biterse son N
 * eleman hic yield edilmemis olur — yani tam olarak "son N atilir".
 *
 * KISAYOLLAR:
 *  - findCount: max(child - count, 0) — sayim TAM BILINIR.
 *  - reversed : override YOK (null). Motor YON-BAGIMLIDIR.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class SkipLastIterator implements EnumerableChainInterface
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
        // skipLast(0) hicbir sey atmaz; ayni sirayla gecir.
        if ($this->count <= 0) {
            yield from $this->childIterable;
            return;
        }

        /** @var array<int, array{0: array-key, 1: mixed}> $buffer */
        $buffer = [];
        $written = 0;

        foreach ($this->childIterable as $k => $v) {
            $slot = $written % $this->count;
            if ($written >= $this->count) {
                // Kuyruktan cikan N-adim-onceki eleman artik guvende: atilmaz.
                yield $buffer[$slot][0] => $buffer[$slot][1];
            }
            $buffer[$slot] = [$k, $v];
            $written++;
        }
        // Akis bitti: buffer'daki (en son en fazla N) eleman hic yield
        // edilmedi, yani atilmis oldu.
    }

    #endregion IteratorAggregate
}
