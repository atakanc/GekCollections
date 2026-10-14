<?php

namespace Gek\Collections;

use Countable;
use Exception;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Iterators\ListIterator;
use Gek\Collections\Utils\CollectionHelper;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use IteratorAggregate;
use SplFixedArray;
use Traversable;


/**
 * Sabit kapasiteli (SplFixedArray tabanli) sirali liste.
 *
 * @template TValue
 *
 * @implements ListInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class FixedArrayList implements ListInterface, IteratorAggregate
{

    protected const DEFAULT_CAPACITY = 4;

    #region fields

    /** @var SplFixedArray<TValue> */
    protected SplFixedArray $splFixedArray;

    protected int $listCount = 0;

    protected int $capacity = 0;

    /**
     * F.18 madde 2: koleksiyonun kendi esitlik karsilastirmasi. S-4 paritesi:
     * `Default()` buraya YAZILMAZ — null kalir, kullanim aninda cozulur.
     */
    protected ?EqualityComparerInterface $_comparer = null;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null          $enumerable
     * @param int|null                       $capacity
     * @param EqualityComparerInterface|null $comparer F.18 madde 2:
     *                                                   `contains`/`indexOf`/
     *                                                   `remove` karsilastirmasi;
     *                                                   null ise
     *                                                   `EqualityComparer::Default()`.
     *                                                   Closure YASAK (D-C).
     */
    public function __construct( ?iterable $enumerable = null, ?int $capacity = null, ?EqualityComparerInterface $comparer = null)
    {
        $this->_comparer = $comparer;

        if($enumerable !== null){
            if(!is_array($enumerable)){
                $enumerable = iterator_to_array($enumerable,false);
            }
            $this->listCount = count($enumerable);
            $this->capacity = $this->listCount;
            $this->splFixedArray = SplFixedArray::fromArray($enumerable);
        }else{
            if($capacity === null || $capacity < 0){
                $capacity = self::DEFAULT_CAPACITY;
            }
            $this->splFixedArray = new SplFixedArray($capacity);
        }
    }

    #endregion ctor

    #region ListInterface



    /**
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): EnumerableInterface
    {
        // F.18 madde 0 (S-3 garantisi): ctor'daki kendi EQ comparer'ini
        // Enumerable'a mirasla. Per-call verilirse O kazanir (S-1).
        return new Enumerable(
            $this->getIterator(),
            $equalityComparer ?? $this->_comparer,
            $comparer
        );
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        $this->splFixedArray = new SplFixedArray(self::DEFAULT_CAPACITY);
        $this->capacity = self::DEFAULT_CAPACITY;
        $this->listCount = 0;

    }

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
        return $offset > 0 && $offset < $this->listCount;
    }

    /**
     * Offset to retrieve
     * @link https://php.net/manual/en/arrayaccess.offsetget.php
     * @param int $offset <p>
     * The offset to retrieve.
     * </p>
     * @return TValue
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        if ($offset < 0 || $offset >= $this->listCount) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid offset: %s.', $offset),
                argumentName: 'offset'
            );
        }
        return $this->splFixedArray->offsetGet($offset);
    }

    /**
     * Offset to set
     * @link https://php.net/manual/en/arrayaccess.offsetset.php
     * @param int $offset <p>
     * The offset to assign the value to.
     * </p>
     * @param TValue $value
     * @return void
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($offset < 0 || $offset >= $this->listCount) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid offset: %s.', $offset),
                argumentName: 'offset'
            );
        }
        $this->splFixedArray->offsetSet($offset, $value);
    }

    /**
     * Offset to unset
     * @link https://php.net/manual/en/arrayaccess.offsetunset.php
     * @param int $offset <p>
     * The offset to unset.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        if ($offset < 0 || $offset >= $this->listCount) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid offset: %s.', $offset),
                argumentName: 'offset'
            );
        }
        $this->splFixedArray->offsetUnset($offset);
        CollectionHelper::floatLeft($this->splFixedArray, $offset, 1);
        $this->listCount--;
    }

    /**
     * @param TValue $item
     * @return int
     */
    #[\Override]
    public function indexOf(mixed $item): int
    {
        // F.18 madde 3: native `array_search(..., true)` yerine comparer
        // dongusu — `EquatableInterface` uyeleri artik beklenen davranisi
        // gosterir. Eski `false`-cast regresyonu korunur (bulunamayan -1;
        // 0. indeks ASLA -1 ile karistirilmaz).
        $ec = $this->_comparer ?? EqualityComparer::Default();
        for ($i = 0; $i < $this->listCount; $i++) {
            if ($ec->equalsObjects($item, $this->splFixedArray[$i])) {
                return $i;
            }
        }
        return -1;
    }

    /**
     * Koleksiyonun esitlik karsilastirmasi (F.18 konfor; ArrayList/Dictionary
     * paritesi). Ctor'da verilmemisse `EqualityComparer::Default()`.
     *
     * @return EqualityComparerInterface
     * @noinspection PhpUnused
     */
    public function getComparer(): EqualityComparerInterface
    {
        return $this->_comparer ?? EqualityComparer::Default();
    }

    /**
     * @param int    $index
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function insert(int $index, mixed $item): void
    {
        if ($index < 0 || $index > $this->listCount) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid index: %s.', $index),
                argumentName: 'index'
            );
        }
        $this->ensureCapacity($this->listCount + 1);
        if($index < $this->listCount){
            CollectionHelper::floatRight($this->splFixedArray, $index, 1, $this->listCount + 1);
        }

        $this->splFixedArray[$index] = $item;
        $this->listCount++;
    }

    /**
     * @param int              $index
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function insertRange(int $index, iterable $items): void
    {
        if ($index < 0 || $index > $this->listCount) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid index: %s.', $index),
                argumentName: 'index'
            );
        }

        if($items instanceof Countable){
            $itemsCount = $items->count();
        }else{
            if(!is_array($items)){
                $items = iterator_to_array($items,false);
            }
            $itemsCount = count($items);
        }

        $this->ensureCapacity($this->listCount + $itemsCount);
        if($index < $this->listCount){
            CollectionHelper::floatRight($this->splFixedArray,$index,$itemsCount,$this->listCount + $itemsCount);
        }
        $i = $index;
        foreach ($items as $item){
            $this->splFixedArray[$i] = $item;
            $i++;
        }
        $this->listCount += $itemsCount;
    }

    /**
     * @param int $index
     * @return void
     */
    #[\Override]
    public function removeAt(int $index): void
    {
        if ($index < 0 || $index >= $this->listCount) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid index: %s.', $index),
                argumentName: 'index'
            );
        }
        $this->splFixedArray[$index] = null;
        CollectionHelper::floatLeft($this->splFixedArray, $index, 1);
        $this->listCount--;
    }

    /**
     * @param int $index
     * @param int $count
     * @return void
     */
    #[\Override]
    public function removeRange(int $index, int $count): void
    {
        if ($index < 0 || $index >= $this->listCount) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid index: %s.', $index),
                argumentName: 'index'
            );
        }
        $lastIndex = ($index + $count) - 1;
        if ($lastIndex < 0 || $lastIndex >= $this->listCount) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid count: %s.', $count),
                argumentName: 'count'
            );
        }
        CollectionHelper::floatLeft($this->splFixedArray,$index,$count);
        $this->listCount -= $count;
    }

    /**
     * @param (callable(TValue, mixed, mixed): bool) $fn
     * @return int
     */
    #[\Override]
    public function removeAll(callable $fn): int
    {
        $removedCount = 0;
        for ($i = 0; $i < $this->listCount; $i++){
            if($fn($this->splFixedArray[$i],$i,$this)){
                $removedCount++;
                $this->splFixedArray[$i] = null;
            }elseif ($removedCount > 0){
                $temp =  $this->splFixedArray[$i];
                $this->splFixedArray[$i] = null;
                $this->splFixedArray[$i - $removedCount] = $temp;
            }
        }
        $this->listCount -= $removedCount;
        return $removedCount;
    }

    /**
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function add(mixed $item): void
    {
        $this->ensureCapacity($this->listCount + 1);
        $this->splFixedArray[$this->listCount] = $item;
        $this->listCount++;
    }

    /**
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        $this->insertRange($this->listCount,$items);
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool{
        return $this->indexOf($item) > -1;
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        $index = $this->indexOf($item);
        if ($index < 0) {
            return false;
        }
        $this->removeAt($index);
        return true;
    }


    #endregion ListInterface

    #region overrides

    /**
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @return ($includeKey is true ? \Gek\Collections\Utils\KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    public function firstOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {

        if($this->listCount == 0){
            return null;
        }

        if($includeKey){
            return $this->asEnumerable()->firstOrNull($whereFn,$includeKey);
        }

        if($whereFn === null){
            return $this[0];
        }
        for ($i = 0; $i < $this->listCount; $i++){
            if($whereFn($this->splFixedArray[$i],$i,$this)){
                return $this->splFixedArray[$i];
            }
        }
        return null;
    }

    /**
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @return ($includeKey is true ? \Gek\Collections\Utils\KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    public function lastOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if($this->listCount == 0){
            return null;
        }

        if($includeKey){
            return $this->asEnumerable()->lastOrNull($whereFn,$includeKey);
        }

        if($whereFn === null){
            return $this[$this->listCount - 1];
        }
        for ($i = $this->listCount - 1; $i >= 0; $i--){
            if($whereFn($this->splFixedArray[$i],$i,$this)){
                return $this->splFixedArray[$i];
            }
        }
        return null;
    }

    /**
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return $this->listCount;
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (CollectionInterface::toArray).
     *
     * SplFixedArray tabanindaki bos slotlar (kapasite > listCount) listeye
     * dahil edilmez; yalnizca dolu `listCount` oge dondurulur. Bu yuzden
     * kaynak olarak `getIterator()` (ListIterator) kullanilir, ham
     * `splFixedArray` degil.
     *
     * @return list<TValue>
     */
    #[\Override]
    public function toArray(): array
    {
        return iterator_to_array($this->getIterator(), false);
    }

    #endregion overrides

    #region utils

    /**
     * @param int $minCapacity
     */
    protected function ensureCapacity(int $minCapacity): void
    {

        if ($this->capacity < $minCapacity) {
            $newCapacity = $this->capacity == 0 ? self::DEFAULT_CAPACITY : ($this->capacity * 2);
            if ($newCapacity < $minCapacity) {
                $newCapacity = $minCapacity;
            }
            $this->splFixedArray->setSize($newCapacity);
            $this->capacity = $newCapacity;
        }
    }

    #endregion utils

    #region IteratorAggregate

    /**
     * Retrieve an external iterator
     * @link https://php.net/manual/en/iteratoraggregate.getiterator.php
     * @return Traversable<int, TValue>
     * @throws Exception on failure.
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return new ListIterator($this);
    }

    #endregion IteratorAggregate

}
