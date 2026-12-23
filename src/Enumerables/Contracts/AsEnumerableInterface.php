<?php

declare(strict_types=1);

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
     * MADDE 2.3 (Enumerable STATELESS): uretici karsilastirici TASIMAZ.
     * Zincirin esitlik/siralama semantigi varsayilandir; ozel bir karsilastirma
     * gereken operasyon bunu per-call parametre ile alir. Koleksiyonun kendi
     * karsilastiricisini zincire tasiamak istersen acikca gecir:
     *     $set->asEnumerable()->distinct($set->getComparer())
     *
     * @return EnumerableInterface<TValue>
     */
    public function asEnumerable(): EnumerableInterface;
}
