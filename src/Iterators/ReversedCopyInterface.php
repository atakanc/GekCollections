<?php

declare(strict_types=1);

namespace Gek\Collections\Iterators;

use Iterator;

interface ReversedCopyInterface
{

    public function reversedCopy():Iterator;

}