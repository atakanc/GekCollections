<?php

namespace Gek\Collections\Utils;

/**
 * Enum attribute: flag (bit) tabanlı enum olduğunu belirtir.
 *
 * Kullanım:
 *   #[Flag]
 *   enum Permissions: int {
 *       Read = 1,
 *       Write = 2,
 *       Execute = 4,
 *   }
 *
 * @internal
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class Flag
{
    protected bool $startZero;

    /**
     * @param bool $startZero true ise ilk case 0'dan başlar (varsayılan: false, 1'den başlar)
     */
    public function __construct(bool $startZero = false)
    {
        $this->startZero = $startZero;
    }

    /**
     * @return bool
     */
    public function isStartZero(): bool
    {
        return $this->startZero;
    }
}
