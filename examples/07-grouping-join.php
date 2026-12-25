<?php

declare(strict_types=1);

/**
 * Example 07 — grouping and joins.
 *
 * Run:  php examples/07-grouping-join.php
 *
 * Two shapes per operator: minimal concept first, then a realistic
 * dataset (a library catalogue + borrowers) — the layout the .NET Learn
 * reference pages use (simple example block, then a real-world example).
 *
 * Covers: groupBy, countBy, aggregateBy (06), toGroupedArray,
 *         toGroupedDictionary, toLookup,
 *         join, groupJoin, leftJoin, rightJoin, fullJoin
 */

require __DIR__ . '/../vendor/autoload.php';

use Gek\Collections\ArrayList;
use Gek\Collections\Enumerables\Enumerable;

// ---------------------------------------------------------------------------
// 1. groupBy — the concept
// ---------------------------------------------------------------------------

$words = Enumerable::wrap(['apple', 'avocado', 'banana', 'blueberry', 'cherry']);

echo "== groupBy ==\n";
// Group words by their first letter:
$byLetter = $words->groupBy(fn(string $w): string => $w[0]);
foreach ($byLetter as $group) {
    // Each group is a Grouping: getKey() + the grouped elements
    // (the Grouping itself is Countable + IteratorAggregate).
    echo $group->getKey(), ': ', implode(', ', iterator_to_array($group)), "\n";
}

// ---------------------------------------------------------------------------
// 2. toGroupedArray / toGroupedDictionary — grouped TERMINALS
// ---------------------------------------------------------------------------

echo "\n== toGroupedArray / toGroupedDictionary ==\n";
$grouped = $words->toGroupedArray(fn(string $w): string => $w[0]);
echo 'toGroupedArray keys: ', implode(', ', array_keys($grouped)), "\n";
echo 'first group: ', implode(', ', $grouped['a']), "\n";

$groupedDict = $words->toGroupedDictionary(fn(string $w): string => $w[0]);
echo 'toGroupedDictionary is a Dictionary: ', get_class($groupedDict), "\n";

// ---------------------------------------------------------------------------
// 3. toLookup — one key may map to MANY values; empty key yields empty group
// ---------------------------------------------------------------------------

echo "\n== toLookup ==\n";
// A Lookup is ArrayAccess + Countable: read groups with $lookup['a'],
// probe keys with isset()/contains().
$lookup = $words->toLookup(fn(string $w): string => $w[0]);
$groupA = $lookup['a'];
echo 'lookup a: ', implode(', ', iterator_to_array($groupA)), "\n";
echo 'lookup z isset: ', var_export(isset($lookup['z']), true), "\n";
echo 'lookup contains(a): ', var_export($lookup->contains('a'), true), "\n";

// ---------------------------------------------------------------------------
// 4. Real world — a library: books and borrowers
// ---------------------------------------------------------------------------

/* Books: [isbn, title, genre, year]. Borrowers: [borrowerId, name, city]. */
$books = new ArrayList([
    ['978-01', 'Dune',              'scifi',    1965],
    ['978-02', 'Neuromancer',       'scifi',    1984],
    ['978-03', 'Snow Crash',        'scifi',    1992],
    ['978-04', 'Pride and Prejudice', 'classic', 1813],
    ['978-05', 'Frankenstein',       'classic', 1818],
]);

$borrowers = new ArrayList([
    [1, 'Ayse',  'Istanbul'],
    [2, 'Burak', 'Ankara'],
    [3, 'Cenk',  'Izmir'],
    [4, 'Deniz', 'Istanbul'],
]);

/* Loans: [bookIsbn, borrowerId]. */
$loans = new ArrayList([
    ['978-01', 1],
    ['978-01', 2],
    ['978-02', 1],
    ['978-04', 3],
    // 978-03, 978-05 never loaned; borrower 4 (Deniz) never borrowed.
]);

