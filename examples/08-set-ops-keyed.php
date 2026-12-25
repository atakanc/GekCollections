<?php

declare(strict_types=1);

/**
 * Example 08 — set operations and the keyed surface.
 *
 * Run:  php examples/08-set-ops-keyed.php
 *
 * Each operator twice: minimal concept, then a realistic dataset (a
 * shipping manifest) — the .NET Learn layout.
 *
 * Covers: distinct, distinctBy, except, exceptBy, exceptKey,
 *         intersect, intersectBy, union, unionBy, sequenceEqual,
 *         toDictionary, flip, withKeys, mapWithKeys, combine,
 *         normalizeKeys, containsKey, has, get, elementByKey,
 *         elementByKeyOrDefault, only, values, keys, entries
 */

require __DIR__ . '/../vendor/autoload.php';

use Gek\Collections\ArrayList;
use Gek\Collections\Comparer;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\EqualityComparer;

// ---------------------------------------------------------------------------
// 1. distinct — the concept
// ---------------------------------------------------------------------------

$numbers = Enumerable::wrap([1, 2, 2, 3, 3, 3]);

echo "== distinct ==\n";
echo 'distinct:        ', implode(', ', $numbers->distinct()->toArray()), "\n";  // 1,2,3

// distinctBy: keep the FIRST element per key:
$people = Enumerable::wrap([
    ['ayse', 30], ['burak', 25], ['ayse', 31],
]);
echo 'distinctBy name: ', json_encode($people->distinctBy(fn(array $p): string => $p[0])->toArray()), "\n";
// -> [["ayse",30],["burak",25]] — the second 'ayse' is dropped

// ---------------------------------------------------------------------------
// 2. except / exceptBy — set difference
// ---------------------------------------------------------------------------

$a = Enumerable::wrap([1, 2, 3, 4]);
$b = Enumerable::wrap([3, 4, 5]);

echo "\n== except ==\n";
echo 'except:          ', implode(', ', $a->except($b)->toArray()), "\n";  // 1,2

// exceptBy: difference by a projected key:
$rowsA = Enumerable::wrap([['id' => 1], ['id' => 2], ['id' => 3]]);
$rowsB = Enumerable::wrap([['id' => 2]]);
echo 'exceptBy id:     ', json_encode($rowsA->exceptBy($rowsB, fn(array $r): int => $r['id'])->toArray()), "\n";
// -> [{"id":1},{"id":3}]

// ---------------------------------------------------------------------------
// 3. intersect / union — and their By variants
// ---------------------------------------------------------------------------

echo "\n== intersect / union ==\n";
echo 'intersect:       ', implode(', ', $a->intersect($b)->toArray()), "\n";  // 3,4
echo 'union:           ', implode(', ', $a->union($b)->toArray()), "\n";      // 1,2,3,4,5

echo 'intersectBy id:  ', json_encode($rowsA->intersectBy($rowsB, fn(array $r): int => $r['id'])->toArray()), "\n";
echo 'unionBy id:      ', json_encode($rowsA->unionBy($rowsB, fn(array $r): int => $r['id'])->toArray()), "\n";

// ---------------------------------------------------------------------------
// 4. sequenceEqual — order matters here, unlike set ops
// ---------------------------------------------------------------------------

echo "\n== sequenceEqual ==\n";
$x = Enumerable::wrap([1, 2, 3]);
$y = Enumerable::wrap([1, 2, 3]);
$z = Enumerable::wrap([3, 2, 1]);
echo 'x == y: ', var_export($x->sequenceEqual($y), true), "\n";  // true
echo 'x == z: ', var_export($x->sequenceEqual($z), true), "\n";  // false (order differs)

// ---------------------------------------------------------------------------
// 5. Real world — a shipping manifest
// ---------------------------------------------------------------------------

/* Parcels: [trackingNo, city, weightKg, delivered]. */
$parcels = new ArrayList([
    ['TR-001', 'Istanbul', 1.2, true],
    ['TR-002', 'Ankara',   0.8, true],
    ['TR-003', 'Izmir',    2.5, false],
    ['TR-004', 'Istanbul', 1.2, true],   // duplicate of TR-001 in weight+city
    ['TR-005', 'Antalya',  3.0, true],
    ['TR-006', 'Ankara',   0.8, false],
]);

// ---------------------------------------------------------------------------
// 6. Real world — distinctBy / toDictionary / keyed access
// ---------------------------------------------------------------------------

echo "\n== keyed surface ==\n";
// One row per tracking number — the canonical keyed view. A Dictionary is
// ArrayAccess: read with $dict['TR-003'], probe with isset():
$byTracking = $parcels->asEnumerable()
    ->toDictionary(fn(array $p): string => $p[0]);
echo 'dictionary count: ', $byTracking->count(), "\n";
echo 'TR-003 city:       ', $byTracking['TR-003'][1], "\n";
echo 'tryGetValue TR-003: ';
$ok = $byTracking->tryGetValue('TR-003', $val);
echo var_export($ok, true), ' => ', $val[1], "\n";

