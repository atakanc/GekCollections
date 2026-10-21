<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections\Fixtures;

/**
 * Private property tasiyan nesne — Value/Ref ikisinde de gorulmez alan.
 *
 * ECI-LAB Fixtures portu (F.20d, madde 2.16): P8p/q kilitleri (private alan
 * esitlik ve hash disi) icindir.
 *
 * @internal Test fixture'i; kullaniciya karsi API sozlesmesi tasimaz.
 */
final class Secretive
{
    public function __construct(public int $pub = 0, private int $priv = 0)
    {
    }
}
