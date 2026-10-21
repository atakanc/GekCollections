<?php

declare(strict_types=1);

namespace Gek\Collections\Utils;

use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;

/**
 * Hash uretim motoru — Reference/Value esitlik karsilastiricilarinin ortak
 * altyapisi (madde 2.16; port kaynagi: workspace/ec-lab, 4719 kontrol YESIL).
 *
 * Sozlesmeler:
 *  - Hash TAM aralik int doner (negatif serbest; maske YOK — koleksiyon
 *    hashKey() maskeleri ayri fazda kalkiyor, bkz. F.20d).
 *  - Esitlik => hash esitligi tek yonlu garantidir; tersi garanti degildir
 *    (cakisma zincirde equals ile cozulur).
 *  - Closure/resource HICBIR yolda serialize edilmez (madde 10.42).
 *  - Sabit hash'ler: null/true/false/NaN/float-sifir — tek sayilar,
 *    birbirinden ve 0'dan farkli (P12 kilidi).
 *
 * TA\$MA KURALI (PHP 8.5): `<<` ve `*` isareti tasirsa sonuc float'a cevrilir
 * ve 8.5 bunu E_WARNING ile bildirir. HICBIR aritmetik isaretli 64-bit
 * sinirini asmaz: kaydirma oncesi maske (63-k) bit, carpma YOK.
 * unpack('J') da ayni tuzaga duser (isaretsiz > PHP_INT_MAX → float);
 * her yerde unpack('q') kullanilir.
 *
 * AYRISTIRMA KURALI (bench B4'te yakalandi): by-value parametre uzerinde
 * end()/reset() cagirmak refcount>1 dizide zend_array_dup (O(n) kopya)
 * tetikler — O(1) butceyi sessizce O(n) yapar. Salt-okunur array_key_last()
 * ayrirma YAPMAZ; son giris oyle alinir.
 *
 * DONGU/PAYLASIM KURALI (P4 tutarliliginin kalbi):
 *  - Hash'te seen-set YOKTUR; yalnizca DERINLIK TAVANI vardir. Hash,
 *    yapisin MAX_DEPTH'e kadar agac-catlanimi (tree unfolding) uzerinden
 *    hesaplanir. Catlanim nesnelerin paylasimindan ve dongulerden
 *    bagimsizdir: ayni nesne nereden erisilirse ayni alt-agi uretir.
 *    (seen-set bunu kirardi: ayni nesne bir kokte back-edge, baska kakta
 *    taze sayilir, "esitlik => hash esitligi" DAG uzerinde kirilirdi.)
 *  - Dongulu yapi sonsuza catlanamaz; derinlik tavani sonlandirir. Iki
 *    ayri dongulu nesne ayni catlanimi uretebilir (cakisma — zararsiz,
 *    equals false der, zincirde cozulur).
 *
 * SIRA KURALLARI:
 *  - orderSensitive=true  : rolling (mix) — === semantigi (sira onemli),
 *    BUTCELI ornekleme (seviye basina daralan K + son giris). Orneklenen
 *    konumlar sira sabit oldugu icin deterministiktir.
 *  - orderSensitive=false : XOR — PHP 8.1+ array == semantigi (sira
 *    degismeli). Butce UYGULANMAZ: ilk-K orneklemesi iki esit dizide
 *    farkli kume secer ve hash kirilir (P13 kilidi; dogruluk > hiz).
 *
 * @internal Motor — kullaniciya karsi API sozlesmesi tasimaz; tuketicileri
 *             ReferenceEqualityComparer ve ValueEqualityComparer'dir.
 */
final class HashEngine
{
    /** Sabit hash'ler — tek ve celissiz secildi (P12 kilidi). */
    public const NULL_HASH  = -7064563014279960576;
    public const TRUE_HASH  =  4598239017234098721;
    public const FALSE_HASH = -4598239017234098723;
    public const NAN_HASH   =  8765012345678901237;
    /** Float sifir: 0.0 ve -0.0 ayni hash (=== esitlikleri geregi). */
    public const FZERO_HASH = -6032349871234567891;
    /** Derinlik tavasi asildiginda giris icin sabit isaret. */
    public const DEPTH_STOP =  3241930654321098765;
    /** Bos dizi isareti. */
    public const EMPTY_ARR  = -1234509876123456789;

    /** Butce: seviye 0'da ilk K giris (derinlikle daralir: 8,4,2,1). */
    public const BUDGET = 8;
    /** Derinlik tavani (worst-case orneklenen giris ~15 — sabit). */
    public const MAX_DEPTH = 3;
    /** String hash esigi: <= crc-cifti, > xxh64 (bench crossover ~64B). */
    public const CRC_THRESHOLD = 64;

