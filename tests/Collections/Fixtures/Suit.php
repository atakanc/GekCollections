<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections\Fixtures;

/**
 * Enum fixture'i — enum case hash/esitlik yollari (F.20d, madde 2.16).
 *
 * ECI-LAB Fixtures portu; P8k + enum hash kilitleri icindir.
 *
 * @internal Test fixture'i; kullaniciya karsi API sozlesmesi tasimaz.
 */
enum Suit: string
{
    case Hearts = 'H';
    case Spades = 'S';
}
