<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Contracts;

/**
 * `groupBy` sonucunda uretilen tek bir grubun sozlesmesi.
 *
 * KAMUSAL ARAYUZ: `groupBy`'in eleman tipi budur (`EnumerableInterface
 * <GroupingInterface<TKey,TValue>>`). Bu yuzden `@internal` DEGILDIR --
 * kullanici bu tipi dogrudan alir ve uzerinde calisir.
 * (F.27-G5a: `@internal` etiketi kaldirildi; kullanicinin eline gecen tip
 * icin "dahili" demek yanilticiydi.)
 *
 * Bu arayuz yalnizca grubun KIMLIGINI (anahtar) bildirir. Uyelere erisim,
 * sayma ve indeksleme somut `Grouping` sinifindadir; o sinif `Countable`,
 * `IteratorAggregate` ve `ArrayAccess<int,TValue>` de uygular. PHPStan/IDE
 * icin dar bir sozlesme tutmanin maliyeti budur: arayuz tipiyle alinan
 * nesneyi saymak/gezmek istersen `Grouping` veya `asEnumerable()` gerekir.
 *
 * @template TKey Grubun anahtari.
 * @template TValue Grubu olusturan ogelerin turu.
 */
interface GroupingInterface
{
    /**
     * Bu grubun anahtari.
     *
     * Grup anahtari `keySelector`'in urettigi degerdir; `equalityComparer`
     * verilmisse esdeger anahtarlar TEK grupta toplanir ve grubun anahtari
     * o grubun ILK uyesinin anahtari olur.
     *
     * @return TKey
     */
    public function getKey():mixed;

}
