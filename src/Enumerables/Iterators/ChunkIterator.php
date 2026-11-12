<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Closure;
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
 *  - keySelector verilse  -> parcanin key'i keySelector($chunk, $index)
 *    (F.27-G2b genislemesi; DECISIONS 2.28 madde 1: keySelector dogal
 *    imzasinda ($chunk, $index) alir).
 *  - verilmezse           -> parca indeksi (0,1,2,...) — ESKI parite.
 *  - parca ICINDEKI anahtarlar DUSER (ESKI davranis kilidi: probe ile
 *    dogrulandi; ESKI de KvpArrayIterator kursa da Enumerable parca
 *    icerigini 0,1,... reindex ile akitiyordu). Motorun $preserveKeys
 *    alanı internal kancadir; API yuzeyi (Enumerable::chunk) parca ici
 *    anahtarlari HIC tasimaz — ESKI kilit bunu korur.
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

    private readonly bool $preserveKeys;

    /** @var (callable(Enumerable<mixed>, int): mixed)|null */
    private readonly mixed $keySelector;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, mixed>                         $iterator
     * @param int                                                $size         Her parcanin maksimum boyutu
     * @param bool                                               $preserveKeys Parca icindeki anahtarlari koru (internal kanca; API yuzeyi false)
     * @param (callable(Enumerable<mixed>, int): mixed)|null     $keySelector  Parca anahtari ureteci
     *
     * @throws ArgumentOutOfRangeException $size 1'den kucukse
     */
    public function __construct(
        iterable $iterator,
        int $size,
        bool $preserveKeys = false,
        ?callable $keySelector = null
    ) {
        if ($size < 1) {
            throw new ArgumentOutOfRangeException(
                'Size must be at least 1.',
                argumentName: 'size'
            );
        }
        $this->setChildIterator($iterator);
        $this->size = $size;
        $this->preserveKeys = $preserveKeys;
        $this->keySelector = $keySelector;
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
                yield from $this->emit($buffer, $index);
                $buffer = [];
                $index++;
            }
        }

        if ($buffer !== []) {
            yield from $this->emit($buffer, $index);
        }
    }

    #endregion IteratorAggregate

    #region utils

    /**
     * Tamponlanmis parcayi [anahtar => Enumerable] seklinde verir.
     *
     * Tek elemanli `yield` yerine `yield from`: anahtar uretimi keySelector'a
     * bagli; iki dal (var/yok) tek yerde toplanir. keySelector YOKSA ESKI
     * parite: parca indeksi (0,1,2,...).
     *
     * @param list<array{0: array-key, 1: mixed}> $chunk
     * @param int                                 $index
     *
     * @return Traversable<mixed, Enumerable<mixed>>
     */
    private function emit(array $chunk, int $index): Traversable
    {        $enumerable = new Enumerable($this->createChunkIterator($chunk));
        $fn = $this->keySelector;

        if ($fn === null) {
            yield $index => $enumerable;

            return;
        }

        yield $fn($enumerable, $index) => $enumerable;
    }

    /**
     * Parca icerigini akitan closure uretir.
     *
     * Closure dondurulur (generator DEGIL): Enumerable kaynagi her
     * getIterator()'da yeniden cagirmali ki parca yeniden-tuketilebilir olsun.
     * ESKI parite: parca ici anahtarlar duser (0,1,... reindex); API yuzeyi
     * $preserveKeys'i hic true vermez (internal kanca).
     *
     * @param list<array{0: array-key, 1: mixed}> $chunk
     */
    private function createChunkIterator(array $chunk): Closure
    {
        $preserve = $this->preserveKeys;

        return static function () use ($chunk, $preserve): Traversable {
            foreach ($chunk as $item) {
                if ($preserve) {
                    yield $item[0] => $item[1];

                    continue;
                }
                yield $item[1];
            }
        };
    }

    #endregion utils
}