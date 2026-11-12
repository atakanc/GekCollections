<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Traversable;

/**
 * Ogeleri $size boyutunda parcalara ayiran sarici (Enumerable::chunk motoru).
 *
 * F.27-G2: ESKI OuterIterator + rewind-icinde-generator kurulumu yerine
 * zincir sozlesmesi + IteratorAggregate. Her parca bir `Enumerable`
 * nesnesidir; deger tipi runtime'da belirlenir, bu yuzden deger tarafi
 * `mixed` olarak bildirilir.
 *
 * KEY STRATEJISI (ESKI parite — chunk key URETIR):
 *  - parca anahtari: parca indeksi (0,1,2,...).
 *  - parca ICINDEKI anahtarlar DUSER (ESKI davranis kilidi: probe ile
 *    dogrulandi; ESKI de KvpArrayIterator kursa da Enumerable parca
 *    icerigini 0,1,... reindex ile akitiyordu).
 *
 * KISAYOLLAR:
 *  - findCount: ceil(child / size) — sayim TAM BILINIR (bos akis -> 0).
 *  - reversed : override YOK (null). Motor YON-BAGIMLIDIR: parcalara ayirma
 *    siraya baglidir; ters akis farkli parcalar uretir.
 *
 * @implements EnumerableChainInterface<array-key, Enumerable<mixed>>
 */
final class ChunkIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    private readonly int $size;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, mixed> $iterator
     * @param int                        $size Her parcanin maksimum boyutu
     *
     * @throws ArgumentOutOfRangeException $size 1'den kucukse
     */
    public function __construct(iterable $iterator, int $size)
    {
        if ($size < 1) {
            throw new ArgumentOutOfRangeException(
                'Size must be at least 1.',
                argumentName: 'size'
            );
        }
        $this->setChildIterator($iterator);
        $this->size = $size;
    }

    #endregion ctor

    #region chain

    /**
     * Sayim kisa yolu: ceil(child / size).
     *
     * `intdiv` + kalan kontrolu kullanilir: `ceil()` float dondurur ve
     * `?int` donus tipinde implicit ceirim deprecation'i uretirir.
     */
    #[\Override]
    public function findCount(): ?int
    {
        $cnt = $this->inheritCount();
        if ($cnt === null) {
            return null;
        }

        // Bos akis 0 parca uretir (null DEGIL).
        if ($cnt === 0) {
            return 0;
        }

        $full = intdiv($cnt, $this->size);

        return ($cnt % $this->size === 0) ? $full : $full + 1;
    }

    #endregion chain

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        /** @var list<array{0: array-key, 1: mixed}> $buffer */
        $buffer = [];
        $index = 0;

        foreach ($this->childIterable as $k => $v) {
            $buffer[] = [$k, $v];
            if (count($buffer) === $this->size) {
                yield $index => $this->emit($buffer);
                $buffer = [];
                $index++;
            }
        }

        if ($buffer !== []) {
            yield $index => $this->emit($buffer);
        }
    }

    #endregion IteratorAggregate

    #region utils

    /**
     * Tamponlanmis parcayi yeniden-tuketilebilir bir Enumerable olarak verir.
     *
     * Closure dondurulur (generator DEGIL): Enumerable kaynagi her
     * getIterator()'da yeniden cagirmali ki parca yeniden-tuketilebilir olsun.
     * ESKI parite: parca ici anahtarlar duser (0,1,... reindex).
     *
     * @param list<array{0: array-key, 1: mixed}> $chunk
     *
     * @return Enumerable<mixed>
     */
    private function emit(array $chunk): Enumerable
    {
        return new Enumerable(
            static function () use ($chunk): Traversable {
                foreach ($chunk as $item) {
                    yield $item[1];
                }
            }
        );
    }

    #endregion utils
}
