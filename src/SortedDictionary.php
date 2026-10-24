<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections;

use Countable;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Iterators\SortedDictionaryIterator;
use Gek\Collections\Utils\KeyValuePair;
use IteratorAggregate;
use Traversable;

/**
 * Sirlanmis anahtarli, benzersiz anahtarli anahtar/deger sozlugu.
 * .NET SortedDictionary<TKey,TValue> karsiligi.
 *
 * MOTOR (F.12b K-1, kullanici onayli): `SortedSet` ile AYNI motor —
 * sirali native array + binary search (F.12 D-E). Iki paralel liste
 * (Struct-of-Arrays):
 *   _keys[i]   = i. anahtar (comparer sirasinda, gap'siz)
 *   _values[i] = ayni girdinin degeri (indeks-hizali)
 * INVARIANT: _keys daima sirali; count(_keys) === count(_values); her i
 * icin _keys[i] <-> _values[i] ayni girdi. Tum mutasyonlar TEK NOKTADAN
 * (insertAt / removeAt / buildFromIterable) gecer — hiza invariant'i
 * disaridan kirilamaz.
 *
 * NEDEN native assoc array DEGIL: PHP array anahtari yalnizca int|string
 * tasir; SortedDictionary object/float/resource anahtar + custom
 * comparer destekler (varlik sebebi). NEDEN list<KeyValuePair> DEGIL:
 * iki duz native array = ogeler icin SIFIR object allocation (F.12
 * bellek kaniti: array 41.9 B/oge vs object-node 83.9 B/oge).
 *
 * SIRALAMA VE ESITLIK (K-2 / D-B): `ComparerInterface`. Esitlik =
 * `compare() === 0` (tek kademeli). Default comparer: `Comparer::invariant()`
 * (ICU root 'und' — deterministik, platform/lokal bagimsiz). Pratik sonucu:
 * `1` int / `1.0` float / `"1"` string AYNI anahtar (invariant <=> sayisal
 * esitligi) — ctor dedup YALNIZCA comparer ile yapilir.
 *
 * CTOR COMPARER KURALI (madde 2.11 — D-C'nin daraltilmis hali, DECISIONS):
 * siralama tarafinda ctor `ComparerInterface|callable` kabul eder; gelen
 * callable otomatik CallableComparer'a sarilir (sarmalama onceligi: once
 * instanceof ComparerInterface, sonra is_callable). Callable ile kurulan
 * koleksiyon SERILESTIRILEMEZ (CallableComparer::__serialize ->
 * NotSupportedException, madde 3.9); serilestirme gerektiren kullanim
 * icin adlandirilmis ComparerInterface sinifi yazin.
 *
 * NULL ANAHTAR (K-7 / D3): sozlukte anahtar null OLAMAZ (SortedSet'in
 * "null uye izinli" davranisindan bilincli sapma — bu bir SOZLUK).
 * addKeyValue/removeByKey/removeByKeyAndOutValue null'da ATAR; containsKey/
 * offsetGet/offsetExists/tryAddKeyValue/tryGetValue null'da ATMaz
 * (false/null).
 *
 * GEZINTI (madde 4.10): SNAPSHOT iterator — foreach basladigi andaki
 * görüntüyü gezer; iterasyon sirasinda yapisal degisiklik
 * (ekleme/silme/clear) iterasyona YANSIMAZ (PHP native array semantigi).
 * Eski LIVE + version counter karari kaldirildi: `_version` property'si
 * PHP `==` esitligini bozuyordu. Overwrite (mevcut anahtarin degerini
 * degistirme) zaten snapshot'i etkilemez. Iterasyon = SIRALAMA
 * SIRASI (anahtar sirasi). Normal modda `key()` = GERCEK anahtar
 * (Dictionary paritesi); object/float anahtar PHP foreach limitine tabi
 * (Dictionary ile ayni sinirlama — object anahtar icin getKeys/toArray).
 *
 * MALEFET BEYANI (README'ye): insert/remove buyuk N'de pahalidir (O(n)
 * memmove, 2× — keys + values). "Build-once, oku/gez/ara" is yuku icin
 * optimize siralamali sozluk; churn agirlikli is yuku icin Dictionary
 * (hash ailesi) uygun alettir.
 *
 * @template TKey   Anahtarin turu.
 * @template TValue Degerin turu.
 *
 * @implements DictionaryInterface<TKey, TValue>
 * @implements IteratorAggregate<TKey, TValue>
 */
