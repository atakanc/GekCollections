# GekCollections

A lightweight, performance-focused collection library for PHP with LINQ-style
`Enumerable` support — a port of .NET `System.Collections` + LINQ idioms to
modern PHP.

- Source: https://github.com/atakanc/GekCollections
- Packagist: `composer require gek/collections:^1.0`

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
| `Queue` | `Queue<T>` | PHP array + head index | FIFO, `O(1)` amortized dequeue (see [Queue design](collections/queue-stack.md)) |
| `PriorityQueue` | `PriorityQueue<TElement,TPriority>` | Quaternary min-heap (two parallel arrays) | Priority ordering; `O(log n)` enqueue/dequeue, `O(1)` peek (see [Priority queue design](collections/queue-stack.md)) |
| `Dictionary` | `Dictionary<TKey,TValue>` | Native array + chaining | Rich API, `object/float` keys |
| `HashSet` | `HashSet<T>` | Native array (hash table) | Set semantics, custom comparers |
| `SortedSet` | `SortedSet<T>` | Sorted native array + binary search | Sorted set; `O(log n)` lookup, `O(n)` insert (see [Performance](collections/sorted.md)) |
| `SortedDictionary` | `SortedDictionary<TKey,TValue>` | Sorted native array + binary search | Sorted keys; `O(log n)` lookup, `O(n)` insert, sorted iteration (see [Performance](collections/sorted.md)) |
| `OrderedSet` | *(no .NET counterpart; Java `LinkedHashSet`)* | Hash index + slot native array | Set with **insertion-order** iteration; O(1) ops (see [Performance](collections/sorted.md)) |
| `OrderedDictionary` | `Specialized.OrderedDictionary` *(ordinal API not ported)* | Hash index + slot SoA (two parallel arrays) | Dictionary with **insertion-order** iteration; O(1) ops; overwrite keeps position (see [Performance](collections/sorted.md)) |
| `Enumerable` | `IEnumerable<T>` | Lazy LINQ engine | The query chain |

All collection classes implement `CollectionInterface` (since 1.0 `Queue`
too — see [Queue design](collections/queue-stack.md)). The single exception is
`PriorityQueue`: it carries its own narrow contract, because
`CollectionInterface::add(mixed $item)` is not meaningful for a priority
queue — an entry also needs a priority (see
[Priority queue design](collections/queue-stack.md)).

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

## Where to go next

- [Getting started](getting-started.md) — install, first code, requirements
- [Collections](collections/arraylist.md) — one page per collection family
- [LINQ](linq/index.md) — the query engine and its operators
- [Comparers](comparers.md) — ordering and equality, ordinal vs culture
- [Serialization](serialization.md) — the payload contract
- [Performance](performance.md) — measured complexity reference
- [Examples](examples.md) — runnable scripts

## Repository

- Source: https://github.com/atakanc/GekCollections
- Packagist: `composer require gek/collections:^1.0`
