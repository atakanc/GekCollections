<?php

namespace Gek\Collections\Utils;

use Gek\Collections\Exceptions\ArgumentOutOfRangeException;

class HashHelpers
{

    public const HashCollisionThreshold = 100;

    public const MaxPrimeArrayLength = 0x7FFFFFC3;

    public const HashPrime = 101;

    public const    Primes = [3, 7, 11, 17, 23, 29, 37, 47, 59, 71, 89, 107, 131, 163, 197, 239, 293, 353, 431, 521, 631, 761, 919,
        1103, 1327, 1597, 1931, 2333, 2801, 3371, 4049, 4861, 5839, 7013, 8419, 10103, 12143, 14591,
        17519, 21023, 25229, 30293, 36353, 43627, 52361, 62851, 75431, 90523, 108631, 130363, 156437,
        187751, 225307, 270371, 324449, 389357, 467237, 560689, 672827, 807403, 968897, 1162687, 1395263,
        1674319, 2009191, 2411033, 2893249, 3471899, 4166287, 4999559, 5999471, 7199369
    ];

    public static function IsPrime(int|\GMP $candidate): bool
    {
        // Eski halde 1 icin true donuyordu (tek sayi oldugu icin if bloagina
        // girip dongu calismadan true donuyordu). 1 asal degildir.
        if ($candidate < 2) {
            return false;
        }
        if (($candidate & 1) != 0) {
            $limit = is_int($candidate) ? (int)sqrt($candidate):gmp_sqrt($candidate);
            for ($divisor = 3; $divisor <= $limit; $divisor += 2) {
                if (($candidate % $divisor) == 0)
                    return false;
            }
            return true;
        }
        return $candidate == 2;
    }

    public static function GetPrime(int $min): int
    {
        if ($min < 0) {
            throw new ArgumentOutOfRangeException('Min must not be negative.', argumentName: 'min');
        }
        foreach (self::Primes as $prime) {
            if ($prime >= $min) {
                return $prime;
            }
        }

        for ($i = ($min | 1); $i < PHP_INT_MAX; $i += 2) {
            if (self::IsPrime($i) && (($i - 1) % self::HashPrime != 0)) {
                return $i;
            }
        }
        return $min;
    }

    public static function ExpandPrime(int $oldSize): int
    {
        $newSize = 2 * $oldSize;

        if ($newSize > self::MaxPrimeArrayLength && self::MaxPrimeArrayLength > $oldSize) {
            assert(self::MaxPrimeArrayLength == self::GetPrime(self::MaxPrimeArrayLength), "Invalid MaxPrimeArrayLength");

            return self::MaxPrimeArrayLength;
        }

        return self::GetPrime($newSize);
    }

}