class SortedDictionary implements DictionaryInterface, IteratorAggregate
{

    #region fields

    /**
     * Motor: sirali anahtar listesi (comparer sirasinda, gap'siz).
     *
     * @var list<TKey>
     * @internal
     */
    public array $_keys = [];

    /**
     * Motor: _keys ile indeks-hizali deger listesi.
     *
     * @var list<TValue>
     * @internal
     */
    public array $_values = [];

    /**
     * @var ComparerInterface
     * @internal
     */
    public ComparerInterface $_comparer;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue>|null $items    sort-once kurulur (K-8).
     * @param ComparerInterface|callable|null $comparer `Comparer::invariant()`
     *                                              varsayilan (K-2). Callable
     *                                              verilirse otomatik
     *                                              CallableComparer'a sarilir
     *                                              (madde 2.11; callable ile
     *                                              kurulan sozluk
     *                                              serilestirilemez).
     * @throws InvalidArgumentException null anahtar (K-7/D3) / duplicate anahtar (D2)
     */
    public function __construct(?iterable $items = null, ComparerInterface|callable|null $comparer = null)
    {
        $this->_comparer = Comparer::normalize($comparer, Comparer::invariant());
        if ($items === null) {
            return;
        }
        $this->buildFromIterable($items);
    }

    #endregion ctor

    #region utils

    /**
     * Binary search cekirdegi (yalnizca _keys uzerinde; SortedSet'ten miras).
     *
     * @param TKey $key
     * @return int Bulunduyse index (>=0); bulunamadiysa `-insertionPoint - 1`
     *             (insertionPoint = anahtarin sirali yerlesmesi gereken konum).
     *             Bulundurma VE ekleme ayni aramayi paylasir.
     */
    protected function findSlot(mixed $key): int
    {
        $comparer = $this->_comparer;
        $keys = $this->_keys;
        $n = count($keys);
        $lo = 0;
        $hi = $n - 1;
        while ($lo <= $hi) {
            $mid = ($lo + $hi) >> 1;
            $c = $comparer->compare($keys[$mid], $key);
            if ($c === 0) {
                return $mid;
            }
            if ($c < 0) {
                $lo = $mid + 1;
            } else {
                $hi = $mid - 1;
            }
        }
        return -$lo - 1;
    }

    /**
     * TEK-nokta ekleme (hiza invariant'inin koruyucusu). Cagiran, $pos'un
     * _keys/_values icinde gecerli ekleme noktasi oldugunu garanti eder.
     *
     * NOT (hata defteri 51): array_splice'in 4. parametresi scalar kabul
     * eder AMA `null` = `[]` (HICBIR SEY EKLEMEZ) — scalar `null` insert
     * SIFIRLATILIRDI. Hep `[$x]` array gonder.
     *
     * @param int   $pos
     * @param TKey  $key
     * @param TValue $value
     * @return void
     */
    protected function insertAt(int $pos, mixed $key, mixed $value): void
    {
        array_splice($this->_keys, $pos, 0, [$key]);
        array_splice($this->_values, $pos, 0, [$value]);
    }

    /**
     * TEK-nokta silme (hiza invariant'inin koruyucusu).
     *
     * @param int $index gecerli (>=0, <count) indeks
     * @return void
     */
    protected function removeAt(int $index): void
    {
        array_splice($this->_keys, $index, 1);
        array_splice($this->_values, $index, 1);
    }

