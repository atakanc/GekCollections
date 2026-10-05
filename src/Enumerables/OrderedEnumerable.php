<?php

namespace Gek\Collections\Enumerables;

use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface;
use Gek\Collections\Enumerables\Iterators\OrderedIterator;
use Gek\Collections\Exceptions\InvalidOperationException;

/**
 * Coklu-kritere (thenBy/thenByDescending) destekli siralanabilir akis.
 * `Enumerable`'i genisletir; siralama durumunu OrderedIterator icerisinde tasir.
 *
 * @template TValue
 *
 * @extends Enumerable<TValue>
 * @implements OrderedEnumerableInterface<TValue>
 */
class OrderedEnumerable extends Enumerable implements OrderedEnumerableInterface
{

    #region OrderedEnumerableInterface

    /**
     * Belirli bir karşılaştırıcıyı kullanarak bir sıradaki öğelerin artan düzende sıralanmasını gerçekleştirir.
     *
     * @param (callable(TValue, mixed, static): mixed) $selectorFn
     * @param ComparerInterface|callable|null          $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function thenBy(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        if ($this->_iterable instanceof OrderedIterator) {
            $this->_iterable = $this->_iterable->createOrderedIterator($selectorFn, $comparer, false);
            return $this;
        }
        throw new InvalidOperationException('thenBy can only be used after an orderBy operation.');
    }

    /**
     * Belirli bir karşılaştırıcıyı kullanarak sıradaki öğelerin sırasını azalan düzende gerçekleştirir.
     *
     * @param (callable(TValue, mixed, static): mixed) $selectorFn
     * @param ComparerInterface|callable|null          $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function thenByDescending(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        if ($this->_iterable instanceof OrderedIterator) {
            $this->_iterable = $this->_iterable->createOrderedIterator($selectorFn, $comparer, true);
            return $this;
        }
        throw new InvalidOperationException('thenByDescending can only be used after an orderBy operation.');
    }



    #endregion OrderedEnumerableInterface
}