<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections\Fixtures;

use Gek\Collections\Contracts\EquatableInterface;

/**
 * Sozlesmeye UYAN Equatable: esit olabilecegi her nesneyle ayni hash.
 *
 * ECI-LAB Fixtures portu (F.20d, madde 2.16): P4 (esitlik ⇒ hash esitligi)
 * ve P7c/d (Equatable delegasyonu) kilitleri icindir.
 *
 * @internal Test fixture'i; kullaniciya karsi API sozlesmesi tasimaz.
 */
final class EqGood implements EquatableInterface
{
    public function __construct(public int $id)
    {
    }

    public function equals(mixed $other): bool
    {
        return $other instanceof self && $other->id === $this->id;
    }

    public function getHashCode(): int
    {
        return $this->id;
    }
}
