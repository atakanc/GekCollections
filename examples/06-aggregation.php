<?php

declare(strict_types=1);

/**
 * Example 06 — aggregation: sum/average/min/max families + By/OrDefault variants.
 *
 * Run:  php examples/06-aggregation.php
 *
 * Each operator is shown twice: first on a minimal source (the concept),
 * then on a realistic dataset (a shop order book) — the pattern used by
 * the .NET Learn reference pages (see the SelectMany entry for the
 * "simple + real world" layout this follows).
 *
 * Covers: sum, average, min, max, aggregate, countBy,
 *         minBy, maxBy, minByOrDefault, maxByOrDefault,
 *         minSelectedValue, maxSelectedValue,
 *         minByEntry, maxByEntry, minSelectedValueOrDefault,
 *         maxSelectedValueOrDefault, minByEntryOrDefault, maxByEntryOrDefault,
 *         minOrDefault, maxOrDefault
 */

require __DIR__ . '/../vendor/autoload.php';

use Gek\Collections\ArrayList;
use Gek\Collections\Enumerables\Enumerable;

// ---------------------------------------------------------------------------
// 1. sum / average / count — the concept
// ---------------------------------------------------------------------------

$numbers = Enumerable::wrap(range(1, 10));

echo "== sum / average / count ==\n";
echo 'sum:            ', $numbers->sum(), "\n";                    // 55
echo 'sum(selector):  ', $numbers->sum(fn(int $n): int => $n * $n), "\n"; // 385
echo 'average:        ', $numbers->average(), "\n";                 // 5.5
echo 'count:          ', $numbers->count(), "\n";                   // 10
echo 'count(predicate):', $numbers->count(fn(int $n): bool => $n % 2 === 0), "\n"; // 5

// ---------------------------------------------------------------------------
// 2. min / max — the concept, then with an explicit comparer
// ---------------------------------------------------------------------------

$words = Enumerable::wrap(['pear', 'fig', 'apple', 'kiwi']);

echo "\n== min / max ==\n";
echo 'min:  ', $words->min(), "\n";                 // 'apple' (ordinal)
echo 'max:  ', $words->max(), "\n";                 // 'pear'

// A custom COMPARER changes what "max" means — max()'s callable argument
// is a comparer (a <=> b), not a selector:
$byLength = $words->max(fn(string $a, string $b): int => strlen($a) <=> strlen($b));
echo 'max by length: ', $byLength, "\n";             // 'apple'

// ---------------------------------------------------------------------------
// 3. aggregate — fold the sequence with an accumulator
// ---------------------------------------------------------------------------

echo "\n== aggregate ==\n";
// product of 1..10 with a seed and a final shaping step:
$product = $numbers->aggregate(
    fn(int $carry, int $n): int => $carry * $n,   // accumulator
    1,                                              // seed
    fn(int $result): string => (string) $result,     // resultFn (optional)
);
echo 'product 1..10: ', $product, "\n";             // 3628800

// ---------------------------------------------------------------------------
// 4. Real world — a shop order book
// ---------------------------------------------------------------------------

/* Each order: [orderId, customerId, category, amount, isPaid]. */
$orders = new ArrayList([
    [1001, 'ayse',  'electronics', 2500.0, true],
    [1002, 'burak', 'books',        120.0, true],
    [1003, 'ayse',  'electronics',  899.99, false],
    [1004, 'cenk',  'clothing',     450.5, true],
    [1005, 'burak', 'books',         75.0, false],
    [1006, 'deniz', 'electronics', 5100.0, true],
    [1007, 'ayse',  'clothing',     200.0, true],
]);

// sum of paid orders only — the predicate is the filter:
$paidTotal = $orders->asEnumerable()
    ->sum(fn(array $o): float => $o[4] ? $o[3] : 0.0);
echo "\n== order book ==\n";
echo 'paid total:        ', $paidTotal, "\n";

// average order amount per customer via countBy-style grouping is below;
// here: average of ALL amounts:
$avg = $orders->asEnumerable()->average(fn(array $o): float => $o[3]);
echo 'average amount:    ', round($avg, 2), "\n";

// ---------------------------------------------------------------------------
// 5. Real world — min/max families on the order book
// ---------------------------------------------------------------------------

$asEnum = $orders->asEnumerable();

// Largest and smallest order amounts. NOTE the two shapes:
//   max($comparer)      — the callable is a COMPARER (a, b) => int
//   maxBy($selector)    — the callable is a SELECTOR (element, key) => value
echo "\n== min / max on orders ==\n";
echo 'max amount:      ', $asEnum->max(fn(array $a, array $b): int => $a[3] <=> $b[3])[3], "\n";   // 5100.0
echo 'min amount:      ', $asEnum->min(fn(array $a, array $b): int => $a[3] <=> $b[3])[3], "\n";   // 75.0

// maxBy / minBy: return the ELEMENT (here: the whole order row):
$largest = $asEnum->maxBy(fn(array $o): float => $o[3]);
$smallest = $asEnum->minBy(fn(array $o): float => $o[3]);
echo 'largest order:   ', $largest[0], "\n";        // 1006
echo 'smallest order:   ', $smallest[0], "\n";      // 1005

// ...OrDefault variants answer the empty-source question up front:
$empty = Enumerable::wrap([]);
echo 'maxOrDefault:    ', $empty->maxOrDefault(-1, fn(array $a, array $b): int => $a[3] <=> $b[3]), "\n"; // -1
echo 'minByOrDefault:  ', $empty->minByOrDefault(-1.0, fn(array $o): float => $o[3]), "\n"; // -1

// maxSelectedValue / minSelectedValue: the VALUE behind the extreme element:
echo 'maxSelectedValue: ', $asEnum->maxSelectedValue(fn(array $o): float => $o[3]), "\n"; // 5100.0
echo 'minSelectedValue: ', $asEnum->minSelectedValue(fn(array $o): float => $o[3]), "\n"; // 75.0

// Entry variants: [key, value] pairs, so you can see WHERE the extreme was:
$maxEntry = $asEnum->maxByEntry(fn(array $o): float => $o[3]);
$minEntry = $asEnum->minByEntry(fn(array $o): float => $o[3]);
echo 'maxByEntry:      key=', $maxEntry[0], ' amount=', $maxEntry[1][3], "\n";
echo 'minByEntry:      key=', $minEntry[0], ' amount=', $minEntry[1][3], "\n";

// ...OrDefault entry variants:
$noneEntry = $empty->maxByEntryOrDefault(null, fn(array $o): float => $o[3]);
echo 'maxByEntryOrDefault (empty): ', var_export($noneEntry, true), "\n";

// ---------------------------------------------------------------------------
// 6. Real world — countBy / aggregateBy: group then fold
// ---------------------------------------------------------------------------

echo "\n== countBy / aggregateBy ==\n";
// countBy yields KeyValuePair<TKey, TAccumulate> items — read them with
// getKey()/getValue(), not as array keys:
$perCategory = $orders->asEnumerable()
    ->countBy(fn(array $o): string => $o[2]);
foreach ($perCategory as $pair) {
    echo 'countBy ', $pair->getKey(), ': ', $pair->getValue(), "\n";
}

// Total amount per category (aggregateBy folds each group with a seed):
$totals = $orders->asEnumerable()
    ->aggregateBy(
        fn(array $o): string => $o[2],       // keySelector
        0.0,                                   // seed
        fn(float $carry, array $o): float => $carry + $o[3], // accumulator
    );
foreach ($totals as $pair) {
    echo 'aggregateBy ', $pair->getKey(), ': ', $pair->getValue(), "\n";
}

echo "\nDone.\n";