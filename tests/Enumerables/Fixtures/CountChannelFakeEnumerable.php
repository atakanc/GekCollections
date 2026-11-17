<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables\Fixtures;

use BadMethodCallException;
use IteratorAggregate;
use Traversable;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;

/**
 * F.27-G6c-3b-5 kapı 2 kilidi: EnumerableInterface'i tam uygulayan sahte akis.
 * Yalniz getIterator + tryGetNonEnumeratedCount gercek; diger 115 metot
 * BadMethodCallException atar — boylece sayim kanalinin count() DEGIL
 * tryGetNonEnumeratedCount() cagirdigi kanitlanir (count() cagrilsa patlar).
 *
 * @template TValue
 * @implements EnumerableInterface<TValue>
 */
final class CountChannelFakeEnumerable implements EnumerableInterface, IteratorAggregate
{
    /** @var array<array-key, mixed> */
    public array $items = [];
    public bool $tryResult = false;
    public int $tryValue = 0;
    public int $tryCalls = 0;

    public function getIterator(): Traversable
    {
        foreach ($this->items as $k => $v) {
            yield $k => $v;
        }
    }

    public function tryGetNonEnumeratedCount(int &$count): bool
    {
        $this->tryCalls++;
        $count = $this->tryValue;
        return $this->tryResult;
    }

