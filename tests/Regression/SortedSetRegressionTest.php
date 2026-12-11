<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\SortedSet;
use PHPUnit\Framework\TestCase;

/**
 * F.12 (2026-10-12) — `SortedSet` ALTIN MODEL muhafizi.
 *
 * Metodoloji (F.11/collision test desenleri): 10k RASTGELE operasyon
 * (add / remove / contains / getByIndex / indexOf / min / max) calisirken
 * bagimsiz REFERANS MODEL (native array + sort + in_array/binary search)
 * her adimda paralel guncellenir; her adimda count + periyodik tam-sira
 * `assertSame` (sira = ozu; `assertEqualsCanonicalizing` YOK).
 *
 * Sabit seed (mt_srand) → tam tekrarlanirlik.
  * @requires extension intl
 */
final class SortedSetRegressionTest extends TestCase
{
    private const OPS = 10_000;
    private const VALUE_SPACE = 2_000;
    private const SEED = 20261012;
    private const FULL_CHECK_EVERY = 250;

    /**
     * @param array<int, int> $items
     * @return array<int, int> sirali (gap'siz)
     */
    private function sortedRef(array $items): array
    {
        sort($items);
        return array_values($items);
    }

    public function testGoldenModelTenKRandomOperations(): void
    {
        mt_srand(self::SEED);
        $set = new SortedSet();
        $ref = []; // native list (gap'siz, sirali tutulur)

        for ($op = 0; $op < self::OPS; $op++) {
            $kind = mt_rand(0, 99);
            $value = mt_rand(0, self::VALUE_SPACE - 1);

            if ($kind < 35) {
                // ---- add
                $addedSet = $set->addSet($value);
                $inRef = in_array($value, $ref, true);
                if ($inRef) {
                    $this->assertFalse($addedSet, "op $op: $value zaten mevcut");
                } else {
                    $this->assertTrue($addedSet, "op $op: $value eklenmeli");
                    // ref: sirali listeye inserter (binary search; $inRef=false
                    // oldugu icin cikis aninda $lo = giris konumu)
                    $lo = 0;
                    $hi = count($ref) - 1;
                    while ($lo <= $hi) {
                        $mid = ($lo + $hi) >> 1;
                        if ($ref[$mid] < $value) {
                            $lo = $mid + 1;
                        } else {
                            $hi = $mid - 1;
                        }
                    }
                    array_splice($ref, $lo, 0, [$value]);
                }
            } elseif ($kind < 60) {
                // ---- remove
                $removedSet = $set->remove($value);
                $idx = array_search($value, $ref, true);
                if ($idx === false) {
                    $this->assertFalse($removedSet, "op $op: $value yok");
                } else {
                    $this->assertTrue($removedSet, "op $op: $value silinmeli");
                    unset($ref[$idx]);
                    $ref = array_values($ref);
                }
            } elseif ($kind < 75) {
                // ---- contains
                $this->assertSame(
                    in_array($value, $ref, true),
                    $set->contains($value),
                    "op $op: contains($value)"
                );
            } elseif ($kind < 85 && count($ref) > 0) {
                // ---- getByIndex (rastgele gecerli index)
                $idx = mt_rand(0, count($ref) - 1);
                $this->assertSame($ref[$idx], $set->getByIndex($idx), "op $op: getByIndex($idx)");
            } elseif ($kind < 92) {
                // ---- indexOf
                $this->assertSame(
                    array_search($value, $ref, true) === false ? -1 : (int) array_search($value, $ref, true),
                    $set->indexOf($value),
                    "op $op: indexOf($value)"
                );
            } elseif ($kind < 96 && count($ref) > 0) {
                // ---- min / max
                $this->assertSame($ref[0], $set->min(), "op $op: min");
                $this->assertSame($ref[count($ref) - 1], $set->max(), "op $op: max");
            } else {
                // ---- clear (nadir)
                $set->clear();
                $ref = [];
            }

            // ---- adim dogrulamasi
            $this->assertSame(count($ref), $set->count(), "op $op: count");
            if (($op + 1) % self::FULL_CHECK_EVERY === 0) {
                $this->assertSame(
                    $this->sortedRef($ref),
                    $set->toArray(),
                    "op $op: tam sira (altin model)"
                );
            }
        }

        // sira kontrolu: son tam karilasma
        $this->assertSame($this->sortedRef($ref), $set->toArray());

        // min/max bos hali
        $set->clear();
        $this->expectException(InvalidOperationException::class);
        $set->min();
    }

    public function testGoldenModelWithStringsAndNull(): void
    {
        mt_srand(self::SEED + 1);
        $set = new SortedSet();
        $ref = [];

        $pool = [];
        for ($i = 0; $i < 300; $i++) {
            $pool[] = 'k' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        }
        $pool[] = null;
        $pool[] = 'a';
        $pool[] = 'z';

        for ($op = 0; $op < 5_000; $op++) {
            $kind = mt_rand(0, 99);
            $value = $pool[mt_rand(0, count($pool) - 1)];

            if ($kind < 40) {
                $inRef = in_array($value, $ref, true);
                $addedSet = $set->addSet($value);
                $this->assertSame(!$inRef, $addedSet, "op $op: add");
                if (!$inRef) {
                    $ref[] = $value;
                    sort($ref);
                    $ref = array_values($ref);
                }
            } elseif ($kind < 70) {
                $idx = array_search($value, $ref, true);
                $removedSet = $set->remove($value);
                $this->assertSame($idx !== false, $removedSet, "op $op: remove");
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
        $this->assertSame($ref, $set->toArray());
    }

    public function testOutOfRangeAccessOnEmptyAndSmallSets(): void
    {
        $empty = new SortedSet();
        try {
            $empty->getByIndex(0);
            $this->fail('bos sette getByIndex atmalI');
        } catch (ArgumentOutOfRangeException $e) {
            $this->assertSame('index', $e->getArgumentName());
        }

        $s = new SortedSet([7]);
        $this->assertSame(7, $s->getByIndex(0));
        $this->expectException(ArgumentOutOfRangeException::class);
        $s->getByIndex(1);
    }
}
