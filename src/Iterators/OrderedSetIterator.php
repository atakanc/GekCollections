<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\OrderedSet;
use Iterator;

/**
 * OrderedSet'in LIVE iterator'u (F.13 K-3 — D-D mirasi).
 *
 * CANLI gezinti + VERSION COUNTER: cursor koleksiyonun KENDI canli
 * `_slots` tablosunu gezer (snapshot DEGIL — snapshot mutasyonu SESSIZ
 * yutuyordu; karar: phases/F.13 K-3). Her yapisal degisiklik (basarili
 * add / remove / clear / removeWhere / set operasyonu) `_version`
 * artistirir. Iterator `rewind()`'de versiyonu kaydeder; `next()` ve
 * `valid()` adimlarinda uyumsuzluk `InvalidOperationException` atar
 * (.NET "collection was modified" semantigi).
 *
 * ANAHTAR ANLIK GORUNTUSU (motor farki — F.13 K-3, dürüst beyan):
 * `_slots` SEYREK (gap'li) int anahtarlidir (slot numaralari `unset` ile
 * bosanir, `_nextSlot` monoton ilerler) — SortedSetIterator'daki gibi
 * dogrudan index tabanli gezinti YAPILAMAZ.
 *   - PHP internal array pointer'i: ayni set uzerindeki IKI bagimsiz
 *     iterator'i (nested foreach) KIRARDI — reddedildi.
 *   - Generator (HashSet deseni): diziyi deger kopyasi olarak gezer ve
 *     versiyon kontrolü tasimadigi icin mutasyonu sessiz yutardi — D-D
 *     tarafindan reddedilen davranis.
 * Karar: `rewind()`'te `array_keys()` ile ANAHTAR anlik goruntusu (O(n),
 * C tarafi) + int cursor. Versiyon kontrolu bayatlamayi imkansiz kildigi
 * icin anlik goruntu güvenlidir; maliyet benchmark'ta olculup README'de
 * raporlanir.
 *
 * SIRA SOZLESMESI (K-6): gezinti = EKLEME SIRASI.
 * `key()` = 0..n-1 indis (K-4 — set'te anlamli anahtar yoktur; HashSet'in
 * "anahtar = hash kodu, sozlesme DEGIL" istisnasina karsin sabit indis).
 *
 * @template TValue
 * @implements Iterator<int, TValue>
 */
class OrderedSetIterator implements Iterator, Countable
{

    #region fields

    /** @var OrderedSet<TValue> */
    protected OrderedSet $orderedSet;

    /**
     * `rewind()` anindaki slot anahtarlari (sira = ekleme sirasi).
     * @var list<int>
     */
    protected array $keys = [];

    /**
     * Mevcut konum (0..n-1). `rewind` oncesi -1.
     * @var int
     */
    protected int $index = -1;

    /**
     * `rewind()` anindaki versiyon (K-3).
     * @var int
     */
    protected int $version = 0;

    #endregion fields

    #region ctor

    /**
     * @param OrderedSet<TValue> $orderedSet
     */
    public function __construct(OrderedSet $orderedSet)
    {
        $this->orderedSet = $orderedSet;
    }

    #endregion ctor

    #region Iterator

    /**
     * Rewind the Iterator to the first element (versiyonu da kaydeder).
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void
     */
    #[\Override]
    public function rewind(): void
    {
        $this->keys = array_keys($this->orderedSet->_slots);
        $this->index = 0;
        $this->version = $this->orderedSet->_version;
    }

    /**
     * Checks if current position is valid (adim basina versiyon dogrulamasi).
     * @link https://php.net/manual/en/iterator.valid.php
     * @return bool
     */
    #[\Override]
    public function valid(): bool
    {
        $this->assertUnmodified();
        return $this->index < count($this->keys);
    }

    /**
     * Move forward to next element (adim basina versiyon dogrulamasi).
     * @link https://php.net/manual/en/iterator.next.php
     * @return void
     */
    #[\Override]
    public function next(): void
    {
        $this->assertUnmodified();
        $this->index++;
    }

    /**
     * Return the current element.
     * @link https://php.net/manual/en/iterator.current.php
     * @return TValue
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->orderedSet->_slots[$this->keys[$this->index]];
    }

    /**
     * Return the key of the current element (0..n-1 indis — K-4).
     * @link https://php.net/manual/en/iterator.key.php
     * @return int
     */
    #[\Override]
    public function key(): int
    {
        return $this->index;
    }

    #endregion Iterator

    #region Countable

    /**
     * Count elements of the collection (canli sayi).
     * @link https://php.net/manual/en/countable.count.php
     * @return int<0,max>
     */
    #[\Override]
    public function count(): int
    {
        return $this->orderedSet->count();
    }

    #endregion Countable

    #region utils

    /**
     * Yapay degisiklik dogrulamasi (K-3).
     *
     * @throws InvalidOperationException versiyon uyumsuzsa
     */
    protected function assertUnmodified(): void
    {
        if ($this->orderedSet->_version !== $this->version) {
            throw new InvalidOperationException(
                'Collection was modified; the enumeration operation may not execute.'
            );
        }
    }

    #endregion utils
}
