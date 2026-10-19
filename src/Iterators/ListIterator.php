<?php

namespace Gek\Collections\Iterators;

use ArrayAccess;
use Countable;
use EmptyIterator;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\NotSupportedException;
use Iterator;
use OuterIterator;
use ReturnTypeWillChange;
use SeekableIterator;
use Traversable;

/**
 * Liste iterator'u — SNAPSHOT semantics (DECISIONS 4.10).
 *
 * SNAPSHOT GEZINTI: ilk okuma aninda (rewind / offsetGet / seek — hangisi
 * once gelirse) listenin deger goruntusu (`toArray(false)`) bir property'ye
 * alinir; sonraki tum Iterator/ArrayAccess okumalari bu goruntu uzerinden
 * yapilir. Iterasyon sirasinda koleksiyonu degistirmek iterasyona YANSIMAZ
 * (PHP native array `foreach` semantigi).
 *
 * ESKI DAVRANIS (SAPMA, kaldirildi): canli indeksli gezinti — foreach
 * sirasinda `add()` eklenen elemani GORIYORDU (probe: [1,2,3] + add(99) →
 * 99 goruldu). Bu, PHP native'den de kütüphanedeki diger 6 koleksiyondan
 * da farkliydi; madde 4.10 ile snapshot'a cevrildi.
 *
 * Dürüst beyan: snapshot ilk okumada O(n) deger dizisi uretir (ListInterface
 * arayuzu uzerinden COW'lu ham dizi erisimi yok). Karilik: 7 koleksiyonun
 * TAMAMINDA tek tip iterasyon semantigi.
 *
 * `count()` CANLI sayidir (rewind'tan bagimsiz; diger iterator'larla tutarli).
 *
 * @template TValue
 * @implements OuterIterator<int, TValue>
 * @implements ArrayAccess<int, TValue>
 * @implements SeekableIterator<int, TValue>
 */
class ListIterator implements OuterIterator, Countable, ArrayAccess, SeekableIterator, ReversedCopyInterface

{

    #region fields

    /**
     * Sarilan koleksiyon. Eski halde `ListInterface|Traversable` union
     * tipiydi; constructor zaten yalnizca ListInterface kabul ediyordu ve
     * `count()`/offset* erisimlerinde union geregi PHPStan "Traversable'da
     * yok" hatalari uretiyordu.
     */
    /** @var ListInterface<TValue> */
    protected ListInterface $list;

    protected int $index = 0;

    /**
     * Ilk okuma anindaki deger goruntusu (madde 4.10). Null = henüz alinmadi.
     *
     * @var list<TValue>|null
     */
    protected ?array $snapshot = null;

    #endregion fields

    #region snapshot

    /**
     * Goruntuyu tembel (lazy) alir: ilk Iterator/ArrayAccess okumasinda.
     *
     * @return list<TValue>
     */
    protected function ensureSnapshot(): array
    {
        if ($this->snapshot === null) {
            $this->snapshot = $this->list->toArray();
        }
        return $this->snapshot;
    }

    #endregion snapshot

    #region ctor

    /**
     * @param ListInterface<TValue> $list
     */
    public function __construct(ListInterface $list)
    {
        $this->list = $list;
    }

    #endregion ctor

    #region properties

    /**
     * @return ListInterface<TValue>
     */
    public function getList(): ListInterface
    {
        return $this->list;
    }

    #endregion properties

    #region Iterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return TValue
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->ensureSnapshot()[$this->index];
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->index++;
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return int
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
        return $this->index < count($this->ensureSnapshot());
    }

    /**
     * Rewind the Iterator to the first element (goruntuyu yeniden alir).
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->snapshot = $this->list->toArray();
        $this->index = 0;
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
        return $this->list->count();
    }

    #endregion Countable

    #region ArrayAccess

    /**
     * Whether a offset exists
     * @link https://php.net/manual/en/arrayaccess.offsetexists.php
     * @param int $offset <p>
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
        return is_int($offset) && isset($this->ensureSnapshot()[$offset]);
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
        $snapshot = $this->ensureSnapshot();
        if (!is_int($offset) || !isset($snapshot[$offset])) {
            throw new ArgumentOutOfRangeException('Offset was out of range.', argumentName: 'offset');
        }
        return $snapshot[$offset];
    }

    /**
     * Offset to set
     * @link https://php.net/manual/en/arrayaccess.offsetset.php
     * @param int $offset <p>
     * The offset to assign the value to.
     * </p>
     * @param mixed $value <p>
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
     * @param int $offset <p>
     * The offset to unset.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        throw new NotSupportedException('This collection does not support removing elements.');
    }

    #endregion ArrayAccess

    #region OuterIterator

    /**
     * Returns the inner iterator for the current entry.
     * @link https://php.net/manual/en/outeriterator.getinneriterator.php
     * @return Iterator<int, TValue>|null The inner iterator for the current entry.
     */
    #[ReturnTypeWillChange]
    #[\Override]
    public function getInnerIterator(): ?Iterator
    {
        // AsEnumerableInterface artik IteratorAggregate degil; `ListInterface`
        // uzerinden Iterator'a `Enumerable::convertToIterator()` ile ulasilir
        // (public static yardimci; Iterator | IteratorAggregate | array |
        // Generator | object hepsini Iterator'a cevirir).
        return Enumerable::convertToIterator($this->list);
    }

    #endregion OuterIterator

    #region SeekableIterator

    /**
     * Seeks to a position
     * @link https://php.net/manual/en/seekableiterator.seek.php
     * @param int $offset <p>
     * The position to seek to.
     * </p>
     * @return void
     */
    #[\Override]
    public function seek(int $offset): void
    {
        if($offset < 0 || $offset >= count($this->ensureSnapshot())){
            throw new ArgumentOutOfRangeException('Offset was out of range.', argumentName: 'offset');
        }
        $this->index = $offset;
    }

    #endregion SeekableIterator

    #region ReversedCopyInterface

    #[\Override]
    public function reversedCopy(): Iterator
    {
        $snapshot = $this->ensureSnapshot();
        $pos = count($snapshot) - 1;
        while ($pos >= 0){
            yield $pos => $snapshot[$pos];
            $pos--;
        }

    }

    #endregion ReversedCopyInterface

}