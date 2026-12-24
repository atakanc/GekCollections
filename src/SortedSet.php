<?php

declare(strict_types=1);

/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections;

use Countable;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\GeneratorIterator;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * Sirlanmis, benzersiz ogeler kumesi. .NET SortedSet<T> karsiligi.
 *

 *
 * SIRALAMA VE ESITLIK (D-B): `ComparerInterface`. Esitlik =
 * `compare() === 0` (tek kademeli; HashSet'in hash+equals iki kademeli
 * modeli burada YOK). Default comparer: `Comparer::ordinal()` (bayt
 * sirasi; F.35 karari 23.12.2026 — ICU 'und' yerine platform-bagimsiz sira)
 * root 'und' — deterministik, platform/lokal bagimsiz). Null tum
 * non-null degerlerden ONCE siralanir (Comparer::compare kurali) ve
 * null uye olarak izindir (mixed tasarim).
 *
 * CTOR COMPARER KURALI (madde 2.11 — D-C'nin daraltilmis hali, DECISIONS):
 * siralama tarafinda ctor `ComparerInterface|callable` kabul eder; gelen
 * callable otomatik CallableComparer'a sarilir (sarmalama onceligi: once
 * instanceof ComparerInterface, sonra is_callable). Callable ile kurulan
 * koleksiyon SERILESTIRILEMEZ (CallableComparer::__serialize ->
 * NotSupportedException, madde 3.9); serilestirme gerektiren kullanim
 * icin adlandirilmis ComparerInterface sinifi yazin.
 *
 * GEZINTI (madde 4.10): SNAPSHOT iterator — foreach, basladigi andaki
 * görüntüyü gezer; iterasyon sirasinda yapisal degisiklik (add/remove/
 * clear/removeWhere) iterasyona YANSIMAZ (PHP native array semantigi).
 * Eski LIVE + version counter karari kaldirildi: `_version` property'si
 * PHP `==` esitligini bozuyordu. Iterasyon = SIRALAMA SIRASI (hash
 * ailesinin "anahtar contract degil" istisnasinin tersi: sorted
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
class SortedSet implements SetInterface, IteratorAggregate, JsonSerializable
{

    #region fields

    /**
     * Motor: sirali native list (comparer sirasinda, gap'siz).
     *
     * @var list<TValue>
     * @internal
     */
    private array $items = [];

    /**
     * Siralama karsilastiricisi — 2.12 NULL-TEMSIL (F.21-8a): `null` =
     * varsayilan (`Comparer::ordinal()`, F.35). Deger ctor'da degil HER OKUMA
     * NOKTASINDA `?? Comparer::ordinal()` ile cozulur; boylece "null =
     * default" tek kaynak olur ve madde 3.9'un serilestirme kurali dogal
     * cikar (default payload'a hic yazilmaz). Uc kardesiyle (Dictionary/
     * HashSet/OrderedSet) hizali: protected + varsayilan null.
     *
     * @var ComparerInterface|null
     * @internal
     */
    protected ?ComparerInterface $_comparer = null;

    private const SERIALIZATION_VERSION = 1;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null $items
     * @param ComparerInterface|callable|null $comparer null = varsayilan
     *                                         (`Comparer::ordinal()`;
     *                                         2.12 null-temsil — acik
     *                                         ordinal() da null'a
     *                                         indirgenir). Callable
     *                                         verilirse otomatik
     *                                         CallableComparer'a sarilir
     *                                         (madde 2.11; callable ile
     *                                         kurulan koleksiyon
     *                                         serilestirilemez).
     */
    public function __construct(?iterable $items = null, ComparerInterface|callable|null $comparer = null)
    {
        // 2.12 null-temsil (F.21-8a): varsayilan (null) VE acikca verilen
        // `Comparer::ordinal()` (singleton ayni kimlik — F.20d-2b + F.35)
        // null'a indirgenir; "null = default" tek kaynak. F.35'te once
        // invariant() olan varsayilan ordinal'a gectigi icin indirgenecek
        // kimlik de ordinal'dir; invariant() artik varsayilan-disi bir
        // karsilastirici olarak oldugu gibi saklanir. Callable sarmalama
        // onceligi korunur (madde 2.11: once instanceof, sonra is_callable).
        $normalized = Comparer::normalize($comparer, Comparer::ordinal());
        $this->_comparer = $normalized === Comparer::ordinal() ? null : $normalized;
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
        $comparer = $this->_comparer ?? Comparer::ordinal();
        $items = $this->items;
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
        array_splice($this->items, -$slot - 1, 0, [$item]);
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
        $this->items = $this->collectSortedUnique($items);
    }

    /**
     * Topla -> TEK usort -> komsu-esit birlestirme; SIRALI BENZERSIZ listeyi
     * dondurur (motor atamasini yapmaz). F.21-8b: ctor'un cekirdegi artik
     * genel-yol kume operasyonlarinin da cekirdegi (sort-once kalibi) —
     * eski "other'i tek-tek add et" yolu her eklemede O(n) memmove tasiyordu.
     *
     * @param iterable<TValue> $items
     * @return list<TValue>
     */
    protected function collectSortedUnique(iterable $items): array
    {
        $comparer = $this->_comparer ?? Comparer::ordinal();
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
        return $unique;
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
        $this->items = $items;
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
        $comparer = $this->_comparer ?? Comparer::ordinal();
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
        $comparer = $this->_comparer ?? Comparer::ordinal();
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
        $comparer = $this->_comparer ?? Comparer::ordinal();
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
     * Ikili sirali list + iki imlec (O(n+m)) — fark (F.21-8b, exceptWith
     * same-comparer hizli yolu): $a'da olup $b'de olmayanlar.
     *
     * @param list<TValue> $a
     * @param list<TValue> $b
     * @return list<TValue>
     */
    protected function exceptTwoSortedUnique(array $a, array $b): array
    {
        $comparer = $this->_comparer ?? Comparer::ordinal();
        $kept = [];
        $i = 0;
        $j = 0;
        $ca = count($a);
        $cb = count($b);
        while ($i < $ca && $j < $cb) {
            $c = $comparer->compare($a[$i], $b[$j]);
            if ($c < 0) {
                $kept[] = $a[$i];
                $i++;
            } elseif ($c === 0) {
                $i++;
                $j++;
            } else {
                $j++;
            }
        }
        while ($i < $ca) {
            $kept[] = $a[$i];
            $i++;
        }
        return $kept;
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    protected function intersectWithIterable(iterable $other): void
    {
        // F.21-8b (sort-once): other bir kez siralanip benzersizlestirilir
        // (O(m log m)), sonra iki-imlec kesisimi (O(n+m)). Eski halde
        // keep-set'e tek-tek binary insert O(m^2) memmove'di (n=100k,
        // m=25k: 731 ms probe). Esit-ama-farkli degerlerde (1 vs 1.0) BU
        // SET'in degeri korunur (intersectTwoSortedUnique $a tarafini alir)
        // — eski keep-set semantigiyle birebir ayni.
        $others = $this->collectSortedUnique($other);
        if (count($others) === 0) {
            $this->clear();
            return;
        }
        $this->applyItems($this->intersectTwoSortedUnique($this->items, $others));
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    protected function symmetricExceptWithIterable(iterable $other): void
    {
        // .NET SymmetricExceptWith: sonuc = (this ∪ other) \ (this ∩ other)
        // → other'da sadece olanlar EKLENIR, iki sette de olanlar SILINIR.
        // F.21-8b (sort-once): eski halde her add/remove O(n) memmove idi
        // (n=100k, m=25k: 10.1 sn probe); simdi sort-once + iki-imlec
        // simetrik fark — same-comparer hizli yolunun genel hali. Esit-
        // ama-farkli degerlerde (1 vs 1.0) kesisim elemani BU SET'inkidir
        // (iki-imlec $a degerini birakir) — eski semantigin karsiligi.
        $others = $this->collectSortedUnique($other);
        if (count($others) === 0) {
            return;
        }
        $this->applyItems($this->symmetricDifferenceTwoSortedUnique($this->items, $others));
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
        $comparer = $this->_comparer ?? Comparer::ordinal();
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
     * Karsilastiriciyi dondurur (madde 2.12 getter semantigi: daima
     * non-null — "bu koleksiyonun siralama semantigi nedir"). 2.12
     * null-temsil: `_comparer === null` iken varsayilan singleton.
     *
     * @return ComparerInterface
     */
    public function getComparer(): ComparerInterface
    {
        return $this->_comparer ?? Comparer::ordinal();
    }

    /**
     * En kucuk oge (siralama sirasinda en sol). O(1).
     *
     * @return TValue
     * @throws InvalidOperationException kume bos ise
     */
    public function min(): mixed
    {
        $items = $this->items;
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
        $items = $this->items;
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
        $n = count($this->items);
        if ($index < 0 || $index >= $n) {
            throw new ArgumentOutOfRangeException('Index was out of range.', argumentName: 'index');
        }
        return $this->items[$index];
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
        $items = $this->items;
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
     * Karsilastirma tabanli ESITLIK karsilastiricisi (madde 2.4 —
     * F.21-8a, ilk uygulayici): `compare() === 0` esitlik olcu.
     *
     * Adapter her istekte TAZE uretilir, property'de TUTULMAZ (madde
     * 2.4: state koleksiyonda kalir). getHashCodeObject()
     * NotSupportedException atar — adapter yalniz karsilastirma
     * tabanli operatörlerde gecerli, hash tabanlilarinda DEGIL.
     *
     * @return EqualityComparerInterface
     */
    public function getEqualityComparer(): EqualityComparerInterface
    {
        return new ComparisonEqualityComparer($this->getComparer());
    }

    /**
     * Siralama sirasinin TERSINE tembel akis baslatir (.NET SortedSet
     * `Reverse()` karsiligi, F.21-8b). CACHE YOK: her cagrida taze
     * Enumerable; sayim O(1) kanali countFn (generator Countable olamaz).
     *
     * Snapshot semantigi (madde 4.10): generator govdesi ILK REWIND'da
     * calisir ve `array_reverse()` kopyasini o an alir — akis basladiktan
     * sonraki ekleme/cikarma akisa yansimaz (foreach COW paritesi). Bos
     * koleksiyonda `array_reverse([])` bos liste uretir; bos generator
     * ConcatIterator zincirinde guvenli (madde 60 — PHP bug #60961'e
     * karsi tek koruma: uretici boslukta da taze generator dondurur).
     *
     * @return EnumerableInterface<TValue>
     */
    public function reverse(): EnumerableInterface
    {
        // F.27-G6c-3b-5: ctor countFn parametresi kalkti; sayim O(1) kanali
        // GeneratorIterator'in canli sayim closure'unde (kapi 1 findCount).
        return new Enumerable(new GeneratorIterator(
            function (): \Generator {
                $items = array_reverse($this->items);
                foreach ($items as $item) {
                    yield $item;
                }
            },
            fn(): int => count($this->items)
        ));
    }

    #endregion methods

    #region SetInterface

    /**
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return count($this->items);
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
     * Mevcut kumeye toplu ekler (set semantigi: mevcut ogeler sessizce yok
     * sayilir). F.23 D-a (9b `f6d0566` kalibi): sort-once merge.
     *
     * ESKI HAL (incremental): her eklemede binary search + `array_splice`
     * memmove → O(m·log n + m·n). Olcum (n=100k taban + m=10k girdi, Win):
     * 4321 ms. YENI: girdiyi topla → TEK usort (O(m log m),
     * `collectSortedUnique`) → iki-sirali-merge (O(n+m); cakismada BU SET'in
     * degeri yasas — `mergeTwoSortedUnique` `$a` tarafini alir,
     * `addIfNotPresent` semantiginin birebir karsiligi) → TEK atama.
     *
     * ATOMISITE: hata durumunda motor HIC DEGISMEZ — `collectSortedUnique`
     * girdiyi (generator dâhil) motora DOKUNMADAN toplar. Eski incremental
     * yol ortada patlayan generator'dan sonra yarisi eklenmis kume birakirdi
     * (kesif T5: [1,2,3] -> [1,2,3,10,20]); simdi motor bozulmamis kalir.
     *
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        $others = $this->collectSortedUnique($items);
        if ($others === []) {
            return;
        }
        if ($this->items === []) {
            $this->applyItems($others);
            return;
        }
        $this->applyItems($this->mergeTwoSortedUnique($this->items, $others));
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
        array_splice($this->items, $slot, 1);
        return true;
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        if (count($this->items) > 0) {
            $this->items = [];
        }
    }

    /**
     * Sirlama sirasindaki list (snapshot; evrensel cikis kapisi).
     *
     * F.21-8b: `items` TUM yazim yollarinda liste degismezini korur
     * (splice/append/collectSortedUnique — probe P6/P6c: array_is_list
     * daima true), bu yuzden `array_values` sifir-is kopyasiydi; dogrudan
     * donus COW-anlik gorustur (cagiran mutate ederse PHP ayrilir —
     * snapshot kilidi testToArrayIsSortedSnapshot).
     *
     * @return list<TValue>
     */
    #[\Override]
    public function toArray(): array
    {
        return $this->items;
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
        // F.21-8b (madde 4.12 M6 Faz C, OrderedSet `ecdb76b` kalibi):
        // KOLEKSIYONUN KENDISI verilir, getIterator() SONUCU DEGIL — fabrika
        // IteratorAggregate dalinda getIterator() cagrisini saklar, her
        // tuketimde taze generator ceker (generator govdeyle ikinci tuketim
        // aksi halde "already closed generator" olurdu); sayim O(1) kanali
        // koleksiyonun kendi Countable kapisi.
        return new Enumerable($this);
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
            $this->applyItems($this->mergeTwoSortedUnique($this->items, $other->items));
            return;
        }
        // F.23 D-a (kullanici karari — ayni tur kapsami): genel yol da
        // sort-once merge. Eski halde her oge icin addIfNotPresent →
        // O(m·log n + m·n) memmove (n=100k, m=10k: 4216 ms probe). Yeni:
        // collectSortedUnique (BU SET'in comparer'iyla siralar — farkli-
        // comparer girdisinde de dogru: kume siralamasi BU SET'in sirlama-
        // sidir) + iki-imlec merge. Atomisite: hata durumunda motor hic
        // degismez (eski yol yari eklenmis kume birakirdi — kesif T10).
        $others = $this->collectSortedUnique($other);
        if ($others === []) {
            return;
        }
        if ($this->items === []) {
            $this->applyItems($others);
            return;
        }
        $this->applyItems($this->mergeTwoSortedUnique($this->items, $others));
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
        if ($other instanceof self && self::comparersAreEqual($this, $other)) {
            // F.21-8b: iki-imlec fark (O(n+m)) — union/intersect/symmetric
            // hizli yollarinin kardesi; eski halde m × O(n) remove idi
            // (n=100k, m=50k: 14.9 SN probe).
            $this->applyItems($this->exceptTwoSortedUnique($this->items, $other->items));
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
            $this->applyItems($this->intersectTwoSortedUnique($this->items, $other->items));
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
                $this->items,
                $other->items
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
     * SNAPSHOT gezinti (madde 4.10): foreach basladigi andaki görüntüyü
     * gezer; iterasyon sirasindaki yapisal degisiklik iterasyona yansimaz.
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        // F.21-8b (madde 4.12 M6 Faz C, OrderedSet `ecdb76b` kalibi): uretim
        // noktasi govdedir — `foreach` COW takma adini ilk iteration'da
        // (eski sinifin rewind'indaki property atamanin birebir karsiligi)
        // alir; mutasyon olana dek kopya YOK. SortedSetIterator sinifi
        // silindi; sayim kanali koleksiyonun kendi count()'u (Countable).
        foreach ($this->items as $item) {
            yield $item;
        }
    }

    #endregion IteratorAggregate

    #region Serialization

    /**
     * Nesnenin serilestirilecek durumunu dondurur (F.21-8a, madde 3.2;
     * OrderedSet `15ed1a8` kalibi).
     *
     * Motor saf veri oldugundan (hash/slot yok) payload = sirali liste;
     * madde 3.6 versiyon etiketi ZORUNLU. Madde 3.9: default comparer
     * serilestirilmez (2.12 null-temsil sayesinde `_comparer === null`
     * dogrudan okunur, alan hic yazilmaz); ozel comparer NESNENIN
     * KENDISI olarak gomulur (allowed_classes filtresi comparera da
     * uygulanir). CallableComparer fail-fast'ini kendi tasir (madde
     * 2.11); Comparer F.21-8a'dan beri serilestirilebilir (mode +
     * culture etiketi; Collator uyanista yeniden kurulur).
     *
     * @return array{v: int, d: list<TValue>, c?: ComparerInterface}
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __serialize(): array
    {
        $payload = [
            'v' => self::SERIALIZATION_VERSION,
            'd' => $this->items,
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
     * Kurulus `addAllUnique` iledir: payload sirasi zaten comparer
     * sirasinda olsa da, disaridan gelmis (bozuk/carpilmis) payload'a
     * guvenilmez — sort-once + dedup motor degismezlerini (liste,
     * benzersizlik, siralama) mutlak kurar. Ayni kapidan `Comparer::
     * ordinal()` acik payload'i 2.12 null-temsil'e kendiliginden
     * donusur (ctor indirgemesiyle ayni kural).
     *
     * @param array<string, mixed> $data
     * @return void
     * @throws InvalidArgumentException $data beklenen semaya uymuyorsa
     *         veya format surumu taninmiyorsa
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __unserialize(array $data): void
    {
        if (!isset($data['v'], $data['d']) || !is_array($data['d'])) {
            throw new InvalidArgumentException(
                'Invalid serialized SortedSet payload: expected ["v" => int, "d" => array].'
            );
        }
        if ($data['v'] !== self::SERIALIZATION_VERSION) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unsupported serialized SortedSet format version: %s (expected %d).',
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
                'Invalid serialized SortedSet payload: "c" must be a ComparerInterface.'
            );
        }
        if (isset($data['c'])) {
            $this->_comparer = $data['c'] === Comparer::ordinal()
                ? null
                : $data['c'];
        }
        $this->addAllUnique($data['d']);
    }

    #endregion Serialization

    #region JsonSerializable

    /**
     * JSON'a gidecek veriyi dondurur (F.21-8a, madde 3.3).
     *
     * Eski hali: `jsonSerialize` YOKTU → `json_encode` ic yapiyi
     * sizdiriyordu ({"_items":[...],"_comparer":{}} — F.21-8 probe
     * P3 kaniti). Set semantigi geregi liste semasi; sira = siralama
     * sirasi (`toArray` ile ayni kapi — 4.2 ucuncu kural birebir).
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
