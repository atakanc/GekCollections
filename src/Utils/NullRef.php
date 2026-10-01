<?php

namespace Gek\Collections\Utils;

/**
 * @internal
 */
class NullRef
{
    protected function __construct()
    {
    }

    public static function &Instance():self{
        static $ins = null;
        if($ins === null){
            $ins = new self();
        }
        return $ins;
    }

}