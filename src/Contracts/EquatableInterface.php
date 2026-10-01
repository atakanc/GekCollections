<?php

namespace Gek\Collections\Contracts;

interface EquatableInterface
{
    public function equals(mixed $other): bool;

    public function getHashCode(): int;
}
