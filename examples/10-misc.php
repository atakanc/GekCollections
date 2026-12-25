<?php

declare(strict_types=1);

/**
 * Example 10 — the remaining surface: quantifiers, ordering, keyed
 * elements, conversion terminals, and the control operators.
 *
 * Run:  php examples/10-misc.php
 *
 * Same layout as 06-09: minimal concept first, then a realistic dataset
 * (a support ticket queue) — the .NET Learn "simple + real world" pattern.
 *
 * Covers: all, any, containsItem, each, peek, cache, when, pipe,
 *         partition, reject,
 *         order, orderDescending, orderBy, orderByDescending,
 *         orderByKey, orderByKeyDescending, sort, sortDesc, sortKey, sortKeyDesc,
 *         firstEntry, firstEntryOrDefault, lastEntry, lastEntryOrDefault,
 *         singleEntry, singleEntryOrDefault, elementAtEntry, elementAtEntryOrDefault,
 *         maxByOrDefault, maxSelectedValueOrDefault, minByOrDefault,
 *         minSelectedValueOrDefault, minOrDefault,
 *         merge, toCollection, toHashSet, toList, tryGetNonEnumeratedCount
 */

require __DIR__ . '/../vendor/autoload.php';

use Gek\Collections\ArrayList;
use Gek\Collections\Comparer;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidOperationException;

// ---------------------------------------------------------------------------
// 1. Quantifiers: all / any / containsItem
// ---------------------------------------------------------------------------

$numbers = Enumerable::wrap([2, 4, 6, 8]);

echo "== quantifiers ==\n";
echo 'all(> 0):        ', var_export($numbers->all(fn(int $n): bool => $n > 0), true), "\n";
echo 'all(> 5):         ', var_export($numbers->all(fn(int $n): bool => $n > 5), true), "\n";
echo 'any(> 5):         ', var_export($numbers->any(fn(int $n): bool => $n > 5), true), "\n";
echo 'any(> 100):       ', var_export($numbers->any(fn(int $n): bool => $n > 100), true), "\n";
echo 'containsItem(4):  ', var_export($numbers->containsItem(4), true), "\n";
echo 'containsItem(5):  ', var_export($numbers->containsItem(5), true), "\n";

// ---------------------------------------------------------------------------
// 2. Side effects: each / peek — and why a chain is lazy
// ---------------------------------------------------------------------------

echo "\n== each / peek ==\n";
// each() is TERMINAL: it walks the sequence once and returns void.
$count = 0;
$numbers->each(function (int $n) use (&$count): void {
    $count++;
});
echo "each visited: $count elements\n";

// peek() is a LAZY side effect: it fires per element as the chain is
// consumed downstream. Nothing runs until a terminal drains the chain:
$seen = [];
$quiet = $numbers->peek(function (int $n) use (&$seen): void {
    $seen[] = $n;
});
echo 'before terminal, seen: ', count($seen), "\n";   // 0 — lazy
$quiet->toArray();
echo 'after terminal, seen:  ', count($seen), "\n";   // 4

// ---------------------------------------------------------------------------
// 3. cache / when / pipe / partition / reject
// ---------------------------------------------------------------------------

echo "\n== cache / when / pipe / partition / reject ==\n";
// cache() materializes the chain on first traversal; later traversals
// replay from the cache instead of re-walking the source:
$cached = $numbers->cache();
$cached->toArray();
$cached->toArray();   // no second walk of the source

// when(): conditional chain step — a readable alternative to nested ifs.
// The condition is evaluated AT FIRST CONSUMPTION; only the selected
// branch runs. with(false, then, else) picks the ELSE branch:
$filtered = $numbers
    ->when(true, fn($e) => $e->where(fn(int $n): bool => $n % 2 === 0))
    ->when(false, fn($e) => $e->where(fn(int $n): bool => $n % 3 === 0), fn($e) => $e->where(fn(int $n): bool => $n % 3 === 0));
echo 'when result: ', implode(', ', $filtered->toArray()), "\n";