    /**
     * String hash — ESIKLI HIBRIT (bench kaniti, ec-lab tests/bench_out.txt):
     *  - <= 64 bayt: crc-cifti (crc32 + crc32(strrev)). Kisa string'te
     *    xxh64'ten ~%10 ucuz; sicak yol anahtarlari bu bolgede.
     *  - > 64 bayt: xxh64 tek gecis. 100 KB'da crc-ciftinden ~7.7x hizli
     *    ve TAM gecis — ornekleme DEGIL (adversarial bas/son-same testinde
     *    ornekleme 500'de 497 cakisma verdi, P10 → red).
     *  - crc-cifti besteme: hi isaretsiz 32-bit; isaretli 64'e genisletilip
     *    kaydirilir — ham ($hi << 32) 63-bit sinirina dayanir.
     *  - 32-bit fallback: crc32 ^ crc32(strrev) (uzay dar, kabul).
     */
    public static function hashString(string $s): int
    {
        if (PHP_INT_SIZE !== 8) {
            return crc32($s) ^ crc32(strrev($s));
        }
        if (strlen($s) <= self::CRC_THRESHOLD) {
            $hi = crc32(strrev($s));
            if ($hi >= 0x80000000) {
                $hi -= 0x100000000; // isaretli 32→64 genisletme
            }
            return ($hi << 32) | crc32($s);
        }
        /** @var array{1: int} $u */
        $u = unpack('q', hash('xxh64', $s, true));
        return $u[1];
    }

    /**
     * Float hash — uc tuzak birden cozulur:
     *  - NaN: (string) NAN PHP 8.5'ta E_WARNING uretirir; sabite duseriz.
     *  - -0.0 / 0.0: === esit, string temsilleri farkli ('-0' vs '0');
     *    $f === 0.0 kontrolu ikisini de yakalar => tek hash.
     *  - normal float: PHP 7.1+ round-trip garantili string temsili
     *    (locale'tan bagimsiz).
     */
    public static function hashFloat(float $f): int
    {
        // NaN tespiti: is_nan (PHPStan `!==` NaN idiyosunu reddeder; ayni
        // semantik, dilin kendi yardimcisi).
        if (is_nan($f)) {
            return self::NAN_HASH;
        }
        if ($f === 0.0) {
            return self::FZERO_HASH;
        }
        return self::hashString('f:' . $f);
    }

    /** 64-bit karistirici — shift/xor-only, tasma YOK (63-bit maske). */
    public static function mix(int $h, int $v): int
    {
        $h ^= $v;
        $h ^= $h >> 29;
        $h ^= ($h & 0xFFFFFFFF) << 31;   // 32 + 31 = 63 bit — tasmasiz
        $h ^= $h >> 17;
        return $h;
    }

    /** Avalanche son isi — shift/xor-only, tasma YOK. */
    public static function finalize(int $h): int
    {
        $h ^= $h >> 33;
        $h ^= ($h & 0x3FFFFFFFFFF) << 21; // 42 + 21 = 63 bit
        $h ^= $h >> 17;
        $h ^= ($h & 0x7FFFFFFFF) << 24;   // 39 + 24 = 63 bit
        $h ^= $h >> 29;
        return $h;
    }

    /**
     * Dizi hash'i — derinlik catlanimi (seen-set YOK, bkz. sinif dokuman).
     *
     * @param array<array-key, mixed> $a
     * @param bool $orderSensitive true: rolling + butce (===), false: tum XOR (==)
     */
    public static function hashArray(
        array $a,
        bool $orderSensitive,
        bool $identityObjects,
        int $depth = 0
    ): int {
        $n = count($a);
        if ($n === 0) {
            return self::EMPTY_ARR;
        }
        if (!$orderSensitive) {
            // == semantigi: TUM elemanlarin XOR'u (degismeli, sira bagimsiz).
            // O(n) bilincli: butce ilk-K orneklemesi iki esit dizide farkli
            // kume secer ve P4'u kirardi (P13 kilidi).
            $h = self::mix(0, $n);
            foreach ($a as $k => $v) {
                $h ^= self::entryHash($k, $v, false, $identityObjects, $depth);
            }
            return self::finalize($h);
        }
        // === semantigi: rolling + O(1) butce — ilk K + son giris.
        // SON GIRIS: array_key_last() salt-okunur, ayrirma YAPMAZ.
        // end()/reset() refcount>1 dizide O(n) kopya tetikler (B4 dersi).
        $budget = max(1, self::BUDGET >> $depth);
        $h = self::mix(0, $n);
        if ($n <= $budget) {
            foreach ($a as $k => $v) {
                $h = self::mix($h, self::entryHash($k, $v, true, $identityObjects, $depth));
            }
        } else {
            $i = 0;
            foreach ($a as $k => $v) {
                if ($i >= $budget) {
                    break;
                }
                $h = self::mix($h, self::entryHash($k, $v, true, $identityObjects, $depth));
                $i++;
            }
            $lk = array_key_last($a);
            $h = self::mix(
                $h,
                self::entryHash(
                    is_int($lk) ? $lk : (string) $lk,
                    $a[$lk],
                    true,
                    $identityObjects,
                    $depth
                )
            );
        }
        return self::finalize($h);
    }

