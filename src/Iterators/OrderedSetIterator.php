<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\OrderedSet;
use Iterator;

/**
 * OrderedSet iterator — SNAPSHOT semantics (DECISIONS 4.10).
 *
 * SNAPSHOT GEZINTI: `rewind()` `_slots` iceriginin ekleme-sirali deger
 * goruntusunu (`array_values`, C tarafi O(n)) bir property'ye atar. PHP
 * copy-on-write sayesinde iterasyon sirasinda koleksiyon degistirilmezse
 * kopya GERCEKLESMEZ; degistirilirse iterator ESKI goruntude devam eder.
 * Sonuc: PHP native array `foreach` semantigi — "iterasyon, basladigi
 * andaki görüntüyü gezer; sirasinda mutasyon iterasyona yansimaz."
 *
 * ESKI KARAR (F.13 K-3: LIVE + version counter) KALDIRILDI. Gerekce:
 * `_version` bir instance property'si ve PHP `==` TUM property'leri
 * karsilastirir → esit icerikli iki OrderedSet `_version` farkiyla `==`
 * ile esit cikmiyordu (madde 4.10).
 *
 * MOTOR NOTU (dürüst beyan): `_slots` SEYREK (gap'li) int anahtarlidir;
 * dogrudan index gezinti yapilamaz. Eski karar `array_keys()` + canli
 * slot lookup kullaniyordu (version kontrolu bayatlamayi onledigi icin
 * güvenliydi). Version kalkinca silinen slot lookup'i kirilacagi icin
 * degerlerin SIKISTIRILMIS goruntusu (`array_values`) alinir — ayni O(n)
 * C tarafi maliyet, gap'siz, silinmeye dayanikli.
 *
 * SIRA SOZLESMESI (K-6): gezinti = EKLEME SIRASI.
 * `key()` = 0..n-1 indis (K-4 — set'te anlamli anahtar yoktur).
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
     * `rewind()` anindaki degerlerin ekleme-sirali sikistirilmis goruntusu
     * (COW — mutasyon olmadikca kopya degildir).
     *
     * @var list<TValue>
     */
    protected array $snapshot = [];

    /**
     * Mevcut konum (0..n-1). `rewind` oncesi -1.
     * @var int
     */
    protected int $index = -1;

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
     * Rewind the Iterator to the first element (goruntuyu yeniden alir).
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void
     */
    #[\Override]
    public function rewind(): void
    {
        $this->snapshot = array_values($this->orderedSet->_slots);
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
        return $this->index < count($this->snapshot);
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
     * @link https://php.net/manual/en/iterator.current.php
     * @return TValue
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->snapshot[$this->index];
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
        return $this->orderedSet->count();
    }

    #endregion Countable
}
