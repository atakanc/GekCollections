<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use ArrayAccess;
use Countable;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\NotSupportedException;
use Gek\Collections\Iterators\ReversedCopyInterface;
use Iterator;
use Traversable;

/**
 * Sabit deger tekrarlayici: ayni $value'yi $count adet yayar.
 *
 * URETEC, ZINCIR DUGUMU DEGIL: kaynagi yoktur, bu yuzden ctor
 * setChildIterator() CAGIRMAZ. Sonucu:
 *  - findCount() sabittir, child sayimindan bagimsizdir;
 *  - reversed() KOPYA deseniyle (reversedViaClone) CALISMAZ, cunku
 *    devralinacak bir child akis yoktur. Bunun yerine ReversedCopyInterface
 *    uygulanir: ters akis O(1) ve tamponsuz uretilir.
 *
 * MODEL (F.27-G6d, karar K3 — RangeIterator G6c-2b M2 paritesi): Iterator
 * DEGIL, EnumerableChainInterface (IteratorAggregate). ESKI Iterator modeli
 * gezinme durumunu ($index) kendi alaninda tasidi; ayni nesneyi iki yer
 * sardiginda durum paylasimli oluyor ve ic ice / paralel tuketim SESSIZCE
 * bozulabilirdi (madde 4.12 self-Iterator RED gerekcesinin ayni kategorisi;
 * RepeatIterator, RangeIterator'da kapanan mutable-index bug'unun kardesiydi).
 * getIterator() her cagrida taze generator uretir; durum tasimaz,
 * yeniden-tuketilebilir.
 *
 * SONDAN-EKLEME (lazy): getIterator() degerleri uretir, saklamaz. count() ve
 * offsetGet() aritmetikle cevap verdigi icin akis hic tuketilmeden de boyut
 * ve rastgele erisim mumkundur.
 *
 * DEGISTIRILEMEZ: offsetSet/offsetUnset NotSupportedException atar. Degerler
 * sabit oldugu icin saklanacak bir durum zaten yoktur.
 *
 * ANAHTAR SOZLESMESI: hem getIterator() hem reversedCopy() anahtari
 * KONUM (0..count-1) olarak uretir; deger her konumda $value. Ters akista da
 * konum bastan sayilir (ters siranin 0'i, ileri siranin son elemanidir) —
 * tekrarlayicida deger sabit oldugundan ters/ileri tek fark anahtar sirasidir.
 *
 * SINIR SOZLESMESI (K1 — ESKI BUG duzeltmesi): offsetGet/offsetExists
 * araligi [0, count-1]'dir ve yalnizca INT offset kabul eder. ESKI kod
 * `$offset <= 0 || $offset > $this->count` diyordu: offsetGet(0) YANLISLIKLA
 * atiyordu (0 meşru indekstir) ve offsetGet(count) ATMALIYDI (aralik disi);
 * ayrica tip kontrolu olmadigi icin offsetGet(1.5)/offsetGet(true) deger
 * donduruyor, offsetExists(null)/offsetExists(1.5) YANLIS true donduruyordu
 * (PHP'de `null >= 0` ve `1.5 >= 0` true'dur). Kalip RangeIterator ile
 * birebirdir (is_int korumasi + [0, count) araligi).
 *
 * NEGATIF COUNT (K2 — C1 paritesi): ctor'da ArgumentOutOfRangeException.
 * ESKI kod sessiz geciyordu: repeat('x', -1)->count() → -1 (docblock
 * int<0,max> yalan) ve akis sessiz bos — "yanlis sonuc" kategorisi.
 *
 * @template TValue
 *
 * @implements EnumerableChainInterface<int, TValue>
 * @implements ArrayAccess<int, TValue>
 */
final class RepeatIterator implements EnumerableChainInterface, Countable, ArrayAccess, ReversedCopyInterface
{
    use EnumerableChainTrait;

    #region fields

    protected mixed $value;

    protected int $count;

