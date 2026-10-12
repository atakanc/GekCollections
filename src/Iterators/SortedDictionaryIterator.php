<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\SortedDictionary;
use Iterator;

/**
 * SortedDictionary'nin LIVE iterator'i (F.12b K-4 / D-D karari).
 *
 * CANLI gezinti: cursor koleksiyonun KENDI canli `_keys`/`_values`
 * listelerini indeksle gezer (snapshot DEGIL — D-D: snapshot her
 * iterasyonda O(n) kopya uretiyor, .NET'e saptir ve mutasyonu SESSIZ
 * yutuyordu).
 *
 * VERSION COUNTER (D-D): her YAPISAL degisiklik (ekleme / silme / clear)
 * `SortedDictionary::$_version` artistirir. OVERWRITE (mevcut anahtarin
 * degerini degistirme) sira/boyut degistirmez → version ARTMAZ; mevcut
 * oge guvende devam eder. Iterator `rewind()`'de versiyonu kaydeder;
 * `next()`/`valid()` adimlarinda uyumsuzluk `InvalidOperationException`
 * atar (.NET "collection was modified" semantigi).
 *
 * MODLAR (DictionaryIterator deseni):
 *   Normal     → current = deger, key = GERCEK anahtar (Dictionary paritesi)
 *   OnlyKeys   → current = anahtar, key = in-order indeks
 *   OnlyValues → current = deger, key = in-order indeks
 *
 * SIRALAMA SIRASI: gezinti = SIRALAMA SIRASI (anahtar sirasi — sorted
 * koleksiyonda sira = ozu).
 *
 * PHP FOREACH LIMITI (Normal mod): `Iterator::key()` int|string bekler;
 * object/float anahtar PHP foreach'in anahtar slotuna yazilamaz. Bu
 * sinirlama Dictionary'de de vardir (ayni desen). Object/float anahtar
 * icin `getKeys()` (Enumerable akisi) veya `toArray()` (KVP) kullanilir.
 *
 * @template TKey
 * @template TValue
 * @implements Iterator<mixed, mixed>
 *
 * Not: Deger tipi runtime moduna bagli (Normal/OnlyValues→TValue,
 * OnlyKeys→TKey); key tipi de moda bagli (Normal→TKey, digerleri→int).
 * Statik olarak `mixed` en dogru annotation (DictionaryIterator ile ayni).
 */
class SortedDictionaryIterator implements Iterator, Countable
{
    public const Normal = 1;

    public const OnlyKeys = 2;

    public const OnlyValues = 3;

    #region fields

    /** @var SortedDictionary<TKey, TValue> */
    protected SortedDictionary $sortedDictionary;

    /**
     * Mevcut konum (in-order indeks). `rewind` oncesi -1.
     * @var int
     */
    protected int $index = -1;

    /**
     * `rewind()` anindaki versiyon (D-D).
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
     * @param SortedDictionary<TKey, TValue> $sortedDictionary
     * @param int                            $mode
     */
    public function __construct(SortedDictionary $sortedDictionary, int $mode = self::Normal)
    {
        $this->sortedDictionary = $sortedDictionary;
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
        $this->index = 0;
        $this->version = $this->sortedDictionary->_version;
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
        return $this->index < $this->sortedDictionary->count();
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
        if ($this->mode === self::OnlyKeys) {
            return $this->sortedDictionary->_keys[$this->index];
        }
        return $this->sortedDictionary->_values[$this->index];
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
            return $this->sortedDictionary->_keys[$this->index];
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
        return $this->sortedDictionary->count();
    }

    #endregion Countable

    #region utils

    /**
     * Yapay degisiklik dogrulamasi (D-D).
     *
     * @throws InvalidOperationException versiyon uyumsuzsa
     */
    protected function assertUnmodified(): void
    {
        if ($this->sortedDictionary->_version !== $this->version) {
            throw new InvalidOperationException(
                'Collection was modified; the enumeration operation may not execute.'
            );
        }
    }

    #endregion utils
}
