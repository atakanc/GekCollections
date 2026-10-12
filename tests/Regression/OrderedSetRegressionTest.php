<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\OrderedSet;
use PHPUnit\Framework\TestCase;

/**
 * F.13 (2026-10-14) — `OrderedSet` ALTIN MODEL muhafizi.
 *
 * Metodoloji (F.11/F.12 deseni): RASTGELE operasyon (add / remove /
 * contains / removeWhere-seekli clear) calisirken bagimsiz REFERANS MODEL
 * (native array — PHP'nin kendi insertion-order listesi + strict in_array)
 * her adimda paralel guncellenir; her adimda count + periyodik TAM SIRA
 * `assertSame` (sira = sozlesmenin özü; `assertEqualsCanonicalizing` YOK).
 *
 * Uc mod:
 *   1. int degerler (default comparer, gercek hash)
 *   2. string + null + karisik tipler (strict esitlik — 1 vs '1' AYRI)
 *   3. ZAYIF HASH (tum degerler tek hash → hep zincir yolu) — collision
 *      motoru + settleChain + sira korunumu
 *
 * Sabit seed (mt_srand) → tam tekrarlanirlik.
 */
final class OrderedSetRegressionTest extends TestCase
{
    private const SEED = 20261014;
    private const FULL_CHECK_EVERY = 250;

