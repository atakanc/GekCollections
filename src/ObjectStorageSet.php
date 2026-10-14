<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use SplObjectStorage;


/**
 * SplObjectStorage tabanli nesne kumesi.
 *
 * ESKI halde `BaseSetInterface` implement ediyordu; `BaseSetInterface`
 * ise `BaseCollectionInterface`'ten (yani @method PHPDoc'lari ile
 * isaretlenen, tip kontrolsuz bir soyutlamadan) turerdi. Bu yuzden
 * `add/contains/remove` gibi koleksiyon metotlari arayuz sozlesmesi
 * olarak dayatilmiyordu. Artik `SetInterface` (ve dolayisiyla
 * `CollectionInterface`) implements edildigi icin bu metotlar tip
 * guvenceli imzalara tasinir; eski `object` daraltmalari collection
 * kontratina uygun sekilde `mixed`'e genisletildi.
 *
 * NOT: `TValue` daima `object` alt kumesidir (SplObjectStorage yalnizca
 * object kabul eder); bu yuzden generic `TValue of object` olarak sinirli.
 *
 * F.18 BILINCLI ISTISNA (madde 6): Bu sinif `EqualityComparerInterface`
 * TASIMAZ ve ctor'una almaz. `SplObjectStorage`'un KIMLIK (identity)
 * semantigi sinifin varlik sebebidir — "esit" iki kopya degil, ayni nesnenin
 * TEKi tutulur. `EquatableInterface` delegasyonu bu semantigi bozardi.
 * Esitlik-bazli (value) kume istiyorsaniz `HashSet` kullanin: F.18 ile
 * `DefaultEqualityComparer` artik `EquatableInterface`'e saygilidir.
 * `asEnumerable()` per-call comparer kabul etmeye devam eder (arayuz
 * sozlesmesi); ctor'da comparer YOKTUR.
 *
 * @template TValue of object
 *
  * @extends SplObjectStorage<TValue, mixed>
 * @implements SetInterface<TValue>
 */
class ObjectStorageSet extends SplObjectStorage implements SetInterface
{

    #region ctor

    /**
     * @param iterable<TValue>|null $collection
     */
    public function __construct(iterable|null $collection = null)
    {
        if($collection !== null){
            $this->addRange($collection);
        }
    }

    #endregion ctor

    #region methods



    /**
     * @param TValue $equalValue
     * @param TValue|null $actualValue
     */
    public function tryGetValue(object $equalValue, mixed &$actualValue): bool
    {
        if($this->offsetExists($equalValue)){
            $actualValue = $equalValue;
            return true;
        }
        $actualValue = null;
        return false;

    }


    #endregion methods

    #region BaseSetInterface

    /**
     * @noinspection PhpParameterNameChangedDuringInheritanceInspection
     * @param int $mode
     */
    #[\Override]
    public function count($mode = COUNT_NORMAL): int
    {
        return parent::count($mode);
    }


