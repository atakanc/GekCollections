<?php

declare(strict_types=1);
namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\HashSet;
use Traversable;


/**
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class DistinctByIterator implements EnumerableChainInterface
{
use EnumerableChainTrait;

    #region fields


    protected?EqualityComparerInterface $equalityComparer;




    /**
     * @var callable
     */
    protected  $selectorFn;

    #endregion fields

    #region ctor

    /**
     * DistinctByIterator constructor.
     * @param iterable<TKey, TValue> $iterator
     * @param callable $selectorFn
     * @param EqualityComparerInterface|null $equalityComparer
     */
    public function __construct(iterable $iterator, callable $selectorFn, ?EqualityComparerInterface $equalityComparer = null)
    {
        $this->setChildIterator($iterator);
        $this->selectorFn = $selectorFn;
        $this->equalityComparer = $equalityComparer;

    }

    #endregion ctor


    public function getIterator(): Traversable
    {
        $hashSet = new HashSet(null,$this->equalityComparer);

        foreach ($this->childIterable as $k => $v) {
            if ($hashSet->addSet(($this->selectorFn)($v,$k))){
                yield $k => $v;
            }
        }
    }



    
}