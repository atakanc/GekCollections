<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\OrderedDictionary;
use Iterator;

/**
 * OrderedDictionary iterator — SNAPSHOT semantics (DECISIONS 4.10).
 *
 * SNAPSHOT GEZINTI: `rewind()` `_slotKeys`/`_slotValues` iceriklerinin
 * ekleme-sirali sikistirilmis goruntulerini (`array_values`, C tarafi
 * O(n)) property'lere atar. PHP copy-on-write sayesinde iterasyon
 * sirasinda koleksiyon degistirilmezse kopya GERCEKLESMEZ; degistirilirse
 * iterator ESKI goruntude devam eder (PHP native array `foreach`
 * semantigi).
 *
 * ESKI KARAR (F.14 K-5: LIVE + version counter) KALDIRILDI. Gerekce:
 * `_version` bir instance property'si ve PHP `==` TUM property'leri
 * karsilastirir → esit icerikli iki OrderedDictionary `_version` farkiyla
 * `==` ile esit cikmiyordu (madde 4.10). OVERWRITE'in version artirmama
 * istisnasi (K-4) de gereksizlesmistir: snapshot zaten deger degisiminden
 * etkilenmez (degerler goruntuye kopyalanmistir).
 *
 * MOTOR NOTU (dürüst beyan): `_slotKeys` SEYREK (gap'li) int anahtarlidir.
 * Eski karar `array_keys()` + canli slot lookup kullaniyordu. Version
 * kalkinca silinen slot lookup'i kirilacagi icin anahtar ve deger
 * listelerinin SIKISTIRILMIS goruntusu alinir — ayni O(n) C tarafi
 * maliyet, gap'siz, silinmeye dayanikli.
 *
 * MODLAR (DictionaryIterator/SortedDictionaryIterator deseni):
 *   Normal     → current = deger, key = GERCEK anahtar (Dictionary paritesi)
 *   OnlyKeys   → current = anahtar, key = in-order indeks
 *   OnlyValues → current = deger, key = in-order indeks
 *
 * SIRA SOZLESMESI: gezinti = EKLEME SIRASI.
 *
 * PHP FOREACH LIMITI (Normal mod): `Iterator::key()` int|string bekler;
 * object/float anahtar PHP foreach'in anahtar slotuna yazilamaz (hata
 * defteri 51). Object/float anahtar icin `getKeys()` (Enumerable akisi)
 * veya `toArray()` (pair listesi) kullanilir.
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
     * `rewind()` anindaki GERCEK anahtarlarin ekleme-sirali sikistirilmis
     * goruntusu (COW — mutasyon olmadikca kopya degildir).
     *
     * @var list<TKey>
     */
    protected array $snapshotKeys = [];

    /**
     * `rewind()` anindaki degerlerin ekleme-sirali sikistirilmis goruntusu
     * (COW).
     *
     * @var list<TValue>
     */
    protected array $snapshotValues = [];

    /**
     * Mevcut konum (0..n-1). `rewind` oncesi -1.
     * @var int
     */
    protected int $index = -1;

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
     * Rewind the Iterator to the first element (goruntuyu yeniden alir).
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void
     */
    #[\Override]
    public function rewind(): void
    {
        $this->snapshotKeys = array_values($this->orderedDictionary->_slotKeys);
        $this->snapshotValues = array_values($this->orderedDictionary->_slotValues);
        $this->index = 0;
    }

    /**
     * Checks if current position is valid (snapshot uzerinde).
     * @link https://php.net/manual/en/iterator.valid.php
     * @return bool
     */
    #[\Override]
    public function valid(): bool
    {
        return $this->index < count($this->snapshotKeys);
    }

    /**
     * Move forward to next element.
     * @link https://php.net/manual/en/iterator.next.php
     * @return void
     */
    #[\Override]
    public function next(): void
    {
        $this->index++;
    }

    /**
     * Return the current element (snapshot'tan).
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
            return $this->snapshotKeys[$this->index];
        }
        return $this->snapshotValues[$this->index];
    }

    /**
     * Return the key of the current element (snapshot'tan).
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
            return $this->snapshotKeys[$this->index];
        }
        return $this->index;
    }

    #endregion Iterator

    #region Countable

    /**
     * Count elements of the underlying collection (canli sayi).
     *
     * Koleksiyonun GUNCEL boyutunu dondurur (rewind'tan bagimsiz);
     * iterasyonun kendisi snapshot gezer.
     *
     * @link https://php.net/manual/en/countable.count.php
     * @return int<0,max>
     */
    #[\Override]
    public function count(): int
    {
        return $this->orderedDictionary->count();
    }

    #endregion Countable
}
