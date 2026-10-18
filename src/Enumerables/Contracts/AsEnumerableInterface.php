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
 * NEDEN `extends IteratorAggregate` DEGIL? Her sinif kendi iterasyon
 * sozlesmesini (`Iterator` veya `IteratorAggregate`) kendisi secer; arayuzu
 * IteratorAggregate ile baglamak bu karara zorla mudahale eder ve `Iterator`
 * uygulayan siniflara suni `getIterator(): Traversable { return $this; }`
 * eklenmesini dayatirdi. Bu arayuz o karara karismaz.
 * (Tarihsel not: Spl\* sarmalayici ailesi bu gerekcenin asil sahibiydi;
 * 18.10.2026'da kaldirildi — DECISIONS 1.1. Gerekce genel haliyle gecerli.)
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