// pipe(): hand the whole chain to a function and take whatever it returns:
$piped = $numbers->pipe(fn($e) => $e->select(fn(int $n): int => $n * 10));
echo 'pipe result: ', implode(', ', $piped->toArray()), "\n";

// partition(): one walk, two streams — [matches, non-matches]:
[$evens, $odds] = $numbers->partition(fn(int $n): bool => $n % 2 === 0);
echo 'partition evens: ', implode(', ', $evens->toArray()), "\n";
echo 'partition odds:  ', implode(', ', $odds->toArray()), "\n";

// reject(): the complement of where:
echo 'reject(> 5):     ', implode(', ', $numbers->reject(fn(int $n): bool => $n > 5)->toArray()), "\n";

// ---------------------------------------------------------------------------
// 4. Ordering: order / orderBy / sort families
// ---------------------------------------------------------------------------

echo "\n== ordering ==\n";
$words = Enumerable::wrap(['pear', 'fig', 'apple']);

// order(): order the ELEMENTS themselves (they must be comparable):
echo 'order:            ', implode(', ', $words->order()->toArray()), "\n";
echo 'orderDescending:  ', implode(', ', $words->orderDescending()->toArray()), "\n";

// orderBy(selector): order by a PROJECTED key:
echo 'orderBy length:   ', implode(', ', $words->orderBy(fn(string $w): int => strlen($w))->toArray()), "\n";
echo 'orderByDescending: ', implode(', ', $words->orderByDescending(fn(string $w): int => strlen($w))->toArray()), "\n";

// orderByKey / orderByKeyDescending: order by the stream's KEY:
$keyed = Enumerable::wrap(['b' => 1, 'a' => 2, 'c' => 3]);
echo 'orderByKey:       ', implode(', ', $keyed->orderByKey()->toArray()), "\n";
echo 'orderByKeyDescending: ', implode(', ', $keyed->orderByKeyDescending()->toArray()), "\n";

// sort / sortDesc: materialize as a sorted list (terminal-ish):
echo 'sort:             ', implode(', ', $words->sort()->toArray()), "\n";
echo 'sortDesc:         ', implode(', ', $words->sortDesc()->toArray()), "\n";

// sortKey / sortKeyDesc: sort by key:
echo 'sortKey:          ', implode(', ', $keyed->sortKey()->toArray()), "\n";
echo 'sortKeyDesc:      ', implode(', ', $keyed->sortKeyDesc()->toArray()), "\n";

// An explicit comparer changes the order:
$byLengthDesc = $words->orderBy(fn(string $w): int => -strlen($w));
echo 'orderBy -length:  ', implode(', ', $byLengthDesc->toArray()), "\n";

// ---------------------------------------------------------------------------
// 5. Real world — a support ticket queue
// ---------------------------------------------------------------------------

/* Tickets: [id, priority (1=highest), assignee, status]. */
$tickets = new ArrayList([
    [101, 3, 'ayse',  'open'],
    [102, 1, 'burak', 'open'],
    [103, 2, 'ayse',  'closed'],
    [104, 1, 'cenk',  'open'],
    [105, 3, 'burak', 'closed'],
]);

echo "\n== ticket queue ==\n";
// Highest-priority open ticket:
$top = $tickets->asEnumerable()
    ->orderBy(fn(array $t): int => $t[1])
    ->first(fn(array $t): bool => $t[3] === 'open');
echo 'top open ticket:  ', $top[0], "\n";   // 102

// firstEntry / lastEntry / singleEntry: [key, value] tuples:
$firstEntry = $tickets->asEnumerable()->firstEntry();
$lastEntry = $tickets->asEnumerable()->lastEntry();
echo 'firstEntry:       key=', $firstEntry[0], ' id=', $firstEntry[1][0], "\n";
echo 'lastEntry:        key=', $lastEntry[0], ' id=', $lastEntry[1][0], "\n";

// singleEntry for a unique match:
$single = $tickets->asEnumerable()->singleEntry(fn(array $t): bool => $t[0] === 103);
echo 'singleEntry 103:  key=', $single[0], ' status=', $single[1][3], "\n";

