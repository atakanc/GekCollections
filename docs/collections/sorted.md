# Sorted and ordered collections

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
| **Queue** | `enqueue` / `dequeue` / `peek` | O(1) amortized | head index + lazy compaction; the original `array_shift` queue was O(n) dequeue (removed in 1.0). In 1.0 the SPL-inherited base was replaced by this own-storage engine: measured 1.25× native `\SplQueue` on enqueue, 2.8× on dequeue (n=100k, Win, re-measured 2026-10-27) — the usual userland-dispatch floor, and it bought the `CollectionInterface` contract + `JsonSerializable` (see [Queue design](../collections/queue-stack.md)) |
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
[The collections](../index.md)) with the F.22-E1 generator iterator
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

