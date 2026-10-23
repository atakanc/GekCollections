<?php

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\LinkedList;
use Gek\Collections\Utils\LinkedListNode;
use Iterator;

/**
 * LinkedList dis gezicisi.
 *
 * Iterasyon CANLIDIR (madde 4.10 revizyonu): gezinti halkadaki dugumleri
 * canli tarar. Bitis kontrolu `getFirst()/getLast()` cagrisina degil,
 * rewind'da alinan BASLANGIC dugumu referansina baglidir (F.21-2 I-3):
 * tur sirasinda ilk/son dugum silinse bile halka bir kez dolanip dogru
 * sekilde biter.
 *
 * Madde 2.21: `OuterIterator`/`getInnerIterator` KALDIRILDI — bu sinif bir
 * koleksiyon SARAR, ic iterator SARMaz; `getInnerIterator()` kendi
 * tipinden taze nesne uretiyordu (sahte sozlesme). `Countable` KORUNUR
 * (`Enumerable::tryCountCalculate` O(1) hizli yolu gercek tuketici).
 *
 * @template TValue
 * @implements Iterator<int, TValue>
 */
class LinkedListIterator implements Iterator, Countable, ReversedCopyInterface
{
    #region fields

    protected bool $reversedMode = false;

    /** @var LinkedList<TValue> */
    protected LinkedList $linkedList;

    protected int $index = 0;

    /** @var LinkedListNode<TValue>|null */
    protected ?LinkedListNode $node = null;

    /** @var LinkedListNode<TValue>|null */
    protected ?LinkedListNode $start = null;

    protected mixed $current = null;

    #endregion fields

    #region ctor

    /**
     * @param LinkedList<TValue> $linkedList
     * @param bool $reversedMode
     */
    public function __construct(LinkedList $linkedList, bool $reversedMode = false)
    {
        $this->linkedList = $linkedList;
        $this->reversedMode = $reversedMode;
    }

    #endregion ctor

    #region Iterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return TValue
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->current;
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        if ($this->reversedMode) {
            $this->index--;
            $this->node = $this->node?->prev;
        } else {
            $this->index++;
            $this->node = $this->node?->next;
        }
        // Bitis: halka bir tam tur attı (baslangic dugumune dondu).
        if ($this->node === $this->start) {
            $this->node = null;
        }
        $this->current = $this->node?->value;
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return int TKey on success.
     */
    #[\Override]
    public function key(): int
    {
        return $this->index;
    }

    /**
     * Checks if current position is valid
     * @link https://php.net/manual/en/iterator.valid.php
     * @return bool The return value will be casted to boolean and then evaluated.
     * Returns true on success or false on failure.
     */
    #[\Override]
    public function valid(): bool
    {
        return $this->node !== null;
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        if ($this->reversedMode) {
            $this->start = $this->linkedList->getLast();
            $this->index = $this->linkedList->count() - 1;
        } else {
            $this->start = $this->linkedList->getFirst();
            $this->index = 0;
        }
        $this->node = $this->start;
        $this->current = $this->node?->value;
    }

    #endregion Iterator

    #region Countable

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
        return $this->linkedList->count();
    }

    #endregion Countable

    #region ReversedCopyInterface

    #[\Override]
    public function reversedCopy(): Iterator
    {
        return new self($this->linkedList, !$this->reversedMode);
    }

    #endregion ReversedCopyInterface
}