// elementAtEntry / elementAtEntryOrDefault:
$entry = $tickets->asEnumerable()->elementAtEntry(1);
echo 'elementAtEntry(1): key=', $entry[0], ' id=', $entry[1][0], "\n";
// The OrDefault entry variants return the DEFAULT entry as-is when the
// lookup misses — they do not re-shape it into a [key, value] tuple:
$missingEntry = $tickets->asEnumerable()->elementAtEntryOrDefault(99, ['key' => 'none']);
echo 'elementAtEntryOrDefault(99): ', json_encode($missingEntry), "\n";

// firstEntryOrDefault / lastEntryOrDefault / singleEntryOrDefault:
echo 'firstEntryOrDefault (empty): ', json_encode(Enumerable::wrap([])->firstEntryOrDefault(['key' => 'none'])), "\n";
echo 'lastEntryOrDefault (empty):  ', json_encode(Enumerable::wrap([])->lastEntryOrDefault(['key' => 'none'])), "\n";
echo 'singleEntryOrDefault (empty):', json_encode(Enumerable::wrap([])->singleEntryOrDefault(['key' => 'none'])), "\n";

// maxByOrDefault / minByOrDefault / maxSelectedValueOrDefault /
// minSelectedValueOrDefault — the empty-source answers:
echo 'maxByOrDefault (empty):          ', Enumerable::wrap([])->maxByOrDefault('none', fn(array $t): int => $t[1]), "\n";
echo 'minByEntryOrDefault (empty):     ', json_encode(Enumerable::wrap([])->minByEntryOrDefault(null)), "\n";
echo 'maxSelectedValueOrDefault (empty):', Enumerable::wrap([])->maxSelectedValueOrDefault(-1, fn(array $t): int => $t[1]), "\n";
echo 'minSelectedValueOrDefault (empty):', Enumerable::wrap([])->minSelectedValueOrDefault(-1, fn(array $t): int => $t[1]), "\n";
echo 'maxOrDefault (empty):      ', Enumerable::wrap([])->maxOrDefault('none'), "\n";
echo 'minOrDefault (empty):      ', Enumerable::wrap([])->minOrDefault('none'), "\n";

// ---------------------------------------------------------------------------
// 6. Real world — conversion terminals and merge
// ---------------------------------------------------------------------------

echo "\n== conversion terminals ==\n";
// toCollection(CollectionType::ArrayList):
$asList = $tickets->asEnumerable()->toCollection(\Gek\Collections\CollectionType::ArrayList);
echo 'toCollection count: ', $asList->count(), "\n";

// toHashSet / toList:
$asSet = $tickets->asEnumerable()->toHashSet();
$asArrayList = $tickets->asEnumerable()->toList();
echo 'toHashSet count: ', $asSet->count(), " | toList count: ", $asArrayList->count(), "\n";

// merge(): combine two streams. Duplicate keys hit the conflict policy —
// the default (Throw) raises; FirstWins keeps the first value, LastWins
// overwrites with the new one:
$streamA = Enumerable::wrap([1, 2, 3]);
$streamB = Enumerable::wrap([3, 4, 5]);
echo 'merge (FirstWins):  ', implode(', ', $streamA->merge($streamB, null, \Gek\Collections\Enumerables\KeyConflict::FirstWins)->toArray()), "\n";
echo 'merge (LastWins):   ', implode(', ', $streamA->merge($streamB, null, \Gek\Collections\Enumerables\KeyConflict::LastWins)->toArray()), "\n";
try {
    $streamA->merge($streamB)->toArray();
} catch (InvalidOperationException $e) {
    echo 'merge (Throw): throws (', $e->getMessage(), ")\n";
}

// tryGetNonEnumeratedCount: cheap count when the source knows its size:
$count = 0;
$known = $tickets->asEnumerable()->tryGetNonEnumeratedCount($count);
echo 'tryGetNonEnumeratedCount: ', var_export($known, true), ' => ', $count, "\n";

echo "\nDone.\n";