    /**
     * Ctor toplu kurulusu (K-8, sort-once): topla → TEK usort (pair'leri
     * birlikte tasir, O(n log n)) → komsu-duplicate kontrolu (D2: ayni
     * anahtar → ATAR). D-B esitligi (compare() === 0) geregi `1` int /
     * `1.0` float / `"1"` string AYNI anahtar — sort `compare() === 0`
     * olanlari KOMSU yaptigi icin duplicate taramasi sonda O(n) biter.
     *
     * @param iterable<TKey, TValue> $items
     * @return void
     * @throws InvalidArgumentException null anahtar (K-7/D3) / duplicate anahtar (D2)
     */
    protected function buildFromIterable(iterable $items): void
    {
        $comparer = $this->_comparer;
        /** @var list<array{0: TKey, 1: TValue}> $pairs */
        $pairs = [];
        foreach ($items as $key => $value) {
            if ($key === null) {
                throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
            }
            $pairs[] = [$key, $value];
        }
        usort($pairs, static fn(array $a, array $b): int => $comparer->compare($a[0], $b[0]));
        $keys = [];
        $values = [];
        $prev = null;
        $hasPrev = false;
        foreach ($pairs as $pair) {
            if ($hasPrev && $comparer->compare($prev, $pair[0]) === 0) {
                throw new InvalidArgumentException(
                    'An item with the same key has already been added.',
                    argumentName: 'key'
                );
            }
            $keys[] = $pair[0];
            $values[] = $pair[1];
            $prev = $pair[0];
            $hasPrev = true;
        }
        $this->_keys = $keys;
        $this->_values = $values;
    }

