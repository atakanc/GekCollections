<?php

namespace Gek\Collections\Enumerables\Iterators;

use ArrayIterator;
use Exception;
use Iterator;
use IteratorAggregate;
use Traversable;

/**
 * @template TKey
 * @template TValue
 * @implements IteratorAggregate<TKey, TValue>
 */
class SortIterator implements IteratorAggregate
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;


    /**
     * @var callable|null
     */
    protected $compareFn;

    protected bool $desc = false;

    protected bool $keySort = false;

    #endregion fields

    #region ctor

    /**
     * SortIterator constructor.
     * @param Iterator<TKey, TValue> $iterator
     * @param callable $compareFn
     * @param bool $desc
     * @param bool $keySort
     */
    public function __construct(Iterator $iterator,?callable $compareFn = null, bool $desc = false, bool $keySort = false){
        $this->iterator = $iterator;
        $this->compareFn = $compareFn;
        $this->desc = $desc;
        $this->keySort = $keySort;
    }

    #endregion ctor

    #region IteratorAggregate

    /**
     * Retrieve an external iterator
     * @link https://php.net/manual/en/iteratoraggregate.getiterator.php
     * @return Traversable<array-key, mixed>
     * @throws Exception on failure.
     */
    #[\Override]
    public function getIterator(): Traversable
    {

        if($this->iterator instanceof ArrayIterator) {
            $tempArr = $this->iterator->getArrayCopy();
        }else{
            $tempArr = iterator_to_array($this->iterator);
        }

        if($this->compareFn === null){
            if($this->keySort){
                ksort($tempArr);
            }else{
                asort($tempArr);
            }
        }else{
            if($this->keySort){
                uksort($tempArr,$this->compareFn);
            }else{
                uasort($tempArr,$this->compareFn);
            }
        }


        if($this->desc){
            $tempArr = array_reverse($tempArr);
        }

        return new ArrayIterator($tempArr);
    }

    #endregion IteratorAggregate

}