    /**
     * Duz nesne hash'i (Equatable olmayan): sinif adi + public property'ler.
     * Private/protected property'ler GORULMEZ — Value esitligi de gormez
     * (get_object_vars cagri noktasi), tutarli; kalan fark cakismadir.
     */
    public static function hashPlainObject(
        object $o,
        bool $orderSensitive,
        bool $identityObjects,
        int $depth = 0
    ): int {
        $vars = get_object_vars($o);
        $n = count($vars);
        if (!$orderSensitive) {
            $h = self::mix(self::hashString('c:' . $o::class), $n);
            foreach ($vars as $k => $v) {
                $h ^= self::entryHash((string) $k, $v, false, $identityObjects, $depth);
            }
            return self::finalize($h);
        }
        $budget = max(1, self::BUDGET >> $depth);
        $h = self::mix(self::hashString('c:' . $o::class), $n);
        if ($n <= $budget) {
            foreach ($vars as $k => $v) {
                $h = self::mix($h, self::entryHash((string) $k, $v, true, $identityObjects, $depth));
            }
        } else {
            $i = 0;
            foreach ($vars as $k => $v) {
                if ($i >= $budget) {
                    break;
                }
                $h = self::mix($h, self::entryHash((string) $k, $v, true, $identityObjects, $depth));
                $i++;
            }
            $lk = array_key_last($vars);
            $h = self::mix(
                $h,
                self::entryHash((string) $lk, $vars[$lk], true, $identityObjects, $depth)
            );
        }
        return self::finalize($h);
    }

    /**
     * Herhangi bir degerin hash'i — comparer'larin ortak cekirdegi.
     * Equatable nesnelerde kullanicinin getHashCode()'una delege edilir.
     */
    public static function hashValue(
        mixed $v,
        bool $orderSensitive,
        bool $identityObjects,
        int $depth = 0
    ): int {
        if ($v instanceof EquatableInterface) {
            return $v->getHashCode();
        }
        if (is_int($v)) {
            return $v;
        }
        if (is_string($v)) {
            return self::hashString($v);
        }
        if (is_bool($v)) {
            return $v ? self::TRUE_HASH : self::FALSE_HASH;
        }
        if ($v === null) {
            return self::NULL_HASH;
        }
        if (is_float($v)) {
            return self::hashFloat($v);
        }
        if ($v instanceof \UnitEnum) {
            // Enum tekil instance: ayni case => ayni hash, her iki modda.
            return self::hashString('e:' . $v::class . '::' . $v->name);
        }
        if (is_array($v)) {
            if ($depth >= self::MAX_DEPTH) {
                return self::DEPTH_STOP;
            }
            return self::hashArray($v, $orderSensitive, $identityObjects, $depth);
        }
        if (is_object($v)) {
            if ($identityObjects) {
                return spl_object_id($v);
            }
            if ($depth >= self::MAX_DEPTH) {
                return self::DEPTH_STOP;
            }
            return self::hashPlainObject($v, $orderSensitive, $identityObjects, $depth);
        }
        if (is_resource($v)) {
            // Kaynak id'si close sonrasi yeniden kullanilabilir — spl_object_id
            // ile ayni dokumante risk; esitlik de === oldugu icin tutarli.
            return (int) $v;
        }
        throw new InvalidArgumentException('Value type could not be determined.', argumentName: 'v');
    }

    /** Bir (key, value) girisinin karma hash'i. */
    private static function entryHash(
        int|string $k,
        mixed $v,
        bool $orderSensitive,
        bool $identityObjects,
        int $depth
    ): int {
        $kh = is_int($k) ? $k : self::hashString('k:' . $k);
        $vh = self::hashValue($v, $orderSensitive, $identityObjects, $depth + 1);
        return self::mix($kh, $vh);
    }
}
