# Comparers — ordering and equality

The comparer family decides **what ordering means** and **what equality
means** in GekCollections. Ordering and equality are two separate axes:

- `ComparerInterface` / `Comparer` — ordering (`compare(): int`)
- `EqualityComparerInterface` / `EqualityComparer` — equality
  (`equals(): bool` + `getHashCode(): int`)
- `EquatableInterface` — value equality on *your own type*
- `StringEqualityComparer` — string equality with configurable semantics

## Ordering: the `Comparer` factories

```php
use Gek\Collections\Comparer;

Comparer::ordinal();             // byte order — the DEFAULT, works everywhere
Comparer::ordinalIgnoreCase();   // mb_strtolower fold ('I' == 'i')
Comparer::culture('tr');         // ICU Collator (requires ext-intl)
Comparer::invariant();           // ICU root collation (requires ext-intl)
Comparer::createFromCallable(fn($a, $b) => ...);  // custom order
Comparer::Default();             // platform default (ordinal since 1.0)
```

### Why the default is `ordinal()`

Ordinal is the only ordering that is identical on every runtime — it is
plain byte comparison. ICU's root collation varies with the linked ICU
version, and culture-aware modes require ext-intl. A default that is
*fast and identical everywhere* beats a default that is *prettier on some
machines*. Culture-aware calls raise `NotSupportedException` (not a fatal)
when intl is missing — there is deliberately no silent fallback inside a
culture-aware comparer, because sorting differently per installed
extension would be worse than a clear exception.

See [Ordering](linq/ordering.md) for the sorting-specific guidance and
[Sorted collections](collections/sorted.md) for the complexity of each
sorted container.

## Equality: `EqualityComparer` and `EquatableInterface`

- `EquatableInterface` — implement `equals()` and `getHashCode()` on your
  own value type; the collections honour it.
- `EqualityComparer::value()` — content equality without implementing an
  interface on your type.
- `ReferenceEqualityComparer` — identity semantics, always.

## Under the hood: HashEngine and the intl gate

Two internal support types you will never instantiate but will meet in
stack traces and error messages:

- `HashEngine` — the hash production engine behind the reference/value
  equality comparers. Full-range int hashes (no masking), equality implies
  hash equality one-way, collisions resolved by `equals` in the chain.
- `IntlSupport` — the ext-intl feature gate. Every ICU-backed entry point
  routes through it and raises `NotSupportedException` naming the missing
  capability when intl is absent, instead of a bare
  `Error: Class "Collator" not found`.

## Where comparers plug in

Constructor arguments accept an interface instance or a callable;
swrap priority is interface first, then callable. Collections fall back to
`Comparer::Default()` when you pass none.
