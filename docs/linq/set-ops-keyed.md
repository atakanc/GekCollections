# Set operations and the keyed surface

Two families that answer "which elements are duplicates" and "how do I
address elements by key".

## Set operations

| Operator | Meaning | By-variant |
|---|---|---|
| `distinct` | first element per value | `distinctBy(keySelector)` — first element per KEY |
| `except` | elements of A not in B | `exceptBy(B, keySelector)` |
| `exceptKey(keys)` | elements whose KEY is not in the list | — |
| `intersect` | elements in both | `intersectBy(B, keySelector)` |
| `union` | elements of either | `unionBy(B, keySelector)` |
| `sequenceEqual` | same elements IN THE SAME ORDER | — |

The `...By` variants compare the PROJECTED key, not the element; pass an
equality comparer when the key type needs custom semantics. `sequenceEqual`
is the only order-sensitive member of the family — the set operations are
not.

```php
$rowsA->exceptBy($rowsB, fn(array $r): int => $r['id']);
// elements of A whose 'id' is not among B's ids
```

## The keyed surface

A stream's KEY is addressable; its VALUE is not. Give the stream
meaningful keys first, then look up:

```php
$keyed = $parcels->asEnumerable()
    ->withKeys(fn(array $p): string => $p[0]);   // tracking number becomes the key

$keyed->elementByKey('TR-001');        // throws when the key is missing
$keyed->elementByKeyOrDefault('TR-999', $default);
$keyed->get('TR-002', 'fallback');     // default instead of throwing
$keyed->containsKey('TR-004');          // alias: has()
```

The operators that produce or consume keys:

| Operator | What it does |
|---|---|
| `withKeys(keyFn)` | replace every element's key |
| `mapWithKeys(fn)` | build a new keyed stream; the callback returns a `[key, value]` tuple (plain array) or null to skip |
| `combine(keys)` | the STREAM provides keys, the argument provides values |
| `flip()` | swap the key and value roles of the stream |
| `normalizeKeys(preserveOldKeys?)` | re-index to 0,1,2... (or keep old keys as values) |
| `toDictionary(keySelector?)` | materialize as a `Dictionary` |
| `only(keys)` / `exceptKey(keys)` | filter by key |
| `values()` / `keys()` / `entries()` | drop keys / drop values / `[key, value]` tuples |

Two traps worth memorizing:

- `elementByKey` looks at the stream's KEY, not its values. A value-only
  stream keys itself 0, 1, 2... — `withKeys` first.
- `mapWithKeys`'s callback returns a tuple ARRAY `[$key, $value]`, not a
  `KeyValuePair` and not an associative array.

## See also

- [Dictionary](../collections/dictionary.md) — the keyed collection the stream terminals feed
- [Examples](../examples.md) — `examples/08-set-ops-keyed.php` runs every row above