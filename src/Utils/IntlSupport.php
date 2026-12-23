<?php

declare(strict_types=1);

namespace Gek\Collections\Utils;

use Gek\Collections\Exceptions\NotSupportedException;

/**
 * ext-intl feature gate (F.30).
 *
 * The library is usable WITHOUT the intl extension for everything that does
 * not need ICU: hash-based collections, ordinal comparison, ordinal
 * case-insensitive comparison, and encoding-aware string helpers. ICU is
 * required only for culture-aware comparison/sorting (`Collator`) and
 * culture-aware case conversion (`Transliterator`).
 *
 * Instead of a bare `Error: Class "Collator" not found` on machines without
 * intl, every ICU-backed entry point routes through this class and raises a
 * `NotSupportedException` that names the missing capability and the way to
 * enable it.
 *
 * DECISIONS 8 REVIZYON (F.30): "ext-intl is optional" means exactly this —
 * optional for the ordinal/hash surface, mandatory for the culture-aware
 * surface. There is deliberately NO non-ICU fallback for culture ordering:
 * silently sorting differently depending on installed extensions would break
 * cross-platform ordering determinism (DECISIONS 3.x), which is worse than a
 * clear exception.
 *
 * @internal Motor yardimcisi — kullaniciya karsi API sozlesmesi tasimaz;
 *           yalniz available()/requireIntl() cagrisi haricinde tuketilmemeli.
 */
final class IntlSupport
{

    /**
     * @codeCoverageIgnore Yardimci sinif — orneklenmez.
     */
    private function __construct()
    {
    }

    /**
     * Is the ICU surface usable in this runtime?
     *
     * Checks the extension AND the class: a custom PHP build can ship intl
     * without the Collator class, and `extension_loaded()` alone would then
     * report a capability that fatals on first use.
     */
    public static function available(): bool
    {
        return \extension_loaded('intl') && \class_exists(\Collator::class);
    }

    /**
     * Guards an ICU-backed code path.
     *
     * @param string $feature Human-readable name of the capability being
     *                        attempted, e.g. 'Culture-aware comparison'.
     * @return void
     * @throws NotSupportedException when intl is not available.
     */
    public static function requireIntl(string $feature): void
    {
        if (self::available()) {
            return;
        }

        throw new NotSupportedException(
            $feature . ' requires the intl extension (ICU), which is not loaded. '
            . 'Install/enable ext-intl to use culture-aware comparison and sorting; '
            . 'ordinal comparers and hash-based collections work without it.'
        );
    }
}
