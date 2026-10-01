<?php

namespace Gek\Collections\Utils;

use Gek\Collections\Utils\EnumTrait;

/**
 * @internal
 */
enum NodeColor:int
{
    use EnumTrait;
    case Black = 0;
    case Red = 1;

}
