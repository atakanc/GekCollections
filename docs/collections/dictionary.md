# Dictionary

`Dictionary` — hash-based key/value collection. Keys are not limited to
`int|string`: `object`, `float` and `resource` keys are first-class.

## Construction

```php
use Gek\Collections\Dictionary;

$dict = new Dictionary();
$dict->add("key", "value");
```

## Key semantics

- Hash keys follow `EqualityComparer` semantics; string keys are compared
  according to the configured string comparer (see [Comparers](../comparers.md)).
- `toArray()` emits **hash/bucket order** — not a contract. When iteration
  order matters, use `OrderedDictionary` instead.

## The shared contract

Every collection implements `CollectionInterface`:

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

Query and chaining live behind `asEnumerable()` — see
[LINQ](../linq/index.md).
