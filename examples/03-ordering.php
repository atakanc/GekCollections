<?php

declare(strict_types=1);

/**
 * Example 03 — ordering: Comparer modes and sorted collections.
 *
 * Run:  php examples/03-ordering.php
 *
 * Compares the ordering modes (ordinal / culture / invariant) and shows
 * that the default comparer is ordinal (byte order).
 */

require __DIR__ . '/../vendor/autoload.php';

use Gek\Collections\Comparer;
use Gek\Collections\SortedSet;

$words = ['öncelik', 'ordinal', 'Elma', 'elma', 'Zebra'];

// Default: ordinal (byte order) — case-sensitive, culture-independent.
$default = new SortedSet($words);
echo "default (ordinal): ", implode(' | ', iterator_to_array($default->asEnumerable())), PHP_EOL;

// Culture-aware (Turkish): 'I' -> 'ı', correct Turkish collation.
if (extension_loaded('intl')) {
    $turkish = new SortedSet($words, Comparer::culture('tr'));
    echo "culture (tr):  ", implode(' | ', iterator_to_array($turkish->asEnumerable())), PHP_EOL;

    // Invariant ('und'): stable, platform-independent alphabetic order.
    $invariant = new SortedSet($words, Comparer::invariant());
    echo "invariant:      ", implode(' | ', iterator_to_array($invariant->asEnumerable())), PHP_EOL;
} else {
    echo "intl yok — culture/invariant modları NotSupportedException atar.", PHP_EOL;
}

// Custom comparer: case-insensitive ordinal.
$ci = new SortedSet($words, Comparer::ordinalIgnoreCase());
echo "ci (ordinal):  ", implode(' | ', iterator_to_array($ci->asEnumerable())), PHP_EOL;

// Equality: 1 (int) and '1' (string) are DISTINCT keys in ordinal mode.
$dict = new \Gek\Collections\SortedDictionary();
$dict[1] = 'int bir';
$dict['1'] = 'string bir';
echo "1 ve '1': ", $dict->count(), " anahtar (ordinal'de AYNI değil).", PHP_EOL;

echo PHP_EOL, "Done.", PHP_EOL;