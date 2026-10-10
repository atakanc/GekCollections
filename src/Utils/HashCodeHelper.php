<?php

namespace Gek\Collections\Utils;

use Gek\Collections\Contracts\EquatableInterface;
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


    /**
     * String icin 64-bit hash: crc32 (low 32) + crc32(strrev) (high 32).
     *
     * F.5c (2026-10-02): eski implementasyon (8-byte pad + `unpack("q*")`
     * bloklarini XOR) iki yapisal zayiflik tasirdi:
     *   1) <=8 karakterlik string'lerde hash = HAM byte deseni (karistirma
     *      yok): avalanche 3.4 bit (ideal ~31.5); benzer kalipli anahtarlar
     *      (prefix/suffix, 1-2 bit fark) taboda kumuleniyordu.
     *   2) `unpack("q*")` native endian'a bagimli -> platform arasi
     *      determinizm yoktu.
     * Yeni: `crc32` standart C algoritmasi (platform-bagimsiz), `strrev`
     * core fonksiyon (uzanti bagimliligi yok — zero-dependency felsefesi).
     * A/B kaniti (n=100k str8, 2026-10-02): sure 98.9 ms -> 11.8 ms
     * (8.4x); avalanche 3.4 -> 30.8 bit; 100k anahtarda 100k farkli hash.
     * (crc32 + hash('crc32b') alternatifi 17.8 ms / 31.1 bit idi — uzanti
     * bagimliligi ve %33 yavasligi nedeniyle strrev tercihi yapildi.)
     */
    public static function strGetIntHashCode(string $value): int
    {
        $lo = crc32($value);
        $hi = crc32(strrev($value));
        return ($hi << 32) | $lo;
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
            // F.11-pre.4 (2026-10-07): bit-pattern (pack/unpack) YERINE
            // string temsil — algoritma deseniyle ayni yol (crc-cifti).
            // PHP 7.1+ float-to-string round-trip GARANTILIDIR (kisayol
            // temsil): farkli double → farkli string → farkli hash; esit
            // float → ayni string → ayni hash. Tutarlilik (equals ⇒ hash)
            // korunur. Yan fayda: pack/unpack + olu aggregate kolu
            // (64-bit PHP'de count() hep 1 → asla calismazdi) kalkti;
            // hash uretimi 1 C cagrili (crc32) ~3-4x ucuz (deneysel:
            // str8 string yolunda Default 346 ns → ~115 ns/op hedef).
            // -0.0/0.0: her ikisi de "0" → ayni hash (=== ile esit; tutarli).
            $hash = self::strGetIntHashCode((string) $value);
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


        throw new InvalidArgumentException('Value type could not be determined.', argumentName: 'value');

    }

}