<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\EqualityComparer;

/**
 * F.22 E-1 test fixture'i: KARIŞIK yerleşim (tekil bucket + sentinel/zincir
 * bucket) üreten deterministik comparer.
 *
 * 'b' ve 'c' aynı hash'i (7) paylaşır → zincir; 'a' ve 'd' kendi tekil
 * bucket'larındadır. Eklenme sırası a, b, c, d iken _data bucket sırası
 * a, [b,c], d verir — ESKİ iki-ayrı-döngü toArray/toList bunu
 * a, d, b, c üretirerek foreach'tan ayırırıyordu (madde 4.2 ihlali,
 * keşif P2c). Bu fixture ile parite kilitleri o karışık yerleşimde koşar.
 */
final class F22DictMixedHashComparer extends EqualityComparer
{
    public function equalsObjects(mixed $x, mixed $y): bool
    {
        return $x === $y;
    }

    public function getHashCodeObject(mixed $obj): int
    {
        if ($obj === 'b' || $obj === 'c') {
            return 7;
        }
        return 100 + strlen((string) $obj) * ord((string) $obj[0]);
    }

    public function __invoke(mixed $x, mixed $y): bool
    {
        return $this->equalsObjects($x, $y);
    }
}
