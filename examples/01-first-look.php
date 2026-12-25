<?php

declare(strict_types=1);

/**
 * Example 01 — first look at the library.
 *
 * Run:  php examples/01-first-look.php
 *
 * Shows the basic collection types, their core operations and the
 * order each one guarantees.
 */

require __DIR__ . '/../vendor/autoload.php';

use Gek\Collections\ArrayList;
use Gek\Collections\Dictionary;
use Gek\Collections\HashSet;
use Gek\Collections\Queue;
use Gek\Collections\Stack;

// ArrayList: insertion order, index access, ListInterface surface.
$colors = new ArrayList(['red', 'green', 'blue']);
echo "colors: ", implode(', ', $colors->toArray()), PHP_EOL;
echo "index:  ", $colors->getRange(0, 1)[0], PHP_EOL;   // 'red'
echo "count:  ", $colors->count(), PHP_EOL;

// Dictionary: hash-indexed key/value store.
$scores = new Dictionary(['alice' => 10, 'bob' => 7]);
$scores['carol'] = 3;
echo "alice:  ", $scores['alice'], PHP_EOL;
echo "keys:   ", implode(', ', iterator_to_array($scores->getKeys())), PHP_EOL;

// HashSet: unique elements, set operations.
$set = new HashSet([1, 2, 3]);
$set->add(2);              // duplicate — not added again
echo "set:    ", implode(', ', $set->toArray()), PHP_EOL;
echo "count:  ", $set->count(), PHP_EOL;

// Queue: FIFO.
$queue = new Queue([1, 2, 3]);
echo "dequeue:", $queue->dequeue(), PHP_EOL;   // 1

// Stack: LIFO.
$stack = new Stack([1, 2, 3]);
echo "peek:   ", $stack->peek(), PHP_EOL;       // 3 (top)
echo "pop:    ", $stack->pop(), PHP_EOL;        // 3

echo PHP_EOL, "Done.", PHP_EOL;