<?php
namespace Gek\Collections;

use Countable;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\ChainSentinel;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use IteratorAggregate;
use JsonSerializable;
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
 * `getIterator()`). Anahtarlar contract DEGILDIR (README'de belgeli).
 *
 * GEZINTI (madde 4.10 + 4.12 Faz C, F.22 E-1): uretici govde koleksiyonda;
 * her tuketim taze generator (govde basinda COW takma adlari). Eski
 * `HashSetIterator` sinifi + `createIterator()` sarmalayicisi SILINDI
 * (rewind'da createIterator cagiran ikinci katman eleman basi dispatch
 * ekliyordu — olcum 13,58 → 4,97 ms).
 *
 * @template TValue Kumeyi olusturan ogelerin turu.
 *
 * @implements SetInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class HashSet implements SetInterface, IteratorAggregate, JsonSerializable
{
    /**
     * F.21-4 (madde 3.6): serileştirme formati surumu. Payload'da `v` etiketi
     * ZORUNLU; taninmayan surum okunmaz (sessiz bozuk okuma yerine exception).
     */
    private const SERIALIZATION_VERSION = 1;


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
     * kullanim noktalarinda `@var` bridge'i (bkz. `getIterator()`).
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
        // Madde 2.12: default ctor'da DEGIL, okuma noktasinda cozulur.
        // "null = default" tek kaynak; madde 3.9 serilestirme kurali buradan cikar.
        $this->_comparer = $comparer;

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
     * Zincirde eslesen ogenin indeksi; yoksa -1 (liste indeksi >= 0 —
     * sentinel guvenli; hash uzayiyla ilgisi YOK, F.20d-1b).
     *
     * @param TValue $value
     * @return int 0-based zincir indeksi ya da -1
     */
    private function findIndexInChain(int $hash, mixed $value): int
    {
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        foreach ($this->_chains[$hash] as $i => $item) {
            if ($comparer->equalsObjects($item, $value)) {
                return $i;
            }
        }
        return -1;
    }

    /**
     * Slot sorgusu (salt-okunur): slot degerini döndürür — `null` bos slot,
     * `ChainSentinel` zincir var, digeri tekil uye. `null` UYE bu yola
     * giremez (cagiranlar `_hasNullSlot` ile onden keser; F.17.5).
     *
     * @return TValue|ChainSentinel|null
     */
    private function slotAt(int $hash): mixed
    {
        return $this->_data[$hash] ?? null;
    }

    /**
     * Insert cekirdegi (set semantigi: mevcut ogeler sessizce yok sayilir).
     *
     * F.20d-1b: `&$location` out-param'si KALDIRILDI — 9 cagri noktasinin
     * 9'unda da deger `$_` ile cok atiliyordu (eski BitHelper tabanli set
     * operasyonlarinin slot-indeksi ihtiyaci F.11-pre.5 motoruyla ortadan
     * kalkmisti). OrderedSet/SortedSet imza paritesi saglandi.
     *
     * @param TValue $value
     * @return bool true = eklendi (yeni benzersiz), false = zaten mevcut
     */
    private function addIfNotPresent(mixed $value): bool
    {
        // F.17.5: `null` uye `_data` disinda, ayri bayrakta tutulur.
        if ($value === null) {
            if ($this->_hasNullSlot) {
                return false;
            }
            $this->_hasNullSlot = true;
            $this->_count++;
            return true;
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        // F.20d-1b: hash TAM aralik — hashKey()/HASH_KEY_MASK kalkti.
        // Negatif int native array anahtari GECERLIDIR ([-1] ve
        // [PHP_INT_MIN] ayri slot — probe f20d_negkey_out.txt).
        $hash = $comparer->getHashCodeObject($value);
        $slot = $this->slotAt($hash);
        // HIZLI YOL: slot bos veya TEKIL.
        if ($slot === null) {
            $this->_data[$hash] = $value;
            $this->_count++;
            return true;
        }
        if (!$slot instanceof ChainSentinel) {
            if ($comparer->equalsObjects($slot, $value)) {
                return false;
            }
            // Cakisma: tekil oge zincire tasinir (slot, sonra yeni oge).
            $this->_data[$hash] = ChainSentinel::get();
            $this->_chains[$hash] = [$slot, $value];
            $this->_count++;
            return true;
        }
        // ZINCIR yolu (senaryoda nadir; crc32-cifti 100k'da 0 cakisma).
        if ($this->findIndexInChain($hash, $value) !== -1) {
            return false;
        }
        $this->_chains[$hash][] = $value;
        $this->_count++;
        return true;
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
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($value);
        $slot = $this->slotAt($hash);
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
        $i = $this->findIndexInChain($hash, $value);
        if ($i === -1) {
            return false;
        }
        $chain = &$this->_chains[$hash];
        unset($chain[$i]);
        $this->_count--;
        $chain = array_values($chain);
        $this->settleChain($hash, $chain);
        return true;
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
        return ($set1->_comparer ?? EqualityComparer::Default())->equals($set2->_comparer ?? EqualityComparer::Default());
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

        // F.20d-1b: el yapimi `seenByHash` (hash → deger listesi, lineer
        // dogrulama) KALDIRILDI. Benzersizlik sayaci artik gecici bir
        // HashSet — `intersectWithIterable`'daki keep-set deseniyle ayni
        // kalip; deger-benzersizligini equalsObjects ile motorun kendisi
        // dogrular (zayif-hash comparer'da bile dogru; ayni comparer
        // paylasilir, kopya maliyet yok).
        $seen = new self();
        $seen->_comparer = $this->_comparer;
        foreach ($other as $itm) {
            if (!$this->contains($itm)) {
                $unfoundCount++;
                if ($returnIfUnfound) {
                    break;
                }
                continue;
            }
            if ($seen->addIfNotPresent($itm)) {
                $uniqueFoundCount++;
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
            if (!$this->addIfNotPresent($item)) {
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
        $items = iterator_to_array($other->getIterator(), false);
        foreach ($items as $item) {
            if (!$this->remove($item)) {
                $this->addIfNotPresent($item);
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
            $keepSet->addIfNotPresent($item);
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
    public function contains(mixed $item): bool
    {
        // F.20d-1b: findItemIndex kaldirildi (hash donduren araci
        // soyutlamasi hicbir tuketicinin gercek ihtiyaci degildi; 0 alt
        // sinif, public API sozlesmesi tasimiyordu). contains kendi bool
        // govdesini tasir — tek probe, int sentinel kiyasi yok.
        if ($item === null) {
            return $this->_hasNullSlot;
        }
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($item);
        $slot = $this->slotAt($hash);
        if ($slot === null) {
            return false;
        }
        if (!$slot instanceof ChainSentinel) {
            return $comparer->equalsObjects($slot, $item);
        }
        return $this->findIndexInChain($hash, $item) !== -1;
    }

    /**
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
        // (OrderedDictionary 7b emsali). Sayim O(1) kanali: countFactoryOf
        // Countable kapisi koleksiyonun kendi count()'sunu okur.
        return new Enumerable($this);
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (CollectionInterface::toArray).
     *
     * Kume semantigi geregi anahtarlar her zaman dusurulur: HashSet'in
     * iterator'i anahtar olarak hash kodunu uretir (bkz. `getIterator()`) ve
     * bu degerler array icinde anlam tasimaz.
     *
     * F.21-4 (madde 4.2 ucuncu kural): sira getIterator ile BIREBIR ayni
     * olmali — tek ic ice dongu. Eski iki ayri dongu (`_data` tekilleri, sonra
     * `_chains` zincirleri) zincire tasinan ogeyi `toArray`'da EN SONA, foreach'te
     * kendi hash konumuna koyuyordu; cakisma ureten comparer'da iki kapidan farkli
     * sira cikardi. `null` uye iki kapida da en bastadir.
     *
     * @return list<TValue>
     */
    public function toArray(): array
    {
        $result = [];
        if ($this->_hasNullSlot) {
            $result[] = null;
        }
        foreach ($this->_data as $hash => $slot) {
            if ($slot instanceof ChainSentinel) {
                foreach ($this->_chains[$hash] as $item) {
                    $result[] = $item;
                }
                continue;
            }
            $result[] = $slot;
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
        return $this->addIfNotPresent($item);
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
            $this->addIfNotPresent($item);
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
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hash = $comparer->getHashCodeObject($equalValue);
        $slot = $this->slotAt($hash);
        if ($slot === null) {
            $actualValue = null;
            return false;
        }
        if (!$slot instanceof ChainSentinel) {
            if ($comparer->equalsObjects($slot, $equalValue)) {
                $actualValue = $slot;
                return true;
            }
            $actualValue = null;
            return false;
        }
        $i = $this->findIndexInChain($hash, $equalValue);
        if ($i !== -1) {
            $actualValue = $this->_chains[$hash][$i];
            return true;
        }
        $actualValue = null;
        return false;
    }

    #endregion SetInterface

    #region IteratorAggregate

    /**
     * Temel gezinti jeneratori (F.22 E-1, madde 4.12 Faz C: uretici govde
     * koleksiyonda; eski `HashSetIterator` sinifi + `createIterator()`
     * sarmalayicisi SILINDI). Anahtar = hash kodu (contract DEGIL —
     * README'de belgeli); deger = oge. `null` uye ayri bayrakta, gezintide
     * en bastadir.
     *
     * CANLI OKUMA (madde 4.10): iki tablonun takma adi govde basinda (ilk
     * rewind) alinir — tur ici remove/clear/add gezintiye gorunmez (Stack
     * I-2/Queue emsali). Eski sarmalayici rewind'da createIterator cirdigi
     * icin tuzağı gostermezdi; snapshot semantigi aynen korundu.
     *
     * @return \Generator<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $data = $this->_data;
        $chains = $this->_chains;
        if ($this->_hasNullSlot) {
            yield 0 => null;
        }
        foreach ($data as $hash => $slot) {
            if (!$slot instanceof ChainSentinel) {
                /** @var TValue $slot */
                yield $hash => $slot;
            } else {
                /** @var list<TValue> $chain */
                $chain = $chains[$hash];
                foreach ($chain as $item) {
                    yield $hash => $item;
                }
            }
        }
    }

    #endregion IteratorAggregate

    #region Serialization

    /**
     * Nesnenin serilestirilecek durumunu dondurur.
     *
     * Madde 3.4: hash'ler SERILESTIRILMEZ. Payload yalnizca oge listesini tasir;
     * hash uzayi `__unserialize`'da secilen comparer ile yeniden uretilir.
     *
     * Madde 3.6: format versiyon etiketi (`v`) ZORUNLU.
     *
     * Madde 3.9: default comparer serilestirilmez (alan hic yazilmaz); ozel
     * comparer nesnenin KENDISI olarak gomulur (ayri serialize YASAK — madde 3.8;
     * allowed_classes filtresi boylece comparera da uygulanir). Eski `cmp` alani
     * sinif adini STRING olarak gomuyordu ve `__unserialize`'da `new $cmp()` ile
     * cozuluyordu: allowed_classes'i baypas ediyordu (F.21-4 K4 kaniti — istenmeyen
     * sinifin ctor'u `allowed_classes => false` ile bile calisiyordu) ve ctor
     * parametreli comparer'in semantigini sessizce varsayilana dusuruyordu (K3).
     * NESNE gomme iki hatayi birden kapatir.
     *
     * Madde 3.3: koleksiyon-referansi tasiyan tembel cache yok. `_count`
     * payload'a YAZILMAZ (eski `c` alani `__unserialize` tarafindan okunmayan
     * olu alandi) — sayaci `addIfNotPresent` dogru kurar.
     *
     * @return array{v: int, d: list<TValue>, c?: EqualityComparerInterface}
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
     * array key` + `foreach() argument must be array` uyarilariyla SESSIZ bos
     * set uretiyordu (F.21-4 P8); simdi beklenmeyen yapida kutuphane istisnasi.
     *
     * Madde 3.4: her oge `addIfNotPresent` ile yeniden eklenir — hash'ler o anki
     * comparer ile yeniden uretilir; `null` uye `_hasNullSlot` bayragina duser.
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
                'Invalid serialized HashSet payload: expected ["v" => int, "d" => array].'
            );
        }
        if ($data['v'] !== self::SERIALIZATION_VERSION) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unsupported serialized HashSet format version: %s (expected %d).',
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
                'Invalid serialized HashSet payload: "c" must be an EqualityComparerInterface.'
            );
        }
        if (isset($data['c'])) {
            $this->_comparer = $data['c'];
        }
        foreach ($data['d'] as $item) {
            $this->addIfNotPresent($item);
        }
    }

    #endregion Serialization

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
