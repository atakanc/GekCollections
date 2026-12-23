<?php

declare(strict_types=1);

namespace Gek\Collections\Contracts;

/**
 * Declares a natural ordering for instances of a class.
 *
 * IMPORTANT — this interface does NOT affect PHP's comparison operators.
 * PHP has no language-level comparison hook: the `Comparable` RFC was never
 * voted on, there is no `__compare` magic method, and the engine's object
 * compare handler (zend_std_compare_objects) never checks for an interface.
 * Consequently `==`, `<`, `>` and `<=>` ignore this interface entirely.
 *
 * The ONLY thing that honours it is Gek\Collections' own Comparer: when a
 * Comparer encounters a value implementing this interface it delegates to
 * compareTo() instead of falling back to PHP's `<=>`. This mirrors how .NET's
 * Comparer.Default honours IComparable — in .NET too, the runtime does not
 * treat IComparable specially; only Comparer does.
 *
 * Contract for implementers:
 *   1. Antisymmetry: $a->compareTo($b) must be the sign-inverse of
 *      $b->compareTo($a). The Comparer relies on this: when only $b is
 *      comparable it returns -$b->compareTo($a).
 *   2. Transitivity: if a==b and b==c then a==c. Returning 0 for values that
 *      are not truly equal silently corrupts hash-based collections (a==b,
 *      b==c, a!=c loses entries in HashSet/Dictionary).
 *   3. Foreign types: when $other is of an unrelated type, do NOT return 0.
 *      Either return a well-defined ordering or throw. Returning 0 breaks
 *      transitivity (rule 2).
 *
 * @api
 */
interface ComparableInterface
{
    /**
     * Compares this instance to $other.
     *
     * @param mixed $other the value to compare against
     * @return int negative when $this < $other, zero when equal, positive when greater
     *
     * @see ComparableInterface for the antisymmetry / transitivity contract.
     */
    public function compareTo(mixed $other): int;
}
