<?php

namespace Gek\Collections;

use Collator;
use Gek\Collections\Contracts\ComparableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Locale;

/**
 * Ordinal and culture-aware (ICU) object comparer.
 *
 * Comparison modes:
 * - ordinal:          plain PHP `<=>` for everything (byte comparison for
 *                     strings). Fastest, no locale involved.
 * - ordinalIgnoreCase: strings compared via mb_strtolower (language-neutral
 *                     fold); other types fall back to ordinal. 'I' == 'i'.
 * - culture:          ICU Collator for strings (.NET culture-aware string
 *                     comparison — the mode that makes Turkish ç/ğ/ı/i/ö/ş/ü
 *                     sort correctly); other types fall back to ordinal.
 * - invariant:        ICU Collator on the root ('und') locale.
 *
 * .NET equivalents:
 *   Comparer::ordinal()           ≈ Comparer<T>.Ordinal
 *   Comparer::ordinalIgnoreCase() ≈ StringComparer.OrdinalIgnoreCase
 *   Comparer::culture('tr')       ≈ Comparer<string>.Default (CurrentCulture)
 *   Comparer::invariant()         ≈ Comparer<string>.InvariantCulture
 *
 * The constructor `new Comparer('tr')` remains available and is equivalent
 * to `Comparer::culture('tr')` (backward-compatible).
 *
 * @api
 */
class Comparer implements ComparerInterface
{

    private const MODE_ORDINAL         = 0;
    private const MODE_ORDINAL_IC      = 1;
    private const MODE_CULTURE         = 2;

    protected int $mode;

    protected ?Collator $collator = null;

    #region ctor

    /**
     * @param string|null $culture BCP-47 tag ('tr', 'de', ...). Creates a
     *                             culture-aware comparer (Collator).
     */
    public function __construct( ?string $culture = null )
    {
        $this->mode = self::MODE_CULTURE;
        $this->collator = new Collator($culture ?? Locale::getDefault());
    }

    #endregion ctor

    #region factory methods

    /**
     * Ordinal comparer: `<=>` for scalars, byte (strcmp) comparison for
     * strings. No locale, no case folding — the fastest mode.
     *
     * @return self
     * @api
     */
    public static function ordinal(): self
    {
        $c = new self(null);
        $c->mode = self::MODE_ORDINAL;
        $c->collator = null;
        return $c;
    }

    /**
     * Ordinal case-insensitive comparer: strings via mb_strtolower
     * (language-neutral fold), everything else ordinal.
     *
     * @return self
     * @api
     */
    public static function ordinalIgnoreCase(): self
    {
        $c = new self(null);
        $c->mode = self::MODE_ORDINAL_IC;
        $c->collator = null;
        return $c;
    }

    /**
     * Culture-aware string comparer (ICU Collator).
     *
     * Strings use the Collator for $culture (Turkish ç/ğ/ı/i/ö/ş/ü order
     * under 'tr'); other types fall back to ordinal rules. This is the
     * mode .NET's `Comparer<string>.Default` represents.
     *
     * @param string|null $culture BCP-47 tag ('tr', 'de', ...); null = platform default
     * @return self
     * @api
     */
    public static function culture(?string $culture = null): self
    {
        return new self($culture);
    }

    /**
     * Invariant (root 'und') culture comparer: stable ordering that does
     * not depend on the platform's default locale.
     *
     * SINGLETON (F.20d-2b): the cached instance is load-bearing identity.
     * SortedSet/SortedDictionary default to this comparer, and both the
     * set-operation fast path (`comparersAreEqual`: `===`) and Value
     * equality (DECISIONS 2.16 REVIZYON, madde 2: CMP tarafi `===`)
     * compare comparers by identity — a fresh instance per call made two
     * DEFAULT-constructed Sorted* collections unequal and silently
     * disabled the fast path. Collator is protected with no setters, so
     * the shared instance carries no mutation surface.
     *
     * @return self
     * @api
     */
    public static function invariant(): self
    {
        static $invariant = null;
        if ($invariant === null) {
            $invariant = new self('und');
        }
        return $invariant;
    }

