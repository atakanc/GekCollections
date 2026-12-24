<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\GroupingInterface;
use Gek\Collections\Utils\HashEngine;
use Gek\Collections\Utils\SequenceHelper;

/**
 * VALUE equality comparer — the two ready-made comparers: the new type of
 * reference/value (EqualityComparer::value()). Content equality is REQUESTED
 * through the comparer; the collections themselves are NOT Equatable.
 *
 * Contract:
 *  - Scalar: === (strict). 1 and '1' are NOT equal; 0.0 and -0.0 ARE
 *    equal (===).
 *  - Closure: always identity. Even PHP `==` does not compare closures;
 *    get_object_vars(Closure) returns empty — structural comparison would
 *    have made DIFFERENT closures equal (the lab P8h lock caught this trap).
 *  - Resource: always identity (a resource id is reused after close).
 *  - Plain object: same class + same public property set + value equality
 *    (subjective). Private/protected fields are NOT compared (inaccessible;
 *    comparing them would only produce collisions, documented).
 *  - Array: same key set + value equality; INDEPENDENT OF ORDER
 *    (compatible with PHP 8.1+ array ==; probe Q2: == ignores order).
 *  - Enum: same case (===; singleton instance).
 *  - EquatableInterface ALWAYS wins (symmetric, same rule as Reference).
 *  - Cycle protection: if x (or y) is its own ancestor during comparison,
 *    it falls back to IDENTITY (x === y). Structural equality is NOT
 *    attempted on cyclic graphs — conservative and hash-consistent rule
 *    (equality is true only for the same object).
 *
 * Collections (AsEnumerableInterface + Traversable; gate widened — see the
 * GATE note): "in Value's eyes a collection is a PHP array in its own
 * foreach order". Equality = class equality + structural comparer equality
 * (when present) + element count + position-based subjective equality in
 * foreach order; in a dictionary (DictionaryInterface) (k,v) has TWO LEGS —
 * both key and value must pass equality. Stack/Queue are scanned in access
 * order. There is NO category equality (HashSet≡OrderedSet); different
 * classes are always false. Bucket-order sensitivity is DELIBERATE.
 *
 * GATE: the collection-branch entry condition is
 * `AsEnumerableInterface && \Traversable` — NOT `CollectionInterface`. An
 * identity-based gate silently excluded capable types that do not carry that
 * interface (Grouping, RangeIterator, PriorityQueue); on the plain-object
 * path get_object_vars does not see privates -> EVERY INSTANCE EQUAL EVERY
 * OTHER (a LIVE BUG; sibling scan). The gate must be CAPABILITY-based.
 *
 * EXPOSED-CONTRACT PRINCIPLE: equality sees the contract the type exposes
 * externally — foreach order + the identity leg DECLARED ON THE INTERFACE.
 * Dictionary: foreach already yields (k,v) -> two legs. Grouping: foreach
 * yields elements, the key is exposed via `GroupingInterface::getKey` ->
 * the key is also a leg. Hidden state does NOT enter equality: PriorityQueue
 * priorities are private and not readable on the interface -> priority
 * equality is not a subject (.NET PriorityQueue<T,TP> does not offer Equals
 * either). The principle generalizes the one sentence: "a collection is a
 * value equal to what it exposes".
 *
 * - Hash: full-range int; arrays are the XOR of all elements (commutative =
 *   order-independent), objects are class name + public property XOR;
 *   collections are class name + comparer tag + count + foreach order
 *   ROLLING (the equality itself is ordered). No budget is applied
 *   (correctness > speed; the depth cap still limits it to O(1)).
 *
 * @api
 */
