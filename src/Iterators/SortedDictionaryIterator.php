<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\SortedDictionary;
use Iterator;

/**
 * SortedDictionary iterator — SNAPSHOT semantics (DECISIONS 4.10).
 *
 * SNAPSHOT GEZINTI: `rewind()` `_keys`/`_values` listesinin o anki
 * goruntusunu property'lere atar (PHP copy-on-write — mutasyon olmadikca
 * O(1), kopya gerceklesmez). Iterasyon sirasinda koleksiyon degistirilirse
 * iterator ESKI goruntude devam eder (PHP native array `foreach` semantigi;
 * madde 4.10).
 *
 * ESKI KARAR (F.12b K-4 / D-D: LIVE + version counter) KALDIRILDI —
 * `_version` property'si `==` esitligini bozuyordu (madde 4.10).
 *
 * MODLAR (DictionaryIterator deseni):
 *   Normal     → current = deger, key = GERCEK anahtar (Dictionary paritesi)
 *   OnlyKeys   → current = anahtar, key = in-order indeks
 *   OnlyValues → current = deger, key = in-order indeks
 *
 * SIRALAMA SIRASI: gezinti = SIRALAMA SIRASI (anahtar sirasi).
 *
 * PHP FOREACH LIMITI (Normal mod): `Iterator::key()` int|string bekler;
 * object/float anahtar PHP foreach'in anahtar slotuna yazilamaz. Object/
 * float anahtar icin `getKeys()` (Enumerable akisi) veya `toArray()` (pair listesi).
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
     * `rewind()` anindaki `_keys` anlik goruntusu (COW).
     * @var list<TKey>
     */
    protected array $snapshotKeys = [];

    /**
     * `rewind()` anindaki `_values` anlik goruntusu (COW).
     * @var list<TValue>
     */
    protected array $snapshotValues = [];

    /**
     * Mevcut konum (in-order indeks). `rewind` oncesi -1.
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
     * Rewind the Iterator to the first element (goruntuyu yeniden alir).
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void
     */
    #[\Override]
    public function rewind(): void
    {
        $this->snapshotKeys = $this->sortedDictionary->_keys;
        $this->snapshotValues = $this->sortedDictionary->_values;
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
     * @link https://php.net/manual/en/countable.count.php
     * @return int<0,max>
     */
    #[\Override]
    public function count(): int
    {
        return $this->sortedDictionary->count();
    }

    #endregion Countable
}
