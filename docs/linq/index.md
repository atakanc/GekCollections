# LINQ — the query engine

`Enumerable` is the lazy query engine behind every collection.
Reach it through the explicit entry point `asEnumerable()`; raw PHP
objects can be brought in with `Enumerable::wrap()`.

```php
use Gek\Collections\ArrayList;

$orders = new ArrayList([[1, 250.0], [2, 80.5], [3, 999.9]]);

$total = $orders
    ->asEnumerable()                 // the official, explicit LINQ entry
    ->where(fn(array $o) => $o[1] > 100)
    ->sum(fn(array $o) => $o[1]);
```

Generics flow through the whole chain: `where`/`select`/`orderBy` and
friends are typed at PHPStan level 6, verified by a dedicated type-flow
probe suite. `toArray()` is the single structural exit gate; every other
conversion goes through the terminal chain.

## Operator families

- [Aggregation](aggregation.md) — sum/average/min/max, aggregate, countBy
- [Grouping & joins](grouping-join.md) — groupBy, toLookup, the five joins
- [Set operations & the keyed surface](set-ops-keyed.md) — distinct/except/intersect/union, keys
- [Slicing & flattening](slicing-flattening.md) — take/skip, chunk, ofType/cast
- [Quantifiers & control](quantifiers-control.md) — all/any, cache/when/pipe, conversion terminals
- [Ordering](ordering.md) — the order/sort families

### LINQ operator table

Lazy operators return a new `EnumerableInterface`; terminals consume the chain.

| Category | Operators |
|---|---|
| Filtering | `where`, `ofType(string\|callable)`, `skip`, `skipLast`, `skipWhile`, `skipUntil`, `take`, `takeLast`, `takeWhile`, `takeUntil`, `limit($skip, $take)` |
| Projection | `select`, `selectMany`, `cast(string, coerce)`, `append`, `appendKeyed`, `prepend`, `prependKeyed`, `concat`, `concatAll`, `defaultIfEmpty`, `reverse`, `chunk($size, ?keySelector)` |
| Side effects | `peek(fn)` (lazy, chainable), `each(fn)` (terminal) |
| Ordering | `order`, `orderBy`, `orderByDescending`, `orderDescending`, `orderByKey`, `orderByKeyDescending`, `sort`, `sortDesc`, `sortKey`, `sortKeyDesc` (F.27-G3: `sort*` ailesi `order*` alias'laridir), `thenBy`, `thenByDescending` (on `OrderedEnumerable`), `shuffle` |
| Set | `distinct`, `distinctBy`, `union`, `unionBy`, `intersect`, `intersectBy`, `except`, `exceptBy`, `merge($other, ?eq, KeyConflict)`, `only($keys)`, `exceptKey($keys)` |
| Aggregation | `count(?fn)`, `sum(?fn)`, `average(?fn)`, `min/max(?comparer)`, `minBy/maxBy($selector, ?comparer)`, `min/maxSelectedValue($selector, ?comparer)`, `*OrDefault` variants, `all(fn)`, `any(?fn)`, `aggregate(fn, $start, ?resultFn)`, `sequenceEqual(?eq, ?compareKeys)`, `groupBy`, `countBy`, `aggregateBy`, `groupJoin`, `join`, `leftJoin`, `rightJoin`, `fullJoin`, `zip`, `toGroupedArray`, `toGroupedDictionary` |
| Elements | `first`, `last`, `single`, `elementAt($index)`, `elementByKey($key)`, `get($key, $default)`, `*OrDefault` variants, `*Entry` / `*EntryOrDefault` variants (return `[$key, $value]`) |
| Conversion (terminals) | `toArray($preserveKeys, KeyConflict)`, `toDictionary($keyFn, $elFn, ?eq, KeyConflict)`, `toList`, `toHashSet`, `toCollection`, `toLookup($keyFn, $elFn, ?eq)`, `normalizeKeys`, `cache` |
| Keyed projection (F.27-G6b) | `withKeys($fn)`, `mapWithKeys($fn)`, `flip()`, `entries()`, `values()`, `keys()`, `combine($keys)`, `containsKey($key)`, `has($key)` (alias) |

**Set/merge key contract (F.27-G4).** `concat`/`concatAll` drop keys —
the whole stream is re-indexed `0,1,2…` (same rule as `append`/`prepend`;
`merge` is the key-preserving join). Set operators (`union`/`intersect`/
`except` + `*By`) keep keys (first-seen wins) and produce **unique**
results (.NET semantics: `intersect` consumes matches via `remove()`, so
repeats in *both* streams dedup). In `*By` variants the second stream
carries the raw keys to compare — the selector applies to the first
stream only (`.NET ExceptBy`/`IntersectBy` parity; `unionBy` is the
documented exception: it selects both streams). `merge($other, ?eq,
KeyConflict)` keeps keys and resolves collisions by policy — default
`KeyConflict::Throw` (no silent data loss); insertion order is preserved
and a conflicting entry keeps its first-seen position. `only($keys)` /
`exceptKey($keys)` filter by key (keys preserved; direction-independent).

**Grouping contract (F.27-G5a).** `groupBy` yields one `Grouping` per group,
keyed by the group key, in first-seen (insertion) order; groups are
`Countable` + `IteratorAggregate` + `ArrayAccess<int, TValue>` (int offsets
only — `isset($g[null])` is `false`, unlike the pre-G5a loose check). The
`resultSelector($key, $grouping)` stream keeps the **group key** as its
stream key (`toArray(true)` no longer loses it — the old counter-key was a
bug). `elementSelector: null` adds the element itself. `countBy` /
`aggregateBy` compose `groupBy` + `resultSelector` (no second engine) and
emit `KeyValuePair<groupKey, …>`; the accumulator's third parameter is the
**group key**, not the element's stream key. Lookup misses (`$lookup[$k]`)
return a shared empty stream (identity-stable; `Enumerable` is stateless).


**Terminal key contract (F.27-G6c).** `toArray($preserveKeys: true, $onConflict)`
resolves duplicate keys by policy — default `KeyConflict::Throw` (the old silent
last-wins was data loss; `LastWins` is its explicit spelling). Keys that PHP
arrays cannot carry (object/float/null) throw `InvalidOperationException` with a
redirect to `toDictionary()`/`toHashSet()` — never a silent coercion.
`toDictionary($keyFn, $elFn, ?eq, $onConflict)` applies the same policy through
the dictionary's single-probe insert (`addKeyValueWithConflict` — the B2 fix:
no "try, then ask the policy" double hashing); a null key always throws
`InvalidArgumentException` regardless of policy. `toGroupedArray`/
`toGroupedDictionary` accumulate — collisions are expected there, so they carry
no policy. All terminal selectors take exactly `($value, $key)` (2.28 m1).