// ---------------------------------------------------------------------------
// 5. Real world — join: inner join books with loans, then with borrowers
// ---------------------------------------------------------------------------

echo "\n== join (inner) ==\n";
// Which books are currently loaned, and by whom?
$loaned = $books->asEnumerable()
    ->join(
        $loans->asEnumerable(),
        fn(array $b): string => $b[0],       // outer key: isbn
        fn(array $l): string => $l[0],       // inner key: isbn
        fn(array $b, array $l): array => [$b[1], $l[1]], // result: [title, borrowerId]
    );
foreach ($loaned as $row) {
    echo "loaned: $row[0] by borrower #$row[1]\n";
}

// ---------------------------------------------------------------------------
// 6. Real world — groupJoin: one borrower, MANY loans, no cartesian product
// ---------------------------------------------------------------------------

echo "\n== groupJoin ==\n";
// Group each borrower's loans: groupJoin keeps the OUTER flow length
// (one result per borrower), inner matches arrive as a stream.
$byBorrower = $borrowers->asEnumerable()
    ->groupJoin(
        $loans->asEnumerable(),
        fn(array $br): int => $br[0],        // outer key: borrowerId
        fn(array $l): int => $l[1],          // inner key: borrowerId
        fn(array $br, iterable $loanStream): array => [
            $br[1],                            // borrower name
            count(iterator_to_array($loanStream)), // how many loans
        ],
    );
foreach ($byBorrower as $row) {
    echo "borrower $row[0]: $row[1] loan(s)\n";
}
// Deniz (id 4) appears with 0 loans — groupJoin does NOT drop him.

// ---------------------------------------------------------------------------
// 7. Real world — leftJoin / rightJoin / fullJoin
// ---------------------------------------------------------------------------

echo "\n== leftJoin ==\n";
// Every book, loaned or not. In a leftJoin the result selector receives
// the matched INNER ELEMENT (one call per match), or NULL when the outer
// element has no match at all:
$leftJoin = $books->asEnumerable()
    ->leftJoin(
        $loans->asEnumerable(),
        fn(array $b): string => $b[0],
        fn(array $l): string => $l[0],
        fn(?array $b, ?array $l): array => [
            $b[1],
            $l === null ? 0 : 1,
        ],
    );
foreach ($leftJoin as $row) {
    echo "book $row[0]: $row[1] loan(s)\n";
}

echo "\n== rightJoin ==\n";
// Every loan, matched book or not. rightJoin flips the roles: the INNER
// source is walked, and the result selector receives (outerElement|null,
// innerElement) — the unmatched side arrives as NULL:
$rightJoin = $loans->asEnumerable()
    ->rightJoin(
        $books->asEnumerable(),
        fn(array $l): string => $l[0],
        fn(array $b): string => $b[0],
        fn(?array $b, array $l): array => [
            $l[0],                                   // isbn
            $b === null ? '-' : $b[1],                // matched book title or '-'
        ],
    );
foreach ($rightJoin as $row) {
    echo "loan $row[0]: $row[1]\n";
}

echo "\n== fullJoin ==\n";
// Union of both sides: every book AND every loan appears at least once:
$fullJoin = $books->asEnumerable()
    ->fullJoin(
        $loans->asEnumerable(),
        fn(array $b): string => $b[0],
        fn(array $l): string => $l[0],
        fn(?array $b, ?array $l): string => ($b[1] ?? '?') . ' / ' . ($l[1] ?? '-'),
    );
foreach ($fullJoin as $row) {
    echo "full: $row\n";
}

// ---------------------------------------------------------------------------
// 8. Real world — countBy per genre (see 06 for the full family)
// ---------------------------------------------------------------------------

echo "\n== countBy genre ==\n";
$perGenre = $books->asEnumerable()
    ->countBy(fn(array $b): string => $b[2]);
foreach ($perGenre as $pair) {
    echo 'genre ', $pair->getKey(), ': ', $pair->getValue(), "\n";
}

echo "\nDone.\n";