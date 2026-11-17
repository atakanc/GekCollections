<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use ArrayAccess;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Exceptions\InvalidOperationException;

/**
 * Eleman erisim operatorleri (F.27-G6c-3d-3 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * G6a SOZLESMELERI: OrNull ailesi SILINDI → Entry ailesi sonucu `[$key,
 * $value]` DIZISI (K1); elementAt SIRA (int) semantigi (K2, LINQ ElementAt),
 * anahtar erisimi elementByKey/get; *OrDefault YALNIZ bos/bulunamadi halinde
 * default, diger hatalari YUTMAZ (2.28 m4). Bes protected yardimci
 * (findFirstEntry/findLastEntry/trySingleEntry/tryEntryAt/findEntryByKey)
 * Entry ailesinin tek kaynagidir.
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait ElementTrait
{
    public function first(?callable $whereFn = null): mixed
    {
        $found = $this->findFirstEntry($whereFn);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function firstEntry(?callable $whereFn = null): array
    {
        $found = $this->findFirstEntry($whereFn);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found;
    }

    public function firstOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed
    {
        $found = $this->findFirstEntry($whereFn);
        return $found === null ? $defaultValue : $found[1];
    }

    public function firstEntryOrDefault(array $defaultEntry, ?callable $whereFn = null): array
    {
        return $this->findFirstEntry($whereFn) ?? $defaultEntry;
    }

    public function last(?callable $whereFn = null): mixed
    {
        $found = $this->findLastEntry($whereFn);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function lastEntry(?callable $whereFn = null): array
    {
        $found = $this->findLastEntry($whereFn);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found;
    }

    public function lastOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed
    {
        $found = $this->findLastEntry($whereFn);
        return $found === null ? $defaultValue : $found[1];
    }

    public function lastEntryOrDefault(array $defaultEntry, ?callable $whereFn = null): array
    {
        return $this->findLastEntry($whereFn) ?? $defaultEntry;
    }

    public function single(?callable $whereFn = null): mixed
    {
        $found = null;
        if ($this->trySingleEntry($found, $whereFn) && $found !== null) {
            return $found[1];
        }
        throw new InvalidOperationException('The sequence does not contain exactly one element.');
    }

    public function singleEntry(?callable $whereFn = null): array
    {
        $found = null;
        if ($this->trySingleEntry($found, $whereFn) && $found !== null) {
            return $found;
        }
        throw new InvalidOperationException('The sequence does not contain exactly one element.');
    }

    public function singleOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed
    {
        $found = null;
        if (!$this->trySingleEntry($found, $whereFn)) {
            throw new InvalidOperationException('The sequence contains more than one matching element.');
        }
        return $found === null ? $defaultValue : $found[1];
    }

    public function singleEntryOrDefault(array $defaultEntry, ?callable $whereFn = null): array
    {
        $found = null;
        if (!$this->trySingleEntry($found, $whereFn)) {
            throw new InvalidOperationException('The sequence contains more than one matching element.');
        }
        return $found === null ? $defaultEntry : $found;
    }

    public function elementAt(int $index): mixed
    {
        $found = null;
        if ($this->tryEntryAt($found, $index)) {
            return $found[1];
        }
        throw new ArgumentOutOfRangeException('Index was out of range.', argumentName: 'index');
    }

    public function elementAtEntry(int $index): array
    {
        $found = null;
        if ($this->tryEntryAt($found, $index)) {
            return $found;
        }
        throw new ArgumentOutOfRangeException('Index was out of range.', argumentName: 'index');
    }

    public function elementByKey(mixed $key, ?EqualityComparerInterface $equalityComparer = null): mixed
    {
        $found = $this->findEntryByKey($key, $equalityComparer);
        if ($found !== null) {
            return $found[1];
        }
        throw new ArgumentOutOfRangeException('Key was not found.', argumentName: 'key');
    }

    public function get(mixed $key, mixed $default = null, ?EqualityComparerInterface $equalityComparer = null): mixed
    {
        $found = $this->findEntryByKey($key, $equalityComparer);
        return $found === null ? $default : $found[1];
    }

    public function elementAtOrDefault(int $index, mixed $default): mixed
    {
        $found = null;
        if ($this->tryEntryAt($found, $index)) {
            return $found[1];
        }
        return $default;
    }

    public function elementAtEntryOrDefault(int $index, array $defaultEntry): array
    {
        $found = null;
        if ($this->tryEntryAt($found, $index)) {
            return $found;
        }
        return $defaultEntry;
    }

    public function elementByKeyOrDefault(mixed $key, mixed $default, ?EqualityComparerInterface $equalityComparer = null): mixed
    {
        $found = $this->findEntryByKey($key, $equalityComparer);
        return $found === null ? $default : $found[1];
    }

    /**
     * Kosulu saglayan ILK entry; yoksa null.
     *
     * @param (callable(TValue, mixed): bool)|null $fn
     * @return array{0: array-key, 1: mixed}|null
     */
    protected function findFirstEntry(?callable $fn = null): ?array
    {
        foreach ($this as $k => $v) {
            if ($fn === null || $fn($v, $k)) {
                return [$k, $v];
            }
        }
        return null;
    }

    /**
     * Kosulu saglayan SON entry; yoksa null.
     *
     * @param (callable(TValue, mixed): bool)|null $fn
     * @return array{0: array-key, 1: mixed}|null
     */
    protected function findLastEntry(?callable $fn = null): ?array
    {
        $found = null;
        foreach ($this as $k => $v) {
            if ($fn === null || $fn($v, $k)) {
                $found = [$k, $v];
            }
        }
        return $found;
    }

    /**
     * true+entry=tam tek; true+null=yok; false=coklu eslesme.
     *
     * @param array{0: array-key, 1: mixed}|null $foundEntry
     * @param (callable(TValue, mixed): bool)|null $fn
     * @return bool
     */
    protected function trySingleEntry(&$foundEntry, ?callable $fn = null): bool
    {
        $foundEntry = null;
        foreach ($this as $k => $v) {
            if ($fn !== null && !$fn($v, $k)) {
                continue;
            }
            if ($foundEntry !== null) {
                $foundEntry = null;
                return false;
            }
            $foundEntry = [$k, $v];
        }
        return true;
    }

    /**
     * SIRA indeksindeki entry (0-tabanli).
     *
     * @param array{0: array-key, 1: mixed}|null $foundEntry
     * @param int $index
     * @return bool
     */
    protected function tryEntryAt(&$foundEntry, int $index): bool
    {
        $foundEntry = null;
        if ($index < 0) {
            return false;
        }
        $cnt = 0;
        if ($this->tryGetNonEnumeratedCount($cnt) && $index >= $cnt) {
            return false;
        }
        $cur = 0;
        foreach ($this as $k => $v) {
            if ($cur === $index) {
                $foundEntry = [$k, $v];
                return true;
            }
            $cur++;
        }
        return false;
    }

    /**
     * ANAHTARI verilen entry; yoksa null.
     *
     * @param mixed $key
     * @param EqualityComparerInterface|null $ec
     * @return array{0: array-key, 1: mixed}|null
     */
    protected function findEntryByKey(mixed $key, ?EqualityComparerInterface $ec): ?array
    {
        $ec = $ec ?? EqualityComparer::Default();
        $it = $this->toIterator();
        if ($it instanceof ArrayAccess && $it->offsetExists($key)) {
            return [$key, $it[$key]];
        }
        foreach ($this as $k => $v) {
            if ($ec->equalsObjects($k, $key)) {
                return [$k, $v];
            }
        }
        return null;
    }
}