    #endregion fields

    #region ctor

    /**
     * @param TValue $value Tekrarlanacak deger.
     * @param int    $count Tekrar sayisi (0 serbest; negatif ctor'da reddedilir).
     *
     * @throws ArgumentOutOfRangeException $count negatifse
     */
    public function __construct(mixed $value, int $count)
    {
        if ($count < 0) {
            throw new ArgumentOutOfRangeException('Count cannot be negative.', argumentName: 'count');
        }

        $this->value = $value;
        $this->count = $count;
    }

    #endregion ctor

    #region Countable

    /**
     * Sayim O(1) aritmetik (count ctor'da dogrulanmistir).
     *
     * @return int<0,max>
     */
    #[\Override]
    public function count(): int
    {
        return $this->count;
    }

    #endregion Countable

    #region ArrayAccess

    /**
     * Konum aralikta mi?
     *
     * Tip kontrolu ZORUNLU: PHP'de `null >= 0` ve `1.5 >= 0` true oldugundan
     * guard olmadan isset($r[null]) ve isset($r[1.5]) YANLIS with true donerdi
     * (K1 — ESKI BUG duzeltmesi; kalip RangeIterator ile birebir).
     *
     * @link https://php.net/manual/en/arrayaccess.offsetexists.php
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return is_int($offset) && $offset >= 0 && $offset < $this->count;
    }

    /**
     * Konumdaki deger (her konumda $value).
     *
     * ESKI BUG duzeltmesi (K1): guard `$offset <= 0 || $offset > count`
     * idi → offsetGet(0) yanlislikla atiyor, offsetGet(count) atmiyordu.
     * Dogru aralik [0, count-1] + is_int (RangeIterator paritesi).
     *
     * @return TValue
     *
     * @throws ArgumentOutOfRangeException offset aralik disindaysa veya int degilse
     *
     * @link https://php.net/manual/en/arrayaccess.offsetget.php
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        if (!is_int($offset) || $offset < 0 || $offset >= $this->count) {
            throw new ArgumentOutOfRangeException('Offset was out of range.', argumentName: 'offset');
        }

        return $this->value;
    }

    /**
     * @throws NotSupportedException her zaman (degistirilemez)
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new NotSupportedException('This collection does not support modification.');
    }

    /**
     * @throws NotSupportedException her zaman (degistirilemez)
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        throw new NotSupportedException('This collection does not support removing elements.');
    }

    #endregion ArrayAccess

    #region chain

    /**
     * Sayim kurucuda bellidir; hicbir akis tuketilmez.
     *
     * Covariant daraltma: arayuz `?int` bildirir, uretec sayimi daima BILIR
     * (negatif ctor'da reddedilir) → `int` (RangeIterator emsali).
     */
    #[\Override]
    public function findCount(): int
    {
        return $this->count;
    }

    #endregion chain

    #region ReversedCopyInterface

    /**
     * Ters akis: son konumdan ilk konuma. Tamponsuz ve O(1) bellek.
     *
     * ESKI BUG duzeltmesi (K4): eski createReversed() govdesi
     * `$this->offsetGet($i)` cagiriyordu ve offsetGet(0) atiyordu →
     * `repeat(...)->reverse()` HEMEN THROW veriyordu (canli bug, probe R5).
     * Deger sabit oldugu icin offsetGet'e DOLANMANA gerek yok: dogrudan
     * yield (RangeIterator kalibi).
     *
     * @return Iterator<int, TValue>
     */
    #[\Override]
    public function reversedCopy(): Iterator
    {
        $value = $this->value;

        for ($i = $this->count - 1; $i >= 0; $i--) {
            yield $i => $value;
        }
    }

    #endregion ReversedCopyInterface

    #region IteratorAggregate

    /**
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $value = $this->value;
        $cnt   = $this->count;

        for ($i = 0; $i < $cnt; $i++) {
            yield $i => $value;
        }
    }

    #endregion IteratorAggregate
}
