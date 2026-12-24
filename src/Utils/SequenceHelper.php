<?php

declare(strict_types=1);

namespace Gek\Collections\Utils;

use Gek\Collections\Contracts\EqualityComparerInterface;

/**
 * Sekans karsilastirma cekirdegi — iki iterable'i ERISIM SIRASIYLA paralel
 * yürütür; uzunluk farki ve ilk eslesmeyen konum false döndürür.
 *
 * Kullanim yerleri:
 *  - ValueEqualityComparer koleksiyon dali (madde 2.16 REVIZYON 22.10):
 *    "Value gozunde koleksiyon, kendi foreach sirasiyla bir PHP dizisidir".
 *    Oge/key esitligi callback'e birakilir — Value'nin stack'li ozinelemeli
 *    eq'su buradan gecer (motor esitlik SEMANTIGI bilmez).
 *  - Enumerable::sequenceEqual (F.25-C): motoru sameSequence
 *    kapi kapisindan tuketir; bagimlilik yonu akis -> kapi -> motor.
 *    `sameSequence()` karsilastirici-secimli kapidir (null -> ===);
 *    walk ham motor olarak dogrudan da kullanilabilir (Value dalı).
 *
 * Sozlesme:
 *  - iterable'lardan HICBIRI iki kez yürütülmez (tek geçis; generator
 *    guvenli). Snapshot semantigi koleksiyonlarin kendi isidir (madde
 *    4.10); motor yalnizca foreach protokolunu kullanir.
 *  - Callback imzasi: (degerA, degerB, anahtarA, anahtarB). Anahtarlara
 *    ihtiyaci olmayan callback daha az parametre bildirebilir (PHP
 *    kurali); sozluk kullanicisi dort parametrenin tamamini alir.
 *  - Callback'in saf karsilastirma olmasi beklenir; tarayici durum
 *    varsayimi yapilmaz.
 *
 * @internal Motor — kullaniciya karsi API sozlesmesi tasimaz.
 */
final class SequenceHelper
{
    private function __construct()
    {
    }

    /**
     * Iki iterable'i sirayla karsilastirir; esitlik olcutu callback'tir.
     *
     * SAYIM KISAYOLU (F.25-C, B2): $countA ve $countB birlikte verilir ve
     * degerleri esit ciksa paralel yuruyus HIC baslamaz; esit degilse sonuc
     * false'dur. Motor sayimi KENDISI uretmez (sayilabilirlik kavramini
     * bilmez) — fabrikalari cagiran taraf devreder; biri null ise kisayol
     * sessizce devre disi kalir ve sonuc yine dogru olur.
     *
     * @param iterable<mixed, mixed>                     $a
     * @param iterable<mixed, mixed>                     $b
     * @param callable(mixed, mixed, mixed, mixed): bool $eqItem
     * @param \Closure():int|null                        $countA Sayim fabrikasi (kisayol)
     * @param \Closure():int|null                        $countB Sayim fabrikasi (kisayol)
     */
    public static function walk(
        iterable $a,
        iterable $b,
        callable $eqItem,
        ?\Closure $countA = null,
        ?\Closure $countB = null
    ): bool {
        if ($countA !== null && $countB !== null && $countA() !== $countB()) {
            return false;
        }
        $itA = self::toIterator($a);
        $itB = self::toIterator($b);
        $itA->rewind();
        $itB->rewind();
        while ($itA->valid()) {
            if (!$itB->valid()) {
                return false;
            }
            if (!$eqItem($itA->current(), $itB->current(), $itA->key(), $itB->key())) {
                return false;
            }
            $itA->next();
            $itB->next();
        }
        return !$itB->valid();
    }

    /**
     * Karsilastirici-secimli sekans esitligi — motorun POLITIKA kapisi.
     *
     * $eq null ise `===` olcutu. compareKeys = true ise pozisyon bazinda
     * ANAHTAR ayagi da ayni olcuyle kosula girer (madde 2.17, F.25-C A
     * karari: anahtar olcusu degerle AYNI). Sayim fabrikalari walk'a
     * aynen devredilir (kisayol sozlesmesi: sinif docblock'u).
     *
     * @param iterable<mixed, mixed>         $a
     * @param iterable<mixed, mixed>         $b
     * @param EqualityComparerInterface|null $eq
     * @param bool                           $compareKeys
     * @param \Closure():int|null            $countA Sayim fabrikasi (kisayol)
     * @param \Closure():int|null            $countB Sayim fabrikasi (kisayol)
     */
    public static function sameSequence(
        iterable $a,
        iterable $b,
        EqualityComparerInterface|callable|null $eq = null,
        bool $compareKeys = false,
        ?\Closure $countA = null,
        ?\Closure $countB = null
    ): bool {
        // F.27-G6a (K5, callable'in ctor'da otomatik sarmalanmasi REVİZYONU): $eq callable kabul eder;
        // callable ise `($a, $b): bool` (lineer tarama; hash tasimaz).
        if ($eq === null) {
            $eqItem = static fn(
                mixed $x,
                mixed $y,
                mixed $kx,
                mixed $ky
            ): bool => $x === $y && (!$compareKeys || $kx === $ky);
        } elseif ($eq instanceof EqualityComparerInterface) {
            $eqItem = static fn(
                mixed $x,
                mixed $y,
                mixed $kx,
                mixed $ky
            ): bool => $eq->equalsObjects($x, $y) && (!$compareKeys || $eq->equalsObjects($kx, $ky));
        } else {
            $eqItem = static fn(
                mixed $x,
                mixed $y,
                mixed $kx,
                mixed $ky
            ): bool => $eq($x, $y) && (!$compareKeys || $eq($kx, $ky));
        }

        return self::walk($a, $b, $eqItem, $countA, $countB);
    }

    /**
     * iterable'i Iterator'a cevirir (array → ArrayIterator, geri kalan aynen).
     *
     * @param iterable<mixed, mixed> $source
     */
    private static function toIterator(iterable $source): \Iterator
    {
        if ($source instanceof \Iterator) {
            return $source;
        }
        if ($source instanceof \IteratorAggregate) {
            // Generator dahil: getIterator() tek gecis guvencesi.
            return self::toIterator($source->getIterator());
        }
        /** @var array<mixed, mixed> $source */
        return new \ArrayIterator($source);
    }
}
