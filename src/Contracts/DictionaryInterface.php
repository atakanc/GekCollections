<?php

declare(strict_types=1);

namespace Gek\Collections\Contracts;

use ArrayAccess;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\Utils\KeyValuePair;

/**
 * Anahtar-deger esli koleksiyon sozlesmesi.
 *
 * ESKI TASARIM: `BaseDictionaryInterface` (ArrayAccess + getKeys/getValues/
 * toList) ayri bir arayuzdu ve @method PHPDoc'lariyla add/contains gibi
 * koleksiyon metotlarini "sanki varmis gibi" isaretliyordu. Base kaldirildi;
 * cekirdek koleksiyon sozlesmesi (`CollectionInterface`) + sozluge ozgu
 * metotlar burada tip guvenceli olarak birlesti.
 *
 * @template TKey Sozluk anahtarlarinin turu.
 * @template TValue Sozluk degerlerinin turu (koleksiyon degerlerden olusur).
 *
 * @extends CollectionInterface<TValue>
 * @extends ArrayAccess<TKey, TValue>
 */
interface DictionaryInterface extends CollectionInterface, ArrayAccess
{
    /**
     * Anahtar-deger ciftini ekler/gunceller.
     *
     * @param TKey   $key
     * @param TValue $value
     * @return void
     */
    public function addKeyValue(mixed $key, mixed $value): void;

    /**
     * Anahtar yoksa ekler; eklendiyse true, zaten varsa false.
     *
     * @param TKey   $key
     * @param TValue $value
     * @return bool
     */
    public function tryAddKeyValue(mixed $key, mixed $value): bool;

    /**
     * Anahtar-deger ciftini cakisma politikasiyla ekler (F.27-G6c, B2).
     *
     * TEK-PROBE sozlesmesi: hash/arama bir kez yapilir; cakisma politikasi
     * (KeyConflict) o tek probe'un dallanmasidir — "dene, olmazsa politikaya
     * sor" deseti YOKTUR. `tryAddKeyValue` bu metodun FirstWins karsiligidir.
     *
     * @param TKey   $key
     * @param TValue $value
     * @param KeyConflict $onConflict Throw: cakismada InvalidArgumentException;
     *        FirstWins: mevcut deger kalir; LastWins: deger yerinde guncellenir.
     * @return bool Kayit YENI eklendiyse true; mevcut kayda politikayla
     *         dokunulduysa false.
     * @throws \Gek\Collections\Exceptions\InvalidArgumentException null key /
     *         Throw + cakisma.
     */
    public function addKeyValueWithConflict(mixed $key, mixed $value, KeyConflict $onConflict = KeyConflict::Throw): bool;

    /**
     * Anahtarin sozlukte var olup olmadigini kontrol eder.
     *
     * @param TKey $key
     * @return bool
     */
    public function containsKey(mixed $key): bool;

    /**
     * Anahtari (ve degerini) sozlukten kaldirir; kaldirilabildiyse true.
     *
     * @param TKey $key
     * @return bool
     */
    public function removeByKey(mixed $key): bool;

    /**
     * Tum anahtarlari dondurur.
     *
     * @return iterable<TKey>|EnumerableInterface<TKey>
     */
    public function getKeys(): iterable|EnumerableInterface;

    /**
     * Tum degerleri dondurur.
     *
     * @return iterable<TValue>|EnumerableInterface<TValue>
     */
    public function getValues(): iterable|EnumerableInterface;

    /**
     * Her girdiyi (anahtar, deger) KeyValuePair olarak sirali listeler.
     *
     * KVP sozlesmesi (madde 2.5/4.11): KeyValuePair, `add()` girdisi ve
     * `toList()` cikisi olarak yasamaya devam eder; `toArray()` kapisindan gecmez.
     *
     * @return ListInterface<KeyValuePair<TKey, TValue>>
     */
    public function toList(): ListInterface;
}
