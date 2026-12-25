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

## Running all examples

```powershell
Get-ChildItem examples\*.php | ForEach-Object { php $_.FullName }
```

Every example ends with `Done.` — a missing `Done.` means an exception
was thrown, which is exactly what you want to see before a release.