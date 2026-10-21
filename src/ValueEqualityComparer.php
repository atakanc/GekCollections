<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Utils\HashEngine;

/**
 * VALUE esitlik karsilastirici — madde 2.16'nin yeni tipi
 * (EqualityComparer::value()). Icerik esitligi comparer uzerinden ISTENIR;
 * koleksiyonlarin kendisi Equatable DEGILDIR (madde 10.40).
 *
 * Sozlesme:
 *  - Scalar: === (strict). 1 ile '1' ESIT DEGIL; 0.0 ile -0.0 ESIT (===).
 *  - Closure: daima identity. PHP `==` bile closure'lari karsilastirmaz;
 *    get_object_vars(Closure) bos doner — yapisal karsilastirma FARKLI
 *    closure'lari esitlerdi (lab P8h kilidi bu tuzağı yakaladi).
 *  - Resource: daima identity (kaynak id'si close sonrasi yeniden kullanilir).
 *  - Duz nesne: ayni sinif + ayni public property kumesi + deger esitligi
 *    (oznelemeli). Private/protected alanlar karsilastirilMAZ (erisilemez;
 *    bu yalnizca cakisma uretir, dokumante).
 *  - Dizi: ayni anahtar kumesi + deger esitligi; SIRADAN BAGIMSIZ
 *    (PHP 8.1+ array == ile uyumlu; probe Q2: == siraya bakmiyor).
 *  - Enum: ayni case (===; tekil instance).
 *  - EquatableInterface HER ZAMAN ezer (simetrik, Reference ile ayni kural).
 *  - Dongu korumasi: karsilastirmada x (veya y) kendi atasiysa IDENTITY'ye
 *    dusulur (x === y). Yapisal esitlik dongulu graflarda DENENMEZ —
 *    muhafazakar ve hash-tutarli kural (esitlik yalniz ayni nesnede true).
 *  - Hash: tam aralik int; dizi tum elemanlarin XOR'u (degismeli = sira
 *    bagimsiz), nesne sinif adi + public property XOR'u. Butce UYGULANMAZ
 *    (dogruluk > hiz; derinlik tavani yine O(1) sinir getirir).
 *
 * Koleksiyon-kategorisi esitlik dallari (S1/S2/S4) ayri fazda ekleniyor
 * (F.20d-2); bu sinif su an skaler/dizi/nesne/enum/closure/resource ayaklarini
 * tasir (lab kapisi: 4719 OK / 0 FAIL).
 *
 * @api
 */
final class ValueEqualityComparer extends EqualityComparer
{
    #region EqualityComparerInterface

    /**
     * @param mixed $x
     * @param mixed $y
     * @return bool
     */
    #[\Override]
    public function equalsObjects(mixed $x, mixed $y): bool
    {
        return $this->eq($x, $y, [], []);
    }

    /**
     * @param mixed $x
     * @param mixed $y
     * @return bool
     */
    #[\Override]
    public function __invoke(mixed $x, mixed $y): bool
    {
        return $this->equalsObjects($x, $y);
    }

    /**
     * @param mixed $obj
     * @return int
     */
    #[\Override]
    public function getHashCodeObject(mixed $obj): int
    {
        // orderSensitive=false : dizi == semantigi (sira onemsiz, XOR).
        // identityObjects=false: nesne => sinif + property hash'i.
        return HashEngine::hashValue($obj, false, false);
    }

    #endregion EqualityComparerInterface

    #region internals

    /**
     * @param array<int,true> $xStack
     * @param array<int,true> $yStack
     */
    private function eq(mixed $x, mixed $y, array $xStack, array $yStack): bool
    {
        // Equatable devri (simetrik) — en ustte, her iki modda ayni.
        if ($x instanceof EquatableInterface) {
            return $x->equals($y);
        }
        if ($y instanceof EquatableInterface) {
            return $y->equals($x);
        }

        // Hiz aynilik: ayni referans / ayni scalar.
        if ($x === $y) {
            return true;
        }

        // Closure ve resource: daima identity. === yukarida elendi → false.
        // (Closure'un public property'si yok; yapisal yola birakilirsa iki
        // farkli closure ESIT sayilir — P8h kilidi.)
        if ($x instanceof \Closure || $y instanceof \Closure) {
            return false;
        }
        if (is_resource($x) || is_resource($y)) {
            return false;
        }

        if (is_array($x) && is_array($y)) {
            if (count($x) !== count($y)) {
                return false;
            }
            foreach ($x as $k => $v) {
                if (!array_key_exists($k, $y)) {
                    return false;
                }
                if (!$this->eq($v, $y[$k], $xStack, $yStack)) {
                    return false;
                }
            }
            return true;
        }

        if (is_object($x) && is_object($y)) {
            if ($x instanceof \UnitEnum || $y instanceof \UnitEnum) {
                return false; // === yukarida elendi; farkli case.
            }
            if ($x::class !== $y::class) {
                return false;
            }
            // Dongu korumasi: ata ise identity'ye dus (hash ile tutarli).
            $xid = spl_object_id($x);
            $yid = spl_object_id($y);
            if (isset($xStack[$xid]) || isset($yStack[$yid])) {
                return $x === $y;
            }
            $xStack[$xid] = true;
            $yStack[$yid] = true;
            $ok = $this->eqProps($x, $y, $xStack, $yStack);
            unset($xStack[$xid], $yStack[$yid]);
            return $ok;
        }

        // Farkli tipler, scalar uyusmazliklari: strict.
        return false;
    }

    /**
     * @param array<int,true> $xStack
     * @param array<int,true> $yStack
     */
    private function eqProps(object $x, object $y, array $xStack, array $yStack): bool
    {
        $vx = get_object_vars($x);
        $vy = get_object_vars($y);
        if (count($vx) !== count($vy)) {
            return false;
        }
        foreach ($vx as $k => $v) {
            if (!array_key_exists($k, $vy)) {
                return false;
            }
            if (!$this->eq($v, $vy[$k], $xStack, $yStack)) {
                return false;
            }
        }
        return true;
    }

    #endregion internals
}