    public function aggregate(callable $fn, mixed $start = NULL, ?callable $resultFn = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function all(callable $fn): bool
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function any(?callable $fn = NULL): bool
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function append(mixed $item): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function appendKeyed(mixed $key, mixed $item): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function average(?callable $fn = NULL): float
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function cast(string $type, bool $coerce = false): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function chunk(int $size, ?callable $keySelector = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function concat(iterable $second): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function concatAll(iterable ...$others): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function merge(iterable $other, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL, \Gek\Collections\Enumerables\KeyConflict $onConflict = \Gek\Collections\Enumerables\KeyConflict::Throw): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function containsItem(mixed $value, \Gek\Collections\Contracts\EqualityComparerInterface|callable|null $comparer = NULL): bool
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function count(?callable $fn = NULL): int
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function defaultIfEmpty(mixed $default, mixed $defaultKey = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function distinct(?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function distinctBy(callable $keySelectorFn, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function elementAt(int $index): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function elementAtEntry(int $index): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function elementByKey(mixed $key, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function get(mixed $key, mixed $default = NULL, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function elementAtOrDefault(int $index, mixed $default): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function elementAtEntryOrDefault(int $index, array $defaultEntry): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function elementByKeyOrDefault(mixed $key, mixed $default, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function each(callable $action): void
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public static function empty(): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function except(iterable $second, ?\Gek\Collections\Contracts\EqualityComparerInterface $comparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function exceptBy(iterable $second, callable $selectorFn, ?\Gek\Collections\Contracts\EqualityComparerInterface $comparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function only(iterable $keys, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function exceptKey(iterable $keys, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function first(?callable $whereFn = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function firstEntry(?callable $whereFn = NULL): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function firstOrDefault(mixed $defaultValue, ?callable $whereFn = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function firstEntryOrDefault(array $defaultEntry, ?callable $whereFn = NULL): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function groupBy(callable $keySelector, ?callable $elementSelector = NULL, ?callable $resultSelector = NULL, ?\Gek\Collections\Contracts\EqualityComparerInterface $comparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function countBy(callable $keySelector, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function aggregateBy(callable $keySelector, mixed $seed, callable $accumulator, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function groupJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?\Gek\Collections\Contracts\EqualityComparerInterface $comparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function intersect(iterable $second, ?\Gek\Collections\Contracts\EqualityComparerInterface $comparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function intersectBy(iterable $second, callable $keySelector, ?\Gek\Collections\Contracts\EqualityComparerInterface $comparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function join(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?\Gek\Collections\Contracts\EqualityComparerInterface $comparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function leftJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function rightJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function fullJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function last(?callable $whereFn = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function lastEntry(?callable $whereFn = NULL): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function lastOrDefault(mixed $defaultValue, ?callable $whereFn = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function lastEntryOrDefault(array $defaultEntry, ?callable $whereFn = NULL): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function max(\Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function maxOrDefault(mixed $default, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function maxSelectedValue(callable $selector, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function maxSelectedValueOrDefault(mixed $default, callable $selector, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function maxBy(callable $selector, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function maxByOrDefault(mixed $default, callable $selector, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function maxByEntry(?callable $selector = NULL, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function maxByEntryOrDefault(?array $defaultEntry, ?callable $selector = NULL, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): ?array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function min(\Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function minOrDefault(mixed $default, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function minSelectedValue(callable $selector, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function minSelectedValueOrDefault(mixed $default, callable $selector, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function minBy(callable $selector, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function minByOrDefault(mixed $default, callable $selector, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function minByEntry(?callable $selector = NULL, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function minByEntryOrDefault(?array $defaultEntry, ?callable $selector = NULL, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): ?array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function ofType(callable|string $typeName): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function order(\Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): \Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function orderBy(callable $selectorFn, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): \Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function orderByDescending(callable $selectorFn, \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): \Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function orderByKey(\Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): \Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function orderByKeyDescending(\Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): \Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function orderDescending(\Gek\Collections\Contracts\ComparerInterface|callable|null $comparer = NULL): \Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function peek(callable $action): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function prepend(mixed $item): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function prependKeyed(mixed $key, mixed $item): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public static function range(int $start, int $count, int $step = 1): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public static function repeat(mixed $item, int $count): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public static function infiniteSequence(?callable $generator = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function reverse(): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function shuffle(): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function select(callable $selectorFn): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function selectMany(callable $collectionSelector): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function sequenceEqual(iterable $second, \Gek\Collections\Contracts\EqualityComparerInterface|callable|null $equalityComparer = NULL, bool $compareKeys = false): bool
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function single(?callable $whereFn = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function singleEntry(?callable $whereFn = NULL): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function singleOrDefault(mixed $defaultValue, ?callable $whereFn = NULL): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function singleEntryOrDefault(array $defaultEntry, ?callable $whereFn = NULL): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function skip(int $count): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function skipLast(int $count): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function skipWhile(callable $whereFn): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function skipUntil(callable $whereFn): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function sum(?callable $selectorFn = NULL): \GMP|int|float
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function take(int $count): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function takeLast(int $count): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function takeWhile(callable $whereFn): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function takeUntil(callable $whereFn): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function toArray(bool $preserveKeys = false, \Gek\Collections\Enumerables\KeyConflict $onConflict = \Gek\Collections\Enumerables\KeyConflict::Throw): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function toDictionary(?callable $keySelector = NULL, ?callable $elementSelector = NULL, ?\Gek\Collections\Contracts\EqualityComparerInterface $comparer = NULL, \Gek\Collections\Enumerables\KeyConflict $onConflict = \Gek\Collections\Enumerables\KeyConflict::Throw): \Gek\Collections\Contracts\DictionaryInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function toList(): \Gek\Collections\Contracts\ListInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function toCollection(\Gek\Collections\CollectionType $type, ?array $options = NULL): \Gek\Collections\Contracts\CollectionInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function toHashSet(?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Contracts\SetInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function toLookup(callable $keySelector, ?callable $elementSelector = NULL, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): \Gek\Collections\Enumerables\Contracts\LookupInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function union(iterable $second, ?\Gek\Collections\Contracts\EqualityComparerInterface $comparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function unionBy(iterable $second, callable $keySelector, ?\Gek\Collections\Contracts\EqualityComparerInterface $comparer = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function where(callable $fn): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function zip(iterable $second, ?iterable $third = NULL, ?callable $resultSelector = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function limit(int $skip, int $take = -1): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function sort(?callable $compareFn = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function sortDesc(?callable $compareFn = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function sortKey(?callable $compareFn = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function sortKeyDesc(?callable $compareFn = NULL): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function toGroupedArray(callable $groupKeySelectorFn, ?callable $itemSelectorFn = NULL): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function toGroupedDictionary(callable $groupKeySelectorFn, ?callable $itemSelectorFn = NULL): \Gek\Collections\Dictionary
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function normalizeKeys(bool $preserveOldKeys = false): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function containsKey(mixed $key, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): bool
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function has(mixed $key, ?\Gek\Collections\Contracts\EqualityComparerInterface $equalityComparer = NULL): bool
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function flip(): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function entries(): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function values(): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function keys(): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function withKeys(callable $keyFn): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function mapWithKeys(callable $fn): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function combine(iterable $keys): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function cache(bool $executeIterator = false): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function flatten(int $depth = PHP_INT_MAX): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function reject(callable $predicate): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function when(bool|callable $condition, callable $then, ?callable $else = null): \Gek\Collections\Enumerables\Contracts\EnumerableInterface
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function pipe(callable $fn): mixed
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

    public function partition(callable $predicate): array
    {
        throw new BadMethodCallException('unused in count-channel lock');
    }

}
