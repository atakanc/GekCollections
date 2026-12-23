<?php

declare(strict_types=1);

namespace Gek\Collections\Contracts;

/**
 * Benzersiz ogeler kumesi sozlesmesi.
 *
 * @template TValue Kumeyi olusturan ogelerin turu.
 *
 * @extends CollectionInterface<TValue>
 */
interface SetInterface extends CollectionInterface
{

    /**
     * Kümeye öğe ekler; gerçekten eklendiyse (yeni benzersizse) true.
     *
     * @param TValue $item
     * @return bool
     */
    public function addSet(mixed $item):bool;

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    public function exceptWith(iterable $other):void;

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    public function intersectWith(iterable $other):void;

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    public function isProperSubsetOf(iterable $other):bool;

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    public function isProperSupersetOf(iterable $other):bool;

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    public function isSubsetOf(iterable $other):bool;

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    public function isSupersetOf(iterable $other):bool;

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    public function overlaps(iterable $other):bool;

    /**
     * @param iterable<TValue> $other
     * @return bool
     */
    public function setEquals(iterable $other):bool;

    /**
     * @param iterable<TValue> $other
     * @return void
     */
    public function symmetricExceptWith(iterable $other):void;


    /**
     * @param iterable<TValue> $other
     * @return void
     */
    public function unionWith(iterable $other):void;

}
