<?php

namespace Gek\Collections\Contracts;

interface ComparableInterface
{

    /**
     * @param mixed $other
     * @return int
     */
    public function compareTo(mixed $other): int;

}