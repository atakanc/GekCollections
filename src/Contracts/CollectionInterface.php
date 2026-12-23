<?php

declare(strict_types=1);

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
     * Ogenin koleksiyonda var olup olmadigini kontrol eder.
     *
     * KARSILASTIRMA KAYNAGI (madde 2.2 dagilimi, 18.10.2026):
     *  - Yapisal karsilastiriciyi GERCEKTEN tasiyan tipler (Dictionary,
     *    HashSet, OrderedSet, OrderedDictionary) kendi ctor comparer'ini
     *    kullanir; verilmediyse `EqualityComparer::Default()`.
     *  - Diger tipler (ArrayList, LinkedList, Stack, Queue) yapisal comparer
     *    ALMAZ; varsayilan esitlik (`EqualityComparer::Default()`,
     *    `EquatableInterface`'e saygili) kullanir. (F.20: FixedArrayList ve
     *    ObjectStorageSet kaldirildi; object-identity kumesi ihtiyaci
     *    `HashSet<object>` ile karsilanir — varsayilan EC object'te
     *    `spl_object_id` + `===`.)
     *
     * Arayuz imzasinda per-call comparer parametresi BILINCLI olarak YOK:
     * Liskov — varsayilan-only tiplerde secenek yok. Somut siniflar LSP uyumlu sekilde OPSIYONEL
     * per-call parametre ekleyebilir (Stack::contains ornegi); arayuz
     * cagrisi bu parametreye bagimli degildir.
     *
     * Ozel/gecici bir karsilastirma ile sorgu (tum tiplerde gecerli):
     * `$coll->asEnumerable()->containsItem($v, $myComparer)`
     * (`EnumerableInterface::containsItem` ayricaldir — Enumerable ve
     * Collection farkli sozlesmelerdir).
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
     * (toCollection/toDictionary/...) ise yalnizca `asEnumerable()` zincirinde
     * yasir — bir koleksiyon baska her koleksiyona dogrudan cevrilemez.
     *
     * ANAHTAR SEMANTIGI sinifa gore degisir (yazili kural):
     *  - Liste/kume/yigin tipleri (ArrayList, LinkedList, Stack, Queue,
     *    HashSet): `TValue` ogelerden olusan
     *    dizi. Kume tiplerinde (HashSet) anahtarlar her
     *    zaman dusurulur (hash kodlari anlamsiz olurdu).
     *  - Sozluk tipleri (Dictionary, OrderedDictionary, SortedDictionary):
     *    PHP array anahtari yalnizca int|string tasir; sozluk ise
     *    object/float/resource anahtar da tutabildigi icin anahtarlar
     *    KORUNAMAZ. Her girdi `[$key, $value]` ikilisi olarak sirali
     *    (0,1,2,...) int anahtarli diziye donusturulur (F.20d-2a). Anahtar
     *    DEGER konumunda kayipsiz tasinir; kutuphane tipi `KeyValuePair`
     *    bu kapidan gecmez (KVP: `add()` girdisi + `toList()` cikisi).
     *
     * SIRA ILKESI (madde 4.2, KESIN): `toArray()` ile `foreach` bir
     * koleksiyonda HICBIR ZAMAN farkli sira uretmez. Cikis kapisi, sinifin
     * KENDI ERISIM SIRASINI izler:
     *  - Queue  -> FIFO (head → tail)
     *  - Stack  -> LIFO (tepe → dip), yani `pop()` sirasi. .NET
     *    `Stack<T>.ToArray()` ile ayni yari.
     *  - Sorted* -> comparer sirasi; Ordered* -> ekleme sirasi.
     *
     * Ayni ilke `jsonSerialize()` icin gecerlidir: bir sinifin JSON cikisi ile
     * `toArray()` cikisi arasinda sira farki OLAMAZ.
     *
     * Somut siniflar bu sozlesmeye ek olarak opsiyonel `bool $preserveKeys`
     * parametresi ekleyebilir (LSP uyumlu genisletme); arayuz cagrisi bu
     * parametreye bagimlidir ve varsayilan davranisi garanti eder.
     *
     * @return array<array-key, mixed> Dizi; deger semantigi sinif dokumanindadir
     *         (somut siniflar `list<TValue>` veya sozluklerde
     *         `list<array{0: TKey, 1: TValue}>` ile daraltir — covariance
     *         uyumu korunur, 5.22).
     */
    public function toArray(): array;
}
