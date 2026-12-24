<?php

declare(strict_types=1);

namespace Gek\Collections\Utils;

use Gek\Collections\Exceptions\InvalidOperationException;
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
 * Bu sinif ayni zamanda ICU cagri siniridir: `Collator`'dan deger alan her
 * yol buradan gecer (collatorCompare/collatorSortKey).
 *
 * SEBEP — `false` sozlesmenin bir parcasi, benim icat ettigim bir risk
 * degil: PHP'nin ic stub'lari `Collator::compare(): int|false` ve
 * `Collator::getSortKey(): string|false` bildirir (olculdu — bir subclass
 * bu imzayi bozarak tanimladiginda PHP "should either be compatible with
 * Collator::compare(string, string): int|false" Deprecated uyarisi veriyor).
 * Reflection bunu `hasReturnType() === false` olarak raporluyor, yani
 * language-level bildirim yok ama internal sozlesme var; statik analiz de
 * `int|false` goruyor.
 *
 * Gercek ICU'nun bu yollarda false dondurdugunu hicbir kosulda
 * uretemedim (olculdu: gecersiz locale'de bile compare -1, getSortKey
 * string dondurdu). Ama sozlesme false'u serbest birakiyor ve `false`
 * sizarsa hasar sessiz: `compare(...) === 0` degerlendirmesi "esit degil"
 * olur, hash ile esitlik ayni yonde kirilmaz — yani veri hatasi exception
 * olmadan yasamaya devam eder. Burada net hataya cevrilir.
 *
 * Tek noktada sarmalamak, ICU'ya giden her yolun bu kontrolu atlamamasini
 * saglar; uc ayri yerde `is_int`/`is_string` daraltmasi kopyalamak yerine.
 *
 * @internal Motor yardimcisi — kullaniciya karsi API sozlesmesi tasimaz;
 *           tuketim available()/requireIntl()/collatorCompare()/
 *           collatorSortKey() ile sinirli.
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

    /**
     * `Collator::compare()` icin tip-guvenli sinir.
     *
     * ICU'nun bildirim tipi yok; `false` sizarsa cagri noktalarinda `=== 0`
     * degerlendirmesi sessizce "esit degil" sonucuna duser ve hash/equality
     * sozlesmesi kirilir. Burada net hataya cevrilir.
     *
     * @throws InvalidOperationException Collator beklenmedik tipte deger dondururse
     */
    public static function collatorCompare(\Collator $collator, string $a, string $b): int
    {
        $result = $collator->compare($a, $b);

        if (!is_int($result)) {
            throw new InvalidOperationException(
                'Collator::compare() returned ' . get_debug_type($result)
                . ' instead of int; the ICU collator is in an unusable state.'
            );
        }

        return $result;
    }

    /**
     * `Collator::getSortKey()` icin tip-guvenli sinir.
     *
     * Sort key hash uretiminde kullanilir; `false` sizarsa strict_types
     * altinda hash motorunda TypeError uretir (kaynagi belirsiz) ya da
     * `false` bos string'e donusup tum anahtarlari tek hash'e cokertirdi.
     *
     * @throws InvalidOperationException Collator beklenmedik tipte deger dondururse
     */
    public static function collatorSortKey(\Collator $collator, string $s): string
    {
        $key = $collator->getSortKey($s);

        if (!is_string($key)) {
            throw new InvalidOperationException(
                'Collator::getSortKey() returned ' . get_debug_type($key)
                . ' instead of string; the ICU collator is in an unusable state.'
            );
        }

        return $key;
    }
}
