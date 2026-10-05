<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Utils\HashCodeHelper;

class DefaultEqualityComparer extends EqualityComparer
{
    #region fields

    protected int $hashMask;

    protected string $hashAlgo;

    #endregion fields

    #region ctor

    public function __construct()
    {
        if (PHP_INT_SIZE === 8){
            $this->hashMask = 0x7FFFFFFFFFFFFFFF;
            $this->hashAlgo = "crc64";
        }else{
            $this->hashMask = 0x7FFFFFFF;
            $this->hashAlgo = "crc32";
        }
    }

    #endregion ctor

    #region EqualityComparerInterface

    /**
     * @param mixed $x
     * @param mixed $y
     * @return bool
     */
    #[\Override]
    public function equalsObjects(mixed $x, mixed $y): bool
    {
        return $x === $y;
        //return $this->getHashCode($x) === $this->getHashCode($y);
    }

    #[\Override]
    public function __invoke(mixed $x, mixed $y):bool{
        return $this->equalsObjects($x,$y);
    }



    /**
     * @param mixed $obj
     * @return int
     */
    #[\Override]
    public function getHashCodeObject(mixed $obj): int
    {
        /*
        if($obj instanceof EquatableInterface){
            return $obj->getHashCode();
        }




        if(!is_object($obj)){
            $s = serialize($obj);
        }else{
            $s = spl_object_hash($obj);
        }

        return unpack('l', hash("crc32", $s, true))[1] & $this->hashMask;
        */
        // F.5c (2026-10-01): 31-bit maske (0x7FFFFFFF) KISIRLIYDI — kisa
        // string/float anahtarlarda tum fark high byte'larda kaldigi icin
        // 10.000 farkli "user%04d" anahtari TEK hash'e (tek zincir) dusuyordu
        // (Dictionary ekleme O(n^2) degradasyonu; 10k anahtar ~34 sn).
        // ctor'daki $this->hashMask kullanilir: 64-bit PHP'de 63-bit
        // (0x7FFFFFFFFFFFFFFF), 32-bit PHP'de eski davranisla birebir ayni
        // (0x7FFFFFFF). Dictionary/HashTable zaten 63-bit maskeledigi icin
        // (custom comparer'larda) davranis tutarli; equalsObjects === oldugu
        // icin dogruluk etkilenmez.
        return HashCodeHelper::getIntHashCode($obj,true) & $this->hashMask;
    }

    /**
     * @param mixed $other
     * @return bool
     */
    #[\Override]
    public function equals(mixed $other): bool
    {
        if(!is_object($other)){
            return false;
        }
        return get_class($other) === self::class;
    }

    #endregion EqualityComparerInterface

}