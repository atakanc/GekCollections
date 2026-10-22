<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Iterators\ListIterator;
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
     * `$list->asEnumerable($myEq)->containsItem($v, $myEq)`.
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
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): Enumerable
    {
        // Madde 2.10: ArrayList'in yapisal karsilastiricisi YOKTUR. Yalnizca
        // per-call parametreler Enumerable'a iletilir.
        return new Enumerable($this->getIterator(), $equalityComparer, $comparer);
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
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return new ListIterator($this);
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
     * Bir dizide belirtilen anahtardaki öğeyi döndürür. Öğe bulunamazsa NULL döndürür.
     *
     * @param mixed $key alınacak öğenin anahtarı
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return mixed|\Gek\Collections\Utils\KeyValuePair Dizide belirtilen konumdaki öğe, bulunamaması halinde NULL.
     */
    public function elementAtOrNull(mixed $key, bool $includeKey = false): mixed
    {
        if (array_key_exists($key, $this->innerArray)) {
            return $includeKey ? new KeyValuePair($key, $this->innerArray[$key]) : $this->innerArray[$key];
        }
        return null;
    }

    /**
     *  Koşul verilmişse dizinin bir koşulu karşılayan ilk öğesini, verilmemişse dizinin ilk öğesini veya böyle bir öğe bulunmazsa NULL döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<int, TValue>|null : TValue|null) kaynak boşsa veya hiçbir öğe koşul tarafından belirtilen testi geçemezse NULL; aksi takdirde, koşul tarafından belirtilen testi geçen dizideki ilk öğe.
     */
    public function firstOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if ($whereFn === null) {
            if (count($this->innerArray) > 0) {
                return $includeKey ? new KeyValuePair(0, $this->innerArray[0]) : $this->innerArray[0];
            }
            return null;
        }
        return $this->asEnumerable()->firstOrNull($whereFn,$includeKey);
    }

    /**
     * Bir koşulu karşılayan bir dizinin son öğesini veya böyle bir öğe bulunmazsa null döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<int, TValue>|null : TValue|null) dizi boşsa veya hiçbir öğe koşul işlevinde testi geçemezse null ; aksi takdirde, yüklem işlevinde testi geçen son öğe.
     */
    public function lastOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if($whereFn === null){
            $count = count($this->innerArray);
            if($count > 0){
                $i = $count - 1;
                return $includeKey ? new KeyValuePair($i,$this->innerArray[$i]) : $this->innerArray[$i];
            }
            return null;
        }
        return $this->asEnumerable()->lastOrNull($whereFn,$includeKey);
    }

    /**
     * Bir Enumerable den bir dizi oluşturur.
     *
     * @param bool $preserveKeys true olursa anahtarları korur.
     * @return array<array-key, TValue>
     * @throws \TypeError Anahtar türü array için geçersiz tür olduğunda.
     */
    #[\Override]
    public function toArray(bool $preserveKeys = false): array
    {
        // innerArray normalde 0..n-1 indekslidir; ancak API sozlesmesine sadik
        // kalmak icin preserveKeys=false ise anahtarlari yeniden surekli hale
        // getiriyoruz. Aksi halde ($preserveKeys === true) mevcut anahtarlar kalir.
        return $preserveKeys ? $this->innerArray : array_values($this->innerArray);
    }

    #endregion overrides

}