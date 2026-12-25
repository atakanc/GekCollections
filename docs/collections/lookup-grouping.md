# Lookup, Grouping and KeyValuePair

Three support types the LINQ surface produces — you meet them when a
grouping or join terminal hands you a result.

## Grouping

The result of `groupBy` / `countBy` / `aggregateBy` iteration. A Grouping
is `Countable`, `IteratorAggregate` and `ArrayAccess`:

```php
foreach ($words->groupBy(fn(string $w): string => $w[0]) as $group) {
    $group->getKey();                 // the group key
    $group->count();                  // members
    iterator_to_array($group);        // the members
    $group[0];                       // first member (ArrayAccess)
}
```

Groups arrive in first-seen order. The Grouping is read-only after
construction.

## Lookup

The result of `toLookup` — a hash index of groups, readable as an array:

```php
$lookup = $words->toLookup(fn(string $w): string => $w[0]);

$lookup['a'];              // Grouping for key 'a'
isset($lookup['z']);       // false for a missing key
$lookup->contains('a');    // bool
$lookup->count();           // number of groups
```

A missing key yields an EMPTY group on read, not an error — the Lookup
does not create-on-read for you; `getGrouping($key, false)` is the
internal probe the joins use.

## KeyValuePair

The value type of `countBy` / `aggregateBy` streams and dictionary
entries: an IMMUTABLE `getKey()` / `getValue()` pair (with `withKey` /
`withValue` producing new instances). It is a value type by design —
mutating a pair inside a hashed collection would corrupt the hash table,
so the immutability is structural, not conventional.

```php
foreach ($orders->asEnumerable()->countBy(fn(array $o): string => $o[2]) as $pair) {
    echo $pair->getKey(), ': ', $pair->getValue(), "\n";
}
```

## See also

- [Grouping & joins](../linq/grouping-join.md) — where these types are produced
- [Dictionary](dictionary.md) — the keyed collection that stores pairs
