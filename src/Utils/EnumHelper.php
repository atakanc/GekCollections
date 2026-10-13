<?php

namespace Gek\Collections\Utils;

use BackedEnum;
use UnitEnum;

/**
 * Enum yardımcıları (statik, durum tutmaz — cache statik alanlardır).
 *
 * F.15 (2026-10-13): `#[Flag]` attribute ailesi ve `getFlagCases()`
 * KALDIRILDI (kullanıcı kararı — .NET `[Flags]` deneyimi kadar pratik değil,
 * dikkat ve çaba gerektiriyordu). `convertToInt()` artık yalnızca
 * `BackedEnum` değeri döndürür; non-backed enum'da case indeksi döner.
 *
 * Planlanan (kullanıcı notu 2026-10-13): kullanıcının kendi enum'larında
 * bu metotları `$enum::toKeyValueArray()` gibi çağırabilmesi için bir
 * `EnumTrait` eklenecek (ayrı faz).
 *
 * @internal Yardımcı sınıf; koleksiyon API'sinin parçası değildir.
 */
class EnumHelper
{
    /** @var array<string, array<string, int|string>> */
    protected static array $keyValArrCache = [];

    /** @var array<string, array<int|string, string>> */
    protected static array $valKeyArrCache = [];

    /** @var array<string, int> */
    protected static array $enumIntVals = [];

    /**
     * Case adı => değer haritası (backed enum'da değer, değilse case adı).
     *
     * @param UnitEnum|string $enum Enum sınıfı veya örneği
     * @return array<string, int|string>
     */
    public static function getKeyValueArray(UnitEnum|string $enum): array
    {
        $key = $enum;
        if (!is_string($key)) {
            $key = get_class($key);
        }
        if (isset(self::$keyValArrCache[$key])) {
            return self::$keyValArrCache[$key];
        }
        $res = [];
        foreach ($enum::cases() as $case) {
            $k = $v = $case->name;

            if ($case instanceof BackedEnum) {
                $v = $case->value;
            }
            $res[$k] = $v;
        }
        self::$keyValArrCache[$key] = $res;
        return $res;
    }

    /**
     * Değer => case adı haritası (backed enum'da değer, değilse case adı).
     *
     * @param UnitEnum|string $enum Enum sınıfı veya örneği
     * @return array<int|string, string>
     */
    public static function getValueKeyArray(UnitEnum|string $enum): array
    {
        $key = $enum;
        if (!is_string($key)) {
            $key = get_class($key);
        }
        if (isset(self::$valKeyArrCache[$key])) {
            return self::$valKeyArrCache[$key];
        }
        $res = [];
        foreach ($enum::cases() as $case) {
            $k = $v = $case->name;

            if ($case instanceof BackedEnum) {
                $k = $case->value;
            }
            $res[$k] = $v;
        }
        self::$valKeyArrCache[$key] = $res;
        return $res;
    }

    /**
     * Int değerle case arar (backed enum'da değer, değilse case indeksi).
     *
     * @param string|UnitEnum $type Enum sınıfı veya örneği
     * @return UnitEnum|null
     */
    public static function getEnumByInt(string|UnitEnum $type, int $val): ?UnitEnum
    {
        foreach ($type::cases() as $case) {
            if (self::convertToInt($case) === $val) {
                return $case;
            }
        }
        return null;
    }

    /**
     * `getEnumByInt` — "out" parametreli, atmayan hali.
     *
     * @param string|UnitEnum $type
     * @param UnitEnum|null   $outEnum
     */
    public static function tryGetEnumByInt(string|UnitEnum $type, int $val, ?UnitEnum &$outEnum): bool
    {
        $outEnum = self::getEnumByInt($type, $val);
        return $outEnum !== null;
    }

    /**
     * Case adıyla case arar.
     *
     * @param string|UnitEnum $type
     */
    public static function getEnumByName(string|UnitEnum $type, string $name): ?UnitEnum
    {
        foreach ($type::cases() as $case) {
            if ($case->name === $name) {
                return $case;
            }
        }
        return null;
    }

    /**
     * `getEnumByName` — "out" parametreli, atmayan hali.
     *
     * @param string|UnitEnum $type
     * @param UnitEnum|null   $outEnum
     */
    public static function tryGetEnumByName(string|UnitEnum $type, string $name, ?UnitEnum &$outEnum): bool
    {
        $outEnum = self::getEnumByName($type, $name);
        return $outEnum !== null;
    }

    /**
     * Case'i int'e çevirir: `int-backed` enum'da değer, diğerlerinde
     * declaration sırası (0 tabanlı case indeksi).
     */
    public static function convertToInt(UnitEnum $enum): int
    {
        $key = get_class($enum) . "::" . $enum->name;
        if (array_key_exists($key, self::$enumIntVals)) {
            return self::$enumIntVals[$key];
        }
        // PHPStan 2.2 bug: UnitEnum daraliminda `instanceof IntBackedEnum`
        // "Class IntBackedEnum not found" yapiyordu (F.4-4). Edeğer yol:
        // BackedEnum + is_int(value). Davranis birebir ayni (IntBackedEnum
        // tanimi: BackedEnum ve value int).
        if ($enum instanceof BackedEnum && is_int($enum->value)) {
            self::$enumIntVals[$key] = $enum->value;
            return $enum->value;
        }
        $index = 0;

        foreach ($enum::cases() as $case) {
            if ($case->name === $enum->name) {
                break;
            }
            $index++;
        }

        self::$enumIntVals[$key] = $index;
        return $index;
    }
}
