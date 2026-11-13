<?php

namespace Gek\Collections\Enumerables\Iterators;

use ArrayAccess;
use Countable;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\GroupingInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Exceptions\NotSupportedException;
use IteratorAggregate;
use Traversable;

/**
 * `groupBy` sonucunda tek bir grup. (F.27-G5a goc: final + ArrayAccess
 * tip sikilastirmasi; zengin API — count(fn)/any/first/last/OrNull ailesi/
 * tryGetNonEnumeratedCount — KORUNDU, kopyanin dar modeline inilmedi.)
 *
 * Kurulumdan sonra salt-okunurdur (Lookup yalnizca kurulus sirasinda add
 * eder); bu yuzden snapshot/canli-iterasyon tartismasi burada anlamsizdir.
 *
 * @template TKey
 * @template TValue
 * @implements GroupingInterface<TKey, TValue>
 * @implements AsEnumerableInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 * @implements ArrayAccess<int, TValue>
 */
final class Grouping implements GroupingInterface, AsEnumerableInterface, Countable, IteratorAggregate, ArrayAccess
{
    #region fields

    protected mixed $key = null;
    protected int $hashCode = 0;

    /** @var list<TValue> */
    protected array $elements  = [];
    /** @var Grouping<TKey, TValue>|null */
    protected ?Grouping $hashNext = null;

    /** @var Grouping<TKey, TValue>|null */
    protected ?Grouping $next = null;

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

    #region IteratorAggregate

    /**
     * Grubun ogelerini erisim sirasiyla, ANAHTARSIZ uretir (PHP 0,1,2...).
     *
     * Madde 4.12: generator govde koleksiyonun icinde yasir; her tuketim
     * taze uretec (Iterator yerine IteratorAggregate — madde 4.1). Grup
     * anahtari akista TASINMAZ; lazimsa getKey(). Bu, Lookup'un
     * getIterator kalibiyla bilincli olarak aynidir.
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        yield from $this->elements;
    }

    #endregion IteratorAggregate

    #region overrides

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
     * Belirli bir koşulu karşılayan bir dizinin ilk öğeyi döndürür. Koşul verilmezse ilk öğeyi döndürür.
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
     * @return mixed|\Gek\Collections\Utils\KeyValuePair|null dizi boşsa veya hiçbir öğe koşul işlevinde testi geçemezse null ; aksi takdirde, yüklem işlevindeki testi geçen son öğe.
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
     * Verilen indis grupta var mi?
     *
     * F.27-G5a tip sikilastirmasi (kopya kalibi): yalnizca INT ve
     * [0, count) gecerlidir. Tip kontrolu ZORUNLU: PHP'de `null < 2` true
     * oldugundan, guard olmadan isset($g[null]) YANLISH true donerdi
     * (ESKI probe E5/E6/E7: null/'0'/0.5 offsetleri true uretiyordu).
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return is_int($offset) && $offset < count($this->elements) && $offset >= 0;
    }

    /**
     * Indisten deger okur.
     *
     * F.27-G5a tip sikilastirmasi: int olmayan her offset de aralik
     * disidir (ESKI'de '0' loose karsilastirmadan gecip elements['0']a
     * ulasiyordu; artik AttributeError yerine tutarli sekilde
     * ArgumentOutOfRangeException).
     *
     * @param mixed $offset int indis
     * @return mixed
     *
     * @throws ArgumentOutOfRangeException int olmayan ya da [0, count)
     *         araligi disindaki her offset icin.
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        if(!is_int($offset) || $offset < 0 || $offset >= count($this->elements)){
            throw new ArgumentOutOfRangeException('Offset was out of range.', argumentName: 'offset');
        }
        return $this->elements[$offset];
    }

    /**
     * Offset to set
     * @link https://php.net/manual/en/arrayaccess.offsetset.php
     * @param int $offset
     * The offset to assign the value.
     * @param mixed $value
     * The value to set.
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
     * @param int $offset
     * The offset to unset.
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        throw new NotSupportedException('This collection does not support removing elements.');
    }

    #endregion ArrayAccess

}
