<?php

namespace Gek\Collections;

use Countable;
use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Iterators\DictionaryIterator;
use Gek\Collections\Utils\CollectionTrait;
use Gek\Collections\Utils\KeyValuePair;
use IteratorAggregate;
use Traversable;

/**
 * Anahtar/deger esli koleksiyon. PHP array'inin (`array<TKey, TValue>`)
 * esitlik-karsilastirici destekli karsiligi.
 *
 * MOTOR (F.11-pre, 2026-10-07): "native array backing" — PHP native
 * array'in KENDISI asil hashtable (C tarafinda, modifiye hashtable).
 * Bu sinifin tablosu = hash int -> kisa zincir (native list) haritasi:
 *   _buckets[$hash] = [ [K1, V1], [K2, V2], ... ]
 *
 * Oge temsili: DUS LIST (flat `[key, value]`; "k"/"v" anahtarli dizi DEGIL).
 * Rehash/expand/load-factor/tombstone YOK — dis tablo PHP'nin kendi
 * buyume stratejisini kullanir (C tarafinda; spike'siz).
 *
 * Semantik (F.7/D2/D3 kararlari, degisiklik YOK):
 *   - addKeyValue: null key ATAR (D3, argumentName 'key');
 *     duplicate ATAR (D2, argumentName 'key').
 *   - tryAddKeyValue: null key -> false; mevcut key -> false (try/catch YOK).
 *   - offsetSet: OVERWRITE (.NET Dictionary indexer sadagati).
 *   - offsetGet: YOKSA `null` (PHP native array ruhu; F.11-pre kullanici
 *     karari — .NET KeyNotFoundException sapmasi bilincli). Null offset
 *     -> `null` (asla atmaz). Null VALUE serbest; varlik ayrimi
 *     containsKey/offsetExists/tryGetValue ile.
 *   - removeByKey: null key ATAR (D3).
 *
 * Generic akis: `new Dictionary(['a' => 1])` PHPStan tarafindan
 * `Dictionary<string, int>` olarak cozulur; `getValues()` =>
 * `EnumerableInterface<int>`, `getKeys()` => `EnumerableInterface<string>`.
 *
 * @template TKey   Anahtarin turu.
 * @template TValue Degerin turu.
 *
 * @implements DictionaryInterface<TKey, TValue>
 * @implements IteratorAggregate<TKey, TValue>
 */
class Dictionary implements DictionaryInterface, IteratorAggregate
{

    use CollectionTrait;

    #region fields

    /**
     * hash int -> zincir (native list, gap'siz). Oge = flat list
     * `[key, value]` (2 elemanli). Zincir hic zaman gap'li kalmaz:
     * removeByKey ya kovayi unset eder ya da array_values ile paketler.
     *
     * @var array<int, array<int, array{0: TKey, 1: TValue}>>
     * @internal
     */
    public array $_buckets = [];

    /**
     * @var int
     * @internal
     */
    public int $_count = 0;

    protected ?EqualityComparerInterface $_comparer = null;

    /**
     * @var EnumerableInterface<mixed>|null
     * Not: DictionaryIterator 3 modda calisir (Normal/OnlyKeys/OnlyValues);
     * deger tipi runtime moduna bagli. Statik olarak `mixed` en dogru.
     */
    protected ?EnumerableInterface $_keys = null;

    /**
     * @var EnumerableInterface<mixed>|null
     * Not: DictionaryIterator 3 modda calisir (Normal/OnlyKeys/OnlyValues);
     * deger tipi runtime moduna bagli. Statik olarak `mixed` en dogru.
     */
    protected ?EnumerableInterface $_values = null;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue>|null $enumerable
     * @param int|null                    $capacity (yeni motorda bilgi
     *                                              amacili; buyuma C
     *                                              tarafinda otomatik).
     *                                              Negatif deger atar.
     * @param EqualityComparerInterface|null $comparer
     * @throws InvalidArgumentException negatif $capacity'de
     */
    public function __construct(?iterable $enumerable = null, ?int $capacity = null, ?EqualityComparerInterface $comparer = null)
    {
        if ($capacity !== null && $capacity < 0) {
            throw new InvalidArgumentException('Capacity must not be negative.', argumentName: 'capacity');
        }
        if ($comparer !== null) {
            $this->_comparer = $comparer;
        }
        if ($enumerable !== null) {
            $this->addRange($enumerable);
        }
    }

    #endregion ctor

    #region DictionaryInterface

    /**
     * @return EqualityComparerInterface
     */
    public function getComparer(): EqualityComparerInterface
    {
        return $this->_comparer ?? EqualityComparer::Default();
    }

    #[\Override]
    public function count(): int
    {
        return $this->_count;
    }

    /**
     * Sozlukteki anahtarlari tembel (lazy) bir akis olarak dondurur.
     *
     * @return EnumerableInterface<TKey>
     */
    #[\Override]
    public function getKeys(): EnumerableInterface
    {
        if ($this->_keys === null) {
            $this->_keys = new Enumerable(new DictionaryIterator($this, DictionaryIterator::OnlyKeys));
        }
        return $this->_keys;
    }

