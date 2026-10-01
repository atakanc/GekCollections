<?php

namespace Gek\Collections\Contracts;

use Countable;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;

/**
 * Tum koleksiyonlarin cekirdek sozlesmesi.
 *
 * SINIFLANDIRMA ILKESI (Onemli): Bu arayuzde yalnizca **sorgu/mutasyon**
 * metotlari bulunur (sayma, icerik kontrolu, ekleme/cikarma, temizleme).
 * **Zincirleme** LINQ operatörleri (where/select/orderBy/sum...) burada DEGIL;
 * onlar yalnizca `Enumerable` terminal tipinde yasir ve koleksiyonlara
 * `$coll->asEnumerable()->where(...)` ile erisilir.
 *
 * ESKI TASARIM: Ayrica `BaseCollectionInterface` vardi; sayim/icerik/metotlari
 * onda, add/contains/remove çocukta tanimliydi. Icice iki arayuzun (Base +
 * Collection) ayni sozlesmeyi tasimasi tip yanılsamasindan baska sey degildi;
 * Base kaldirildi, cekirdek sozlesme burada birlesti.
 *
 * NOT: IteratorAggregate extends ETMEZ; foreach icin uygulayici siniflar
 * Iterator veya IteratorAggregate'inden birini explicit implement eder.
 *
 * @template TValue Koleksiyonun tasidigi ogelerin turu.
 *
 * @extends AsEnumerableInterface<TValue>
 */
interface CollectionInterface extends Countable, AsEnumerableInterface
{
    /**
     * Koleksiyondaki ogelerin sayisi (PHP `Countable` sozlesmesi; parametresiz).
     *
     * Kosula gore sayim icin: `$coll->asEnumerable()->count($fn)`.
     */
    public function count(): int;

    /**
     * Tum ogeleri kaldirir.
     *
     * @return void
     */
    public function clear(): void;

    /**
     * Belirli bir EqualityComparer kullanarak koleksiyonda degerin varligini
     * arar. `contains`'in (koleksiyonun varsayilan karsilastirmasi) comparer
     * kabul eden genisletmis hali; **sorgu** oldugu icin zincirleme degil.
     *
     * @param TValue                         $value
     * @param EqualityComparerInterface|null $comparer
     * @return bool
     */
    public function containsItem(mixed $value, ?EqualityComparerInterface $comparer = null): bool;

    /**
     * Koleksiyona tek oge ekler.
     *
     * @param TValue $item
     * @return void
     */
    public function add(mixed $item): void;

    /**
     * Koleksiyona birden fazla oge ekler.
     *
     * @param iterable<TValue> $items
     * @return void
     */
    public function addRange(iterable $items): void;

    /**
     * Ogenin koleksiyonda var olup olmadigini (varsayilan karsilastirma ile)
     * kontrol eder.
     *
     * @param TValue $item
     * @return bool
     */
    public function contains(mixed $item): bool;

    /**
     * Ogeyi koleksiyondan kaldirir; kaldirilabildi ise true.
     *
     * @param TValue $item
     * @return bool
     */
    public function remove(mixed $item): bool;

    /**
     * Koleksiyonu PHP native array'e cevirir (evrensel cikis kapisi).
     *
     * FELSEFE (Adim F.1 karari): `array` PHP'nin native koleksiyon turudur;
     * her koleksiyon dogrudan array'e donebilir. Diger tip donusumleri
     * (toHashSet/toDictionary/...) ise yalnizca `asEnumerable()` zincirinde
     * yasir — bir koleksiyon baska her koleksiyona dogrudan cevrilemez.
     *
     * ANAHTAR SEMANTIGI sinifa gore degisir (yazili kural):
     *  - Liste/kume/yigin tipleri (ArrayList, FixedArrayList, LinkedList,
     *    Stack, Queue, HashSet, ObjectStorageSet): `TValue` ogelerden olusan
     *    dizi. Kume tiplerinde (HashSet, ObjectStorageSet) anahtarlar her
     *    zaman dusurulur (hash kodlari anlamsiz olurdu).
     *  - Sozluk tipleri (Dictionary, HashTable): PHP array anahtari yalnizca
     *    int|string tasir; sozluk ise object/float/resource anahtar da
     *    tutabildigi icin anahtarlar KORUNAMAZ. Her girdi
     *    `KeyValuePair<TKey, TValue>` olarak sirali (0,1,2,...) int anahtarli
     *    diziye donusturulur (.NET `KeyValuePair<K,V>[]` semasi).
     *
     * Somut siniflar bu sozlesmeye ek olarak opsiyonel `bool $preserveKeys`
     * parametresi ekleyebilir (LSP uyumlu genisletme); arayuz cagrisi bu
     * parametreye bagimlidir ve varsayilan davranisi garanti eder.
     *
     * @return array<array-key, mixed> Dizi; deger semantigi sinif dokumanindadir
     *         (somut siniflar `list<TValue>` veya `list<KeyValuePair<...>>` ile
     *         daraltir — covariance uyumu korunur, 5.22).
     */
    public function toArray(): array;
}
