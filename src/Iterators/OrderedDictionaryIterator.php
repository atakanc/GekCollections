<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\OrderedDictionary;
use Iterator;

/**
 * OrderedDictionary'nin LIVE iterator'u (F.14 K-5 — D-D mirasi).
 *
 * CANLI gezinti + VERSION COUNTER: cursor koleksiyonun KENDI canli
 * `_slotKeys`/`_slotValues` tablolarini gezer (snapshot DEGIL — snapshot
 * mutasyonu SESSIZ yutuyordu; karar: phases/F.14 K-5). Her YAPISAL
 * degisiklik (basarili yeni ekleme / remove / clear / removeWhere)
 * `_version` artistirir. OVERWRITE (mevcut anahtarin degerini degistirme)
 * sira/boyut degistirmez → version ARTMAZ (K-4; foreach guvende devam
 * eder). Iterator `rewind()`'de versiyonu kaydeder; `next()` ve `valid()`
 * adimlarinda uyumsuzluk `InvalidOperationException` atar (.NET
 * "collection was modified" semantigi).
 *
 * MODLAR (DictionaryIterator/SortedDictionaryIterator deseni):
 *   Normal     → current = deger, key = GERCEK anahtar (Dictionary paritesi)
 *   OnlyKeys   → current = anahtar, key = in-order indeks
 *   OnlyValues → current = deger, key = in-order indeks
 *
 * ANAHTAR ANLIK GORUNTUSU (motor farki — F.13 K-3 mirasi, dürüst beyan):
 * `_slotKeys` SEYREK (gap'li) int anahtarlidir (slot numaralari `unset`
 * ile bosanir, `_nextSlot` monoton ilerler) — SortedDictionaryIterator'-
 * daki gibi dogrudan index tabanli gezinti YAPILAMAZ.
 *   - PHP internal array pointer'i: ayni sozluk uzerindeki IKI bagimsiz
 *     iterator'i (nested foreach) KIRARDI — reddedildi.
 *   - Generator (HashSet deseni): mutasyonu sessiz yutardi — D-D reddetti.
 * Karar: `rewind()`'te `array_keys()` ile ANAHTAR anlik goruntusu (O(n),
 * C tarafi) + int cursor. Versiyon kontrolu bayatlamayi imkansiz kildigi
 * icin anlik goruntu güvenlidir.
 *
 * SIRA SOZLESMESI: gezinti = EKLEME SIRASI.
 *
 * PHP FOREACH LIMITI (Normal mod): `Iterator::key()` int|string bekler;
 * object/float anahtar PHP foreach'in anahtar slotuna yazilamaz (hata
 * defteri 51: kirilma noktasi array'e donus). Bu sinirlama Dictionary/
 * SortedDictionary'de de vardir. Object/float anahtar icin `getKeys()`
 * (Enumerable akisi) veya `toArray()` (KVP) kullanilir.
 *
 * @template TKey
 * @template TValue
 * @implements Iterator<mixed, mixed>
 *
 * Not: Deger tipi runtime moduna bagli (Normal/OnlyValues→TValue,
 * OnlyKeys→TKey); key tipi de moda bagli (Normal→TKey, digerleri→int).
 * Statik olarak `mixed` en dogru annotation (DictionaryIterator ile ayni).
 */
class OrderedDictionaryIterator implements Iterator, Countable
{
    public const Normal = 1;

    public const OnlyKeys = 2;

    public const OnlyValues = 3;

    #region fields

    /** @var OrderedDictionary<TKey, TValue> */
    protected OrderedDictionary $orderedDictionary;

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
     * `rewind()` anindaki versiyon (K-5).
     * @var int
     */
    protected int $version = 0;

    /**
     * @var int Bir mod sabiti (Normal/OnlyKeys/OnlyValues).
     */
    protected int $mode;

    #endregion fields

    #region ctor

    /**
     * @param OrderedDictionary<TKey, TValue> $orderedDictionary
     * @param int                             $mode
     */
    public function __construct(OrderedDictionary $orderedDictionary, int $mode = self::Normal)
    {
        $this->orderedDictionary = $orderedDictionary;
        $this->mode = $mode;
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
        $this->keys = array_keys($this->orderedDictionary->_slotKeys);
        $this->index = 0;
        $this->version = $this->orderedDictionary->_version;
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
     *
     * Normal/OnlyValues → deger; OnlyKeys → anahtar.
     *
     * @link https://php.net/manual/en/iterator.current.php
     * @return TValue|TKey
     */
    #[\Override]
    public function current(): mixed
    {
        $slotKey = $this->keys[$this->index];
        if ($this->mode === self::OnlyKeys) {
            return $this->orderedDictionary->_slotKeys[$slotKey];
        }
        return $this->orderedDictionary->_slotValues[$slotKey];
    }

    /**
     * Return the key of the current element.
     *
     * Normal → GERCEK anahtar (Dictionary paritesi); OnlyKeys/OnlyValues →
     * in-order indeks.
     *
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed
     */
    #[\Override]
    public function key(): mixed
    {
        if ($this->mode === self::Normal) {
            return $this->orderedDictionary->_slotKeys[$this->keys[$this->index]];
        }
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
        return $this->orderedDictionary->count();
    }

    #endregion Countable

    #region utils

    /**
     * Yapay degisiklik dogrulamasi (K-5).
     *
     * @throws InvalidOperationException versiyon uyumsuzsa
     */
    protected function assertUnmodified(): void
    {
        if ($this->orderedDictionary->_version !== $this->version) {
            throw new InvalidOperationException(
                'Collection was modified; the enumeration operation may not execute.'
            );
        }
    }

    #endregion utils
}
