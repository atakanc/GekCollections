<?php

namespace Gek\Collections\Iterators;

use Gek\Collections\Dictionary;
use Gek\Collections\Exceptions\InvalidOperationException;
use Iterator;

/**
 * @template TKey
 * @template TValue
 * @implements Iterator<array-key, mixed>
 *
 * Not: Deger tipi runtime moduna bagli (Normal→TValue, OnlyKeys→TKey,
 * OnlyValues→TValue). Statik olarak `mixed` en dogru annotation.
 *
 * F.11-pre (2026-10-07): yeni "native array backing" motoruna uyarlandi.
 * Tablo = hash int -> kisa zincir (native list); oge = flat list
 * `[key, value]`. Gezinti: bucket sirasiyla ILERI (native array'in
 * insertion sirasi = dis tablo anahtari sirasi); tekil hash'lerde bu,
 * eski Dictionary'nin insertion order gezintisini birebir korur. Cakisma
 * oldugunda (ayni hash, farkli anahtar) sira cerceve icinde kayabilir —
 * gezinti SIRASI sozlesme DEGILDIR (icerik esitligi sozlesmedir; F.5b
 * deseni). Zincir ici sirasi daima insertion order'dur.
 */
class DictionaryIterator implements Iterator
{
    public const Normal = 1;

    public const OnlyKeys = 2;

    public const OnlyValues = 3;

    #region fields

    /** @var Dictionary<TKey, TValue> */
    protected Dictionary $_dictionary;

    /** @var array<int, int>|null bucket hash'leri, insertion sirasinda (snapshot) */
    protected ?array $_bucketKeys = null;

    /** @var int Mevcut bucket indeksi (ileri yon; 0-tabanli). */
    protected int $_bucket = 0;

    /**
     * @var array<int, array{0: mixed, 1: mixed}>|null
     * Mevcut bucket'in zinciri (deger snapshot'i; COW — gezinti sirasindaki
     * tablo degisikliklerini gecikmeli yansitir, asla sonsuz dongu yapmaz).
     */
    protected ?array $_chainCursor = null;

    /** @var int Zincir ici pozisyon (mevcut bucket icin). */
    protected int $_chainPos = 0;

    protected bool $_current = false;

    protected int $_getObjectRetType;

    protected mixed $_currentKey = null;

    protected mixed $_currentValue = null;

    protected int $_index = 0;

    #endregion fields

    #region ctor

    /**
     * @param Dictionary<TKey, TValue> $dictionary
     * @param int $getObjRetType
     */
    public function __construct(Dictionary $dictionary, int $getObjRetType = self::Normal)
    {
        $this->_dictionary = $dictionary;
        $this->_getObjectRetType = $getObjRetType;
    }

    #endregion ctor

    #region Iterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return TKey|TValue
     */
    #[\Override]
    public function current(): mixed
    {
        if (!$this->_current) {
            throw new InvalidOperationException('There is no current entry.');
        }
        if ($this->_getObjectRetType === self::OnlyKeys) {
            return $this->_currentKey;
        }
        return $this->_currentValue;
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->advance();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return TKey|TValue
     */
    #[\Override]
    public function key(): mixed
    {
        if (!$this->_current) {
            throw new InvalidOperationException('There is no current entry.');
        }
        if ($this->_getObjectRetType !== self::Normal) {
            return $this->_index;
        }
        return $this->_currentKey;
    }

    /**
     * Checks if current position is valid
     * @link https://php.net/manual/en/iterator.valid.php
     * @return bool The return value will be casted to boolean and then evaluated.
     * Returns true on success or false on failure.
     */
    #[\Override]
    public function valid(): bool
    {
        return $this->_current;
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->_index = 0;
        $this->_current = false;
        $this->_currentKey = null;
        $this->_currentValue = null;
        $this->_chainCursor = null;
        $this->_chainPos = 0;
        // Snapshot: gezinti sirasindaki silme/ekleme iterator'u etkilemez
        // (bucket hash listesi aninda dondurulur).
        $this->_bucketKeys = array_keys($this->_dictionary->_buckets);
        $this->_bucket = 0;
        $this->advance();
    }

    #endregion Iterator

    #region Countable

    /**
     * Count elements of an object
     * @link https://php.net/manual/en/countable.count.php
     * @return int<0,max> The custom count as an integer.
     */
    public function count(): int
    {
        return $this->_dictionary->count();
    }

    #endregion Countable

    #region utils

    /**
     * Sonraki ogeye ilerler (ileri yon).
     *
     * Not 1: ilk taslaktaki "foreach zincir + return" deseni sonsuz dongu
     * uretiyordu (sonraki advance() ayni bucket'in basina donuyordu).
     * Not 2: duzeltmedeki `while ($this->_bucket < $total)` + `continue`
     * deseni son bucket'in zincirini ASLA yield etmiyordu (increment
     * sonrasindaki while-kontrolu son zinciri atliyordu; sum(1,2)=1 olarak
     * goruldu). Duzeltilmis kontrol sirasi: once mevcut zincir, sonra
     * "bitti mi?" (break), sonra yeni bucket yukle.
     */
    protected function advance(): void
    {
        $buckets = &$this->_dictionary->_buckets;
        $keys = $this->_bucketKeys ?? [];
        $total = count($keys);
        while (true) {
            $chain = $this->_chainCursor;
            if ($chain !== null && $this->_chainPos < count($chain)) {
                $kvp = $chain[$this->_chainPos++];
                $this->_currentKey = $kvp[0];
                $this->_currentValue = $kvp[1];
                $this->_current = true;
                $this->_index++;
                return;
            }
            if ($this->_bucket >= $total) {
                break;
            }
            // Mevcut zincir bitti (veya yoktu) → sonraki bucket.
            $this->_chainCursor = null;
            $this->_chainPos = 0;
            $bucketHash = $keys[$this->_bucket++];
            $this->_chainCursor = $buckets[$bucketHash] ?? null;
        }
        $this->_current = false;
    }

    #endregion utils
}
