<?php

namespace Gek\Collections\Enumerables\Contracts;

/**
 * `groupBy` sonucunda uretilen tek bir grubun sozlesmesi.
 *
 * @internal
 *
 * @template TKey Grubun anahtari.
 * @template TValue Grubu olusturan ogelerin turu.
 */
interface GroupingInterface
{
    /**
     * Bu grubun anahtari.
     *
     * @return TKey
     */
    public function getKey():mixed;

}