/*
 * Gelistirici anlatti — ValueEqualityComparer (Türkçe).
 *
 * Koleksiyon kapi genisletmesi ve KAPI notu sinif docblock'unda EN
 * olarak ozetlendi; tam gelisme gecmisi (REVIZYON 22.10, S1/S2/S4
 * iptali, madde 68) faz arsivindedir.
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

        /*
         * Koleksiyon dali: koleksiyon
         * Value gozunde foreach sirasiyla dizidir. Duz-nesne yoluna DUSMEZ —
         * protected storage (ArrayList $innerArray, Stack $_array) get_object_vars
         * ile gorunmez ve butun ArrayList'leri esitlerdi (probe 22.10 CANLI BUG).
         * KAPI: AsEnumerableInterface + \Traversable. CollectionInterface
         * DEGIL — o arayuzu tasimayan AsEnumerable uygulayicilari (Grouping,
         * RangeIterator, PriorityQueue) duz-nesne yoluna dusup hep-esit oluyordu
         * (CANLI BUG kardes taramasi). CollectionInterface zaten
         * AsEnumerableInterface'ten turer, yani yeni kapi eskiini ICERIR:
         * 10 koleksiyonun davranisi BIREBIR korunur, 3 tip eklenir (13).
         * \Traversable sarti duruyor: AsEnumerableInterface bilincli olarak
         * IteratorAggregate'ten turemez; iterasyonu olmayan kullanici
         * tipi duz nesne yolunda kalir. Hash tarafi da ayni sartla dallanir
         * (senkron kilidi — HashEngine::hashValue).
         */
        if (
            $x instanceof AsEnumerableInterface && $y instanceof AsEnumerableInterface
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
     * Koleksiyon esitligi (bes madde; kapi, sayim
     * ayagi ve key ayagi guncellendi):
     *  1. sinif esitligi (kategori esitligi YOK),
     *  2. yapisal karsilastirici esitligi (varsa; yeni icat yok — mevcut
     *     kaliplar: EQ tarafi EqualityComparer::equals = sinif-kimligi,
     *     CMP tarafi === — SortedSet::comparersAreEqual semantigi),
     *  3. oge sayisi esitligi — YALNIZ Countable ise (Yol A): kapi
     *     AsEnumerableInterface oldugu icin count() sozlesmesi garanti DEGIL.
     *     Sayim O(1) KISAYOLDUR; Countable olmayan tipte uzunluk farkini walk
     *     yuruyuste yakalar (sonuc ayni, yalniz hiz farki). Tutarlilik
     *     sinif esitliginden gelir: 1. madde geregi esit nesneler ayni siniftir
     *     ve ayni sinif ya hep Countable'dir ya hic — dal iki tarafa ayni
     *     yonde isler.
     *  4. foreach sirasiyla pozisyon bazli ozinelemeli esitlik; sozlukte
     *     anahtar da ayaklidir (toArray DEGIL — foreach kaynagi, 4.2),
     *  5. Grouping'de KEY ayagi: grup tam da key ile
     *     tanimlanir ve getKey() GroupingInterface'in TEK metodu — yani key
     *     disa-verilmis kimliktir. Dictionary (k,v) kalibinin kizkardesidir,
     *     yeni icat degildir. Ayni icerikli farkli gruplarin distinct/except'te
     *     sessiz tekillmesini engeller.
     * Dongu korumasi: koleksiyonlar xStack/yStack'e yazilir; kendi atasiysa
     * identity'ye dusulur (dizi/nesne yoluyla ayni kural).
     *
     * @param \Traversable<mixed, mixed> $x
     * @param \Traversable<mixed, mixed> $y
     * @param array<int,true> $xStack
     * @param array<int,true> $yStack
     */
    private function eqCollection(\Traversable $x, \Traversable $y, array $xStack, array $yStack): bool
    {
        if ($x::class !== $y::class) {
            return false;
        }
        if (!$this->structuralComparerIsEqual($x, $y)) {
            return false;
        }
        // Sayim kisayolu (Yol A) — bkz. .
        if ($x instanceof \Countable && $y instanceof \Countable && $x->count() !== $y->count()) {
            return false;
        }
        $xid = spl_object_id($x);
        $yid = spl_object_id($y);
        if (isset($xStack[$xid]) || isset($yStack[$yid])) {
            return $x === $y;
        }
        $xStack[$xid] = true;
        $yStack[$yid] = true;
        if ($x instanceof GroupingInterface && $y instanceof GroupingInterface) {
            /*
             * KEY ayagi (sonrasi): grup tam da key ile
             * tanimlanir. Stack yazildiktan SONRA kontrol edilir ki key'in
             * kendi icinde donen yapi tasimasi hâlinde dongu korumasi aktif
             * kalsin (Dictionary ayagi da walk icinde, yani ayni noktada).
             * $y ayagi: sinif esitligi usten garanti ($x::class === $y::class),
             * ama flow analizi bunu gormez — $y->getKey() icin daraltma sart.
             */
            if (!$this->eq($x->getKey(), $y->getKey(), $xStack, $yStack)) {
                unset($xStack[$xid], $yStack[$yid]);
                return false;
            }
        }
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
     * Yapisal karsilastirici esitligi (maddesi 2).
     * Okuyucu: HashEngine::structuralComparerOf (dagiliminin tek
     * kod karsiligi — esitlik ve hash ayni kaynaktan okur, senkron kilidi).
     * EQ tarafi: EqualityComparer::equals → sinif-kimligi (iki default
     * singleton → true; HashSet::equalityComparersAreEqual kalibi).
     * CMP tarafi: === (iki CallableComparer sinifca ayni ama farkli closure
     * tasiyabilir; SortedSet::comparersAreEqual kalibi).
     * Yan sonuc BILINCLI: ayni icerikli ama baska comparer instance'iyla
     * kurulmus Sorted* false — ctor'da tek karsilastirici "comparer kimliktir".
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
