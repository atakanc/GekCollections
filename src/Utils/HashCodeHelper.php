<?php

namespace Gek\Collections\Utils;

use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;

class HashCodeHelper
{

    /** @var array<string, int> */
    public static array $typeHash = [
        'integer' => 6877671075706334825,
        'double' => 6872323072573402980,
        'boolean' => 6876540769280159586,
        'array' => 6872316531321238113,
        'object' => 6872339526642721391,
        'NULL' => 6872316419297269070,
        'resource' => 7305808869231650162,
        'stdClass' => 8319100054298457203,
        'Closure' => 6874026255024352323,
    ];


    public static function strGetIntHashCode(string $value): int
    {
        // Eski halde bos string icin unpack("q*", "") false donerdi ve
        // $hash[1] null uretiyordu -> TypeError.
        if ($value === '') {
            return 0;
        }
        while (strlen($value) % 8 != 0) {
            $value .= "_";
        }
        $hash = unpack("q*", $value);
        if ($hash === false) {
            return 0;
        }
        return count($hash) > 1 ? Enumerable::wrap($hash)
            ->aggregate(function (int &$r, int $i) {
                $r ^= $i;
            }) :
            $hash[1];
    }

    public static function getTypeNameHash(string $typeName): int
    {
        if (array_key_exists($typeName, self::$typeHash)) {
            return self::$typeHash[$typeName];
        }
        $hash = self::strGetIntHashCode($typeName);
        self::$typeHash[$typeName] = $hash;
        return $hash;
    }

    public static function getIntHashCode(mixed $value, bool $includeTypeHash = false,bool $onlyValueHash = false): int
    {
        if (is_int($value)) {
            return $includeTypeHash ? (self::getTypeNameHash(gettype($value)) ^ $value) :
                $value;
        }

        if (is_float($value)) {
            $hash = unpack("q*", pack("d", $value));
            $hash = count($hash) == 1 ? $hash[1] :
                Enumerable::wrap($hash)->aggregate(function (int &$r, int $i) {
                    $r ^= $i;
                });
            if (!$includeTypeHash) {
                return $hash;
            }
            return self::getTypeNameHash(gettype($value)) ^ $hash;
        }

        if (is_bool($value)) {
            $hash = $value ? 1 : 0;
            if (!$includeTypeHash) {
                return $hash;
            }
            return self::getTypeNameHash(gettype($value)) ^ $hash;
        }

        if (is_string($value)) {
            $hash = self::strGetIntHashCode($value);
            if (!$includeTypeHash) {
                return $hash;
            }
            return self::getTypeNameHash(gettype($value)) ^ $hash;
        }

        if (is_null($value)) {
            $hash = 0;
            if (!$includeTypeHash) {
                return $hash;
            }
            return self::getTypeNameHash(gettype($value)) ^ $hash;
        }

        if (is_array($value)) {
            $hashStr = "";
            $cnt = 0;
            foreach ($value as $k => $v) {
                $kH = self::getIntHashCode($k, true,$onlyValueHash);
                $vH = self::getIntHashCode($v, true,$onlyValueHash);

                $hashStr .= ("-k:" . $kH . "-v:" . $vH . "-k^v:" . ($kH ^ $vH) . "cnt:" . $cnt);
                $cnt++;

            }
            if (empty($hashStr)) {
                $hashStr = "emptyArr";
            }
            $hash = self::strGetIntHashCode(md5($hashStr));
            if (!$includeTypeHash) {
                return $hash;
            }
            return self::getTypeNameHash(gettype($value)) ^ $hash;
        }

        if (is_object($value)) {
            if($value instanceof EquatableInterface && $onlyValueHash){
                $hash = $value->getHashCode();
            }else{
                if($onlyValueHash){
                    $hash = self::strGetIntHashCode(md5(serialize($value)));
                }else{
                    $hash = spl_object_id($value);
                }
            }


            if (!$includeTypeHash) {
                return $hash;
            }
            return self::getTypeNameHash(get_class($value)) ^ $hash;
        }

        if (is_resource($value)) {
            $hash = (int)$value;
            if (!$includeTypeHash) {
                return $hash;
            }
            return self::getTypeNameHash(gettype($value)) ^ $hash;
        }


        throw new InvalidArgumentException("value türü belirlenemedi.");

    }

    protected static function rotateLeft(int $value, int $offset): int
    {
        return ($value << $offset) | ($value >> (64 - $offset));
    }

    protected static function block(int &$rp0, int &$rp1):void{
        $p0 = $rp0;
        $p1 = $rp1;

        $p1 ^= $p0;
        $p0 = self::rotateLeft($p0, 20);

        $p0 += $p1;
        $p0 = (int)floor($p0);
        $p1 = self::rotateLeft($p1, 9);

        $p1 ^= $p0;
        $p0 = self::rotateLeft($p0, 27);

        $p0 += $p1;
        $p0 = (int)floor($p0);
        $p1 = self::rotateLeft($p1, 19);

        $rp0 = $p0;
        $rp1 = $p1;
    }

}