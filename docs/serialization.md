# Serialization

Every collection carries a versioned serialization payload and rejects
foreign payloads at wake time — the contract is enforced by tests, not
convention.

## The payload contract

- Each serializable collection exposes a `SERIALIZATION_VERSION` constant
  and embeds it in the payload; `unserialize()` rejects a payload with a
  missing version, a missing data block, a non-array data block or an
  unknown version.
- The payload is the source of truth; internal structures (hash buckets,
  node pointers) are rebuilt on wake, never restored blindly.

## What is NOT a contract

Hash-based **iterator keys** are not part of the serialization contract.
`HashSet` yields its hash code as the iteration key, and the internal
string hash algorithm may change in a minor release. Do not persist or
branch on those key values.

## Comparers survive serialization

The culture tag (not the `Collator` object — ICU objects are not
serializable) is kept as the serializable source of truth and the collator
is rebuilt on wake. A custom comparer set on a collection survives a
round trip; see the example `examples/04-serialization.php`.

## Ordering guarantee

`toArray()`, `foreach`, `asEnumerable()` and `json_encode()` always emit
the same sequence for a given collection state — the exit gate follows the
collection's own access order. See the order table on
[ArrayList](collections/arraylist.md).
