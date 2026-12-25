# GekCollections

**[Documentation site](https://atakanc.github.io/GekCollections/)** ·
[Packagist](https://packagist.org/packages/gek/collections) ·
`composer require gek/collections:^1.0`

A lightweight, performance-focused collection library for PHP with LINQ-style
`Enumerable` support — a port of .NET `System.Collections` + LINQ idioms to
modern PHP.

- **PHP ^8.5**, zero runtime dependencies
- **Type-safe LINQ**: generic type flow through 70+ operators (verified by
  PHPStan level 6 + a dedicated type-flow probe suite)
- **Hash collections with first-class key types**: `Dictionary` accepts
  `object`, `float` and `resource` keys — not just `int|string`
- **Sorted set with range queries**: `SortedSet` — `O(log n)` lookup,
  `O(1)` `min`/`max`/`getByIndex`, two-pointer set operations
- **Sorted dictionary**: `SortedDictionary` — same sorted-array engine as
  `SortedSet`, keys kept in comparer order; deterministic (sorted) iteration,
  `O(log n)` lookup, `object`/`float` keys
- **Insertion-ordered set**: `OrderedSet` — `HashSet` semantics (O(1)
  add/contains/remove) with iteration guaranteed in **insertion order**;
  set operations keep first-seen order
- **Insertion-ordered dictionary**: `OrderedDictionary` — `Dictionary`
  semantics (O(1) add/lookup/remove, `object`/`float` keys) with iteration
  guaranteed in **insertion order**; overwriting an existing key keeps its
  position (like Java `LinkedHashMap` / Python `dict`)
- **LINQ terminal chain**: `first/last/single/elementAt`, `where/select`,
  `orderBy/thenBy`, `groupBy`, `join`, `toDictionary`, `toCollection`, `aggregate`,
  `zip`, set operations and more
- **MIT license**

## Requirements

- PHP 8.5 or newer (tested on 8.5.11, Windows + Linux/Docker)
- `ext-mbstring` — **required** (multibyte string handling; the comparer
  family and `Enumerable::wrap("...")` depend on it)
- `ext-intl` — **optional**, but required for the culture-aware surface:
  `Comparer::culture()`/`invariant()`, `StringEqualityComparer::cultureAware()`
  and language-aware case conversion in `Str`. Everything else — including the
  **default ordering of `SortedSet`, `SortedDictionary` and `PriorityQueue`**,
  which is `Comparer::ordinal()` — works without intl. An ICU-backed call
  raises `NotSupportedException` instead of a fatal. There is deliberately no
  non-ICU fallback *inside* a culture-aware comparer: silently sorting
  differently per installed extension would be worse than a clear exception.
  The default is ordinal precisely because it is the only ordering that is
  identical on every runtime (byte order), whereas ICU's root collation itself
  varies with the linked ICU version.

## Installation

```bash
composer require gek/collections:^1.0
```

Runnable examples live in [`examples/`](examples/) — ten standalone scripts,
one per operator family, each shown as a minimal concept and again on a
realistic dataset. They double as a pre-release smoke test.

## Versioning

This library follows [Semantic Versioning](https://semver.org/):

| Increment | Meaning |
|---|---|
| **MAJOR** | Incompatible API change: removed/changed method signatures, interface or contract changes (e.g. the dictionary `toArray()` schema) |

| **PATCH** | Bug fixes, documentation, performance work — no behavior change |

**Deliberate exception (documented for honesty):** hash-based iterator keys are
*not* part of the contract. `HashSet` yields its *hash code* as the iteration
key (`foreach ($set as $hash => $value)`), and the internal string hash
algorithm is an implementation detail that may change in a minor release.
Do not persist or branch on those key values.

## The collections

| Class | .NET counterpart | Base | Notes |
|---|---|---|---|
| `ArrayList` | `List<T>` | PHP array | Dynamic ordered list |
| `LinkedList` | `LinkedList<T>` | Custom nodes | Fast head/tail insert/remove |
| `Stack` | `Stack<T>` | PHP array | LIFO |
| `Queue` | `Queue<T>` | PHP array + head index | FIFO, `O(1)` amortized dequeue (see [Queue design](#queue-design)) |
| `PriorityQueue` | `PriorityQueue<TElement,TPriority>` | Quaternary min-heap (two parallel arrays) | Priority ordering; `O(log n)` enqueue/dequeue, `O(1)` peek (see [Priority queue design](#priority-queue-design)) |
| `Dictionary` | `Dictionary<TKey,TValue>` | Native array + chaining | Rich API, `object/float` keys |
| `HashSet` | `HashSet<T>` | Native array (hash table) | Set semantics, custom comparers |
| `SortedSet` | `SortedSet<T>` | Sorted native array + binary search | Sorted set; `O(log n)` lookup, `O(n)` insert (see [Performance](#performance--complexity)) |
| `SortedDictionary` | `SortedDictionary<TKey,TValue>` | Sorted native array + binary search | Sorted keys; `O(log n)` lookup, `O(n)` insert, sorted iteration (see [Performance](#performance--complexity)) |
| `OrderedSet` | *(no .NET counterpart; Java `LinkedHashSet`)* | Hash index + slot native array | Set with **insertion-order** iteration; O(1) ops (see [Performance](#performance--complexity)) |
| `OrderedDictionary` | `Specialized.OrderedDictionary` *(ordinal API not ported)* | Hash index + slot SoA (two parallel arrays) | Dictionary with **insertion-order** iteration; O(1) ops; overwrite keeps position (see [Performance](#performance--complexity)) |
| `Enumerable` | `IEnumerable<T>` | Lazy LINQ engine | The query chain |

All collection classes implement `CollectionInterface` (since 1.0 `Queue`
too — see [Queue design](#queue-design)). The single exception is
`PriorityQueue`: it carries its own narrow contract, because
`CollectionInterface::add(mixed $item)` is not meaningful for a priority
queue — an entry also needs a priority (see
[Priority queue design](#priority-queue-design)).

> **Removed in 1.0:** the `Gek\Collections\Spl\*` wrapper family. SPL classes
> are not collections — they do not carry the `CollectionInterface` or
> comparison contracts, and their only added value was an `asEnumerable()`
> bridge. To query a raw SPL object, wrap it: `Enumerable::wrap($splObject)`.
> To bring your own type into the library, implement `AsEnumerableInterface`.

### The `CollectionInterface` contract

```php
interface CollectionInterface extends Countable, AsEnumerableInterface
{
    public function count(): int;
    public function clear(): void;
    public function add(mixed $item): void;
    public function addRange(iterable $items): void;
    public function contains(mixed $item): bool;
    public function remove(mixed $item): bool;
    /** Universal exit gate — see "Terminal / conversion contract". */
    public function toArray(): array;
}
```

**Design principle — query vs. chaining:** `CollectionInterface` carries only
*query/mutation* methods (count, contains, add, remove, clear). Chaining LINQ
operators (`where/select/orderBy/sum/...`) are **not** on the collection —
they live on the `Enumerable` terminal type, reached through `asEnumerable()`:

```php
use Gek\Collections\ArrayList;

$orders = new ArrayList([[1, 250.0], [2, 80.5], [3, 999.9]]);

$total = $orders
    ->asEnumerable()                 // the official, explicit LINQ entry
    ->where(fn(array $o) => $o[1] > 100)
    ->sum(fn(array $o) => $o[1]);
```

This keeps collection interfaces small and makes the LINQ boundary explicit.

## Terminal / conversion contract

**`array` is the single universal exit gate.** Every collection can be
converted directly to a PHP array via `toArray()`; every *other* conversion
goes through the `asEnumerable()` chain (`toCollection()`, `toDictionary()`,
`toList()`, `toGroupedArray()`, ...).

**Order rule — `toArray()` never disagrees with `foreach`.** The exit gate
follows the collection's own *access* order, so `toArray()`, `foreach`,
`asEnumerable()` and `json_encode()` always emit the same sequence:

| Collection | Order of `toArray()` (= order of `foreach`) |
|---|---|
| `ArrayList`, `LinkedList` | index order |
| `Queue` | FIFO — head first (does not drain the queue) |
| `PriorityQueue` | priority order — `dequeue()` order, lowest priority first (does not drain the queue) |
| `Stack` | **LIFO — top first, i.e. `pop()` order** (matches .NET `Stack<T>.ToArray()`) |
| `HashSet`, `Dictionary` | hash/bucket order — *not* a contract |
| `OrderedSet`, `OrderedDictionary` | insertion order |
| `SortedSet`, `SortedDictionary` | comparer order |

```php
$stack = new Stack([1, 2, 3]);   // 3 is on top
$stack->toArray();               // [3, 2, 1] — same as foreach, same as pop()
json_encode($stack);            // "[3,2,1]"
```

Key semantics differ by family (a written rule, enforced by contract tests):

| Family | `toArray()` returns |
|---|---|

| Dictionaries (`Dictionary`, `SortedDictionary`, `OrderedDictionary`) | `list<array{0: TKey, 1: TValue}>` — a dense int-keyed array of `[$key, $value]` pairs (`SortedDictionary` emits them in sorted key order, `OrderedDictionary` in insertion order) |

Why pair lists for dictionaries? PHP array keys can only be `int|string`,
while `Dictionary` accepts `object/float` keys. Keys cannot be preserved as
array keys, so every entry is emitted as a plain `[$key, $value]` pair — the
key survives losslessly in *value* position, and `toArray()` keeps its
library-wide promise of returning natural PHP types (no `KeyValuePair` leaks;
KVP remains the input type of `add()` and the element type of `toList()`):

```php
use Gek\Collections\Dictionary;

$d = new Dictionary();
$d->addKeyValue('a', 1);
$d->addKeyValue((object) ['id' => 42], 'object-key');

foreach ($d->toArray() as [$key, $value]) {
    // $key may be any type, including object/float
}
```

`ArrayList` additionally accepts an optional `bool $preserveKeys = false`
parameter (LSP-compatible widening). `Stack` does **not** — it has no
externally meaningful index, so it has no key-preservation mode.

### Targeted conversion: `toCollection()` and `toList()`

The conversion surface is four methods: `toList()`, `toDictionary()` and `toHashSet()` cover
the everyday targets; any other target type is named explicitly with
`toCollection(CollectionType, ?array $options)` — one entry point for all ten
collection types (there is no per-type `toArrayList()` helper: `toList()` already
produces `ArrayList`, so a second name would be a redundant asymmetry, while
`toHashSet()` returned in F.27-G6c-2a as the everyday counterpart of
`toList()`/`toDictionary()`; the enum covers every other type). The static type
follows the enum case:
`toCollection(CollectionType::Stack, ...)` is typed `Stack<T>` by PHPStan
(conditional return type), so there is no runtime cost and no loss of IDE
support.

```php
use Gek\Collections\CollectionType;

$items = $list->asEnumerable()->where($isEven);

$queue  = $items->toCollection(CollectionType::Queue);          // Queue<int>
$sorted = $items->toCollection(CollectionType::SortedSet, [      // SortedSet<int>
    'comparer' => fn(int $a, int $b) => $b <=> $a,              // descending
]);
```

`toList()` is the convenience terminal for the common "values into a list"
case: it returns an `ArrayList<T>` and **drops keys** (there is no
`preserveKeys` mode — select `[$key, $value]` pairs first if you need keys).

**Options contract (fail-fast).** `$options` accepts only keys the target
type actually supports; anything else throws `InvalidArgumentException` —
nothing is silently ignored:

| `CollectionType` case | `comparer` (`ComparerInterface|callable`) | `equalityComparer` (`EqualityComparerInterface`) |
|---|---|---|
| `ArrayList`, `LinkedList`, `Stack`, `Queue` | — | — |
| `HashSet`, `OrderedSet` | — | supported |
| `Dictionary`, `OrderedDictionary` | — | supported |
| `SortedSet`, `SortedDictionary` | supported | — |

- `comparer` (structural ordering) belongs to the `Sorted*` types only;
  `equalityComparer` belongs to the hash-based types only. Passing a key the
  target type does not own is an error, not a no-op.
- There is **no `capacity` option**: capacity is not a concept this library
  exposes (constructors size themselves).
- Omitted option = the target type's default comparer/equality comparer.

## Quick start

```php
use Gek\Collections\ArrayList;
use Gek\Collections\HashSet;
use Gek\Collections\Dictionary;
use Gek\Collections\Enumerables\Enumerable;

// 1) Build
$words = new ArrayList(['php', 'linq', 'collections']);

// 2) Query (lazy — nothing runs until a terminal)
$longWords = $words->asEnumerable()
    ->where(fn(string $w) => strlen($w) > 4)
    ->select(fn(string $w) => strtoupper($w));

echo $longWords->first();         // "COLLECTIONS"

// 3) Unique + set algebra
$set = new HashSet(['a', 'b', 'a', 'c']);
$set->exceptWith(['b']);          // {a, c}
$set->overlaps(['x', 'c']);       // true

// 4) Keyed lookup beyond int|string
$users = new Dictionary();
$users->addKeyValue(101, 'ada');
$profile = (object) ['id' => 102];             // keep the instance!
$users->addKeyValue($profile, 'grace');
$users->containsKey($profile);                 // true (object hash = identity)

// 5) Static sources
$even = Enumerable::range(0, 10)->where(fn(int $i) => $i % 2 === 0)->toArray();
$byThrees = Enumerable::range(2, 4, 3)->toArray();   // [2, 5, 8, 11] (step)
$down = Enumerable::range(10, 4, -2)->toArray();      // [10, 8, 6, 4] (negatif step)
$squares = Enumerable::infiniteSequence(fn(int $i) => $i ** 2)->take(4)->toArray(); // [0,1,4,9]
```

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

## Performance / Complexity

Amortized worst-case complexity per operation. `n` = element count, `m` =
size of the other collection.

| Collection | op | Big-O | Note |
|---|---|---|---|
| **ArrayList** | `add` | O(1) amortized | PHP array auto-grows |
| | `addRange(m)` | O(m) | single `array_splice` block |
| | `insert` / `removeAt` / `remove` | O(n) | linear shift / search + splice |
| | `removeRange` | O(n) | splice |
| | `removeAll` | O(n) | single pass + reassign |
| | `indexOf` / `lastIndexOf` | O(n) | linear + `equalsObjects` (default equality) |
| | `offsetGet` / `offsetSet` | O(1) | |
| | `index` | O(1) | bounds-checked lookup; out-of-range -> `null` |
| | `toArray` | O(n) | |
| | `sort` | O(n log n) | in-place `usort` (stable); default `Comparer::ordinal()` |
| | `binarySearch` | O(log n) | sorted-list contract; miss → `~insertIndex` |
| | `reverse` | O(n) | in-place |
| | `getRange` / `convertAll` / `findAll` | O(m) | new `ArrayList` (m = result size) |
| | `findIndex` / `findLastIndex` / `exists` / `trueForAll` | O(n) | predicate scan (early-exit) |
| **LinkedList** | `addFirst` / `addLast` / `removeFirst` / `removeLast` | O(1) | |
| | `addAfter` / `addBefore` / `removeNode` | O(1) | node-based (`.NET LinkedList<T>` parity) |
| | `find` / `findLast` / `contains` / `remove` | O(n) | linear walk (value-based `find` — `.NET` parity; distinct from `ArrayList::find` which takes a predicate) |
| | `reversed` | O(n) | lazy reverse walk (`asEnumerable()->reverse()` equivalent) |
| | `iteration` | O(n) | **live** ring walk (iteration-during-mutation policy): mid-loop `add` is seen; mid-loop `remove` keeps the removed node's `next`/`prev` so the loop still completes; no exception, infinite-loop risk is the caller's |
| | `clone` | O(n) | fresh ring of values (nodes are not shared; element objects are references — no deep copy) |
| **Stack** | `push` / `pop` / `peek` | O(1) | `array_pop` — tail, no shift |
| | `contains` / `remove` | O(n) | |
| **Queue** | `enqueue` / `dequeue` / `peek` | O(1) amortized | head index + lazy compaction; the original `array_shift` queue was O(n) dequeue (removed in 1.0). In 1.0 the SPL-inherited base was replaced by this own-storage engine: measured 1.25× native `\SplQueue` on enqueue, 2.8× on dequeue (n=100k, Win, re-measured 2026-10-27) — the usual userland-dispatch floor, and it bought the `CollectionInterface` contract + `JsonSerializable` (see [Queue design](#queue-design)) |
| | `clear` | O(1) | reset storage + head (was n × dequeue under the SPL base) |
| | `contains` / `remove` | O(n) | linear scan from the head (default equality); `remove` keeps the order of the rest |
| **PriorityQueue** | `enqueue` / `dequeue` | O(log n) | quaternary (4-ary) min-heap over two parallel arrays; `dequeueEnqueue` / `enqueueDequeue` cost a **single** sift-down — the top-K primitive |
| | `peek` / `count` | O(1) | the root is always the minimum |
| | `clear` | O(1) | |
| | `enqueueRange` (empty queue) / ctor | O(n) | heapify (Floyd), not n separate inserts |
| | `toArray` / iteration | O(n log n) | emits **dequeue order** (priority ascending); the heap itself is not drained |
| **Dictionary** | `addKeyValue` / `containsKey` / `removeByKey` | O(1) amortized | native array + short chains (no resize/rehash phase — the outer table is a PHP array, growth is handled in C) |
| | `containsValue` | **O(n)** | entry scan (comparer-supported) |
| | iteration | O(n) | bucket order (= insertion order when hashes are unique; chain-internal order is always insertion order). Order is **not a contract** |
| **HashSet** | `add` / `contains` / `remove` | O(1) amortized | |
| | `unionWith` / `exceptWith` / `intersectWith` | O(m) | |
| **SortedSet** | `add` | **O(n)** | binary search + `array_splice` memmove; the ctor is sort-once `O(n log n)` (per-item insertion is deliberately not done) |
| | `contains` / `indexOf` / `indexWhere` | O(log n) | binary search |
| | `remove` | O(n) | binary search + shift |
| | `min` / `max` / `getByIndex` | O(1) | |
| | `firstBy` / `lastBy` (range queries) | O(log n) | lower / upper bound |
| | `unionWith` / `exceptWith` / `intersectWith` | O(n+m) | two-pointer merge on sorted arrays |
| | `removeWhere` / `countWhere` | O(n) | single pass |
| | iteration | O(n) | snapshot iterator (rewind-time view, COW) — mutation during iteration is invisible to the running loop (iteration-during-mutation policy) |
| | `clone` | O(1) | native array COW |
| **OrderedSet** | `add` / `contains` / `remove` | O(1) amortized | hash index + slot array; `add` of an existing member is a no-op (order preserved) |
| | `unionWith` / `exceptWith` / `intersectWith` / `symmetricExceptWith` | O(m) | hash probes; result order = **first-seen** (existing members keep their positions) |
| | `isSubsetOf` / `isSupersetOf` / `overlaps` / `setEquals` | O(n) | early exit |
| | `removeWhere` | O(n) | single pass |
| | iteration | O(n) | snapshot iterator in **insertion order**; `key()` = 0-based index; mutation during iteration is invisible to the running loop (iteration-during-mutation policy) |
| | `clone` | O(1) | native array COW |
| **SortedDictionary** | `addKeyValue` / `offsetSet` (new key) | **O(n)** | binary search + `array_splice` memmove on two parallel arrays (keys + values); the ctor is sort-once `O(n log n)` |
| | `addRange(m)` | O(n + m) | sort-once merge: input sorted once, two-way merge into fresh arrays, single assignment; atomic — a duplicate/null key leaves the collection untouched |
| | `containsKey` / `offsetGet` / `offsetExists` | O(log n) | binary search on the sorted key array |
| | `removeByKey` / `offsetUnset` | O(n) | binary search + shift (two parallel splices) |
| | `offsetSet` (existing key) | O(log n) | binary search + in-place value write (no shift) |
| | `containsValue` | **O(n)** | value scan (comparer-supported) |
| | iteration | O(n) | snapshot iterator in **sorted key order** — mutation during iteration is invisible to the running loop (iteration-during-mutation policy) |
| | `clone` | O(1) | native array COW |
| **OrderedDictionary** | `addKeyValue` / `offsetSet` / `containsKey` / `removeByKey` | O(1) amortized | hash index + slot SoA (two parallel sparse arrays: keys + values); `addKeyValue` of an existing key throws (D2), `offsetSet` overwrites in place |
| | `offsetSet` (existing key) | O(1) | in-place value write — **position preserved** (K-4) |
| | `containsValue` | **O(n)** | value scan (comparer-supported) |
| | `removeWhere` | O(n) | single pass (key + value predicate) |
| | iteration | O(n) | snapshot iterator in **insertion order**; `key()` = real key (Dictionary parity); mutation during iteration is invisible to the running loop (iteration-during-mutation policy) |
| | `clone` | O(1) | native array COW |
| **Enumerable (LINQ)** | lazy ops | O(k) | k = elements produced; chains compose |
| | `first`/`last`/`single`/`any`/`all` | O(k) | early exit |
| | `count`/`sum`/`min`/`max` | O(n) | full scan (Countable fast path is O(1) where available) |
| | `orderBy` | **O(n log n)** | `usort`/`uasort` |
| | `distinct` / `groupBy` / `toDictionary` / `toCollection(HashSet)` | O(n) amortized | hash-based |
| | `join` / set ops | O(n+m) | |
| | `reverse` / `cache` | O(n) | buffer |

### Measured reference (n=100,000 — list scenario n=5,000 — median of 7 runs, PHP 8.5.11, opcache_cli off)

Windows / Linux medians differ in absolute terms (different platform) —
compare **relative order within one platform**, never across platforms.

Dictionary numbers are the F.11 two-layer engine (native array backing,
flat `[key, value]` singleton slots, short collision chains; see
[The collections](#the-collections)) with the F.22-E1 generator iterator
(rewind-time snapshot, no iterator class). Re-measured 2026-10-27 after
the M6 iterator retrofit — the iteration rows are new. Both platforms are
PHP 8.5.11 — compare relative order within one platform, never across
platforms.

| Workload (ms) | Windows — Dictionary | Windows — native array | Linux — Dictionary | Linux — native array |
|---|---|---|---|---|
| int insert | 26.3 | **4.9** | 13.1 | **2.8** |
| int lookup | 25.9 | **5.3** | 12.0 | **2.5** |
| int full foreach | 5.2 | **0.94** | 3.2 | **0.45** |
| int getKeys (vs `array_keys`) | 4.4 | **1.4** | 2.5 | **1.3** |
| int getValues (vs `array_values`) | 4.5 | **0.94** | 2.5 | **0.46** |
| int remove | 28.3 | **5.1** | 13.1 | **2.5** |
| str8 insert | 45.8 | **6.8** | 25.2 | **5.7** |
| str8 lookup | 44.6 | **5.6** | 21.6 | **2.9** |
| str8 full foreach | 5.5 | **0.96** | 4.3 | **0.46** |
| str8 remove | 47.8 | **5.5** | 23.7 | **3.2** |

HashSet (same hash engine as `Dictionary`, set semantics; F.22-E1
generator iterator; the native reference is `$a[$k] = true`):

| Workload (ms) | Windows — HashSet | Windows — native array | Linux — HashSet | Linux — native array |
|---|---|---|---|---|
| int add | 25.4 | **4.9** | 11.8 | **2.9** |
| int contains | 26.4 | **5.4** | 11.8 | **2.5** |
| int full foreach | 4.4 | **1.3** | 2.4 | **0.81** |
| int remove | 27.6 | **5.2** | 12.9 | **2.5** |
| str8 add | 43.9 | **6.6** | 22.5 | **4.9** |
| str8 contains | 44.5 | **5.6** | 20.7 | **2.8** |
| str8 full foreach | 5.1 | **1.4** | 2.7 | **0.80** |
| str8 remove | 46.3 | **5.6** | 22.3 | **3.3** |

ArrayList / LinkedList (n=5,000 — the O(n²)-total phases keep this
scenario small; F.22-E2 generator iterators: ArrayList snapshot, LinkedList
live ring + `reversed()` closure generator):

| Workload (ms) | Win — ArrayList | Win — native | Win — LinkedList | Linux — ArrayList | Linux — native | Linux — LinkedList |
|---|---|---|---|---|---|---|
| build (n adds) | **0.38** | 0.43 | 3.71 | 0.14 | **0.10** | 0.98 |
| full foreach | 0.18 | **0.09** | 0.46 | 0.10 | **0.02** | 0.13 |
| reversed() | — | — | 0.47 | — | — | 0.13 |
| insertHead | 68.7 | 131.8 | **3.9** | 68.6 | **55.6** | **1.3** |
| contains | 600.5 | **14.4** (`in_array`) | 1294.9 | 219.2 | **5.4** | 267.9 |
| removeHead | 62.6 | 124.4 | **3.3** | 61.2 | 61.1 | **0.95** |

Queue / Stack (n=100,000; F.21-10b/11b generator iterators — the iteration
rows are new; the SPL references have no iteration row — `foreach` over SPL
walks a different structure):

| Workload (ms) | Win — Queue | Win — `\SplQueue` | Linux — Queue | Linux — `\SplQueue` |
|---|---|---|---|---|
| enqueue / push | 6.97 | **5.58** | 3.25 | **2.88** |
| full foreach (FIFO) | 3.13 | — | 1.74 | — |
| dequeue / pop | 16.97 | **6.10** | 8.24 | **2.66** |

| Workload (ms) | Win — Stack | Win — `\SplStack` | Linux — Stack | Linux — `\SplStack` |
|---|---|---|---|---|
| push | 7.25 | **5.58** | 3.65 | **2.88** |
| full foreach (LIFO) | 3.61 | — | 1.94 | — |
| pop | 9.29 | **6.12** | 4.25 | **2.76** |

SortedSet (F.12 — sorted native array + binary search; median of 7 runs;
the native reference rows are a plain sorted array doing the same workload,
so the gap is per-operation userland dispatch, not algorithm; memory at
steady state is 41.9 B/element on Windows and 21.0 B/element on Linux —
the same as a native int array):

| Workload (ms) | Windows — SortedSet | Windows — native ref | Linux — SortedSet | Linux — native ref |
|---|---|---|---|---|
| build (100k random adds) | 14176.6 | 19.5 (append + sort) | 24041.5 | 14.4 (append + sort) |
| contains (O(log n)) | 197.8 | **59.9** | 89.0 | **31.1** |
| add+remove churn (K=2000) | 1698.2 | **716.4** | 2765.5 | **1402.5** |
| full foreach | 3.1 | **0.96** | 1.6 | **0.44** |
| ctor (sort-once) | 224.0 | — | 108.1 | — |
| small-n churn (n=50, 100k ops) | 95.7 | — | 42.5 | — |

SortedDictionary (F.12b — same sorted-array engine as `SortedSet`, two
parallel arrays; median of 7 runs; the native reference is a sorted key array
plus a parallel value array doing the same workload. The churn ratio is the
2× memmove of the two-array splice — still well under the 3× escape-valve
threshold on both platforms, so the engine is confirmed identical to
`SortedSet`):

| Workload (ms) | Windows — SortedDictionary | Windows — native ref | Linux — SortedDictionary | Linux — native ref |
|---|---|---|---|---|
| contains (O(log n)) | 199.1 | **56.3** | 90.3 | **33.9** |
| add+remove churn (K=2000) | 3416.9 | **1550.6** | 5504.7 | **2952.3** |
| full foreach | 3.6 | **0.91** | 2.0 | **0.49** |
| ctor (sort-once) | 303.3 | — | 215.1 | — |

OrderedSet (F.13 — hash index + slot native array; median of 7 runs; the
native reference is a plain `$a[$k] = true` array, which also preserves
insertion order in PHP — the gap is the library's strict-equality hashing and
the second (order) table. Memory is exactly 2× `HashSet` (83.9 / 41.9 B per
element Windows, 42.0 / 21.0 Linux): unavoidable, an ordered hash set stores
two hash tables — one keyed by hash, one keyed by slot (order)):

| Workload (ms) | Windows — OrderedSet | Windows — HashSet | Windows — native ref | Linux — OrderedSet | Linux — HashSet | Linux — native ref |
|---|---|---|---|---|---|---|
| int add | 32.2 | **24.9** | **5.1** | 16.9 | **12.0** | **2.8** |
| int lookup | 34.3 | **24.9** | **5.2** | 15.5 | **11.6** | **2.5** |
| int remove | 35.0 | **27.5** | **6.4** | 16.3 | **12.8** | **3.4** |
| str8 add | 50.7 | **42.3** | **6.4** | 27.3 | **22.6** | **5.7** |
| add+remove churn (K=2000) | 52.7 | 49.6 | **47.9** | 34.6 | 33.2 | **32.0** |
| full foreach (a) | 29.0 | **23.1** | **0.88** | 16.3 | **11.9** | **0.45** |
| ctor (iterable) | 27.1 | **19.5** | — | 14.7 | **9.7** | — |

(a) The `full foreach` row builds the 100k collection inside the timed step
(the `ctor` row prices it separately) — subtract to isolate the walk.

OrderedDictionary (F.14 — hash index + slot SoA; median of 7 runs; the
native reference is a plain assoc array, which also preserves insertion order
in PHP — the gap is the library's strict-equality hashing plus the order
tables. Memory is 125.8 B/element on Windows and 63.0 on Linux — *cheaper
than `Dictionary`* (257.9 / 237.0): Dictionary stores a `[key, value]` pair
array per hash slot, while OrderedDictionary's Struct-of-Arrays slots store
keys and values in two flat arrays. The churn ratio vs the native reference
is 1.14× (Windows) / 1.14× (Linux) — comfortably under the 3× escape-valve
threshold, and on par with `Dictionary` itself):

| Workload (ms) | Windows — OrderedDictionary | Windows — Dictionary | Windows — native ref | Linux — OrderedDictionary | Linux — Dictionary | Linux — native ref |
|---|---|---|---|---|---|---|
| int insert | 36.0 | **26.1** | **4.9** | 18.6 | **13.4** | **2.9** |
| int lookup | 36.7 | **25.2** | **5.3** | 15.6 | **12.4** | **2.5** |
| int remove | 41.0 | **27.3** | **6.5** | 18.8 | **13.6** | **3.4** |
| str8 insert | 54.8 | **46.7** | **6.4** | 29.1 | **24.9** | **5.1** |
| str8 lookup | 54.8 | **46.3** | **6.5** | 23.9 | **21.6** | **2.8** |
| str8 remove | 61.3 | **50.5** | **6.8** | 27.9 | **23.6** | **4.0** |
| add+remove churn (K=2000) | 57.5 | 55.2 | **50.5** | 36.6 | 33.0 | **31.9** |
| full foreach (a) | 36.4 | 34.0 | **1.8** | 19.7 | 17.0 | **1.3** |
| overwrite (existing key) | 42.0 | — | — | 16.7 | — | — |
| ctor (iterable) | 34.9 | **24.9** | — | 17.8 | **13.5** | — |

(a) The `full foreach` row builds the 100k collection inside the timed step
(the `ctor` row prices it separately) — subtract to isolate the walk.

**Full suite** (queue/stack/dict/set/list/contains/hash/sorted/sorteddict/
orderedset/ordereddict) lives in `tools/benchmark.php`:

```bash
composer benchmark                                   # all scenarios
composer benchmark -- --scenario=dict --n=100000
docker run --rm -v "$(pwd):/app:ro" gek-bench php -d memory_limit=1G tools/benchmark.php
```

### Choosing the right tool (an honest guide)

PHP's native array is a C-implemented hash table. If your keys are
`int|string` and performance is the priority, **a plain `array` + `isset` /
`unset` / `in_array` is faster than any collection in this library** — by
roughly 3–15× on insert/lookup/remove at 100k elements (measured, table
above). This is by design and the library does not hide it: the userland
dispatch per operation is a hard floor that no PHP-side engine can remove.

Use `Dictionary` when you need what a native array cannot do:

- **`object`, `float` or `resource` keys** (strict `===` semantics by default)
  — at 100k elements the Dictionary is the only option here (a native array
  cannot hold object keys at all)
- **custom `EqualityComparer`** (e.g. case-insensitive string keys)
- **`containsValue(?comparer)`**, `tryGetValue`, `removeAndOutValue`
- the **pair-list `toArray()` schema** and `DictionaryInterface` typing for
  dependency injection

Use `SortedSet` when you need a **sorted** set: deterministic iteration,
`min`/`max`/`getByIndex` in O(1), range queries (`firstBy`/`lastBy`) in
O(log n). The price: `add`/`remove` are O(n) memmove — fine up to the
tens of thousands of elements, and the sort-once ctor
(`new SortedSet($unsorted)`) is the intended build path. For heavy
random insert/remove on a large set, build in batches (sort-once) or
re-evaluate the data structure — the table above has the numbers.

Use `SortedDictionary` when you need a **sorted-key** dictionary: deterministic
(sorted) iteration and `O(log n)` lookup with `object`/`float` keys and custom
comparers. It shares `SortedSet`'s engine, so the same honest caveat applies:
`add`/`remove` are O(n) memmove (two parallel splices). For a dictionary where
key order does not matter, `Dictionary` (hash engine, O(1) amortized) is the
faster tool — reach for `SortedDictionary` only when you actually depend on the
sorted order.

Use `PriorityQueue` when you repeatedly need the **smallest** item (or, with a
reversed comparer, the largest) of a *changing* set: job scheduling, Dijkstra,
event simulation, or pulling the top-K out of a stream in `O(n log K)` instead
of sorting all of it in `O(n log n)`. `SortedSet` also answers `min`/`max` in
O(1), but every insert there is an O(n) memmove and it materialises every
intermediate result; the heap does neither. Two methods make the top-K loop
cheap: `dequeueEnqueue` and `enqueueDequeue` each cost a single sift-down
instead of a dequeue plus an enqueue.

Use `OrderedSet` when you need a set whose iteration order is **stable and
meaningful** (first-seen order survives add/remove/set-operations) while
keeping O(1) hash lookups — e.g. de-duplicating a stream without losing input
order. The price vs `HashSet`: one extra hash table (2× memory) and ~5–25%
time (worst measured: ctor and full foreach). If you don't depend on iteration order, `HashSet` is cheaper; if your
members are plain `int|string` and you don't need custom comparers, a native
array (`$a[$k] = true`) is faster and also insertion-ordered — `OrderedSet`
is for `object`/`float`/mixed members and comparer-driven equality. Note the
name: `OrderedSet` = *insertion* order; `OrderedEnumerable` (internal LINQ
type behind `orderBy/thenBy`) = *sort* order — unrelated concepts.

Use `OrderedDictionary` when you need a dictionary whose iteration order is
the **order you inserted keys** (cache headers, JSON field order, form-field
ordering) while keeping O(1) hash lookups and `object`/`float` keys.
Overwriting an existing key updates the value **in place** — the key keeps
its original position (Java `LinkedHashMap` / Python `dict` semantics). The
price vs `Dictionary`: one extra slot layer (still *cheaper* than
`Dictionary`'s per-slot pair arrays — see the memory row above) and a few
percent on insert/remove. If you don't depend on iteration order, `Dictionary`
is the default; if you need sorted keys, `SortedDictionary`. The same native-
array caveat applies: for plain `int|string` keys with no custom comparer, a
PHP array is faster and also insertion-ordered.

> **Naming note:** `OrderedSet` / `OrderedDictionary` keep **insertion**
> order (like Java `LinkedHashSet` / `LinkedHashMap`); `SortedSet` /
> `SortedDictionary` keep **comparer** order (like .NET `SortedSet<T>` /
> `SortedDictionary<TKey,TValue>`); `Enumerable::orderBy()` (via the internal
> `OrderedEnumerable`) sorts a *sequence*. Three different "orders", three
> different tools.


## Equality and hashing

Hash collections (`Dictionary`, `HashSet`, `OrderedSet`,
`OrderedDictionary`) compare keys through the collection's
`EqualityComparerInterface` — by default `EqualityComparer::Default()`, which
uses **strict equality** (`===`) *unless* the operand implements
`EquatableInterface`, in which case it delegates to the object's own
`equals()` / `getHashCode()`:

| Key type | Hash (reference comparer) | Note |
|---|---|---|
| `int` | identity (the value itself) | fast path — no per-call `gettype`/table work (F.11-pre) |
| `float` | `'f:' . (string)$f` through the string hash | PHP ≥7.1 guarantees float-to-string round-trip: distinct doubles → distinct strings → distinct hashes. `NaN` and `±0.0` map to fixed constants — `(string) NAN` emits `E_WARNING` on 8.5, and `-0.0 === 0.0` must hash equal (F.20d-1) |
| `string` | ≤ 64 bytes: `crc32($s) \| (crc32(strrev($s)) << 32)`; > 64 bytes: a full `xxh64` pass | thresholded hybrid, crossover measured at ~64 B; sampling was rejected (adversarial head/tail collisions), the long-string path is a complete pass (F.20d-1) |
| `bool` | fixed constants | distinct from each other and from `0` (F.20d-1) |
| `null` | fixed constant | (null keys are rejected on insert — D3) |
| `object` | `spl_object_id` (identity) | two different objects never collide; fast path (F.11-pre) — **unless** the object implements `EquatableInterface` (see below) |
| `array` | rolling mix of the first-K entries plus the last one (O(1) budget, depth cap 3) | reference mode **samples** — nothing is ever serialized (a closure inside a key must not explode the hash). The value comparer walks every element instead; see [Content equality](#content-equality-equalitycomparervalue) |

Rules of thumb:

1. **Equal objects must hash equally.** If you write a custom
   `EqualityComparerInterface`, `getHashCodeObject()` must return the same
   value for everything `equalsObjects()` calls equal — otherwise lookups
   break silently.
2. **Write a custom comparer when** your equality semantics differ from
   `===` (case-insensitive strings, value-object equality, ...) — the
   comparer is passed at construction:
   `new Dictionary(null, null, $myComparer)`.
3. **Hash-based iterator keys are not a contract.** `HashSet` yields the hash
   code as the `foreach` key; do not depend on it (see [Versioning](#versioning)).
4. **Case-insensitive or culture-aware key equality** is not the default
   (strict `===` is, on purpose — see the rule above). Use
   `StringEqualityComparer` for those scenarios:
   `new Dictionary(null, null, StringEqualityComparer::cultureAware('tr'))`
   (see [Encoding and locale](#encoding-and-locale)).

### Value equality: `EquatableInterface`

An object that implements `EquatableInterface` defines its **own** equality
and hash — the default comparer asks it instead of falling back to `===` /
`spl_object_id`:

```php
use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\HashSet;

final class Money implements EquatableInterface
{
    public function __construct(private int $cents) {}

    public function equals(mixed $other): bool
    {
        return $other instanceof self && $other->cents === $this->cents;
    }

    public function getHashCode(): int
    {
        return $this->cents;   // MUST match equals() — see rule 1 above
    }
}

$set = new HashSet();
$set->add(new Money(500));
$set->contains(new Money(500));   // true  — value equality
$set->add(new Money(500));
$set->count();                    // 1     — de-duplicated by value
```

Both halves move together: `equalsObjects()` delegates to `equals()` **and**
`getHashCodeObject()` delegates to `getHashCode()`. Fixing only one of them
would produce a subtler break (equal objects landing in different buckets).

Scope notes:

- **Objects that do not implement `EquatableInterface` are unaffected** —
  identity (`===`, `spl_object_id`) is still the fast path, at zero cost.
  For an identity-only object set, use `HashSet` with its default comparer
  (the former `ObjectStorageSet` was removed in F.20 — see the type-removal decision).
- **Sorting is unaffected**: `Comparer::compare()` already delegates to
  `ComparableInterface::compareTo()`; F.18 changed the equality side only.
- **`asEnumerable()` carries no comparer (stateless — the comparable is passed per call, never stored).** The
  LINQ chain defaults to `EqualityComparer::Default()`; it does *not* inherit
  the collection's structural comparer. To keep a `HashSet`'s custom comparer
  after crossing into the chain, pass it explicitly per call:

```php
$set = new HashSet($money, 0, $myComparer);
$set->asEnumerable()->distinct();                 // uses Default()
$set->asEnumerable()->distinct($myComparer);      // explicit pass (the only way)
```

### Content equality: `EqualityComparer::value()`

The default comparer answers "is this the *same* thing?". When you need "is
this the *same content*?", ask explicitly — collections themselves implement
no equality interface, and `==` / `===` stay exactly as PHP defines them:

```php
use Gek\Collections\EqualityComparer;

$VAL = EqualityComparer::value();      // content
$REF = EqualityComparer::reference();  // identity (what Default() returns)

$VAL->equalsObjects(new ArrayList([1, 2]), new ArrayList([1, 2]));  // true
$REF->equalsObjects($a, $a);                                        // true
$REF->equalsObjects($a, clone $a);                                  // false
```

Scalars compare with `===`; arrays compare by key set + values (order-
**in**sensitive, matching PHP's `==`); plain objects compare by class plus
their public properties, recursively; enums compare by case; closures and
resources are **always** identity (a structural walk would equate unrelated
closures, and nothing is ever serialized). `EquatableInterface` overrides in
**both** directions — your `equals()` wins over every rule above, so it must
stay consistent with your `getHashCode()`.

**Collections are compared as sequences** — "under the value comparer a
collection is a PHP array in its own `foreach` order". The gate is the
`AsEnumerableInterface` + `Traversable` pair, so every queryable type is
covered: the ten `CollectionInterface` types plus `Grouping`, `RangeIterator`
and `PriorityQueue` (F.29 — an identity-based gate had silently excluded
capable types that do not carry `CollectionInterface`, and they all compared
equal to each other):

1. same class (there is no cross-type equality: `HashSet` ≠ `OrderedSet`);
2. same structural comparer, when the type has one (equality comparer: same
   class; ordering comparer: `===` — a `SortedSet` built with a different
   comparer instance is a *different* collection, see the single-comparer-in-ctor rule);
3. same element count (an O(1) short-circuit when the type is `Countable`;
   otherwise the walk in step 4 detects the length difference);
4. element-by-element in `foreach` order — for dictionaries both feet of the
   `(key, value)` pair must match, and for a `Grouping` the group **key** is a
   foot too (it is exposed by `GroupingInterface::getKey()`, and a group *is*
   its key — same-content groups under different keys are not equal).

The rule reads the contract a type **exposes**, never its hidden state. A
`PriorityQueue` yields only elements in `foreach` (priorities are dropped), so
two queues with the same dequeue order are equal even when their priorities
differ — priority is internal ordering, not exposed content, exactly as
`HashSet`'s bucket layout is not a comparison foot.

Two consequences are deliberate. `Stack`/`Queue` compare in **access** order
(pop order / FIFO), the same rule `toArray()` follows. And `HashSet` iterates
in bucket order, so two sets holding the same values inserted in a different
order may compare `false` — set semantics (order-insensitive) belong to
`asEnumerable()->intersect()/union()` and friends, not to this comparer.

Hash follows equality: class + comparer tag + count + (for a `Grouping`) the
key + a rolling mix over the `foreach` sequence, so equal values always hash
equally. The walk is O(n) by design — correctness over speed, the same trade
the array rule makes.

## Structural vs. operational comparison

Two kinds of comparison exist and they are **not** interchangeable:

- **Structural** — defines the collection's own equality/ordering semantics.
  Given at construction, fixed for the object's lifetime, and may participate in
  serialization.
- **Operational** — changes what *one call* does. Passed per call, leaves no
  state in the collection, and is never a serialization concern.

Rule: an operational need never justifies structural state.

Only **seven** types take a structural comparer:

| Structural comparer | Type | Kind |
|---|---|---|
| `EqualityComparerInterface` | `Dictionary`, `HashSet`, `OrderedSet`, `OrderedDictionary` | key equality (hash placement) |
| `ComparerInterface` (or callable) | `SortedSet`, `SortedDictionary`, `PriorityQueue` | key ordering / priority ordering |

The other four — `ArrayList`, `LinkedList`, `Stack`, `Queue` —
take **no** comparer at construction and expose **no** `getComparer()`. Their
equality semantics are not structural: `contains`/`indexOf`/`find`/`remove` use
`EqualityComparer::Default()`, which still honours `EquatableInterface`.

For a non-default comparison on those types, use one of these routes:

```php
// 1) per-call comparer on the query chain
$list->asEnumerable()->containsItem($v, $myEq);

// 2) per-call comparer on the collection method (Stack::contains only)
$stack->contains($v, $myEq);

// 3) build a collection that DOES have the semantics you need
$sorted = $items->asEnumerable()->orderBy($cmp)->toList();
```

Why the split? A structural comparer decides *identity* (which hash bucket,
which sorted position), so it must be fixed. Carrying a comparer that only one
method would use produced silent breakage across `serialize()`/`unserialize()`
and made "which comparer is in effect right now?" a runtime question. Removing
those five parameters deleted that whole bug class and shrank the public surface
by four types' worth of constructor arguments.

**Equality accepts a callable only where there is no hash.** Hash placement is
two-legged (`equals` *and* `getHashCode`) and a closure carries no hash — so the
structural key comparers (`Dictionary`/`HashSet`/`OrderedSet`/`OrderedDictionary`)
take `EqualityComparerInterface` only. But a *linear* equality scan needs just
one leg: `containsItem` and `sequenceEqual` accept `EqualityComparerInterface|
callable|null` (F.27-G6a) — a `($a, $b): bool` closure
is a convenience there, never in a hash table. **Ordering** always accepts a
callable: `ComparerInterface` has one method and maps one-to-one onto a callable,
so `SortedSet`/`SortedDictionary` constructors accept `ComparerInterface|callable`
and wrap the callable automatically (interface check first, then `is_callable`).

## Encoding and locale

The library core operates on **UTF-8**; everything below is the
multibyte/multilingual layer on top of it.

### String input from unknown provenance

`Str::toUtf8()` / `Str::detectEncoding()` normalize legacy data (files,
third-party APIs, DB rows):

- BOMs (UTF-8 / UTF-16 / UTF-32) are recognized and stripped
- otherwise candidate encodings are tried **in order**: `UTF-8`,
  `ISO-8859-9` (Latin-5, Turkish), `windows-1254`; pass your own list for
  a stricter policy

```php
$utf8 = Str::toUtf8($legacyBytes);               // auto (BOM first, then candidates)
$utf8 = Str::toUtf8($legacyBytes, 'ISO-8859-9'); // explicit: validated, then converted
```

### Sorting: `Comparer` factories

| Factory | Behavior | .NET equivalent | `ext-intl` |
|---|---|---|---|
| `Comparer::ordinal()` | **the library default** — fastest: byte / `<=>` comparison, no locale | `Comparer<T>.Ordinal` | not needed |
| `Comparer::ordinalIgnoreCase()` | `mb_strtolower` fold (language-neutral) | `StringComparer.OrdinalIgnoreCase` | not needed |
| `Comparer::invariant()` | ICU Collator on the root locale | `Comparer<string>.InvariantCulture` | required |
| `Comparer::culture('tr')` | ICU Collator — Turkish ç/ğ/ı/i/ö/ş/ü order | `Comparer<string>.Default` | required |

**Why ordinal is the default.** The library mirrors .NET naming, but PHP has
no culture layer that is always present and always behaves identically the way
.NET's does: `ext-intl` is an optional extension, and even ICU's root ('und')
collation changes with the linked ICU version. Byte ordering is the only
comparison that gives the same result on every runtime the package installs
on, so it is the honest default. Note the practical consequence: ordinal sorts
`'B'` before `'a'` (0x42 < 0x61), which is *not* alphabetical. For
alphabetical order in your language, pass a culture comparer explicitly:

```php
$sorted = new SortedSet($names);                          // byte order, no intl
$sorted = new SortedSet($names, Comparer::invariant());   // root collation
$sorted = new SortedSet($names, Comparer::culture('tr')); // Turkish order
```

`culture` is the mode that makes alphabetical sorting correct in your
language — and the reason `ext-intl` is needed (it stays optional overall; see
[Requirements](#requirements): without intl these two factories throw
`NotSupportedException`, while `ordinal()`/`ordinalIgnoreCase()` work as-is).

```php
$names->asEnumerable()
    ->orderBy(fn($n) => $n, Comparer::culture('tr'))
    ->toArray();
// ['ali', 'ayşe', 'büyük', 'cafe', 'çeşme', ... , 'ıtır', 'iş', ...]
// under 'en' the last pair would be reversed (i before ı).
```

### Equality: `StringEqualityComparer`

| Mode | `equalsObjects` | `getHashCodeObject` |
|---|---|---|
| `ordinal` | strict `===` | byte hash (same as the default comparer) |
| `ordinalIgnoreCase` | `mb_strtolower` fold | hash of the lower-folded form |
| `cultureAware('tr')` | ICU Collator at SECONDARY strength | hash of the Collator sort key |

The **equal ⇒ equal-hash** contract is locked by tests: strings that
`equalsObjects()` calls equal always produce identical hashes, so all three
modes are safe as `Dictionary` / `HashSet` comparers.

```php
// Turkish keys: 'isik' and 'ISIK' are different keys, 'isik' and 'ıSık'
// are the same key (the Turkish dotted/dotless-I rules).
$dict = new Dictionary(null, null, StringEqualityComparer::cultureAware('tr'));
```

### Case conversion with a language

```php
Str::toLowerCase('Istanbul', null, 'tr');        // 'ıstanbul'  ('I' → 'ı')
Str::toUpperCase('i', null, 'tr');               // 'İ'         ('i' → dotted 'İ')
Str::caseInsensitiveEquals('isik', 'ISIK', 'tr'); // false (I/i pair)
Str::caseInsensitiveEquals('isik', 'ıSık', 'tr'); // true  (I→ı, ı→ı, ş=ş... k=K)
```

Without a language the platform-neutral Unicode rules apply (`'I'` → `'i'`).

### Language detection (not provided)

The core deliberately does **not** auto-detect the *language* of a text —
detection is heuristic and would make core behavior non-deterministic
(.NET's `System.Globalization` does not auto-detect either). Pass the locale
explicitly (`Comparer::culture('tr')`, `Str::toLowerCase($s, null, 'tr')`).
No companion detection package is recommended: the one previously named here
could not be resolved on Packagist, and pointing users at an unavailable
package is worse than pointing at nothing.

## Writing your own type-safe collection

The library deliberately ships **no** typed wrapper classes (`IntList`,
`StringSet`, ...): a narrower `add(int $item): void` signature would violate
LSP against `CollectionInterface::add(mixed)` and PHP would refuse to load
the class. The idiomatic pattern is **composition + a runtime guard**:

```php
use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\CollectionInterface;

final class UserIdList implements CollectionInterface
{
    /** @param ArrayList<int> $inner */
    public function __construct(private ArrayList $inner = new ArrayList()) {}

    public function add(mixed $item): void
    {
        if (!is_int($item)) {
            throw new \InvalidArgumentException('UserIdList holds ints only.');
        }
        $this->inner->add($item);
    }

    // ...delegate the remaining interface methods to $this->inner;
    // the interface signature add(mixed) stays, the guard lives inside.
}
```

The interface stays LSP-clean; the guard is your domain policy.

## Exceptions

The library throws only from `Gek\Collections\Exceptions` — a small family in
two branches under one interface:

```
GekCollectionsExceptionInterface  (marker — catch this to catch everything)
├── GekCollectionsException            extends \Exception
│   ├── InvalidOperationException        empty Stack/Queue/PriorityQueue/LinkedList pop/peek,
│   │                                     thenBy before orderBy, internal invariants
│   └── NotSupportedException            mutation on read-only views
│                                        (Lookup/Grouping/RangeIterator/...
│                                        ArrayAccess setters)
└── InvalidArgumentException         extends \InvalidArgumentException
    └── ArgumentOutOfRangeException      out-of-range index/offset/size
```

```php
use Gek\Collections\Exceptions\GekCollectionsExceptionInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;

try {
    $value = $dictionary['maybe-missing'];   // null (PHP array ruhu — no exception)
    $dictionary->addKeyValue(null, 1);       // InvalidArgumentException
} catch (InvalidArgumentException $e) {
    // argument validation only ($e->getArgumentName() => 'key')
} catch (GekCollectionsExceptionInterface $e) {
    // every other GekCollections exception
}
```

Contract notes (pinned by `tests/Exceptions/ExceptionContractTest`):

- **All messages are in English**; no message is part of the contract —
  catch by type, not by text.
- **Argument validation throws `InvalidArgumentException`** (null key,
  duplicate key, unknown type name, non-`KeyValuePair` on `add()`), so code
  against `DictionaryInterface` can rely on one type.
- **`getArgumentName()` is on the interface**: argument-validation
  exceptions carry the argument name (without `$`, e.g. `'key'`,
  `'offset'`); state exceptions return `null`.
- Because the argument branch extends PHP's native `\InvalidArgumentException`,
  existing native-type catches keep working.

## Queue design

Own storage (PHP array + head index), full collection contract.

```php
interface QueueInterface extends CollectionInterface
{
    public function enqueue(mixed $item): void;
    public function dequeue(): mixed;      // throws on empty (Queue<T>.Dequeue parity)
    public function peek(): mixed;         // throws on empty (Queue<T>.Peek parity)
    public function tryPeek(&$result): bool;    // silent flow: false on empty
    public function tryDequeue(&$result): bool; // silent flow: false on empty
}
```

Empty-queue reads are one contract across the library (F.21-11b, .NET parity +
`Stack` alignment): `dequeue`/`peek` throw `InvalidOperationException`, the
`try*` doors return `false` and null out `&$result`.

`Queue` is a full `CollectionInterface`: `add` is an alias of `enqueue`
("an item joins the collection"), and `contains`/`remove` are provided with
one documented rule — **`remove` scans in the queue's own access direction
(head first, the dequeue side), removes the first match, and preserves the
order of the rest.** Both are O(n): if you need frequent membership tests or
random removal, use `ArrayList` or `HashSet`.

Honesty notes:

- `Queue<T>.Contains` exists in .NET (O(n)) — parity kept.
- `Queue<T>.Remove` does **not** exist in .NET; here it exists solely to
  satisfy the `CollectionInterface` contract.

History (why this changed in 1.0): the queue used to be `Queue extends
SplQueue`, and the interface was deliberately narrow because
`SplDoublyLinkedList::add(int $index, mixed $value)` is incompatible with
`CollectionInterface::add(mixed $item)` — PHP refuses to load such a class
(LSP wall, proven with a minimal repro). The library no longer inherits from
SPL classes (they are used as private storage at most), so the wall is gone
and `QueueInterface` now extends `CollectionInterface`. The engine is a PHP
array plus a head index with lazy compaction: dequeue is O(1) amortized and
the `array_shift` trap (O(n) memmove per dequeue — 100k took ≈ 3.5–4.1 s) is
structurally impossible.

## Priority queue design

Own storage (two parallel arrays, struct-of-arrays), quaternary min-heap,
narrow contract.

```php
interface PriorityQueueInterface extends Countable, AsEnumerableInterface
{
    public function enqueue(mixed $element, mixed $priority): void;
    public function dequeue(): mixed;              // throws on empty (.NET Dequeue parity)
    public function peek(): mixed;                 // throws on empty (.NET Peek parity)
    public function tryPeek(&$element, &$priority): bool;    // silent flow: false on empty
    public function tryDequeue(&$element, &$priority): bool;  // silent flow: false on empty
    public function dequeueEnqueue(mixed $element, mixed $priority): mixed;
    public function enqueueDequeue(mixed $element, mixed $priority): mixed;
    public function enqueueRange(iterable $pairs): void;
    public function getComparer(): ComparerInterface;
}
```

Empty-queue reads follow the library-wide rule (F.21-11b): `dequeue`/`peek`
throw `InvalidOperationException`, the `try*` doors return `false` and null out
their by-reference results. One deliberate asymmetry, kept for .NET parity:
`enqueueDequeue` on an empty queue does **not** throw — it inserts the element,
immediately extracts it and returns it, leaving the queue empty.

Why a **quaternary** (4-ary) heap rather than the usual binary one: the tree is
shallower, so each sift performs fewer comparisons — and in PHP a comparison is
a userland call, the dominant cost. The choice is measured, not inherited: at
arity 2 every meaningful workload loses, and at 8/16 the build-only wins are
paid back (and exceeded) on dequeue-heavy workloads. The engine is a port of
.NET `PriorityQueue<TElement,TPriority>`, which likewise does **not** use
`SplHeap` — it writes its own heap over a plain array. That is why this type
needs no exception to the "never inherit from SPL" rule.

Ordering: the default is a **min**-heap (lowest priority dequeues first). There
is no separate max-heap type — the direction comes from the comparer you pass,
so a reversed `ComparerInterface` turns it into a max-heap.

Iteration order is **dequeue order** (priority ascending), so `foreach`,
`toArray()`, `asEnumerable()` and `json_encode()` all agree — the same rule every
other collection follows. .NET exposes `UnorderedItems` in raw heap layout;
that surface was deliberately not ported. `toArray()` emits
`list<array{0: TValue, 1: TPriority}>` pairs and costs O(n log n) — a one-off
exit gate, while the hot path stays O(log n). Order among equal priorities is
not defined (a heap is not a stable sort).

Why it does not implement `CollectionInterface`: `add(mixed $item)` carries one
argument, but joining a priority queue requires a priority too, so the method
would be undefined rather than merely inconvenient. .NET draws the same line —
`PriorityQueue` implements neither `ICollection` nor `IEnumerable`. The type is
still `Countable` and still reaches LINQ through `asEnumerable()`.

Honesty note: against native `\SplPriorityQueue` this engine pays the usual
userland-dispatch tax (measured 3.7× on enqueue, 6.9× on a full drain, 9.4× on
mixed traffic at n=100k, Windows). What it buys in return is the part SPL cannot
do: a custom comparer, a real min-heap (SPL is max-only, so the usual workaround
is negating priorities — which breaks at `PHP_INT_MIN` and on floats), heapify
construction, the `dequeueEnqueue`/`enqueueDequeue` pair, `try*` doors,
serialization/JSON/`asEnumerable` integration and generic type flow. Against the
alternative of sorting everything, the heap wins by 16.6× on top-K over 1M
elements — the workload this type exists for.

History: this capability left the library when the `Gek\Collections\Spl\*`
wrapper family was removed — `Spl\MaxHeap`, `Spl\MinHeap` and `Spl\PriorityQueue`
went and nothing replaced them. That was recorded as a known gap (known gap at the time),
deferred once, then closed in F.28.

## Development

```bash
composer install

```

Quality gates:

- **PHPStan level 6** on `src/` with **zero ignores** (`reportUnmatchedIgnoredErrors: true` — a stale ignore fails the build), configured for PHP 8.5 (`phpVersion: 80500`).
- **Flow probes**: `tests/FlowProbes/TypeFlowProbe.php` + `tools/flow-check.php`
  assert that 22 intentional "ghost" type errors *are* caught and that clean
  chains produce *no* errors — a guard against generic regressions that a
  plain green build would miss.
- **Contract tests**: `ToArrayContractTest` (15 tests) pins the F.1 terminal
  contract; `ExceptionContractTest` pins the exception hierarchy, the
  catch-by-interface gate and `getArgumentName()`;
  `ApiContractRegressionTest` and
  `HashCollisionRegressionTest` pin the public API surface.

## License

MIT — see [LICENSE](LICENSE).
