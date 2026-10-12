<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections;

use Countable;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Iterators\SortedSetIterator;
use Gek\Collections\Utils\CollectionTrait;
use IteratorAggregate;
use Traversable;

/**
 * Sirlanmis, benzersiz ogeler kumesi. .NET SortedSet<T> karsiligi.
 *
 * MOTOR (F.12, D-E karari 2026-10-12): SIRALI NATIVE ARRAY + binary search.
 * "Native array backing" felsefesi (F.11 dersi; kullanici performans
 * cekincesi uzerine probe ile kanitlandi — `changelog/2026-10-12.md`):
 *   - lookup/contains : binary search O(log n)  (~700 ns @ n=100k)
 *   - insert/remove   : array_splice O(n) memmove (~400 us @ n=100k)
 *   - iteration/clone/set-op : native array seviyesi (foreach 9.5 ns/oge)
 *   - bellek          : ~42 B/oge (node tabanli motorun yarisi)
 * Reddedilen alternatifler: bottom-up Red-Black (node obje agi; her adim
 * tip'li property erisimi + pointer chasing — probe 33.8 ns/hop) ve
 * skip list (ayni node agi + probabilistik kuyruk; array'e kazi olmayan
 * tek bolgede RB'den belirgin fark vermiyor). Detay + gerekce:
 * `phases/F.12-ordered-sorted.md` (D-E).
 *
 * SIRALAMA VE ESITLIK (D-B): `ComparerInterface`. Esitlik =
 * `compare() === 0` (tek kademeli; HashSet'in hash+equals iki kademeli
 * modeli burada YOK). Default comparer: `Comparer::invariant()` (ICU
 * root 'und' — deterministik, platform/lokal bagimsiz). Null tum
 * non-null degerlerden ONCE siralanir (Comparer::compare kurali) ve
 * null uye olarak izindir (mixed tasarim).
 *
 * CTOR COMPARER KURALI (D-C, Guidelines §1): ctor comparator'u
 * INTERFACE ONLY — closure/callable YASAK (closure PHP'de serialize
 * edilemez; comparer koleksiyonun sirasini KALICI belirler).
 *
 * GEZINTI (D-D): LIVE iterator + version counter — yapisal degisiklik
 * (add/remove/clear/removeWhere) sirasinda foreach → InvalidOperationException
 * (.NET "collection was modified" semantigi). Iterasyon = SIRALAMA SIRASI
 * (hash ailesinin "anahtar contract degil" istisnasinin tersi: sorted
 * koleksiyonda sira = ozu).
 *
 * MALEFET BEYANI (README'de aynen): insert/remove buyuk N'de pahalidir
 * (O(n) memmove). "Build-once, oku/gez/ara" is yuku icin optimize
 * siralamali koleksiyondur; churn agirlikli is yuku icin HashSet
 * (hash ailesi) uygun alettir.
 *
 * @template TValue Kumeyi olusturan ogelerin turu.
 *
 * @implements SetInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class SortedSet implements SetInterface, IteratorAggregate
{
    use CollectionTrait;

    #region fields

    /**
     * Motor: sirali native list (comparer sirasinda, gap'siz).
     *
     * @var list<TValue>
     * @internal
     */
    public array $_items = [];

    /**
     * Yapay degisiklik sayaci (version counter, D-D). Her basarili
     * add / remove / clear / removeWhere artisir. Iterator her
     * `rewind()`'de ve `next()`'te dogrular.
     *
     * @var int
     * @internal
     */
    public int $_version = 0;

    /**
     * @var ComparerInterface
     * @internal
     */
    public ComparerInterface $_comparer;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null $items
     * @param ComparerInterface|null $comparer `Comparer::invariant()`
     *                                         varsayilan (D-B).
     *                                         D-C: ctor callable/closure
     *                                         kabul ETMEZ.
     *
     * CTOR MALEFETI: ogeler once toplanir + dup'lar filtrelenir + sonda
     * TEK `usort` calisir (O(n log n); girdi sirasina bagli DEGIL).
     * Ogre-ogre insert (splice) YAPILMAZ (O(n²) — probe: 100k ogelik
     * set icin ~14.7 dk karsi, tek-sort ~15 ms).
     */
    public function __construct(?iterable $items = null, ?ComparerInterface $comparer = null)
    {
        $this->_comparer = $comparer ?? Comparer::invariant();
        if ($items === null) {
            return;
        }
        $this->addAllUnique($items);
    }

    #endregion ctor

    #region utils

    /**
     * Binary search cekirdegi.
     *
     * @param TValue $item
     * @return int Bulunduyse index (>=0); bulunamadiysa `-insertionPoint - 1`
     *             (insertionPoint = ogenin sirali yerlesmesi gereken konum).
     *             Bulundurma VE ekleme ayni aramayi paylasir.
     */
    protected function findSlot(mixed $item): int
    {
        $comparer = $this->_comparer;
        $items = $this->_items;
        $n = count($items);
        $lo = 0;
        $hi = $n - 1;
        while ($lo <= $hi) {
            $mid = ($lo + $hi) >> 1;
            $c = $comparer->compare($items[$mid], $item);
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
     * Insert cekirdegi (set semantigi: mevcut ogeler sessizce yok sayilir).
     *
     * @param TValue $item
     * @return bool true = eklendi (yeni benzersiz), false = zaten mevcut
     */
    protected function addIfNotPresent(mixed $item): bool
    {
        $slot = $this->findSlot($item);
        if ($slot >= 0) {
            return false;
        }
        // NOT (hata defteri, 2026-10-12): array_splice'in 4. parametresi
        // scalar kabul eder (tek eleman olarak eklenir) AMA `null` = `[]`
        // (HICBIR SEY EKLEMEZ) — scalar `null` insert SIFIRLATILIRDI.
        // Hep `[$item]` array gonder (null uye de dahi dogru).
        array_splice($this->_items, -$slot - 1, 0, [$item]);
        $this->_version++;
        return true;
    }

    /**
     * Ctor toplu kurulusu: topla → TEK usort (O(n log n); girdi sirasina
     * bagli DEGIL) → tek dogrusal geciste komsu-esit birlestirme. Sort
     * `compare() === 0` olanlari KOMSU yaptigi icin dup filtreleme sonda
     * O(n) biter (ilk giren korunur). D-B esitligi (compare() === 0)
     * geregi `1` int / `1.0` float / `"1"` string AYNI uye — strict
     * in_array bu ikiliyi yakalayamzdigi icin dedup YALNIZCA comparer
     * ile, sira KURULDUKTAN SONRA yapilir.
     *
     * @param iterable<TValue> $items
     * @return void
     */
    protected function addAllUnique(iterable $items): void
    {
        $comparer = $this->_comparer;
        /** @var list<mixed> $collected */
        $collected = [];
        foreach ($items as $item) {
            $collected[] = $item;
        }
        usort($collected, static fn(mixed $a, mixed $b): int => $comparer->compare($a, $b));
        $unique = [];
        $prev = null;
        $hasPrev = false;
        foreach ($collected as $item) {
            if ($hasPrev && $comparer->compare($prev, $item) === 0) {
                continue;
            }
            $unique[] = $item;
            $prev = $item;
            $hasPrev = true;
        }
        $this->_items = $unique;
        $this->_version++;
    }

    /**
     * @param self<mixed> $set1
     * @param self<mixed> $set2
     * @return bool
     */
    protected static function comparersAreEqual(self $set1, self $set2): bool
    {
        return $set1->_comparer === $set2->_comparer;
    }

    /**
     * Filtre/merge sonucunu (ZATEN SIRALI) motora tek atamada yerlestirir.
     *
     * @param list<TValue> $items
     * @return void
     */
    protected function applyItems(array $items): void
    {
        $this->_items = $items;
        $this->_version++;
    }

    /**
     * Ikili sirali list + iki imlec (O(n+m)) — union. $a = $this'in
     * sirali listesi (sahiplenme), $b = digerinin sirali listesi.
     * Cikti sirasi iki girdinin sirali olmasindan KENDILIKTEN dogru;
     * dup'lar bir kez alinir (set).
     *
     * @param list<TValue> $a
     * @param list<TValue> $b
     * @return list<TValue>
     */
    protected function mergeTwoSortedUnique(array $a, array $b): array
    {
        $comparer = $this->_comparer;
        $merged = [];
        $i = 0;
        $j = 0;
        $ca = count($a);
        $cb = count($b);
        while ($i < $ca && $j < $cb) {
            $c = $comparer->compare($a[$i], $b[$j]);
            if ($c <= 0) {
                $merged[] = $a[$i];
                $i++;
                if ($c === 0) {
                    $j++;
                }
            } else {
                $merged[] = $b[$j];
                $j++;
            }
        }
        while ($i < $ca) {
            $merged[] = $a[$i];
            $i++;
        }
        while ($j < $cb) {
            $merged[] = $b[$j];
            $j++;
        }
        return $merged;
    }

    /**
     * Ikili sirali list + iki imlec (O(n+m)) — intersection. Cikti
     * $a'nin sirasinda (comparer esitligi simetrik oldugu icin $b ile
     * ayni siralama) zaten sirali.
     *
     * @param list<TValue> $a
     * @param list<TValue> $b
     * @return list<TValue>
     */
    protected function intersectTwoSortedUnique(array $a, array $b): array
    {
        $comparer = $this->_comparer;
        $kept = [];
        $i = 0;
        $j = 0;
        $ca = count($a);
        $cb = count($b);
        while ($i < $ca && $j < $cb) {
            $c = $comparer->compare($a[$i], $b[$j]);
            if ($c === 0) {
                $kept[] = $a[$i];
                $i++;
                $j++;
            } elseif ($c < 0) {
                $i++;
            } else {
                $j++;
            }
        }
        return $kept;
    }

    /**
     * Ikili sirali list + iki imlec (O(n+m)) — symmetric difference.
     * Sonuc = (a ∪ b) \ (a ∩ b): iki listede de olanlar atilir,
     * sadece birinde olanlar siraya eklenir.
     *
     * @param list<TValue> $a
     * @param list<TValue> $b
     * @return list<TValue>
     */
    protected function symmetricDifferenceTwoSortedUnique(array $a, array $b): array
    {
        $comparer = $this->_comparer;
        $result = [];
        $i = 0;
        $j = 0;
        $ca = count($a);
        $cb = count($b);
        while ($i < $ca && $j < $cb) {
            $c = $comparer->compare($a[$i], $b[$j]);
            if ($c === 0) {
                $i++;
                $j++;
            } elseif ($c < 0) {
                $result[] = $a[$i];
                $i++;
            } else {
                $result[] = $b[$j];
                $j++;
            }
        }
        while ($i < $ca) {
            $result[] = $a[$i];
            $i++;
        }
        while ($j < $cb) {
            $result[] = $b[$j];
            $j++;
        }
        return $result;
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    protected function intersectWithIterable(iterable $other): void
    {
        // other'in benzersiz degerleri kisa bir keep-set'te toplanir,
        // sonra tek geciste filtrele (HashSet deseni). keep-set ayni
        // comparer'i kullandigi icin `compare() === 0` esitligi
        // FARKLI degerleri dogru ayirt eder.
        $keepSet = new self();
        $keepSet->_comparer = $this->_comparer;
        foreach ($other as $item) {
            $keepSet->addIfNotPresent($item);
        }
        if (count($keepSet->_items) === 0) {
            $this->clear();
            return;
        }
        $items = array_values(array_filter(
            $this->_items,
            static fn(mixed $item): bool => $keepSet->contains($item)
        ));
        $this->applyItems($items);
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    protected function symmetricExceptWithIterable(iterable $other): void
    {
        // .NET SimmetricExceptWith: sonuc = (this ∪ other) \ (this ∩ other)
        // → other'da sadece olanlar EKLENIR, iki sette de olanlar SILINIR.
        $both = [];
        foreach ($other as $item) {
            if (!$this->addIfNotPresent($item)) {
                $both[] = $item;
            }
        }
        foreach ($both as $item) {
            $this->remove($item);
        }
    }

    /**
     * Genel (ayni-comparer garantisi olmayan) yol: $other'da TEK gecis,
     * iki sayac (HashSet `checkUniqueAndUnfoundElements` deseninin
     * comparer-esitlik portu):
     *   [0] $uniqueInBoth : other'da bulunan, BU SET'TE de olan BENZERSEZ
     *                       ogelerin sayisi (dup'lar bir kez sayilir).
     *   [1] $onlyInOther  : other'da olup bu set'te OLMAYAN ogelerin sayisi
     *                       (dup'larla birlikte — "var mi" sorusu icin).
     *
     * Sozlesmeler (count($this) = n ile):
     *   isSubsetOf      ⇔ uniqueInBoth === n
     *   isProperSubset  ⇔ uniqueInBoth === n && onlyInOther > 0
     *   isSupersetOf    ⇔ onlyInOther === 0
     *   isProperSuperset⇔ onlyInOther === 0 && uniqueInBoth < n
     *   setEquals       ⇔ onlyInOther === 0 && uniqueInBoth === n
     *
     * NOT (generator): $other bir kere gezerilir; bu sayac $other'i
     * TEK KERE tuketir (tumu bu tek gecisle hesaplanir).
     *
     * @param iterable<TValue> $other
     * @return array{0: int, 1: int} [uniqueInBoth, onlyInOther]
     */
    protected function countOverlapAndMissing(iterable $other): array
    {
        $n = $this->count();
        if ($n === 0) {
            $otherNonEmpty = false;
            foreach ($other as $ignored) {
                $otherNonEmpty = true;
                break;
            }
            return [0, $otherNonEmpty ? 1 : 0];
        }
        $comparer = $this->_comparer;
        $uniqueInBoth = 0;
        $onlyInOther = 0;
        /** @var list<mixed> $seen */
        $seen = [];
        foreach ($other as $item) {
            if ($this->contains($item)) {
                $alreadyCounted = false;
                foreach ($seen as $prev) {
                    if ($comparer->compare($prev, $item) === 0) {
                        $alreadyCounted = true;
                        break;
                    }
                }
                if (!$alreadyCounted) {
                    $seen[] = $item;
                    $uniqueInBoth++;
                }
            } else {
                $onlyInOther++;
            }
        }
        return [$uniqueInBoth, $onlyInOther];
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
     * En kucuk oge (siralama sirasinda en sol). O(1).
     *
     * @return TValue
     * @throws InvalidOperationException kume bos ise
     */
    public function min(): mixed
    {
        $items = $this->_items;
        if (count($items) === 0) {
            throw new InvalidOperationException('The SortedSet is empty.');
        }
        return $items[0];
    }

    /**
     * En buyuk oge (siralama sirasinda en sag). O(1).
     *
     * @return TValue
     * @throws InvalidOperationException kume bos ise
     */
    public function max(): mixed
    {
        $items = $this->_items;
        $n = count($items);
        if ($n === 0) {
            throw new InvalidOperationException('The SortedSet is empty.');
        }
        return $items[$n - 1];
    }

    /**
     * Sirlama sirasindaki konumdaki ogeni dondurur. O(1) (native index).
     *
     * @param int $index
     * @return TValue
     * @throws ArgumentOutOfRangeException aralik disinda ise
     */
    public function getByIndex(int $index): mixed
    {
        $n = count($this->_items);
        if ($index < 0 || $index >= $n) {
            throw new ArgumentOutOfRangeException('Index was out of range.', argumentName: 'index');
        }
        return $this->_items[$index];
    }

    /**
     * Ogenin siralama sirasindaki konumunu dondurur; yoksa -1. O(log n).
     *
     * @param TValue $item
     * @return int<min,-1>
     */
    public function indexOf(mixed $item): int
    {
        $slot = $this->findSlot($item);
        return $slot >= 0 ? $slot : -1;
    }

    /**
     * Kosulu karsilayan ogeleri kaldirir; kaldirilan sayisini dondurur.
     *
     * Motor notu: filtre cikti ZATEN SIRALI (tek dogrusal gecis) — RB
     * planindaki "snapshot + yeniden insert" (O(n log n)) gerekmez.
     *
     * @param callable $match
     * @return int
     */
    public function removeWhere(callable $match): int
    {
        $items = $this->_items;
        $kept = [];
        $removed = 0;
        foreach ($items as $item) {
            if ($match($item)) {
                $removed++;
            } else {
                $kept[] = $item;
            }
        }
        if ($removed > 0) {
            $this->applyItems($kept);
        }
        return $removed;
    }

    /**
     * Kopyalanan ornek bagimsizdir. $_items: PHP COW (mutasyon C
     * tarafinda taze dizi uretir) — derin kopya ZORUNLU DEGIL. $_version:
     * int (deger tipi). $_comparer: immutable servis nesnesi (paylasilir).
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
        return count($this->_items);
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
        return $this->findSlot($item) >= 0;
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
    public function remove(mixed $item): bool
    {
        $slot = $this->findSlot($item);
        if ($slot < 0) {
            return false;
        }
        array_splice($this->_items, $slot, 1);
        $this->_version++;
        return true;
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        if (count($this->_items) > 0) {
            $this->_items = [];
            $this->_version++;
        }
    }

    /**
     * Sirlama sirasindaki list (snapshot; evrensel cikis kapisi).
     *
     * @return list<TValue>
     */
    #[\Override]
    public function toArray(): array
    {
        return array_values($this->_items);
    }

    /**
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this->getIterator());
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function unionWith(iterable $other): void
    {
        if ($other === $this) {
            return;
        }
        if ($other instanceof self && self::comparersAreEqual($this, $other)) {
            $this->applyItems($this->mergeTwoSortedUnique($this->_items, array_values($other->_items)));
            return;
        }
        foreach ($other as $item) {
            $this->addIfNotPresent($item);
        }
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function exceptWith(iterable $other): void
    {
        if ($this->count() === 0) {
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
        if ($this->count() === 0 || $other === $this) {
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
        if ($other instanceof self && self::comparersAreEqual($this, $other)) {
            $this->applyItems($this->intersectTwoSortedUnique($this->_items, array_values($other->_items)));
            return;
        }
        $this->intersectWithIterable($other);
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function symmetricExceptWith(iterable $other): void
    {
        if ($this->count() === 0) {
            $this->unionWith($other);
            return;
        }
        if ($other === $this) {
            $this->clear();
            return;
        }
        if ($other instanceof self && self::comparersAreEqual($this, $other)) {
            $this->applyItems($this->symmetricDifferenceTwoSortedUnique(
                $this->_items,
                array_values($other->_items)
            ));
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
        if ($this->count() === 0 || $other === $this) {
            return true;
        }
        if ($other instanceof self && self::comparersAreEqual($this, $other)) {
            if ($this->count() > $other->count()) {
                return false;
            }
            foreach ($this as $item) {
                if (!$other->contains($item)) {
                    return false;
                }
            }
            return true;
        }
        [$uniqueInBoth] = $this->countOverlapAndMissing($other);
        return $uniqueInBoth === $this->count();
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
            if ($other instanceof self && self::comparersAreEqual($this, $other)) {
                if ($this->count() >= $other->count()) {
                    return false;
                }
                foreach ($this as $item) {
                    if (!$other->contains($item)) {
                        return false;
                    }
                }
                return true;
            }
        }
        [$uniqueInBoth, $onlyInOther] = $this->countOverlapAndMissing($other);
        return $uniqueInBoth === $this->count() && $onlyInOther > 0;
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
        if ($other instanceof Countable && $other->count() === 0) {
            return true;
        }
        if ($other instanceof self
            && self::comparersAreEqual($this, $other)
            && $other->count() > $this->count()) {
            return false;
        }
        [, $onlyInOther] = $this->countOverlapAndMissing($other);
        return $onlyInOther === 0;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function isProperSupersetOf(iterable $other): bool
    {
        if ($this->count() === 0 || $other === $this) {
            return false;
        }
        if ($other instanceof Countable) {
            if ($other->count() === 0) {
                return true;
            }
            if ($other instanceof self && self::comparersAreEqual($this, $other)) {
                if ($other->count() >= $this->count()) {
                    return false;
                }
                foreach ($other as $item) {
                    if (!$this->contains($item)) {
                        return false;
                    }
                }
                return true;
            }
        }
        [$uniqueInBoth, $onlyInOther] = $this->countOverlapAndMissing($other);
        return $onlyInOther === 0 && $uniqueInBoth < $this->count();
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function overlaps(iterable $other): bool
    {
        if ($this->count() === 0) {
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
        if ($other instanceof self && self::comparersAreEqual($this, $other)) {
            if ($this->count() !== $other->count()) {
                return false;
            }
            foreach ($this as $item) {
                if (!$other->contains($item)) {
                    return false;
                }
            }
            return true;
        }
        if ($this->count() === 0 && $other instanceof Countable && $other->count() > 0) {
            return false;
        }
        [$uniqueInBoth, $onlyInOther] = $this->countOverlapAndMissing($other);
        return $onlyInOther === 0 && $uniqueInBoth === $this->count();
    }

    #endregion SetInterface

    #region IteratorAggregate

    /**
     * LIVE gezinti (D-D): iterator canli array'i gezer; yapisal degisiklik
     * (add/remove/clear/removeWhere) sirasinda InvalidOperationException.
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return new SortedSetIterator($this);
    }

    #endregion IteratorAggregate
}
