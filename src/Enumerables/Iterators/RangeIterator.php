<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use ArrayAccess;
use Countable;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\NotSupportedException;
use Gek\Collections\Iterators\ReversedCopyInterface;
use Iterator;
use Traversable;

/**
 * Sabit aralik ureteci: $start'tan itibaren $count adet tam sayi, $step atlamayla.
 *
 * URETEC, ZINCIR DUGUMU DEGIL: kaynagi yoktur, bu yuzden ctor
 * setChildIterator() CAGIRMAZ. Sonucu:
 *  - findCount() sabittir, child sayimindan bagimsizdir;
 *  - reversed() KOPYA deseniyle (reversedViaClone) CALISMAZ, cunku
 *    devralinacak bir child akis yoktur. Bunun yerine ReversedCopyInterface
 *    uygulanir: ters akis O(1) ve tamponsuz uretilir.
 *
 * MODEL (karar M2): Iterator DEGIL, EnumerableChainInterface
 * (IteratorAggregate). ESKI Iterator modeli gezinme durumunu ($index) kendi
 * alaninda tasidi; ayni nesneyi iki yer sardiginda durum paylasimli oluyor ve
 * ic ice / paralel tuketim SESSIZCE bozuluyordu (self-Iterator RED
 * gerekcesinin ayni kategorisi). getIterator() her cagrida taze generator
 * uretir; durum tasimaz, yeniden-tuketilebilir.
 *
 * SONDAN-EKLEME (lazy): getIterator() degerleri uretir, saklamaz. count()
 * ve offsetGet() aritmetikle cevap verdigi icin akis hic tuketilmeden de
 * boyut ve rastgele erisim mumkundur. Bu, RangeIterator'i buyuk araliklarda
 * (orn. range(1, 10_000_000)) dizi tamponlamaktan ayiran tek nedendir.
 *
 * DEGISTIRILEMEZ: offsetSet/offsetUnset NotSupportedException atar. Degerler
 * hesaplandigi icin saklanacak bir durum zaten yoktur.
 *
 * ANAHTAR SOZLESMESI: hem getIterator() hem reversedCopy() anahtari
 * KONUM (0..count-1) olarak uretir; deger start + konum*step. Ters akista da
 * konum bastan sayilir (ters siranin 0'i, ileri siranin son elemanidir).
 *
 * STEP: varsayilan 1 → start, start+1, ... (ESKI davranis BIREBIR). step<0
 * azalan aralik uretir (start, start-|step|, ...). step===0 ctor'da
 * ArgumentOutOfRangeException (ayni degerin sonsuz tekrari = tuzak; `repeat`
 * zaten o isin adi).
 *
 * OVERFLOW: start + konum*step islemi PHP_INT_MAX'i asarsa sonuc float'a
 * tasir (PHP int→float sessiz koersiyonu + E_WARNING). Bu, step'ten bagimsiz
 * mevcut bir risktir (step'siz offsetGet'te de vardi); step onu kotulestirmez.
 * Pratikte erisilemez ama sonsuz `for` gibi yazimlarda hata mesajinin kaynagi
 * burasi gorunur.
 *
 * @implements EnumerableChainInterface<int, int>
 * @implements ArrayAccess<int, int>
 * @implements AsEnumerableInterface<int>
 */
final class RangeIterator implements EnumerableChainInterface, Countable, ArrayAccess, AsEnumerableInterface, ReversedCopyInterface
{
    use EnumerableChainTrait;

    #region fields

    protected int $start;

    protected int $count;

    protected int $step;

    #endregion fields

    #region ctor

    /**
     * @param int $start Ilk deger.
     * @param int $count Uretilecek eleman sayisi.
     * @param int $step   Adim (varsayilan 1 → birer birer). Negatif azalan aralik.
     *
     * @throws ArgumentOutOfRangeException $count negatifse veya $step sifirsa
     */
    public function __construct(int $start, int $count, int $step = 1)
    {
        if ($count < 0) {
            throw new ArgumentOutOfRangeException('Count cannot be negative.', argumentName: 'count');
        }
        if ($step === 0) {
            throw new ArgumentOutOfRangeException('Step must not be zero.', argumentName: 'step');
        }

        $this->start = $start;
        $this->count = $count;
        $this->step = $step;
    }

    #endregion ctor

    #region Countable

    /**
     * Sayim (Countable) + opsiyonel predicate sayimi (ESKI davranis korundu).
     * count() is O(1) arithmetic; count($fn) goes through asEnumerable
     * count() is O(1) arithmetic; count($fn) goes through asEnumerable
     * predicate sayimina delege eder. Sessiz-yok-sayma OLMASIN: $fn verildigi
     * halde sayi dondurulseydi cagiran YANLIS sonuc alirdi (probe D24: 5 yerine
     * 10 — sessiz yanlislik kategorisi, kabul edilemez).
     *
     * @return int<0,max>
     */
    #[\Override]
    public function count(?callable $fn = null): int
    {
        if ($fn === null) {
            return $this->count;
        }

        return $this->asEnumerable()->count($fn);
    }

    #endregion Countable

    #region ArrayAccess

    /**
     * Konum aralikta mi?
     *
     * Tip kontrolu ZORUNLU: PHP'de `null >= 0` ve `1.5 >= 0` true oldugundan
     * guard olmadan isset($r[null]) ve isset($r[1.5]) YANLIS with true donerdi.
     *
     * @link https://php.net/manual/en/arrayaccess.offsetexists.php
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return is_int($offset) && $offset >= 0 && $offset < $this->count;
    }

    /**
     * Konumdaki deger (start + konum*step).
     *
     * @link https://php.net/manual/en/arrayaccess.offsetget.php
     *
     * @throws ArgumentOutOfRangeException offset aralik disindaysa
     */
    #[\Override]
    public function offsetGet(mixed $offset): int
    {
        if (!is_int($offset) || $offset < 0 || $offset >= $this->count) {
            throw new ArgumentOutOfRangeException('Offset was out of range.', argumentName: 'offset');
        }

        return $this->start + $offset * $this->step;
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

    #region AsEnumerableInterface

    /**
     * @return EnumerableInterface<int>
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this);
    }

    #endregion AsEnumerableInterface

    #region chain

    /**
     * Sayim kurucuda bellidir; hicbir akis tuketilmez.
     *
     * Covariant daraltma: arayuz `?int` bildirir, uretec sayimi daima BILIR
     * clean; the "I don't know" branch does not exist structurally).
     * clean; the "I don't know" branch does not exist structurally).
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
     * DONGU YONU: `$i` count-1'den 0'a AZALIR. Kosul `$i >= 0` olmali;
     * `$i <= 0` yazilirsa $i zaten pozitif oldugu icin govde HIC calismaz
     * ve sessiz bos akis uretilirdi.
     *
     * @return Iterator<int, int>
     */
    #[\Override]
    public function reversedCopy(): Iterator
    {
        $start = $this->start;
        $step = $this->step;

        for ($i = $this->count - 1; $i >= 0; $i--) {
            yield $i => ($start + $i * $step);
        }
    }

    #endregion ReversedCopyInterface

    #region IteratorAggregate

    /**
     * @return Traversable<int, int>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $start = $this->start;
        $cnt = $this->count;
        $step = $this->step;

        for ($i = 0; $i < $cnt; $i++) {
            yield $i => ($start + $i * $step);
        }
    }

    #endregion IteratorAggregate
}
