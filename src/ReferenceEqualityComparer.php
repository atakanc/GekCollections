<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Utils\HashEngine;

/**
 * REFERENCE equality comparer — the corrected version of
 * (EqualityComparer::reference()); replaces the old
 * DefaultEqualityComparer (Q-4=B1).
 *
 * Contract:
 *  - Equality = === (identity). Objects compare by reference, arrays by
 *    PHP === semantics (order + key + object identity), scalars strictly.
 *  - EquatableInterface ALWAYS wins — SYMMETRIC (B2): if x or y is
 *    Equatable, delegate to the user. The old B1 (one-way) equality locked
 *    in asymmetric equality (probe 20.10: EqObj vs plain true, reverse
 *    false) — it also broke the hash contract.
 *  - Hash: full-range int, no mask. Object => spl_object_id.
 *  - 0.0 / -0.0: === equal => ONE hash (a LIVE BUG in the old Default:
 *    the (string) representations '-0'/'0' produced different hashes ->
 *    double keys in Dictionary/HashSet).
 *
 * USER CONTRACT: Equatable.equals() may return true only for objects that
 * are consistent with getHashCode(); otherwise the "equal but different
 * hash" violation is the user's own (the same as the .NET
 * Equals/GetHashCode contract).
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
        // B2: simetrik Equatable devri.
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
