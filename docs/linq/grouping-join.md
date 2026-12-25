# Grouping and joins

Two families that answer "which elements belong together" — grouping
partitions ONE sequence, joins combine TWO.

## groupBy — partition one sequence

```php
$words = Enumerable::wrap(['apple', 'avocado', 'banana', 'blueberry', 'cherry']);

foreach ($words->groupBy(fn(string $w): string => $w[0]) as $group) {
    echo $group->getKey(), ': ', implode(', ', iterator_to_array($group)), "\n";
}
// a: apple, avocado
// b: banana, blueberry
// c: cherry
```

Each group is a `Grouping`: `getKey()` plus the grouped elements. The
Grouping itself is `Countable` and `IteratorAggregate` — iterate it
directly or call `count()` on it. Groups arrive in first-seen order.

## The grouped terminals

| Terminal | Shape |
|---|---|
| `toGroupedArray(keySelector, itemSelector?)` | plain PHP array: group key => list |
| `toGroupedDictionary(keySelector, itemSelector?)` | a `Dictionary` of groups |
| `toLookup(keySelector, elementSelector?)` | a `Lookup` — ArrayAccess + Countable |
| `countBy(keySelector)` | stream of `KeyValuePair<TKey, int>` |
| `aggregateBy(keySelector, seed, accumulator)` | stream of `KeyValuePair<TKey, TAcc>` |

A `Lookup` is read with `$lookup['a']`, probed with `isset()` /
`contains()`; a missing key yields an EMPTY group, not an error:

```php
$lookup = $words->toLookup(fn(string $w): string => $w[0]);
$lookup['a'];              // Grouping: apple, avocado
isset($lookup['z']);       // false — but $lookup['z'] is an empty group
```

## Joins — combining two sequences

All five joins take the same five arguments: the inner source, an outer
key selector, an inner key selector, a result selector, and an optional
equality comparer. What differs is the result selector's contract:

| Join | Result selector receives | Unmatched side |
|---|---|---|
| `join` | `(outerElement, innerElement)` — one call per match | outer element produces NOTHING |
| `groupJoin` | `(outerElement, iterable $innerStream)` — one call per outer element | empty stream, outer element KEPT |
| `leftJoin` | `(outerElement, innerElement?)` — null when no match | outer element KEPT with null |
| `rightJoin` | `(outerElement?, innerElement)` — null when no match | inner element KEPT with null |
| `fullJoin` | `(outerElement?, innerElement?)` | both sides kept |

Real-world shape — a library (books, borrowers, loans):

```php
// Which books are loaned, and by whom? (inner join)
$books->asEnumerable()->join(
    $loans->asEnumerable(),
    fn(array $b): string => $b[0],     // outer key: isbn
    fn(array $l): string => $l[0],     // inner key: isbn
    fn(array $b, array $l): array => [$b[1], $l[1]],
);

// One row per borrower, even with zero loans (groupJoin keeps outer length)
$borrowers->asEnumerable()->groupJoin(
    $loans->asEnumerable(),
    fn(array $br): int => $br[0],
    fn(array $l): int => $l[1],
    fn(array $br, iterable $loanStream): array => [$br[1], count(iterator_to_array($loanStream))],
);
```

Note the `groupJoin` result selector: the second parameter is a STREAM,
not a single element — it arrives empty for a borrower with no loans, so
the outer flow length is preserved (no cartesian product, no dropped rows).

## See also

- [Aggregation](aggregation.md) — countBy/aggregateBy are groupBy compositions
- [Examples](../examples.md) — `examples/07-grouping-join.php` runs every shape above