    /**
     * @return Enumerable<TValue>
     */
    #[\Override]
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): Enumerable
    {
        return new Enumerable($this, $equalityComparer, $comparer);
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (CollectionInterface::toArray).
     *
     * Kume semantigi geregi anahtarlar dusurulur: SplObjectStorage'un
     * anahtari SPL'in kendi bilgi sayacidir ve array icinde anlam tasimaz.
     *
     * @return list<TValue>
     */
    #[\Override]
    public function toArray(): array
    {
        return iterator_to_array($this, false);
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        $this->removeAll($this);
    }



    /**
     * @param mixed $item
     * @return bool
     */
    #[\Override]
    public function addSet(mixed $item): bool
    {
        if (!is_object($item) || $this->offsetExists($item)){
           return false;
        }
        $this->offsetSet($item);
        return true;
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function exceptWith(iterable $other): void
    {
        if($this->count() == 0){
            return;
        }
        if($this == $other){
            $this->clear();
            return;
        }

        $oS = $this->iterableToSplObjectStorage($other);
        // Eski halde removeAllExcept kullaniliyordu (kesisim davranisi).
        // exceptWith: other'da olanlari cikar (fark).
        $this->removeAll($oS);


    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function intersectWith(iterable $other): void
    {
        if ($this->count() == 0) {
            return;
        }
        if (is_array($other) && count($other) == 0) {
            $this->clear();
            return;
        }
        if ($other instanceof \Countable && $other->count() == 0) {
            $this->clear();
            return;
        }
        $os = $this->iterableToSplObjectStorage($other);
        foreach ($this as $obj){
            if(!$os->offsetExists($obj)){
                $this->offsetUnset($obj);
            }
        }
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function isProperSubsetOf(iterable $other): bool
    {
        if ($this->count() == 0) {
            if (is_array($other)) {
                return count($other) > 0;
            }
            if ($other instanceof \Countable) {
                return $other->count() > 0;
            }
            foreach ($other as $i) {
                return true;
            }
            return false;
        }
        $os = $this->iterableToSplObjectStorage($other);
        if($this->count() >= $os->count()){
            return false;
        }
        foreach ($this as $item){
            if(!$os->offsetExists($item)){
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
    public function isProperSupersetOf(iterable $other): bool
    {
        if ($this->count() == 0) {
            return false;
        }
        $os = $this->iterableToSplObjectStorage($other);
        if($os->count() >= $this->count()){
            return false;
        }
        foreach ($os as $item){
            if(!$this->contains($item)){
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
    public function isSubsetOf(iterable $other): bool
    {
        if ($this->count() == 0) {
            return true;
        }
        $os = $this->iterableToSplObjectStorage($other);
        if($this->count() > $os->count()){
            return false;
        }

        foreach ($this as $item){
            if(!$os->offsetExists($item)){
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
    public function isSupersetOf(iterable $other): bool
    {
        if (is_array($other) && count($other) == 0) {
            return true;
        }
        if ($other instanceof \Countable && $other->count() == 0) {
            return true;
        }
        $os = $this->iterableToSplObjectStorage($other);
        if($os->count() > $this->count()){
            return false;
        }

        foreach ($os as $item){
            if(!$this->contains($item)){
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
        if ($this->count() == 0) {
            return false;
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
        if($this->count() == 0){
            if(is_array($other) && count($other) > 0){
                return false;
            }
            if($other instanceof \Countable && $other->count() > 0){
                return false;
            }
        }

        if(!($other instanceof SplObjectStorage)){
            /** @var SplObjectStorage<TValue, mixed> $oStorage */
            $oStorage = new SplObjectStorage();
            foreach ($other as $item){
                $oStorage->offsetSet($item);
            }
        }else{
            $oStorage = $other;
        }

        return $this->count() == $oStorage->count() &&
            $this->asEnumerable()->all(fn($o) => $oStorage->offsetExists($o));
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function symmetricExceptWith(iterable $other): void
    {
        if ($this->count() == 0) {
            $this->unionWith($other);
            return;
        }
        if ($other == $this) {
            $this->clear();
            return;
        }

        foreach ($other as $item) {
            if (!$this->remove($item)) {
                $this->offsetSet($item);
            }
        }

    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function unionWith(iterable $other): void
    {
        if($other instanceof SplObjectStorage){
            $this->addAll($other);
            return;
        }
        foreach ($other as $item){
            $this->offsetSet($item);
        }
    }

    /**
     * CollectionInterface::add(mixed) sozlesmesi. Nesne kumesi oldugu icin
     * non-object deger sessizce yok sayilir (SplObjectStorage zaten yalnizca
     * object kabul eder; eski imza `object` daralmasiydi, arayuz genisletti).
     */
    #[\Override]
    public function add(mixed $item): void
    {
        if (is_object($item)) {
            $this->offsetSet($item);
        }
    }

    /**
     * @param iterable<TValue> $items
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $item){
            $this->add($item);
        }
    }

    /**
     * SplObjectStorage::contains(object) dar imzasini CollectionInterface'in
     * mixed sozlesmesine uyacak sekilde genisletir. Non-object daima false.
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        if (!is_object($item)) {
            return false;
        }
        return parent::offsetExists($item);
    }

    #[\Override]
    public function remove(mixed $item): bool
    {
        if (!is_object($item) || !$this->contains($item)){
            return false;
        }
        $this->offsetUnset($item);
        return true;
    }

    #endregion SetInterface

    #region utlis

    /**
     * @param iterable<TValue> $items
     * @return SplObjectStorage<TValue, mixed>
     */
    protected function iterableToSplObjectStorage(iterable $items):SplObjectStorage{
        if($items instanceof SplObjectStorage){
            return $items;
        }
            /** @var SplObjectStorage<TValue, mixed> $res */
            $res = new SplObjectStorage();
        foreach ($items as $itm){
            $res->offsetSet($itm);
        }
        return $res;
    }

    #endregion utlis

}
