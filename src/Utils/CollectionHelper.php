<?php

namespace Gek\Collections\Utils;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Utils\Str;
use SplFixedArray;

/**
 * @internal
 */
class CollectionHelper
{

    /**
     * $offset ten başlayarak öğeleri $length sayısınca sola kaydırır.
     * @template TValue
     * @param SplFixedArray<TValue> $splArray
     * @param int $offset
     * @param int $length
     * @internal
     */
    public static function floatLeft(SplFixedArray $splArray, int $offset, int $length): void
    {


        $count = $splArray->count();
        if($offset < 0 || $offset >= $count){
            throw new ArgumentOutOfRangeException(
                'Geçersiz ofset : '. $offset,
                0,
                null,
                '$offset'
            );
        }
        if(($offset + $length) >= $count){
            throw new ArgumentOutOfRangeException(
                'GUzunluk değeri dizi sınırını aşıyor. $length : ' . $length,
                0,
                null,
                '$length'
            );
        }

        for ($i = $offset + $length; $i < $count; $i++) {
            $newIndex = $i - $length;
            if ($newIndex < 0) {
                continue;
            }
            $tmpItem = $splArray[$i];
            $splArray[$newIndex] = $tmpItem;
            unset($splArray[$i]);
        }

        for($j =  $count - $length; $j < $count; $j++){
            unset($splArray[$j]);
        }
    }

    /**
     * son öğeden  başlayarak öğeleri $offset e ulaşana kadar $length sayısınca sağa kaydırır.
     * @template TValue
     * @param SplFixedArray<TValue> $splArray
     * @param int $offset
     * @param int $length
     * @param int|null $countLimit
     * @internal
     */
    public static function floatRight(SplFixedArray $splArray, int $offset, int $length, ?int $countLimit = null): void
    {

        $count = $splArray->count();
        if ($offset >= $count) {
            throw new ArgumentOutOfRangeException(
                Str::format('Geçersiz ofset: {0}', $offset),
                0,
                null,
                '$offset'
            );
        }
        if($countLimit !== null){
            if(($countLimit + $length) > $count){
                $splArray->setSize($countLimit + $length);
                $count = ($countLimit + $length);
            }
        }else{
            $splArray->setSize($count + $length);
            $count += $length;
        }

        for ($i = $count - $length; $i >= $offset; $i--) {
            $newIndex = $i + $length;
            if ($newIndex >= $count) {
                continue;
            }
            $tmpItem = $splArray[$i];
            $splArray[$newIndex] = $tmpItem;
            unset($splArray[$i]);
        }
    }

    /**
     * @template TValue
     * @param ListInterface<TValue>|SplFixedArray<TValue> $sortedCollection sıralanmış koleksiyon
     * @param int $index başlangıç ofseti
     * @param int $length uzunluk
     * @param TValue $value aranacak öğe
     * @param ComparerInterface|callable|null $comparer karşılaştırıcı
     * @return int öğe bulunursa öğenin indeksi bulunamazsa çürnin sıraya göre eklenmesi gereken indeksim değillenmiş halini (her zaman negatif) döndürür
     */
    public static function binarySearch(ListInterface|SplFixedArray $sortedCollection, int $index, int $length, mixed $value, ComparerInterface|callable|null $comparer = null):int{

        if($index < 0 || $length < 0){
            $argName = $index < 0 ? "index" : "length";
            throw new ArgumentOutOfRangeException($argName . " sınırların dışında",0,null,$argName);
        }

        if($sortedCollection->count() - $index < $length){
            throw new ArgumentOutOfRangeException(" length sınırların dışında",0,null,"length");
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
     * @param ListInterface<TValue>|SplFixedArray<TValue>|array<int, TValue> $sortedCollection
     */
    public static function binarySearch2($sortedCollection, int $index, int $length, mixed $value, ComparerInterface|callable|null $comparer = null):int{

        if($index < 0 || $length < 0){
            $argName = $index < 0 ? "index" : "length";
            throw new ArgumentOutOfRangeException($argName . " sınırların dışında",0,null,$argName);
        }

        if(count($sortedCollection) - $index < $length){
            throw new ArgumentOutOfRangeException(" length sınırların dışında",0,null,"length");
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
     * @param ListInterface<TValue>|SplFixedArray<TValue>|array<int, TValue> $collection
     * @param TValue $value
     */
    public static function  sentinelLinearSearch(ListInterface|SplFixedArray|array $collection, mixed $value, int $count,ComparerInterface|callable|null $comparer = null):int{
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
     * @param ListInterface<TValue>|SplFixedArray<TValue>|array<int, TValue> $collection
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