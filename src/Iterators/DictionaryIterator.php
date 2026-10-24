<?php

namespace Gek\Collections\Iterators;

use Countable;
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
 * F.11-pre.3 (2026-10-07): "ikili katman" motoruna uyarlandi.
 * Tablo = `_data[hash]` (tekil `[k,v]` slotu VEYA ChainSentinel) +
 * `_chains[hash]` (sentinel'li hash'lerin kisa zincirleri). Gezinti: bucket
 * sirasiyla ILERI (native array'in insertion sirasi = dis tablo anahtari
 * sirasi). Tekil slotlar dogrudan yield edilir; sentinel'li bucket'larda
 * zincir tek atilda (zincir sirasiyla) gezilir. Cakisma yokken (pratikte
 * her zaman) gezinti birebir insertion order'dur; cakisma oldugunda
 * sira cerceve icinde kayabilir — gezinti SIRASI sozlesme DEGILDIR
 * (icerik esitligi sozlesmedir; F.5b deseni). Zincir ici sirasi daima
 * insertion order'dur.
 */
class DictionaryIterator implements Iterator, Countable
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
     * @var list<array{0: mixed, 1: mixed}>|null
     * Mevcut bucket'in zinciri (sentinel'li bucket icin; deger snapshot'i).
     * Tekil slotlar bu alana YAZILMAZ — dogrudan yield edilir. Gezinti
     * sirasindaki tablo degisikliklerini gecikmeli yansitir, asla sonsuz
     * dongu yapmaz.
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
        $this->_bucketKeys = array_keys($this->_dictionary->_data);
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
    #[\Override]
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
        $data = &$this->_dictionary->_data;
        $chains = &$this->_dictionary->_chains;
        $keys = $this->_bucketKeys ?? [];
        $total = count($keys);
        while (true) {
            // (1) Mevcut zincirde kaldiyorsa oradan devam.
            $chain = $this->_chainCursor;
            if ($chain !== null && $this->_chainPos < count($chain)) {
                $kvp = $chain[$this->_chainPos++];
                $this->_currentKey = $kvp[0];
                $this->_currentValue = $kvp[1];
                $this->_current = true;
                $this->_index++;
                return;
            }
            $this->_chainCursor = null;
            // (2) Bitti mi?
            if ($this->_bucket >= $total) {
                break;
            }
            // (3) Yeni bucket.
            $bucketHash = $keys[$this->_bucket++];
            $slot = $data[$bucketHash] ?? null;
            if ($slot === null) {
                // Stale (gezinti sirasinda silinmis) — atla.
                continue;
            }
            if (is_array($slot)) {
                // TEKIL slot: dogrudan yield (zincir kursoru yok).
                $this->_currentKey = $slot[0];
                $this->_currentValue = $slot[1];
                $this->_current = true;
                $this->_index++;
                return;
            }
            // Sentinel: zinciri yukle (1+ oge; settleChain ile 1 oge
            // zincir asla kalmaz ama snapshot tutarli). 
            $this->_chainCursor = $chains[$bucketHash] ?? null;
            $this->_chainPos = 0;
        }
        $this->_current = false;
    }

    #endregion utils
}