    /**
     * Insert cekirdegi.
     *
     * @param TKey  $key
     * @param TValue $value
     * @param bool  $overwrite true  = offsetSet (mevcutsa degeri yazar; D2/K1)
     *                         false = addKeyValue (mevcutsa ATAR; D2)
     * @return void
     * @throws InvalidArgumentException null key (K-7/D3) / (overwrite=false) duplicate (D2)
     */
    protected function insert(mixed $key, mixed $value, bool $overwrite): void
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $slot = $this->findSlot($key);
        if ($slot >= 0) {
            if ($overwrite) {
                // Mevcut anahtarin degeri: sira/boyut degismez → version ARTMAZ.
                $this->_values[$slot] = $value;
                return;
            }
            throw new InvalidArgumentException(
                'An item with the same key has already been added.',
                argumentName: 'key'
            );
        }
        $this->insertAt(-$slot - 1, $key, $value);
    }

    #endregion utils

    #region methods

    /**
     * @return ComparerInterface
     */
    public function getComparer(): ComparerInterface
    {
        return $this->_comparer;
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
        $slot = $this->findSlot($key);
        if ($slot >= 0) {
            $value = $this->_values[$slot];
            return true;
        }
        $value = null;
        return false;
    }

    /**
     * @param mixed $key
     * @param mixed $outValues Kaldirilan deger; bulunamadiysa null.
     * @return bool
     * @throws InvalidArgumentException $key null ise (K-7/D3)
     */
    public function removeByKeyAndOutValue(mixed $key, &$outValues): bool
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $slot = $this->findSlot($key);
        if ($slot < 0) {
            $outValues = null;
            return false;
        }
        $outValues = $this->_values[$slot];
        $this->removeAt($slot);
        return true;
    }

    /**
     * Deger sorgusu (lineer tarama; arayuz metodu DEGIL — Dictionary paritesi).
     *
     * @param mixed                          $value
     * @param EqualityComparerInterface|null $comparer
     * @return bool
     */
    public function containsValue(mixed $value, ?EqualityComparerInterface $comparer = null): bool
    {
        $comparer ??= EqualityComparer::Default();
        foreach ($this->_values as $v) {
            if ($comparer->equalsObjects($v, $value)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Kopyalanan ornek bagimsizdir. $_keys/$_values: PHP COW (mutasyon C
     * tarafinda taze dizi uretir) — derin kopya ZORUNLU DEGIL. $_comparer:
     * immutable servis nesnesi (paylasilir).
     *
     * @return void
     */
    public function __clone(): void
    {
    }

    #endregion methods

    #region DictionaryInterface

    /**
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return count($this->_keys);
    }

    /**
     * Anahtarlari SIRALAMA SIRASIYLA tembel (lazy) akis olarak dondurur.
     * CACHE YOK (K-5): her cagrida taze Enumerable (LIVE semantigiyle tutarli).
     *
     * @return EnumerableInterface<TKey>
     */
    #[\Override]
    public function getKeys(): EnumerableInterface
    {
        return new Enumerable(new SortedDictionaryIterator($this, SortedDictionaryIterator::OnlyKeys));
    }

    /**
     * Degerleri (anahtar sirasiyla) tembel (lazy) akis olarak dondurur.
     * CACHE YOK (K-5).
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function getValues(): EnumerableInterface
    {
        return new Enumerable(new SortedDictionaryIterator($this, SortedDictionaryIterator::OnlyValues));
    }

    /**
     * Degerler uzerinde LINQ akisi baslatir. Anahtarlara `getKeys()` veya
     * `getIterator()` ile erisilir.
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): EnumerableInterface
    {
        // F.18 madde 0 (S-3 garantisi): sirali yapida ctor'daki kendi CMP
        // comparer'ini Enumerable'a mirasla (Q-2: ek EQ YOK — esitlik
        // compare()===0'dan turer). Per-call verilirse O kazanir (S-1).
        return new Enumerable(
            $this->getIterator(),
            $equalityComparer,
            $comparer ?? $this->_comparer
        );
    }

    /**
     * Sozluge bir `KeyValuePair` ekler (madde 2.5).
     *
     * Girdi tipi sozlesmesi (madde 2.5, A1): yalnizca `KeyValuePair` kabul
     * edilir; ham `[k, v]` dizisi veya tekil deger REDDEDILIR. Runtime'da
     * `mixed` kalir (LSP — `CollectionInterface::add(mixed)` daraltilamaz);
     * tip bildirimi yalnizca PHPStan icin bu docblock'tadir.
     *
     * @param KeyValuePair<TKey, TValue> $item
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
     * Mevcut koleksiyona tek tek ekler (SortedSet.addRange deseni;
     * incremental). Duplicate anahtarda ATAR (D2).
     *
     * @param iterable<TKey, TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $key => $value) {
            $this->addKeyValue($key, $value);
        }
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        if (count($this->_keys) > 0) {
            $this->_keys = [];
            $this->_values = [];
        }
    }

    /**
     * Tam cift sorgusu (madde 2.5, X semantigi — Dictionary paritesi):
     * yalnizca `KeyValuePair` kabul eder; aranan SEY anahtar-deger
     * ILISKISININ KENDISIDIR — hem anahtar hem deger eslesmelidir.
     *
     * Anahtar sorgusu icin `containsKey()` / deger sorgusu icin
     * `containsValue()` duruyor.
     *
     * Esitlik kademeleri:
     *   - Anahtar: koleksiyonun KENDI comparer'i (ctor'daki CMP; `tryGetValue`
     *              — `compare() === 0`).
     *   - Deger:   varsayilan `EqualityComparer` (`containsValue` ile tutarli;
     *              madde 2.2 dipnot 2 — deger esitligi siralama/key disi bir
     *              boyuttur).
     *
     * Girdi tipi sozlesmesi (madde 2.5, A1): yalnizca `KeyValuePair`; ham
     * dizi/tekil deger REDDEDILIR. Runtime `mixed` (LSP), tip bildirimi
     * PHPStan icin bu docblock'tadir.
     *
     * @param KeyValuePair<TKey, TValue> $item
     * @return bool
     * @throws InvalidArgumentException KVP-disi item'da (argumentName 'item')
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        if (!$item instanceof KeyValuePair) {
            throw new InvalidArgumentException('Item must be a KeyValuePair.', argumentName: 'item');
        }
        if (!$this->tryGetValue($item->getKey(), $found)) {
            return false;
        }
        return EqualityComparer::Default()->equalsObjects($found, $item->getValue());
    }

    /**
     * Tam cift silme (madde 2.5, X semantigi — Dictionary paritesi):
     * yalnizca `KeyValuePair` kabul eder; eslesme anahtar + deger birlikte
     * saglanirsa gir silinir. Anahtar var ama deger farkliysa HICBIR SEY
     * silinmez ve `false` doner. Anahtar bazli silme icin `removeByKey()`.
     *
     * Esitlik kademeleri `contains()` ile ayni.
     *
     * Girdi tipi sozlesmesi (madde 2.5, A1): yalnizca `KeyValuePair`; ham
     * dizi/tekil deger REDDEDILIR. Runtime `mixed` (LSP), tip bildirimi
     * PHPStan icin bu docblock'tadir.
     *
     * @param KeyValuePair<TKey, TValue> $item
     * @return bool Eslesen gir silindiyse true.
     * @throws InvalidArgumentException KVP-disi item'da (argumentName 'item')
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        if (!$item instanceof KeyValuePair) {
            throw new InvalidArgumentException('Item must be a KeyValuePair.', argumentName: 'item');
        }
        if (!$this->tryGetValue($item->getKey(), $found)) {
            return false;
        }
        if (!EqualityComparer::Default()->equalsObjects($found, $item->getValue())) {
            return false;
        }
        return $this->removeByKey($item->getKey());
    }

    /**
     * @return Traversable<TKey, TValue>&\Iterator
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return new SortedDictionaryIterator($this, SortedDictionaryIterator::Normal);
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
     * "YOKSA NULL" sozlesmesi (Dictionary ile ayni — PHP native array ruhu).
     * Null offset → `null` (asla atmaz). Varlik ayrimi: containsKey/
     * offsetExists/tryGetValue.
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
        $slot = $this->findSlot($offset);
        return $slot >= 0 ? $this->_values[$slot] : null;
    }

    /**
     * offsetSet = OVERWRITE (.NET Dictionary indexer sadagati; D2/K1).
     *
     * @param mixed $offset
     * @param mixed $value
     * @return void
     * @throws InvalidArgumentException null offset'te (K-7/D3)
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
     * @throws InvalidArgumentException null key (K-7/D3) / duplicate key (D2)
     */
    #[\Override]
    public function addKeyValue(mixed $key, mixed $value): void
    {
        $this->insert($key, $value, false);
    }

    /**
     * try/catch YOK (K2 deseni): null key -> false; mevcut key -> false.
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
        return $this->findSlot($key) >= 0;
    }

    /**
     * @param mixed $key
     * @return bool
     * @throws InvalidArgumentException $key null ise (K-7/D3)
     */
    #[\Override]
    public function removeByKey(mixed $key): bool
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $slot = $this->findSlot($key);
        if ($slot < 0) {
            return false;
        }
        $this->removeAt($slot);
        return true;
    }

    /**
     * Her girisi (anahtar, deger) cifti olarak `KeyValuePair` seklinde
     * SIRALAMA SIRASIYLA bir listeye cevirir.
     *
     * @return ListInterface<KeyValuePair<TKey, TValue>>
     */
    #[\Override]
    public function toList(): ListInterface
    {
        $list = new ArrayList();
        $n = count($this->_keys);
        for ($i = 0; $i < $n; $i++) {
            $list->add(new KeyValuePair($this->_keys[$i], $this->_values[$i]));
        }
        return $list;
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (F.1 sozlesmesi). Anahtarlar
     * KORUNAMAZ (object/float anahtar); her girdi `[$key, $value]` ikilisi
     * olarak sirali (0,1,2,...) int anahtarli diziye donusturulur (F.20d-2a:
     * kutuphane tipi KVP bu kapidan gecmez; KVP yalnizca `add()` girdisinde
     * ve `toList()` cikisinda — madde 2.5). SIRALAMA SIRASI korunur.
     *
     * @return list<array{0: TKey, 1: TValue}>
     */
    #[\Override]
    public function toArray(): array
    {
        $result = [];
        $n = count($this->_keys);
        for ($i = 0; $i < $n; $i++) {
            $result[] = [$this->_keys[$i], $this->_values[$i]];
        }
        return $result;
    }

    #endregion DictionaryInterface
}
