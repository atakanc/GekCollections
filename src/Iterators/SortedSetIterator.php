<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\SortedSet;
use Iterator;

/**
 * SortedSet iterator — SNAPSHOT semantics (DECISIONS 4.10).
 *
 * SNAPSHOT GEZINTI: `rewind()` koleksiyonun o anki `_items` görüntüsünü
 * bir property'ye atar. PHP copy-on-write sayesinde bu atama mutasyon
 * olmadikca O(1)'dir (refcount artar, kopya GERCEKLESMEZ); iterasyon
 * sirasinda koleksiyon degistirilirse PHP yalnizca o an bir kez kopyalar
 * ve iterator ESKI goruntude devam eder. Sonuc: PHP native array `foreach`
 * semantigi — "iterasyon, basladigi andaki görüntüyü gezer; sirasinda
 * mutasyon iterasyona yansimaz."
 *
 * ESKI KARAR (F.12 D-D: LIVE + version counter) KALDIRILDI. Gerekce:
 * `_version` bir instance property'si ve PHP `==` TUM property'leri
 * karsilastirir → esit icerikli iki SortedSet `_version` farkiyla `==`
 * ile ESIK CIKMIYORDU (madde 4.10). Fail-fast yerine PHP'nin dogal
 * snapshot semantigi tercih edildi.
 *
 * SIRALAMA SIRASI: gezinti = SIRALAMA SIRASI (sorted koleksiyonda sira =
 * ozu). `key()` = in-order indeks (0..n-1).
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
     * `rewind()` anindaki `_items` anlik goruntusu (COW — mutasyon
     * olmadikca kopya degildir).
     *
     * @var list<TValue>
     */
    protected array $snapshot = [];

    /**
     * Mevcut konum (in-order indeks). `rewind` oncesi -1.
     * @var int
     */
    protected int $index = -1;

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
     * Rewind the Iterator to the first element (goruntuyu yeniden alir).
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void
     */
    #[\Override]
    public function rewind(): void
    {
        $this->snapshot = $this->sortedSet->_items;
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
        return $this->sortedSet->count();
    }

    #endregion Countable
}
