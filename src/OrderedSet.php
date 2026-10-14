<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections;

use Countable;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Iterators\OrderedSetIterator;
use Gek\Collections\Utils\ChainSentinel;
use IteratorAggregate;
use Traversable;

/**
 * Ekleme sirasini koruyan, benzersiz ogeler kumesi.
 *
 * PORT NOTU (F.13): .NET karsiligi YOKTUR — bu sinif bir port degil,
 * komsu dillerin "ekleme sirasi koruyan set"lerinin (Java `LinkedHashSet`,
 * Python 3.7+ `dict`/`set`, JS `Set`) kütüphane muadilidir. API yuzeyi
 * `HashSet` ile birebir aynidir (`SetInterface` tam); TEK fark GEZINTI
 * SIRASIDIR: HashSet kova/hash sirasini verirken (sozlesme degil),
 * OrderedSet EKLEME SIRASINI sozlesme olarak verir.
 *
 * AD CARPISMASI (K-10): `OrderedEnumerable` (LINQ SIRALAMA tarafi — `thenBy`
 * ailesi, kullanici tarafinda dogrudan kullanimi olmayan ic tip) ile
 * ILGISI YOKTUR. Buradaki "Ordered" = EKLEME sirasi, siralama degil.
 *
 * MOTOR (F.13 K-1, "hash index + slot native array"): uc tablo, hepsi PHP
 * native array (buyume C tarafinda, spike'siz):
 *   _slots[$slotKey]  = TValue              → SIRA KAYNAGI: PHP native
 *     array'in KENDI insertion-order garantisi (`unset` kalanlarin sirasini
 *     KORUR — probe ile kanitli). Slot numaralari monoton artar, bosalan
 *     numaralar geri alinmaz (compaction YOK; cezasi olculdu, bkz. faz).
 *   _index[$hash]     = int (slotKey)       → TEKIL oge (cakismasiz hizli yol)
 *   _index[$hash]     = ChainSentinel       → o hash icin zincir var:
 *   _chains[$hash]    = list<slotKey>
 *
 * Cakisma OLMAYAN yol (pratikte tum is yuku) SIFIR ek katman; zincir TEK
 * SLOTKEY'e duserse `_index`'e geri dusurulur (`settleChain`). Rehash/
 * expand/load-factor/tombstone YOK (F.11 deseni).
 *
 * ESITLIK (K-2): `EqualityComparerInterface` (hash ailesi) — `ComparerInterface`
 * (siralama) bu sinifta YERI YOK. Default: `EqualityComparer::Default()`
 * (`equalsObjects` = `===`). SONUC: `1` int / `1.0` float / `"1"` string /
 * `true` AYRI uyelerdir (`SortedSet`'te comparer esitligi nedeniyle AYNI
 * uyeydi — bilincli fark). Null uye izindir (K-5; hash 0).
 *
 * CTOR COMPARER KURALI (D-C, Guidelines §1): ctor comparator'u INTERFACE
 * ONLY — closure/callable YASAK.
 *
 * GEZINTI (K-3/K-4): LIVE iterator + version counter — yapisal degisiklik
 * (basarili add / remove / clear / removeWhere / set operasyonu) sirasinda
 * foreach → InvalidOperationException (.NET "collection was modified").
 * Iterasyon = EKLEME SIRASI; `key()` = 0..n-1 indis.
 *
 * SET OPERASYONLARI SIRASI (K-6, "ilk gorulme sirasi"): unionWith → mevcut
 * uyeler KONUMLARINI KORUR, yenileri `other` sirasiyla SONA eklenir;
 * intersectWith → BU kumenin sirasi korunur, other'den uye GIRMEZ;
 * symmetricExceptWith → ortak uyeler silinir, other'den gelen yeniler sona
 * eklenir; exceptWith → kalanlarin sirasi aynen korunur.
 *
 * @template TValue Kumeyi olusturan ogelerin turu.
 *
 * @implements SetInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class OrderedSet implements SetInterface, IteratorAggregate
{

    /**
     * `findSlot` cikti icin "bulunamadi" isareti (slotKey'ler >= 0).
     * @internal
     */
    public const NOT_FOUND = -1;

    /**
     * PHP native array negatif int anahtari MUTLAK DEGERE normalize eder →
     * negatif hash'lere dogrudan anahtar olarak gidilmez (HashSet ile ayni
     * kural). Esit hash → esit anahtar; normalizasyon cakismalari zincirde
     * cozulur.
     * @internal
     */
    private const HASH_KEY_MASK = 0x7FFFFFFFFFFFFFFF;

    #region fields

    /**
     * SIRA KAYNAGI: slotKey → uye. Anahtarlar seyrektir (gap'li); gezinti
     * sirasi = PHP array'in kendi ekleme sirasi.
     *
     * @var array<int, TValue>
     * @internal
     */
    public array $_slots = [];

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
     * Yapay degisiklik sayaci (version counter, K-3 / D-D mirasi).
     *
     * @var int
     * @internal
     */
    public int $_version = 0;

    /**
     * @var EqualityComparerInterface
     * @internal
     */
    public EqualityComparerInterface $_comparer;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null          $items
     * @param EqualityComparerInterface|null $comparer `EqualityComparer::Default()`
     *                                                 varsayilan (K-2).
     *                                                 D-C: ctor callable/closure
     *                                                 kabul ETMEZ.
     */
    public function __construct(?iterable $items = null, ?EqualityComparerInterface $comparer = null)
    {
        $this->_comparer = $comparer ?? EqualityComparer::Default();
        if ($items === null) {
            return;
        }
        if ($items instanceof self && self::equalityComparersAreEqual($this, $items)) {
            $this->constructFrom($items);
            return;
        }
        $this->unionWith($items);
    }

    #endregion ctor

    #region utils

    /**
     * @param int $hash
     * @return int<0,max> native array anahtari olarak guvenli hash
     */
    private function hashKey(int $hash): int
    {
        return $hash < 0 ? $hash & self::HASH_KEY_MASK : $hash;
    }

    /**
     * Uyenin index anahtari (null uye → 0; HashSet ile ayni kural, K-5).
     *
     * @param TValue $item
     * @return int<0,max>
     */
    private function hashOf(mixed $item): int
    {
        return $item !== null
            ? $this->hashKey($this->_comparer->getHashCodeObject($item))
            : 0;
    }

    /**
     * @param TValue $item
     * @return int Bulunan uyenin slotKey'i (>= 0); yoksa NOT_FOUND (-1).
     */
    protected function findSlot(mixed $item): int
    {
        $comparer = $this->_comparer;
        $hash = $this->hashOf($item);
        $slot = $this->_index[$hash] ?? null;
        if ($slot === null) {
            return self::NOT_FOUND;
        }
        if (!is_object($slot)) {
            return $comparer->equalsObjects($this->_slots[$slot], $item) ? $slot : self::NOT_FOUND;
        }
        foreach ($this->_chains[$hash] as $slotKey) {
            if ($comparer->equalsObjects($this->_slots[$slotKey], $item)) {
                return $slotKey;
            }
        }
        return self::NOT_FOUND;
    }

    /**
     * Insert cekirdegi (set semantigi: mevcut ogeler sessizce yok sayilir).
     * Yeni uye HER ZAMAN sona eklenir (K-6 — sira = ekleme sirasi).
     *
     * @param TValue $item
     * @return bool true = eklendi (yeni benzersiz), false = zaten mevcut
     */
    protected function addIfNotPresent(mixed $item): bool
    {
        $comparer = $this->_comparer;
        $hash = $this->hashOf($item);
        $slot = $this->_index[$hash] ?? null;
        // HIZLI YOL: hash henuz bos.
        if ($slot === null) {
            $slotKey = $this->_nextSlot++;
            $this->_slots[$slotKey] = $item;
            $this->_index[$hash] = $slotKey;
            $this->_count++;
            $this->_version++;
            return true;
        }
        if (!is_object($slot)) {
            if ($comparer->equalsObjects($this->_slots[$slot], $item)) {
                return false;
            }
            // Cakisma: tekil uye zincire tasinir (eski slot once — sira).
            $slotKey = $this->_nextSlot++;
            $this->_slots[$slotKey] = $item;
            $this->_index[$hash] = ChainSentinel::get();
            $this->_chains[$hash] = [$slot, $slotKey];
            $this->_count++;
            $this->_version++;
            return true;
        }
        // ZINCIR yolu (nadirdir; crc64-cifti 100k'da 0 cakisma olcumu).
        foreach ($this->_chains[$hash] as $existing) {
            if ($comparer->equalsObjects($this->_slots[$existing], $item)) {
                return false;
            }
        }
        $slotKey = $this->_nextSlot++;
        $this->_slots[$slotKey] = $item;
        $this->_chains[$hash][] = $slotKey;
        $this->_count++;
        $this->_version++;
        return true;
    }

    /**
     * Silme sonrasi zincir durumlandirmasi: bos zincir → ikisinden de
     * unset; TEK SLOTKEY → `_index`'e geri dus (hizli yol yeniden);
     * 2+ → ayni kalsin (F.11 deseni).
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
     * Filtre sonrasi index/chains tablolarini sifirdan kurar (O(n)).
     * `_slots` ANAHTARLARI (slotKey) KORUNARAK gelir → ekleme sirasi
     * bozulmaz (K-6). `_nextSlot` ve `_count` korunur; versiyon artar.
     *
     * @param array<int, TValue> $slots
     */
    protected function rebuildLookup(array $slots): void
    {
        $this->_slots = $slots;
        $this->_index = [];
        $this->_chains = [];
        $comparer = $this->_comparer;
        foreach ($slots as $slotKey => $item) {
            $hash = $item !== null
                ? $this->hashKey($comparer->getHashCodeObject($item))
                : 0;
            $slot = $this->_index[$hash] ?? null;
            if ($slot === null) {
                $this->_index[$hash] = $slotKey;
                continue;
            }
            if (!is_object($slot)) {
                $this->_index[$hash] = ChainSentinel::get();
                $this->_chains[$hash] = [$slot, $slotKey];
                continue;
            }
            $this->_chains[$hash][] = $slotKey;
        }
        $this->_count = count($slots);
        $this->_version++;
    }

    /**
     * Kosulu saglamayan ogeleri kaldirir (sira korunur). Degisiklik yoksa
     * version ARTMAZ (iterator'i gereksiz yere kirilmaz).
     *
     * @param callable(TValue): bool $keep
     */
    protected function retain(callable $keep): void
    {
        $kept = [];
        foreach ($this->_slots as $slotKey => $item) {
            if ($keep($item)) {
                $kept[$slotKey] = $item;
            }
        }
        if (count($kept) === $this->_count) {
            return;
        }
        $this->rebuildLookup($kept);
    }

    /**
     * @param self<TValue> $other
     * @return void
     */
    protected function constructFrom(self $other): void
    {
        // PHP array COW: atama derin kopya gerektirmez (F.13 K-1).
        $this->_slots = $other->_slots;
        $this->_index = $other->_index;
        $this->_chains = $other->_chains;
        $this->_count = $other->_count;
        $this->_nextSlot = $other->_nextSlot;
    }

    /**
     * @param self<TValue> $set1
     * @param self<TValue> $set2
     */
    protected static function equalityComparersAreEqual(self $set1, self $set2): bool
    {
        return $set1->_comparer->equals($set2->_comparer);
    }

    /**
     * @param self<TValue> $other
     * @return bool her uye $other'da var mi (kisa devre)
     */
    protected function isSubsetOfSetWithSameComparer(self $other): bool
    {
        foreach ($this->_slots as $item) {
            if (!$other->contains($item)) {
                return false;
            }
        }
        return true;
    }

    /**
     * $other'da TEK gecis, iki sayac (HashSet/SortedSet deseninin slot
     * motoruna portu):
     *   [0] $uniqueFoundCount : other'da bulunan, BU SET'TE de olan
     *                           BENZERSIZ ogelerin sayisi (dup'lar bir kez).
     *   [1] $unfoundCount     : other'da olup bu set'te OLMAYAN ogeler.
     *
     * Motor avantaji: `findSlot` HASH degil BENZERSIZ slotKey dondurur →
     * deger-benzersizligi `seenSlots` ile O(1) dogrulanir (HashSet'in
     * `seenByHash` lineer aramasi burada gerekmez).
     *
     * Sozlesmeler (n = count($this)):
     *   isSubsetOf       ⇔ uniqueFoundCount === n
     *   isProperSubsetOf ⇔ uniqueFoundCount === n && unfoundCount > 0
     *   setEquals        ⇔ unfoundCount === 0 && uniqueFoundCount === n
     *
     * NOT (generator): $other TEK KERE gezerilir ve tuketilir.
     *
     * @param iterable<TValue> $other
     * @param bool             $returnIfUnfound
     * @return array{0: int, 1: int} [uniqueFoundCount, unfoundCount]
     */
    protected function checkUniqueAndUnfoundElements(iterable $other, bool $returnIfUnfound): array
    {
        if ($this->_count === 0) {
            $numElementsInOther = 0;
            /** @noinspection PhpLoopNeverIteratesInspection */
            foreach ($other as $ignored) {
                $numElementsInOther++;
                break;
            }
            return [0, $numElementsInOther];
        }

        $uniqueFoundCount = 0;
        $unfoundCount = 0;
        /** @var array<int, true> $seenSlots */
        $seenSlots = [];
        foreach ($other as $item) {
            $slotKey = $this->findSlot($item);
            if ($slotKey >= 0) {
                if (!isset($seenSlots[$slotKey])) {
                    $seenSlots[$slotKey] = true;
                    $uniqueFoundCount++;
                }
                continue;
            }
            $unfoundCount++;
            if ($returnIfUnfound) {
                break;
            }
        }
        return [$uniqueFoundCount, $unfoundCount];
    }

    /**
     * Genel (ayni-comparer garantisi olmayan) kesisim yolu: other'in
     * benzersiz degerleri keep-set'te toplanir, tek geciste filtrelenir.
     * K-6: BU kumenin sirasi korunur, other'den uye girmez.
     *
     * @param iterable<TValue> $other
     */
    protected function intersectWithIterable(iterable $other): void
    {
        $keepSet = new self();
        $keepSet->_comparer = $this->_comparer;
        foreach ($other as $item) {
            $keepSet->addIfNotPresent($item);
        }
        if ($keepSet->_count === 0) {
            $this->clear();
            return;
        }
        $this->retain(static fn(mixed $item): bool => $keepSet->contains($item));
    }

    /**
     * .NET SymmetricExceptWith semantigi: sonuc = (this ∪ other) \ (this ∩ other).
     * K-6 sirasi: ortak uyeler SILINIR, other'da olan yeniler SONA eklenir.
     *
     * DUP TUZAGI (bilincli koruma): `other` ayni degerden IKI kez icerirse
     * ikinci gorunum "zaten mevcut" olur — bu "ortak uye" DEGIL, bu islemde
     * eklenen bir uye demektir ve SİLINMEMELIDIR. Bu yuzen `other` bir
     * benzersizlik koruyucusundan gecirilir (HashSet'in F.11 yolundaki
     * latent davranis farki burada tekrarlanmaz; test ile kilitli).
     *
     * @param iterable<TValue> $other
     */
    protected function symmetricExceptWithIterable(iterable $other): void
    {
        $seen = new self();
        $seen->_comparer = $this->_comparer;
        $toRemove = [];
        foreach ($other as $item) {
            if (!$seen->addIfNotPresent($item)) {
                continue; // other'da tekrar → ilk gorunum isledi
            }
            if (!$this->addIfNotPresent($item)) {
                $toRemove[] = $item; // bu sette ZATEN vardi → ortak
            }
        }
        foreach ($toRemove as $item) {
            $this->remove($item);
        }
    }

    #endregion utils

    #region methods

    /**
     * @return EqualityComparerInterface
     * @noinspection PhpUnused
     */
    public function getComparer(): EqualityComparerInterface
    {
        return $this->_comparer;
    }

    /**
     * Kosulu karsilayan ogeleri kaldirir; kaldirilan sayisini dondurur.
     * Tek dogrusal gecis; kalanlarin ekleme sirasi korunur (K-6).
     *
     * @param callable(TValue): bool $match
     * @return int
     * @noinspection PhpUnused
     */
    public function removeWhere(callable $match): int
    {
        $kept = [];
        $removed = 0;
        foreach ($this->_slots as $slotKey => $item) {
            if ($match($item)) {
                $removed++;
            } else {
                $kept[$slotKey] = $item;
            }
        }
        if ($removed > 0) {
            $this->rebuildLookup($kept);
        }
        return $removed;
    }

    /**
     * Kopyalanan ornek bagimsizdir. `$_slots`/`$_index`/`$_chains`: PHP
     * COW (mutasyon C tarafinda taze dizi uretir) — derin kopya ZORUNLU
     * DEGIL (F.13 K-1: node motorunun paylasilan-nesne tuzağı burada YOK).
     * `$_nextSlot`/`$_count`/`$_version`: int (deger tipi). `$_comparer`:
     * immutable servis nesnesi (paylasilir).
     *
     * @return void
     */
    public function __clone(): void
    {
    }

    #endregion methods

    #region SetInterface

    /**
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return $this->_count;
    }

    /**
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function add(mixed $item): void
    {
        $this->addIfNotPresent($item);
    }

    /**
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $item) {
            $this->addIfNotPresent($item);
        }
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function addSet(mixed $item): bool
    {
        return $this->addIfNotPresent($item);
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        return $this->findSlot($item) >= 0;
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        $comparer = $this->_comparer;
        $hash = $this->hashOf($item);
        $slot = $this->_index[$hash] ?? null;
        if ($slot === null) {
            return false;
        }
        if (!is_object($slot)) {
            if (!$comparer->equalsObjects($this->_slots[$slot], $item)) {
                return false;
            }
            unset($this->_slots[$slot]);
            unset($this->_index[$hash]);
            $this->_count--;
            $this->_version++;
            return true;
        }
        // YERINDE silme (F.11 deseni): zincir REFERANS uzerinden mutasyon.
        $chain = &$this->_chains[$hash];
        foreach ($chain as $i => $slotKey) {
            if ($comparer->equalsObjects($this->_slots[$slotKey], $item)) {
                unset($this->_slots[$slotKey]);
                unset($chain[$i]);
                $chain = array_values($chain);
                $this->_count--;
                $this->_version++;
                $this->settleChain($hash, $chain);
                return true;
            }
        }
        return false;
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
        $this->_slots = [];
        $this->_index = [];
        $this->_chains = [];
        $this->_count = 0;
        $this->_version++;
        // NOT (K-1): $_nextSlot SIFIRLANMAZ — monotonluk korunur.
    }

    /**
     * Ekleme sirasindaki liste (snapshot; evrensel cikis kapisi).
     *
     * Kume semantigi geregi anahtarlar dusurulur (HashSet/SortedSet ile
     * ayni kural): slot numaralari array icinde anlam tasimaz.
     *
     * @return list<TValue>
     */
    #[\Override]
    public function toArray(): array
    {
        return array_values($this->_slots);
    }

    /**
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): EnumerableInterface
    {
        // F.18 madde 0 (S-3 garantisi): ctor'daki kendi EQ comparer'ini
        // Enumerable'a mirasla. Per-call verilirse O kazanir (S-1).
        return new Enumerable(
            $this->getIterator(),
            $equalityComparer ?? $this->_comparer,
            $comparer
        );
    }

    /**
     * K-6: mevcut uyeler KONUMLARINI KORUR, yenileri $other sirasiyla
     * sona eklenir (Java LinkedHashSet / Python dict.fromkeys davranisi).
     *
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function unionWith(iterable $other): void
    {
        if ($other === $this) {
            return;
        }
        foreach ($other as $item) {
            $this->addIfNotPresent($item);
        }
    }

    /**
     * K-6: kalanlarin ekleme sirasi aynen korunur.
     *
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function exceptWith(iterable $other): void
    {
        if ($this->_count === 0) {
            return;
        }
        if ($other === $this) {
            $this->clear();
            return;
        }
        foreach ($other as $item) {
            $this->remove($item);
        }
    }

    /**
     * K-6: BU kumenin sirasi korunur; $other'den yeni uye GIRMEZ.
     *
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function intersectWith(iterable $other): void
    {
        if ($this->_count === 0 || $other === $this) {
            return;
        }
        if (is_array($other) && count($other) === 0) {
            $this->clear();
            return;
        }
        if ($other instanceof Countable && $other->count() === 0) {
            $this->clear();
            return;
        }
        if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
            $this->retain(static fn(mixed $item): bool => $other->contains($item));
            return;
        }
        $this->intersectWithIterable($other);
    }

    /**
     * K-6: ortak uyeler silinir, $other'den gelen yeniler sona eklenir.
     *
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function symmetricExceptWith(iterable $other): void
    {
        if ($this->_count === 0) {
            $this->unionWith($other);
            return;
        }
        if ($other === $this) {
            $this->clear();
            return;
        }
        $this->symmetricExceptWithIterable($other);
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function isSubsetOf(iterable $other): bool
    {
        if ($this->_count === 0 || $other === $this) {
            return true;
        }
        if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
            if ($this->_count > $other->_count) {
                return false;
            }
            return $this->isSubsetOfSetWithSameComparer($other);
        }
        [$uniqueFoundCount] = $this->checkUniqueAndUnfoundElements($other, false);
        return $uniqueFoundCount === $this->_count;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function isProperSubsetOf(iterable $other): bool
    {
        if ($other === $this) {
            return false;
        }
        if ($other instanceof Countable) {
            if ($other->count() === 0) {
                return false;
            }
            if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
                if ($this->_count >= $other->_count) {
                    return false;
                }
                return $this->isSubsetOfSetWithSameComparer($other);
            }
        }
        [$uniqueFoundCount, $unfoundCount] = $this->checkUniqueAndUnfoundElements($other, false);
        return $uniqueFoundCount === $this->_count && $unfoundCount > 0;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function isSupersetOf(iterable $other): bool
    {
        if ($other === $this) {
            return true;
        }
        if ($other instanceof Countable) {
            if ($other->count() === 0) {
                return true;
            }
            if ($other instanceof self
                && self::equalityComparersAreEqual($this, $other)
                && $other->_count > $this->_count) {
                return false;
            }
        }
        foreach ($other as $item) {
            if (!$this->contains($item)) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function isProperSupersetOf(iterable $other): bool
    {
        if ($this->_count === 0 || $other === $this) {
            return false;
        }
        if ($other instanceof Countable) {
            if ($other->count() === 0) {
                return true;
            }
            if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
                if ($other->_count >= $this->_count) {
                    return false;
                }
                return $other->isSubsetOfSetWithSameComparer($this);
            }
        }
        $rCnt = 0;
        if ($other instanceof EnumerableInterface && $other->tryGetNonEnumeratedCount($rCnt)) {
            if ($rCnt === 0) {
                return true;
            }
        }
        [$uniqueFoundCount, $unfoundCount] = $this->checkUniqueAndUnfoundElements($other, true);
        return $uniqueFoundCount < $this->_count && $unfoundCount === 0;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function overlaps(iterable $other): bool
    {
        if ($this->_count === 0) {
            return false;
        }
        if ($other === $this) {
            return true;
        }
        foreach ($other as $item) {
            if ($this->contains($item)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function setEquals(iterable $other): bool
    {
        if ($other === $this) {
            return true;
        }
        if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
            if ($this->_count !== $other->_count) {
                return false;
            }
            return $this->isSubsetOfSetWithSameComparer($other);
        }
        if ($this->_count === 0 && $other instanceof Countable && $other->count() > 0) {
            return false;
        }
        [$uniqueFoundCount, $unfoundCount] = $this->checkUniqueAndUnfoundElements($other, true);
        return $unfoundCount === 0 && $uniqueFoundCount === $this->_count;
    }

    #endregion SetInterface

    #region IteratorAggregate

    /**
     * LIVE gezinti (K-3): iterator canli `_slots` tablosunu gezer; yapisal
     * degisiklik sirasinda InvalidOperationException. Sira = EKLEME SIRASI;
     * `key()` = 0..n-1 (K-4).
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return new OrderedSetIterator($this);
    }

    #endregion IteratorAggregate
}
