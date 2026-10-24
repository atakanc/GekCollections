<?php

namespace Gek\Collections\Contracts;

use ArrayAccess;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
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
