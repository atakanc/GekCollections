# HashSet

`HashSet` — set semantics with O(1) add / contains / remove, custom
comparers supported.

## Iteration order caveat

`HashSet` yields its **hash code** as the iteration key
(`foreach ($set as $hash => $value)`). Those keys are an implementation
detail: the internal string hash algorithm may change in a minor release.
Do not persist or branch on them. If you need a stable iteration order,
use `OrderedSet` (insertion order) or `SortedSet` (comparer order) — see
[Sorted and ordered collections](sorted.md).

## Comparers

The comparer constructor accepts an `EqualityComparerInterface` or a
callable; see [Comparers](../comparers.md).
