<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\CollectionTrait;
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
 * @template TValue of object
 *
  * @extends SplObjectStorage<TValue, mixed>
 * @implements SetInterface<TValue>
 */
class ObjectStorageSet extends SplObjectStorage implements SetInterface
{
    use CollectionTrait;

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
        if($this->contains($equalValue)){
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
    public function count($mode = COUNT_NORMAL): int
    {
        return parent::count($mode);
    }


    /**
     * @return Enumerable<TValue>
     */
    public function asEnumerable(): Enumerable
    {
        return new Enumerable($this);
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (CollectionInterface::toArray).
     *
     * Kume semantigi geregi anahtarlar dusurulur: SplObjectStorage'un
     * anahtari SPL'in kendi bilgi sayacidir ve array icinde anlam tasimaz.
     *
     * @return list<TValue>
     */
    public function toArray(): array
    {
        return iterator_to_array($this, false);
    }

    /**
     * @return void
     */
    public function clear(): void
    {
        $this->removeAll($this);
    }



    /**
     * @param mixed $item
     * @return bool
     */
    public function addSet(mixed $item): bool
    {
        if (!is_object($item) || $this->contains($item)){
           return false;
        }
        $this->attach($item);
        return true;
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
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
            if(!$os->contains($obj)){
                $this->detach($obj);
            }
        }
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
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
            if(!$os->contains($item)){
                return false;
            }
        }
        return true;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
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
            if(!$this->containsItem($item)){
                return false;
            }
        }
        return true;

    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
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
            if(!$os->contains($item)){
                return false;
            }
        }
        return true;

    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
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
            if(!$this->containsItem($item)){
                return false;
            }
        }
        return true;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    public function overlaps(iterable $other): bool
    {
        if ($this->count() == 0) {
            return false;
        }

        foreach ($other as $item) {
            if ($this->containsItem($item)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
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
                $oStorage->attach($item);
            }
        }else{
            $oStorage = $other;
        }

        return $this->count() == $oStorage->count() &&
            $this->asEnumerable()->all(fn($o) => $oStorage->contains($o));
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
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
                $this->attach($item);
            }
        }

    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    public function unionWith(iterable $other): void
    {
        if($other instanceof SplObjectStorage){
            $this->addAll($other);
            return;
        }
        foreach ($other as $item){
            $this->attach($item);
        }
    }

    /**
     * CollectionInterface::add(mixed) sozlesmesi. Nesne kumesi oldugu icin
     * non-object deger sessizce yok sayilir (SplObjectStorage zaten yalnizca
     * object kabul eder; eski imza `object` daralmasiydi, arayuz genisletti).
     */
    public function add(mixed $item): void
    {
        if (is_object($item)) {
            $this->attach($item);
        }
    }

    /**
     * @param iterable<TValue> $items
     */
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
    public function contains(mixed $item): bool
    {
        if (!is_object($item)) {
            return false;
        }
        return parent::contains($item);
    }

    public function remove(mixed $item): bool
    {
        if (!is_object($item) || !$this->containsItem($item)){
            return false;
        }
        $this->detach($item);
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
            $res->attach($itm);
        }
        return $res;
    }

    #endregion utlis

}