    /**
     * Wraps a plain callable into a ComparerInterface.
     *
     * Convenience factory mirroring .NET's Comparer<T>.Create(Comparison<T>).
     * The callable receives ($a, $b) and must return an int (negative / zero /
     * positive). The result is NOT serializable (see CallableComparer).
     *
     * @param callable(mixed, mixed): int $comparison
     * @return CallableComparer
     * @api
     */
    public static function createFromCallable(callable $comparison): CallableComparer
    {
        return new CallableComparer($comparison);
    }

    /**
     * Normalizes an ordering comparer input to a ComparerInterface instance.
     *
     * Wrapping priority (DECISIONS 2.11 — order is load-bearing):
     *   1. null            -> $default (the caller's fallback comparer).
     *   2. ComparerInterface -> returned AS-IS.
     *   3. callable        -> wrapped in CallableComparer.
     *
     * Step 2 MUST precede step 3: an object implementing ComparerInterface
     * also implements __invoke and is therefore callable. Checking is_callable
     * first would needlessly wrap a real comparer in a CallableComparer.
     *
     * @param ComparerInterface|callable|null $comparer
     * @param ComparerInterface $default used when $comparer is null
     * @return ComparerInterface
     */
    public static function normalize(ComparerInterface|callable|null $comparer, ComparerInterface $default): ComparerInterface
    {
        if ($comparer === null) {
            return $default;
        }
        if ($comparer instanceof ComparerInterface) {
            return $comparer;
        }
        return new CallableComparer($comparer);
    }

    #endregion factory methods

    #region ComparerInterface

    /**
     * Compares $a and $b.
     *
     * - `===` shortcut first (zero cost, catches the common case).
     * - null ordering: null sorts before every non-null value.
     * - strings: mode-dependent (ordinal / lower-fold / Collator).
     * - ComparableInterface: delegates to compareTo() ($a first, then $b
     *   negated — relies on the antisymmetry contract of that interface).
     * - fallback: PHP's native `<=>` operator, left as-is by design.
     *
     * The `<=>` fallback reproduces PHP's own comparison semantics, including
     * its rough edges, which are documented rather than patched:
     *   - Two objects of DIFFERENT classes compare as `1` (PHP's
     *     ZEND_UNCOMPARABLE); ordering is then unstable. ComparableInterface
     *     is the escape hatch: implement it to opt out of this fallback.
     *   - Enums are not comparable via `<=>` (always `1`); compare their
     *     values, or wrap them in a ComparableInterface.
     *   - Numeric strings compare numerically ("007" <=> 7 is 0).
     *   - NAN is not special-cased (PHP's own documented limitation).
     *
     * @param mixed $a
     * @param mixed $b
     * @return int Negative when $a < $b, zero when equal, positive when $a > $b
     */
    #[\Override]
    public function compare(mixed $a, mixed $b): int
    {
        if ($a === $b) {
            return 0;
        }
        if ($a === null) {
            return -1;
        }
        if ($b === null) {
            return 1;
        }

        if ($this->mode === self::MODE_ORDINAL_IC) {
            if (is_string($a) && is_string($b)) {
                return strcmp(mb_strtolower($a), mb_strtolower($b));
            }
        } elseif ($this->mode === self::MODE_CULTURE && $this->collator !== null) {
            if (is_string($a) && is_string($b)) {
                return $this->collator->compare($a, $b);
            }
        }

        if ($a instanceof ComparableInterface) {
            return $a->compareTo($b);
        }

        if ($b instanceof ComparableInterface) {
            return -$b->compareTo($a);
        }

        // Eski halde `($a < $b) ? -1 : 1` kullaniliyordu; bu da 1 vs 1.0
        // gibi sayisal esitlikleri yakalayamiyordu (=== strict, < false).
        // <=> operatoru int/float/string karisik karsilastirmayi dogru yapar.
        return $a <=> $b;
    }

    #[\Override]
    public function __invoke(mixed $a, mixed $b): int
    {
        return $this->compare($a, $b);
    }

    #endregion ComparerInterface

    /**
     * Platform default culture comparer (singleton).
     *
     * @return self
     */
    public static function Default():self{
        static $def = null;
        if($def === null){
            $def = self::culture();
        }
        return $def;
    }
}
