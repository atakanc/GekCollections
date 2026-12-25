# Slicing, flattening and type filtering

Operators that change a sequence's SHAPE: how much of it, how deep, and
which types survive.

## The take/skip family

| Operator | Keeps |
|---|---|
| `take(n)` / `skip(n)` | first n / all but first n |
| `takeLast(n)` / `skipLast(n)` | last n / all but last n |
| `takeWhile(fn)` / `skipWhile(fn)` | while the predicate holds / until it does |
| `takeUntil(fn)` / `skipUntil(fn)` | until the predicate holds / after it does |
| `limit(skip, take?)` | a window: skip then take |

`takeWhile`/`takeUntil` stop at the FIRST element that breaks/holds the
predicate — they do not filter the whole sequence (that is `where`).

## Position and uniqueness

| Operator | Contract |
|---|---|
| `elementAt(i)` | throws when out of range |
| `elementAtOrDefault(i, default)` | default instead of throwing |
| `first` / `last` | throw on empty |
| `firstOrDefault` / `lastOrDefault` | default on empty |
| `single(whereFn?)` | throws when ZERO or MORE THAN ONE match |
| `singleOrDefault(default, whereFn?)` | default when NOTHING matches; STILL throws when more than one matches |
| `defaultIfEmpty(default)` | inject one element when the source is empty |

The `...OrDefault` family answers the EMPTY question, never the MULTI
question — `singleOrDefault` keeps `single`'s "exactly one" contract.

## Shape changers

```php
$numbers->chunk(3);            // Enumerable pages (each page is itself enumerable)
$nested->flatten();            // collapse nested levels (depth argument optional)
$teams->selectMany(fn(array $t): array => array_values($t));  // one-to-many projection
$x->concat($y);               // append one stream
$x->concatAll($y, $z);        // append several
$x->append($v)->prepend($v);  // single element at either end
$x->appendKeyed($k, $v);      // keyed variants keep the explicit key
```

`chunk` yields Enumerable pages: `toArray()` on the outer stream keeps the
inner pages as Enumerable objects — materialize each page before encoding.

## Type filtering and conversion

```php
$mixed->ofType('string');        // type-expression grammar: "int|float", "?int", "Countable&object"
$mixed->ofType(fn($v): bool => is_int($v));   // or a predicate

$mixed->cast('int');             // STRICT: throws when a value cannot convert ('two' -> int)
$mixed->cast('int', true);       // COERCE: maps what it can (PHP semantics)
```

The `ofType` grammar is parsed without `eval` — see the exceptions page
for the parser's home (`TypeExpressionParser`) and the F.5d/F.6 phase
notes in the repository archive.

## Stream building and pairing

```php
$x->reverse();                   // reversed copy
$x->shuffle();                   // order is NOT a contract
$names->zip($scores);            // values paired: [name, score]; keys not preserved
```

## See also

- [Ordering](ordering.md) — the sort family lives there
- [Examples](../examples.md) — `examples/09-limiting-flattening.php` runs every shape above