// The same lookups straight from the stream. elementByKey THROWS on a
// missing key (that is its contract); get() takes a default instead:
// elementByKey looks at the stream's KEY, not its values — so first give
// the stream a meaningful key (withKeys), then look up by it:
$asEnum = $parcels->asEnumerable()
    ->withKeys(fn(array $p): string => $p[0]);
echo 'elementByKey TR-001:  ', json_encode($asEnum->elementByKey('TR-001')), "\n";
try {
    $asEnum->elementByKey('TR-999');
} catch (Gek\Collections\Exceptions\ArgumentOutOfRangeException $e) {
    echo 'elementByKey TR-999: throws (', $e->getMessage(), ")\n";
}
echo 'elementByKeyOrDefault (missing): ',
    json_encode($asEnum->elementByKeyOrDefault('TR-999', ['tracking' => 'none'])), "\n";
echo 'containsKey TR-004: ', var_export($asEnum->containsKey('TR-004'), true), "\n";
echo 'has TR-004:          ', var_export($asEnum->has('TR-004'), true), "\n";
echo 'get TR-002 city:     ', $asEnum->get('TR-002')[1], "\n";
echo 'get TR-999 default:   ', var_export($asEnum->get('TR-999', 'fallback'), true), "\n";

// ---------------------------------------------------------------------------
// 7. Real world — flip / withKeys / mapWithKeys / combine / normalizeKeys
// ---------------------------------------------------------------------------

echo "\n== flip / withKeys / mapWithKeys / combine ==\n";
// flip() swaps the KEY and VALUE roles of the stream. Combined with
// withKeys this builds a city-keyed view of the manifest:
$flipped = $parcels->asEnumerable()
    ->withKeys(fn(array $p): string => $p[1])   // city becomes the key
    ->flip();                                     // ...then keys/values swap roles
echo 'flipped first: ';
foreach ($flipped as $city => $tracking) {
    echo json_encode($city), ' => ', json_encode($tracking);
    break;
}
echo "\n";

// mapWithKeys: build a NEW keyed stream. The callback must return a
// [key, value] tuple (a plain array, NOT a KeyValuePair) or null to skip:
$keyed = $parcels->asEnumerable()
    ->mapWithKeys(fn(array $p): array => [$p[0], $p[3] ? 'delivered' : 'in-transit']);
echo 'mapWithKeys TR-003: ', $keyed->get('TR-003'), "\n";

// combine: the STREAM provides the keys, the argument provides the values:
$trackingNos = Enumerable::wrap(['TR-001', 'TR-002']);
$weights = Enumerable::wrap([1.2, 0.8]);
$combined = $trackingNos->combine($weights);
echo 'combined first: ';
foreach ($combined as $key => $value) {
    echo json_encode($key), ' => ', json_encode($value);
    break;
}
echo "\n";

// normalizeKeys: re-index a keyed stream to 0,1,2...:
$normalized = $parcels->asEnumerable()->normalizeKeys();
echo 'normalizeKeys first key: ';
foreach ($normalized as $key => $value) {
    echo $key;
    break;
}
echo "\n";

// only / exceptKey: filter by KEY — the stream must carry meaningful
// keys first (withKeys); a value-only stream keys itself 0,1,2...:
$keyedStream = $parcels->asEnumerable()
    ->withKeys(fn(array $p): string => $p[0]);
$onlyOne = $keyedStream->only(['TR-001', 'TR-002']);
echo 'only [TR-001,TR-002] count: ', $onlyOne->count(), "\n";
$exceptOne = $keyedStream->exceptKey(['TR-005']);
echo 'exceptKey [TR-005] count: ', $exceptOne->count(), "\n";

// ---------------------------------------------------------------------------
// 8. Real world — values / keys / entries
// ---------------------------------------------------------------------------

echo "\n== values / keys / entries ==\n";
// values(): drop the keys, keep the elements (sequential stream):
$cities = $parcels->asEnumerable()
    ->withKeys(fn(array $p): string => $p[1])
    ->values();
echo 'values count: ', $cities->count(), "\n";

// keys(): drop the values, keep the keys (each key is an element):
$keyList = $parcels->asEnumerable()
    ->withKeys(fn(array $p): string => $p[0])
    ->keys();
echo 'keys first: ';
foreach ($keyList as $key) {
    echo json_encode($key);
    break;
}
echo "\n";

// entries(): [key, value] tuples (plain arrays — the G6a entry contract):
$entries = $parcels->asEnumerable()
    ->withKeys(fn(array $p): string => $p[0])
    ->entries();
echo 'entries first: ';
foreach ($entries as $tuple) {
    echo json_encode($tuple[0]), ' => ', json_encode($tuple[1][1]);
    break;
}
echo "\n";

echo "\nDone.\n";