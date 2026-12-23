<?php

declare(strict_types=1);

namespace Gek\Collections\Contracts;

interface EqualityComparerInterface extends EquatableInterface
{
    /**
     * @param mixed $x
     * @param mixed $y
     * @return bool
     */
    public function equalsObjects(mixed $x, mixed $y):bool;

    /**
     * @param mixed $obj
     * @return int
     */
    public function getHashCodeObject(mixed $obj):int;

    public function __invoke(mixed $x, mixed $y):bool;

}
