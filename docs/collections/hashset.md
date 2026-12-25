# HashSet

Set semantics with O(1) add / contains / remove and custom comparers.
The set operations follow the .NET `HashSet<T>` shape: they MUTATE the
set in place and return `void` — they are not fluent chain operators.

## The mutation family

```php
use Gek\Collections\HashSet;

$a = new HashSet([1, 2, 3]);
$b = new HashSet([3, 4, 5]);

$a->unionWith($b);            // $a becomes {1,2,3,4,5}  (void)
$a->intersectWith($b);        // $a becomes {3}
$a->exceptWith($b);           // removes $b's members from $a
$a->symmetricExceptWith($b);  // toggles membership of $b's members
```

| Method | Contract |
|---|---|
| `add(v)` / `addSet(v)` | add if not present |
| `remove(v)` | bool — was it present |
| `removeWhere(predicate)` | remove every match |
| `contains(v)` | bool |
| `tryGetValue(equal, &$out)` | the .NET `TryGetValue` shape |
| `unionWith` / `intersectWith` / `exceptWith` / `symmetricExceptWith` | MUTATE in place, return void |
| `overlaps(other)` | any shared member |
| `isSubsetOf` / `isProperSubsetOf` | subset tests |
| `isSupersetOf` / `isProperSupersetOf` | superset tests |
| `setEquals(other)` | same members (order irrelevant) |
| `addSet` | alias of `add` kept for the .NET name |

The `...With` family takes an `iterable` — another `HashSet`, any
collection, or a plain array. Comparison goes through the set's equality
comparer, so a custom comparer changes what "duplicate" means.

## The iteration-key caveat

`HashSet` yields its **hash code** as the iteration key
(`foreach ($set as $hash => $value)`). Those keys are an implementation
detail: the internal string hash algorithm may change in a minor release.
Do not persist or branch on them. When you need a stable iteration order:

- `OrderedSet` — insertion order (Java `LinkedHashSet` shape)
- `SortedSet` — comparer order (see [Sorted collections](sorted.md))

## Comparers

The constructor accepts an `EqualityComparerInterface` or a callable;
string keys are compared according to the configured string comparer
(see [Comparers](../comparers.md)). Two HashSets with different
comparers are not interchangeable even when their members look equal —
`setEquals` short-circuits on comparer identity.

## See also

- [HashSet vs OrderedSet vs SortedSet](sorted.md) — which set keeps which order
- [Dictionary](dictionary.md) — the key/value sibling
- [Examples](../examples.md) — `examples/01-first-look.php` covers the core operations