    /**
     * Sozlukteki degerleri tembel (lazy) bir akis olarak dondurur.
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function getValues(): EnumerableInterface
    {
        if ($this->_values === null) {
            $this->_values = new Enumerable(new DictionaryIterator($this, DictionaryIterator::OnlyValues));
        }
        return $this->_values;
    }

    /**
     * Degerler uzerinde LINQ akisi baslatir. Anahtarlara `getKeys()` veya
     * `getIterator()` ile erisilir.
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this->getIterator());
    }

    /**
     * @param mixed $item
     * @return void
     * @throws InvalidArgumentException KVP-disi item'da (argumentName 'item')
     */
    #[\Override]
    public function add(mixed $item): void
    {
        if ($item instanceof KeyValuePair) {
            $this->addKeyValue($item->getKey(), $item->getValue());
            return;
        }
        throw new InvalidArgumentException('Item must be a KeyValuePair.', argumentName: 'item');
    }

    /**
     * @param iterable<TKey, TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $key => $item) {
            $this->addKeyValue($key, $item);
        }
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        $this->_buckets = [];
        $this->_count = 0;
    }

    /**
     * contains = containsKey (mevcut sozlesme; anahtar odakli).
     *
     * @param mixed $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        return $this->containsKey($item);
    }

    /**
     * remove = removeByKey (mevcut sozlesme; anahtar odakli).
     *
     * @param mixed $item
     * @return bool
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        return $this->removeByKey($item);
    }

    /**
     * @param TValue|null $outValues
     * @return bool
     * @throws InvalidArgumentException $key null ise (D3)
     */
    public function removeAndOutValue(mixed $key, &$outValues): bool
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($key);
        $chain = $this->_buckets[$hash] ?? null;
        if ($chain !== null) {
            foreach ($chain as $i => $kvp) {
                if ($comparer->equalsObjects($kvp[0], $key)) {
                    $outValues = $kvp[1];
                    unset($chain[$i]);
                    $this->_count--;
                    if ($chain === []) {
                        unset($this->_buckets[$hash]);
                    } else {
                        $this->_buckets[$hash] = array_values($chain);
                    }
                    return true;
                }
            }
        }
        $outValues = null;
        return false;
    }

    /**
     * @return Traversable<TKey, TValue>&\Iterator
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return new DictionaryIterator($this, DictionaryIterator::Normal);
    }

    /**
     * @param mixed $offset
     * @return bool
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        if ($offset === null) {
            return false;
        }
        return $this->containsKey($offset);
    }

    /**
     * "YOKSA NULL" sozlesmesi (PHP native array ruhu — F.11-pre, 2026-10-07
     * kullanici karari): `$dict['yok']` istisna ATMAZ, `null` doner (native
     * array'in `$arr['yok']` davranisi; tek fark: sessiz, uyarissiz).
     * Varlik ayrimi icin `isset` / `containsKey` / `tryGetValue` mevcut.
     * (.NET `Dictionary` indexer'inda KeyNotFoundException atar; bilincli
     * sapma — PHP tarafinda indexer = null idiomi.)
     *
     * Null offset: null anahtar tablodaki asla bulunamaz (ekleme D3 ile
     * yasak) → `null` doner; ATMAZ (offsetGet asla istisna atmaz).
     *
     * @param mixed $offset
     * @return TValue|null yoksa (veya null value ise) null
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        if ($offset === null) {
            return null;
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($offset);
        $chain = $this->_buckets[$hash] ?? null;
        if ($chain !== null) {
            foreach ($chain as $kvp) {
                if ($comparer->equalsObjects($kvp[0], $offset)) {
                    return $kvp[1];
                }
            }
        }
        return null;
    }

    /**
     * offsetSet = OVERWRITE (.NET Dictionary indexer sadagati; D2/K1).
     *
     * @param mixed $offset
     * @param mixed $value
     * @return void
     * @throws InvalidArgumentException null offset'te (D3)
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->insert($offset, $value, true);
    }

    /**
     * @param mixed $offset
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        $this->removeByKey($offset);
    }

    /**
     * @param mixed $key
     * @param mixed $value
     * @return void
     * @throws InvalidArgumentException null key (D3) / duplicate key (D2)
     */
    #[\Override]
    public function addKeyValue(mixed $key, mixed $value): void
    {
        $this->insert($key, $value, false);
    }

    /**
     * try/catch YOK (K2): null key -> false; mevcut key -> false.
     *
     * @param mixed $key
     * @param mixed $value
     * @return bool
     */
    #[\Override]
    public function tryAddKeyValue(mixed $key, mixed $value): bool
    {
        if ($key === null) {
            return false;
        }
        if ($this->containsKey($key)) {
            return false;
        }
        $this->insert($key, $value, false);
        return true;
    }

    /**
     * @param mixed $key
     * @return bool
     */
    #[\Override]
    public function containsKey(mixed $key): bool
    {
        if ($key === null) {
            return false;
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($key);
        $chain = $this->_buckets[$hash] ?? null;
        if ($chain !== null) {
            foreach ($chain as $kvp) {
                if ($comparer->equalsObjects($kvp[0], $key)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Deger sorgusu (lineer tarama; arayuz metodu DEGIL).
     *
     * @param mixed                          $value
     * @param EqualityComparerInterface|null $comparer
     * @return bool
     */
    public function containsValue(mixed $value, ?EqualityComparerInterface $comparer = null): bool
    {
        $comparer ??= EqualityComparer::Default();
        foreach ($this->_buckets as $chain) {
            foreach ($chain as $kvp) {
                if ($comparer->equalsObjects($kvp[1], $value)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @param mixed $key
     * @return bool
     * @throws InvalidArgumentException $key null ise (D3)
     */
    #[\Override]
    public function removeByKey(mixed $key): bool
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($key);
        $chain = $this->_buckets[$hash] ?? null;
        if ($chain !== null) {
            foreach ($chain as $i => $kvp) {
                if ($comparer->equalsObjects($kvp[0], $key)) {
                    unset($chain[$i]);
                    $this->_count--;
                    if ($chain === []) {
                        unset($this->_buckets[$hash]);
                    } else {
                        // Gap'siz (packed) kalsin: benchmark kaniti (2026-10-06)
                        // — unset + tek array_values, tek silmede en hizarli
                        // temsil; zincir kisa oldugu icin maliyet O(zincir).
                        $this->_buckets[$hash] = array_values($chain);
                    }
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @param mixed     $key
     * @param mixed|null $value Bulunan deger; yoksa null.
     * @return bool
     */
    public function tryGetValue(mixed $key, &$value): bool
    {
        if ($key === null) {
            $value = null;
            return false;
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($key);
        $chain = $this->_buckets[$hash] ?? null;
        if ($chain !== null) {
            foreach ($chain as $kvp) {
                if ($comparer->equalsObjects($kvp[0], $key)) {
                    $value = $kvp[1];
                    return true;
                }
            }
        }
        $value = null;
        return false;
    }

    /**
     * Her girisi (anahtar, deger) cifti olarak `KeyValuePair` seklinde
     * sirali bir listeye cevirir.
     *
     * @return ListInterface<KeyValuePair<TKey, TValue>>
     */
    #[\Override]
    public function toList(): ListInterface
    {
        $list = new ArrayList();
        foreach ($this->_buckets as $chain) {
            foreach ($chain as $kvp) {
                $list->add(new KeyValuePair($kvp[0], $kvp[1]));
            }
        }
        return $list;
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (F.1 sozlesmesi).
     *
     * SOZLESME KARARI (F.1): PHP array anahtari yalnizca `int|string`
     * tasir; `Dictionary` ise object/float/resource dahil her turde
     * anahtar tutabilir. Bu yuzden anahtarlar KORUNAMAZ; her girdi bir
     * `KeyValuePair<TKey, TValue>` olarak sirali (0,1,2,...) int anahtarli
     * diziye donusturulur (.NET `KeyValuePair<K,V>[]` semasi).
     *
     * @return list<KeyValuePair<TKey, TValue>>
     */
    #[\Override]
    public function toArray(): array
    {
        $result = [];
        foreach ($this->_buckets as $chain) {
            foreach ($chain as $kvp) {
                $result[] = new KeyValuePair($kvp[0], $kvp[1]);
            }
        }
        return $result;
    }

    #endregion DictionaryInterface

    #region utils

    /**
     * Insert cekirdegi.
     *
     * @param mixed $key
     * @param mixed $value
     * @param bool  $overwrite true  = offsetSet (mevcutsa degeri yazar)
     *                         false = addKeyValue (mevcutsa ATAR, D2)
     * @return void
     * @throws InvalidArgumentException null key (D3) / (overwrite=false) duplicate (D2)
     */
    protected function insert(mixed $key, mixed $value, bool $overwrite): void
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($key);
        $chain = $this->_buckets[$hash] ?? null;
        if ($chain === null) {
            $this->_buckets[$hash] = [[$key, $value]];
            $this->_count++;
            return;
        }
        // Indeksli deger dongusu (reference foreach YOK — M2).
        foreach ($chain as $i => $kvp) {
            if ($comparer->equalsObjects($kvp[0], $key)) {
                if ($overwrite) {
                    $kvp[1] = $value;
                    $chain[$i] = $kvp;
                    $this->_buckets[$hash] = $chain;
                    return;
                }
                throw new InvalidArgumentException(
                    'An item with the same key has already been added.',
                    argumentName: 'key'
                );
            }
        }
        $chain[] = [$key, $value];
        $this->_buckets[$hash] = $chain;
        $this->_count++;
    }

    #endregion utils
}
