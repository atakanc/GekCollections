<?php

declare(strict_types=1);
namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\HashSet;
use Gek\Collections\Iterators\ReversedCopyInterface;
use Traversable;

/**
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class DistinctIterator implements EnumerableChainInterface
{
use EnumerableChainTrait;

    #region fields



    protected ?EqualityComparerInterface $equalityComparer;


    #endregion fields

    #region ctor

    /**
     * DistinctIterator constructor.
     * @param iterable<TKey, TValue> $iterator
     * @param EqualityComparerInterface|null $equalityComparer
     */
    public function __construct(iterable $iterator, EqualityComparerInterface|null $equalityComparer = null)
    {
        $this->setChildIterator($iterator);
        $this->equalityComparer = $equalityComparer;
    }

    #endregion ctor


    public function getIterator(): Traversable
    {
        $hashSet = new HashSet(null,$this->equalityComparer);

        foreach ($this->childIterable as $k => $v) {
            if ($hashSet->addSet($v)){
                yield $k => $v;
            }
        }
    }


    
}

