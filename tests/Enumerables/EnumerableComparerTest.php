<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Enumerables\Enumerable;
use PHPUnit\Framework\TestCase;

/**
 * F.17 — Comparer'ın `Enumerable`'a taşınması (S-1..S-4).
 *
 * Kapsam:
 *  - ctor / wrap / asEnumerable EQ + CMP comparer kabul eder (S-3, BC).
 *  - S-1: per-call kazanır, ctor varsayılanı doldurur.
 *  - S-2: zincirde aktarım (derive) — sessiz comparer kaybı yok.
 *  - S-3: ctor CMP, order/orderBy/max/min ailesinde varsayılan.
 *  - S-4: ctor null kalır (Default() kullanım anında çözülür).
 *
 * Bu faz `DefaultEqualityComparer`'a DOKUNMAZ (EquatableInterface delegasyonu
 * F.18 Q-4). Testler yalnız F.17 omurgasını dener; bu yüzden özel comparer'lar
 * testte elle verilir.
 */
final class EnumerableComparerTest extends TestCase
{
    #region helpers

    /**
     * Case-insensitive string eşitliği (EQ). Hash = crc32(lowercase) → eşit
     * nesneler aynı bucket'a düşer (F.18 uyarısı: equals + hash BİRLİKTE).
     */
    private static function ciEqualityComparer(): EqualityComparerInterface
    {
        return new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                if (is_string($x) && is_string($y)) {
                    return strcasecmp($x, $y) === 0;
                }
                return $x === $y;
            }

            public function getHashCodeObject(mixed $obj): int
            {
                if (is_string($obj)) {
                    return \crc32(strtolower($obj));
                }
                return \spl_object_id($obj);
            }

            public function __invoke(mixed $x, mixed $y): bool
            {
                return $this->equalsObjects($x, $y);
            }

            public function equals(mixed $other): bool
            {
                return false;
            }

