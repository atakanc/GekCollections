# Aggregation

Fold a sequence down to a value. Every operator in this family appears in
two shapes, and the difference is the single most common source of
confusion — read the two shapes first.

## The two shapes: comparer vs selector

```php
// max($comparer) — the callable is a COMPARER: (a, b) => int
$maxAmount = $orders->max(fn(array $a, array $b): int => $a[3] <=> $b[3]);

// maxBy($selector) — the callable is a SELECTOR: (element, key) => value
$largestOrder = $orders->maxBy(fn(array $o): float => $o[3]);
```

`max()` with a comparer returns the ELEMENT that wins the comparison;
`maxBy()` returns the ELEMENT whose selected value is extreme. Both return
elements, never keys — for keys use the Entry variants below.

## sum / average / count

```php
$numbers = Enumerable::wrap(range(1, 10));

$numbers->sum();                                  // 55
$numbers->sum(fn(int $n): int => $n * $n);         // 385
$numbers->average();                                // 5.5
$numbers->count();                                    // 10
$numbers->count(fn(int $n): bool => $n % 2 === 0);   // 5
```

`average()` throws `InvalidOperationException` on an empty source;
`count()` never does (empty is 0).

## min / max family

| Operator | Returns | Empty source |
|---|---|---|
| `min` / `max` | the winning ELEMENT | throws |
| `minBy` / `maxBy` | the ELEMENT with the extreme selected value | throws |
| `minOrDefault` / `maxOrDefault` | the winning element, or your default | returns default |
| `minByOrDefault` / `maxByOrDefault` | element or default | returns default |
| `minSelectedValue` / `maxSelectedValue` | the VALUE behind the extreme element | throws |
| `minSelectedValueOrDefault` / `maxSelectedValueOrDefault` | value or default | returns default |
| `minByEntry` / `maxByEntry` | `[key, element]` tuple | throws |
| `minByEntryOrDefault` / `maxByEntryOrDefault` | tuple or your default entry | returns default |

Real-world shape — a shop order book `[orderId, customerId, category, amount, isPaid]`:

```php
// Largest order amount, and WHERE it was:
$maxEntry = $orders->asEnumerable()->maxByEntry(fn(array $o): float => $o[3]);
// [$key, $element] — $maxEntry[1][0] is the order id

// Total per category (fold each group from a seed):
$totals = $orders->asEnumerable()->aggregateBy(
    fn(array $o): string => $o[2],                       // keySelector
    0.0,                                                    // seed
    fn(float $carry, array $o): float => $carry + $o[3],  // accumulator
);
```

## aggregate — the general fold

```php
$product = $numbers->aggregate(
    fn(int $carry, int $n): int => $carry * $n,   // accumulator
    1,                                              // seed
    fn(int $result): string => (string) $result,     // resultFn (optional)
);
```

## countBy — group then count

`countBy` yields `KeyValuePair<TKey, TAccumulate>` items, not an array
keyed by group — read them with `getKey()` / `getValue()`:

```php
foreach ($orders->asEnumerable()->countBy(fn(array $o): string => $o[2]) as $pair) {
    echo $pair->getKey(), ': ', $pair->getValue(), "\n";
}
```

## See also

- [Grouping & joins](grouping-join.md) — countBy/aggregateBy are groupBy compositions
- [Ordering](ordering.md) — the extremum family accepts a `ComparerInterface`
- [Examples](../examples.md) — `examples/06-aggregation.php` runs every row above