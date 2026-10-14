<?php

namespace Gek\Collections;

use Exception;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Iterators\ListIterator;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use IteratorAggregate;
use JsonSerializable;
use Serializable;
use Traversable;


/**
 * Dinamik boyutlu sirali liste (PHP dizi tabanli). .NET List<T> karsiligi.
 *
 * @template TValue Listenin tasidigi ogelerin turu.
 *
 * @implements ListInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class ArrayList implements ListInterface, IteratorAggregate, JsonSerializable, Serializable
{
    #region fields

    /**
     * @var list<TValue>
     */
    protected array $innerArray;

    /**
     * F.18 madde 2: koleksiyonun kendi esitlik karsilastirmasi (ctor'da
     * verilmisse). S-4 paritesi: `Default()` buraya YAZILMAZ — null kalir,
     * kullanim aninda cozulur (F.19 serialization icin kritik).
     */
    protected ?EqualityComparerInterface $_comparer = null;


    #endregion fields

    #region ctor


    /**
     * @param iterable<TValue>|null          $enumerable Kaynak; null ise bos liste.
     * @param EqualityComparerInterface|null $comparer   F.18 madde 2: `contains`/
     *                                                   `indexOf`/`remove` icin
     *                                                   karsilastirma; null ise
     *                                                   `EqualityComparer::Default()`.
     *                                                   Closure YASAK (D-C).
     */
    public function __construct(?iterable $enumerable = null, ?EqualityComparerInterface $comparer = null)
    {
        $this->_comparer = $comparer;
        if ($enumerable === null) {
            $this->innerArray = array();
        } else {
            $this->innerArray = is_array($enumerable) ?
                array_values($enumerable) :
                iterator_to_array($enumerable, false);
        }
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
        // F.18 madde 0 (S-3 garantisi): ctor'daki kendi EQ comparer'ini
        // Enumerable'a mirasla. Per-call verilirse O kazanir (S-1).
        return new Enumerable(
            $this->getIterator(),
            $equalityComparer ?? $this->_comparer,
            $comparer
        );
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
        $items = is_array($items) ?
            array_values($items) :
            iterator_to_array($items, false);
        // Eski halde `$this->count() - 1` kullaniliyordu; bu da son elemanin
        // uzerine yaziyordu (orn. [1,2] + [3,4,5] -> [1,3,4,5]). Dogru indeks
        // mevcut sayi kadar olmalidir; bos listede 0'a iner.
        $indx = max($this->count(), 0);
        array_splice($this->innerArray, $indx, 0, $items);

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
        // F.18 madde 4: ctor comparer'i kullan (S-4: null ise kullanim
        // aninda Default() cozulur).
        $ec = $this->_comparer ?? EqualityComparer::Default();

        foreach ($this->innerArray as $k => $v) {
            if ($ec->equalsObjects($item, $v)) {
                return $k;
            }
        }
        return -1;
    }

    /**
     * Koleksiyonun esitlik karsilastirmasi (F.18 konfor; Dictionary/HashSet
     * paritesi). Ctor'da verilmemisse `EqualityComparer::Default()`.
     *
     * @return EqualityComparerInterface
     * @noinspection PhpUnused
     */
    public function getComparer(): EqualityComparerInterface
    {
        return $this->_comparer ?? EqualityComparer::Default();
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
     * @throws ArgumentOutOfRangeException $index veya $count sinirlari disindaysa
     */
    #[\Override]
    public function removeRange(int $index, int $count): void
    {
        $this->checkIndex($index);
        $lastIndex = ($index + $count) - 1;
        $this->checkIndex($lastIndex, sprintf('Invalid count: %d', $count), 'count');
        array_splice($this->innerArray, $index, $count);

    }

    /**
     * @param (callable(TValue, mixed, mixed): bool) $fn
     * @return int
     */
    #[\Override]
    public function removeAll(callable $fn): int
    {
        $tmpArr = [];
        $removed = 0;
        for ($i = 0; $i < $this->count(); $i++) {
            if ($fn($this->innerArray[$i], $i, $this)) {
                $removed++;
            } else {
                $tmpArr[] = $this->innerArray[$i];
            }
        }
        if ($removed > 0) {
            $this->innerArray = $tmpArr;
        }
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

    #region Serializable

    /**
     * String representation of object.
     * @link https://php.net/manual/en/serializable.serialize.php
     * @return string|null The string representation of the object or null
     * @throws Exception Returning other type than string or null
     */
    #[\Override]
    public function serialize()
    {
        return serialize($this->__serialize());
    }

    /**
     * Constructs the object.
     * @link https://php.net/manual/en/serializable.unserialize.php
     * @param string $data The string representation of the object.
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
            "d" => $this->innerArray
        ];
    }

    /**
     * Restores the object state from the given data array.
     * @param array<string, mixed> $data
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __unserialize(array $data): void
    {
        $this->innerArray = $data["d"];
    }

    #endregion Serializable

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