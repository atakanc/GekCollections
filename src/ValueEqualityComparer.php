<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Utils\HashEngine;
use Gek\Collections\Utils\SequenceHelper;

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
 *  - Koleksiyon (CollectionInterface, F.20d-2b / madde 2.16 REVIZYON 22.10):
 *    "Value gozunde koleksiyon, kendi foreach sirasiyla bir PHP dizisidir".
 *    Esitlik = sinif esitligi + yapisal karsilastirici esitligi (varsa) +
 *    ogе sayisi + foreach sirasiyla pozisyon bazli ozinelemeli esitlik;
 *    sozlukte (DictionaryInterface) (k,v) IKI AYAKLI — anahtar da deger de
 *    esitlikten gecmeli (foreach anahtari object tasiyabilir, probe 22.10).
 *    Stack/Queue erisim sirasiyla taranir (4.2 ucuncu kurali). Kategori
 *    esitligi (HashSet≡OrderedSet) YOKTUR — S1/S2/S4 iptal; farkli sinif
 *    daima false. Kova-sirasi hassasiyeti BILINCLI: HashSet↔HashSet ekleme
 *    sirasi farkliysa false dönebilir (kume semantiginin evi Enumerable).
 *  - Hash: tam aralik int; dizi tum elemanlarin XOR'u (degismeli = sira
 *    bagimsiz), nesne sinif adi + public property XOR'u; koleksiyon sinif
 *    adi + karsilastirici etiketi + sayi + foreach sirasiyla ROLLING
 *    (esitligin kendisi sirali, 2.16 REVIZYON). Butce UYGULANMAZ
 *    (dogruluk > hiz; derinlik tavani yine O(1) sinir getirir).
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

        // Koleksiyon dali (F.20d-2b, madde 2.16 REVIZYON 22.10): koleksiyon
        // Value gozunde foreach sirasiyla dizidir. Duz-nesne yoluna DUSMEZ —
        // protected storage (ArrayList $innerArray, Stack $_array) get_object_vars
        // ile gorunmez ve butun ArrayList'leri esitlerdi (probe 22.10 CANLI BUG).
        // \Traversable sartt: CollectionInterface'te iterasyon sozlesmesi YOK
        // (AsEnumerableInterface bilincli olarak IteratorAggregate'ten turemez);
        // somut 10 tipin hepsi uygular (madde 4.1). Iterasyonu olmayan
        // kullanici CollectionInterface'i eski yolunda kalir (duz nesne) —
        // hash tarafi da ayni sartla dallanir, senkron korunur.
        if (
            $x instanceof CollectionInterface && $y instanceof CollectionInterface
            && $x instanceof \Traversable && $y instanceof \Traversable
        ) {
            return $this->eqCollection($x, $y, $xStack, $yStack);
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
     * Koleksiyon esitligi (madde 2.16 REVIZYON 22.10, bes madde):
     *  1. sinif esitligi (kategori esitligi YOK),
     *  2. yapisal karsilastirici esitligi (varsa; yeni icat yok — mevcut
     *     kaliplar: EQ tarafi EqualityComparer::equals = sinif-kimligi,
     *     CMP tarafi === — SortedSet::comparersAreEqual semantigi),
     *  3. oge sayisi esitligi (count — Countable),
     *  4. foreach sirasiyla pozisyon bazli ozinelemeli esitlik; sozlukte
     *     anahtar da ayaklidir (toArray DEGIL — foreach kaynagi, 4.2).
     * Dongu korumasi: koleksiyonlar xStack/yStack'e yazilir; kendi atasiysa
     * identity'ye dusulur (dizi/nesne yoluyla ayni kural).
     *
     * @param CollectionInterface<mixed>&\Traversable<mixed, mixed> $x
     * @param CollectionInterface<mixed>&\Traversable<mixed, mixed> $y
     * @param array<int,true> $xStack
     * @param array<int,true> $yStack
     */
    private function eqCollection(CollectionInterface $x, CollectionInterface $y, array $xStack, array $yStack): bool
    {
        if ($x::class !== $y::class) {
            return false;
        }
        if (!$this->structuralComparerIsEqual($x, $y)) {
            return false;
        }
        if ($x->count() !== $y->count()) {
            return false;
        }
        $xid = spl_object_id($x);
        $yid = spl_object_id($y);
        if (isset($xStack[$xid]) || isset($yStack[$yid])) {
            return $x === $y;
        }
        $xStack[$xid] = true;
        $yStack[$yid] = true;
        if ($x instanceof DictionaryInterface) {
            // (k,v) iki ayakli: foreach anahtari object tasiyabilir (probe
            // 22.10) — anahtar ayağı degerle ayni ozinelemeli esitlik.
            $ok = SequenceHelper::walk(
                $x,
                $y,
                fn(mixed $vx, mixed $vy, mixed $kx, mixed $ky): bool => $this->eq($kx, $ky, $xStack, $yStack)
                    && $this->eq($vx, $vy, $xStack, $yStack)
            );
        } else {
            $ok = SequenceHelper::walk(
                $x,
                $y,
                fn(mixed $vx, mixed $vy): bool => $this->eq($vx, $vy, $xStack, $yStack)
            );
        }
        unset($xStack[$xid], $yStack[$yid]);
        return $ok;
    }

    /**
     * Yapisal karsilastirici esitligi (madde 2.16 REVIZYON 22.10 maddesi 2).
     * Okuyucu: HashEngine::structuralComparerOf (madde 2.2 dagiliminin tek
     * kod karsiligi — esitlik ve hash ayni kaynaktan okur, senkron kilidi).
     * EQ tarafi: EqualityComparer::equals → sinif-kimligi (iki default
     * singleton → true; HashSet::equalityComparersAreEqual kalibi).
     * CMP tarafi: === (iki CallableComparer sinifca ayni ama farkli closure
     * tasiyabilir; SortedSet::comparersAreEqual kalibi).
     * Yan sonuc BILINCLI: ayni icerikli ama baska comparer instance'iyla
     * kurulmus Sorted* false — madde 2.2 "comparer kimliktir".
     */
    private function structuralComparerIsEqual(object $x, object $y): bool
    {
        $cx = HashEngine::structuralComparerOf($x);
        $cy = HashEngine::structuralComparerOf($y);
        if ($cx === null || $cy === null) {
            // Karsilastirici yuzeyi olmayan tip (2.2 dagilimi: liste/kisitli
            // tipler). Tarihci olarak ayni sinifin iki varsayilan ornegi
            // esitti; yuzey yoksa karsilastirilacak kimlik de yok.
            return $cx === $cy;
        }
        if ($cx instanceof EqualityComparerInterface) {
            return $cx->equals($cy);
        }
        return $cx === $cy;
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