**Join contract (F.27-G5b).** All five joins (`join`/`groupJoin`/
`leftJoin`/`rightJoin`/`fullJoin`) drop keys -- the result stream is
re-indexed `0,1,2…`. `join` emits one row per matching pair (cartesian on
multi-match); an unmatched outer element produces nothing. `groupJoin`
keeps every outer element and hands the inner side as a (possibly empty)
grouping. `leftJoin` keeps unmatched outer elements with a `null` inner
fill; `rightJoin` keeps unmatched inner elements with a `null` outer
fill; `fullJoin` keeps both sides -- emission order: matches (in outer
order), then unmatched outer, then unmatched inner. Selectors take
exactly `($value, $key)` (2.28 m1); `resultSelector($outer, $inner)`
receives `null` on the filled side. Engines are stateless (fresh Lookup
per consumption); the old `SecondIteratorInterface` was deleted with this
migration (zero consumers -- proof in changelog).

**Keyed projection contract (F.27-G6b).** `withKeys($fn)` re-keys values (value untouched, `$fn($value, $key)`); `mapWithKeys($fn)` emits one entry per element and SKIPS `null` returns (Laravel rule; a `[k,v]`-shaped 2-element array is a pair, any other return is `InvalidArgumentException`); `flip()` swaps key/value (no collision policy in the stream — uniqueness is a terminal decision, see G4 `appendKeyed`); `entries()` yields `[$key, $value]` tuples under sequential keys; `values()` re-indexes `0,1,2…`; `keys()` yields the keys as values (O(1) count via `array_keys` when the source is a PHP array); `combine($keys)` pairs the stream's VALUES with the given keys and stops at the shorter side (count = `min` when both sides are known). `containsKey` uses the `===`-based `ReferenceEqualityComparer` (identity key lookup — matches `Dictionary`'s default); `has()` is its alias. `cast(string, coerce: false)` is a STRICT type check (no coercion, no silent data loss — the old silent `(int)'x' === 0` behavior was removed); `coerce: true` opts into conversion. Both accept the full type-expression grammar (`"int|float"`, `"?int"`, class/interface names) shared with `ofType` via `TypeExpressionParser`; the callable target was removed from `cast` (use `select`). `normalizeKeys($preserveOldKeys)` keeps its name: `false` ≡ `values()`, `true` ≡ `entries()` (yields `[$key,$value]` tuples — the old `KeyValuePair` output followed the G6a Entry decision).

**Keyed injection contract (F.27-G2b).** `append`/`prepend` drop keys —
the whole stream is re-indexed `0,1,2…` (one rule for the whole stream;
the injected value is not special-cased). To keep keys and add one keyed
entry, use `appendKeyed($key, $value)` / `prependKeyed($key, $value)` —
no conflict policy: a colliding key yields two records in the stream,
uniqueness is a terminal decision (`toDictionary(onConflict: …)`).
`chunk($size, $keySelector)` names each chunk by `keySelector($chunk, $index)`
(chunk *inner* keys always drop). `peek($fn)` is lazy and chainable (the
action runs during consumption); `each($fn)` is terminal (consumes now).
`sequenceEqual` compares by value in access order (LINQ semantics). Pass`compareKeys: true` to also compare keys positionally — useful for dictionary
and associative sequences; keys are measured with the same comparer as values
(default `false`).

The `*OrDefault` family uses **conditional type flow**: the `TDefault`
template carries the default's value into the return type, so a same-typed
default stays the element type (e.g. `firstOrDefault(0)` on `int` is `int`)
while a foreign default widens to a union (`firstOrDefault('x')` is
`int|string`). The `OrNull` family was removed in F.27-G6a: it conflated a
null *element* with "not found". The Entry family (`firstEntry`, `lastEntry`,
`singleEntry`, `elementAtEntry`, `maxByEntry`, `minByEntry`, `elementByKey`)
returns `array{0:array-key,1:TValue}|null` — a present entry is always a
2-element array, so a null element is never mistaken for absence. Verified by
the flow-probe suite, not just by convention.
