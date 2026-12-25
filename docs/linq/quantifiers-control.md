# Quantifiers, side effects and control flow

The operators that ask questions about a sequence, observe it, or steer
the chain itself.

## Quantifiers

```php
$numbers->all(fn(int $n): bool => $n > 0);    // true — every element
$numbers->any(fn(int $n): bool => $n > 5);   // true — at least one
$numbers->containsItem(4);                     // true — value present
```

`containsItem` takes an optional equality comparer; `all`/`any` accept a
null predicate (any() with no predicate answers "is the sequence non-empty").

## Side effects: each vs peek

```php
$numbers->each(function (int $n) use (&$count): void { $count++; });  // TERMINAL: walks once

$seen = [];
$quiet = $numbers->peek(function (int $n) use (&$seen): void { $seen[] = $n; });
// LAZY: nothing has run yet — $seen is still empty
$quiet->toArray();   // now the side effect fires, once per element
```

`each` is terminal (it consumes); `peek` is a lazy chain step (it fires
when a terminal downstream drains the chain).

## Control operators

```php
// when(): conditional chain step, evaluated at FIRST CONSUMPTION
$chain->when($cond, fn($e) => $e->where(...), fn($e) => $e->where(...));

// pipe(): hand the whole chain to a function, take what it returns
$piped = $numbers->pipe(fn($e) => $e->select(fn(int $n): int => $n * 10));

// partition(): one walk, two independent streams
[$matches, $nonMatches] = $numbers->partition(fn(int $n): bool => $n % 2 === 0);

// reject(): the complement of where
$numbers->reject(fn(int $n): bool => $n > 5);
```

`cache()` materializes the chain on first traversal; later traversals
replay from the cache instead of re-walking the source.

## Conversion terminals

| Terminal | Returns |
|---|---|
| `toArray(preserveKeys?, onConflict?)` | plain PHP array — the universal exit gate |
| `toDictionary(keySelector?, ...)` | a `Dictionary` |
| `toHashSet(equalityComparer?)` | a `HashSet` |
| `toList()` | an `ArrayList` |
| `toCollection(CollectionType, options?)` | any collection type |
| `tryGetNonEnumeratedCount(&$count)` | cheap count when the source knows its size |

`merge(other, equalityComparer?, onConflict?)` combines two streams;
duplicate keys hit the conflict policy — the default (`Throw`) raises,
`FirstWins` keeps the first value, `LastWins` overwrites.

## See also

- [Ordering](ordering.md) — the order/sort families
- [Examples](../examples.md) — `examples/10-misc.php` runs every row above