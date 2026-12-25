# ArrayList

## The collections

| Class | .NET counterpart | Base | Notes |
|---|---|---|---|
| `ArrayList` | `List<T>` | PHP array | Dynamic ordered list |
| `LinkedList` | `LinkedList<T>` | Custom nodes | Fast head/tail insert/remove |
| `Stack` | `Stack<T>` | PHP array | LIFO |
| `Queue` | `Queue<T>` | PHP array + head index | FIFO, `O(1)` amortized dequeue (see [Queue design](../collections/queue-stack.md)) |
| `PriorityQueue` | `PriorityQueue<TElement,TPriority>` | Quaternary min-heap (two parallel arrays) | Priority ordering; `O(log n)` enqueue/dequeue, `O(1)` peek (see [Priority queue design](../collections/queue-stack.md)) |
| `Dictionary` | `Dictionary<TKey,TValue>` | Native array + chaining | Rich API, `object/float` keys |
| `HashSet` | `HashSet<T>` | Native array (hash table) | Set semantics, custom comparers |
| `SortedSet` | `SortedSet<T>` | Sorted native array + binary search | Sorted set; `O(log n)` lookup, `O(n)` insert (see [Performance](../collections/sorted.md)) |
| `SortedDictionary` | `SortedDictionary<TKey,TValue>` | Sorted native array + binary search | Sorted keys; `O(log n)` lookup, `O(n)` insert, sorted iteration (see [Performance](../collections/sorted.md)) |
| `OrderedSet` | *(no .NET counterpart; Java `LinkedHashSet`)* | Hash index + slot native array | Set with **insertion-order** iteration; O(1) ops (see [Performance](../collections/sorted.md)) |
| `OrderedDictionary` | `Specialized.OrderedDictionary` *(ordinal API not ported)* | Hash index + slot SoA (two parallel arrays) | Dictionary with **insertion-order** iteration; O(1) ops; overwrite keeps position (see [Performance](../collections/sorted.md)) |
| `Enumerable` | `IEnumerable<T>` | Lazy LINQ engine | The query chain |

All collection classes implement `CollectionInterface` (since 1.0 `Queue`
too — see [Queue design](../collections/queue-stack.md)). The single exception is
`PriorityQueue`: it carries its own narrow contract, because
`CollectionInterface::add(mixed $item)` is not meaningful for a priority
queue — an entry also needs a priority (see
[Priority queue design](../collections/queue-stack.md)).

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
