<?php

namespace Gek\Collections\Enumerables\Iterators;

use Exception;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\GroupingInterface;
use Gek\Collections\Enumerables\Contracts\LookupInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Exceptions\NotSupportedException;
use IteratorAggregate;
use SplFixedArray;
use Traversable;

/**
 * @template TKey
 * @template TValue
 * @implements LookupInterface<TKey, TValue>
 * @implements IteratorAggregate<TKey, Grouping<TKey, TValue>>
 */
class Lookup implements LookupInterface, IteratorAggregate
{
    #region fields

    protected EqualityComparerInterface $comparer;

    /** @var SplFixedArray<Grouping<TKey, TValue>|null> */
    protected SplFixedArray $groupings;

    /** @var Grouping<TKey, TValue>|null */
    protected ?Grouping $lastGrouping = null;

    protected int $count = 0;

    #endregion fields

    #region ctor

    public function __construct(?EqualityComparerInterface $equalityComparer = null)
    {
        if ($equalityComparer === null) {
            $equalityComparer = EqualityComparer::Default();
        }
        $this->comparer = $equalityComparer;
        $this->groupings = new SplFixedArray(7);
    }

    #endregion ctor

    #region methods

    /**
     * @return \Generator<TKey, Grouping<TKey, TValue>, mixed, void>
     */
    public function iteratorFn(): Traversable
    {
        $g = $this->lastGrouping;
        if ($g != null) {
            do {
                $g = $g->getNext();
                yield $g;
            } while ($g != $this->lastGrouping);
        }
    }

    /**
     * @return \Generator<TKey, mixed, mixed, void>
     */
    public function applyResultSelector(callable $resultSelector): Traversable
    {
        $g = $this->lastGrouping;
        if ($g != null) {
            do {
                $g = $g->getNext();

                yield $resultSelector($g->getKey(), $g);
            } while ($g != $this->lastGrouping);
        }
    }

    public function internalGetHashCode(mixed $key): int
    {
        // F.5c (2026-10-01): 31-bit maske -> 63-bit. DefaultEqualityComparer
        // artik 63-bit maskeli dondurdugu icin burada tekrar 31-bit'e kismak,
        // kisa string anahtarli groupby/join'lerde ayni zincir degradasyonunu
        // yeniden dogururdu (ayni anahtar seti tek hash'e dusordu).
        return $key === null ? 0 : ($this->comparer->getHashCodeObject($key) & 0x7FFFFFFFFFFFFFFF);
    }

    /**
     * @return Grouping<TKey, TValue>|null
     */
    public function getGrouping(mixed $key, bool $create): ?Grouping
    {
        $hashCode = $this->internalGetHashCode($key);
        for ($g = $this->groupings[$hashCode % $this->groupings->count()]; $g != null; $g = $g->getHashNext()) {
            if ($g->getHashCode() == $hashCode && $this->comparer->equalsObjects($g->getKey(), $key)) {
                return $g;
            }
        }
        if ($create) {
            if ($this->count === $this->groupings->count()) {
                $this->resize();
            }
            $index = $hashCode % $this->groupings->count();
            /** @var Grouping<TKey, TValue> $g */
            $g = new Grouping();
            $g->setKey($key);
            $g->setHashCode($hashCode);
            $g->setHashNext($this->groupings[$index]);
            $this->groupings[$index] = $g;
            if ($this->lastGrouping === null) {
                $g->setNext($g);
            } else {
                $g->setNext($this->lastGrouping->getNext());
                $this->lastGrouping->setNext($g);
            }
            $this->lastGrouping = $g;
            $this->count++;
            return $g;

        }
        return null;
    }

    /**
     * @return void
     */
    protected function resize(): void
    {
        $newSize = $this->count * 2 + 1;
        $newGroupings = new SplFixedArray($newSize);
        $g = $this->lastGrouping;
        do {
            $g = $g->getNext();
            $index = $g->getHashCode() % $newSize;
            $g->setHashNext($newGroupings[$index]);
            $newGroupings[$index] = $g;

        } while ($g !== $this->lastGrouping);
        $this->groupings = $newGroupings;
    }

    #endregion methods

    #region LookupInterface

    /**
     * Whether a offset exists
     * @link https://php.net/manual/en/arrayaccess.offsetexists.php
     * @param mixed $offset <p>
     * An offset to check for.
     * </p>
     * @return bool true on success or false on failure.
     * </p>
     * <p>
     * The return value will be casted to boolean if non-boolean was returned.
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return $this->contains($offset);
    }

    /**
     * Offset to retrieve
     * @link https://php.net/manual/en/arrayaccess.offsetget.php
     * @param mixed $offset <p>
     * The offset to retrieve.
     * </p>
     * @return Grouping<TKey, TValue>|\Gek\Collections\Enumerables\Contracts\EnumerableInterface<mixed>
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        $g = $this->getGrouping($offset,false);
        if($g !== null){
            return $g;
        }
        return Enumerable::Empty();
    }

    /**
     * Offset to set
     * @link https://php.net/manual/en/arrayaccess.offsetset.php
     * @param mixed $offset <p>
     * The offset to assign the value to.
     * </p>
     * @param \Gek\Collections\Enumerables\Contracts\GroupingInterface<TKey, TValue> $value <p>
     * The value to set.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new NotSupportedException('This collection does not support modification.');
    }

    /**
     * Offset to unset
     * @link https://php.net/manual/en/arrayaccess.offsetunset.php
     * @param mixed $offset <p>
     * The offset to unset.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        throw new NotSupportedException('This collection does not support removing elements.');
    }

    /**
     * Count elements of an object
     * @link https://php.net/manual/en/countable.count.php
     * @return int<0,max> The custom count as an integer.
     * <p>
     * The return value is cast to an integer.
     * </p>
     */
    #[\Override]
    public function count(): int
    {
        return $this->count;
    }

    #[\Override]
    public function contains(mixed $key): bool
    {
        return $this->getGrouping($key,false) !== null;
    }

    #endregion LookupInterface

    #region IteratorAggregate

    /**
     * Retrieve an external iterator
     * @link https://php.net/manual/en/iteratoraggregate.getiterator.php
     * @return Traversable An instance of an object implementing <b>Iterator</b> or
     * <b>Traversable</b>
     * @throws Exception on failure.
     */
    /**
     * @return \Generator<TKey, Grouping<TKey, TValue>, mixed, void>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return $this->iteratorFn();
    }

    #endregion IteratorAggregate

    #region Statics

    /**
     * @template SValue
     * @param iterable<SValue> $source
     * @return self<mixed, SValue>
     */
    public static function Create(iterable $source,callable $keySelector,callable $elementSelector,?EqualityComparerInterface $comparer):self{
        $lookup = new self($comparer);
        foreach ($source as $k => $item){
            $lookup->getGrouping($keySelector($item,$k,$source),true)
                ->add($elementSelector($item,$k,$source));
        }
        return $lookup;
    }

    /**
     * @template SValue
     * @param iterable<SValue> $source
     * @return self<mixed, SValue>
     */
    public static function CreateForJoin(iterable $source, callable $keySelector, ?EqualityComparerInterface $comparer ):self{
        $lookup = new self($comparer);
        foreach ($source as $k => $item){
            $key = $keySelector($item,$k,$source);
            if($key !== null){
                $lookup->getGrouping($key,true)->add($item);
            }
        }
        return $lookup;
    }

    #endregion Statics

}