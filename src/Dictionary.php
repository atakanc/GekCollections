<?php

namespace Gek\Collections;

use Countable;
use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\Enumerables\Iterators\GeneratorIterator;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Utils\ChainSentinel;
use Gek\Collections\Utils\KeyValuePair;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * Anahtar/deger esli koleksiyon. PHP array'inin (`array<TKey, TValue>`)
 * esitlik-karsilastirici destekli karsiligi.
 *
 * MOTOR (F.11-pre.3, 2026-10-07): "native array backing + ikili katman".
 * PHP native array'in KENDISI asil hashtable (C tarafinda, modifiye
 * hashtable). Iki tablo:
 *   _data[$hash]   = [K, V]            → TEKIL oge (cakismasiz hizli yol)
 *   _data[$hash]   = ChainSentinel     → o hash icin zincir var:
 *   _chains[$hash] = [ [K1, V1], [K2, V2], ... ]
 *
 * Cakisma OLMAYAN yol (pratikte tum is yuku — crc32-cifti 100k'da 0
 * cakisma olcumu) SIFIR ek katman: dogrudan [K, V] slot. Cakisma olan
 * hash'ler ikinci tabloya (kisa zincir) gecirilir; zincir tek ogelik
 * duserse slot'a GERI DUSURULUR (hizli yol yeniden). Rehash/expand/
 * load-factor/tombstone YOK — dis tablo PHP'nin kendi buyume
 * stratejisini kullanir (C tarafinda; spike'siz).
 *
 * Oge temsili: DUS LIST (flat `[key, value]`; "k"/"v" anahtarli dizi
 * DEGIL). Bu temsilin benchmark karnesi: eski tek-zincir motora karsi
 * insert 1.5-1.6x, str8 lookup 1.4x, bellek 495.7→278.9 byte/oge
 * (workspace/algo_bench.php, 2026-10-07).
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
 * GEZINTI (madde 4.10 + 4.12 Faz C, F.22 E-1): `getIterator()` govdesi
 * koleksiyonda; her tuketim taze generator (govde basinda COW takma
 * adlari — tur ici mutasyon gezintiye gorunmez). Eski `DictionaryIterator`
 * sinifi (Normal/OnlyKeys/OnlyValues 3 mod) SILINDI; OnlyKeys/OnlyValues
 * yuzleri `getKeys()`/`getValues()` closure ureticilerine tasindi.
 *
 * @template TKey   Anahtarin turu.
 * @template TValue Degerin turu.
 *
 * @implements DictionaryInterface<TKey, TValue>
 * @implements IteratorAggregate<TKey, TValue>
 */
class Dictionary implements DictionaryInterface, IteratorAggregate, JsonSerializable
{
    /**
     * Serilestirme formati surumu (madde 3.6). `v` etiketi olmayan veya
     * farkli surum tasiyan payload'lar BILINCLI olarak okunmaz.
     */
    private const SERIALIZATION_VERSION = 1;

    #region fields

    /**
     * Ana tablo: hash → TEKIL oge `[key, value]` VEYA `ChainSentinel`
     * (o hash icin `_chains`'de zincir var — tespit her zaman is_array
     * ile; sentinel kimligi onemli degil).
     *
     * @var array<int, array{0: TKey, 1: TValue}|ChainSentinel>
     * @internal
     */
    public array $_data = [];

    /**
     * Cakisma tablosu: hash → zincir (native list, gap'siz). Zincir hic
     * zaman bos/tekil KALMAZ: removeByKey bos zinciri ikisinden unset
     * eder, tek ogeligi `_data`'ya geri dusurur.
     *
     * @var array<int, array<int, array{0: TKey, 1: TValue}>>
     * @internal
     */
    public array $_chains = [];

    /**
     * @var int
     * @internal
     */
    public int $_count = 0;

    protected ?EqualityComparerInterface $_comparer = null;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue>|null $enumerable
     * @param EqualityComparerInterface|null $comparer
     */
    public function __construct(?iterable $enumerable = null, ?EqualityComparerInterface $comparer = null)
    {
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
     * F.22 E-1 (madde 4.12 M6 Faz C): closure uretici govde + `countFn`
     * sayim kanali (OrderedDictionary `93888c9` kalibi; eski
     * DictionaryIterator OnlyKeys modu paritesi: current = GERCEK anahtar,
     * key = ureticinin kendi 0..n-1 sayaci). CACHE YOK (K-6 hiza): her
     * cagri taze Enumerable — eskiden `_keys` cache'i `__clone`'i zorunlu
     * kiliyordu (F.21-3 P17); cache kalkinca `__clone` de kalkti (madde 11).
     *
     * @return EnumerableInterface<TKey>
     */
    #[\Override]
    public function getKeys(): EnumerableInterface
    {
        // F.27-G6c-3b-5: ctor countFn parametresi kalkti; sayim kanali
        // GeneratorIterator'in CANLI sayim closure'ine tasindi (kapi 1:
        // findCount her sorguda $this->_count'u yeniden okur).
        return new Enumerable(new GeneratorIterator(
            function (): \Generator {
                $data = $this->_data;
                $chains = $this->_chains;
                foreach ($data as $hash => $slot) {
                    if ($slot instanceof ChainSentinel) {
                        foreach ($chains[$hash] as $pair) {
                            yield $pair[0];
                        }
                        continue;
                    }
                    yield $slot[0];
                }
            },
            fn(): int => $this->_count
        ));
    }

    /**
     * Sozlukteki degerleri tembel (lazy) bir akis olarak dondurur.
     *
     * F.22 E-1 — `getKeys()` ile ayni kalip (eski OnlyValues modu
     * paritesi: current = deger, key = 0..n-1).
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function getValues(): EnumerableInterface
    {
        // F.27-G6c-3b-5: bkz. getKeys — GeneratorIterator CANLI sayim closure'i.
        return new Enumerable(new GeneratorIterator(
            function (): \Generator {
                $data = $this->_data;
                $chains = $this->_chains;
                foreach ($data as $hash => $slot) {
                    if ($slot instanceof ChainSentinel) {
                        foreach ($chains[$hash] as $pair) {
                            yield $pair[1];
                        }
                        continue;
                    }
                    yield $slot[1];
                }
            },
            fn(): int => $this->_count
        ));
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
        // Madde 2.3 (Enumerable STATELESS): zincir karsilastirici TASIMAZ.
        // Ozel esitlik/siralama gereken operasyon bunu per-call parametre ile alir;
        // koleksiyonun kendi karsilastiricisi gerekiyorsa acikca gecirilir:
        //   $set->asEnumerable()->distinct($set->getComparer())
        //
        // F.22 E-1 (madde 4.12 M6): KOLEKSIYONUN KENDISI verilir, getIterator()
        // SONUCU DEGIL. Fabrika IteratorAggregate dalinda getIterator()
        // cAGRISini saklar → her terminal tuketimi taze generator ceker
        // (count()+toArray() kalibi yapisal dogru; SONUC sabitleme "already
        // closed generator" olurdu — OrderedDictionary 7b emsali). Sayim
        // O(1) kanali: resolveCount uc-kapi Countable kapisi koleksiyonun kendi
        // count()'sunu okur.
        return new Enumerable($this);
    }

    /**
     * Sozluge bir `KeyValuePair` ekler (madde 2.5).
     *
     * Girdi tipi sozlesmesi (madde 2.5, A1): yalnizca `KeyValuePair` kabul
     * edilir; ham `[k, v]` dizisi veya tekil deger REDDEDILIR. Neden: ham
     * dizi, value'su dizi olan bir girdiden TIP seviyesinde ayirt edilemez
     * (madde 2.5 belirsizlik ornegi). Runtime'da `mixed` kalir (LSP —
     * `CollectionInterface::add(mixed)` daraltilamaz); tip bildirimi yalnizca
     * PHPStan icin bu docblock'tadir.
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
        $this->_data = [];
        $this->_chains = [];
        $this->_count = 0;
    }

    /**
     * Tam cift sorgusu (madde 2.5, X semantigi): yalnizca `KeyValuePair`
     * kabul eder ve aranan SEY anahtar-deger ILISKISININ KENDISIDIR — hem
     * anahtar hem deger eslesmelidir.
     *
     * Anahtar sorgusu icin `containsKey()` / deger sorgusu icin
     * `containsValue()` duruyor; `contains()` onlarin yerini almaz, ikisinin
     * kesisimini (pair var mi?) sorar.
     *
     * Esitlik kademeleri:
     *   - Anahtar: koleksiyonun KENDI comparer'i (ctor'daki EQ; `tryGetValue`).
     *   - Deger:   varsayilan `EqualityComparer` (`containsValue` ile tutarli;
     *              madde 2.2 dipnot 2 — deger esitligi siralama/key disi bir
     *              boyuttur). Ozel deger esitligi gereken yer:
     *              `asEnumerable()->containsItem($v, $eq)`.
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
     * Tam cift silme (madde 2.5, X semantigi): yalnizca `KeyValuePair` kabul
     * eder; eslesme anahtar + deger birlikte saglanirsa gir silinir. Anahtar
     * var ama deger farkliysa HICBIR SEY silinmez ve `false` doner.
     *
     * Anahtar bazli silme icin `removeByKey()` duruyor.
     *
     * Esitlik kademeleri `contains()` ile ayni (anahtar: kendi comparer;
     * deger: varsayilan `EqualityComparer`).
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
     * Anahtari siler ve silinen degeri `$value` uzerinden dondurur
     * (.NET `Dictionary.Remove(TKey, out TValue)` paritesi).
     *
     * `removeByKey` ailesindendir: null key ATAR (D3) — `tryGetValue`/`tryAddKeyValue`
     * gibi "null -> false" degildir. Anahtar yoksa `false` ve `$value = null`.
     *
     * @param mixed       $key
     * @param TValue|null $value Silinen deger; anahtar yoksa null.
     * @return bool Anahtar silinebildiyse true.
     * @throws InvalidArgumentException $key null ise (D3)
     */
    public function removeByKeyAndOutValue(mixed $key, mixed &$value): bool
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($key);
        $slot = $this->_data[$hash] ?? null;
        if ($slot !== null && is_array($slot)) {
            if ($comparer->equalsObjects($slot[0], $key)) {
                $value = $slot[1];
                unset($this->_data[$hash]);
                $this->_count--;
                return true;
            }
            $value = null;
            return false;
        }
        if ($slot !== null) {
            // YERINDE silme (F.11-pre.5): zincir REFERANS uzerinden mutasyon;
            // eski `$chain = $this->_chains[$hash]` deger kopyasi + sonrasindaki
            // yeniden atama = her silmede COW zincir kopyasi idi (benchmark:
            // %100 cakisma zincirinde remove 12.2→7.0 ms — V2 taslaginin
            // yerinde mutasyonuyla birebir esit). Tek atama = array_values.
            $chain = &$this->_chains[$hash];
            foreach ($chain as $i => $kvp) {
                if ($comparer->equalsObjects($kvp[0], $key)) {
                    $value = $kvp[1];
                    unset($chain[$i]);
                    $this->_count--;
                    $chain = array_values($chain);
                    $this->settleChain($hash, $chain);
                    return true;
                }
            }
        }
        $value = null;
        return false;
    }

    /**
     * Ekleme (bucket) sirasiyla `[$gercekAnahtar => $deger]` üreten taze
     * generator (F.22 E-1, madde 4.12 Faz C: uretici govde koleksiyonda;
     * eski `DictionaryIterator` sinifi SILINDI).
     *
     * IKI-TABLO COW (OrderedDictionary 7b kalibi): her iki tablonun takma
     * adi govde basinda (ilk rewind) alinir. Eski sinif-iterator yalnizca
     * bucket listesini dondurup slotlari CANLI okuyordu (madde 4.10
     * ihlali — Stack I-2/Queue emsali; kesif P2: tur ici clear() → ["a"],
     * tur ici removeByKey → silinen ogge tur ortasinda kayboluyordu).
     * Tur ici remove/clear/insert `$data`/`$chains` goruntusunu
     * degistirmez. Mutasyon YOKSA takma adlar gercek kopya URETMEZ
     * (refcount artisi kadar maliyet).
     *
     * SIRA (madde 4.2): bucket sirasi + zincir sirasi tek ic ice gecis —
     * toArray/toList/jsonSerialize ile birebir ayni tek kaynak.
     *
     * @return \Generator<TKey, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $data = $this->_data;
        $chains = $this->_chains;
        foreach ($data as $hash => $slot) {
            if (!$slot instanceof ChainSentinel) {
                yield $slot[0] => $slot[1];
                continue;
            }
            foreach ($chains[$hash] as $pair) {
                yield $pair[0] => $pair[1];
            }
        }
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
        $slot = $this->_data[$hash] ?? null;
        if ($slot === null) {
            return null;
        }
        if (is_array($slot)) {
            return $comparer->equalsObjects($slot[0], $offset) ? $slot[1] : null;
        }
        foreach ($this->_chains[$hash] as $kvp) {
            if ($comparer->equalsObjects($kvp[0], $offset)) {
                return $kvp[1];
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
        $this->insert($offset, $value, KeyConflict::LastWins);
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
        $this->insert($key, $value, KeyConflict::Throw);
    }

    /**
     * try/catch YOK (K2): null key -> false; mevcut key -> false.
     *
     * F.27-G6c (B2): ESKI `containsKey()` + `insert()` ikilisi ayni anahtar
     * icin hash'i IKI kez hesapliyordu; artik tek probe — FirstWins
     * politikasi cakisma yolunun ta kendisidir, ayri sorgu yoktur.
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
        return $this->insert($key, $value, KeyConflict::FirstWins);
    }

    /**
     * Anahtar-deger ciftini cakisma politikasiyla ekler (F.27-G6c, B2).
     *
     * TEK-PROBE sozlesmesi: hash bir kez hesaplanir; cakisma politikasi
     * (KeyConflict) o tek probe'un dallanmasidir — "dene, olmazsa politikaya
     * sor" deseti YOKTUR (B2'nin kok nedeni buydu).
     *
     * @param mixed $key
     * @param mixed $value
     * @param KeyConflict $onConflict Throw: cakismada InvalidArgumentException;
     *        FirstWins: mevcut deger kalir; LastWins: deger yerinde guncellenir.
     * @return bool Kayit YENI eklendiyse true; mevcut kayda politikayla
     *         dokunulduysa false.
     * @throws InvalidArgumentException null key (D3) / Throw + cakisma.
     */
    #[\Override]
    public function addKeyValueWithConflict(mixed $key, mixed $value, KeyConflict $onConflict = KeyConflict::Throw): bool
    {
        return $this->insert($key, $value, $onConflict);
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
        $slot = $this->_data[$hash] ?? null;
        if ($slot === null) {
            return false;
        }
        if (is_array($slot)) {
            return $comparer->equalsObjects($slot[0], $key);
        }
        foreach ($this->_chains[$hash] as $kvp) {
            if ($comparer->equalsObjects($kvp[0], $key)) {
                return true;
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
        foreach ($this->_data as $slot) {
            if (is_array($slot) && $comparer->equalsObjects($slot[1], $value)) {
                return true;
            }
        }
        foreach ($this->_chains as $chain) {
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
        $slot = $this->_data[$hash] ?? null;
        if ($slot === null) {
            return false;
        }
        if (is_array($slot)) {
            if ($comparer->equalsObjects($slot[0], $key)) {
                unset($this->_data[$hash]);
                $this->_count--;
                return true;
            }
            return false;
        }
        // YERINDE silme (F.11-pre.5) — bkz. removeByKeyAndOutValue yorumu.
        $chain = &$this->_chains[$hash];
        foreach ($chain as $i => $kvp) {
            if ($comparer->equalsObjects($kvp[0], $key)) {
                unset($chain[$i]);
                $this->_count--;
                $chain = array_values($chain);
                $this->settleChain($hash, $chain);
                return true;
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
        $slot = $this->_data[$hash] ?? null;
        if ($slot !== null && is_array($slot)) {
            if ($comparer->equalsObjects($slot[0], $key)) {
                $value = $slot[1];
                return true;
            }
            $value = null;
            return false;
        }
        if ($slot !== null) {
            foreach ($this->_chains[$hash] as $kvp) {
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
        // F.22 E-1 (madde 4.2): tek ic ice gecis — getIterator/toArray ile
        // birebir ayni sira (eski iki ayri dongu karisik yerlesimde zincir
        // ogelerini EN SONA tasiyarak foreach'tan ayrisiyordu — kesif P2c).
        $list = new ArrayList();
        foreach ($this->_data as $hash => $slot) {
            if ($slot instanceof ChainSentinel) {
                foreach ($this->_chains[$hash] as $kvp) {
                    $list->add(new KeyValuePair($kvp[0], $kvp[1]));
                }
                continue;
            }
            $list->add(new KeyValuePair($slot[0], $slot[1]));
        }
        return $list;
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (F.1 sozlesmesi).
     *
     * SOZLESME KARARI (F.20d-2a): PHP array anahtari yalnizca `int|string`
     * tasir; `Dictionary` ise object/float/resource dahil her turde anahtar
     * tutabilir. Bu yuzden anahtarlar KORUNAMAZ; her girdi `[$key, $value]`
     * ikilisi olarak sirali (0,1,2,...) int anahtarli diziye donusturulur.
     * Anahtarlar DEGER konumunda kayipsiz tasinir; kutuphane tipi
     * (`KeyValuePair`) bu kapidan gecmez — "toArray dogal PHP turu dondurur"
     * sozlesmesi her tipte tutarlidir (kullanici karari 22.10). KVP sozlesmesi
     * `add()` girdisinde ve `toList()` cikisinda yasamaya devam eder (2.5).
     *
     * @return list<array{0: TKey, 1: TValue}>
     */
    #[\Override]
    public function toArray(): array
    {
        // F.22 E-1 (madde 4.2 ucuncu kural): getIterator ile BIREBIR ayni
        // tek ic ice gecis — karisik yerlesimde (tekil + sentinel bucket)
        // eski iki ayri dongu zincir ogelerini EN SONA tasir ve foreach
        // sirasindan ayrisiyordu (kesif P2c: foreach a,b,c,d vs toArray
        // a,d,b,c). HashSet F.21-4 T-1 dersinin Dictionary karsiligi.
        $result = [];
        foreach ($this->_data as $hash => $slot) {
            if ($slot instanceof ChainSentinel) {
                foreach ($this->_chains[$hash] as $pair) {
                    // Motor slotlari zaten duz [key, value] listesi (COW kopya).
                    $result[] = $pair;
                }
                continue;
            }
            $result[] = [$slot[0], $slot[1]];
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
    /**
     * Ekleme/guncellemenin TEK motoru (F.27-G6c: B2 tek-probe göcü).
     *
     * B2 KOK NEDENI ve TEDAVISI: ESKI cagiri deseti `tryAddKeyValue` icinde
     * `containsKey()` + `insert()` seklindeydi — ayni anahtar icin hash ve
     * zincir taramasi IKI KEZ odeniyordu (olcum: toDictionary 50k, 21,1 ms /
     * ESKI 13,1 ms). Motorun kendisi (bu metod) zaten TEK probe: hash bir kez
     * hesaplanir, tekil-slot hizli yolu zincir taramasi yapmaz. Cakisma
     * politikasi ayri bir sorgu DEGIL bu tek probe'un dallanmasi oldugu icin
     * KeyConflict uctan uca bedava gelir.
     *
     * DONUS: kayit YENI EKLENDIYSE true; mevcut kayda politikayla dokunulduysa
     * (FirstWins/LastWins) false. Throw politikasinda cakisma exception'dir,
     * donus degeri anlamsizlasir.
     *
     * @param KeyConflict $onConflict Cakisma politikasi. LastWins = ESKI
     *        `$overwrite=true` (offsetSet); Throw = ESKI `$overwrite=false`
     *        (addKeyValue); FirstWins = yeni yuzey (tryAddKeyValue).
     */
    protected function insert(mixed $key, mixed $value, KeyConflict $onConflict): bool
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($key);
        $slot = $this->_data[$hash] ?? null;
        // HIZLI YOL: slot bos veya TEKIL.
        if ($slot === null) {
            $this->_data[$hash] = [$key, $value];
            $this->_count++;
            return true;
        }
        if (is_array($slot)) {
            if ($comparer->equalsObjects($slot[0], $key)) {
                return $this->resolveConflict($onConflict, $hash, $value, false);
            }
            // Cakisma DEGIL (farkli anahtar, ayni hash): tekil slot zincire
            // tasinir (slot, sonra yeni oge).
            $this->_data[$hash] = ChainSentinel::get();
            $this->_chains[$hash] = [$slot, [$key, $value]];
            $this->_count++;
            return true;
        }
        // ZINCIR yolu (senaryoda nadir; crc32-cifti 100k'da 0 cakisma).
        $chain = $this->_chains[$hash];
        foreach ($chain as $i => $kvp) {
            if ($comparer->equalsObjects($kvp[0], $key)) {
                return $this->resolveConflict($onConflict, $hash, $value, $i);
            }
        }
        $chain[] = [$key, $value];
        $this->_chains[$hash] = $chain;
        $this->_count++;
        return true;
    }

    /**
     * `insert`'in cakisma dali: politika UYGULANIR, ek sorgu YAPILMAZ.
     *
     * `$chainIndex` false iken cakisma TEKIL slot'ta, sayi iken zincirde.
     *
     * @return bool Kayda dokunuldugu icin daima false (yeni kayit yok).
     */
    private function resolveConflict(KeyConflict $onConflict, int $hash, mixed $value, int|false $chainIndex): bool
    {
        if ($onConflict === KeyConflict::FirstWins) {
            return false;
        }
        if ($onConflict === KeyConflict::Throw) {
            throw new InvalidArgumentException(
                'An item with the same key has already been added.',
                argumentName: 'key'
            );
        }
        // LastWins: deger YERINDE guncellenir — sira/boyut degismez.
        if ($chainIndex === false) {
            $slot = $this->_data[$hash];
            $slot[1] = $value;
            $this->_data[$hash] = $slot;
            return false;
        }
        $chain = $this->_chains[$hash];
        $chain[$chainIndex][1] = $value;
        $this->_chains[$hash] = $chain;
        return false;
    }

    /**
     * Silme sonrasi zincir durumlandirmasi: bos zincir → ikisinden de
     * unset; TEK OGE → `_data`'ya geri dus (hizli yol yeniden); 2+ →
     * ayni kalsin.
     *
     * @param int                              $hash
     * @param list<array{0: TKey, 1: TValue}> $chain array_values'li (gap'siz)
     */
    protected function settleChain(int $hash, array $chain): void
    {
        $n = count($chain);
        if ($n === 0) {
            unset($this->_data[$hash]);
            unset($this->_chains[$hash]);
            return;
        }
        if ($n === 1) {
            $this->_data[$hash] = $chain[0];
            unset($this->_chains[$hash]);
            return;
        }
        $this->_chains[$hash] = $chain;
    }

    #endregion utils



    #region Serialization



    /**

     * Nesnenin serilestirilecek durumunu dondurur.

     *

     * Madde 3.4: hash'ler SERILESTIRILMEZ. Payload yalnizca `[$key, $value]`

     * pair listesini tasir; hash uzayi `__unserialize`'da secilen comparer ile

     * yeniden uretilir. (Eski PHP varsayilan serilestirme `_data`'nin ham hash

     * anahtarlarini payload'a gomuyordu — comparer degisirse erisim kiriliyordu;

     * F.21-3 P15 kaniti.)

     *

     * Madde 3.6: format versiyon etiketi (`v`) ZORUNLU.

     *

     * Madde 3.9: default comparer serilestirilmez (alan hic yazilmaz); ozel

     * comparer nesnenin KENDISI olarak gomulur (ayri serialize YASAK — madde 3.8

     * allowed_classes filtresi boylece comparera da uygulanir).

     *

     * Madde 3.3: koleksiyon-referansi tasiyan tembel cache YOK (F.22 E-1:

     * `_keys`/`_values` kaldirildi — akis veri degil tarifdir, her cagri

     * taze uretilir; payload yalnizca veridir).

     *

     * @return array{v: int, d: list<array{0: TKey, 1: TValue}>, c?: EqualityComparerInterface}

     * @since 7.4

     * @link https://wiki.php.net/rfc/custom_object_serialization

     */

    public function __serialize(): array

    {

        $payload = [

            'v' => self::SERIALIZATION_VERSION,

            'd' => $this->toArray(),

        ];

        if ($this->_comparer !== null) {

            $payload['c'] = $this->_comparer;

        }

        return $payload;

    }



    /**

     * Verilen veri dizisinden nesne durumunu geri yukler.

     *

     * Madde 3.8: payload dogrulamasi ZORUNLU. Ham yapiya guvenmek `Undefined

     * array key` + sarmalanmamis `TypeError` uretiyordu; simdi beklenmeyen

     * yapida kutuphane istisnasi firlatilir.

     *

     * Madde 3.4: her pair `addKeyValue` ile yeniden eklenir — hash'ler o anki

     * comparer ile yeniden uretilir (duplicate/null key payload'i da boylece

     * dogal yoldan reddedilir).

     *

     * @param array<string, mixed> $data

     * @return void

     * @throws InvalidArgumentException $data beklenen semaya uymuyorsa veya

     *         format surumu taninmiyorsa

     * @since 7.4

     * @link https://wiki.php.net/rfc/custom_object_serialization

     */

    public function __unserialize(array $data): void

    {

        if (!isset($data['v'], $data['d']) || !is_array($data['d'])) {

            throw new InvalidArgumentException(

                'Invalid serialized Dictionary payload: expected ["v" => int, "d" => array].'

            );

        }

        if ($data['v'] !== self::SERIALIZATION_VERSION) {

            throw new InvalidArgumentException(

                sprintf(

                    'Unsupported serialized Dictionary format version: %s (expected %d).',

                    var_export($data['v'], true),

                    self::SERIALIZATION_VERSION

                )

            );

        }

        // Madde 3.9: 'c' alan yoksa/null ise default; nesne geldiyse aynen kullanilir.

        if (array_key_exists('c', $data)

            && $data['c'] !== null

            && !$data['c'] instanceof EqualityComparerInterface

        ) {

            throw new InvalidArgumentException(

                'Invalid serialized Dictionary payload: "c" must be an EqualityComparerInterface.'

            );

        }

        if (isset($data['c'])) {

            $this->_comparer = $data['c'];

        }

        foreach ($data['d'] as $pair) {

            if (!is_array($pair) || count($pair) !== 2

                || !array_key_exists(0, $pair) || !array_key_exists(1, $pair)

            ) {

                throw new InvalidArgumentException(

                    'Invalid serialized Dictionary payload: "d" must be a list of [key, value] pairs.'

                );

            }

            $this->addKeyValue($pair[0], $pair[1]);

        }

    }



    #endregion Serialization



    #region JsonSerializable



    /**

     * JSON cikisi: `toArray()` ile birebir ayni 4.11 pair semasi

     * (`[["a",1],["b",2]]`). Madde 4.2 uctuncu kural: json ile toArray arasinda

     * sira/fark OLAMAZ. Madde 9.8 (Dictionary JSON semantigi) burada kapanir:

     * KeyValuePair dizisi DEGIL, duz `[$key, $value]` ikilileri.

     *

     * @return list<array{0: TKey, 1: TValue}>

     */

    #[\Override]

    public function jsonSerialize(): mixed

    {

        return $this->toArray();

    }



    #endregion JsonSerializable
}
