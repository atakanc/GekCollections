<?php

namespace Gek\Collections;

use Exception;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Iterators\LinkedListIterator;
use Gek\Collections\Utils\LinkedListNode;
use Gek\Collections\Exceptions\GekCollectionsException;
use Gek\Collections\Exceptions\InvalidOperationException;
use IteratorAggregate;
use JsonSerializable;
use Serializable;
use SplFixedArray;
use Traversable;

/**
 * Cift baglantili dugum listesi.
 *
 * @template TValue
 *
 * @implements CollectionInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class LinkedList implements CollectionInterface, IteratorAggregate, JsonSerializable, Serializable
{

    #region fields

    /** @var LinkedListNode<TValue>|null */
    protected ?LinkedListNode $head = null;

    protected int $count = 0;

    /**
     * F.18 madde 2: koleksiyonun kendi esitlik karsilastirmasi. S-4 paritesi:
     * `Default()` buraya YAZILMAZ — null kalir, kullanim aninda cozulur.
     */
    protected ?EqualityComparerInterface $_comparer = null;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null          $collection
     * @param EqualityComparerInterface|null $comparer F.18 madde 2:
     *                                                   `contains`/`find`/
     *                                                   `remove` karsilastirmasi;
     *                                                   null ise
     *                                                   `EqualityComparer::Default()`.
     *                                                   Closure YASAK (D-C).
     */
    public function __construct(?iterable $collection = null, ?EqualityComparerInterface $comparer = null)
    {
        $this->_comparer = $comparer;
        if($collection !== null){
            foreach ($collection as $item){
                $this->addLast($item);
            }
        }

    }

    #endregion ctor

    #region properties

    /**
     * @return LinkedListNode<TValue>|null
     */
    public function getFirst(): ?LinkedListNode
    {
        return $this->head;
    }

    /**
     * @return LinkedListNode<TValue>|null
     */
    public function getLast(): ?LinkedListNode
    {
        return $this->head?->prev;
    }

    #endregion properties

    #region methods

    /**
     * @param LinkedListNode<TValue> $node
     * @param TValue $value
     * @return LinkedListNode<TValue>
     */
    public function addAfter(LinkedListNode $node, mixed $value): LinkedListNode
    {
        $this->validateNode($node);
        $result = new LinkedListNode($value);
        $result->list = $this;
        $this->internalInsertNodeBefore($node->next, $result);
        return $result;
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @param LinkedListNode<TValue> $newNode
     */
    public function addAfterNode(LinkedListNode $node, LinkedListNode $newNode): void
    {
        $this->validateNode($node);
        $this->validateNewNode($newNode);
        $this->internalInsertNodeBefore($node->next, $newNode);
        $newNode->list = $this;
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @param TValue $value
     * @return LinkedListNode<TValue>
     */
    public function addBefore(LinkedListNode $node, mixed $value): LinkedListNode
    {
        $this->validateNode($node);
        $result = new LinkedListNode($value);
        $result->list = $this;
        $this->internalInsertNodeBefore($node, $result);
        if ($node === $this->head) {
            $this->head = $result;
        }
        return $result;
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @param LinkedListNode<TValue> $newNode
     */
    public function addBeforeNode(LinkedListNode $node, LinkedListNode $newNode): void
    {
        $this->validateNode($node);
        $this->validateNewNode($newNode);
        $this->internalInsertNodeBefore($node, $newNode);
        $newNode->list = $this;
        if ($node === $this->head) {
            $this->head = $newNode;
        }

    }

    /**
     * @param TValue $value
     * @return LinkedListNode<TValue>
     */
    public function addFirst(mixed $value): LinkedListNode
    {
        $result = new LinkedListNode($value);
        $result->list = $this;
        if ($this->head === null) {
            $this->internalInsertNodeToEmptyList($result);
        } else {
            $this->internalInsertNodeBefore($this->head, $result);
            $this->head = $result;
        }
        return $result;
    }

    /**
     * @param LinkedListNode<TValue> $node
     */
    public function addFirstNode(LinkedListNode $node): void
    {
        $this->validateNewNode($node);
        if ($this->head === null) {
            $this->internalInsertNodeToEmptyList($node);
        } else {
            $this->internalInsertNodeBefore($this->head, $node);
            $this->head = $node;
        }
        $node->list = $this;
    }

    /**
     * @param TValue $value
     * @return LinkedListNode<TValue>
     */
    public function addLast(mixed $value): LinkedListNode
    {
        $result = new LinkedListNode($value);
        $result->list = $this;
        if ($this->head === null) {
            $this->internalInsertNodeToEmptyList($result);
        } else {
            $this->internalInsertNodeBefore($this->head, $result);
        }
        return $result;
    }

    /**
     * @param LinkedListNode<TValue> $node
     */
    public function addLastNode(LinkedListNode $node): void
    {
        $this->validateNewNode($node);
        if ($this->head === null) {
            $this->internalInsertNodeToEmptyList($node);
        } else {
            $this->internalInsertNodeBefore($this->head, $node);
        }
        $node->list = $this;
    }

    /**
     * @return LinkedListNode<TValue>|null
     */
    public function find(mixed $value): ?LinkedListNode
    {
        $node = $this->head;
        if ($node !== null) {
            // F.18 madde 5: ctor comparer'i. Eski ayri `null` dali GEREKMIYOR:
            // varsayilan comparer'da `equalsObjects(null, $v)` → `null === $v`
            // (eski daliyle birebir ayni); ozel comparer verilmisse null
            // aramasi da comparer'a sorulur (daha dogru).
            $cmp = $this->getComparer();
            do {
                if ($cmp->equalsObjects($node->getValue(), $value)) {
                    return $node;
                }
                $node = $node->getNext();
            } while ($node !== $this->head);
        }
        return null;
    }

    /**
     * @return LinkedListNode<TValue>|null
     */
    public function findLast(mixed $value): ?LinkedListNode
    {
        if ($this->head === null) {
            return null;
        }
        $last = $this->head->getPrev();
        $node = $last;
        if ($node !== null) {
            // F.18 madde 5: find ile ayni gerekce (tek dal, ctor comparer'i).
            $cmp = $this->getComparer();
            do {
                if ($cmp->equalsObjects($node->getValue(), $value)) {
                    return $node;
                }
                $node = $node->getPrev();
            } while ($node !== $last);
        }
        return null;
    }

    /**
     * @param LinkedListNode<TValue> $node
     */
    public function removeNode(LinkedListNode $node): void
    {
        $this->validateNode($node);
        $this->internalRemoveNode($node);
    }

    /**
     * @return void
     */
    public function removeFirst(): void
    {
        if ($this->head === null) {
            throw new InvalidOperationException('Cannot remove from an empty list.');
        }
        $this->internalRemoveNode($this->head);
    }

    /**
     * @return void
     */
    public function removeLast(): void
    {
        if ($this->head === null) {
            throw new InvalidOperationException('Cannot remove from an empty list.');
        }
        $this->internalRemoveNode($this->head->getPrev());
    }

    #endregion methods

    #region overrides

    /**
     * @return Enumerable<TValue>
     */
    public function reverse(): Enumerable
    {
        return new Enumerable(new LinkedListIterator($this,true));
    }

    /**
     * @param callable|null $compareFn
     * @return Enumerable<TValue>
     */
    public function sortKey(?callable $compareFn = null): Enumerable
    {
        // Eski halde compareFn null iken sirlama yapilmadan donduruluyordu.
        return $this->asEnumerable()->sortKey($compareFn);
    }

    /**
     * @param callable|null $compareFn
     * @return Enumerable<TValue>
     */
    public function sortKeyDesc(?callable $compareFn = null): Enumerable
    {
        // Eski halde compareFn null iken sadece reverse donduruluyordu.
        return $this->asEnumerable()->sortKeyDesc($compareFn);
    }

    /**
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @return ($includeKey is true ? \Gek\Collections\Utils\KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    public function firstOrNull(?callable $whereFn = null,bool $includeKey = false): mixed
    {
        if($includeKey){
            return $this->asEnumerable()->firstOrNull($whereFn,$includeKey);
        }
        if ($whereFn === null) {
            return $this->getFirst()?->getValue();
        }
        $node = $this->head;
        if ($node !== null) {
            $index = -1;
            do {
                $index++;
                if ($whereFn($node->getValue(), $index, $this)) {
                    return $node->getValue();
                }
                $node = $node->getNext();
            } while ($node !== $this->head);
        }
        return null;
    }

    /**
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @return ($includeKey is true ? \Gek\Collections\Utils\KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    public function lastOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if($includeKey){
            return $this->asEnumerable()->lastOrNull($whereFn,$includeKey);
        }
        if ($whereFn === null) {
            return $this->getLast()?->value;
        }
        if ($this->head === null) {
            return null;
        }
        $last = $this->head->getPrev();
        $node = $last;
        if ($node !== null) {
            $index = $this->count;
            do {
                $index--;
                if ($whereFn($node->getValue(), $index, $this)) {
                    return $node->getValue();
                }
                $node = $node->getPrev();
            } while ($node !== $last);
        }
        return null;
    }

    /**
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return $this->count;
    }

    /**
     * @param callable|null $fn
     * @return bool
     */
    public function any(?callable $fn = null): bool
    {
        if ($fn === null) {
            return $this->head !== null;
        }
        return $this->asEnumerable()->any($fn);
    }

    /**
     * @param bool $useKeys
     * @return array<array-key, TValue>
     */
    #[\Override]
    public function toArray(bool $useKeys = false): array
    {
        return iterator_to_array($this, $useKeys);
    }

    /**
     * @return SplFixedArray<TValue>
     */
    public function toSplFixedArray(): SplFixedArray
    {
        return SplFixedArray::fromArray($this->toArray(), false);
    }

    /**
     * @return ArrayList<TValue>
     */
    public function toArrayList(): ArrayList
    {
        return new ArrayList($this);
    }



    #endregion overrides

    #region CollectionInterface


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
            $this,
            $equalityComparer ?? $this->_comparer,
            $comparer
        );
    }

    /**
     * Koleksiyonun esitlik karsilastirmasi (F.18 konfor; ArrayList/Dictionary
     * paritesi). Ctor'da verilmemisse `EqualityComparer::Default()`.
     *
     * @return EqualityComparerInterface
     */
    public function getComparer(): EqualityComparerInterface
    {
        return $this->_comparer ?? EqualityComparer::Default();
    }

    /**
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function add(mixed $item): void
    {
        $this->addLast($item);
    }

    /**
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $item) {
            $this->addLast($item);
        }
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        $current = $this->head;
        while ($current !== null) {
            $temp = $current;
            $current = $current->getNext();
            $temp->invalidate();
        }
        $this->head = null;
        $this->count = 0;
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        return $this->find($item) !== null;
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        $node = $this->find($item);
        if ($node !== null) {
            $this->internalRemoveNode($node);
            return true;
        }
        return false;
    }

    #endregion CollectionInterface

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
        return new LinkedListIterator($this);
    }

    #endregion IteratorAggregate

    #region utils

    /**
     * @param LinkedListNode<TValue> $node
     * @return void
     * @throws InvalidOperationException
     */
    protected function validateNode(LinkedListNode $node): void
    {
        if ($node->list !== $this) {
            throw new InvalidOperationException('The node belongs to a different list instance.');
        }
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @return void
     * @throws InvalidOperationException
     */
    protected function validateNewNode(LinkedListNode $node): void
    {
        if ($node->list !== null) {
            throw new InvalidOperationException('The node is already attached to a list.');
        }
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @param LinkedListNode<TValue> $newNode
     * @return void
     */
    protected function internalInsertNodeBefore(LinkedListNode $node, LinkedListNode $newNode): void
    {
        $newNode->next = $node;
        $newNode->prev = $node->prev;
        $node->getPrev()->next = $newNode;
        $node->prev = $newNode;
        $this->count++;
    }

    /**
     * @param LinkedListNode<TValue> $newNode
     * @return void
     */
    protected function internalInsertNodeToEmptyList(LinkedListNode $newNode): void
    {
        assert($this->head === null && $this->count === 0, "Bu metot çağrıldığında LinkedList boş olmalıdır!");
        $newNode->next = $newNode;
        $newNode->prev = $newNode;
        $this->head = $newNode;
        $this->count++;
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @return void
     */
    protected function internalRemoveNode(LinkedListNode $node): void
    {
        assert($node->list === $this, "Düğüm başka bir listeden siliniyor!");
        assert($this->head !== null, "Bu yöntem boş listede çağrılmamalıdır!");
        if ($node->getNext() === $node) {
            assert($this->count === 1 && $this->head === $node, "bu sadece bir düğüm içeren bir liste için geçerli olmalıdır.");
            $this->head = null;
        } else {
            $node->getNext()->prev = $node->prev;
            $node->getPrev()->next = $node->next;
            if ($this->head === $node) {
                $this->head = $node->getNext();
            }
        }
        $node->invalidate();
        $this->count--;
    }

    #endregion utils

    #region JsonSerializable

    /**
     * Specify data which should be serialized to JSON
     * @link https://php.net/manual/en/jsonserializable.jsonserialize.php
     * @return mixed data which can be serialized by <b>json_encode</b>,
     * which is a value of any type other than a resource.
     * @since 5.4
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    #endregion JsonSerializable

    #region Serializable

    /**
     * String representation of object.
     * @link https://php.net/manual/en/serializable.serialize.php
     * @return string|null The string representation of the object or null
     * @throws Exception Returning other type than string or null
     */
    #[\Override]
    public function serialize()
    {
        return serialize($this->__serialize());
    }

    /**
     * Constructs the object.
     * @link https://php.net/manual/en/serializable.unserialize.php
     * @param string $data The string representation of the object.
     * @return void
     */
    #[\Override]
    public function unserialize(string $data)
    {
        $this->__unserialize(unserialize($data));
    }

    /**
     * Returns array containing all the necessary state of the object.
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __serialize(): array
    {
        return [
            "d" => $this->toArray()
        ];
    }

    /**
     * Restores the object state from the given data array.
     * @param array<string, mixed> $data
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __unserialize(array $data): void
    {
        if(isset($data["d"]) && is_array($data["d"]) ){
            foreach ($data["d"] as $item){
                $this->addLast($item);
            }
        }
    }

    #endregion Serializable

    public function forEach(callable $fn):void{
        foreach ($this as $k => $item){
            call_user_func($fn,$item,$k,$this);
        }
    }

}
