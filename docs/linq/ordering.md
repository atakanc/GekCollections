# Ordering

### Sorting: `Comparer` factories

| Factory | Behavior | .NET equivalent | `ext-intl` |
|---|---|---|---|
| `Comparer::ordinal()` | **the library default** — fastest: byte / `<=>` comparison, no locale | `Comparer<T>.Ordinal` | not needed |
| `Comparer::ordinalIgnoreCase()` | `mb_strtolower` fold (language-neutral) | `StringComparer.OrdinalIgnoreCase` | not needed |
| `Comparer::invariant()` | ICU Collator on the root locale | `Comparer<string>.InvariantCulture` | required |
| `Comparer::culture('tr')` | ICU Collator — Turkish ç/ğ/ı/i/ö/ş/ü order | `Comparer<string>.Default` | required |

**Why ordinal is the default.** The library mirrors .NET naming, but PHP has
no culture layer that is always present and always behaves identically the way
.NET's does: `ext-intl` is an optional extension, and even ICU's root ('und')
collation changes with the linked ICU version. Byte ordering is the only
comparison that gives the same result on every runtime the package installs
on, so it is the honest default. Note the practical consequence: ordinal sorts
`'B'` before `'a'` (0x42 < 0x61), which is *not* alphabetical. For
alphabetical order in your language, pass a culture comparer explicitly:

```php
$sorted = new SortedSet($names);                          // byte order, no intl
$sorted = new SortedSet($names, Comparer::invariant());   // root collation
$sorted = new SortedSet($names, Comparer::culture('tr')); // Turkish order
```

`culture` is the mode that makes alphabetical sorting correct in your
language — and the reason `ext-intl` is needed (it stays optional overall; see
[Requirements](../getting-started.md): without intl these two factories throw
`NotSupportedException`, while `ordinal()`/`ordinalIgnoreCase()` work as-is).

```php
$names->asEnumerable()
    ->orderBy(fn($n) => $n, Comparer::culture('tr'))
    ->toArray();
// ['ali', 'ayşe', 'büyük', 'cafe', 'çeşme', ... , 'ıtır', 'iş', ...]
// under 'en' the last pair would be reversed (i before ı).
```

### Equality: `StringEqualityComparer`

| Mode | `equalsObjects` | `getHashCodeObject` |
|---|---|---|
| `ordinal` | strict `===` | byte hash (same as the default comparer) |
| `ordinalIgnoreCase` | `mb_strtolower` fold | hash of the lower-folded form |
| `cultureAware('tr')` | ICU Collator at SECONDARY strength | hash of the Collator sort key |

The **equal ⇒ equal-hash** contract is locked by tests: strings that
`equalsObjects()` calls equal always produce identical hashes, so all three
modes are safe as `Dictionary` / `HashSet` comparers.

```php
// Turkish keys: 'isik' and 'ISIK' are different keys, 'isik' and 'ıSık'
// are the same key (the Turkish dotted/dotless-I rules).
$dict = new Dictionary(null, null, StringEqualityComparer::cultureAware('tr'));
```


Full comparer reference: [Comparers](../comparers.md).
