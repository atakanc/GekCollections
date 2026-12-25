<?php

declare(strict_types=1);

/**
 * Example 09 — slicing, flattening and type filtering.
 *
 * Run:  php examples/09-limiting-flattening.php
 *
 * Each operator twice: minimal concept, then a realistic dataset (a
 * build pipeline log) — the .NET Learn layout.
 *
 * Covers: take, takeLast, takeWhile, takeUntil,
 *         skip, skipLast, skipWhile, skipUntil, limit,
 *         chunk, flatten, selectMany, reverse, shuffle, zip,
 *         ofType, cast, concat, concatAll, append, appendKeyed,
 *         prepend, prependKeyed, defaultIfEmpty,
 *         elementAt, elementAtOrDefault, single, singleOrDefault,
 *         last, lastOrDefault, first, firstOrDefault
 */

require __DIR__ . '/../vendor/autoload.php';

use Gek\Collections\ArrayList;
use Gek\Collections\Enumerables\Enumerable;

// ---------------------------------------------------------------------------
// 1. take / skip family — the concept
// ---------------------------------------------------------------------------

$numbers = Enumerable::wrap(range(1, 10));

echo "== take / skip ==\n";
echo 'take(3):        ', implode(', ', $numbers->take(3)->toArray()), "\n";       // 1,2,3
echo 'takeLast(3):    ', implode(', ', $numbers->takeLast(3)->toArray()), "\n";   // 8,9,10
echo 'skip(7):         ', implode(', ', $numbers->skip(7)->toArray()), "\n";      // 8,9,10
echo 'skipLast(7):    ', implode(', ', $numbers->skipLast(7)->toArray()), "\n";   // 1,2,3
echo 'limit(2,3):     ', implode(', ', $numbers->limit(2, 3)->toArray()), "\n";   // 3,4,5

// takeWhile / takeUntil: predicate-driven slicing
echo 'takeWhile(<5):  ', implode(', ', $numbers->takeWhile(fn(int $n): bool => $n < 5)->toArray()), "\n";  // 1,2,3,4
echo 'takeUntil(>=5):  ', implode(', ', $numbers->takeUntil(fn(int $n): bool => $n >= 5)->toArray()), "\n"; // 1,2,3,4
echo 'skipWhile(<5):  ', implode(', ', $numbers->skipWhile(fn(int $n): bool => $n < 5)->toArray()), "\n";   // 5..10
echo 'skipUntil(>=5):  ', implode(', ', $numbers->skipUntil(fn(int $n): bool => $n >= 5)->toArray()), "\n"; // 5..10

// ---------------------------------------------------------------------------
// 2. elementAt / single family — position and uniqueness
// ---------------------------------------------------------------------------

echo "\n== elementAt / single ==\n";
echo 'elementAt(2):          ', $numbers->elementAt(2), "\n";                    // 3
echo 'elementAtOrDefault(99): ', $numbers->elementAtOrDefault(99, -1), "\n";     // -1
echo 'single(==3):           ', $numbers->single(fn(int $n): bool => $n === 3), "\n";
try {
    $numbers->single(fn(int $n): bool => $n > 5); // many matches
} catch (Gek\Collections\Exceptions\InvalidOperationException $e) {
    echo 'single(>5): throws (', $e->getMessage(), ")\n";
}
// singleOrDefault answers the EMPTY question, not the MULTI question:
// it returns the default when NOTHING matches, and still throws when
// MORE THAN ONE matches (same contract as single):
echo 'singleOrDefault(>100, empty): ', $numbers->singleOrDefault(-1, fn(int $n): bool => $n > 100), "\n"; // -1
try {
    $numbers->singleOrDefault(-1, fn(int $n): bool => $n > 5); // many matches
} catch (Gek\Collections\Exceptions\InvalidOperationException $e) {
    echo 'singleOrDefault(>5): throws (', $e->getMessage(), ")\n";
}

// first / last / firstOrDefault / lastOrDefault
echo 'first:       ', $numbers->first(), "\n";
echo 'last:        ', $numbers->last(), "\n";
echo 'firstOrDefault: ', $numbers->firstOrDefault(-1), "\n";
echo 'lastOrDefault:  ', $numbers->lastOrDefault(-1), "\n";
$empty = Enumerable::wrap([]);
echo 'first (empty, default): ', $empty->firstOrDefault('fallback'), "\n";
echo 'defaultIfEmpty: ', implode(', ', $empty->defaultIfEmpty('x')->toArray()), "\n"; // x

// ---------------------------------------------------------------------------
// 3. chunk / flatten / selectMany — shape changes
// ---------------------------------------------------------------------------

echo "\n== chunk / flatten / selectMany ==\n";
// chunk yields Enumerable pages; toArray() on the OUTER stream keeps the
// inner pages as Enumerable objects, so materialize each page too:
$chunked = $numbers->chunk(3)->toArray();
echo 'chunk(3):    ', json_encode(array_map(
    fn($page): array => is_array($page) ? $page : $page->toArray(),
    $chunked
)), "\n";
// -> [[1,2,3],[4,5,6],[7,8,9],[10]]

$nested = Enumerable::wrap([[1, 2], [3, 4], [5, 6]]);
echo 'flatten:     ', implode(', ', $nested->flatten()->toArray()), "\n";  // 1..6

