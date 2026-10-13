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
 * (`Queue extends SplQueue`, `Spl\Stack extends SplStack`,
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
     * F.17 (S-3): varsayilan esitlik (EQ) ve siralama (CMP) karsilastiricilari
     * secime bagli verilir. Kullanici ozel comparer'li bir koleksiyondan
     * (orn. SortedSet) `asEnumerable()` ile gectiginde ayni davranisi
     * bekler; bu parametreler o koprunun omurgasidir. Koleksiyonun KENDI
     * ctor comparer'ini otomatik gecirmesi F.18'in konusudur (comparer
     * sahipligi borcu); F.17 yalnizca parametreyi kabul edip Enumerable'a
     * iletir. Iki parametre de defaultlu → BC uyumlu.
     *
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|null $equalityComparer
     *        EQ operatörleri (distinct/except/intersect/groupBy/...) için
     *        varsayilan esitlik karsilastiricisi.
     * @param \Gek\Collections\Contracts\ComparerInterface|null $comparer
     *        Siralama operatörleri (order/orderBy/max/min) için varsayilan
     *        siralama karsilastiricisi.
     * @return EnumerableInterface<TValue>
     */
    public function asEnumerable(
        ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = null,
        ?\Gek\Collections\Contracts\ComparerInterface $comparer = null
    ): EnumerableInterface;
}
