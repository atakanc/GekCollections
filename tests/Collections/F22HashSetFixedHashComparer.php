<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\EqualityComparer;

/**
 * F.22 E-1 test fixture'i: TUM uyelere ayni hash'i vererek HashSet motorunun
 * ZINCIR (cakisma) yolunu deterministik olarak zorla acar (F21DictFixedHashComparer
 * emsali — Dictionary tarafinin HashSet karsiligi).
 */
final class F22HashSetFixedHashComparer extends EqualityComparer
{
    public function equalsObjects(mixed $x, mixed $y): bool
    {
        return $x === $y;
    }

    public function getHashCodeObject(mixed $obj): int
    {
        return 7;
    }

    public function __invoke(mixed $x, mixed $y): bool
    {
        return $this->equalsObjects($x, $y);
    }
}
