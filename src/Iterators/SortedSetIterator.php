<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\SortedSet;
use Iterator;

/**
 * SortedSet'in LIVE iterator'i (F.12 D-D karari).
 *
 * CANLI gezinti: cursor koleksiyonun KENDI canli `_items` listesini
 * gezer (snapshot DEGIL — snapshot her iterasyonda O(n) kopya uretiyor,
 * .NET'e saptir ve mutasyonu SESSIZ yutuyordu; karar: phases/F.12).
 *
 * VERSION COUNTER (D-D): her yapisal degisiklik (add/remove/clear/
 * removeWhere) `SortedSet::$_version` artistirir. Iterator `rewind()`'de
 * versiyonu kaydeder; `next()`/`valid()` adimlarinda uyumsuzluk
 * `InvalidOperationException` atar (.NET "collection was modified"
 * semantigi).
 *
 * SIRALAMA SIRASI: gezinti = SIRALAMA SIRASI (sorted koleksiyonda sira
 * = ozu — hash ailesinin "anahtar contract degil" istisnasinin tersi).
 * `key()` = in-order indeks (0..n-1).
 *
 * Iyi huylu istisna (bilincli): `remove(current)` + `next()` pattern'i
 * devam eder — silinen oge zaten gecmiste; kalan ogeler index'e
 * kayar, cursor bir sonraki ogeye isaret etmeye devam eder (PHP
 * array iterasyonunun dogal davranisi; .NET'ten fark: .NET bu durumda
 * da atardi — PHP tarafinda kullanici dostu gevsetme).
 *
 * @template TValue
 * @implements Iterator<int, TValue>
 */
class SortedSetIterator implements Iterator, Countable
{

    #region fields

    /** @var SortedSet<TValue> */
    protected SortedSet $sortedSet;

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

    #endregion fields

    #region ctor

    /**
     * @param SortedSet<TValue> $sortedSet
     */
    public function __construct(SortedSet $sortedSet)
    {
        $this->sortedSet = $sortedSet;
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
        $this->version = $this->sortedSet->_version;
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
        return $this->index < $this->sortedSet->count();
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
        return $this->sortedSet->_items[$this->index];
    }

    /**
     * Return the key of the current element (in-order indeks).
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
        return $this->sortedSet->count();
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
        if ($this->sortedSet->_version !== $this->version) {
            throw new InvalidOperationException(
                'Collection was modified; the enumeration operation may not execute.'
            );
        }
    }

    #endregion utils
}
