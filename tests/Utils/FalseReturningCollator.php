<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Utils;

use Collator;

/**
 * Collator::compare/getSortKey'i sozlesmenin izin verdigi sekilde `false`
 * donduren test double'i.
 *
 * NEDEN AYRI DOSYA: sinif tanimi `extends Collator` iceriyor. IntlSupportTest
 * icine konulursa `@requires extension intl` test METODUNU atlar ama sinif
 * tanimi dosya yuklenirken kosar ve intl'siz ortamda "Class \"Collator\" not
 * found" fatal verir (olculdu, intl'siz kapida). Ayri dosyada PSR-4 lazy
 * autoload ile yalniz ilk `new FalseReturningCollator()`'da yuklenir; o
 * noktada intl zaten var. (hata defteri 104 ailesi.)
 *
 * Return type'lar ic stub ile BIREBIR ayni (`int|false`, `string|false`);
 * aksi halde PHP "should either be compatible with Collator::..." Deprecated
 * firlatiyor ve failOnWarning testi kirardi.
 */
final class FalseReturningCollator extends Collator
{
    public function __construct()
    {
        // Parent ctor bilincli olarak cagrilmadi: ICU nesnesi kurmadan
        // method override'larini sinamak istiyoruz.
    }

    #[\Override]
    public function compare(string $string1, string $string2): int|false
    {
        return false;
    }

    #[\Override]
    public function getSortKey(string $string): string|false
    {
        return false;
    }
}
