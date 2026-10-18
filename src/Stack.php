<?php

namespace Gek\Collections;

use Exception;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Iterators\StackIterator;
use Gek\Collections\Exceptions\InvalidOperationException;
use Iterator;
use IteratorAggregate;
use JsonSerializable;
use Serializable;
use Traversable;

/**
 * LIFO yigin (dizi tabanli).
 *
 * SIRA SEMANTIGI (madde 4.2 ilkesi): bu sinifin TEK disa aktarim sirasi
 * LIFO'dur (tepe once). `foreach`, `asEnumerable()`, `toArray()` ve
 * `jsonSerialize()` dordunun hepsi ayni sirayi uretir — pop sirasi.
 * Depolama sirasi (push sirasi) disa sizmaz; ctor ile push zinciri ise
 * birebir esdegerdir (NET paritesi, madde 9.13).
 *
 * @template TValue
 *
 * @implements CollectionInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class Stack implements CollectionInterface, IteratorAggregate, Serializable, JsonSerializable
{

    #region fields
    /** @var list<TValue> */
    protected array $_array;

    /**
     * F.18 madde 2: koleksiyonun kendi esitlik karsilastirmasi. S-4 paritesi:
     * `Default()` buraya YAZILMAZ — null kalir, kullanim aninda cozulur.
     */
    protected ?EqualityComparerInterface $_comparer = null;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null          $collection
     * @param EqualityComparerInterface|null $comparer F.18 madde 2 (Q-1):
     *                                                   `contains`/`remove` ve
     *                                                   `asEnumerable` icin
     *                                                   karsilastirma; null ise
     *                                                   `EqualityComparer::Default()`.
     *                                                   Closure YASAK (D-C).
     */
    public function __construct(?iterable $collection = null, ?EqualityComparerInterface $comparer = null)
    {   
        $this->_comparer = $comparer;
        if ($collection !== null) {
            $this->_array = is_array($collection) ? array_values($collection) : iterator_to_array($collection, false);
        } else {
            $this->_array = [];
        }
    }

    #endregion ctor

    #region methods

    /**
     * @return TValue
     * @throws InvalidOperationException the stack is empty
     */
    public function peek(): mixed
    {
        if (empty($this->_array)) {
            throw new InvalidOperationException('Cannot peek at an empty stack.');
        }
        $size = count($this->_array) - 1;
        return $this->_array[$size];
    }

    /**
     * @param TValue|null $result
     * @return bool
     */
    public function tryPeek(&$result): bool
    {
        if (empty($this->_array)) {
            $result = null;
            return false;
        }
        $size = count($this->_array) - 1;
        $result = $this->_array[$size];
        return true;
    }

    /**
     * @return TValue
     * @throws InvalidOperationException the stack is empty
     */
    public function pop(): mixed
    {
        if (empty($this->_array)) {
            throw new InvalidOperationException('Cannot pop from an empty stack.');
        }
        return array_pop($this->_array);
    }

    /**
     * @param TValue|null $result
     * @return bool
     */
    public function tryPop(&$result): bool
    {
        if (empty($this->_array)) {
            $result = null;
            return false;
        }
        $result = array_pop($this->_array);
        return true;
    }

    /**
     * @param TValue $item
     * @return void
     */
    public function push(mixed $item): void
    {
        $this->_array[] = $item;
    }

    /**
     * Koleksiyonu PHP native array'e cevirir.
     *
     * SIRA = `pop()` SIRASI (TEPE ONCE). `foreach` / `asEnumerable` ile
     * BIREBIR ayni siradir.
     *
     * ILKE (madde 4.2, 18.10.2026 kullanici karari): bir koleksiyonda
     * `toArray()` ile `foreach` HICBIR ZAMAN farkli sira uretmez. Stack'te
     * erisim sirasi LIFO oldugu ici cikis kapisi da LIFO'dur.
     * .NET paritesi: `Stack<T>.ToArray()` kaynak yorumu — "Copies the Stack to
     * an array, in the same order Pop would return the items".
     *
     * ESKI DAVRANIS (<= F.19-2): depolama/push sirasi (dip once) — iterator ile
     * celisiyordu; 1.0.0 oncesi BC serbestisiyle degistirildi.
     *
     * KALDIRILAN PARAMETRE: eski `bool $preserveKeys` — tek anlami "depolama
     * sirasini anahtarlariyla koru"ydu; bu ilke ile tasiyici degisken olarak
     * Oldu. Stack'in disa suren indeks kavrami yoktur (ListInterface degil).
     *
     * @return list<TValue> tepe-önce (pop sirasi); bos yiginda []
     */
    #[\Override]
    public function toArray(): array
    {
        return array_reverse($this->_array);
    }

    #endregion methods

    #region Internal

    /**
     * @return Iterator
     * @internal
     */
    public function createIterator(): Iterator
    {

        for ($i = count($this->_array) - 1; $i >= 0; $i--) {
            yield $i => $this->_array[$i];
        }
    }

    #endregion Internal

    #region CollectionInterface

    /**
     * Belirtilen dizideki kaç öğenin bir koşulu karşıladığını gösteren bir sayı döndürür.
     *
     * @return int Testi geçen öğe sayısı
     */
    #[\Override]
    public function count(): int
    {
        return count($this->_array);
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        $this->_array = [];
    }

    /**
     * LIFO/FIFO SIRASI GARANTi EDILMEZ: `contains` icerik sorgusudur, yiginin
     * tepesinden/basindan aramaya baslayacagina guvenilmez (F.18 Q-1 karari).
     * Sira duyarli sorgu: `asEnumerable()` zinciri (iterator LIFO siralar).
     *
     * KARSILASTIRMA ONCELIGI (S-1): per-call verilirse O kazanir; verilmezse
     * ctor comparer'i; o da yoksa `EqualityComparer::Default()`.
     *
     * @param TValue                                  $item
     * @param EqualityComparerInterface|callable|null $equalityComparer
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item, EqualityComparerInterface|callable|null $equalityComparer = null): bool
    {
        $equalityComparer ??= $this->_comparer ?? EqualityComparer::Default();
        foreach ($this->_array as $value) {
            if ($equalityComparer($item, $value)) {
                return true;
            }
        }
        return false;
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
     * Koleksiyonun esitlik karsilastirmasi (F.18 konfor; ArrayList/Dictionary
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
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function add(mixed $item): void
    {
        $this->push($item);
    }

    /**
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        array_push($this->_array, ...$items);
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        // F.18 madde 5: ctor comparer'i (contains ile ayni oncelik).
        $eq = $this->getComparer();
        $arr = $this->_array;
        for ($i = 0; $i < count($arr); $i++) {
            if ($eq($item, $arr[$i])) {
                unset($arr[$i]);
                $this->_array = array_values($arr);
                return true;
            }
        }
        return false;


    }

    #endregion CollectionInterface

    #region IteratorAggregate

    /**
     * Retrieve an external iterator
     * @link https://php.net/manual/en/iteratoraggregate.getiterator.php
     * @return Traversable<int, TValue>
     * @throws Exception on failure.
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return new StackIterator($this);
    }

    #endregion IteratorAggregate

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
        return ["d" => $this->_array];
    }

    /**
     * Restores the object state from the given data array.
     * @param array<string, mixed> $data
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __unserialize(array $data): void
    {
        $this->_array = $data["d"];
    }

    #endregion Serializable

    #region JsonSerializable

    /**
     * JSON ciktisi = `toArray()` ile ayni sira: pop sirasi (TEPE ONCE).
     *
     * `toArray()` ile `jsonSerialize()` arasinda sira farki yaratmak, ayni
     * koleksiyonun iki disa aktarim kapisi arasinda celiski demek olurdu;
     * ikisi de erisim sirasini (LIFO) izler.
     *
     * @return list<TValue>
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    #endregion JsonSerializable

}
