<?php



namespace Gek\Collections\Tests\Collections;



use Gek\Collections\EqualityComparer;



/**

 * F.21-3 test fixture'i: anahtar esitligini kucuk harfe normalize ederek

 * yapar. ctor comparer mirasi / serilestirmede comparer tasinmasi testleri

 * icin.

 */

final class F21DictCaseInsensitiveComparer extends EqualityComparer

{

    public function equals(mixed $other): bool

    {

        return $other instanceof self;

    }



    public function getHashCode(): int

    {

        return 2;

    }



    public function equalsObjects(mixed $x, mixed $y): bool

    {

        return is_string($x) && is_string($y) && strtolower($x) === strtolower($y);

    }



    public function getHashCodeObject(mixed $obj): int

    {

        return is_string($obj) ? (crc32(strtolower($obj)) & 0x7FFFFFFF) : 0;

    }



    public function __invoke(mixed $x, mixed $y): bool

    {

        return $this->equalsObjects($x, $y);

    }

}