<?php
namespace Gek\Collections;

use Countable;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\ChainSentinel;
use Gek\Collections\Iterators\HashSetIterator;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use IteratorAggregate;
use JsonSerializable;
use Serializable;
use Traversable;

/**
 * Benzersiz ogeler kumesi (hash tabanli). .NET HashSet<T> karsiligi.
 *
 * MOTOR (F.11-pre.5, 2026-10-07): "native array backing + ikili katman" —
 * Dictionary motoru ile AYNI desen (kullanici karari: Dictionary'de
 * kanitlanan desen HashSet'e uyarlandi). Eski motor (free list + prime
 * resize + bagli kova zincirleri) silindi.
 *
 * Iki tablo (PHP native array'in KENDISI asil hashtable; buyuma C
 * tarafinda, spike'siz):
 *   _data[$hash]   = TValue                 → TEKIL oge (cakismasiz hizli yol)
 *   _data[$hash]   = ChainSentinel          → o hash icin zincir var:
 *   _chains[$hash] = [V1, V2, ...]
 *
 * F.17.5 (2026-10-13) — IKI DOGRULUK DÜZELTMESI:
 *  1. Sentinel tespiti `is_object` → `$slot instanceof ChainSentinel`.
 *     Eski tespit, uyenin KENDISI object oldugunda dolu tekil slot'u
 *     "zincir var" sayiyordu → `_chains[$hash]` (yok) okunuyor,
 *     contains/remove/toArray/iterator object üyelerde sessizce
 *     basarisiz oluyordu (probe: f18_probe_object.php).
 *  2. `null` uye `_data`'da TUTULMAZ → ayri `_hasNullSlot` bayragi.
 *     Eski hali `?? null` bos-slot tespitiyle carisiyordu: add(null)
 *     count artiriyor ama contains(null) false, ikinci add(null) duplicate.
 *     OrderedSet K-5 paritesi: null uye iZINLI.
 *
 * Cakisma OLMAYAN yol (pratikte tum is yuku — crc32-cifti 100k'da 0
 * cakisma olcumu) SIFIR ek katman. Zincir TEK OGEYE duserse `_data`'ya
 * geri dusurulur (settleChain; hizli yol yeniden). Rehash/expand/
 * load-factor/tombstone YOK.
 *
 * GEZINTI ANAHTARI: `_data` iterasyonu `hash → oge` verir (bkz.
 * createIterator). Anahtarlar contract DEGILDIR (README'de belgeli).
 *
 * @template TValue Kumeyi olusturan ogelerin turu.
 *
 * @implements SetInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class HashSet implements SetInterface, IteratorAggregate, Serializable, JsonSerializable
{

    /**
     * `findItemIndex` cikti icin "bulunamadi" isareti.
     * @internal
     */
    public const NOT_FOUND = -1;

    /**
     * PHP native array negatif int anahtari MUTLAK DEGERE normalize eder
     * (`[-1][1]` ayni slot) → negatif hash'lere dogrudan anahtar olarak
     * gidilmez. Normalizasyon (eski motorun getBucketRef kurali): sign bit
     * silinir, sonuç [0, PHP_INT_MAX]. Esit hash → esit anahtar (sozlesme
     * korunur); normalizasyon cakismalari zincirde cozulur.
     * @internal
     */
    private const HASH_KEY_MASK = 0x7FFFFFFFFFFFFFFF;

    #region fields

    /**
     * Ana tablo: hash → TEKIL oge (TValue) VEYA `ChainSentinel`
     * (o hash icin `_chains`'de zincir var).
     *
     * F.17.5: tespit `$slot instanceof ChainSentinel` (eskiden `is_object`;
     * object üyelerle cakisiyordu — bkz. sinif dokümani).
     *
     * `null` UYE BURADA TUTULMAZ (bkz. $_hasNullSlot) — `?? null` bos-slot
     * tespitiyle carismamasi icin.
     *
     * NOTE (TValue tip akisi): PHPStan 2.x union'da `ChainSentinel`
     * (object) tasinca TValue'nin object oldugunu varsaymasin diye
     * kullanim noktalarinda `@var` bridge'i (bkz. createIterator).
     *
     * @var array<int, TValue|ChainSentinel>
     * @internal
     */
    public array $_data = [];

    /**
     * Cakisma tablosu: hash → zincir (native list, gap'siz). Zincir hic
     * zaman bos/tekil KALMAZ: remove bos zinciri ikisinden de unset
     * eder, tek ogeligi `_data`'ya geri dusurur.
     *
     * @var array<int, list<TValue>>
     * @internal
     */
    public array $_chains = [];

    /**
     * @var int
     * @internal
     */
    public int $_count = 0;

    protected EqualityComparerInterface|null $_comparer = null;

    /**
     * F.17.5 (2026-10-13): `null` uye bayragi. `null` uye `_data`'da
     * TUTULMAZ — bos-slot tespiti `?? null` ile yapildigi icin `_data`'daki
     * `null` deger "yok" ile carisirdi (contains(null) false, ikinci
     * add(null) duplicate). Ayri bayrak → sicak yol (int/str/object) tek
     * lookup'ta kalir. OrderedSet K-5 paritesi: `null` uye iZINLI.
     *
     * @internal
     */
    protected bool $_hasNullSlot = false;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null   $collection
     * @param int                     $capacity (ikili-katman motorda
     *                                          bilgi amacili; buyuma C
     *                                          tarafinda otomatik).
     *                                          Negatif deger atar.
     * @param EqualityComparerInterface|null $comparer
     * @throws ArgumentOutOfRangeException negatif $capacity'de
     */
    public function __construct(?iterable $collection = null, int $capacity = 0, ?EqualityComparerInterface $comparer = null)
    {
        if ($capacity < 0) {
            throw new ArgumentOutOfRangeException('Capacity must not be negative.', argumentName: 'capacity');
        }
        $this->_comparer = $comparer ?? EqualityComparer::Default();

        if ($collection === null) {
            return;
        }
        if ($collection instanceof self && self::equalityComparersAreEqual($this, $collection)) {
            $this->constructFrom($collection);
            return;
        }
        $this->unionWith($collection);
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
     * Insert cekirdegi (set semantigi: mevcut ogeler sessizce yok sayilir).
     *
     * @param TValue $value
     * @param int    $location Cikti: eklendiyse -1 DEGIL — eklenen ogenin
     *                         "slot" isareti; bulunamadiysa NOT_FOUND
     *                         (-1); mevcut ogeler icin hash kodu. Eski
     *                         motorun BitHelper tabanli set operasyonlari
     *                         artik deger tabanli calisir (F.11-pre.5).
     * @return bool true = eklendi (yeni benzersiz), false = zaten mevcut
     */
    public function addIfNotPresent(mixed $value, &$location): bool
    {
        // F.17.5: `null` uye `_data` disinda, ayri bayrakta tutulur.
        if ($value === null) {
            if ($this->_hasNullSlot) {
                $location = 0;
                return false;
            }
            $this->_hasNullSlot = true;
            $this->_count++;
            $location = 0;
            return true;
        }
        $comparer = $this->_comparer;
        $hash = $this->hashKey($comparer->getHashCodeObject($value));
        $slot = $this->_data[$hash] ?? null;
        // HIZLI YOL: slot bos veya TEKIL.
        if ($slot === null) {
            $this->_data[$hash] = $value;
            $this->_count++;
            $location = $hash;
            return true;
        }
        if (!$slot instanceof ChainSentinel) {
            if ($comparer->equalsObjects($slot, $value)) {
                $location = $hash;
                return false;
            }
            // Cakisma: tekil oge zincire tasinir (slot, sonra yeni oge).
            $this->_data[$hash] = ChainSentinel::get();
            $this->_chains[$hash] = [$slot, $value];
            $this->_count++;
            $location = $hash;
            return true;
        }
        // ZINCIR yolu (senaryoda nadir; crc32-cifti 100k'da 0 cakisma).
        foreach ($this->_chains[$hash] as $item) {
            if ($comparer->equalsObjects($item, $value)) {
                $location = $hash;
                return false;
            }
        }
        $this->_chains[$hash][] = $value;
        $this->_count++;
        $location = $hash;
        return true;
    }

    /**
     * @param TValue $value
     * @return int Bulunan ogeye ait hash (yoksa NOT_FOUND = -1).
     */
    protected function findItemIndex(mixed $value): int
    {
        if ($value === null) {
            return $this->_hasNullSlot ? 0 : self::NOT_FOUND;
        }
        $comparer = $this->_comparer;
        $hash = $this->hashKey($comparer->getHashCodeObject($value));
        $slot = $this->_data[$hash] ?? null;
        if ($slot === null) {
            return self::NOT_FOUND;
        }
        if (!$slot instanceof ChainSentinel) {
            return $comparer->equalsObjects($slot, $value) ? $hash : self::NOT_FOUND;
        }
        foreach ($this->_chains[$hash] as $item) {
            if ($comparer->equalsObjects($item, $value)) {
                return $hash;
            }
        }
        return self::NOT_FOUND;
    }

    /**
     * @param TValue $value
     * @return bool
     */
    #[\Override]
    public function remove(mixed $value): bool
    {
        if ($value === null) {
            if ($this->_hasNullSlot) {
                $this->_hasNullSlot = false;
                $this->_count--;
                return true;
            }
            return false;
        }
        $comparer = $this->_comparer;
        $hash = $this->hashKey($comparer->getHashCodeObject($value));
        $slot = $this->_data[$hash] ?? null;
        if ($slot === null) {
            return false;
        }
        if (!$slot instanceof ChainSentinel) {
            if ($comparer->equalsObjects($slot, $value)) {
                unset($this->_data[$hash]);
                $this->_count--;
                return true;
            }
            return false;
        }
        // YERINDE silme (F.11-pre.5): zincir REFERANS uzerinden mutasyon
        // (Dictionary ile ayni desen; eski `$chain = ...` deger kopyasi
        // her silmede COW zincir kopyasi uretiyordu).
        $chain = &$this->_chains[$hash];
        foreach ($chain as $i => $item) {
            if ($comparer->equalsObjects($item, $value)) {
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
     * Silme sonrasi zincir durumlandirmasi: bos zincir → ikisinden de
     * unset; TEK OGE → `_data`'ya geri dus (hizli yol yeniden); 2+ →
     * ayni kalsin.
     *
     * @param int           $hash
     * @param list<TValue> $chain array_values'li (gap'siz)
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

    /**
     * @param self<TValue> $other
     * @return void
     */
    protected function constructFrom(self $other): void
    {
        // PHP array COW: basit atama derin kopya gerektirmez.
        $this->_data = $other->_data;
        $this->_chains = $other->_chains;
        $this->_count = $other->_count;
        $this->_hasNullSlot = $other->_hasNullSlot;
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
     * @param iterable<TValue> $other
     * @param bool $returnIfUnfound
     * @return array{0: int, 1: int} 0: UniqueCount, 1: UnfoundCount
     */
    protected function checkUniqueAndUnfoundElements(iterable $other, bool $returnIfUnfound): array
    {
        if ($this->_count == 0) {
            $numElementsInOther = 0;

            /** @noinspection PhpLoopNeverIteratesInspection */
            foreach ($other as $ignored) {
                $numElementsInOther++;
                break;
            }
            return [0, $numElementsInOther];
        }

        $unfoundCount = 0; // count of items in other not found in this
        $uniqueFoundCount = 0; // count of unique items in other found in this
        $comparer = $this->_comparer;
        /** @var array<int, list<mixed>> $seenByHash — hash → sayilan degerler */
        $seenByHash = [];

        // NOT (F.11-pre.5): eski motor entries-indeksli idi (her degerin
        // benzersiz indeksi); yeni motorda findItemIndex HASH dondurur —
        // ayni hash'teki FARKLI iki deger ayni indeksi paylasir. Bu yuzden
        // deger-benzersizligi equalsObjects ile dogrulanir (hash tek basina
        // yetmez; zayif-hash comparer'da tek bucket'ta 100k deger olurdu).
        foreach ($other as $itm) {
            $hash = $this->findItemIndex($itm);
            if ($hash >= 0) {
                $alreadyCounted = false;
                foreach ($seenByHash[$hash] ?? [] as $prev) {
                    if ($comparer->equalsObjects($prev, $itm)) {
                        $alreadyCounted = true;
                        break;
                    }
                }
                if (!$alreadyCounted) {
                    $seenByHash[$hash][] = $itm;
                    $uniqueFoundCount++;
                }
            } else {
                $unfoundCount++;
                if ($returnIfUnfound) {
                    break;
                }
            }
        }
        return [$uniqueFoundCount, $unfoundCount];
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    protected function symmetricExceptWithIterable(iterable $other): void
    {
        // Deger tabanli akis (F.11-pre.5 — eski BitHelper slot-mark
        // mekanizmasi entries-indeksli motorun kalinti idi; ikili katman
        // motorda "slot indeksi" tanimsiz). Semantik (.NET SimmetricExceptWith):
        // sonucu = (this ∪ other) \ (this ∩ other) → other'da yeni eklenenler
        // KALIR, iki sette de olanlar SILINIR.
        $both = [];
        foreach ($other as $item) {
            if (!$this->addIfNotPresent($item, $_)) {
                $both[] = $item; // iki sette de → silinecek
            }
            // eklendiyse (yalniz other'daydi) kalir — dokunulmaz.
        }
        foreach ($both as $item) {
            $this->remove($item); // tekrarli girdide 2. remove false doner (zararsiz)
        }
    }

    /**
     * @param self<TValue> $other
     * @return void
     */
    protected function symmetricExceptWithUniqueHashSet(self $other): void
    {
        // $other, $this ile aynı nesne olabilir (self-aliasing). Bu durumda
        // iterasyon sırasında koleksiyonun mutasyona uğraması veri kaybına
        // yol açar; bu yüzden önce snapshot alınır.
        $items = iterator_to_array($other->createIterator(), false);
        foreach ($items as $item) {
            if (!$this->remove($item)) {
                $this->addIfNotPresent($item, $_);
            }
        }
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    protected function intersectWithIterable(iterable $other): void
    {
        // other'in degerleri ayni comparer'la kisa bir keep-set'te toplanir,
        // sonra tek geciste filtrele (F.11-pre.5 — eski BitHelper slot-mark
        // mekanizmasi entries-indeksli motorun kalinti idi). keep-set,
        // ayni hash'i paylasan FARKLI degerleri dogru ayirt eder (hash
        // tek basina yetmez).
        $keepSet = new self();
        $keepSet->_comparer = $this->_comparer;
        foreach ($other as $item) {
            $keepSet->addIfNotPresent($item, $_);
        }
        if ($keepSet->_count === 0) {
            $this->clear();
            return;
        }

        // `_data` iterasyonu hash sirasini verir; `_chains` zincir sirasiyla
        // devam eder. Yeni tablolara yazilir (yerinde mutasyon DEGIL —
        // foreach sirasinda `_data` degistirilmez).
        $data = [];
        $chains = [];
        $count = 0;
        // F.17.5: null uye ayri bayrakta; keepSet'te null varsa kalmali.
        $keepNull = $this->_hasNullSlot && $keepSet->_hasNullSlot;
        foreach ($this->_data as $hash => $slot) {
            if ($slot instanceof ChainSentinel) {
                $keptChain = [];
                foreach ($this->_chains[$hash] as $item) {
                    if ($keepSet->contains($item)) {
                        $keptChain[] = $item;
                    }
                }
                if ($keptChain !== []) {
                    $chains[$hash] = $keptChain;
                    $data[$hash] = ChainSentinel::get();
                    $count += count($keptChain);
                }
                continue;
            }
            if ($keepSet->contains($slot)) {
                $data[$hash] = $slot;
                $count++;
            }
        }
        $this->_data = $data;
        $this->_chains = $chains;
        $this->_hasNullSlot = $keepNull;
        $this->_count = $count + ($keepNull ? 1 : 0);
    }

    /**
     * @param self<TValue> $other
     * @return void
     */
    protected function intersectWithHashSetWithSameComparer(self $other): void
    {
        // F.17.5: null uye — other'da null yoksa this'ten dusurulur.
        if ($this->_hasNullSlot && !$other->contains(null)) {
            $this->_hasNullSlot = false;
            $this->_count--;
        }
        // Snapshot iterasyon (F.11-pre.5): settleChain yerinde `_data`
        // unset edebilir; foreach sirasinda `_data` degistirilmez.
        foreach (array_keys($this->_data) as $hash) {
            $slot = $this->_data[$hash] ?? null;
            if ($slot === null) {
                continue; // bu adimda zaten yerlesmis (imkansiz ama guvenli)
            }
            if ($slot instanceof ChainSentinel) {
                $chain = &$this->_chains[$hash];
                $before = count($chain);
                $chain = array_values(array_filter(
                    $chain,
                    static fn($item): bool => $other->contains($item)
                ));
                $removed = $before - count($chain);
                $this->_count -= $removed;
                if ($removed > 0) {
                    $this->settleChain($hash, $chain);
                }
                continue;
            }
            if (!$other->contains($slot)) {
                unset($this->_data[$hash]);
                $this->_count--;
            }
        }
    }

    /**
     * @param self<TValue> $other
     * @return bool
     */
    protected function isSubsetOfHashSetWithSameComparer(self $other): bool
    {
        foreach ($this as $item) {
            if (!$other->contains($item)) {
                return false;
            }
        }
        return true;
    }

    #endregion utils

    #region methods

    /**
     * @param callable $match
     * @return int
     * @noinspection PhpUnused
     */
    public function removeWhere(callable $match): int
    {
        $numRemoved = 0;
        // F.17.5: null uye de $match'a tabi.
        if ($this->_hasNullSlot && $match(null)) {
            $this->_hasNullSlot = false;
            $this->_count--;
            $numRemoved++;
        }
        // Snapshot iterasyon (F.11-pre.5): settleChain/settle yerinde
        // `_data` unset edebilir; foreach sirasinda `_data` degistirilmez.
        foreach (array_keys($this->_data) as $hash) {
            $slot = $this->_data[$hash] ?? null;
            if ($slot === null) {
                continue;
            }
            if ($slot instanceof ChainSentinel) {
                $chain = &$this->_chains[$hash];
                $before = count($chain);
                $chain = array_values(array_filter(
                    $chain,
                    static fn($item): bool => !$match($item)
                ));
                $removed = $before - count($chain);
                $this->_count -= $removed;
                $numRemoved += $removed;
                if ($removed > 0) {
                    $this->settleChain($hash, $chain);
                }
                continue;
            }
            if ($match($slot)) {
                unset($this->_data[$hash]);
                $this->_count--;
                $numRemoved++;
            }
        }
        return $numRemoved;
    }

    /**
     * @return EqualityComparerInterface
     * @noinspection PhpUnused
     */
    public function getComparer(): EqualityComparerInterface
    {
        return $this->_comparer ?? EqualityComparer::Default();
    }

    /**
     * Yeni motorda kapasite kavrami YOK (buyuma C tarafinda); mevcut
     * dolu oge sayisini dondurur.
     *
     * @param int $capacity
     * @return int
     */
    public function ensureCapacity(int $capacity): int
    {
        return $this->_count;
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
        $this->addIfNotPresent($item, $_);
    }

    /**
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $item) {
            $this->addIfNotPresent($item, $_);
        }
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        return $this->findItemIndex($item) >= 0;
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
        // Enumerable'a mirasla. Per-call verilirse O kazanir (S-1); ctor
        // varsayilani doldurur. S-4 paritesi: null kalabilir, kullanim
        // aninda cozulur (Default() buraya YAZILMAZ).
        return new Enumerable(
            $this->getIterator(),
            $equalityComparer ?? $this->_comparer,
            $comparer
        );
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (CollectionInterface::toArray).
     *
     * Kume semantigi geregi anahtarlar her zaman dusurulur: HashSet'in
     * iterator'i anahtar olarak hash kodunu uretir (bkz. createIterator) ve
     * bu degerler array icinde anlam tasimaz.
     *
     * @return list<TValue>
     */
    #[\Override]
    public function toArray(): array
    {
        $result = [];
        if ($this->_hasNullSlot) {
            $result[] = null;
        }
        foreach ($this->_data as $slot) {
            if (!$slot instanceof ChainSentinel) {
                $result[] = $slot;
            }
        }
        foreach ($this->_chains as $chain) {
            foreach ($chain as $item) {
                $result[] = $item;
            }
        }
        return $result;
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
        $this->_hasNullSlot = false;
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function addSet(mixed $item): bool
    {
        return $this->addIfNotPresent($item, $_);
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function exceptWith(iterable $other): void
    {
        if ($this->_count == 0) {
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
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function intersectWith(iterable $other): void
    {
        if ($this->_count == 0 || $other === $this) {
            return;
        }

        if (is_array($other) && count($other) == 0) {
            $this->clear();
            return;
        }

        if ($other instanceof Countable && $other->count() == 0) {
            $this->clear();
            return;
        }

        if ($other instanceof self && $this->equalityComparersAreEqual($this, $other)) {
            $this->intersectWithHashSetWithSameComparer($other);
            return;
        }

        $this->intersectWithIterable($other);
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
            if ($other->count() == 0) {
                return false;
            }
            if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
                if ($this->count() >= $other->count()) {
                    return false;
                }
                return $this->isSubsetOfHashSetWithSameComparer($other);
            }
        }
        list($uniqueCount, $unfoundCount) = $this->checkUniqueAndUnfoundElements($other, returnIfUnfound: false);
        return $uniqueCount == $this->count() && $unfoundCount > 0;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function isProperSupersetOf(iterable $other): bool
    {
        if ($this->count() == 0 || $other === $this) {
            return false;
        }

        if ($other instanceof Countable) {
            if ($other->count() == 0) {
                return true;
            }
            if ($other instanceof self && $this->equalityComparersAreEqual($this, $other)) {
                if ($other->count() >= $this->count()) {
                    return false;
                }
                return $other->isSubsetOfHashSetWithSameComparer($this);
            }
        }

        $rCnt = 0;
        if ($other instanceof EnumerableInterface && $other->tryGetNonEnumeratedCount($rCnt)) {
            if ($rCnt == 0) {
                return true;
            }
        }

        list($uniqueCount, $unfoundCount) = $this->checkUniqueAndUnfoundElements($other, returnIfUnfound: true);
        return $uniqueCount < $this->count() && $unfoundCount == 0;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function isSubsetOf(iterable $other): bool
    {
        if ($this->count() == 0 || $other === $this) {
            return true;
        }
        if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
            if ($this->count() > $other->count()) {
                return false;
            }
            return $this->isSubsetOfHashSetWithSameComparer($other);
        }
        list($uniqueCount, $unfoundCount) = $this->checkUniqueAndUnfoundElements($other, returnIfUnfound: false);
        return $uniqueCount == $this->count() && $unfoundCount >= 0;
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
            if ($other->count() == 0) {
                return true;
            }
            if ($other instanceof self
                && self::equalityComparersAreEqual($this, $other)
                && $other->count() > $this->count()) {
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
    public function overlaps(iterable $other): bool
    {
        if ($this->_count == 0) {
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
            if ($this->count() != $other->count()) {
                return false;
            }
            return $this->isSubsetOfHashSetWithSameComparer($other);
        } else {
            if ($this->count() == 0 && $other instanceof Countable && $other->count() > 0) {
                return false;
            }
            list($uniqueCount, $unfoundCount) = $this->checkUniqueAndUnfoundElements($other, returnIfUnfound: true);
            return $uniqueCount == $this->count() && $unfoundCount == 0;
        }
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function symmetricExceptWith(iterable $other): void
    {
        if ($this->_count == 0) {
            $this->unionWith($other);
            return;
        }
        if ($other === $this) {
            $this->clear();
            return;
        }

        if ($other instanceof self && self::equalityComparersAreEqual($this, $other)) {
            $this->symmetricExceptWithUniqueHashSet($other);
        } else {
            $this->symmetricExceptWithIterable($other);
        }
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function unionWith(iterable $other): void
    {
        foreach ($other as $item) {
            $this->addIfNotPresent($item, $_);
        }
    }

    /**
     * @param TValue     $equalValue
     * @param TValue|null $actualValue  Esit kayitli deger; bulunamazsa null (cikti).
     * @return bool
     */
    public function tryGetValue(mixed $equalValue, mixed &$actualValue): bool
    {
        if ($equalValue === null) {
            $actualValue = null;
            return $this->_hasNullSlot;
        }
        $comparer = $this->_comparer;
        $hash = $this->hashKey($comparer->getHashCodeObject($equalValue));
        $slot = $this->_data[$hash] ?? null;
        if ($slot !== null && !$slot instanceof ChainSentinel) {
            if ($comparer->equalsObjects($slot, $equalValue)) {
                $actualValue = $slot;
                return true;
            }
            $actualValue = null;
            return false;
        }
        if ($slot !== null) {
            foreach ($this->_chains[$hash] as $item) {
                if ($comparer->equalsObjects($item, $equalValue)) {
                    $actualValue = $item;
                    return true;
                }
            }
        }
        $actualValue = null;
        return false;
    }

    #endregion SetInterface

    #region IteratorAggregate

    /**
     * Temel gezinti jeneratori. Anahtar = hash kodu (contract DEGIL —
     * README'de belgeli); deger = oge.
     *
     * @return \Generator<int, TValue>
     */
    public function createIterator(): \Generator
    {
        if ($this->_hasNullSlot) {
            yield 0 => null;
        }
        foreach ($this->_data as $hash => $slot) {
            if (!$slot instanceof ChainSentinel) {
                /** @var TValue $slot */
                yield $hash => $slot;
            } else {
                /** @var list<TValue> $chain */
                $chain = $this->_chains[$hash];
                foreach ($chain as $item) {
                    yield $hash => $item;
                }
            }
        }
    }

    /**
     * Retrieve an external iterator.
     * @link https://www.php.net/iteratoraggregate.getiterator
     * @return Traversable<int, TValue>
     * @throws \Exception on failure.
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return new HashSetIterator($this);
    }

    #endregion IteratorAggregate

    #region Serializable

    /**
     * String representation of object.
     * @link https://www.php.net/serializable.serialize
     * @return string|null The string representation of object or null
     * @throws \Exception Returning other type than string or null
     */
    #[\Override]
    public function serialize()
    {
        return serialize($this->__serialize());
    }

    /**
     * Constructs the object.
     * @link https://www.php.net/serializable.unserialize
     * @param string $data The string representation of object.
     * @return void
     */
    #[\Override]
    public function unserialize(string $data)
    {
        $this->__unserialize(unserialize($data));
    }

    /**
     * Returns array containing all the necessary state of the object.
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __serialize(): array
    {
        return [
            'cmp' => $this->_comparer !== null ? get_class($this->_comparer) : null,
            'c' => $this->_count,
            'd' => $this->toArray()
        ];
    }

    /**
     * Restores the object state from the given data array.
     * @param array<string, mixed> $data
     * @throws \Exception
     * @link https://wiki.php.net/rfc/custom_object_serialization
     * @since 7.4
     */
    public function __unserialize(array $data): void
    {
        $cmp = $data['cmp'] ?? null;
        $this->_comparer = $cmp != null ? new $cmp() : EqualityComparer::Default();
        foreach ($data['d'] as $item) {
            $this->addIfNotPresent($item, $_);
        }
    }

    #endregion Serializable

    #region JsonSerializable

    /**
     * Specify data which should be serialized to JSON.
     * @link https://www.php.net/jsonserializable.jsonserialize
     * @return mixed data which can be serialized to JSON,
     * which is a value of any type other than a resource.
     * @since 5.4
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    #endregion JsonSerializable
}
