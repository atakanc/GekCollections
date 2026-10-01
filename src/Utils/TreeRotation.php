<?php

namespace Gek\Collections\Utils;

use Gek\Collections\Utils\EnumTrait;

/**
 * @internal
 */
enum TreeRotation:int
{
    use EnumTrait;
    case Left = 0;

    case LeftRight = 1;

    case Right = 2;

    case RightLeft = 3;

}