    /**
     * Tum degerleri TEK hash'e düsüren comparer (collision stresi).
     */
    private function weakHashComparer(): EqualityComparerInterface
    {
        return new class extends EqualityComparer {
            #[\Override]
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }

            #[\Override]
            public function getHashCodeObject(mixed $obj): int
            {
                return 7;
            }

            #[\Override]
            public function __invoke(mixed $x, mixed $y): bool
            {
                return $this->equalsObjects($x, $y);
            }

            #[\Override]
            public function equals(mixed $other): bool
            {
                return $other instanceof EqualityComparerInterface && static::class === get_class($other);
            }
        };
    }

    public function testGoldenModelTenKIntOperations(): void
    {
        mt_srand(self::SEED);
        $set = new OrderedSet();
        /** @var list<int> $ref native insertion-order list */
        $ref = [];

        for ($op = 0; $op < 10_000; $op++) {
            $kind = mt_rand(0, 99);
            $value = mt_rand(0, 1_999);

            if ($kind < 45) {
                // ---- add
                $inRef = in_array($value, $ref, true);
                $added = $set->addSet($value);
                $this->assertSame(!$inRef, $added, "op $op: add($value)");
                if (!$inRef) {
                    $ref[] = $value;
                }
            } elseif ($kind < 75) {
                // ---- remove
                $idx = array_search($value, $ref, true);
                $removed = $set->remove($value);
                $this->assertSame($idx !== false, $removed, "op $op: remove($value)");
                if ($idx !== false) {
                    unset($ref[$idx]);
                    $ref = array_values($ref);
                }
            } else {
                // ---- contains
                $this->assertSame(
                    in_array($value, $ref, true),
                    $set->contains($value),
                    "op $op: contains($value)"
                );
            }

            $this->assertSame(count($ref), $set->count(), "op $op: count");
            if (($op + 1) % self::FULL_CHECK_EVERY === 0) {
                $this->assertSame($ref, $set->toArray(), "op $op: tam sira (altin model)");
            }
        }

        $this->assertSame($ref, $set->toArray(), 'final tam sira');
    }

    public function testGoldenModelMixedTypesAndNull(): void
    {
        mt_srand(self::SEED + 1);
        $set = new OrderedSet();
        /** @var list<mixed> $ref */
        $ref = [];

        $pool = [];
        for ($i = 0; $i < 200; $i++) {
            $pool[] = 'k' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        }
        // strict esitlik stresi: sayisal/string/float/bool AYRI uye (K-2)
        $pool[] = 1;
        $pool[] = 1.0;
        $pool[] = '1';
        $pool[] = true;
        $pool[] = null;
        $pool[] = 'a';
        $pool[] = 'z';

        for ($op = 0; $op < 5_000; $op++) {
            $kind = mt_rand(0, 99);
            $value = $pool[mt_rand(0, count($pool) - 1)];

            if ($kind < 45) {
                $inRef = in_array($value, $ref, true);
                $added = $set->addSet($value);
                $this->assertSame(!$inRef, $added, "op $op: add");
                if (!$inRef) {
                    $ref[] = $value;
                }
            } elseif ($kind < 75) {
                $idx = array_search($value, $ref, true);
                $removed = $set->remove($value);
                $this->assertSame($idx !== false, $removed, "op $op: remove");
                if ($idx !== false) {
                    unset($ref[$idx]);
                    $ref = array_values($ref);
                }
            } else {
                $this->assertSame(
                    in_array($value, $ref, true),
                    $set->contains($value),
                    "op $op: contains"
                );
            }

            $this->assertSame(count($ref), $set->count(), "op $op: count");
            if (($op + 1) % 500 === 0) {
                $this->assertSame($ref, $set->toArray(), "op $op: tam sira");
            }
        }
        $this->assertSame($ref, $set->toArray(), 'final tam sira');
    }

    public function testGoldenModelWeakHashChainPath(): void
    {
        mt_srand(self::SEED + 2);
        $set = new OrderedSet(null, $this->weakHashComparer());
        /** @var list<int> $ref */
        $ref = [];

        for ($op = 0; $op < 5_000; $op++) {
            $kind = mt_rand(0, 99);
            $value = mt_rand(0, 39); // dar havuz → yogun collision + churn

            if ($kind < 45) {
                $inRef = in_array($value, $ref, true);
                $added = $set->addSet($value);
                $this->assertSame(!$inRef, $added, "op $op: weak add($value)");
                if (!$inRef) {
                    $ref[] = $value;
                }
            } elseif ($kind < 75) {
                $idx = array_search($value, $ref, true);
                $removed = $set->remove($value);
                $this->assertSame($idx !== false, $removed, "op $op: weak remove($value)");
                if ($idx !== false) {
                    unset($ref[$idx]);
                    $ref = array_values($ref);
                }
            } else {
                $this->assertSame(
                    in_array($value, $ref, true),
                    $set->contains($value),
                    "op $op: weak contains($value)"
                );
            }

            $this->assertSame(count($ref), $set->count(), "op $op: count");
            if (($op + 1) % 250 === 0) {
                $this->assertSame($ref, $set->toArray(), "op $op: weak tam sira");
            }
        }
        $this->assertSame($ref, $set->toArray(), 'weak final tam sira');
    }

    public function testRemoveWhereAndSetOpsAgainstReference(): void
    {
        mt_srand(self::SEED + 3);
        $set = new OrderedSet();
        /** @var list<int> $ref */
        $ref = [];

        for ($round = 0; $round < 200; $round++) {
            // toplu ekleme
            for ($i = 0; $i < 40; $i++) {
                $v = mt_rand(0, 199);
                if (!in_array($v, $ref, true)) {
                    $ref[] = $v;
                    $set->add($v);
                }
            }
            $this->assertSame($ref, $set->toArray(), "round $round: build");

            $mode = $round % 4;
            if ($mode === 0) {
                $cut = static fn(int $x): bool => $x % 3 === 0;
                $ref = array_values(array_filter($ref, static fn(int $x): bool => !$cut($x)));
                $set->removeWhere($cut);
            } elseif ($mode === 1) {
                $keep = [];
                for ($i = 0; $i < 60; $i++) {
                    $keep[] = mt_rand(0, 199);
                }
                $ref = array_values(array_filter($ref, static fn(int $x): bool => in_array($x, $keep, true)));
                $set->intersectWith($keep);
            } elseif ($mode === 2) {
                $drop = [];
                for ($i = 0; $i < 60; $i++) {
                    $drop[] = mt_rand(0, 199);
                }
                $ref = array_values(array_filter($ref, static fn(int $x): bool => !in_array($x, $drop, true)));
                $set->exceptWith($drop);
            } else {
                $add = [];
                for ($i = 0; $i < 60; $i++) {
                    $add[] = mt_rand(0, 199);
                }
                foreach ($add as $v) {
                    if (!in_array($v, $ref, true)) {
                        $ref[] = $v;
                    }
                }
                $set->unionWith($add);
            }

            $this->assertSame(count($ref), $set->count(), "round $round mode $mode: count");
            $this->assertSame($ref, $set->toArray(), "round $round mode $mode: tam sira");
        }
    }
}
