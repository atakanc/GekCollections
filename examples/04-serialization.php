<?php

declare(strict_types=1);

/**
 * Example 04 — serialization: payload contract and round-trip.
 *
 * Run:  php examples/04-serialization.php
 *
 * Every collection implements __serialize/__unserialize. The default
 * comparer is NOT serialized (null representation); a custom comparer is.
 */

require __DIR__ . '/../vendor/autoload.php';

use Gek\Collections\Comparer;
use Gek\Collections\Dictionary;
use Gek\Collections\SortedSet;

// Default comparer: payload carries no comparer field.
$dict = new Dictionary(['a' => 1, 'b' => 2]);
$payload = $dict->__serialize();
echo "payload keys: ", implode(', ', array_keys($payload)), PHP_EOL;

$restored = unserialize(serialize($dict));
echo "round-trip:   ", $restored->count(), " anahtar.", PHP_EOL;

// Custom comparer: serialized as the object itself.
$ci = new SortedSet(['b', 'a', 'c'], Comparer::ordinalIgnoreCase());
$restoredCi = unserialize(serialize($ci));
echo "ci round-trip: ", implode(', ', iterator_to_array($restoredCi->asEnumerable())), PHP_EOL;

// Version tag: an unknown version is rejected. The payload schema is
// ["v" => int, "d" => array, ...]; a payload with an unknown `v` throws
// InvalidArgumentException. __unserialize is the direct entry point.
$dict = new Dictionary();
$payload = $dict->__serialize();
$payload['v'] = 999;
try {
    $dict->__unserialize($payload);
    echo "HATA: sürüm etiketi kabul edildi!", PHP_EOL;
} catch (\Gek\Collections\Exceptions\InvalidArgumentException $e) {
    echo "sürüm reddi: ", substr($e->getMessage(), 0, 60), "…", PHP_EOL;
}

echo PHP_EOL, "Done.", PHP_EOL;