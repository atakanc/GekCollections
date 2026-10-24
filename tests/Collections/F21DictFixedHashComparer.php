<?php



namespace Gek\Collections\Tests\Collections;



use Gek\Collections\EqualityComparer;



/**

 * F.21-3 test fixture'i: TUM anahtarlara ayni hash'i vererek motorun

 * ZINCIR (cakisma) yolunu deterministik olarak zorla acar.

 *

 * Not: `crc32` tabanli default hash ile 200k anahtarda cakisma BULUNAMADI

 * (F.21-3 P2) — zincir yolu ancak bu fixture ile sinanabilir.

 */

final class F21DictFixedHashComparer extends EqualityComparer

{

    public function equals(mixed $other): bool

    {

        return $other instanceof self;

    }



    public function getHashCode(): int

    {

        return 1;

    }



    public function equalsObjects(mixed $x, mixed $y): bool

    {

        return is_scalar($x) && is_scalar($y) && (string) $x === (string) $y;

    }



    public function getHashCodeObject(mixed $obj): int

    {

        return 42;

    }



    public function __invoke(mixed $x, mixed $y): bool

    {

        return $this->equalsObjects($x, $y);

    }

}