<?php
/** @noinspection PhpDocMissingThrowsInspection */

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
 * Ekleme sirasini koruyan, benzersiz anahtarli anahtar/deger sozlugu.
 *
 * PORT NOTU (F.14): .NET karsiligi `System.Collections.Specialized.
 * OrderedDictionary` (legacy, non-generic). API yuzeyi bilincli olarak o
 * sinifin ORDINAL (index) ailesini PORT ETMEZ (K-8 — `Insert(int,…)`,
 * `RemoveAt(int)`, index bazli indexer; slot motorunda ordinal erisim
 * O(n)). Kütüphane ici API çıpasi: `DictionaryInterface` TAM + ArrayAccess
 * + `Dictionary` paritesi (`getComparer`/`tryGetValue`/`removeByKeyAndOutValue`/
 * `containsValue`). Sira semantisi çıpalari: Java `LinkedHashMap`
 * (access-order kapali), Python `dict`, JS `Map`.
 *
 * AD CARPISMASI (F.13 K-10 notu devam): buradaki "Ordered" = EKLEME sirasi;
 * `SortedDictionary` = comparer SIRALAMASI; `OrderedEnumerable` = LINQ
 * siralama ici tipi. Ucu farkli kavram.
 *
 * MOTOR (F.14 K-1 "hash index + slot SoA", Aday A — olcumle secildi): uc
 * katman, hepsi PHP native array (buyume C tarafinda, spike'siz):
 *   _slotKeys[$slotKey]   = TKey    → SIRA KAYNAGI: PHP native array'in
 *     KENDI insertion-order garantisi (`unset` kalanlarin sirasini KORUR —
 *     F.13 probe). Slot numaralari monoton artar, bosalan numaralar geri
 *     alinmaz (compaction YOK; cezasi F.13 K-1'de olculdu: +17%'de sabit).
 *   _slotValues[$slotKey] = TValue  → _slotKeys ile AYNI slotKey kumesiyle
 *     hizali (invariant: iki paralel seyrek array ayni anahtarlari tasir).
 *   _index[$hash]   = int (slotKey) → TEKIL oge (cakismasiz hizli yol)
 *   _index[$hash]   = ChainSentinel → o hash icin zincir var:
 *   _chains[$hash]  = list<slotKey>
 *
 * Cakisma OLMAYAN yol (pratikte tum is yuku) SIFIR ek katman; zincir TEK
 * SLOTKEY'e duserse `_index`'e geri dusurulur (`settleChain`). Rehash/
 * expand/load-factor/tombstone YOK (F.11/F.13 deseni).
 *
 * NEDEN native assoc array DEGIL: PHP array anahtari yalnizca int|string
 * tasir; bu sinif object/float/resource anahtar + custom equality destekler
 * (varlik sebebi). NEDEN slot = [key, value] pair DEGIL (Aday B): olcumde
 * 2,4× bellek (300,1 vs 126,0 B/oge) + iteration 1,8× yavas — her slot icin
 * ayri alt-array tahsisi; F.12b K-1 SoA karariyla mimari tutarlilik.
 *
 * ESITLIK (K-2): `EqualityComparerInterface` (hash ailesi) —
 * `ComparerInterface` (siralama) bu sinifta YERI YOK. Default:
 * `EqualityComparer::Default()` (`equalsObjects` = `===`). SONUC: `1` int /
 * `1.0` float / `"1"` string / `true` AYRI ANAHTARLARDIR
 * (`SortedDictionary`'de comparer esitligi nedeniyle AYNI anahtardi —
 * bilincli fark; `Dictionary` ile PARITE). Test ile kilitli.
 *
 * CTOR COMPARER KURALI (D-C, Guidelines §1): ctor comparator'u INTERFACE
 * ONLY — closure/callable YASAK.
 *
 * NULL ANAHTAR (K-3 / D3): sozlukte anahtar null OLAMAZ (OrderedSet'in
 * "null uye izinli" K-5'inden bilincli sapma — bu bir SOZLUK;
 * Dictionary/SortedDictionary D3'u). addKeyValue/removeByKey/
 * removeByKeyAndOutValue/offsetSet/offsetUnset null'da ATAR; containsKey/
 * offsetGet/offsetExists/tryAddKeyValue/tryGetValue null'da ATMaz
 * (false/null). DEGER null OLABILIR (yalniz anahtar kisitli).
 *
 * OVERWRITE (K-4): mevcut anahtara deger yazimi (offsetSet / ctor disi
 * set yollari) → _slotValues YERINDE guncellenir; EKLEME SIRASI KORUNUR
 * (sona TASINMAZ). `addKeyValue` ise duplicate'te ATAR (D2, K-7 — Dictionary
 * paritesi: "add" ekleme, "offsetSet" yazma).
 *
 * GEZINTI (madde 4.10 + 4.12 Faz C, F.21-7b): `getIterator()` uretici
 * govdesi koleksiyonda — her tuketim taze generator. Snapshot semantigi
 * PHP native foreach COW'undan gelir (elle snapshot ALINMAZ): govde, deger
 * tablosunun COW takma adini uretim aninda yakalar; tur ici yapisal
 * degisiklik (ekleme / remove / clear / removeWhere) iterasyona YANSIMAZ,
 * overwrite de eski degeri gosterir — native array foreach'in birebir
 * karsiligi. Iterasyon = EKLEME SIRASI. `key()` = GERCEK anahtar
 * (Dictionary/SortedDictionary paritesi); object/float anahtar PHP foreach
 * limitine tabi (hata defteri 51 — object anahtar icin getKeys/toArray
 * kullanilir; generator'da da sinif iterator'da da ayni davranis — probe
 * Q1/Q2 paritesi).
 *
 * @template TKey   Anahtarin turu.
 * @template TValue Degerin turu.
 *
 * @implements DictionaryInterface<TKey, TValue>
 * @implements IteratorAggregate<TKey, TValue>
 */
class OrderedDictionary implements DictionaryInterface, IteratorAggregate, JsonSerializable
{
    /**
     * Serileştirme format sürümü (madde 3.6). `v` etiketi olmayan payload
     * OKUNMAZ — sessiz bozuk okuma yerine `InvalidArgumentException`.
     */
    private const SERIALIZATION_VERSION = 1;

    /**
     * `findSlot` cikti icin "bulunamadi" isareti.
     *
     * F.20d-1b guvenlik notu: hashKey()/HASH_KEY_MASK kalktikca bu
     * sentinel GUVENLIGINI KORUR — `findSlot` HASH degil SLOTKEY dondurur
     * ve slotKey'ler monoton sayactan gelir (daima >= 0); -1 hicbir zaman
     * gecerli bir slotKey olamaz. (HashSet'in eski `findItemIndex`'inde
     * tehlike vardi: orada donen deger HASH'ti — o yuzden findItemIndex
     * kaldirildi, burasi kaldirilmadi.)
     * @internal
     */
    public const NOT_FOUND = -1;

    #region fields

    /**
     * SIRA KAYNAGI: slotKey → anahtar. Anahtarlar seyrektir (gap'li);
     * gezinti sirasi = PHP array'in kendi ekleme sirasi. `_slotValues`
     * ile AYNI slotKey kumesini tasir (hiza invariant'i).
     *
     * @var array<int, TKey>
     * @internal
     */
    public array $_slotKeys = [];

    /**
     * Motor: _slotKeys ile slotKey-hizali deger tablosu.
     *
     * @var array<int, TValue>
     * @internal
     */
    public array $_slotValues = [];

    /**
     * Cakisma index'i: hash → TEKIL slotKey VEYA `ChainSentinel` (o hash
     * icin `_chains`'te zincir var — tespit her zaman `is_object` ile).
     *
     * @var array<int, int|ChainSentinel>
     * @internal
     */
    public array $_index = [];

    /**
     * Cakisma zinciri: hash → slotKey listesi (gap'siz). Zincir hicbir
     * zaman bos/tekil KALMAZ: remove bos zinciri ikisinden de unset eder,
     * tek slotKey'i `_index`'e geri dusurur.
     *
     * @var array<int, list<int>>
     * @internal
     */
    public array $_chains = [];

    /**
     * Monoton slot sayaci. HICBIR ZAMAN RESET EDILMEZ (clear dahil) —
     * bosalan numaralar geri alinmaz; cezasi olculup kabul edildi
     * (F.13 K-1: 100k dolu uyede sayac 100k → 10M iken bellek +17%'de
     * sabitleniyor, iteration hizi degismiyor → compaction GEREKSIZ).
     *
     * @var int
     * @internal
     */
    public int $_nextSlot = 0;

    /**
     * @var int
     * @internal
     */
    public int $_count = 0;

    /**
     * Eşitlik karşılaştırıcısı. Madde 2.12: null = default (TEK KAYNAK;
     * okuma noktalarında `?? EqualityComparer::Default()` ile çözülür).
     * Default ctor'da SAKLANMAZ — HashSet `c0eb345` / OrderedSet `15ed1a8`
     * emsali. Madde 3.9: "default serileştirilmez" kuralı bu null-temsilin
     * ücretsiz kazanimıdır (alan yokluğu = default).
     *
     * @var EqualityComparerInterface|null
     * @internal
     */
    protected EqualityComparerInterface|null $_comparer = null;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue>|null $items    ekleme sirasiyla kurulur;
     *                                              duplicate anahtar ATAR
     *                                              (K-7/D2). `self` + ayni
     *                                              comparer → COW hizli yol
     *                                              (sira birebir korunur).
     * @param EqualityComparerInterface|null $comparer `EqualityComparer::Default()`
     *                                                 varsayilan (K-2).
     *                                                 D-C: ctor callable/closure
     *                                                 kabul ETMEZ.
     * @throws InvalidArgumentException null anahtar (K-3/D3) / duplicate anahtar (K-7/D2)
     */
    public function __construct(?iterable $items = null, ?EqualityComparerInterface $comparer = null)
    {
        // Madde 2.12: default SAKLANMAZ — null = default tek kaynak.
        $this->_comparer = $comparer;
        if ($items === null) {
            return;
        }
        if ($items instanceof self && self::equalityComparersAreEqual($this, $items)) {
            $this->constructFrom($items);
            return;
        }
        $this->addRange($items);
    }

    #endregion ctor

    #region utils

    /**
     * Anahtarin index anahtari. Null anahtar KAPALI (K-3) — cagiranlar
     * null'u oncede keser; burada null yolu YOK.
     *
     * F.20d-1b: hash TAM aralik — hashKey()/HASH_KEY_MASK kalkti. Negatif
     * int native array anahtari GECERLIDIR ([-1] ve [PHP_INT_MIN] ayri
     * slot — probe f20d_negkey_out.txt).
     *
     * @param TKey $key
     * @return int
     */
    private function hashOf(mixed $key): int
    {
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        return $comparer->getHashCodeObject($key);
    }

    /**
     * @param TKey $key
     * @return int Bulunan anahtarin slotKey'i (>= 0); yoksa NOT_FOUND (-1).
     */
    protected function findSlot(mixed $key): int
    {
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $this->hashOf($key);
        $slot = $this->_index[$hash] ?? null;
        if ($slot === null) {
            return self::NOT_FOUND;
        }
        if (!$slot instanceof ChainSentinel) {
            return $comparer->equalsObjects($this->_slotKeys[$slot], $key) ? $slot : self::NOT_FOUND;
        }
        foreach ($this->_chains[$hash] as $slotKey) {
            if ($comparer->equalsObjects($this->_slotKeys[$slotKey], $key)) {
                return $slotKey;
            }
        }
        return self::NOT_FOUND;
    }

    /**
     * Insert cekirdegi (sozluk semantigi).
     *
     * @param TKey  $key
     * @param TValue $value
     * @param bool  $overwrite true  = offsetSet (mevcutsa degeri yazar;
     *                                  sira KORUNUR — K-4)
     *                         false = addKeyValue (mevcutsa ATAR; D2/K-7)
     * @return void
     * @throws InvalidArgumentException null key (K-3/D3) / (overwrite=false) duplicate (D2/K-7)
     */
    /**
     * Ekleme/guncellemenin TEK motoru (F.27-G6c: B2 tek-probe göcü,
     * Dictionary kalibi — orada detayli B2 notu).
     *
     * @param KeyConflict $onConflict LastWins = ESKI `$overwrite=true`;
     *        Throw = ESKI `$overwrite=false`; FirstWins = yeni yuzey.
     * @return bool Kayit YENI EKLENDIYSE true; mevcut kayda politikayla
     *         dokunulduysa false.
     */
    protected function insert(mixed $key, mixed $value, KeyConflict $onConflict): bool
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $this->hashOf($key);
        $slot = $this->_index[$hash] ?? null;
        // HIZLI YOL: hash henuz bos → yeni slot SONA eklenir.
        if ($slot === null) {
            $slotKey = $this->_nextSlot++;
            $this->_slotKeys[$slotKey] = $key;
            $this->_slotValues[$slotKey] = $value;
            $this->_index[$hash] = $slotKey;
            $this->_count++;
            return true;
        }
        if (!$slot instanceof ChainSentinel) {
            if ($comparer->equalsObjects($this->_slotKeys[$slot], $key)) {
                return $this->applyConflict($onConflict, $slot, $value);
            }
            // Cakisma DEGIL (farkli anahtar, ayni hash): tekil anahtar zincire
            // tasinir (eski slot once — sira).
            $slotKey = $this->_nextSlot++;
            $this->_slotKeys[$slotKey] = $key;
            $this->_slotValues[$slotKey] = $value;
            $this->_index[$hash] = ChainSentinel::get();
            $this->_chains[$hash] = [$slot, $slotKey];
            $this->_count++;
            return true;
        }
        // ZINCIR yolu (nadirdir; crc64-cifti 100k'da 0 cakisma olcumu).
        foreach ($this->_chains[$hash] as $existing) {
            if ($comparer->equalsObjects($this->_slotKeys[$existing], $key)) {
                return $this->applyConflict($onConflict, $existing, $value);
            }
        }
        $slotKey = $this->_nextSlot++;
        $this->_slotKeys[$slotKey] = $key;
        $this->_slotValues[$slotKey] = $value;
        $this->_chains[$hash][] = $slotKey;
        $this->_count++;
        return true;
    }

    /**
     * `insert`'in cakisma dali: politika UYGULANIR, ek sorgu YAPILMAZ.
     *
     * @return bool Kayda dokunuldugu icin daima false (yeni kayit yok).
     */
    private function applyConflict(KeyConflict $onConflict, int $slotKey, mixed $value): bool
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
        // LastWins: deger YERINDE guncellenir — sira/boyut degismez (K-4;
        // snapshot gezinti deger degisiminden zaten etkilenmez — 4.10).
        $this->_slotValues[$slotKey] = $value;
        return false;
    }

    /**
     * Silme sonrasi zincir durumlandirmasi: bos zincir → ikisinden de
     * unset; TEK SLOTKEY → `_index`'e geri dus (hizli yol yeniden);
     * 2+ → ayni kalsin (F.11/F.13 deseni).
     *
     * @param int        $hash
     * @param list<int> $chain array_values'li (gap'siz)
     */
    protected function settleChain(int $hash, array $chain): void
    {
        $n = count($chain);
        if ($n === 0) {
            unset($this->_index[$hash], $this->_chains[$hash]);
            return;
        }
        if ($n === 1) {
            $this->_index[$hash] = $chain[0];
            unset($this->_chains[$hash]);
            return;
        }
        $this->_chains[$hash] = $chain;
    }

    /**
     * Anahtari (ve slotunu) kaldirir — removeByKey/removeByKeyAndOutValue/
     * removeWhere cekirdegi.
     *
     * @param TKey $key
     * @param mixed $outValues Kaldirilan deger; bulunamadiysa null (by-ref).
     * @return bool
     */
    protected function removeKeyInternal(mixed $key, mixed &$outValues): bool
    {
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $this->hashOf($key);
        $slot = $this->_index[$hash] ?? null;
        if ($slot === null) {
            $outValues = null;
            return false;
        }
        if (!$slot instanceof ChainSentinel) {
            if (!$comparer->equalsObjects($this->_slotKeys[$slot], $key)) {
                $outValues = null;
                return false;
            }
            $outValues = $this->_slotValues[$slot];
            // Hiza invariant'i: AYNI slotKey IKI tablodan da dusurulur.
            unset($this->_slotKeys[$slot], $this->_slotValues[$slot]);
            unset($this->_index[$hash]);
            $this->_count--;
            return true;
        }
        // YERINDE silme (F.11 deseni): zincir REFERANS uzerinden mutasyon.
        $chain = &$this->_chains[$hash];
        foreach ($chain as $i => $slotKey) {
            if ($comparer->equalsObjects($this->_slotKeys[$slotKey], $key)) {
                $outValues = $this->_slotValues[$slotKey];
                unset($this->_slotKeys[$slotKey], $this->_slotValues[$slotKey], $chain[$i]);
                $chain = array_values($chain);
                $this->_count--;
                $this->settleChain($hash, $chain);
                return true;
            }
        }
        $outValues = null;
        return false;
    }

    /**
     * Filtre sonrasi index/chains tablolarini sifirdan kurar (O(n)).
     * `_slotKeys`/`_slotValues` ANAHTARLARI (slotKey) KORUNARAK gelir →
     * ekleme sirasi bozulmaz. `_nextSlot` korunur.
     *
     * @param array<int, TKey>   $slotKeys
     * @param array<int, TValue> $slotValues
     */
    protected function rebuildLookup(array $slotKeys, array $slotValues): void
    {
        $this->_slotKeys = $slotKeys;
        $this->_slotValues = $slotValues;
        $this->_index = [];
        $this->_chains = [];
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        foreach ($slotKeys as $slotKey => $key) {
            $hash = $comparer->getHashCodeObject($key);
            $slot = $this->_index[$hash] ?? null;
            if ($slot === null) {
                $this->_index[$hash] = $slotKey;
                continue;
            }
            if (!$slot instanceof ChainSentinel) {
                $this->_index[$hash] = ChainSentinel::get();
                $this->_chains[$hash] = [$slot, $slotKey];
                continue;
            }
            $this->_chains[$hash][] = $slotKey;
        }
        $this->_count = count($slotKeys);
    }

    /**
     * @param self<TKey, TValue> $other
     * @return void
     */
    protected function constructFrom(self $other): void
    {
        // PHP array COW: atama derin kopya gerektirmez (F.13 K-1 deseni).
        $this->_slotKeys = $other->_slotKeys;
        $this->_slotValues = $other->_slotValues;
        $this->_index = $other->_index;
        $this->_chains = $other->_chains;
        $this->_count = $other->_count;
        $this->_nextSlot = $other->_nextSlot;
    }

    /**
     * @param self<TKey, TValue> $d1
     * @param self<TKey, TValue> $d2
     */
    protected static function equalityComparersAreEqual(self $d1, self $d2): bool
    {
        return ($d1->_comparer ?? EqualityComparer::Default())
            ->equals($d2->_comparer ?? EqualityComparer::Default());
    }

    #endregion utils

    #region methods

    /**
     * @return EqualityComparerInterface
     * @noinspection PhpUnused
     */
    public function getComparer(): EqualityComparerInterface
    {
        // Madde 2.12 getter semantigi: donus daima non-null — null = default
        // okuma noktasinda cozulur.
        return $this->_comparer ?? EqualityComparer::Default();
    }

    /**
     * @param mixed      $key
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
            $value = $this->_slotValues[$slot];
            return true;
        }
        $value = null;
        return false;
    }

    /**
     * @param mixed $key
     * @param mixed $outValues Kaldirilan deger; bulunamadiysa null (by-ref).
     * @return bool
     * @throws InvalidArgumentException $key null ise (K-3/D3)
     */
    public function removeByKeyAndOutValue(mixed $key, &$outValues): bool
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        return $this->removeKeyInternal($key, $outValues);
    }

    /**
     * Deger sorgusu (lineer tarama; arayuz metodu DEGIL — Dictionary
     * paritesi). Ekleme sirasiyla tarar; ilk eslesmede kisa devre.
     *
     * @param mixed                          $value
     * @param EqualityComparerInterface|null $comparer
     * @return bool
     * @noinspection PhpUnused
     */
    public function containsValue(mixed $value, ?EqualityComparerInterface $comparer = null): bool
    {
        $comparer ??= EqualityComparer::Default();
        foreach ($this->_slotValues as $v) {
            if ($comparer->equalsObjects($v, $value)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Kosulu karsilayan girdileri kaldirir; kaldirilan sayisini dondurur.
     * Tek dogrusal gecis; kalanlarin ekleme sirasi korunur. Predicate
     * ANAHTAR + DEGER alir (OrderedSet'in removeWhere'sindan fark: burada
     * girdi ikili).
     *
     * @param callable(TKey, TValue): bool $match
     * @return int
     * @noinspection PhpUnused
     */
    public function removeWhere(callable $match): int
    {
        $keptKeys = [];
        $keptValues = [];
        $removed = 0;
        foreach ($this->_slotKeys as $slotKey => $key) {
            if ($match($key, $this->_slotValues[$slotKey])) {
                $removed++;
            } else {
                $keptKeys[$slotKey] = $key;
                $keptValues[$slotKey] = $this->_slotValues[$slotKey];
            }
        }
        if ($removed > 0) {
            $this->rebuildLookup($keptKeys, $keptValues);
        }
        return $removed;
    }

    #endregion methods

    #region Serialization

    /**
     * Nesnenin serileştirilecek durumunu döndürür (F.21-7a, Dictionary
     * `e05eea8` / OrderedSet `15ed1a8` kalibi).
     *
     * Madde 3.4: hash haritalari (`_index`/`_chains`) SERILESTIRILMEZ —
     * payload yalnizca ekleme sirali pair listesini tasir; hash'ler
     * `__unserialize`'da o anki comparer ile yeniden uretilir. `_nextSlot`
     * ve `_count` da yazilmaz: `__unserialize` listeyi sifirdan kurarken
     * ikisini dogru kurar (eski varsayilan payload bes alanin tamamini
     * gomup bayat degerleri geri yukluyordu — F.21-7 P1/P2 kaniti).
     *
     * Madde 3.6: format versiyon etiketi (`v`) ZORUNLU.
     *
     * Madde 3.9: default comparer serilestirilmez (alan hic yazilmaz —
     * 2.12 null-temsil sayesinde `_comparer === null` dogrudan okunur;
     * eski halde default `ReferenceEqualityComparer` payload'a girip
     * round-trip'te singleton kimligi olduruyordu — P5 kaniti); ozel
     * comparer NESNENIN KENDISI olarak gomulur (ayri serialize YASAK;
     * `allowed_classes` filtresi boylece comparera da uygulanir).
     *
     * @return array{v: int, d: list<array{0: TKey, 1: TValue}>, c?: EqualityComparerInterface}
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
     * Madde 3.8: payload dogrulamasi ZORUNLU. Eski varsayilan yukleme
     * dogrulamasiydi: `_count=-1` kabul ediliyor, `_count=9` + 3 slot
     * cabanlari sessiz celiskiyordu (F.21-7 P4 V1/V2 kaniti).
     *
     * Madde 3.4: her pair `addKeyValue` ile yeniden eklenir — hash
     * haritalari o anki comparer ile bastan uretilir; duplicate/null key
     * payload'i de boylece dogal yoldan reddedilir (Dictionary kalibi).
     *
     * @param array<string, mixed> $data
     * @return void
     * @throws InvalidArgumentException $data beklenen semaya uymuyorsa veya
     *         format surumu taninmiyorsa
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __unserialize(array $data): void
    {
        if (!isset($data['v'], $data['d']) || !is_array($data['d'])) {
            throw new InvalidArgumentException(
                'Invalid serialized OrderedDictionary payload: expected ["v" => int, "d" => array].'
            );
        }
        if ($data['v'] !== self::SERIALIZATION_VERSION) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unsupported serialized OrderedDictionary format version: %s (expected %d).',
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
                'Invalid serialized OrderedDictionary payload: "c" must be an EqualityComparerInterface.'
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
                    'Invalid serialized OrderedDictionary payload: "d" must be a list of [key, value] pairs.'
                );
            }
            $this->addKeyValue($pair[0], $pair[1]);
        }
    }

    #endregion Serialization

    #region JsonSerializable

    /**
     * JSON cikisi: `toArray()` ile birebir ayni 4.11 pair semasi
     * (`[["a",1],["b",2]]`). Madde 4.2 uctuncu kural: json ile toArray
     * arasinda sira/sekil farki OLAMAZ. Eski hali: `jsonSerialize` YOKTU
     * → `json_encode` ic yapiyi sizdiriyordu
     * ({"_slotKeys":[...],"_index":{"<hash>":0},...} — F.21-7 P-K7 kaniti).
     *
     * @return list<array{0: TKey, 1: TValue}>
     * @link https://www.php.net/jsonserializable.jsonserialize
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    #endregion JsonSerializable

    #region DictionaryInterface

    /**
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return $this->_count;
    }

    /**
     * Anahtarlari EKLEME SIRASIYLA tembel (lazy) akis olarak dondurur.
     * CACHE YOK (K-6): her cagrida taze Enumerable.
     *
     * F.21-7b (madde 4.12 M6 Faz C): uretici = koleksiyon govdeli closure
     * (her tuketimde taze generator); sayim O(1) kanali `countFn` ile
     * tasinir — generator Countable olamaz, eski iterator'un CANLI sayim
     * sozlesmesinin (koleksiyonun guncel boyutu) karsiligidir.
     *
     * Anahtar semantigi (eski OnlyKeys modu paritesi): current = GERCEK
     * anahtar, key = generator'in kendi 0..n-1 sayaci.
     *
     * @return EnumerableInterface<TKey>
     */
    #[\Override]
    public function getKeys(): EnumerableInterface
    {
        // F.27-G6c-3b-5: ctor countFn parametresi kalkti; sayim O(1) kanali
        // GeneratorIterator'in CANLI sayim closure'unde (kapi 1 findCount).
        return new Enumerable(new GeneratorIterator(
            function (): \Generator {
                foreach ($this->_slotKeys as $key) {
                    yield $key;
                }
            },
            fn(): int => $this->_count
        ));
    }

    /**
     * Degerleri (anahtarlarin ekleme sirasiyla) tembel akis olarak dondurur.
     * CACHE YOK (K-6). Uretici/sayim F.21-7b — `getKeys()` ile ayni kalip
     * (eski OnlyValues modu paritesi: current = deger, key = 0..n-1).
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function getValues(): EnumerableInterface
    {
        // F.27-G6c-3b-5: bkz. getKeys — GeneratorIterator CANLI sayim closure'i.
        return new Enumerable(new GeneratorIterator(
            function (): \Generator {
                foreach ($this->_slotValues as $value) {
                    yield $value;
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
        // F.21-7b (madde 4.12 M6): KOLEKSIYONUN KENDISI verilir, getIterator()
        // SONUCU DEGIL. Enumerable fabrikasi IteratorAggregate dalinda
        // getIterator() cAGRISini saklar → her terminal tuketimi taze generator
        // ceker (count()+toArray() kalibi yapisal dogru; generator govdeyle
        // SONUC sabitleme "already closed generator" olurdu — OrderedSet 6b
        // probe A/B kaniti). Sayim O(1) kanali: resolveCount uc-kapi Countable
        // kapisi koleksiyonun kendi count()'sunu okur.
        return new Enumerable($this);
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
     * Mevcut koleksiyona tek tek ekler (Dictionary/SortedDictionary deseni;
     * incremental). Duplicate anahtarda ATAR (K-7/D2).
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
        if ($this->_count === 0) {
            return;
        }
        $this->_slotKeys = [];
        $this->_slotValues = [];
        $this->_index = [];
        $this->_chains = [];
        $this->_count = 0;
        // NOT (F.13 K-1): $_nextSlot SIFIRLANMAZ — monotonluk korunur.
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
     *   - Anahtar: koleksiyonun KENDI comparer'i (ctor'daki EQ; `tryGetValue`).
     *   - Deger:   varsayilan `EqualityComparer` (`containsValue` ile tutarli;
     *              madde 2.2 dipnot 2).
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
     * Ekleme sirasiyla `[$gercekAnahtar => $deger]` üreten taze generator
     * (F.21-7b, madde 4.12 Faz C: uretici govde koleksiyonda).
     *
     * IKI-TABLO TUZAGI: deger tablosunun COW takma adi uretim aninda
     * alinir. Tur ici remove/clear `_slotValues`'i degistirirse `$values`
     * ESKI goruntude devam eder — native foreach semantiginin birebir
     * karsiligi. Naif `$this->_slotValues[$slotKey]` canli okumasi silinen
     * slotta "undefined key" + null sizdirirdi (clear-during-walk kilidi).
     * Mutasyon YOKSA iki COW takma adi da gercek kopya URETMEZ (refcount
     * artisi kadar maliyet).
     *
     * @return \Generator<mixed, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $values = $this->_slotValues;
        foreach ($this->_slotKeys as $slotKey => $key) {
            yield $key => $values[$slotKey];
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
     * "YOKSA NULL" sozlesmesi (Dictionary/SortedDictionary ile ayni — PHP
     * native array ruhu). Null offset → `null` (asla atmaz). Varlik ayrimi:
     * containsKey/offsetExists/tryGetValue.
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
        return $slot >= 0 ? $this->_slotValues[$slot] : null;
    }

    /**
     * offsetSet = OVERWRITE (.NET indexer sadakati; D2/K1). Mevcut
     * anahtarda sira KORUNUR (K-4).
     *
     * @param mixed $offset
     * @param mixed $value
     * @return void
     * @throws InvalidArgumentException null offset'te (K-3/D3)
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->insert($offset, $value, KeyConflict::LastWins);
    }

    /**
     * @param mixed $offset
     * @return void
     * @throws InvalidArgumentException null offset'te (K-3/D3 — removeByKey
     *                                  paritesi)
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
     * @throws InvalidArgumentException null key (K-3/D3) / duplicate key (K-7/D2)
     */
    #[\Override]
    public function addKeyValue(mixed $key, mixed $value): void
    {
        $this->insert($key, $value, KeyConflict::Throw);
    }

    /**
     * try/catch YOK (Dictionary deseni): null key -> false; mevcut key -> false.
     *
     * F.27-G6c (B2): ESKI `containsKey()` + `insert()` ikilisi ayni anahtar
     * icin hash'i IKI kez hesapliyordu; artik tek probe (Dictionary kalibi).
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
     * TEK-PROBE sozlesmesi (Dictionary kalibi): hash bir kez hesaplanir;
     * cakisma politikasi o tek probe'un dallanmasidir.
     *
     * @param mixed $key
     * @param mixed $value
     * @param KeyConflict $onConflict Throw: cakismada InvalidArgumentException;
     *        FirstWins: mevcut deger kalir; LastWins: deger yerinde guncellenir.
     * @return bool Kayit YENI eklendiyse true; mevcut kayda politikayla
     *         dokunulduysa false.
     * @throws InvalidArgumentException null key (K-3/D3) / Throw + cakisma.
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
        return $this->findSlot($key) >= 0;
    }

    /**
     * @param mixed $key
     * @return bool
     * @throws InvalidArgumentException $key null ise (K-3/D3)
     */
    #[\Override]
    public function removeByKey(mixed $key): bool
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $out = null;
        return $this->removeKeyInternal($key, $out);
    }

    /**
     * Her girisi (anahtar, deger) cifti olarak `KeyValuePair` seklinde
     * EKLEME SIRASIYLA bir listeye cevirir.
     *
     * @return ListInterface<KeyValuePair<TKey, TValue>>
     */
    #[\Override]
    public function toList(): ListInterface
    {
        $list = new ArrayList();
        foreach ($this->_slotKeys as $slotKey => $key) {
            $list->add(new KeyValuePair($key, $this->_slotValues[$slotKey]));
        }
        return $list;
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (F.1 sozlesmesi). Anahtarlar
     * KORUNAMAZ (object/float anahtar); her girdi `[$key, $value]` ikilisi
     * olarak ekleme sirasiyla (0,1,2,...) int anahtarli diziye donusturulur
     * (F.20d-2a: kutuphane tipi KVP bu kapidan gecmez; KVP yalnizca `add()`
     * girdisinde ve `toList()` cikisinda — madde 2.5). EKLEME SIRASI korunur.
     *
     * @return list<array{0: TKey, 1: TValue}>
     */
    #[\Override]
    public function toArray(): array
    {
        $result = [];
        foreach ($this->_slotKeys as $slotKey => $key) {
            $result[] = [$key, $this->_slotValues[$slotKey]];
        }
        return $result;
    }

    #endregion DictionaryInterface
}
