<?php

declare(strict_types=1);

namespace Gek\Collections\Contracts;

interface ComparerInterface
{

    public function compare(mixed $a, mixed $b):int;

    public function __invoke(mixed $a, mixed $b): int;


}
