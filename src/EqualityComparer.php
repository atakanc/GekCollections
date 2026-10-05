<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\EqualityComparerInterface;

abstract class EqualityComparer implements EqualityComparerInterface
{
    public static function Default():self{
        static $def = null;
        if($def === null){
            $def = new DefaultEqualityComparer();
        }
        return $def;
    }

    /**
     * @param mixed $other
     * @return bool
     */
    #[\Override]
    public function equals(mixed $other): bool
    {
        if($other instanceof EqualityComparerInterface){
            return static::class === get_class($other);
        }
        return false;
    }

    /**
     * @return int
     */
    #[\Override]
    public function getHashCode(): int
    {
        $s = "EqualityComparer<=>". static::class;
        return  unpack('l', hash('crc32', $s, true))[1] & 0x7FFFFFFF;
    }


}