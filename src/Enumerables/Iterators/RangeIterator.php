<?php

namespace Gek\Collections\Enumerables\Iterators;

use ArrayAccess;
use Countable;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Iterators\ReversedCopyInterface;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\NotSupportedException;
use Iterator;

/**
 * @implements Iterator<int, int>
 * @implements ArrayAccess<int, int>
 * @implements AsEnumerableInterface<int>
 */
class RangeIterator implements Countable, ArrayAccess, Iterator, AsEnumerableInterface, ReversedCopyInterface
{
    #region fields

    protected int $start;

    protected int $count;

    protected int $index;



    #endregion fields

    #region ctor

    /**
     * @param int $start
     * @param int $count
     */
    public function __construct(int $start, int $count)
    {
        $this->start = $start;
        $this->count = $count;
    }

    #endregion ctor

    #region Countable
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
            return $this->count;
        }
        return $this->asEnumerable()->count($fn);
    }



    #endregion Countable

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
        return $offset >= 0 && $offset < $this->count;
    }

    /**
     * Offset to retrieve
     * @link https://php.net/manual/en/arrayaccess.offsetget.php
     * @param int $offset <p>
     * The offset to retrieve.
     * </p>
     * @return int Can return all value types.
     */
    #[\Override]
    public function offsetGet(mixed $offset): int
    {
        if($offset < 0 || $offset >= $this->count){
            throw new ArgumentOutOfRangeException('Offset was out of range.', argumentName: 'offset');
        }
        return $this->start + $offset;
    }

    /**
     * Offset to set
     * @link https://php.net/manual/en/arrayaccess.offsetset.php
     * @param int $offset <p>
     * The offset to assign the value to.
     * </p>
     * @param int $value <p>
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

    #region Iterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return int Can return any type.
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->offsetGet($this->index);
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
        return $this->index < $this->count;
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

    #region AsEnumerableInterface

    /**
     * @return EnumerableInterface<int>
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

    #region overrides

    /**
     * Giriş dizisinin her öğesinde belirtilmişse bir dönüştürme işlevi çağırılarak elde edilen bir sayı değerleri dizisinin ortalamasını hesaplar .
     *
     * @param callable|null $fn Her öğeye uygulanacak bir dönüştürme işlevi.
     * @return float Değer dizisinin ortalaması.
     */
    public function average(?callable $fn = null): float
    {
        if($fn === null){
            return $this->sum() / $this->count;
        }
        return $this->asEnumerable()->average($fn);


    }

    /**
     * Belirtilen bir EqualityComparer kullanarak bir dizinin belirtilen bir öğe içerip içermediğini belirler .
     *
     * @param mixed $value bulunacak değer.
     * @param EqualityComparerInterface|null $comparer Değerleri karşılaştırmak için bir eşitlik karşılaştırıcısı.
     * @return bool truekaynak dizi, belirtilen değere sahip bir öğe içeriyorsa; Aksi takdirde, false.
     */
    public function containsItem(mixed $value, ?EqualityComparerInterface $comparer = null): bool
    {
        if($comparer === null && is_int($value)){

            return $this->start <= $value && $value < ($this->start + $this->count);
        }
        return $this->asEnumerable()->containsItem($value,$comparer);
    }



    /**
     *  Koşul verilmişse dizinin bir koşulu karşılayan ilk öğesini, verilmemişse dizinin ilk öğesini veya böyle bir öğe bulunmazsa NULL döndürür.
     *
     * @param callable|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return mixed|\Gek\Collections\Utils\KeyValuePair kaynak boşsa veya hiçbir öğe koşul tarafından belirtilen testi geçemezse NULL; aksi takdirde, koşul tarafından belirtilen testi geçen dizideki ilk öğe.
     */
    public function firstOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if($whereFn === null){
            if(!$this->offsetExists(0)){
                return null;
            }
            return $includeKey ? new KeyValuePair(0,$this->start) : $this->start;
        }
        return $this->asEnumerable()->firstOrNull($whereFn,$includeKey);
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
            if(!$this->offsetExists($this->count - 1)){
                return null;
            }
            return $includeKey ? new KeyValuePair($this->count - 1, $this->offsetGet($this->count - 1)) : $this->offsetGet($this->count - 1);
        }
        return $this->asEnumerable()->lastOrNull($whereFn,$includeKey);
    }

    /**
     * Genel bir dizinin her öğesinde bir dönüştürme işlevini çağırır ve elde edilen maksimum değeri döndürür.
     *
     * @param callable|null $selectorFn Her öğeye uygulanacak bir dönüştürme işlevi.
     * @param ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için Comparer
     * @return int|float Dizideki maksimum değer.
     */
    public function max(?callable $selectorFn = null, callable|ComparerInterface|null $comparer = null): int|float
    {
        if($selectorFn === null && $comparer === null){
            if($this->count <= 0){
                return 0;
            }
            return $this->start + $this->count - 1;
        }
        return $this->asEnumerable()->max($selectorFn,$comparer);
    }

    /**
     * Genel bir dizinin her öğesinde bir dönüştürme işlevini çağırır ve elde edilen minumum değeri döndürür.
     *
     * @param callable|null $selectorFn Her öğeye uygulanacak bir dönüştürme işlevi.
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için Comparer
     * @return int|float Dizideki minimum değer.
     */
    public function min(?callable $selectorFn = null, callable|ComparerInterface|null $comparer = null): int|float
    {
        if($selectorFn === null && $comparer === null){
            if($this->count <= 0){
                return 0;
            }
            return $this->start;
        }
        return $this->asEnumerable()->min($selectorFn,$comparer);
    }

    /**
     * Giriş dizisinin her bir öğesinde bir dönüştürme işlevi çağrılarak elde edilen  değerleri dizisinin toplamını hesaplar .
     *
     * @param callable|null $selectorFn Her öğeye uygulanacak bir dönüştürme işlevi.
     * @return int|float Toplam sonucu
     */
    public function sum(?callable $selectorFn = null): int|float
    {
        if($selectorFn === null){
            $end = ($this->start + $this->count) - 1;
            return (($end + $this->start) / 2) * $this->count;
        }
        return $this->asEnumerable()->sum($selectorFn);
    }


    #endregion overrides

    #region ReversedCopyInterface

    protected function createReversed():Iterator{
        if($this->count === 0){
            return new \EmptyIterator();
        }
        for ($i = $this->count - 1 ; $i >= 0; $i--){
            yield $i => $this->offsetGet($i);
        }
    }

    #[\Override]
    public function reversedCopy(): Iterator
    {
        return $this->createReversed();
    }

    #endregion ReversedCopyInterface


}