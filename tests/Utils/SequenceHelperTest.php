<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Utils;

use Gek\Collections\EqualityComparer;
use Gek\Collections\Utils\SequenceHelper;use PHPUnit\Framework\TestCase;

/**
 * F.20d-2b — SequenceHelper birim testleri (@internal motor).
 *
 * Motor sozlesmesi: iki iterable'i ERISIM SIRASIYLA tek gecis yurutur;
 * uzunluk farki ve ilk eslesmeyen konum false. Callback imzasi
 * (degerA, degerB, anahtarA, anahtarB) — anahtarlara ihtiyaci olmayan
 * callback daha az parametre bildirebilir (PHP kurali).
 */
final class SequenceHelperTest extends TestCase
{
    public function testWalkTrueOnIdenticalSequence(): void
    {
        $ok = SequenceHelper::walk([1, 2, 3], [1, 2, 3], static fn(mixed $a, mixed $b): bool => $a === $b);
        $this->assertTrue($ok);
    }

    public function testWalkFalseOnOrderDifference(): void
    {
        $ok = SequenceHelper::walk([1, 2, 3], [3, 2, 1], static fn(mixed $a, mixed $b): bool => $a === $b);
        $this->assertFalse($ok);
    }

    public function testWalkFalseOnLengthDifference(): void
    {
        $walk = SequenceHelper::walk([1, 2], [1, 2, 3], static fn(mixed $a, mixed $b): bool => $a === $b);
        $this->assertFalse($walk);
        // Ters yon: ilk iterator kisa ise dongu normal biter, ikinci tasma
        // kontrolu (valid) false dondurmeli.
        $reverse = SequenceHelper::walk([1, 2, 3], [1, 2], static fn(mixed $a, mixed $b): bool => $a === $b);
        $this->assertFalse($reverse);
    }

    public function testWalkBothEmptyIsTrue(): void
    {
        $ok = SequenceHelper::walk([], [], static fn(mixed $a, mixed $b): bool => false);
        $this->assertTrue($ok, 'Iki bos sekans esittir; callback hic cagrilmaz.');
    }

    public function testWalkReceivesKeysAsThirdAndFourthArgs(): void
    {
        $seen = [];
        SequenceHelper::walk(
            ['a' => 1, 'b' => 2],
            ['a' => 10, 'b' => 20],
            static function (mixed $va, mixed $vb, mixed $ka, mixed $kb) use (&$seen): bool {
                $seen[] = [$ka, $kb];
                return true;
            }
        );
        $this->assertSame([['a', 'a'], ['b', 'b']], $seen);
    }

    public function testWalkShortCircuitsOnFirstMismatch(): void
    {
        $calls = 0;
        $ok = SequenceHelper::walk(
            [1, 2, 3],
            [1, 9, 3],
            static function (mixed $a, mixed $b) use (&$calls): bool {
                $calls++;
                return $a === $b;
            }
        );
        $this->assertFalse($ok);
        $this->assertSame(2, $calls, 'Ilk eslesmede birakmali (kisa devre).');
    }

    public function testWalkRunsEachIterableExactlyOnce(): void
    {
        // Generator iki kez tuketilemez; motor iki kez yuruturse throw olur.
        $genA = (static function (): \Generator {
            yield 1;
            yield 2;
        })();
        $genB = (static function (): \Generator {
            yield 1;
            yield 2;
        })();
        $this->assertTrue(SequenceHelper::walk($genA, $genB, static fn(mixed $a, mixed $b): bool => $a === $b));
    }

    public function testSameSequenceUsesStrictIdentityWhenComparerNull(): void
    {
        $this->assertTrue(SequenceHelper::sameSequence([1, 2], [1, 2]));
        $this->assertFalse(SequenceHelper::sameSequence([1, 2], ['1', 2]), 'null comparer === demektir.');
    }

    public function testSameSequenceDelegatesToComparer(): void
    {
        $value = EqualityComparer::value();
        // Dizi elemanlari Value semantigiyle karsilastirilir.
        $this->assertTrue(SequenceHelper::sameSequence(
            [[1, 2], [3]],
            [[1, 2], [3]],
            $value
        ));
        $this->assertFalse(SequenceHelper::sameSequence(
            [[1, 2], [3]],
            [[1, 2], [4]],
            $value
        ));
    }

    public function testSameSequenceAcceptsIteratorAggregateSources(): void
    {
        $a = new \ArrayIterator([1, 2, 3]);
        $b = new \ArrayIterator([1, 2, 3]);
        $this->assertTrue(SequenceHelper::sameSequence($a, $b));
    }
}
