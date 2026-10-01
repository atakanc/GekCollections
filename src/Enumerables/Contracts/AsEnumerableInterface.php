<?php

namespace Gek\Collections\Enumerables\Contracts;

/**
 * Bir nesnenin LINQ motoruna (Enumerable) donusturulebilir oldugunu belirten
 * isaret arayuzu.
 *
 * ESKI HAL: `extends EnumerableInterface` idi → bu, koleksiyonlarin 70+ LINQ
 * metodunu dogrudan tasimasini zorunlu kiliyordu. Artik yalnizca
 * `asEnumerable()` sagliyor; zincirleme LINQ icin
 * `$coll->asEnumerable()->where(...)` kullanilir.
 *
 * NEDEN `extends IteratorAggregate` DEGIL? SPL wrapper'larinin cogu
 * (`QueueSpl extends SplQueue`, `Spl\Stack extends SplStack`,
 * `Spl\ObjectStorage extends SplObjectStorage` gibi) SPL temelinde `Iterator`
 * uygular (IteratorAggregate degil). Arayuzu IteratorAggregate ile
 * baglamak, bu dogal uyumu zorla bozar ve her SPL sarmalayicisine suni
 * `getIterator(): Traversable { return $this; }` eklenmesini dayatirdi.
 * foreach icin her sinif zaten kendi `Iterator` veya `IteratorAggregate`
 * sozlesmesini uygular; bu arayuz o karara karismaz.
 *
 * @template TValue Bu koleksiyonun tasidigi/uretecegi ogelerin turu.
 *
 * @see \Gek\Collections\Enumerables\Enumerable
 */
interface AsEnumerableInterface
{
    /**
     * Bu koleksiyonu bir LINQ Enumerable sarayicisina cevirir (lazy; icerigi
     * kopyalamaz, kaynagi referans gecer).
     *
     * @return EnumerableInterface<TValue>
     */
    public function asEnumerable(): EnumerableInterface;
}
