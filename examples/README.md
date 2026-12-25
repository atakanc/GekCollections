# Examples — GekCollections

Each example is a standalone PHP file: `php examples/NN-name.php`.
They run against the working tree (`vendor/autoload.php`), so they double
as a smoke test before a release.

| # | File | What it shows |
|---|------|----------------|
| 01 | `01-first-look.php` | ArrayList, Dictionary, HashSet, Queue, Stack — core operations and the order each guarantees |
| 02 | `02-linq.php` | The LINQ engine: lazy chained operators, terminals, keyed and set operations |
| 03 | `03-ordering.php` | Comparer modes: ordinal (default), culture, invariant, case-insensitive |
| 04 | `04-serialization.php` | Payload contract: version tag, default vs custom comparer, round-trip |
| 05 | `05-priority-queue.php` | Priority order contract, custom comparer, empty-queue behaviour |
| 06 | `06-aggregation.php` | sum/average/min/max families, aggregate, countBy/aggregateBy — with a shop order book |
| 07 | `07-grouping-join.php` | groupBy, toLookup, toGroupedArray, join/groupJoin/left/right/fullJoin — with a library catalogue |
| 08 | `08-set-ops-keyed.php` | distinct/except/intersect/union (+By), sequenceEqual, keyed surface (toDictionary, flip, withKeys, mapWithKeys, combine) — with a shipping manifest |
| 09 | `09-limiting-flattening.php` | take/skip families, elementAt/single, chunk/flatten/selectMany, concat/append/prepend, ofType/cast — with a build log |
| 10 | `10-misc.php` | Quantifiers, side effects, cache/when/pipe/partition, ordering families, entry variants, conversion terminals, merge — with a support ticket queue |

## Running all examples

```powershell
Get-ChildItem examples\*.php | ForEach-Object { php $_.FullName }
```

Every example ends with `Done.` — a missing `Done.` means an exception
was thrown, which is exactly what you want to see before a release.

Examples 06-10 cover the remaining `EnumerableInterface` surface; each
operator appears twice — a minimal concept block first, then the same
operator on a realistic dataset (the layout the .NET Learn reference
pages use). Together, examples 01-10 call every method of the interface.