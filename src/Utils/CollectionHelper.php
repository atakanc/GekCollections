<?php

declare(strict_types=1);

namespace Gek\Collections\Utils;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;

/**
 * @internal
 */
class CollectionHelper
{

    /**
     * @template TValue
     * @param ListInterface<TValue> $sortedCollection the sorted collection
     * @param int $index the starting offset
     * @param int $length the length
     * @param TValue $value the element to search for
     * @param ComparerInterface|callable|null $comparer the comparer
     * @return int when the element is found, its index; when not found,
     *         the (always negative) index where it should be inserted
     */
    public static function binarySearch(ListInterface $sortedCollection, int $index, int $length, mixed $value, ComparerInterface|callable|null $comparer = null):int{

        if($index < 0 || $length < 0){
            $argName = $index < 0 ? "index" : "length";
            throw new ArgumentOutOfRangeException(sprintf('%s was out of range.', $argName),0,null,$argName);
        }

        if($sortedCollection->count() - $index < $length){
            throw new ArgumentOutOfRangeException('length was out of range.',0,null,"length");
        }

        if($comparer === null){
            $comparer = Comparer::Default();
        }

        $lo = $index;
        $hi = $index + $length - 1;
        while ($lo <= $hi){
            $i =  $lo + (($hi - $lo) >> 1);

            $c = $comparer($sortedCollection[$i],$value);
            if($c == 0){
                return $i;
            }
            if($c < 0){
                $lo = $i + 1;
            }else{
                $hi = $i - 1;
            }
        }
        return ~$lo;
    }

    /**
     * @template TValue
     * @param ListInterface<TValue>|array<int, TValue> $sortedCollection
     */
    public static function binarySearch2($sortedCollection, int $index, int $length, mixed $value, ComparerInterface|callable|null $comparer = null):int{

        if($index < 0 || $length < 0){
            $argName = $index < 0 ? "index" : "length";
            throw new ArgumentOutOfRangeException(sprintf('%s was out of range.', $argName),0,null,$argName);
        }

        if(count($sortedCollection) - $index < $length){
            throw new ArgumentOutOfRangeException('length was out of range.',0,null,"length");
        }

        if($comparer === null){
            $comparer = Comparer::Default();
        }

        $lo = $index;
        $hi = $index + $length - 1;
        while ($lo <= $hi){
            $i =  $lo + (($hi - $lo) >> 1);

            $c = $comparer($sortedCollection[$i],$value);
            if($c == 0){
                return $i;
            }
            if($c < 0){
                $lo = $i + 1;
            }else{
                $hi = $i - 1;
            }
        }
        return ~$lo;
    }

    /**
     * @template TValue
     * @param ListInterface<TValue>|array<int, TValue> $collection
     * @param TValue $value
     */
    public static function  sentinelLinearSearch(ListInterface|array $collection, mixed $value, int $count,ComparerInterface|callable|null $comparer = null):int{
        $last  = $collection[$count - 1];
        $collection[$count - 1] = $value;
        $i = 0;
        $cmp = $comparer ?? Comparer::Default();

        while ($cmp($collection[$i],$value) !== 0){
            $i++;
        }
        $collection[$count - 1] = $last;
        if($i < $count - 1 || $cmp($last , $value) == 0){
            return $i;
        }
        return -1;
    }

    /**
     * @template TValue
     * @param ListInterface<TValue>|array<int, TValue> $collection
     * @param TValue $value
     */
    public static function  sentinelLinearSearch2( $collection,  $value, int $count):int{
        $last  = $collection[$count - 1];
        $collection[$count - 1] = $value;
        $i = 0;


        while ($collection[$i] === $value){
            $i++;
        }
        $collection[$count - 1] = $last;
        if($i < $count - 1 || $last === $value){
            return $i;
        }
        return -1;
    }

}