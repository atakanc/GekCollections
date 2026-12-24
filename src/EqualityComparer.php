<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\EqualityComparerInterface;

/**
 * Esitlik karsilastirici taban sinifi — iki HAZIR singleton uzerinden
 * secim yapilir (madde 2.16):
 *
 *   EqualityComparer::reference()  → ReferenceEqualityComparer (kimlik +
 *                                    Equatable devri; kutuphanenin varsayilani)
 *   EqualityComparer::value()      → ValueEqualityComparer (icerik esitligi)
 *   EqualityComparer::Default()    → reference() alias'i (geriye donuk uyum)
 *
 * Koleksiyonlarin kendisi HICBIR karsilastirma arayuzu UYGULAMAZ; `==`/`===`
 * PHP dogalinda kalir. Icerik esitligi comparer uzerinden ISTENIR (madde 10.40).
 *
 * Ozel karsilastirici yazmak icin bu sinifi turetin (equals/getHashCode
 * karsilastiricinin KENDI kimligini tasiir; varsayilan: sinif-esitligi).
 */
abstract class EqualityComparer implements EqualityComparerInterface
{
    /**
     * Varsayilan esitlik karsilastiricisi — `reference()` alias'i (madde 2.16).
     */
    public static function Default(): ReferenceEqualityComparer
    {
        return self::reference();
    }

    /**
     * Kimlik temelli esitlik: `===` + EquatableInterface devri (simetrik).
     * Hash: tam aralik int; nesne → spl_object_id.
     */
    public static function reference(): ReferenceEqualityComparer
    {
        static $reference = null;
        if ($reference === null) {
            $reference = new ReferenceEqualityComparer();
        }
        return $reference;
    }

    /**
     * Deger temelli esitlik: oznelemeli icerik karsilastirmasi.
     * Closure/resource daima identity; dizi siradan bagimsiz; dongude
     * identity'ye dusulur. Hash: tam aralik int (dizi/nesne XOR).
     */
    public static function value(): ValueEqualityComparer
    {
        static $value = null;
        if ($value === null) {
            $value = new ValueEqualityComparer();
        }
        return $value;
    }

    /**
     * @param mixed $other
     * @return bool
     */
    #[\Override]
    public function equals(mixed $other): bool
    {
        if ($other instanceof EqualityComparerInterface) {
            return static::class === get_class($other);
        }
        return false;
    }

    /**
     * @return int
     */
    #[\Override]
    public function getHashCode(): int
    {
        $s = "EqualityComparer<=>" . static::class;
        // unpack('l', ...) array|false dondurur (PHP bildirimi), bu yuzden
        // level 8 burada "Cannot access offset 1 on array|false" veriyor.
        // [1] here HEP var: girdi hash('crc32')'in 4 bayti, 'l' tam 4 bayt
        // tuketiyor, yani unpack'in false yolu bu cagri noktasi icin yapilan
        // yok. Sifir-maliyetli bir is_string/is_array daraltmasi davranisi
        // degistirmezdi ama okunurlugu azaltirdi; level 6 kapisi (bu depo
        // standardi) bunu kaldirmiyor. Bilincli birakildi, level 8'e
        // gecildiginde ele alinacak (bkz. changelog).
        return unpack('l', hash('crc32', $s, true))[1] & 0x7FFFFFFF;
    }
}
