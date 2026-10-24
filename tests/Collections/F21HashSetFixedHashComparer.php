<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\EqualityComparer;

/**
 * F.21-4 test fixture'i: TUM ogelere ayni hash'i vererek motorun ZINCIR
 * (cakisma) yolunu deterministik olarak zorla acar (F21DictFixedHashComparer
 * emsali — kume surumu).
 *
 * Esitlik olcusu `===`: farkli nesneler ayni kovada ZINCIR olusturur,
 * ayni degerler duplicate sayilir.
 */
final class F21HashSetFixedHashComparer extends EqualityComparer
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
        return $x === $y;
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
