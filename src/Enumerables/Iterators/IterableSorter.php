<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Utils\KeyValuePair;
use SplFixedArray;

class IterableSorter
{

    #region fields

    /**
     * @var callable|null
     */
    protected $keySelector;

    /** @var ComparerInterface|\Gek\Collections\Contracts\ComparerInterface|callable */
    protected $comparer;


    protected bool $descending;

    protected ?IterableSorter $next;

    /** @var SplFixedArray<mixed>|null */
    protected ?SplFixedArray $keys = null;


    #endregion fields

    #region ctor

    /**
     * @param callable|null $keySelector
     * @param callable|ComparerInterface $comparer
     * @param bool $descending
     * @param IterableSorter|null $next
     */
    public function __construct(?callable $keySelector, callable|ComparerInterface $comparer, bool $descending, ?IterableSorter $next)
    {
        $this->keySelector = $keySelector;
        $this->comparer = $comparer;
        $this->descending = $descending;
        $this->next = $next;
    }

    #endregion ctor

    #region methods

    /**
     * @param list<KeyValuePair<mixed, mixed>> $elements
     * @param int $count
     * @return void
     */
    public function computeKeys(array $elements, int $count): void
    {
        $this->keys = new SplFixedArray($count);
        if ($this->keySelector === null) {
            for ($i = 0; $i < $count; $i++) {
                $this->keys[$i] = $elements[$i]->getValue();
            }
        } else {
            $keySelector = $this->keySelector;
            for ($i = 0; $i < $count; $i++) {
                $this->keys[$i] = $keySelector($elements[$i]->getValue(), $elements[$i]->getKey(), $elements);
            }
        }
        if ($this->next !== null) {
            $this->next->computeKeys($elements, $count);
        }
    }

    public function compareKeys(int $index1, int $index2): int
    {
        $comparer = $this->comparer;
        $c = $comparer($this->keys[$index1], $this->keys[$index2]);
        if ($c == 0) {
            if ($this->next === null) {
                return $index1 - $index2;
            }
            return $this->next->compareKeys($index1, $index2);

        }
        return $this->descending ? -$c : $c;
    }

    /**
     * @param list<KeyValuePair<mixed, mixed>> $elements
     * @param int $count
     * @return SplFixedArray<int>
     */
    public function sort(array $elements, int $count): SplFixedArray
    {
        // Eski halde count=0 iken quickSort($map, 0, -1) cagrilirdi ve
        // SplFixedArray'da index -1'e erisilmeye calisildi -> RuntimeException.
        if ($count <= 0) {
            return new SplFixedArray(0);
        }
        $this->computeKeys($elements, $count);
        $map = new SplFixedArray($count);
        for ($i = 0; $i < $count; $i++) {
            $map[$i] = $i;
        }
        $this->quickSort($map, 0, $count - 1);
        return $map;
    }

    /**
     * @param SplFixedArray<int> $map
     */
    protected function quickSort(SplFixedArray $map, int $left, int $right): void
    {
        do {
            $i = $left;
            $j = $right;
            $x = $map[$i + (($j - $i) >> 1)];
            do {
                while ($i < $map->count() && $this->compareKeys($x, $map[$i]) > 0) {
                    $i++;
                }
                while ($j >= 0 && $this->compareKeys($x, $map[$j]) < 0) {
                    $j--;
                }
                if ($i > $j) {
                    break;
                }
                if ($i < $j) {
                    $temp = $map[$i];
                    $map[$i] = $map[$j];
                    $map[$j] = $temp;
                }
                $i++;
                $j--;
            } while ($i <= $j);
            if ($j - $left <= $right - $i) {
                if ($left < $j) {
                    $this->quickSort($map, $left, $j);
                }
                $left = $i;
            } else {
                if ($i < $right) {
                    $this->quickSort($map, $i, $right);
                }
                $right = $j;
            }
        } while ($left < $right);
    }

    #endregion methods


}