<?php

declare(strict_types=1);

namespace Gek\Collections\Contracts;

use ArrayAccess;

/**
 * Index'li (sirali erisimli) koleksiyon sozlesmesi.
 *
 * ESKI TASARIM: `BaseListInterface` (ArrayAccess + removeAt/removeRange/
 * removeAll) ayri bir arayuzdu; `ListInterface` onu ve `CollectionInterface`'i
 * birlikte tasiyordu. Iki arayuzun ayri bir uygulayicisi olmadi; Base kaldirildi,
 * sozlesme burada birlesti.
 *
 * NOT: `ArrayAccess` burada extends edilir; sunucu (`$obj[0]`) index erisimi
 * sozlesmenin parcasidir.
 *
 * @template TValue Listeyi olusturan ogelerin turu.
 *
 * @extends CollectionInterface<TValue>
 * @extends ArrayAccess<int, TValue>
 */
interface ListInterface extends CollectionInterface, ArrayAccess
{
    /**
     * Ogenin listedeki ilk indexini dondurur; yoksa -1.
     *
     * @param TValue $item
     * @return int
     */
    public function indexOf(mixed $item): int;

    /**
     * Listeyi belirli bir indexe oge yerlestirir.
     *
     * @param int    $index
     * @param TValue $item
     * @return void
     */
    public function insert(int $index, mixed $item): void;

    /**
     * Listeye belirli bir indeksten itibaren ogeler yerlestirir.
     *
     * @param int             $index
     * @param iterable<TValue> $items
     * @return void
     */
    public function insertRange(int $index, iterable $items): void;

    /**
     * Belirli indeksteki ogeyi kaldirir.
     *
     * @param int $index
     * @return void
     */
    public function removeAt(int $index): void;

    /**
     * Belirli indexten itibaren belirtilen sayida ogeyi kaldirir.
     *
     * @param int $index
     * @param int $count
     * @return void
     */
    public function removeRange(int $index, int $count): void;

    /**
     * Kosulu saglayan ogeleri kaldirir; kaldirilan sayiyi dondurur.
     *
     * @param (callable(TValue, mixed, mixed): bool) $fn
     * @return int
     */
    public function removeAll(callable $fn): int;
}
