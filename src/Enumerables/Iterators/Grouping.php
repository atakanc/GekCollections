<?php

namespace Gek\Collections\Enumerables\Iterators;

use ArrayAccess;
use Countable;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\GroupingInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Exceptions\NotSupportedException;
use Iterator;

/**
 * @internal
 * @template TKey
 * @template TValue
 * @implements GroupingInterface<TKey, TValue>
 * @implements AsEnumerableInterface<TValue>
 * @implements Iterator<int, TValue>
 * @implements ArrayAccess<int, TValue>
 */
class Grouping implements GroupingInterface, AsEnumerableInterface, Countable, Iterator, ArrayAccess
{
    protected const InternalAccessPerms = [Lookup::class,GroupedIterator::class];

    #region fields

    protected mixed $key = null;
    protected int $hashCode = 0;

    /** @var list<TValue> */
    protected array $elements  = [];
    /** @var Grouping<TKey, TValue>|null */
    protected ?Grouping $hashNext = null;

    /** @var Grouping<TKey, TValue>|null */
    protected ?Grouping $next = null;

    protected int $index = 0;

    #endregion fields

    #region methods

    public function add(mixed $element):void{
        $this->elements[] = $element;
    }

    /** @return Grouping<TKey, TValue>|null */
    public function getNext(): ?Grouping { return $this->next; }
    /** @param Grouping<TKey, TValue>|null $next */
    public function setNext(?Grouping $next): void { $this->next = $next; }
    public function getHashCode(): int { return $this->hashCode; }
    public function setHashCode(int $hashCode): void { $this->hashCode = $hashCode; }
    /** @return Grouping<TKey, TValue>|null */
    public function getHashNext(): ?Grouping { return $this->hashNext; }
    /** @param Grouping<TKey, TValue>|null $hashNext */
    public function setHashNext(?Grouping $hashNext): void { $this->hashNext = $hashNext; }
    public function setKey(mixed $key): void { $this->key = $key; }

    #endregion methods

    #region GroupingInterface
    #[\Override]
    public function getKey(): mixed
    {
        return $this->key;
    }

    #endregion GroupingInterface

    #region AsEnumerableInterface

    /**
     * @return \Gek\Collections\Enumerables\Contracts\EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        // Madde 2.3 (Enumerable STATELESS): zincir karsilastirici TASIMAZ.
        // Ozel esitlik/siralama gereken operasyon bunu per-call parametre ile alir;
        // koleksiyonun kendi karsilastiricisi gerekiyorsa acikca gecirilir:
        //   $set->asEnumerable()->distinct($set->getComparer())
        return new Enumerable($this);
    }

    #endregion AsEnumerableInterface

    #region Iterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return mixed Can return any type.
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->elements[$this->index];
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->index++;
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return int|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->index;
    }

    /**
     * Checks if current position is valid
     * @link https://php.net/manual/en/iterator.valid.php
     * @return bool The return value will be casted to boolean and then evaluated.
     * Returns true on success or false on failure.
     */
    #[\Override]
    public function valid(): bool
    {
        return $this->index < count($this->elements);
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->index = 0;
    }

    #endregion Iterator

    #region overrides

    /**
     * is utilized for reading data from inaccessible members.
     *
     * @param string $name
     * @return mixed
     * @link https://php.net/manual/en/language.oop5.overloading.php#language.oop5.overloading.members
     */
    public function __get(string $name)
    {
        $trace = debug_backtrace();
        if(isset($trace[1]['class']) && in_array($trace[1]['class'], self::InternalAccessPerms)) {
            return $this->$name;
        }
        trigger_error('Cannot access protected property ' . __CLASS__ . '::$' . $name, E_USER_ERROR);

    }

    /**
     * run when writing data to inaccessible members.
     *
     * @param string $name
     * @param mixed $value
     * @return void
     * @link https://php.net/manual/en/language.oop5.overloading.php#language.oop5.overloading.members
     */
    public function __set(string $name, $value): void
    {
        $trace = debug_backtrace();
        if(isset($trace[1]['class']) && in_array($trace[1]['class'], self::InternalAccessPerms)) {
            $this->$name = $value;
            return;
        }
        trigger_error('Cannot access protected property ' . __CLASS__ . '::$' . $name, E_USER_ERROR);

    }

