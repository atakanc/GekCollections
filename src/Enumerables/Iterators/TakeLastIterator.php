<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Countable;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use SeekableIterator;
use Traversable;

/**
 * Sondan N oge alan sarici (Enumerable::takeLast motoru).
 *
 * F.27-G2: ESKI OuterIterator + rewind-icinde-tamponlama + ayri
 * createTempIterator()/yieldFromCurrent() katmanlarindan olusan model yerine
 * generator tabanli zincir dugumu. Eski modelde bug'lar birikmisti (off-by-one
 * hikayeleri dahil); generator modeli ayni isi tek bir ring-buffer dongusuyle
 * yapar.
 *
 * IKI YOL (A/B ile olculdu, 12.11 — G2a B4 kapisi):
 *  0. DIZI NATIVE DILIMI (F.27-G6c-3b) — child dizi ise array_slice ile dogrudan
 *     son N kayit alinir. Hedef modelde dizi child sarmalanmadan yasadigi icin
 *     bu yol Yol 1'in onune gecirildi (olcum: ham dizide takeLast 6.12 -> 0.42 ms;
 *     B4 gerilemesi kapandi).
 *  1. SEEKABLE HIZLI YOLU — child ayni anda SeekableIterator + Countable ise
 *     (dizi kaynakli ArrayIterator, ESKI'nin hizli yoluyla ayni onkosul)
 *     seek(total - n) dogrudan dilim basina atlar: O(n) gezinti YOK. Bu yol
 *     olmadan ham dizide takeLast(1000) 0,85 -> 6,17 ms gerilemis, ESKI'nin
 *     Countable+Seekable kisa yolu kaybedilmisti (bench G2 satiri).
 *  2. RING BUFFER — genel yol: sabit boyutlu diziye yazilir, akis bitince en
 *     eski kaydin bir sonrakinden okunur; bellek O(count), sonsuz akista
 *     calisir. Zincir kaynaklarinda (where/select ciktisi generator) ESKI'ye
 *     karsi USTUN olculdu: where->takeLast 14,75 -> 9,71 ms.
 *
 * KISAYOLLAR:
 *  - findCount: min(child, count), count <= 0 ise 0 — sayim TAM BILINIR.
 *  - reversed : override YOK (null). Motor YON-BAGIMLIDIR.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class TakeLastIterator implements EnumerableChainInterface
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

    public function getTakeCount(): int
    {
        return $this->count;
    }

    #endregion methods

    #region chain

    /**
     * Sayim kisa yolu: min(child, count), negatif count icin 0.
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

    /**
     * Son $count ogeyi ORJINAL SIRADA verir (sinif notu: iki yol).
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        if ($this->count <= 0) {
            return;
        }

        $child = $this->childIterable;

        // --- Yol 0: DIZI native dilimi (F.27-G6c-3b; B4'un dizi karsiligi) ---
        // Hedef modelde dizi child sarmalanmadan yasar (wrap artik dizi ->
        // GeneratorIterator cevmiyor). ArrayIterator'a cevirip seek etmek
        // yerine native array_slice: C dilimi, seek dongusunden de hizli.
        // preserve_keys=true — seek yolu da anahtar koruyordu.
        if (is_array($child)) {
            if ($this->count >= count($child)) {
                yield from $child;
                return;
            }
            yield from array_slice($child, -$this->count, null, true);
            return;
        }

        // --- Yol 1: seekable hizli yolu (ESKI Countable+Seekable kisa yolu) ---
        // foreach YASAK bu daldan sonra: seek konumu foreach'in rewind'iyla
        // sifirlanirdi; dolayisiyla while-valid deseni kullanilir.
        if ($child instanceof SeekableIterator && $child instanceof Countable) {
            $total = $child->count();
            if ($total === 0) {
                return;
            }
            $pos = $total - $this->count;
            if ($pos > 0) {
                $child->seek($pos);
                while ($child->valid()) {
                    yield $child->key() => $child->current();
                    $child->next();
                }
                return;
            }
            // pos <= 0: tum kaynak alinacak, bastan akıt (foreach rewind eder).
        }

        // --- Yol 2: ring buffer (genel yol, O(count) bellek) ---
        /** @var array<int, array{0: array-key, 1: mixed}> $buffer */
        $buffer = [];
        $written = 0;

        foreach ($child as $k => $v) {
            $slot = $written % $this->count;
            $buffer[$slot] = [$k, $v];
            $written++;
        }

        if ($written === 0) {
            return;
        }

        // Dolduysa en eski kayit $written % count slotundadir; oradan basla.
        // Dolmadiysa 0'dan basla ve yalniz $written kadar oku.
        $filled = min($written, $this->count);
        $start = $written >= $this->count ? $written % $this->count : 0;

        for ($i = 0; $i < $filled; $i++) {
            $slot = ($start + $i) % $this->count;
            yield $buffer[$slot][0] => $buffer[$slot][1];
        }
    }

    #endregion IteratorAggregate
}