// selectMany: one-to-many projection (the .NET SelectMany shape):
$teams = Enumerable::wrap([
    ['ayse'  => ['alice', 'bob']],
    ['burak' => ['cenk']],
]);
// selectMany projects each team to its member list and FLATTENS the
// result into one stream — here the elements are themselves arrays, so
// flatten once more before printing:
echo 'selectMany:  ', implode(', ', $teams->selectMany(fn(array $t): array => array_values($t))->flatten()->toArray()), "\n"; // alice, bob, cenk
// -> alice, bob, cenk

// ---------------------------------------------------------------------------
// 4. concat / concatAll / append / prepend — stream building
// ---------------------------------------------------------------------------

echo "\n== concat / append / prepend ==\n";
$x = Enumerable::wrap([1, 2]);
$y = Enumerable::wrap([3, 4]);
echo 'concat:      ', implode(', ', $x->concat($y)->toArray()), "\n";       // 1,2,3,4
echo 'concatAll:   ', implode(', ', $x->concatAll($y, $y)->toArray()), "\n"; // 1,2,3,4,3,4
echo 'append:      ', implode(', ', $x->append(99)->toArray()), "\n";       // 1,2,99
echo 'prepend:     ', implode(', ', $x->prepend(0)->toArray()), "\n";       // 0,1,2

// appendKeyed / prependKeyed keep the explicit key:
$keyed = Enumerable::wrap([])->appendKeyed('first', 'a')->prependKeyed('zero', 'z');
echo 'appendKeyed/prependKeyed: ';
foreach ($keyed as $key => $value) {
    echo $key, '=', $value, ' ';
}
echo "\n";

// ---------------------------------------------------------------------------
// 5. reverse / shuffle / zip
// ---------------------------------------------------------------------------

echo "\n== reverse / shuffle / zip ==\n";
echo 'reverse:     ', implode(', ', $numbers->reverse()->toArray()), "\n";  // 10..1
$shuffled = $numbers->shuffle()->toArray();
echo 'shuffle count: ', count($shuffled), " (order is not a contract)\n";

$names = Enumerable::wrap(['alice', 'bob']);
$scores = Enumerable::wrap([90, 85]);
$zipped = iterator_to_array($names->zip($scores));
echo 'zip:         ', json_encode(array_map(
    fn($pair): array => is_array($pair) ? $pair : $pair->toArray(),
    $zipped
)), "\n";
// -> [["alice",90],["bob",85]] (values paired; keys not preserved)

// ---------------------------------------------------------------------------
// 6. Real world — a build pipeline log
// ---------------------------------------------------------------------------

/* Log lines: [timestamp, level, message]. */
$log = new ArrayList([
    [1000, 'info',    'build started'],
    [1001, 'debug',   'resolving dependencies'],
    [1002, 'info',    'compiling 42 files'],
    [1003, 'warning', 'deprecated API used'],
    [1004, 'info',    'compiled 42 files'],
    [1005, 'error',   'test suite failed'],
    [1006, 'info',    'build finished'],
]);

// ---------------------------------------------------------------------------
// 7. Real world — the same operators on the log
// ---------------------------------------------------------------------------

echo "\n== build log ==\n";
// First and last lines:
echo 'first line:   ', json_encode($log->asEnumerable()->first()), "\n";
echo 'last line:    ', json_encode($log->asEnumerable()->last()), "\n";

// Skip the first N lines (e.g. bootstrap noise):
echo 'after bootstrap: ', implode(' | ', $log->asEnumerable()->skip(2)->select(fn(array $l): string => $l[2])->toArray()), "\n";

// takeWhile until the first error:
$upToError = $log->asEnumerable()
    ->takeUntil(fn(array $l): bool => $l[1] === 'error')
    ->select(fn(array $l): string => $l[2])
    ->toArray();
echo 'up to error:  ', implode(' | ', $upToError), "\n";

// ofType / cast — type filtering on a mixed stream:
$mixed = Enumerable::wrap([1, 'two', 3.0, null, true, 'four']);
echo 'ofType(string): ', implode(', ', $mixed->ofType('string')->toArray()), "\n";
echo 'ofType(int):    ', implode(', ', $mixed->ofType('int')->toArray()), "\n";

// cast: convert each element. STRICT mode (default) throws when a value
// cannot be converted ('two' -> int); coerce mode maps what it can:
echo 'cast(int, strict): ';
try {
    $mixed->cast('int')->toArray();
    echo "no error\n";
} catch (Gek\Collections\Exceptions\InvalidArgumentException $e) {
    echo 'throws (', $e->getMessage(), ")\n";
}
$coerced = $mixed->cast('int', true);
echo 'cast(int, coerce): ', implode(', ', array_map(strval(...), $coerced->toArray())), "\n";

// ---------------------------------------------------------------------------
// 8. Real world — chunk the log into pages
// ---------------------------------------------------------------------------

echo "\n== chunked log pages ==\n";
$pages = $log->asEnumerable()->chunk(3);
$pageNum = 0;
foreach ($pages as $page) {
    $pageNum++;
    echo "page $pageNum: ", count($page), " lines\n";
}

echo "\nDone.\n";