    /**
     * is triggered when invoking inaccessible methods in an object context.
     *
     * @param string $name
     * @param list<mixed> $arguments
     * @return mixed
     * @link https://php.net/manual/en/language.oop5.overloading.php#language.oop5.overloading.methods
     */
    public function __call(string $name, array $arguments)
    {
        $trace = debug_backtrace();
        if(isset($trace[1]['class']) && in_array($trace[1]['class'], self::InternalAccessPerms)) {
            return $this->$name(...$arguments);

        }
        trigger_error('Cannot access protected method ' . __CLASS__ . '::$' . $name, E_USER_ERROR);
    }

    /**
     * Belirtilen dizideki kaç öğenin bir koşulu karşıladığını gösteren bir sayı döndürür.
     *
     * @param callable|null $fn Her öğeyi bir koşul için test etme işlevi.
     * @return int Testi geçen öğe sayısı
     */
    #[\Override]
    public function count(?callable $fn = null): int
    {
        if($fn === null){
            return count($this->elements);
        }
        return $this->asEnumerable()->count($fn);
    }

    /**
     * Bir dizinin herhangi bir öğesinin bir koşulu karşılayıp karşılamadığını belirler.
     *
     * @param callable|null $fn Her öğeyi bir koşul için test etme işlevi.
     * @return bool true kaynak dizi boş değilse ve öğelerinden en az biri belirtilen yüklemde testi geçerse; Aksi takdirde, false.
     */
    public function any(?callable $fn = null): bool
    {
        if($fn === null){
            return !empty($this->elements);
        }
        return $this->asEnumerable()->any($fn);
    }




    /**
     * Belirli bir koşulu karşılayan bir dizideki ilk öğeyi döndürür. Koşul verilmezse ilk öğeyi döndürür.
     *
     * @param callable|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return mixed|KeyValuePair Belirtilen koşul işlevindeki testi geçen dizideki ilk öğe.
     * @throws InvalidOperationException Hiçbir öğe koşulu karşılamıyorsa ya da  dizi boşsa
     */
    public function first(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if($whereFn === null && !empty($this->elements)){
            if(!$includeKey){
                return $this->elements[0];
            }
            return new KeyValuePair(0,$this->elements[0]);
        }
        return $this->asEnumerable()->first($whereFn,$includeKey);
    }

    /**
     *  Koşul verilmişse dizinin bir koşulu karşılayan ilk öğesini, verilmemişse dizinin ilk öğesini veya böyle bir öğe bulunmazsa belirtilen bir varsayılan değeri döndürür.
     *
     * @template TDefault Bulunamayan öğenin yerine döndürülecek varsayılan değerin türü.
     * @param TDefault $defaultValue Dizi boşsa döndürülecek varsayılan değer.
     * @param callable|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @param mixed|null $defaultKey Dizi boşsa döndürülecek varsayılan değerin anahtarı.
     * @return ($includeKey is true ? \Gek\Collections\Utils\KeyValuePair<array-key, TValue|TDefault> : TValue|TDefault)
     */
    public function firstOrDefault(mixed $defaultValue, ?callable $whereFn = null, bool $includeKey = false, mixed $defaultKey = null): mixed
    {
        if($whereFn === null){
            if(!empty($this->elements)){
                if(!$includeKey){
                    return $this->elements[0];
                }
                return new KeyValuePair(0,$this->elements[0]);
            }else{
                if(!$includeKey){
                    return $defaultValue;
                }
                return new KeyValuePair($defaultKey,$defaultValue);
            }

        }
        return $this->asEnumerable()->firstOrDefault($defaultValue,$whereFn,$includeKey,$defaultKey);
    }

