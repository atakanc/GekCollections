<?php

namespace Gek\Collections\Utils;

use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\KeyValuePair;
use UnitEnum;

/**
 * @mixin UnitEnum
 */
trait EnumTrait
{

    /**
     * @return array<string, int|string>
     */
    public static function toKeyValueArray():array{
        return EnumHelper::getKeyValueArray(self::class);
    }

    /**
     * @return array<int|string, string>
     */
    public static function toValueKeyArray():array{
        return EnumHelper::getValueKeyArray(self::class);
    }

    /**
     * @return \Gek\Collections\Utils\KeyValuePair<string, int>|\Gek\Collections\Utils\KeyValuePair<string, string>
     */
    public function getKayValuePair():KeyValuePair{
        if($this instanceof \BackedEnum){
            return new KeyValuePair($this->name,$this->value);
        }
        return new KeyValuePair($this->name,$this->name);
    }

    /**
     * @param string $key
     * @return bool
     */
    public static function checkEnumKey(string $key):bool{
        return isset(self::toKeyValueArray()[$key]);
    }

    /**
     * @return \Gek\Collections\Enumerables\Contracts\EnumerableInterface<int|string>
     */
    public static function asEnumerable():EnumerableInterface|iterable{
        return Enumerable::wrap(self::toKeyValueArray());
    }

    /**
     * @param mixed $value
     * @return bool
     */
    public static function checkEnumValue(mixed $value):bool{
        return in_array($value,self::toKeyValueArray());
    }



    /**
     * @return bool
     */
    public function isFlag():bool{
        return !empty(EnumHelper::getFlag($this));
    }

    public function toInt():int{
        // PHPStan 2.2 bug: `instanceof IntBackedEnum` "Class IntBackedEnum
        // not found" yapiyordu (F.4-4). Equivant: BackedEnum + is_int(value).
        if($this instanceof \BackedEnum && is_int($this->value)){
            return $this->value;
        }
        return EnumHelper::convertToInt($this);

    }





}