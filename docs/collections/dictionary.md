# Dictionary

Hash-based key/value collection with first-class key types: keys are not
limited to `int|string` — `object`, `float` and `resource` keys work
because lookup goes through an `EqualityComparer`, not through PHP's own
array key casting.

## Construction and the array-like surface

```php
use Gek\Collections\Dictionary;

$dict = new Dictionary();
$dict->addKeyValue("key", "value");     // explicit key
$dict->tryAddKeyValue("key", "value"); // false instead of throwing on conflict
$dict->addKeyValueWithConflict("key", "v", KeyConflict::LastWins);

$dict["key"];                            // ArrayAccess read
isset($dict["key"]);                       // ArrayAccess probe
$dict->offsetSet("key", "value");           // ArrayAccess write
```

| Method | Contract |
|---|---|
| `addKeyValue(k, v)` | throws on duplicate key |
| `tryAddKeyValue(k, v)` | returns false on duplicate key |
| `addKeyValueWithConflict(k, v, policy)` | `FirstWins` / `LastWins` / `Throw` |
| `tryGetValue(k, &$out)` | bool + out-parameter (the .NET `TryGetValue` shape) |
| `removeByKeyAndOutValue(k, &$out)` | remove and hand back the value |
| `containsKey(k)` / `containsValue(v, comparer?)` | key / value probes |
| `getKeys()` / `getValues()` | key and value streams |
| `removeByKey(k)` / `remove(k)` | by key / by value |

## Key semantics

- Keys are compared with the dictionary's `EqualityComparer` (default:
  `EqualityComparer::Default()`). String keys follow the configured string
  comparer; object/float/resource keys hash through the equality contract,
  so `3.14` and `"3.14"` are DIFFERENT keys (different hash paths).
- `toArray()` emits **hash/bucket order — not a contract**. When iteration
  order matters, use `OrderedDictionary` instead (insertion order, like
  Java `LinkedHashMap` / Python `dict`).
- Serialization: the payload carries a version tag; unknown versions and
  malformed payloads are rejected at wake time (see
  [Serialization](../serialization.md)).

## Real-world shape

```php
// Index orders by customer id (object keys):
$byCustomer = new Dictionary();
$byCustomer->addKeyValue($customerObj, $orderList);

// Float keys are first-class:
$byScore = new Dictionary();
$byScore->addKeyValue(3.14, "pi-ish");
$byScore->containsKey(3.14);   // true
```

## The shared contract

Every collection implements `CollectionInterface` (query + mutation only;
LINQ chaining lives behind `asEnumerable()`):

```php
interface CollectionInterface extends Countable, AsEnumerableInterface
{
    public function count(): int;
    public function clear(): void;
    public function add(mixed $item): void;
    public function addRange(iterable $items): void;
    public function contains(mixed $item): bool;
    public function remove(mixed $item): bool;
    public function toArray(): array;
}
```

## See also

- [OrderedDictionary](../collections/sorted.md) — insertion-ordered keys
- [HashSet](hashset.md) — the set-shaped sibling
- [Comparers](../comparers.md) — what equality means for your key type