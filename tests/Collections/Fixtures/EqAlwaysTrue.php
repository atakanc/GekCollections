<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections\Fixtures;

use Gek\Collections\Contracts\EquatableInterface;

/**
 * Test sabiti: Equatable nesne — equals HER zaman true (asimetri tuzağı).
 *
 * ECI-LAB Fixtures portu (F.20d, madde 2.16): B2 simetri kilidi (P7) icindir.
 *
 * @internal Test fixture'i; kullaniciya karsi API sozlesmesi tasimaz.
 */
final class EqAlwaysTrue implements EquatableInterface
{
    public function equals(mixed $other): bool
    {
        return true;
    }

    public function getHashCode(): int
    {
        return 42;
    }
}
