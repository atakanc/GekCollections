<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Enumerables\Enumerable;
use IteratorAggregate;
use JsonSerializable;
use SplObjectStorage;
use Traversable;

/**
 * Kimlik (identity) tabanli nesne kumesi — `SplObjectStorage` PRIVATE storage.
 *
 * F.19-1 (DECISIONS 1.7): Sinif artik `SplObjectStorage` MIRAS ALMIYOR;
 * storage private property olarak tasiyor (DECISIONS 1.6 ilkesi: "SPL sinifi
 * miras alinmaz, private storage olarak kullanilabilir"). Mirasla gelen alti
 * arayuzden dordu kural ihlaliydi ve kendiliğinden kalkti:
 *  - `Serializable` (PHP 8.1 deprecated; DECISIONS 3.1 ile zaten kalkiyor)
 *  - `Iterator` (yerine `IteratorAggregate` — DECISIONS 4.1)
 *  - `SeekableIterator` (gereksiz yuzey)
 *  - `ArrayAccess` (identity-set'e indeks erisimi semantik olarak anlamsiz)
 *
 * KAZANC: `count()` artik `CollectionInterface::count(): int` imzasinda
 * (SPL'in `count(int $flags)` modu yok); `serialize()`/`unserialize()`/
 * `attach()`/`detach()`/`setInfo()` gibi SPL API'leri public yuzeyde DEGIL.
 *
 * KAYIP YOK: `contains` hâlâ `SplObjectStorage::offsetExists()` ile O(1) —
 * storage SPL'de kaldigi icin C implementasyonunun hizi korunuyor. Kendi
 * `spl_object_id` anahtarli array'imize gecmek ayni seyi PHP'de yeniden
 * yazmak olurdu (DECISIONS 1.7 uyarisi).
 *
 * PHP 8.5 NOTU: `SplObjectStorage::attach()`/`detach()` 8.5'te DEPRECATED;
 * bu sinif hep `offsetSet()`/`offsetUnset()` kullanir (DECISIONS 1.7'nin
 * "attach/detach mekanizmasi kullanilmaya devam etmeli" ifadesi MEKANIZMA
 * icindir — kimlik tabanli ekle/cikar — metod adi icin degil).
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
 * ITERASYON SIRASI: `SplObjectStorage`'un kendi ekleme sirasi (C bagli
 * liste). Bu sira SOZLESME DEGILDIR — dokumana dayanmayin.
 *
 * @template TValue of object
 *
 * @implements SetInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
final class ObjectStorageSet implements SetInterface, IteratorAggregate, JsonSerializable
{

    #region fields

    /**
     * Kimlik kumesi oldugu icin storage `object` tutar (TValue zaten
     * `object` alt kumesi). PHPStan 2.2 `new SplObjectStorage()` ifadesini
     * `SplObjectStorage<object, mixed>` olarak sabitler ve invariant oldugu
     * icin `@var` ile `TValue`'a daraltmaya izin vermez; bu yuzden `TValue`
     * akisi iterasyon noktalarinda (`toArray`/`getIterator`) `@var` cast ile
     * verilir.
     *
     * @var SplObjectStorage<object, mixed>
     */
    private SplObjectStorage $storage;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null $collection
     */
    public function __construct(iterable|null $collection = null)
    {
        $this->storage = new SplObjectStorage();
        if ($collection !== null) {
            $this->addRange($collection);
        }
    }

    #endregion ctor

    #region methods

    /**
     * @param TValue      $equalValue
     * @param TValue|null $actualValue
     */
    public function tryGetValue(object $equalValue, mixed &$actualValue): bool
    {
        if ($this->storage->offsetExists($equalValue)) {
            $actualValue = $equalValue;
            return true;
        }
        $actualValue = null;
        return false;
    }

    #endregion methods

    #region SetInterface / CollectionInterface

    /**
     * @noinspection PhpParameterNameChangedDuringInheritanceInspection
     */
    #[\Override]
    public function count(): int
    {
        return $this->storage->count();
    }

    /**
     * @return Enumerable<TValue>
     */
    #[\Override]
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): Enumerable {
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
        return iterator_to_array($this->storage, false);
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        $this->storage = new SplObjectStorage();
    }

    /**
     * @param mixed $item
     * @return bool
     */
    #[\Override]
    public function addSet(mixed $item): bool
    {
        if (!is_object($item) || $this->storage->offsetExists($item)) {
            return false;
        }
        // PHP 8.5: attach()/detach() DEPRECATED — offsetSet()/offsetUnset()
        // kullanimi zorunlu (failOnRisky acik, dep uyarisi kapiyi kirar).
        $this->storage->offsetSet($item);
        return true;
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
            $this->storage->offsetSet($item);
        }
    }

    /**
     * @param iterable<TValue> $items
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $item) {
            $this->add($item);
        }
    }

    /**
     * Kimlik testi: ayni nesnenin TEKi mi? Non-object daima false.
     * O(1) — SplObjectStorage::offsetExists (C implementasyonu).
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        if (!is_object($item)) {
            return false;
        }
        return $this->storage->offsetExists($item);
    }

    #[\Override]
    public function remove(mixed $item): bool
    {
        if (!is_object($item) || !$this->storage->offsetExists($item)) {
            return false;
        }
        $this->storage->offsetUnset($item);
        return true;
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function exceptWith(iterable $other): void
    {
        if ($this->storage->count() === 0) {
            return;
        }
        if ($this->storage === $this->toStorage($other)) {
            $this->clear();
            return;
        }

        $os = $this->toStorage($other);
        // exceptWith: other'da olanlari cikar (fark).
        $this->storage->removeAll($os);
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function intersectWith(iterable $other): void
    {
        if ($this->storage->count() === 0) {
            return;
        }
        $os = $this->toStorage($other);
        if ($os->count() === 0) {
            $this->clear();
            return;
        }

        // Canli iterator uzerinde detach YAPILMAZ: once cikarilacaklar toplanir.
        // (SplObjectStorage iterator'u uzerinde mutasyon tanimsiz davranis.)
        $doomed = [];
        foreach ($this->storage as $obj) {
            if (!$os->offsetExists($obj)) {
                $doomed[] = $obj;
            }
        }
        foreach ($doomed as $obj) {
            $this->storage->offsetUnset($obj);
        }
    }

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    #[\Override]
    public function isProperSubsetOf(iterable $other): bool
    {
        $os = $this->toStorage($other);
        if ($this->storage->count() >= $os->count()) {
            return false;
        }
        foreach ($this->storage as $item) {
            if (!$os->offsetExists($item)) {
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
        if ($this->storage->count() === 0) {
            return false;
        }
        $os = $this->toStorage($other);
        if ($os->count() >= $this->storage->count()) {
            return false;
        }
        foreach ($os as $item) {
            if (!$this->storage->offsetExists($item)) {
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
        if ($this->storage->count() === 0) {
            return true;
        }
        $os = $this->toStorage($other);
        if ($this->storage->count() > $os->count()) {
            return false;
        }
        foreach ($this->storage as $item) {
            if (!$os->offsetExists($item)) {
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
        $os = $this->toStorage($other);
        if ($os->count() > $this->storage->count()) {
            return false;
        }
        foreach ($os as $item) {
            if (!$this->storage->offsetExists($item)) {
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
        if ($this->storage->count() === 0) {
            return false;
        }

        foreach ($other as $item) {
            if (is_object($item) && $this->storage->offsetExists($item)) {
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
        $os = $this->toStorage($other);

        if ($this->storage->count() !== $os->count()) {
            return false;
        }
        foreach ($this->storage as $item) {
            if (!$os->offsetExists($item)) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    #[\Override]
    public function symmetricExceptWith(iterable $other): void
    {
        if ($this->storage->count() === 0) {
            $this->unionWith($other);
            return;
        }
        // Kendisiyle simetrik fark bos kumedir. Bu kisayol OLMADAN $other
        // uzerinde donerken ayni storage'dan detach yapmak tanimsiz davranis
        // uretirir (canli iterator mutasyonu).
        if ($other === $this) {
            $this->clear();
            return;
        }

        foreach ($other as $item) {
            if (!is_object($item)) {
                continue;
            }
            if (!$this->remove($item)) {
                $this->storage->offsetSet($item);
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
        $this->storage->addAll($this->toStorage($other));
    }

    #endregion SetInterface / CollectionInterface

    #region IteratorAggregate

    /**
     * Disa `SplObjectStorage`'in KENDISI degil generator dondurulur:
     * storage nesnesini dogrudan vermek `attach/detach` ile ic duruma
     * disaridan yazilmasina yol acardi (composition'un varlik sebebi).
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        yield from $this->storage;
    }

    #endregion IteratorAggregate

    #region JsonSerializable

    /**
     * JSON ciktisi duz deger dizisi (kume sirasiyla; sira sozlesme degil).
     *
     * F.19-1: Miras yuzunden bu sinif JsonSerializable uygulamuyordu;
     * DECISIONS 4.1'in "bes eksik" listesinin bir ayagi buradaydi.
     *
     * @return list<TValue>
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    #endregion JsonSerializable

    #region utils

    /**
     * Herhangi bir iterable'i karsilastirma icin gecici SplObjectStorage'a
     * cevirir. Kisa yol (madde 1.7 — storage SPL kalsin, C hizi korunur):
     *  - `self` -> ic storage (kopya YOK; ayni sinifin private alanina PHP
     *    ayni sinif icinde erisime izin verir)
     *
     * Ham `SplObjectStorage` GECERLI GIRIS DEGIL: DECISIONS 1.6 — SPL,
     * public API yuzeyi degil private storage'dir. Cagiran taraf SPL nesnesi
     * verirse `iterable` olarak gorulur ve kopyalanir (dogru ama gereksiz
     * yuzeyi buyutmeyiz).
     *
     * Donen nesne HICBIR ZAMAN saklanmaz, sadece okunur.
     *
     * @param iterable<TValue> $items
     * @return SplObjectStorage<object, mixed>
     */
    private function toStorage(iterable $items): SplObjectStorage
    {
        if ($items instanceof self) {
            return $items->storage;
        }

        /** @var SplObjectStorage<object, mixed> $res */
        $res = new SplObjectStorage();
        foreach ($items as $item) {
            if (is_object($item)) {
                $res->offsetSet($item);
            }
        }
        return $res;
    }

    #endregion utils

}