            public function getHashCode(): int
            {
                return 0;
            }
        };
    }

    /** Azalan (descending) sıralama (CMP). */
    private static function descendingComparer(): ComparerInterface
    {
        return new class implements ComparerInterface {
            public function compare(mixed $a, mixed $b): int
            {
                return $b <=> $a;
            }

            public function __invoke(mixed $a, mixed $b): int
            {
                return $this->compare($a, $b);
            }
        };
    }

    #endregion helpers

    #region ctor / wrap (S-3, BC)

    public function testCtorEqualityComparerUsedByDistinct(): void
    {
        // ctor EQ yoksa 'a' ve 'A' ayrı → 3 öğe; ctor EQ case-insensitive → 2
        $e = new Enumerable(['a', 'A', 'b'], self::ciEqualityComparer());
        $this->assertSame(['a', 'b'], $e->distinct()->toArray());
    }

    public function testCtorComparerDefaultsToNullBackCompat(): void
    {
        // S-4: ctor null → native strict davranış (Default() kullanım anında)
        $e = new Enumerable(['a', 'A', 'b']);
        $this->assertSame(['a', 'A', 'b'], $e->distinct()->toArray());
    }

    public function testWrapAcceptsComparers(): void
    {
        $e = Enumerable::wrap(['a', 'A', 'b'], self::ciEqualityComparer());
        $this->assertSame(['a', 'b'], $e->distinct()->toArray());
    }

    public function testWrapBackCompatNoComparer(): void
    {
        $this->assertSame([1, 2, 3], Enumerable::wrap([1, 2, 3])->toArray());
    }

    #endregion ctor / wrap

    #region S-1 — per-call kazanır

    public function testPerCallComparerWinsOverCtor(): void
    {
        // ctor case-insensitive; per-call strict (Default) → hepsi ayrı
        $e = new Enumerable(['a', 'A', 'b'], self::ciEqualityComparer());
        $result = $e->distinct(EqualityComparer::Default())->toArray();
        $this->assertSame(['a', 'A', 'b'], $result);
    }

    public function testPerCallComparerWinsForExcept(): void
    {
        // ctor case-insensitive; per-call strict → 'A' çıkarılmaz (strict ≠ 'a')
        $e = new Enumerable(['a', 'A', 'b'], self::ciEqualityComparer());
        $result = $e->except(['a'], EqualityComparer::Default())->toArray();
        $this->assertSame(['A', 'b'], array_values($result));
    }

    #endregion S-1

    #region S-2 — zincirde aktarım (derive)

    public function testChainPreservesCtorEqualityComparer(): void
    {
        // where() yeni Enumerable üretir; ctor EQ'yu miras almalı (S-2)
        $e = new Enumerable(['a', 'A', 'b'], self::ciEqualityComparer());
        $result = $e->where(static fn($v) => true)->distinct()->toArray();
        $this->assertSame(['a', 'b'], $result);
    }

    public function testDeepChainPreservesComparer(): void
    {
        $e = new Enumerable(['a', 'A', 'b', 'B'], self::ciEqualityComparer());
        $result = $e
            ->where(static fn($v) => true)
            ->select(static fn($v) => $v)
            ->distinct()
            ->toArray();
        $this->assertSame(['a', 'b'], $result);
    }

    public function testChainPreservesCtorComparerForOrder(): void
    {
        // S-2 + S-3: where() ctor CMP'yi miras alır; order() onu kullanır
        $e = new Enumerable([1, 2, 3], null, self::descendingComparer());
        $result = $e->where(static fn($v) => true)->order()->toArray();
        $this->assertSame([3, 2, 1], $result);
    }

    #endregion S-2

    #region S-3 — ctor CMP (sıralama)

    public function testCtorComparerUsedByOrder(): void
    {
        $e = new Enumerable([1, 2, 3], null, self::descendingComparer());
        $this->assertSame([3, 2, 1], $e->order()->toArray());
    }

    public function testCtorComparerUsedByOrderBy(): void
    {
        $e = new Enumerable([1, 2, 3], null, self::descendingComparer());
        $result = $e->orderBy(static fn($v) => $v, null)->toArray();
        $this->assertSame([3, 2, 1], $result);
    }

    public function testPerCallComparerWinsForOrder(): void
    {
        // ctor descending; per-call ascending (Default) → artan
        $e = new Enumerable([1, 2, 3], null, self::descendingComparer());
        $result = $e->order(\Gek\Collections\Comparer::Default())->toArray();
        $this->assertSame([1, 2, 3], $result);
    }

    public function testCtorComparerUsedByMax(): void
    {
        // descending comparer'da "maksimum" en küçüktür (compare(a,b)<0 mantığı)
        $e = new Enumerable([1, 2, 3], null, self::descendingComparer());
        $this->assertSame(1, $e->max());
    }

    #endregion S-3

    #region asEnumerable (S-3 köprüsü, BC)

    public function testAsEnumerableAcceptsEqualityComparer(): void
    {
        $list = new ArrayList(['a', 'A', 'b']);
        $result = $list->asEnumerable(self::ciEqualityComparer())->distinct()->toArray();
        $this->assertSame(['a', 'b'], $result);
    }

    public function testAsEnumerableAcceptsComparer(): void
    {
        $list = new ArrayList([1, 2, 3]);
        $result = $list->asEnumerable(null, self::descendingComparer())->order()->toArray();
        $this->assertSame([3, 2, 1], $result);
    }

    public function testAsEnumerableBackCompatNoArgs(): void
    {
        // BC: argümansız çağrı mevcut davranışı korur (strict)
        $list = new ArrayList(['a', 'A', 'b']);
        $result = $list->asEnumerable()->distinct()->toArray();
        $this->assertSame(['a', 'A', 'b'], $result);
    }

    #endregion asEnumerable

    #region terminal toX — ctor comparer hedefe geçer

    public function testToHashSetUsesCtorComparer(): void
    {
        $e = new Enumerable(['a', 'A', 'b'], self::ciEqualityComparer());
        $set = $e->toHashSet();
        $this->assertCount(2, $set);
    }

    public function testToDictionaryUsesCtorComparer(): void
    {
        // ctor EQ case-insensitive → 'a' ve 'A' aynı anahtar → duplicate ATAR
        // (strict olsaydı iki ayrı anahtar olurdu, atmazdı)
        $e = new Enumerable(['a', 'A'], self::ciEqualityComparer());
        $this->expectException(\Gek\Collections\Exceptions\InvalidArgumentException::class);
        $e->toDictionary(static fn($v) => $v, static fn($v) => $v);
    }

    #endregion terminal toX
}
