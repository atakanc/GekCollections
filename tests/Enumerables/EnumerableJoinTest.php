<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use ArgumentCountError;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use PHPUnit\Framework\TestCase;

/**
 * F.27-G5b — join ailesi davranis kilitleri (join swap + leftJoin/rightJoin/
 * fullJoin yeni yuzey; DECISIONS 2.28 m1 + m5).
 *
 * Kapsam: KAE anahtar DUSER, eslesmeyen NULL-dolgu, bos grup, kartezyen
 * cok-eslesme, cift tuketim (durum-tasimaz), count devri, EqualityComparer,
 * iki-parametre secici sozlesmesi. ESKI baseline: workspace/g5b_eski_baseline
 * (31 vaka; 26 parite + 5 bilincli fark).
 */
final class EnumerableJoinTest extends TestCase
{
    #region join (swap — ESKI kilitler degismedi, buradaki ek KAE/parite kilitleri)

    public function test_Join_AnahtarDuser_Kae(): void
    {
        $r = Enumerable::wrap(['a' => 1, 'b' => 2])
            ->join([1, 2], fn($v) => $v, fn($v) => $v, fn($o, $i) => $o + $i)
            ->toArray(true);
        self::assertSame([0 => 2, 1 => 4], $r);
    }

    public function test_Join_EslesmeyenDisOgeUretmez(): void
    {
        $r = Enumerable::wrap([1, 2, 3])
            ->join([2], fn($v) => $v, fn($v) => $v, fn($o, $i) => $o + $i)
            ->toArray();
        self::assertSame([4], $r);
    }

    public function test_Join_CokEslesme_Kartezyen(): void
    {
        $r = Enumerable::wrap([1])
            ->join([1, 1], fn($v) => $v, fn($v) => $v, fn($o, $i) => $o + $i)
            ->toArray();
        self::assertSame([2, 2], $r);
    }

    public function test_Join_CiftTuketim_DurumTasimaz(): void
    {
        $e = Enumerable::wrap([1, 2])->join([1, 2], fn($v) => $v, fn($v) => $v, fn($o, $i) => $o + $i);
        $first = $e->toArray();
        $second = $e->toArray();
        self::assertSame([2, 4], $first);
        self::assertSame($first, $second);
    }

    public function test_Join_GeneratorIc_TekKullanimlik_Parite(): void
    {
        // Icin generator'u TEK KULLANIMLIKTIR: Lookup insasi onu tuketir;
        // ikinci tuketim ESKI'de de YENI'de de atar (probe F5 paritesi).
        $inner = (static function (): \Generator {
            yield from [1, 2];
        })();
        $e = Enumerable::wrap([1, 2])->join($inner, fn($v) => $v, fn($v) => $v, fn($o, $i) => $o + $i);
        self::assertSame([2, 4], $e->toArray());
        $this->expectException(\Throwable::class);
        $e->toArray();
    }

    public function test_Join_CountTerminal_Parite(): void
    {
        $e = Enumerable::range(1, 100)->join(
            Enumerable::range(1, 100)->select(fn($v) => $v * 2),
            fn($v) => $v,
            fn($v) => $v,
            fn($o, $i) => $o + $i
        );
        self::assertSame(count($e->toArray()), $e->count());
        self::assertSame(50, $e->count());
    }

    public function test_Join_EqualityComparer_CaseInsensitive(): void
    {
        $r = Enumerable::wrap(['a', 'b'])
            ->join(['A', 'B'], fn($v) => $v, fn($v) => $v, fn($o, $i) => $o . $i, self::ciComparer())
            ->toArray();
        self::assertSame(['aA', 'bB'], $r);
    }

    public function test_Join_SeciciImzasi_ikiParametre_UcParametreThrow(): void
    {
        $this->expectException(ArgumentCountError::class);
        Enumerable::wrap([1, 2])
            ->join([1, 2], function ($v, $k, $p) {
                return $v;
            }, fn($v) => $v, fn($o, $i) => $o)
            ->toArray();
    }

    #endregion

    #region groupJoin (swap)

    public function test_GroupJoin_BosGrupKorunur(): void
    {
        $r = Enumerable::wrap([1, 2])
            ->groupJoin([1, 1], fn($v) => $v, fn($v) => $v, fn($o, $g) => count($g))
            ->toArray();
        self::assertSame([2, 0], $r);
    }

    public function test_GroupJoin_AnahtarDuser_Kae(): void
    {
        $r = Enumerable::wrap(['x' => 1, 'y' => 2])
            ->groupJoin([1], fn($v) => $v, fn($v) => $v, fn($o, $g) => $o)
            ->toArray(true);
        self::assertSame([0 => 1, 1 => 2], $r);
    }

    public function test_GroupJoin_CiftTuketim(): void
    {
        $e = Enumerable::wrap([1, 2])->groupJoin([1], fn($v) => $v, fn($v) => $v, fn($o, $g) => count($g));
        $first = $e->toArray();
        self::assertSame([1, 0], $first);
        self::assertSame($first, $e->toArray());
    }

    #endregion

    #region leftJoin / rightJoin / fullJoin (yeni yuzey)

    public function test_LeftJoin_EslesmeyenNullDoldurma(): void
    {
        $r = Enumerable::wrap([1, 2])
            ->leftJoin([1], fn($v) => $v, fn($v) => $v, fn($o, $i) => $i === null ? '-' : (string) ($o + $i))
            ->toArray();
        self::assertSame(['2', '-'], $r);
    }

    public function test_LeftJoin_AnahtarDuser(): void
    {
        $r = Enumerable::wrap(['a' => 1, 'b' => 2])
            ->leftJoin([1], fn($v) => $v, fn($v) => $v, fn($o, $i) => $o)
            ->toArray(true);
        self::assertSame([0 => 1, 1 => 2], $r);
    }

    public function test_LeftJoin_CiftTuketim(): void
    {
        $e = Enumerable::wrap([1, 2])->leftJoin([1], fn($v) => $v, fn($v) => $v, fn($o, $i) => [$o, $i]);
        $first = $e->toArray();
        self::assertSame([[1, 1], [2, null]], $first);
        self::assertSame($first, $e->toArray());
    }

    public function test_RightJoin_EslesmeyenIcKorunur(): void
    {
        $r = Enumerable::wrap([1])
            ->rightJoin([1, 2], fn($v) => $v, fn($v) => $v, fn($o, $i) => [$o, $i])
            ->toArray();
        self::assertSame([[1, 1], [null, 2]], $r);
    }

    public function test_FullJoin_IkiTarafKorunur_Siparis(): void
    {
        // once eslesmeler (dis sirasi), sonra eslesmeyen dis, sonra eslesmeyen ic.
        $r = Enumerable::wrap([1, 2])
            ->fullJoin([1, 3], fn($v) => $v, fn($v) => $v, fn($o, $i) => [$o, $i])
            ->toArray();
        self::assertSame([[1, 1], [2, null], [null, 3]], $r);
    }

    public function test_FullJoin_AnahtarDuser(): void
    {
        $r = Enumerable::wrap(['a' => 1])
            ->fullJoin(['z' => 2], fn($v) => $v, fn($v) => $v, fn($o, $i) => $o ?? $i)
            ->toArray(true);
        self::assertSame([0 => 1, 1 => 2], $r);
    }

    #endregion

    #region yardimci

    private static function ciComparer(): EqualityComparerInterface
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
                return is_string($obj) ? crc32(strtolower($obj)) : spl_object_id($obj);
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

    #endregion
}
