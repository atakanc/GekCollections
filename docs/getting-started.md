# Getting started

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
