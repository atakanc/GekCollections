<?php

namespace Gek\Collections\Utils;

use BackedEnum;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Contracts\Integerable;
use ReflectionEnum;
use UnitEnum;

class EnumHelper
{
    /** @var array<string, array<string, int|string>> */
    protected static array $keyValArrCache = [];

    /** @var array<string, array<int|string, string>> */
    protected static array $valKeyArrCache = [];

    /**
     * @var array<string,Flag|null>|Flag[]
     */
    protected static array $flags = [];

    /** @var array<string, int> */
    protected static array $enumIntVals = [];

    /**
     * @return array<string, int|string>
     */
    public static function getKeyValueArray(UnitEnum|string $enum):array{
        $key = $enum;
        if(!is_string($key)){
            $key = get_class($key);
        }
        if(isset(self::$keyValArrCache[$key])){
            return self::$keyValArrCache[$key];
        }
        $res = [];
        foreach ($enum::cases() as $case){
            $k = $v = $case->name;

            if($case instanceof BackedEnum){
                $v = $case->value;
            }
            $res[$k] = $v;
        }
        self::$keyValArrCache[$key] = $res;
        return $res;
    }

    /**
     * @return array<int|string, string>
     */
    public static function getValueKeyArray(UnitEnum|string $enum):array{
        $key = $enum;
        if(!is_string($key)){
            $key = get_class($key);
        }
        if(isset(self::$valKeyArrCache[$key])){
            return self::$valKeyArrCache[$key];
        }
        $res = [];
        foreach ($enum::cases() as $case){
            $k = $v = $case->name;

            if($case instanceof BackedEnum){
                $k = $case->value;
            }
            $res[$k] = $v;
        }
        self::$valKeyArrCache[$key] = $res;
        return $res;
    }

    /**
     * @param UnitEnum|string $enum
     * @return Flag|null
     * @throws \ReflectionException
     */
    public static function getFlag(UnitEnum|string $enum):?Flag{
        $key = $enum;
        if(!is_string($key)){
            $key = get_class($key);
        }
        if(array_key_exists($key,self::$flags)){
            return self::$flags[$key];
        }

        $ref = new ReflectionEnum($enum);
        $f = null;
        $attrs = $ref->getAttributes(Flag::class);
        if(!empty($attrs)){
            $f = $attrs[0]->newInstance();
        }

        self::$flags[$key] = $f;
        return $f;
    }

    /**
     * @param string|UnitEnum $type
     * @param int $val
     * @return UnitEnum|null
     */
    public static function getEnumByInt(string|UnitEnum $type,int $val):?UnitEnum{
        foreach ($type::cases() as $case){
            if(self::convertToInt($case) === $val){
                return $case;
            }
        }
        return null;
    }

    /**
     * @param string|UnitEnum $type
     * @param int $val
     * @param UnitEnum|null $outEnum
     * @return bool
     */
    public static function tryGetEnumByInt(string|UnitEnum $type,int $val, &$outEnum):bool{
        $outEnum = self::getEnumByInt($type,$val);
        return $outEnum !== null;
    }


    public static function getEnumByName(string|UnitEnum $type,string $name):?UnitEnum{
        foreach ($type::cases() as $case){
            if($case->name === $name){
                return $case;
            }
        }
        return null;
    }

    /**
     * @param string|UnitEnum $type
     * @param string $name
     * @param UnitEnum|null $outEnum
     * @return bool
     */
    public static function tryGetEnumByName(string|UnitEnum $type,string $name, &$outEnum):bool{
        $outEnum = self::getEnumByName($type,$name);
        return $outEnum !== null;
    }

    public static function convertToInt(UnitEnum $enum):int{
        $key = get_class($enum) . "::" . $enum->name;
        if(array_key_exists($key,self::$enumIntVals)){
            return self::$enumIntVals[$key];
        }
        // PHPStan 2.2 bug: UnitEnum daraliminda `instanceof IntBackedEnum`
        // "Class IntBackedEnum not found" yapiyordu (F.4-4). Equivant yol:
        // BackedEnum + is_int(value). Davranis birebir ayni (IntBackedEnum
        // tanimi: BackedEnum ve value int).
        if($enum instanceof BackedEnum && is_int($enum->value)){
            self::$enumIntVals[$key] = $enum->value;
            return $enum->value;
        }
        $index = 0;

        foreach ($enum::cases() as $case){
            if($case->name === $enum->name){
                break;
            }
            $index++;
        }

        $flag = self::getFlag($enum);
        if($flag !== null){
            if($flag->isStartZero()){
                if($index == 0){
                    self::$enumIntVals[$key] = $index;
                    return $index;
                }
                $index--;
            }


            $index = pow(2,$index);


        }
        self::$enumIntVals[$key] = $index;
        return $index;
    }

    /**
     * @param int|Integerable $value
     * @return array|UnitEnum[]
     */
    public static function getFlagCases(int|Integerable $value, string|UnitEnum $enum):array{
        // Dinamik enum sinifi icin static ::cases() donus tipini PHPStan
        // cozemiyor; wrap()'in WValue template'i icin mixed sabitlenir.
        /** @var array<int, mixed> $cases */
        $cases = $enum::cases();
        return Enumerable::wrap($cases)
            ->where(function($i)use($value){
                if($i->toInt() == 0){
                    return $value == 0;
                }
                return ($i->toInt() & $value) === $i->toInt();
            })
            ->toArray();
    }



    

}
