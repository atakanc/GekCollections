<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections\Fixtures;

/**
 * Duz deger nesnesi (Equatable DEGIL) — Value icin property karsilastirmasi.
 *
 * ECI-LAB Fixtures portu (F.20d, madde 2.16): P8c/d/e kilitleri icindir.
 *
 * @internal Test fixture'i; kullaniciya karsi API sozlesmesi tasimaz.
 */
final class PlainPoint
{
    public function __construct(public int $x = 0, public string $label = '')
    {
    }
}
