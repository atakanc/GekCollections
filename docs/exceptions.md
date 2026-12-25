# Exceptions

All library exceptions extend `Gek\Collections\GekCollectionsException`,
which implements `GekCollectionsExceptionInterface` — catch the interface
to guard the whole family without naming every subclass.

```php
use Gek\Collections\Exceptions\GekCollectionsExceptionInterface;

try {
    $set->add(1);
} catch (GekCollectionsExceptionInterface $e) {
    // every library exception lands here
}
```

## The hierarchy

| Exception | Raised when |
|---|---|
| `InvalidArgumentException` | An argument violates the contract (bad comparer shape, unknown encoding, non-list keys where a list is required) |
| `ArgumentOutOfRangeException` | An index/count is outside the valid range |
| `InvalidOperationException` | The operation is not valid on the current state (e.g. consuming a non-rewindable generator twice without cache) |
| `NotSupportedException` | The runtime lacks the capability — culture-aware comparison without ext-intl |

`NotSupportedException` is the intl boundary: a culture-aware call on a
runtime without ext-intl raises it instead of a fatal error. There is
deliberately no non-ICU fallback inside a culture-aware comparer.
