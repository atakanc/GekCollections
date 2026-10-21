<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Utils\HashEngine;

/**
 * REFERENCE esitlik karsilastirici — kutuphanenin varsayilan esitliginin
 * (madde 2.16: EqualityComparer::reference()) duzeltilmis hali; eski
 * DefaultEqualityComparer'in (Q-4=B1) yerini alir.
 *
 * Sozlesme:
 *  - Esitlik = === (kimlik). Nesneler referans, diziler PHP === semantigi
 *    (sira + anahtar + nesne kimligi), scalar'lar strict.
 *  - EquatableInterface HER ZAMAN ezer — SIMETRIK (B2): x veya y Equatable
 *    ise kullaniciya delege. Eski B1 (tek yonlu) esitligi asimetrik kiliyordu
 *    (probe 20.10: EqObj vs plain true, tersi false) — hash sozlesmesini de
 *    kırıyordu.
 *  - Hash: tam aralik int, maske yok (madde 2.16). Nesne => spl_object_id.
 *  - 0.0 / -0.0: === esit => TEK hash (eski Default'ta CANLI BUG: (string)
 *    temsilleri '-0'/'0' farkli hash → Dictionary/HashSet'te çift anahtar).
 *
 * KULLANICI SOZLESMESI (madde 10.40): Equatable.equals() yalnizca
 * getHashCode() ile tutarli oldugu nesneler icin true donebilir; aksi halde
 * "esit ama farkli hash" kirilmasi kullanicinin kendi ihlalidir (.NET
 * Equals/GetHashCode sozlesmesinin aynisi).
 *
 * @api
 */
final class ReferenceEqualityComparer extends EqualityComparer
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
        // B2: simetrik Equatable devri (madde 2.16).
        if ($x instanceof EquatableInterface) {
            return $x->equals($y);
        }
        if ($y instanceof EquatableInterface) {
            return $y->equals($x);
        }
        return $x === $y;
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
        // orderSensitive=true : dizi === semantigi (sira onemli, rolling).
        // identityObjects=true: nesne => spl_object_id.
        return HashEngine::hashValue($obj, true, true);
    }

    #endregion EqualityComparerInterface
}