    /**
     *  Koşul verilmişse dizinin bir koşulu karşılayan ilk öğesini, verilmemişse dizinin ilk öğesini veya böyle bir öğe bulunmazsa NULL döndürür.
     *
     * @param callable|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return mixed|KeyValuePair kaynak boşsa veya hiçbir öğe koşul tarafından belirtilen testi geçemezse NULL; aksi takdirde, koşul tarafından belirtilen testi geçen dizideki ilk öğe.
     */
    public function firstOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if($whereFn === null){
            if(!empty($this->elements)){
                if(!$includeKey){
                    return $this->elements[0];
                }
                return new KeyValuePair(0,$this->elements[0]);
            }else{
                return null;
            }
        }
        return $this->asEnumerable()->firstOrNull($whereFn,$includeKey);
    }

    /**
     * Belirli bir koşulu karşılayan bir dizinin son öğesini döndürür.
     *
     * @param callable|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return mixed|KeyValuePair Belirtilen yüklem işlevindeki testi geçen dizideki son öğe.
     * @throws InvalidOperationException Hiçbir öğe koşulu karşılamadıüında ya da Kaynak dizisi boşsa.
     */
    public function last(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if($whereFn === null && !empty($this->elements)){
            $lIndex = count($this->elements) - 1;
            return $includeKey ? new KeyValuePair($lIndex,$this->elements[$lIndex]) : $this->elements[$lIndex];
        }
        return $this->asEnumerable()->last($whereFn,$includeKey);
    }

    /**
     * Bir koşulu karşılayan bir dizinin son öğesini veya böyle bir öğe bulunmazsa belirtilen bir varsayılan değeri döndürür.
     *
     * @template TDefault Bulunamayan öğenin yerine döndürülecek varsayılan değerin türü.
     * @param TDefault $defaultValue Dizi boşsa döndürülecek varsayılan değer.
     * @param callable|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @param mixed|null $defaultKey Dizi boşsa döndürülecek varsayılan değer,m anahtarı.
     * @return ($includeKey is true ? \Gek\Collections\Utils\KeyValuePair<array-key, TValue|TDefault> : TValue|TDefault)
     */
    public function lastOrDefault(mixed $defaultValue, ?callable $whereFn = null, bool $includeKey = false, mixed $defaultKey = null): mixed
    {

        if($whereFn === null){
            if(!empty($this->elements)){
                $lIndex = count($this->elements) - 1;
                return $includeKey ? new KeyValuePair($lIndex,$this->elements[$lIndex]) : $this->elements[$lIndex];
            }else{
                return $includeKey ? new KeyValuePair($defaultKey,$defaultValue) : $defaultValue;
            }
        }
        return $this->asEnumerable()->lastOrDefault($defaultValue,$whereFn,$includeKey,$defaultKey);
    }

    /**
     * Bir koşulu karşılayan bir dizinin son öğesini veya böyle bir öğe bulunmazsa null döndürür.
     *
     * @param callable|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return mixed|\Gek\Collections\Utils\KeyValuePair|null dizi boşsa veya hiçbir öğe koşul işlevinde testi geçemezse null ; aksi takdirde, yüklem işlevinde testi geçen son öğe.
     */
    public function lastOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if($whereFn === null){
            if(!empty($this->elements)){
                $lIndex = count($this->elements) - 1;
                return $includeKey ? new KeyValuePair($lIndex,$this->elements[$lIndex]) : $this->elements[$lIndex];
            }else{
                return null;
            }
        }
        return $this->asEnumerable()->lastOrNull($whereFn,$includeKey);
    }

    /**
     * Numaralandırmayı zorlamadan bir dizideki öğelerin sayısını belirlemeye çalışır.
     *
     * @param int $count Bu yöntem geri döndüğünde, kaynaktaki öğelerin sayısını veya numaralandırma olmadan sayı belirlenemezse 0'ı içerir.
     * @return bool true kaynak sayısı numaralandırma olmadan belirlenebiliyorsa; Aksi takdirde, false.
     */
    public function tryGetNonEnumeratedCount(int &$count): bool
    {
        $count = count($this->elements);
        return true;
    }



    #endregion overrides

    #region ArrayAccess


    /**
     * Whether a offset exists
     * @link https://php.net/manual/en/arrayaccess.offsetexists.php
     * @param mixed $offset <p>
     * An offset to check for.
     * </p>
     * @return bool true on success or false on failure.
     * </p>
     * <p>
     * The return value will be casted to boolean if non-boolean was returned.
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return $offset < count($this->elements) && $offset >= 0;
    }

    /**
     * Offset to retrieve
     * @link https://php.net/manual/en/arrayaccess.offsetget.php
     * @param mixed $offset <p>
     * The offset to retrieve.
     * </p>
     * @return mixed Can return all value types.
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        if($offset < 0 || $offset >= count($this->elements)){
            throw new ArgumentOutOfRangeException('Offset was out of range.', argumentName: 'offset');
        }
        return $this->elements[$offset];
    }

    /**
     * Offset to set
     * @link https://php.net/manual/en/arrayaccess.offsetset.php
     * @param int $offset <p>
     * The offset to assign the value to.
     * </p>
     * @param mixed $value <p>
     * The value to set.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new NotSupportedException('This collection does not support modification.');
    }

    /**
     * Offset to unset
     * @link https://php.net/manual/en/arrayaccess.offsetunset.php
     * @param int $offset <p>
     * The offset to unset.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        throw new NotSupportedException('This collection does not support removing elements.');
    }

    #endregion ArrayAccess

}