<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\CollectionHelper;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidArgumentException;
use IteratorAggregate;
use JsonSerializable;
use Traversable;


/**
 * Dinamik boyutlu sirali liste (PHP dizi tabanli). .NET List<T> karsiligi.
 *
 * @template TValue Listenin tasidigi ogelerin turu.
 *
 * @implements ListInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class ArrayList implements ListInterface, IteratorAggregate, JsonSerializable
{
    /**
     * Serilestirme format surumu (madde 3.6). Payload'a `v` anahtariyla
     * yazilir; semada kirma olan her degisiklikte artirilir ve
     * `__unserialize` tanimadiyi surumu sessiz okumaz.
     */
    private const SERIALIZATION_VERSION = 1;

    #region fields

    /**
     * @var list<TValue>
     */
    protected array $innerArray;


    #endregion fields

    #region ctor


    /**
     * @param iterable<TValue>|null $enumerable Kaynak; null ise bos liste.
     *
     * Madde 2.10 (18.10.2026): ctor karsilastirici ALMAZ. ArrayList'in esitlik
     * semantigi yapisal degildir; `contains`/`indexOf`/`remove` varsayilan
     * `EqualityComparer::Default()` kullanir (`EquatableInterface` uyelerine
     * saygilidir — F.18 Q-4=B1). Ozel esitlik OPERASYONEL bir ihtiyactir:
 * `$list->asEnumerable()->containsItem($v, $myEq)`.
     */
    public function __construct(?iterable $enumerable = null)
    {
        $this->innerArray = $enumerable === null
            ? []
            : (is_array($enumerable)
                ? array_values($enumerable)
                : iterator_to_array($enumerable, false));
    }

    #endregion ctor

    #region ListInterface

    /**
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return count($this->innerArray);
    }

    /**
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function asEnumerable(): Enumerable
    {
        // Madde 2.3 (Enumerable STATELESS): zincir karsilastirici TASIMAZ.
        // Ozel esitlik/siralama gereken operasyon bunu per-call parametre ile alir;
        // koleksiyonun kendi karsilastiricisi gerekiyorsa acikca gecirilir:
        //   $set->asEnumerable()->distinct($set->getComparer())
        // F.22 E-2 (madde 4.12 M6): Enumerable'e KOLEKSIYONUN KENDISI verilir
        // (getIterator() SONUCU degil) — fabrika modeli her tuketimde taze
        // uretir; iterator ornegi sabitleme (durum paylasimi) kusuru kapandi.
        return new Enumerable($this);
    }


    /**
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function add(mixed $item): void
    {
        $this->innerArray[] = $item;
    }

    /**
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        // F.21-1b: `array_splice` birakildi. Splice her cagrida kuyrugu
        // bastan kaydiriyor (200x1000 ekleme = 81 ms); dogrudan kuyruk
        // eklemesi ayni isi ~2.8 ms'de yapiyor (bench: f21_prep1.php).
        // Dizi girdisindeki ara `array_values` adimi da kalkti: foreach
        // degerleri verir, `[] =` 0..n-1 anahtari uretir — eski
        // `array_values` ile birebir ayni sonuc.
        // Traversable girdide snapshot KORUNDU: $items bu koleksiyonun
        // kendisiyse (addRange($list)) canli iterator sonsuz dongu dogururdu.
        if (is_array($items)) {
            foreach ($items as $item) {
                $this->innerArray[] = $item;
            }
            return;
        }
        foreach (iterator_to_array($items, false) as $item) {
            $this->innerArray[] = $item;
        }
    }

    #[\Override]
    public function clear(): void
    {
        $this->innerArray = array();
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        return $this->indexOf($item) !== -1;
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        $index = $this->indexOf($item);
        if ($index == -1) {
            return false;
        }

        $this->removeAt($index);
        return true;
    }

    /**
     * Retrieve an external iterator (F.22 E-2 / madde 4.12: uretici govde).
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        // Faz C kalibi (E-1 emsali `5cc086d`): govde koleksiyonda yasar;
        // `ListIterator` sinifi silindi. COW takma adi govdenin ilk
        // calismasinda alinir (madde 4.10) — tur ici mutasyon iterasyona
        // YANSIMAZ (PHP native array semantigi). Index tabanli govde
        // karisik yerlesim tuzaigina kapali (0..n-1 sabit, E-1 4.2 dersi).
        //
        // BILINCLI YUZEY KAYBI (kullanici karari 26.10): eski ListIterator'in
        // Countable/ArrayAccess/SeekableIterator/ReversedCopyInterface yuzleri
        // generator ile yapisal dustu. Sayim artik koleksiyonun canli count()
        // uzerinden (countFn kanali); ReversedCopy avantaji gecici olarak
        // gozardi (alternatif kullanici tarafinda araniyor).
        $items = $this->innerArray;
        $n = count($items);
        for ($i = 0; $i < $n; $i++) {
            yield $i => $items[$i];
        }
    }

    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        if ($offset < 0 || $offset >= count($this->innerArray)) {
            return false;
        }
        return true;
    }

    /**
     * @param int $offset
     * @return TValue
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        $this->checkIndex($offset);
        return $this->innerArray[$offset];
    }

    /**
     * @param int|null $offset
     * @param TValue   $value
     * @return void
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        // $list[] = $value -> $offset === null olur. Eski halde checkIndex(null)
        // null'i 0 gibi degerlendirip geciyor, ardindan $arr[null] PHP tarafindan
        // '' (bos string) anahtarina cevriliyordu: sessiz veri bozulmasi.
        // null veya offset === count ise sona ekle (PHP dizi semantigi).
        if ($offset === null || $offset === count($this->innerArray)) {
            $this->innerArray[] = $value;
            return;
        }
        $this->checkIndex($offset);
        $this->innerArray[$offset] = $value;
    }

    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        $this->checkIndex($offset);
        array_splice($this->innerArray, $offset, 1);
    }

    /**
     * @param TValue $item
     * @return int
     */
    #[\Override]
    public function indexOf(mixed $item): int
    {
        // Madde 2.10: yapisal comparer yok — default esitlik cozulur.
        // `EquatableInterface` uyeleri default comparer araciligiyla saygi
        // gorur (F.18 Q-4=B1 kalici semantigi).
        $ec = EqualityComparer::Default();

        foreach ($this->innerArray as $k => $v) {
            if ($ec->equalsObjects($item, $v)) {
                return $k;
            }
        }
        return -1;
    }

    /**
     * @param int    $index
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function insert(int $index, mixed $item): void
    {
        if ($index !== $this->count()) {
            $this->checkIndex($index);
        }
        array_splice($this->innerArray, $index, 0, [$item]);
    }

    /**
     * @param int              $index
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function insertRange(int $index, iterable $items): void
    {
        if ($index !== $this->count()) {
            $this->checkIndex($index);
        }
        $items = is_array($items) ?
            array_values($items) :
            iterator_to_array($items, false);

        array_splice($this->innerArray, $index, 0, $items);
    }

    #[\Override]
    public function removeAt(int $index): void
    {
        $this->checkIndex($index);
        array_splice($this->innerArray, $index, 1);
    }

    /**
     * @param int $index
     * @param int $count
     * @return void
     * @throws ArgumentOutOfRangeException $index negatif, $count negatif veya
     *         $index + $count siniri asiyorsa
     */
    #[\Override]
    public function removeRange(int $index, int $count): void
    {
        // F.21-1b: .NET List<T>.RemoveRange uyumu (kullanici karari 23.10).
        // Eski hali count=0'i da reddediyordu; .NET sozlesmesinde count=0
        // gecerli bir no-op'tur ve index == size (count=0 ile) sinir icerisidir.
        // Siralama: once count<0, sonra index araligi [0,size], sonra tasma.
        // Eski istisna mesajlari ve argumentName'leri (index/count) korunur.
        if ($count < 0) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid count: %d', $count),
                argumentName: 'count'
            );
        }
        $size = count($this->innerArray);
        if ($index < 0 || $index > $size) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid index: %s', $index),
                argumentName: 'index'
            );
        }
        if ($index + $count > $size) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid count: %d', $count),
                argumentName: 'count'
            );
        }
        if ($count === 0) {
            return;
        }
        array_splice($this->innerArray, $index, $count);
    }

    /**
     * @param (callable(TValue, mixed, mixed): bool) $fn
     * @return int
     */
    #[\Override]
    public function removeAll(callable $fn): int
    {
        // F.21-1b: iki asamali tarama. Eski hali eslesme HIC olmasa bile
        // bastan sona ikinci bir tam dizi uretiyordu. Ilk eslesmeye kadar
        // olan on-ek oldugu gibi korunur; eslesme yoksa ic diziye hic
        // dokunulmaz. $fn cagri sirasi/sayisi eski halle birebir aynidir
        // (her indeks tam bir kez sorgulanir) — yan-etkili $fn bozulmaz.
        // Karsit kanit: f21_prep2.php, 5 senaryoda cikis kimligi dogrulandi.
        $n = count($this->innerArray);
        $i = 0;
        while ($i < $n && !$fn($this->innerArray[$i], $i, $this)) {
            $i++;
        }
        if ($i === $n) {
            return 0;
        }
        $kept = array_slice($this->innerArray, 0, $i);
        $removed = 1;
        for ($i++; $i < $n; $i++) {
            if ($fn($this->innerArray[$i], $i, $this)) {
                $removed++;
            } else {
                $kept[] = $this->innerArray[$i];
            }
        }
        $this->innerArray = $kept;
        return $removed;
    }

    #endregion ListInterface

    #region sorgu + donusumler (.NET List<T> karsiligi, F.21-1c)

    /**
     * KOSULU saglayan ilk ogenin indeksini dondurur; yoksa -1.
     *
     * .NET karsiligi: FindIndex(Predicate) / FindIndex(int, Predicate) /
     * FindIndex(int, int, Predicate) — uc overload tek imzada (PHP overload
     * yerine opsiyonel parametre). Esigi: indexOf (deger-esitligi aramasi).
     *
     * @param (callable(TValue, mixed, mixed): bool) $fn
     * @param int      $fromIndex aramanin baslayacagi indeks (vars: 0)
     * @param int|null $count     taranacak oge sayisi; null -> sona kadar
     * @return int
     * @throws ArgumentOutOfRangeException $fromIndex veya $count gecerli aralikta degilse
     */
    public function findIndex(callable $fn, int $fromIndex = 0, ?int $count = null): int
    {
        $size = count($this->innerArray);
        if ($fromIndex > $size) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid index: %d', $fromIndex),
                argumentName: 'index'
            );
        }
        $count ??= $size - $fromIndex;
        if ($count < 0 || $fromIndex > $size - $count) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid count: %d', $count),
                argumentName: 'count'
            );
        }
        $end = $fromIndex + $count;
        for ($i = $fromIndex; $i < $end; $i++) {
            if ($fn($this->innerArray[$i], $i, $this)) {
                return $i;
            }
        }
        return -1;
    }

    /**
     * KOSULU saglayan SON ogenin indeksini dondurur; yoksa -1. Sondan basa
     * tarar. .NET karsiligi: FindLastIndex overloklari.
     *
     * @param (callable(TValue, mixed, mixed): bool) $fn
     * @param int|null $fromIndex aramanin baslayacagi indeks (vars: son indeks)
     * @param int|null $count     geriye dogru taranacak oge sayisi (vars: bastan)
     * @return int
     * @throws ArgumentOutOfRangeException $fromIndex veya $count gecerli aralikta degilse
     */
    public function findLastIndex(callable $fn, ?int $fromIndex = null, ?int $count = null): int
    {
        $size = count($this->innerArray);
        if ($size === 0) {
            // .NET ozel durumu: bos listede yalnizca fromIndex === -1 kabul
            // edilir (boş aralik); sonuc daima -1.
            if ($fromIndex !== null && $fromIndex !== -1) {
                throw new ArgumentOutOfRangeException(
                    sprintf('Invalid index: %d', $fromIndex),
                    argumentName: 'index'
                );
            }
            return -1;
        }
        $from = $fromIndex ?? $size - 1;
        if ($from < 0 || $from >= $size) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid index: %d', $from),
                argumentName: 'index'
            );
        }
        $count ??= $from + 1;
        if ($count < 0 || $from - $count + 1 < 0) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid count: %d', $count),
                argumentName: 'count'
            );
        }
        $end = $from - $count;
        for ($i = $from; $i > $end; $i--) {
            if ($fn($this->innerArray[$i], $i, $this)) {
                return $i;
            }
        }
        return -1;
    }

    /**
     * Ogenin listeki SON esitliginin indeksini dondurur; yoksa -1.
     * Eşitlik olcusu indexOf ile ayni kaynaktir: EqualityComparer::Default()
     * (EquatableInterface uyelerine saygili — madde 2.10).
     *
     * .NET karsiligi: LastIndexOf(T) / LastIndexOf(T, int) / LastIndexOf(T, int, int).
     *
     * @param TValue   $item
     * @param int|null $fromIndex sondan-basa aramanin baslangic indeksi (vars: son)
     * @param int|null $count     geriye dogru taranacak oge sayisi (vars: bastan)
     * @return int
     * @throws ArgumentOutOfRangeException $fromIndex veya $count gecerli aralikta degilse
     */
    public function lastIndexOf(mixed $item, ?int $fromIndex = null, ?int $count = null): int
    {
        $size = count($this->innerArray);
        if ($size === 0) {
            // .NET ozel durumu: bos listede index kontrolu atlanir, sonuc -1.
            return -1;
        }
        $from = $fromIndex ?? $size - 1;
        if ($from < 0 || $from >= $size) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid index: %d', $from),
                argumentName: 'index'
            );
        }
        $count ??= $from + 1;
        if ($count < 0 || $from - $count + 1 < 0) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid count: %d', $count),
                argumentName: 'count'
            );
        }
        $ec = EqualityComparer::Default();
        $end = $from - $count;
        for ($i = $from; $i > $end; $i--) {
            if ($ec->equalsObjects($item, $this->innerArray[$i])) {
                return $i;
            }
        }
        return -1;
    }

    /**
     * Kosulu saglayan EN AZ BIR oge var mi? (early-exit O(n)).
     *
     * contains'tan farki: deger-esitligi degil, KOSUL arar. contains bir
     * esitlik sorgusudur; exists istenilen sekilde bir predicate sorgusudur.
     * .NET karsiligi: Exists(Predicate<T>).
     *
     * @param (callable(TValue, mixed, mixed): bool) $fn
     */
    public function exists(callable $fn): bool
    {
        foreach ($this->innerArray as $k => $v) {
            if ($fn($v, $k, $this)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Kosul TUM ogeler tarafindan saglaniyor mu? (early-exit O(n)).
     * Bos listede true doner (bos kosul gercilimi; .NET ile ayni).
     *
     * .NET karsiligi: TrueForAll(Predicate<T>).
     *
     * @param (callable(TValue, mixed, mixed): bool) $fn
     */
    public function trueForAll(callable $fn): bool
    {
        foreach ($this->innerArray as $k => $v) {
            if (!$fn($v, $k, $this)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Kosulu saglayan ogelerden YENI bir ArrayList uretir (orijinal degismez).
     *
     * asEnumerable()->where($fn)->toArrayList() zincirinin kisa yoludur;
     * zincir kurmadan dogrudan dolu liste doner. .NET karsiligi:
     * FindAll(Predicate<T>).
     *
     * @param (callable(TValue, mixed, mixed): bool) $fn
     * @return ArrayList<TValue>
     */
    public function findAll(callable $fn): ArrayList
    {
        $kept = [];
        foreach ($this->innerArray as $k => $v) {
            if ($fn($v, $k, $this)) {
                $kept[] = $v;
            }
        }
        return new ArrayList($kept);
    }

    /**
     * Her ogeye $action'i cagrir: $action($item, $index, $list).
     *
     * Dikkat (.NET farki): List<T>.ForEach mutasyonu _version ile yakalayıp
     * exception atar; bizde madde 4.10 geregi mutasyon yakalama/exception
     * YOKTUR. PHP foreach by-value (COW) semantigi geregi eylemin listeye
     * EKLEDIGI ogeler bu iterasyona YANSIMAZ (probe 23.10: [1,2] + add(99) →
     * yalniz [1,2] gorulur); ekleme dongu bitince canli listede durur.
     * .NET karsiligi: ForEach(Action<T>).
     *
     * @param callable(TValue, mixed, mixed): mixed $action
     */
    public function forEach(callable $action): void
    {
        foreach ($this->innerArray as $k => $v) {
            $action($v, $k, $this);
        }
    }

    /**
     * Her ogeye $fn uygulayip SONUCLARINDAN YENI bir ArrayList uretir.
     *
     * @template TNew
     * @param (callable(TValue, mixed, mixed): TNew) $fn
     * @return ArrayList<TNew>
     */
    public function convertAll(callable $fn): ArrayList
    {
        $mapped = [];
        foreach ($this->innerArray as $k => $v) {
            $mapped[] = $fn($v, $k, $this);
        }
        return new ArrayList($mapped);
    }

    /**
     * Araligin SILIK KOPYASINDAN yeni bir ArrayList uretir (orijinal degismez).
     *
     * Sinir sozlesmesi removeRange ile birebir aynidir: count<0 -> count
     * hatasi; index araligi [0,size]; index+count tasma -> count hatasi;
     * count=0 -> bos liste. .NET karsiligi: GetRange(int, int).
     *
     * @param int $index
     * @param int $count
     * @return ArrayList<TValue>
     * @throws ArgumentOutOfRangeException gecerli aralik disinda
     */
    public function getRange(int $index, int $count): ArrayList
    {
        if ($count < 0) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid count: %d', $count),
                argumentName: 'count'
            );
        }
        $size = count($this->innerArray);
        if ($index < 0 || $index > $size) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid index: %s', $index),
                argumentName: 'index'
            );
        }
        if ($index + $count > $size) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid count: %d', $count),
                argumentName: 'count'
            );
        }
        return new ArrayList(array_slice($this->innerArray, $index, $count));
    }

    /**
     * Listeyi YERINDE ters cevirir (O(n), ek tahsis yok).
     *
     * .NET karsiligi: Reverse() / Reverse(int, int). Aralik versiyonu
     * bilincli olarak YOK: getRange + reverse kombinasyonu ayni isi gorur;
     * PHP'de overload olmamasi dar bir yardimciyi hakli cikarmaz.
     */
    public function reverse(): void
    {
        $this->innerArray = array_reverse($this->innerArray);
    }

    /**
     * Listeyi YERINDE siralar (usort — stabil, PHP 8.0+).
     *
     * Varsayilan karsilastirici Comparer::ordinal() (deterministik, hizli;
     * kullanici karari 23.10). Culture siralamasi isteyen comparer gecirir:
     * sort(Comparer::culture('tr')). Callable da serbesttir (madde 2.11:
     * siralamada callable serbest, esitlikte yasak) — Comparer::normalize
     * ile CallableComparer'a cevrilir.
     *
     * .NET karsiligi: Sort() / Sort(IComparer<T>) / Sort(Comparison<T>).
     * Aralik versiyonu Sort(index, count, comparer) BILINCLI olarak yok:
     * PHP'de overload yerine 4 parametre okunurlugu bozardi; getRange +
     * sort + splice deseni nadir ihtiyaci karsilar.
     *
     * @param ComparerInterface|callable|null $comparer
     */
    public function sort(ComparerInterface|callable|null $comparer = null): void
    {
        $cmp = Comparer::normalize($comparer, Comparer::ordinal());
        if (count($this->innerArray) < 2) {
            return;
        }
        usort($this->innerArray, static function (mixed $a, mixed $b) use ($cmp): int {
            return $cmp->compare($a, $b);
        });
    }

    /**
     * Sirali listede ikili arama. O(log n).
     *
     * SOZLESME (.NET ile ayni): liste onceden sirali OLMALIDIR; aksi
     * halde sonuc tanimsizdir. Varsayilan karsilastirici sort ile tutarli
     * sekilde Comparer::ordinal() — sort cagrisina gecirilen comparer aynen
     * buraya da gecirilmelidir. Bulunamazsa ~insertIndex doner (bitwise
     * complement; ~sonuc = degerin sirayi bozmadan girecegi indeks).
     * Motor: CollectionHelper::binarySearch (F.20'dan beri ayni kanal).
     *
     * .NET karsiligi: BinarySearch(T) / BinarySearch(T, IComparer<T>).
     *
     * @param TValue                               $item
     * @param ComparerInterface|callable|null      $comparer
     * @return int bulunan indeks veya ~insertIndex
     */
    public function binarySearch(mixed $item, ComparerInterface|callable|null $comparer = null): int
    {
        return CollectionHelper::binarySearch(
            $this,
            0,
            count($this->innerArray),
            $item,
            Comparer::normalize($comparer, Comparer::ordinal())
        );
    }

    #endregion sorgu + donusumler (.NET List<T> karsiligi, F.21-1c)

    #region utils

    /**
     * @param mixed $index
     * @param string|null $msg
     * @param string $argumentName exception uzerindeki argumentName (dolarsiz)
     * @return void
     * @throws ArgumentOutOfRangeException index sinirlar disindaysa
     */
    protected function checkIndex(mixed $index, ?string $msg = null, string $argumentName = 'index'): void
    {
        if ($index < 0 || $index >= count($this->innerArray)) {
            throw new ArgumentOutOfRangeException(
                $msg ?? sprintf('Invalid index: %s', $index),
                argumentName: $argumentName
            );
        }
    }

    #endregion utils

    #region JsonSerializable

    /**
     * Specify data which should be serialized to JSON
     * @link https://php.net/manual/en/jsonserializable.jsonserialize.php
     * @return mixed data which can be serialized by <b>json_encode</b>,
     * which is a value of any type other than a resource.
     * @since 5.4
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->innerArray;
    }

    #endregion JsonSerializable

    #region Serialization

    /**
     * Returns array containing all the necessary state of the object.
     *
     * Madde 3.6: format versiyon etiketi (`v`) ZORUNLU. Hash uzayi ve payload
     * semasi daha once kirildi, yine kirilacak; versiyonsuz eski veri sessiz
     * bozuk okunurdu.
     *
     * Madde 3.1: PHP `Serializable` arayuzu ve `serialize()`/`unserialize()`
     * metotlari KALDIRILDI (8.1'den beri deprecated, 9'da yok; filtresiz
     * `unserialize()` tasiyiciligi gadget yuzeyiydi). Tek giris/cikis kapisi
     * `__serialize`/`__unserialize`.
     *
     * @return array{v: int, d: list<TValue>}
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __serialize(): array
    {
        return [
            'v' => self::SERIALIZATION_VERSION,
            'd' => $this->innerArray,
        ];
    }

    /**
     * Restores the object state from the given data array.
     *
     * Madde 3.8: payload dogrulamasi ZORUNLU. Ham yapiya guvenmek `Undefined
     * array key` uyarisi + sarmalanmamis `TypeError` uretiyordu; simdi
     * beklenmeyen yapida kutuphane istisnasi firlatilir.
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
                'Invalid serialized ArrayList payload: expected ["v" => int, "d" => array].'
            );
        }
        if ($data['v'] !== self::SERIALIZATION_VERSION) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unsupported serialized ArrayList format version: %s (expected %d).',
                    var_export($data['v'], true),
                    self::SERIALIZATION_VERSION
                )
            );
        }
        // Payload dis girdi: anahtarlar yeniden surekliye cekilir (list
        // invariant'i korumasi).
        $this->innerArray = array_values($data['d']);
    }

    #endregion Serialization

    #region overrides

    /**
     * Verilen İNDEKSTEKİ öğeyi döndürür; indeks aralık dışındaysa NULL.
     *
     * B-8 RENAME (F.21-1e, DECISIONS 2.22): eski adı `elementAtOrNull` idi.
     * Ad iki yanlıştı: (a) `elementAt` LINQ'de SIRA temelli bir operatördür,
     * bu metot ise O(1) rastgele erişimdir; (b) `OrNull` ailesi `key`
     * parametresiyle sözlük erişimi reklam ediyordu — oysa ArrayList bir
     * LISTEDİR ve `innerArray` list invariant'ı (0..n-1 deliksiz) taşır.
     * Yeni ad, `offsetGet`/`removeAt`/`insert` ile aynı indisi konuşur.
     *
     * KAPSAM: Yalnız ArrayList. `Enumerable::elementAtOrNull` (ve arayüzü)
     * LINQ karşılığıdır, DOKUNULMADI — 2.20 rename kapsamı kalıbı.
     *
     * @param int  $index      Öğenin indeksi (0 tabanlı).
     * @param bool $includeKey true olursa sonuç, anahtarı da içeren bir
     *                         KeyValuePair demeti olarak döndürülür.
     * @return ($includeKey is true ? \Gek\Collections\Utils\KeyValuePair<int, TValue>|null : TValue|null)
     */
    public function index(int $index, bool $includeKey = false): mixed
    {
        // B-8 (F.21-1e): sinir kontrolu list invariant'i uzerinden (0..n-1)
        // — `array_key_exists` ile anahtar araması DEGIL; liste indis
        // sorgusudur. Disindaki deger (negatif / tasma) NULL doner
        // (*OrNull ailesi sozlesmesi, madde 4.5).
        if ($index < 0 || $index >= count($this->innerArray)) {
            return null;
        }

        return $includeKey
            ? new KeyValuePair($index, $this->innerArray[$index])
            : $this->innerArray[$index];
    }

    /**
     *  Kosul verilmisse dizinin bir kosulu karsilayan ilk ogesini, verilmemisse
     *  dizinin ilk ogesini veya boyle bir oge bulunmazsa NULL dondurur.
     *
     *  .NET karsiligi: Find(Predicate<T>) (adlandirma karari 23.10 —
     *  firstOrNull adindan FIND'a; yonetim: yalniz ArrayList, Enumerable
     *  zincirindeki firstOrNull/lastOrNull LINQ karsilari olarak kalir).
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Her ogeyi bir kosul icin test etme isi.
     * @param bool $includeKey true olursa sonuc anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<int, TValue>|null : TValue|null) kaynak boşsa veya hiçbir öğe koşul tarafından belirtilen testi geçemezse NULL; aksi takdirde, koşul tarafından belirtilen testi geçen dizideki ilk öğe.
     */
    public function find(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if ($whereFn === null) {
            if (count($this->innerArray) > 0) {
                return $includeKey ? new KeyValuePair(0, $this->innerArray[0]) : $this->innerArray[0];
            }
            return null;
        }
        return $this->asEnumerable()->firstOrNull($whereFn, $includeKey);
    }

    /**
     * Bir kosulu karsilayan dizinin SON ogesini veya boyle bir oge bulunmazsa
     * null dondurur.
     *
     * .NET karsiligi: FindLast(Predicate<T>) (adlandirma karari 23.10).
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Her ogeyi bir kosul icin test etme isi.
     * @param bool $includeKey true olursa sonuc anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<int, TValue>|null : TValue|null) dizi boşsa veya hiçbir öğe koşul işlevinde testi geçemezse null ; aksi takdirde, yüklem işlevinde testi geçen son öğe.
     */
    public function findLast(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if ($whereFn === null) {
            $count = count($this->innerArray);
            if ($count > 0) {
                $i = $count - 1;
                return $includeKey ? new KeyValuePair($i, $this->innerArray[$i]) : $this->innerArray[$i];
            }
            return null;
        }
        return $this->asEnumerable()->lastOrNull($whereFn, $includeKey);
    }

    /**
     * Listeyi PHP native array'e cevirir (evrensel cikis kapisi, madde 4.2).
     *
     * Cikti her zaman `list<TValue>`: icerideki depolama alaninin list
     * invariant'i dogrudan tasidigi icin ek donusum yapilmaz (B-10,
     * F.21-1d — `array_values` kaldirildi, dogrudan donus COW ile O(1)).
     *
     * `preserveKeys` parametresi arayuz sozlesmesindeki opsiyonel
     * genisletme olarak durur (LSP uyumu); list invariant'i nedeniyle
     * `true`/`false` cagrilari AYNI ciktiyi uretir.
     *
     * @param bool $preserveKeys (bkz. not — ciktiyi degistirmez)
     * @return list<TValue>
     */
    #[\Override]
    public function toArray(bool $preserveKeys = false): array
    {
        // B-10 (F.21-1d): `innerArray` sinifin LIST INVARIANT'ini tasir — tum
        // mutasyon yollari (ctor/add/addRange/insert*/remove*/clear/reverse/
        // sort/__unserialize) 0..n-1 deliksiz anahtari garanti eder; bu yuzden
        // `array_values` gereksizdi. Dogrudan donus COW ile O(1)'dur.
        // `preserveKeys` arayuz sozlesmesindeki OPSIYONEL genisletme olarak
        // durur (CollectionInterface, LSP uyumu); invariant nedeniyle iki dal
        // AYNI ciktiyi uretir.
        return $this->innerArray;
    }

    #endregion overrides

}