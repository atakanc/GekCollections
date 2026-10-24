<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\EqualityComparer;

/**
 * F.21-4 test fixture'i: TEKIL + ZINCIR KARIŞIK tablo kuran iki-kova comparer'i.
 *
 * `toArray()` (eski iki-dongu govde) zincire tasinan ogeyi EN SONA, iterator
 * kendi hash konumuna koyuyordu — ihyalin gorulmesi icin karisik tablo
 * SART: saf zincir veya saf tekilde iki sira catismiyordu (F.21-4 M1/M3
 * kaniti). Ciftler 1. kovada zincir, tekiller 2. kovada tekil kalir.
 */
final class F21HashSetTwoBucketComparer extends EqualityComparer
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
        return $x === $y;
    }

    public function getHashCodeObject(mixed $obj): int
    {
        return is_int($obj) && $obj % 2 === 0 ? 1 : 2;
    }

    public function __invoke(mixed $x, mixed $y): bool
    {
        return $this->equalsObjects($x, $y);
    }
}
