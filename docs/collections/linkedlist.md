# LinkedList

Doubly linked list with fast head/tail insert and remove. Choose it over
`ArrayList` when your access pattern is dominated by push/pop at both
ends; random access by index is O(n) here and amortized O(1) on
`ArrayList`.

## The node API

`LinkedList` exposes its nodes — insertion points are first-class:

```php
use Gek\Collections\LinkedList;

$l = new LinkedList([1, 2, 3]);

$first = $l->getFirst();      // ?LinkedListNode (->value)
$last  = $l->getLast();       // ?LinkedListNode

$node = $l->find(2);          // ?LinkedListNode — finds by VALUE (default equality),
                               //   not by a predicate; Equatable members are honoured
$l->findLast(3);              // same, from the tail

$l->addAfter($node, 99);      // insert after a node — O(1)
$l->addBefore($node, 0);
$l->addFirst(0);              // head push
$l->addLast(4);               // tail push
$l->removeNode($node);        // detach a specific node
$l->removeFirst();            // head pop
$l->removeLast();             // tail pop
```

The `...Node` variants (`addAfterNode`, `addFirstNode`, ...) accept a
node you already hold; the value variants construct the node for you.

## Walking and querying

```php
$l->forEach(function (mixed $v): void { ... });  // walk
$l->any(fn(mixed $v): bool => $v > 2);           // quantifier
$l->count();
$l->reversed();        // Enumerable — reversed VIEW (lazy)
$l->toArray();          // index order, same as foreach
$l->asEnumerable();     // the LINQ entry
```

`reversed()` returns an `Enumerable`, not an array — iterate it or call
`toArray()` on it.

## Order rule

`toArray()` emits index order, same as `foreach`, same as
`asEnumerable()`. The list keeps its own access order; there is no
hidden sort.

## Serialization

The payload carries a version tag; `__clone` deep-copies the node chain.
Malformed or foreign-version payloads are rejected at wake time (see
[Serialization](../serialization.md)).

## See also

- [ArrayList](arraylist.md) — the array-backed sibling; when NOT to use LinkedList
- [Queue & Stack](queue-stack.md) — the restricted-access shapes built on similar engines