<?php

declare(strict_types=1);

/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections;

use Countable;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\Enumerables\Iterators\GeneratorIterator;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Utils\KeyValuePair;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * Sirlanmis anahtarli, benzersiz anahtarli anahtar/deger sozlugu.
 * .NET SortedDictionary<TKey,TValue> karsiligi.
 *
 * MOTOR (F.12b K-1, kullanici onayli): `SortedSet` ile AYNI motor —
 * sirali native array + binary search (F.12 D-E). Iki paralel liste
 * (Struct-of-Arrays):
 *   keys[i]   = i. anahtar (comparer sirasinda, gap'siz)
 *   values[i] = ayni girdinin degeri (indeks-hizali)
 * INVARIANT: keys daima sirali; count(keys) === count(values); her i
 * icin keys[i] <-> values[i] ayni girdi. Tum mutasyonlar TEK NOKTADAN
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
 * `compare() === 0` (tek kademeli). Default comparer: `Comparer::ordinal()`
 * (bayt sirasi — platform/lokal/ICU surumu bagimsiz; F.35 karari 23.12.2026,
 * eskiden ICU 'und'). Pratik sonucu:
 * `1` int / `1.0` float / `"1"` string AYNI anahtar (<=> sayisal esitligi,
 * her iki modda da ayni) — ctor dedup YALNIZCA comparer ile yapilir.
 * DIKKAT: buyuk/kucuk harf ordinal'de SIRALAMAYI degistirir ('B' < 'a');
 * alfabetik sira isteyen `Comparer::invariant()` veya `culture()` verir.
 *
 * SERILESTIRME (F.21-9a, madde 3.2/3.6/3.8/3.9): payload
 * `['v' => 1, 'd' => sirali pair listesi]` + opsiyonel `'c'` comparer
 * NESNESI; kurulus sort-once (buildFromIterable) — bozuk payload motor
 * degismezlerini (hiza, siralama, benzersizlik) bozamaz; sirasi bozuk
 * payload ONARILIR (F.21-9 probe E: eski varsayilan yuklemede binary
 * search SESSIZ kiriliradi). Comparer serilestirilebilir (F.21-8a: mode +
 * culture etiketi; Collator uyanista yeniden kurulur); CallableComparer
 * fail-fast'ini kendi tasir (madde 2.11).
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
 * GEZINTI (madde 4.10 + 4.12 Faz C, F.21-9b): SNAPSHOT uretici —
 * `getIterator()` govdesi koleksiyonda; her tuketim taze generator.
 * Snapshot mekanizmasi COW: deger tablosunun takma adi govdenin ILK
 * REWIND'inda alinir (`$values = $this->values;`), anahtarlar foreach
 * COW'u ile donar — mutasyon yoksa kopya YOK. Iterasyon sirasinda
 * yapisal degisiklik (ekleme/silme/clear) akisa YANSIMAZ (PHP native
 * array semantigi). Eski LIVE + version counter karari kaldirildi:
 * `_version` property'si PHP `==` esitligini bozuyordu. Overwrite
 * (mevcut anahtarin degerini degistirme) zaten snapshot'i etkilemez.
 *
 * IKI-TABLO TUZAGI (OrderedDictionary `93888c9` emsali — SoA motoru):
 * deger CANLI okunursa (`$this->values[$i]`) tur ici remove/clear silinen
 * slotta "undefined key" + NULL SIZINTISI uretir (F.21-9 probe P7/P8
 * kaniti: b→3 kaymasi, c→NULL). Takma ad bu yuzden govde basinda alinir.
 *
 * Iterasyon = SIRALAMA SIRASI (anahtar sirasi). Uretilen anahtar = GERCEK
 * anahtar (Dictionary paritesi); object/float anahtar PHP foreach limitine
 * tabi (Dictionary ile ayni sinirlama — object anahtar icin getKeys/toArray).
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
class SortedDictionary implements DictionaryInterface, IteratorAggregate, JsonSerializable
{

    #region fields

    /**
     * Motor: sirali anahtar listesi (comparer sirasinda, gap'siz).
     *
     * @var list<TKey>
     * @internal
     */
    private array $keys = [];

    /**
     * Motor: keys ile indeks-hizali deger listesi.
     *
     * @var list<TValue>
     * @internal
     */
    private array $values = [];

    /**
     * Siralama karsilastiricisi — 2.12 NULL-TEMSIL (F.21-9a): `null` =
     * varsayilan (`Comparer::ordinal()`, F.35). Deger ctor'da degil HER OKUMA
     * NOKTASINDA `?? Comparer::ordinal()` ile cozulur; boylece "null =
     * default" tek kaynak olur ve madde 3.9'un serilestirme kurali dogal
     * cikar (default payload'a hic yazilmaz). Uc kardesiyle (Dictionary/
     * HashSet/OrderedSet) + SortedSet 8a ile hizali: protected + varsayilan
     * null.
     *
     * @var ComparerInterface|null
     * @internal
     */
    protected ?ComparerInterface $_comparer = null;

    private const SERIALIZATION_VERSION = 1;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue>|null $items    sort-once kurulur (K-8).
     * @param ComparerInterface|callable|null $comparer `Comparer::ordinal()`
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
        // 2.12 null-temsil (F.21-9a, SortedSet `eab191d` kalibi): varsayilan
        // (null) VE acikca verilen `Comparer::ordinal()` (singleton ayni
        // kimlik — F.20d-2b + F.35) null'a indirgenir; "null = default" tek
        // kaynak. F.35'te varsayilan invariant()'dan ordinal'a gectigi icin
        // indirgenecek kimlik de ordinal'dir.
        // Callable sarmalama onceligi korunur (madde 2.11: once instanceof,
        // sonra is_callable).
        $normalized = Comparer::normalize($comparer, Comparer::ordinal());
        $this->_comparer = $normalized === Comparer::ordinal() ? null : $normalized;
        if ($items === null) {
            return;
        }
        $this->buildFromIterable($items);
    }

    #endregion ctor

    #region utils

    /**
     * Binary search cekirdegi (yalnizca keys uzerinde; SortedSet'ten miras).
     *
     * @param TKey $key
     * @return int Bulunduyse index (>=0); bulunamadiysa `-insertionPoint - 1`
     *             (insertionPoint = anahtarin sirali yerlesmesi gereken konum).
     *             Bulundurma VE ekleme ayni aramayi paylasir.
     */
    protected function findSlot(mixed $key): int
    {
        $comparer = $this->_comparer ?? Comparer::ordinal();
        $keys = $this->keys;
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
     * keys/values icinde gecerli ekleme noktasi oldugunu garanti eder.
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
        array_splice($this->keys, $pos, 0, [$key]);
        array_splice($this->values, $pos, 0, [$value]);
    }

    /**
     * TEK-nokta silme (hiza invariant'inin koruyucusu).
     *
     * @param int $index gecerli (>=0, <count) indeks
     * @return void
     */
    protected function removeAt(int $index): void
    {
        array_splice($this->keys, $index, 1);
        array_splice($this->values, $index, 1);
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
        $comparer = $this->_comparer ?? Comparer::ordinal();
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
        $this->keys = $keys;
        $this->values = $values;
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
    /**
     * Ekleme/guncellemenin TEK motoru (F.27-G6c: B2 tek-probe göcü,
     * Dictionary kalibi — detayli B2 notu orada). findSlot zaten TEK probe
     * (binary search); politika o tek aramanin dallanmasidir.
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
        $slot = $this->findSlot($key);
        if ($slot >= 0) {
            if ($onConflict === KeyConflict::FirstWins) {
                return false;
            }
            if ($onConflict === KeyConflict::Throw) {
                throw new InvalidArgumentException(
                    'An item with the same key has already been added.',
                    argumentName: 'key'
                );
            }
            // LastWins: mevcut anahtarin degeri: sira/boyut degismez —
            // snapshot'i etkilemez (madde 4.10).
            $this->values[$slot] = $value;
            return false;
        }
        $this->insertAt(-$slot - 1, $key, $value);
        return true;
    }

    #endregion utils

    #region methods

    /**
     * @return ComparerInterface
     */
    public function getComparer(): ComparerInterface
    {
        return $this->_comparer ?? Comparer::ordinal();
    }

    /**
     * Koleksiyonun kendi siralama karsilastiricisindan turetilen esitlik
     * karsilastirici ADAPTERI (madde 2.4 IKINCI UYGULAYICI, F.21-9a;
     * SortedSet `eab191d` kalibi): esitlik olcuti `compare() === 0`.
     *
     * Adapter property'de TUTULMAZ, her cagrida taze uretilir (state
     * koleksiyonda kalir; madde 2.12 getter semantigiyle uyum). Hash
     * tabanli tuketicilerde KULLANILAMAZ: `getHashCodeObject()`
     * NotSupportedException atar (hash'lenemezlik kaniti adapterin
     * icinde).
     *
     * @return EqualityComparerInterface
     */
    public function getEqualityComparer(): EqualityComparerInterface
    {
        return new ComparisonEqualityComparer($this->getComparer());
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
            $value = $this->values[$slot];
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
        $outValues = $this->values[$slot];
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
        foreach ($this->values as $v) {
            if ($comparer->equalsObjects($v, $value)) {
                return true;
            }
        }
        return false;
    }

    #endregion methods

    #region DictionaryInterface

    /**
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return count($this->keys);
    }

    /**
     * Anahtarlari SIRALAMA SIRASIYLA tembel (lazy) akis olarak dondurur.
     * CACHE YOK (K-5): her cagrida taze Enumerable.
     *
     * F.21-9b (madde 4.12 Faz C, OrderedDictionary `93888c9` kalibi):
     * koleksiyon govdeli closure uretici + `countFn` — sayim O(1) kanali
     * (generator Countable olamaz; eski iterator'in Countable'ini countFn
     * devralir). Anahtar semantigi paritesi: key = ureticinin 0..n-1
     * sayaci (eski OnlyKeys modu).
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
                foreach ($this->keys as $key) {
                    yield $key;
                }
            },
            fn(): int => count($this->keys)
        ));
    }

    /**
     * Degerleri (anahtar sirasiyla) tembel (lazy) akis olarak dondurur.
     * CACHE YOK (K-5). Uretici/sayim F.21-9b — `getKeys()` ile ayni kalip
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
                foreach ($this->values as $value) {
                    yield $value;
                }
            },
            fn(): int => count($this->values)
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
        // F.21-9b (madde 4.12 M6 Faz C, OrderedSet `ecdb76b` kalibi):
        // KOLEKSIYONUN KENDISI verilir, getIterator() SONUCU DEGIL — fabrika
        // IteratorAggregate dalinda getIterator() cagrisini saklar, her
        // tuketimde taze generator ceker (generator govdeyle SONUC sabitleme
        // "already closed generator" olurdu); sayim O(1) kanali koleksiyonun
        // kendi Countable kapisi.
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
     * Mevcut koleksiyona toplu ekler (F.21-9b, madde 4.12 Faz C ile
     * birlikte sort-once merge). Duplicate anahtarda ATAR (D2).
     *
     * ESKI HAL (incremental): her eklemede 2× `array_splice` memmove →
     * O(m·log n + m·n). Olcum (probe P15, 100k taban + 10k girdi):
     * 8179 ms. YENI: girdiyi topla → TEK usort (O(m log m)) → girdi ici
     * komsu-duplicate taramasi → iki-sirali-merge (O(n+m), cakisma = D2
     * hatasi) → TEK atama.
     *
     * ATOMISITE (F.21-9b iyilestirmesi): hata durumunda motor HIC
     * DEGISMEZ — yeni diziler kurulur, atama en sonda. Eski incremental
     * yol hata atildiginda yarisi eklenmis koleksiyon birakirdi.
     *
     * @param iterable<TKey, TValue> $items
     * @return void
     * @throws InvalidArgumentException null anahtar (K-7/D3) / duplicate anahtar (D2)
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        $comparer = $this->_comparer ?? Comparer::ordinal();
        /** @var list<array{0: TKey, 1: TValue}> $pairs */
        $pairs = [];
        foreach ($items as $key => $value) {
            if ($key === null) {
                throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
            }
            $pairs[] = [$key, $value];
        }
        if ($pairs === []) {
            return;
        }
        usort($pairs, static fn(array $a, array $b): int => $comparer->compare($a[0], $b[0]));
        $m = count($pairs);
        // Girdi ici duplicate: sort `compare() === 0` olanlari komsu yaptigi
        // icin tarama O(m) biter (buildFromIterable ile ayni kural).
        for ($i = 1; $i < $m; $i++) {
            if ($comparer->compare($pairs[$i - 1][0], $pairs[$i][0]) === 0) {
                throw new InvalidArgumentException(
                    'An item with the same key has already been added.',
                    argumentName: 'key'
                );
            }
        }
        $keys = $this->keys;
        $values = $this->values;
        $n = count($keys);
        if ($n === 0) {
            foreach ($pairs as $pair) {
                $keys[] = $pair[0];
                $values[] = $pair[1];
            }
            $this->keys = $keys;
            $this->values = $values;
            return;
        }
        // Iki-sirali-merge (iki imlec). Esitlik = ayni anahtar → D2 hatasi.
        $newKeys = [];
        $newValues = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            $c = $comparer->compare($keys[$i], $pairs[$j][0]);
            if ($c === 0) {
                throw new InvalidArgumentException(
                    'An item with the same key has already been added.',
                    argumentName: 'key'
                );
            }
            if ($c < 0) {
                $newKeys[] = $keys[$i];
                $newValues[] = $values[$i];
                $i++;
            } else {
                $newKeys[] = $pairs[$j][0];
                $newValues[] = $pairs[$j][1];
                $j++;
            }
        }
        while ($i < $n) {
            $newKeys[] = $keys[$i];
            $newValues[] = $values[$i];
            $i++;
        }
        while ($j < $m) {
            $newKeys[] = $pairs[$j][0];
            $newValues[] = $pairs[$j][1];
            $j++;
        }
        $this->keys = $newKeys;
        $this->values = $newValues;
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        if (count($this->keys) > 0) {
            $this->keys = [];
            $this->values = [];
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
     * Siralama sirasiyla (anahtar, deger) üretir (F.21-9b, madde 4.12
     * Faz C; OrderedDictionary `93888c9` kalibi).
     *
     * IKI-TABLO COW: deger tablosunun takma adi govdenin ILK REWIND'inda
     * alinir — anahtarlar foreach COW'u ile donar. Mutasyon yoksa sifir
     * kopya; mutasyon aninda tek ayrisma (native foreach semantiginin
     * birebir karsiligi, 4.10 snapshot). Naif govde (`$this->values[$i]`
     * canli okuma) tur ici remove/clear'da null sizdirir — P7/P8 kaniti.
     *
     * @return \Generator<TKey, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $values = $this->values;
        foreach ($this->keys as $i => $key) {
            yield $key => $values[$i];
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
        return $slot >= 0 ? $this->values[$slot] : null;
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
     * @throws InvalidArgumentException null key (K-7/D3) / duplicate key (D2)
     */
    #[\Override]
    public function addKeyValue(mixed $key, mixed $value): void
    {
        $this->insert($key, $value, KeyConflict::Throw);
    }

    /**
     * try/catch YOK (K2 deseni): null key -> false; mevcut key -> false.
     *
     * F.27-G6c (B2): ESKI `containsKey()` + `insert()` ikilisi ayni anahtar
     * icin aramayi IKI kez yapardi; artik tek probe (Dictionary kalibi).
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
     * TEK-PROBE sozlesmesi (Dictionary kalibi): findSlot TEK arama; cakisma
     * politikasi o aramanin dallanmasidir.
     *
     * @param mixed $key
     * @param mixed $value
     * @param KeyConflict $onConflict Throw: cakismada InvalidArgumentException;
     *        FirstWins: mevcut deger kalir; LastWins: deger yerinde guncellenir.
     * @return bool Kayit YENI eklendiyse true; mevcut kayda politikayla
     *         dokunulduysa false.
     * @throws InvalidArgumentException null key (K-7/D3) / Throw + cakisma.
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
        $n = count($this->keys);
        for ($i = 0; $i < $n; $i++) {
            $list->add(new KeyValuePair($this->keys[$i], $this->values[$i]));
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
        $n = count($this->keys);
        for ($i = 0; $i < $n; $i++) {
            $result[] = [$this->keys[$i], $this->values[$i]];
        }
        return $result;
    }

    #endregion DictionaryInterface

    #region Serialization

    /**
     * Nesnenin serilestirilecek durumunu dondurur (F.21-9a, madde 3.2;
     * SortedSet `eab191d` kalibi).
     *
     * Payload = sirali pair listesi (4.11 semasi — `toArray` ile ayni kapi)
     * + versiyon etiketi (3.6) + opsiyonel comparer NESNESI (3.9 —
     * `allowed_classes` filtresi boylece comparera da uygulanir; default,
     * 2.12 null-temsil sayesinde alana HIC yazilmaz). Motor saf veri
     * oldugundan (hash/slot yok) `__unserialize` sort-once yeniden kurar —
     * bozuk payload hiza/siralama/benzersizlik degismezlerini kiramaz.
     *
     * @return array{v: int, d: list<array{0: TKey, 1: TValue}>, c?: ComparerInterface}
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
     * Verilen veri dizisinden nesne durumunu geri yukler (madde 3.8
     * payload dogrulamasi ZORUNLU).
     *
     * Kurulus sort-once (`buildFromIterable`): payload sirasina guvenilmez —
     * hiza, siralama ve benzersizlik degismezleri mutlak kurulur; duplicate
     * anahtar D2 dogal yoldan reddedilir (Dictionary `e05eea8` kalibi).
     * Null anahtar pair dogrulama dongusunde reddedilir — generator'a
     * inilmez (PHP generator'da null anahtar "" olur; K-7/D3 kilidi onemli).
     * Sirasi bozuk payload ONARILIR (F.21-9 probe E: eski varsayilan
     * yukleme binary search'i SESSIZ kiriyordu). `Comparer::ordinal()`
     * acik payload'i kendiliginden 2.12 null-temsil'e doner (ctor
     * indirgemesiyle ayni kural — 8a).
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
                'Invalid serialized SortedDictionary payload: expected ["v" => int, "d" => array].'
            );
        }
        if ($data['v'] !== self::SERIALIZATION_VERSION) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unsupported serialized SortedDictionary format version: %s (expected %d).',
                    var_export($data['v'], true),
                    self::SERIALIZATION_VERSION
                )
            );
        }
        // Madde 3.9: 'c' alani varsa ComparerInterface olmali.
        if (array_key_exists('c', $data)
            && $data['c'] !== null
            && !$data['c'] instanceof ComparerInterface
        ) {
            throw new InvalidArgumentException(
                'Invalid serialized SortedDictionary payload: "c" must be a ComparerInterface.'
            );
        }
        foreach ($data['d'] as $pair) {
            if (!is_array($pair) || count($pair) !== 2
                || !array_key_exists(0, $pair) || !array_key_exists(1, $pair)
            ) {
                throw new InvalidArgumentException(
                    'Invalid serialized SortedDictionary payload: "d" must be a list of [key, value] pairs.'
                );
            }
            // K-7/D3 kilidi: null anahtar generator'a inilmeden reddedilir
            // (generator null anahtari ""ya cevirir — D3 kaybolurdu).
            if ($pair[0] === null) {
                throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
            }
        }
        if (isset($data['c'])) {
            $this->_comparer = $data['c'] === Comparer::ordinal()
                ? null
                : $data['c'];
        }
        $pairs = $data['d'];
        $this->buildFromIterable(
            (static function (array $pairs): \Generator {
                foreach ($pairs as $pair) {
                    yield $pair[0] => $pair[1];
                }
            })($pairs)
        );
    }

    #endregion Serialization

    #region JsonSerializable

    /**
     * JSON'a gidecek veriyi dondurur (F.21-9a, madde 3.3).
     *
     * Eski hali: `jsonSerialize` YOKTU → `json_encode` ic yapiyi sizdiriyordu
     * ({"_keys":[...],"_values":[...],"_comparer":{}} — F.21-9 probe P3
     * kaniti). Sozluk semantigi: 4.11 pair semasi, sira = SIRALAMA SIRASI
     * (`toArray` ile ayni kapi — 4.2 ucuncu kural birebir).
     *
     * @link https://www.php.net/jsonserializable.jsonserialize
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    #endregion JsonSerializable
}
