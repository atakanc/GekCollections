<?php

namespace Gek\Collections;

use ArrayIterator;
use Exception;
use Gek\Collections\Contracts\QueueInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Iterator;
use IteratorAggregate;
use Traversable;


/**
 * Dizi tabanli FIFO kuyruk.
 *
 * NOT: `QueueInterface` bilincli olarak dardir (yalnizca enqueue/dequeue/peek
 * + asEnumerable); buradaki add/addRange/contains/remove/clear ek yapi
 * konforudur, arayuz sozlesmesinin parcasidir.
 *
 * @template TValue
 *
 * @implements QueueInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class Queue implements QueueInterface, IteratorAggregate
{
    #region fields

    /** @var list<TValue> */
    protected array $innerArray = [];

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null $items
     */
    public function __construct(iterable|null $items = null)
    {
        if ($items !== null) {
            $this->addRange($items);
        }
    }

    #endregion ctor

    ##region QueueInterface

    /**
     * @return EnumerableInterface<TValue>
     */
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this->getIterator());
    }

    public function add(mixed $item): void
    {
        $this->innerArray[] = $item;
    }

    /**
     * @param iterable<TValue> $items
     */
    public function addRange(iterable $items): void
    {
        foreach ($items as $item) {
            $this->add($item);
        }
    }

    /**
     * @return void
     */
    public function clear(): void
    {
        $this->innerArray = [];
    }

    public function contains(mixed $item): bool{
        $ec = EqualityComparer::Default();
        foreach ($this->innerArray as $k => $v){
            if($ec($v,$item)){
                return true;
            }
        }
        return false;
    }

    public function remove(mixed $item): bool{
        $ec = EqualityComparer::Default();

        foreach ($this->innerArray as $k => $itm){
            if($ec($itm, $item)){
                $foundKey = $k;
                break;
            }
        }
        if(isset($foundKey)){
            unset($this->innerArray[$foundKey]);
            return true;
        }
        return false;
    }

    /**
     * @param TValue $item
     * @return void
     */
    public function enqueue(mixed $item): void
    {
        $this->innerArray[] = $item;
    }

    /**
     * @return TValue|null
     */
    public function dequeue(): mixed
    {
        // Eski halde array_pop kullaniliyordu (LIFO/stack davranisi).
        // Queue FIFO olmalidir: ilk eklenen ilk cikar.
        return array_shift($this->innerArray);
    }

    /**
     * @return TValue|null
     */
    public function peek(): mixed
    {
        if(empty($this->innerArray)){
            return null;
        }
        // Eski halde end() kullaniliyordu (son eleman).
        // Queue FIFO: ilk eklenen (bas) elemani ver.
        return reset($this->innerArray);
    }

    public function count(): int
    {
        return count($this->innerArray);
    }

    /**
     * Kuyrugu FIFO sirasiyla PHP native array'e cevirir.
     *
     * DIKKAT: `QueueInterface` bilincli olarak dardir (AsEnumerableInterface
     * turu, CollectionInterface DEGIL); bu yuzden `toArray` arayuz sozlesmesinin
     * parcası degil, pratik konfor metodudur (Adim F.1 karari). Sozlesme
     * gerektirmese de davranis CollectionInterface::toArray ile ayni semada:
     * FIFO degerlerinden olusan liste, anahtarlar dusurulur.
     *
     * @return list<TValue>
     */
    public function toArray(): array
    {
        return array_values($this->innerArray);
    }

    #endregion QueueInterface

    #region IteratorAggregate

    /**
     * Retrieve an external iterator
     * @link https://php.net/manual/en/iteratoraggregate.getiterator.php
     * @return Iterator<int, TValue>
     * @throws Exception on failure.
     */
    public function getIterator(): Iterator
    {
        return new ArrayIterator($this->innerArray);
    }

    #endregion IteratorAggregate
}