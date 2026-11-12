<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * skip + take bilesiminin TEK GECISLI hali (SQL OFFSET/LIMIT karsiligi).
 *
 * F.27-G2: ESKI hali PHP SPL `LimitIterator`'a devrediyordu. NEDEN AYRI
 * MOTOR:
 *  - `skip($s)->take($t)` iki ayri zincir halkasi ve iki sayac uretir;
 *    `findCount` zincirin tepesindeki `take` child'inin sayisini bilemedigi
 *    icin null'a duser. Bu motor hem tek dongude hem atlar hem sayar, hem
 *    de sayimi TAM olarak bilir.
 *  - SPL `LimitIterator` negatif offset'te ValueError, maxlen=0'da
 *    OutOfBoundsException atiyordu; kopyanin/kitabin sayi sozlesmesi
 *    "negatif -> 0 gibi davranir" (istisna DEGIL). SPL ayni zamanda
 *    zincir sozlesmesini (findCount/reversed) tasimiyordu.
 *
 * $take icin -1 sinirsiz demektir (limit($s) = skip($s)).
 *
 * KISAYOLLAR:
 *  - findCount: max(min(child - skip, take), 0); take<0 ise max(child-skip,0).
 *  - reversed : override YOK (null). Motor YON-BAGIMLIDIR.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class LimitIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    private readonly int $skip;

    /** -1 sinirsiz. */
    private readonly int $take;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, mixed> $iterator
     * @param int                        $skip Atlanacak oge sayisi (negatif -> 0)
     * @param int                        $take Alinacak oge sayisi; -1 sinirsiz
     */
    public function __construct(iterable $iterator, int $skip, int $take = -1)
    {
        $this->setChildIterator($iterator);
        $this->skip = max($skip, 0);
        $this->take = $take;
    }

    #endregion ctor

    #region methods

    public function getSkipCount(): int
    {
        return $this->skip;
    }

    /**
     * @return int -1 sinirsiz
     */
    public function getTakeCount(): int
    {
        return $this->take;
    }

    #endregion methods

    #region chain

    /**
     * Sayim kisa yolu: araligin gercek uzunlugu.
     *
     * take < 0 (sinirsiz) ise: max(child - skip, 0).
     * aksi halde              : max(min(child - skip, take), 0).
     */
    #[\Override]
    public function findCount(): ?int
    {
        $cnt = $this->inheritCount();
        if ($cnt === null) {
            return null;
        }
        $remaining = max($cnt - $this->skip, 0);

        return $this->take < 0 ? $remaining : max(min($remaining, $this->take), 0);
    }

    #endregion chain

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        // take === 0 -> bos akis (skip ne olursa olsun).
        if ($this->take === 0) {
            return;
        }

        $skipped = 0;
        $taken = 0;

        foreach ($this->childIterable as $k => $v) {
            if ($skipped < $this->skip) {
                $skipped++;
                continue;
            }
            if ($this->take >= 0 && $taken >= $this->take) {
                return;
            }
            $taken++;
            yield $k => $v;
        }
    }

    #endregion IteratorAggregate
}
