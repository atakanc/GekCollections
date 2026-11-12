<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Bastan N oge alan tembel sarici (Enumerable::take motoru).
 *
 * F.27-G2: ESKI OuterIterator tabanli hali yerine zincir sozlesmesi
 * (EnumerableChainInterface) + IteratorAggregate. Ctor `iterable` kabul
 * eder; zincir dugumleri (WhereIterator gibi IteratorAggregate'ler) child
 * olabilir. `$index` sayaci artik alan degil generator yereli: iki ayri
 * getIterator() cagrisi birbirinin durumunu bozmaz.
 *
 * KISAYOLLAR:
 *  - findCount: min(child, count), count <= 0 ise 0 — sayim TAM BILINIR.
 *  - reversed : override YOK (varsayilan null). Motor YON-BAGIMLIDIR: ters
 *    akista take'in karsiligi takeLast'tir; child'i ters cevmek ayni sonucu
 *    vermez.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class TakeIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** Alinacak oge sayisi. 0 veya negatif ise bos akis uretilir. */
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

    /**
     * Talep edilen oge sayisini dondurur (gozlemlenebilirlik icin).
     */
    public function getTakeCount(): int
    {
        return $this->count;
    }

    #endregion methods

    #region chain

    /**
     * Sayim kisa yolu: min(child, count), negatif count icin 0.
     *
     * Child sayilamiyorsa null doner (notr cevap -> tuketici tam gezer).
     */
    #[\Override]
    public function findCount(): ?int
    {
        if ($this->count <= 0) {
            return 0;
        }
        $cnt = $this->inheritCount();

        return $cnt === null ? null : min($cnt, $this->count);
    }

    #endregion chain

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        if ($this->count <= 0) {
            return;
        }

        $taken = 0;
        foreach ($this->childIterable as $k => $v) {
            if ($taken >= $this->count) {
                return;
            }
            $taken++;
            yield $k => $v;
        }
    }

    #endregion IteratorAggregate
}
