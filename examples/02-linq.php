<?php

declare(strict_types=1);

/**
 * Example 02 — the LINQ query engine (Enumerable).
 *
 * Run:  php examples/02-linq.php
 *
 * Chained operators are lazy and return a new EnumerableInterface;
 * terminal operators produce the final value.
 */

require __DIR__ . '/../vendor/autoload.php';

use Gek\Collections\Enumerables\Enumerable;

// Wrap a plain PHP array.
$numbers = Enumerable::wrap(range(1, 20));

// Chained (lazy) operators build a query; nothing runs until a terminal.
$query = $numbers
    ->where(fn(int $n, mixed $key): bool => $n % 2 === 0)   // evens
    ->select(fn(int $n): int => $n * $n)                    // squares
    ->orderBy(fn(int $n): int => -$n);                       // descending

echo "squares desc: ", implode(', ', iterator_to_array($query)), PHP_EOL;

// Terminal operators materialize the result.
echo "count:  ", $query->count(), PHP_EOL;
echo "first:  ", $query->first(), PHP_EOL;
echo "toArray:", implode(', ', $query->toArray()), PHP_EOL;

// Keyed operations.
$keyed = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3])
    ->where(fn(int $v, mixed $k): bool => $v > 1);
echo "keyed:  ", implode(', ', iterator_to_array($keyed)), PHP_EOL;

// Set operations between streams.
$even = Enumerable::wrap(range(2, 10, 2));
$prime = Enumerable::wrap([2, 3, 5, 7]);
echo "intersect: ", implode(', ', iterator_to_array($even->intersect($prime))), PHP_EOL;
echo "union:     ", implode(', ', iterator_to_array($even->union($prime))), PHP_EOL;

echo PHP_EOL, "Done.", PHP_EOL;