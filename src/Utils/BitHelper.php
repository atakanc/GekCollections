<?php

namespace Gek\Collections\Utils;

/**
 * @internal
 */
final class BitHelper{
    private const IntSize = PHP_INT_SIZE * 8;

    /** @var list<int> */
    private array $numArr;

    /**
     * @internal
     * @param array<int,int>|int[] $intArr
     * @param bool $clear
     */
    public function __construct(array &$intArr, bool $clear = false)
    {
        $this->numArr = &$intArr;

        if($clear){
            for ($i = 0; $i < count($this->numArr); $i++){
                $this->numArr[$i] = 0;
            }
        }

    }

    /**
     * @internal
     * @param int $bitPosition
     * @return void
     */
    public function markBit(int $bitPosition):void{
        assert($bitPosition >= 0);
        $bitArrayIndex = (int)($bitPosition / self::IntSize);
        if($bitArrayIndex < count($this->numArr)){
            $this->numArr[$bitArrayIndex] |= (1 << ($bitPosition % self::IntSize));
        }
    }

    public function unmarkBit(int $bitPosition):void{
        assert($bitPosition >= 0);
        $bitArrayIndex = (int)($bitPosition / self::IntSize);
        if($bitArrayIndex < count($this->numArr)){
            $this->numArr[$bitArrayIndex] &= ~(1 << ($bitPosition % self::IntSize));
        }
    }

    /**
     * @internal
     * @param int $bitPosition
     * @return bool
     */
    public function isMarked(int $bitPosition):bool{
        assert($bitPosition >= 0);
        $bitArrayIndex = (int)($bitPosition / self::IntSize);

        return $bitArrayIndex < count($this->numArr) &&
            ($this->numArr[$bitArrayIndex] & (1 << ($bitPosition % self::IntSize))) != 0;
    }


    /**
     * @internal
     * @param int $n
     * @return int
     */
    public static function ToIntArrayLength(int $n):int{
        return $n > 0 ? floor((($n - 1) / self::IntSize + 1)) : 0;
    }


}