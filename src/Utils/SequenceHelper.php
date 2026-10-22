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
 *  - `sameSequence()` ileride Enumerable::sequenceEqual'in bagimlilik
 *    yonunu sadelestirmek icin durur; PUBLIC yuzey karari sekans-esitligi
 *    tartismasindan sonra (madde 2.13 kalibi: once tartisma, sonra yuzey).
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
     * @param iterable<mixed, mixed>                   $a
     * @param iterable<mixed, mixed>                   $b
     * @param callable(mixed, mixed, mixed, mixed): bool $eqItem
     */
    public static function walk(iterable $a, iterable $b, callable $eqItem): bool
    {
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
     * Karstirici-secimli sekans esitligi — $eq null ise `===` olcutu.
     *
     * @param iterable<mixed, mixed> $a
     * @param iterable<mixed, mixed> $b
     */
    public static function sameSequence(iterable $a, iterable $b, ?EqualityComparerInterface $eq = null): bool
    {
        if ($eq === null) {
            return self::walk($a, $b, static fn(mixed $x, mixed $y): bool => $x === $y);
        }
        return self::walk($a, $b, static fn(mixed $x, mixed $y): bool => $eq->equalsObjects($x, $y));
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
