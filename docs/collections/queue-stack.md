# Queue and Stack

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


## Stack

Stack is LIFO. `toArray()` emits **top first** — the `pop()` order —
matching .NET `Stack<T>.ToArray()`:

```php
$stack = new Stack([1, 2, 3]);   // 3 is on top
$stack->toArray();               // [3, 2, 1]
```

## PriorityQueue

`PriorityQueue` carries its own narrow contract
(`PriorityQueueInterface`) instead of `CollectionInterface`, because
`CollectionInterface::add(mixed $item)` is not meaningful for a priority
queue — an entry also needs a priority.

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
