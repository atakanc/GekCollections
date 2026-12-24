<?php

declare(strict_types=1);

namespace Gek\Collections;

use Collator;
use Gek\Collections\Contracts\ComparableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Utils\IntlSupport;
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

    /**
     * Culture tag: the Collator itself is NOT
     * serializable ("Serialization of 'Collator' is not allowed"), so the
     * tag is kept as the serializable source of truth and the Collator is
     * rebuilt on wake. `null` = platform default locale.
     *
     * @var string|null
     */
    protected ?string $culture = null;

    #region ctor

    /**
     * @param string|null $culture BCP-47 tag ('tr', 'de', ...). Creates a
     *                             culture-aware comparer (Collator).
     *                             null = platform default locale.
     *
     * the Collator is NOT built here (lazy — see collator()). An
     * explicit $culture is still rejected eagerly, because a culture tag is
     * a promise that ICU exists. Passing null stays cheap: this is the path
     * `ordinal()`/`ordinalIgnoreCase()` reuse, and those modes must work on
     * a runtime without intl.
     *
     * @throws \Gek\Collections\Exceptions\NotSupportedException when $culture
     *         is given but intl is not loaded.
     */
    public function __construct( ?string $culture = null )
    {
        $this->mode = self::MODE_CULTURE;
        $this->culture = $culture;
        if ($culture !== null) {
            IntlSupport::requireIntl('Culture-aware comparison');
        }
    }

    #endregion ctor

    #region factory methods

    /**
     * Ordinal comparer: `<=>` for scalars, byte (strcmp) comparison for
     * strings. No locale, no case folding — the fastest mode.
     *
     * SINGLETON: like invariant(), the cached instance is load-bearing
     * identity. Ordinal is the library's DEFAULT ordering, and both the
     * set-operation fast path (`comparersAreEqual`: `===`) and Value equality
     * compare comparers by identity — a fresh instance per call would make two
     * default-constructed Sorted* collections unequal and silently disable the
     * fast path. Ordinal carries no Collator and no setters, so the shared
     * instance has no mutation surface.
     *
     * WHY ORDINAL IS THE DEFAULT (user decision 23.12.2026): the library
     * mirrors .NET naming, but PHP has no always-present, always-identical
     * culture layer the way .NET does — ICU is an optional extension and even
     * its root ('und') collation varies with the linked ICU version. Byte
     * ordering is the only comparison that behaves the same on every runtime
     * the package installs on, so it is the honest default. Culture-aware
     * ordering remains fully available via culture()/invariant().
     *
     * @return self
     * @api
     */
    public static function ordinal(): self
    {
        static $ordinal = null;
        if ($ordinal === null) {
            $ordinal = new self(null);
            $ordinal->mode = self::MODE_ORDINAL;
        }
        return $ordinal;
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
        // Eager guard: unlike the constructor, this factory ALWAYS produces a
        // Collator-backed comparer — even for null, which resolves to the
        // platform default locale via Locale::getDefault() (also ICU).
        IntlSupport::requireIntl('Culture-aware comparison');
        return new self($culture);
    }

    /**
     * Invariant (root 'und') culture comparer: stable ordering that does
     * not depend on the platform's default locale.
     *
     * SINGLETON: the cached instance is load-bearing identity — the
     * set-operation fast path (`comparersAreEqual`: `===`) and Value equality
     * (CMP side `===`) compare comparers by identity, so a fresh instance per
     * call would make two identically-configured Sorted* collections unequal.
     * Collator is protected with no setters, so the shared instance carries no
     * mutation surface.
     *
     * NOTE: although 'und' looks fixed, ordering may still change with the ICU
     * version. Use ordinal() for fully platform-independent determinism; use
     * invariant()/culture() for alphabetic (case-insensitive) order.
     *
     * @return self
     * @api
     */
    /*
     * Gelistirici anlatti — invariant() (Türkçe).
     *
     * (kullanici karari 23.12.2026): bu metod bir zamanlar
     * SortedSet/SortedDictionary/PriorityQueue'nun VARSAYILANIYDI; varsayilan
     * artik ordinal(). invariant() hâlâ ICU 'und' kolasyonunu ister, yani
     * ext-intl gerektirir — 'und' etiketi bir ICU soz vermesidir.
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
     * Wrapping priority (— order is load-bearing):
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
        } elseif ($this->mode === self::MODE_CULTURE) {
            if (is_string($a) && is_string($b)) {
                // IntlSupport siniri: Collator::compare'in bildirim tipi yok
                // (int|false gorunuyor); false sizarsa cagri noktalarinda
                // sessiz "esit degil" yerine net hata alinir.
                return IntlSupport::collatorCompare($this->collator(), $a, $b);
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

    #region Serialization

    /**
     * Serializes the comparer as mode + culture tag. The Collator itself is
     * NOT serializable ("Serialization of 'Collator' is not allowed"), so the
     * serializable source of truth is the tag; the Collator is rebuilt on
     * wake.
     *
     * KNOWN BREAK: the `Comparer::invariant()` singleton identity is NOT
     * preserved across a round trip (the woken object is a fresh instance) —
     * the Sorted* fast path (`comparersAreEqual`: `===`) falls back to the
     * comparison path; CORRECTNESS is unaffected. Default collections do not
     * go through this path: thanks to the null-representation rule, the
     * default comparer is never written to the payload.
     *
     * @return array{m: int, c: string|null}
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    /*
     * Gelistirici anlatti — __serialize (Türkçe).
     *
     * Comparer ARTIK serilestirilebilir — kütüphanenin kendi yüzeyi
     * "özel karşılaştırıcı sınıfları serileştirilebilir olmalı" şartını
     * kendisi karşılamalıydı (önceki halde culture/invariant modlarında
     * `Serialization of 'Collator' is not allowed` patlıyordu; probe
     * f21_probe_collator.php).
     */
    public function __serialize(): array
    {
        return [
            'm' => $this->mode,
            'c' => $this->culture,
        ];
    }

    /**
     * Payload validation: mode must be 0/1/2 and culture must be
     * null|string, otherwise InvalidArgumentException. In MODE_CULTURE the
     * collator is rebuilt on wake; in ordinal modes it stays null.
     *
     * @param array<string, mixed> $data
     * @return void
     */
    public function __unserialize(array $data): void
    {
        if (
            !isset($data['m'])
            || !is_int($data['m'])
            || ($data['m'] !== self::MODE_ORDINAL
                && $data['m'] !== self::MODE_ORDINAL_IC
                && $data['m'] !== self::MODE_CULTURE)
            || !array_key_exists('c', $data)
            || ($data['c'] !== null && !is_string($data['c']))
        ) {
            throw new InvalidArgumentException(
                'Invalid serialized Comparer payload: expected ["m" => int 0..2, "c" => string|null].'
            );
        }
        $this->mode = $data['m'];
        $this->culture = $data['c'];
        /*
         * the Collator is rebuilt LAZILY (collator()), not here — so a
         * payload written on an intl machine can be read on one without intl;
         * the NotSupportedException surfaces on first string comparison
         * instead of during unserialize.
         */
        $this->collator = null;
    }

    /**
     * Lazily built ICU Collator for MODE_CULTURE.
     *
     * Single access point for the Collator: builds it on first use and raises
     * a NotSupportedException when intl is missing. Ordinal modes never reach
     * this method, which is what makes them intl-free.
     */
    private function collator(): Collator
    {
        if ($this->collator === null) {
            IntlSupport::requireIntl('Culture-aware comparison');
            $this->collator = new Collator($this->culture ?? Locale::getDefault());
        }
        return $this->collator;
    }

    #endregion Serialization

    /**
     * The library's DEFAULT comparer: ordinal (byte order).
     *
     * Result: `Default()` does NOT require intl. Callers who want a
     * culture-aware default pass `culture()` or `invariant()` explicitly.
     *
     * @return self the ordinal singleton (assertSame identity)
     * @api
     */
    /*
     * Gelistirici anlatti — Default() (Türkçe).
     *
     * (kullanıcı kararı 23.12.2026): bu metod eskiden `culture()`'e
     * devrediyordu (platform varsayılan locale, ICU). Varsayılan sıralama
     * ordinal'a alındı — gerekçe Comparer::ordinal() docblock'unda.
     */
    public static function Default():self{
        return self::ordinal();
    }
}
