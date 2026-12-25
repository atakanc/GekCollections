<?php

declare(strict_types=1);

/**
 * Example 05 — PriorityQueue: ordering contract and pair handling.
 *
 * Run:  php examples/05-priority-queue.php
 *
 * The default comparer is ordinal; dequeue order = priority ascending.
 * The order among equal-priority elements is NOT guaranteed.
 */

require __DIR__ . '/../vendor/autoload.php';

use Gek\Collections\Comparer;
use Gek\Collections\PriorityQueue;

// Default: ordinal (byte order).
$pq = new PriorityQueue([['banana', 2], ['apple', 1], ['cherry', 3]]);
echo "dequeue order: ";
$order = [];
while ($pq->count() > 0) {
    [$element, $priority] = [null, null];
    $pq->tryDequeue($element, $priority);
    $order[] = "$element($priority)";
}
echo implode(' -> ', $order), PHP_EOL;

// Custom comparer: longest string first (descending by length).
$byLength = new PriorityQueue(
    [['a', 'short'], ['bb', 'medium'], ['ccc', 'long']],
    Comparer::createFromCallable(fn(string $a, string $b): int => strlen($b) <=> strlen($a))
);
$order = [];
while ($byLength->count() > 0) {
    $byLength->tryDequeue($element, $priority);
    $order[] = $element;
}
echo "by length:      ", implode(' -> ', $order), PHP_EOL;

// Empty queue: dequeue throws, tryDequeue returns false.
$empty = new PriorityQueue();
try {
    $empty->dequeue();
} catch (\Gek\Collections\Exceptions\InvalidOperationException $e) {
    echo "empty dequeue:  ", substr($e->getMessage(), 0, 50), "…", PHP_EOL;
}
echo "tryDequeue:     ", var_export($empty->tryDequeue($e2, $p2), true), PHP_EOL;

echo PHP_EOL, "Done.", PHP_EOL;