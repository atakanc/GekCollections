<?php

declare(strict_types=1);

/**
 * F.27 Enumerable motor goc A/B araci (G0.2'de kalicalastirildi).
 *
 * Uc senaryo ailesini tek aracta toplar:
 *   flow  = where / select zincirleri (n=100k varsayilan)
 *   order = order / orderBy / thenBy zincirleri (n=50k varsayilan)
 *   set   = set / group / join / cache (n=50k varsayilan)
 *
 * ONEMLI - iki repo AYNI namespace'i (Gek\Collections) tasir; bu yuzden
 * her root AYRI surecte yuklenir. Arac kendini `--root` basina bir kez
 * calistirir; iki tarafi karsilastirmak icin:
 *
 *   php tools/bench-enum-ab.php --root=C:\works\Projeler\GekCollections --label=OLD
 *   php tools/bench-enum-ab.php --root=C:\works\Projeler\Deneme-GekCollections --label=NEW
 *
 * veya her iki kosumun ciktilarini dosyalara yazip karsilastir:
 *   php tools/bench-enum-ab.php --root=... --label=OLD > old.txt
 *   php tools/bench-enum-ab.php --root=... --label=NEW > new.txt
 *
 * Secim: --suit=flow|order|set|all (varsayilan all).
 *
 * Metodoloji (repo benchmark.php kalibi):
 *   - 1 warmup turu atilir (siniflar yuklenir), olculmez.
 *   - N olculen tur; MEDYAN raporlanir (min-max ile).
 *   - anti-DCE: sonuclar $sink'e toplanir; iki tarafta esit senaryolarda
 *     sink degerleri ayni olmali (adalet kaniti).
 *   - Bellek: memory_reset_peak_usage ile senaryo-basi tepe bellek.
 *   - MUTLAK ms platforma ozel; karar ayni platformda goreli siradir.
 *
 * Goc fazlari boyunca regresyon kontrol aracidir: her alt faz (G1..G6)
 * sonunda ESKI (ana repo) ile karsilastirma kosulur; benchmark faz
 * dosyasindaki B1/B2/B3 borc satirlari burada izlenir.
 */

$opts = getopt('', ['root::', 'label::', 'suit::', 'n::', 'iterations::']);
$root = (string) ($opts['root'] ?? '');
$label = (string) ($opts['label'] ?? 'RUN');
$suit = (string) ($opts['suit'] ?? 'all');
$nFlow = isset($opts['n']) ? (int) $opts['n'] : 100000;
$nOther = isset($opts['n']) ? (int) $opts['n'] : 50000;
$iterations = isset($opts['iterations']) ? (int) $opts['iterations'] : 7;

if ($root === '' || !is_file($root . '/vendor/autoload.php')) {
    fwrite(STDERR, "Gecersiz --root (vendor/autoload.php yok): {$root}\n");
    exit(2);
}
if ($iterations < 3) {
    fwrite(STDERR, "iterations>=3\n");
    exit(2);
}
if (!in_array($suit, ['flow', 'order', 'set', 'all'], true)) {
    fwrite(STDERR, "Gecersiz --suit (flow|order|set|all): {$suit}\n");
    exit(2);
}

require $root . '/vendor/autoload.php';

use Gek\Collections\Enumerables\Enumerable;

// =====================================================================
// VERI HAZIRLIGI (olcum disi)
// =====================================================================

/** @var list<int> $flowData */
$flowData = range(0, $nFlow - 1);

// order verisi: her oge 3 alanli dizi [$a, $b, $c].
//   $a: 5 farkli deger  (cok tekrar -> thenBy gercekten devreye girer)
//   $b: 50 farkli deger (orta tekrar)
//   $c: benzersiz       (tie-breaker, tam deterministik sira)
/** @var list<array{0:int,1:int,2:int}> $orderData */
$orderData = [];
for ($i = 0; $i < $nOther; $i++) {
    $orderData[] = [$i % 5, intdiv($i, 5) % 50, $i];
}
$sortedOrderData = $orderData;
usort($sortedOrderData, static fn(array $x, array $y): int => $x[2] <=> $y[2]);

// set verisi
/** @var list<int> $base */
$base = range(0, $nOther - 1);            // 50k benzersiz
/** @var list<int> $dup */
$dup = [];
for ($i = 0; $i < $nOther; $i++) {
    $dup[] = $i % intdiv($nOther, 5);     // 50k oge, 10k benzersiz
}
/** @var list<int> $other */
$other = range(intdiv($nOther, 2), intdiv($nOther, 2) + $nOther - 1); // %50 cakisan

/** @var list<array{0:int,1:int}> $recs  [groupKey(0..99), value] */
$recs = [];
for ($i = 0; $i < $nOther; $i++) {
    $recs[] = [$i % 100, $i];
}

// join verisi: outer 20k (key = i % 5000), inner 5k (key = i)
$outerN = 20000;
$innerN = 5000;
/** @var list<array{0:int,1:int}> $outer */
$outer = [];
for ($i = 0; $i < $outerN; $i++) {
    $outer[] = [$i % $innerN, $i];
}
/** @var list<array{0:int,1:int}> $inner */
$inner = [];
for ($i = 0; $i < $innerN; $i++) {
    $inner[] = [$i, $i * 10];
}

// =====================================================================
// SENARYOLAR
// =====================================================================

/** @var array<string, array<string, callable(): mixed>> $suits */
$suits = [];

// ---- SUIT: flow (where / select) ----
$suits['flow'] = [
    'where 50% -> toArray' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)->where(static fn(int $x): bool => ($x & 1) === 0)->toArray(false);
    },
    'select x*2 -> toArray' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)->select(static fn(int $x): int => $x * 2)->toArray(false);
    },
    'where -> select -> toArray' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)
            ->where(static fn(int $x): bool => ($x & 1) === 0)
            ->select(static fn(int $x): int => $x * 2)
            ->toArray(false);
    },
    'where -> select -> where -> toArray' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)
            ->where(static fn(int $x): bool => ($x & 1) === 0)
            ->select(static fn(int $x): int => $x * 2)
            ->where(static fn(int $x): bool => $x < 150000)
            ->toArray(false);
    },
    'select x3 (3 katman projeksiyon)' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)
            ->select(static fn(int $x): int => $x * 2)
            ->select(static fn(int $x): int => $x + 1)
            ->select(static fn(int $x): int => $x * 3)
            ->toArray(false);
    },
    'where -> count (terminal)' => static function () use ($flowData): int {
        return Enumerable::wrap($flowData)->where(static fn(int $x): bool => ($x & 1) === 0)->count();
    },
    'select -> count (terminal)' => static function () use ($flowData): int {
        return Enumerable::wrap($flowData)->select(static fn(int $x): int => $x * 2)->count();
    },
    'G2 take(1000) -> toArray' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)->take(1000)->toArray(false);
    },
    'G2 skip(99000) -> toArray' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)->skip(99000)->toArray(false);
    },
    'G2 where -> take(5000) -> toArray' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)
            ->where(static fn(int $x): bool => ($x & 1) === 0)
            ->take(5000)
            ->toArray(false);
    },
    'G2 limit(1000, 5000) -> toArray' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)->limit(1000, 5000)->toArray(false);
    },
    'G2 takeLast(1000) -> toArray' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)->takeLast(1000)->toArray(false);
    },
    // G2b: yeni yuzey (method_exists korumali — OLD worktree'de YOK).
    'G2b takeUntil -> toArray' => static function () use ($flowData): mixed {
        if (!method_exists(Enumerable::class, 'takeUntil')) {
            return -1; // ESKI'de yok (runner YOK semantigi)
        }
        return Enumerable::wrap($flowData)
            ->takeUntil(static fn(int $x): bool => $x >= 90000)
            ->toArray(false);
    },    'G2b append(9) -> toArray' => static function () use ($flowData): array {
        return Enumerable::wrap($flowData)->append(9)->toArray(false);
    },
    'G2b chunk(100) -> count' => static function () use ($flowData): int {
        return Enumerable::wrap($flowData)->chunk(100)->count();
    },
    'NATIVE array_filter 50%' => static function () use ($flowData): array {
        return array_filter($flowData, static fn(int $x): bool => ($x & 1) === 0);
    },
    'NATIVE array_map x*2' => static function () use ($flowData): array {
        return array_map(static fn(int $x): int => $x * 2, $flowData);
    },
];

// ---- SUIT: order ----
$suits['order'] = [
    'order() -> toArray' => static function () use ($orderData): array {
        return Enumerable::wrap($orderData)->order()->toArray(false);
    },
    'orderBy(c) -> toArray' => static function () use ($orderData): array {
        return Enumerable::wrap($orderData)->orderBy(static fn(array $r): int => $r[2])->toArray(false);
    },
    'orderByDesc(c) -> toArray [B1]' => static function () use ($orderData): array {
        return Enumerable::wrap($orderData)->orderByDescending(static fn(array $r): int => $r[2])->toArray(false);
    },
    'orderBy(a) (5 tekil anahtar, cok tie)' => static function () use ($orderData): array {
        return Enumerable::wrap($orderData)->orderBy(static fn(array $r): int => $r[0])->toArray(false);
    },
    'orderBy(a)+thenBy(b) -> toArray' => static function () use ($orderData): array {
        return Enumerable::wrap($orderData)
            ->orderBy(static fn(array $r): int => $r[0])
            ->thenBy(static fn(array $r): int => $r[1])
            ->toArray(false);
    },
    'orderBy(a)+thenBy(b)+thenByDesc(c)' => static function () use ($orderData): array {
        return Enumerable::wrap($orderData)
            ->orderBy(static fn(array $r): int => $r[0])
            ->thenBy(static fn(array $r): int => $r[1])
            ->thenByDescending(static fn(array $r): int => $r[2])
            ->toArray(false);
    },
    'orderBy(c) KISMEN SIRALI -> toArray' => static function () use ($sortedOrderData): array {
        return Enumerable::wrap($sortedOrderData)->orderBy(static fn(array $r): int => $r[2])->toArray(false);
    },
    'orderBy(c) -> first (terminal)' => static function () use ($orderData): mixed {
        return Enumerable::wrap($orderData)->orderBy(static fn(array $r): int => $r[2])->first();
    },
    'orderBy(a)+thenBy(b) -> count' => static function () use ($orderData): int {
        return Enumerable::wrap($orderData)
            ->orderBy(static fn(array $r): int => $r[0])
            ->thenBy(static fn(array $r): int => $r[1])
            ->count();
    },
    'where + orderBy(a)+thenBy(b) (karma zincir)' => static function () use ($orderData): array {
        return Enumerable::wrap($orderData)
            ->where(static fn(array $r): bool => ($r[2] & 1) === 0)
            ->orderBy(static fn(array $r): int => $r[0])
            ->thenBy(static fn(array $r): int => $r[1])
            ->toArray(false);
    },
    // G3: yeni yuzey + B1 izleme (method_exists korumali - OLD'da shuffle YOK).
    'G3 shuffle -> toArray' => static function () use ($orderData): mixed {
        if (!method_exists(Enumerable::class, 'shuffle')) {
            return -1; // ESKI'de yok (runner YOK semantigi)
        }
        return Enumerable::wrap($orderData)->shuffle()->toArray(false);
    },
    'G3 orderByDesc(a) cok tie [B1-tie]' => static function () use ($orderData): array {
        return Enumerable::wrap($orderData)
            ->orderByDescending(static fn(array $r): int => $r[0])
            ->toArray(false);
    },
    'NATIVE usort 1-key' => static function () use ($orderData): array {
        $d = $orderData;
        usort($d, static fn(array $x, array $y): int => $x[2] <=> $y[2]);
        return $d;
    },
    'NATIVE usort 2-key' => static function () use ($orderData): array {
        $d = $orderData;
        usort($d, static function (array $x, array $y): int {
            return ($x[0] <=> $y[0]) ?: ($x[1] <=> $y[1]);
        });
        return $d;
    },
    'NATIVE usort 3-key' => static function () use ($orderData): array {
        $d = $orderData;
        usort($d, static function (array $x, array $y): int {
            return ($x[0] <=> $y[0]) ?: (($x[1] <=> $y[1]) ?: ($y[2] <=> $x[2]));
        });
        return $d;
    },
];

// ---- SUIT: set / group / join / cache ----
// Cagrilabilir notu: ESKI motor callable'lara 3. parametre olarak parent
// gecer; PHP cagrilabilirleri fazla parametreyi yok sayar -> 2-parametreli
// lambda iki tarafta da calisir (adil karsilastirma).
$suits['set'] = [
    'distinct (10k benzersiz/50k)' => static function () use ($dup): array {
        return Enumerable::wrap($dup)->distinct()->toArray(false);
    },
    'distinctBy (key %1000)' => static function () use ($base): array {
        return Enumerable::wrap($base)->distinctBy(static fn(int $x): int => $x % 1000)->toArray(false);
    },
    'groupBy (100 grup) -> count' => static function () use ($recs): int {
        return Enumerable::wrap($recs)->groupBy(static fn(array $r): int => $r[0])->count();
    },
    'groupBy -> select(g->count) -> toArray' => static function () use ($recs): array {
        return Enumerable::wrap($recs)
            ->groupBy(static fn(array $r): int => $r[0])
            ->select(static fn($g): int => count($g))
            ->toArray(false);
    },
    'join (20k x 5k, key esit)' => static function () use ($outer, $inner): array {
        return Enumerable::wrap($outer)
            ->join(
                $inner,
                static fn(array $o): int => $o[0],
                static fn(array $i): int => $i[0],
                static fn(array $o, array $i): int => $o[1] + $i[1]
            )
            ->toArray(false);
    },
    'groupJoin (20k x 5k) -> count' => static function () use ($outer, $inner): int {
        return Enumerable::wrap($outer)
            ->groupJoin(
                $inner,
                static fn(array $o): int => $o[0],
                static fn(array $i): int => $i[0],
                static fn(array $o, $grp): int => count($grp)
            )
            ->count();
    },
    'union (50k + 50k, %50 cakisma)' => static function () use ($base, $other): array {
        return Enumerable::wrap($base)->union($other)->toArray(false);
    },
    'intersect (50k & 50k)' => static function () use ($base, $other): array {
        return Enumerable::wrap($base)->intersect($other)->toArray(false);
    },
    'except (50k - 50k)' => static function () use ($base, $other): array {
        return Enumerable::wrap($base)->except($other)->toArray(false);
    },
    'zip (50k, 50k)' => static function () use ($base, $other): array {
        return Enumerable::wrap($base)->zip($other)->toArray(false);
    },
    'concat (50k + 50k)' => static function () use ($base, $other): array {
        return Enumerable::wrap($base)->concat($other)->toArray(false);
    },
    'toDictionary (50k, terminal) [B2]' => static function () use ($base): int {
        return Enumerable::wrap($base)->toDictionary()->count();
    },
    'cache: zincir + 2x tuketim' => static function () use ($base): int {
        $c = Enumerable::wrap($base)
            ->where(static fn(int $x): bool => ($x & 1) === 0)
            ->select(static fn(int $x): int => $x * 2)
            ->cache();
        return count($c->toArray(false)) + count($c->toArray(false));
    },
    'partition (YALNIZ yeni arayuz)' => static function () use ($base): int {
        if (!method_exists(Enumerable::class, 'partition')) {
            return -1; // ESKI'de yok
        }
        [$t, $f] = Enumerable::wrap($base)->partition(static fn(int $x): bool => ($x & 1) === 0);
        return count($t->toArray(false)) + count($f->toArray(false));
    },
    // G5a: yeni yuzey (method_exists korumali — OLD worktree'de YOK).
    'G5a countBy (100 grup)' => static function () use ($recs): int {
        if (!method_exists(Enumerable::class, 'countBy')) {
            return -1; // ESKI'de yok (runner YOK semantigi)
        }
        return Enumerable::wrap($recs)
            ->countBy(static fn(array $r): int => $r[0])
            ->count();
    },
    'G5a aggregateBy (100 grup)' => static function () use ($recs): int {
        if (!method_exists(Enumerable::class, 'aggregateBy')) {
            return -1; // ESKI'de yok
        }
        return Enumerable::wrap($recs)
            ->aggregateBy(
                static fn(array $r): int => $r[0],
                0,
                static fn(int $acc, array $r): int => $acc + $r[1]
            )
            ->count();
    },
    'G5b leftJoin (20k x 5k)' => static function () use ($outer, $inner): int {
        if (!method_exists(Enumerable::class, 'leftJoin')) {
            return -1; // ESKI'de yok
        }
        return Enumerable::wrap($outer)
            ->leftJoin(
                $inner,
                static fn(array $o): int => $o[0],
                static fn(array $i): int => $i[0],
                static fn(?array $o, ?array $i): int => ($o[1] ?? 0) + ($i[1] ?? 0)
            )
            ->count();
    },
    'G5b fullJoin (20k x 5k)' => static function () use ($outer, $inner): int {
        if (!method_exists(Enumerable::class, 'fullJoin')) {
            return -1; // ESKI'de yok
        }
        return Enumerable::wrap($outer)
            ->fullJoin(
                $inner,
                static fn(array $o): int => $o[0],
                static fn(array $i): int => $i[0],
                static fn(?array $o, ?array $i): int => ($o[1] ?? 0) + ($i[1] ?? 0)
            )
            ->count();
    },
    'NATIVE array_unique (10k/50k)' => static function () use ($dup): array {
        return array_unique($dup);
    },
    'NATIVE array_intersect (50k&50k)' => static function () use ($base, $other): array {
        return array_intersect($base, $other);
    },
    'NATIVE array_diff (50k-50k)' => static function () use ($base, $other): array {
        return array_diff($base, $other);
    },
    'NATIVE array_merge (50k+50k)' => static function () use ($base, $other): array {
        return array_merge($base, $other);
    },
];

// =====================================================================
// KOSUM
// =====================================================================

/** @param list<float> $xs */
$median = static function (array $xs): float {
    sort($xs);
    return $xs[intdiv(count($xs) - 1, 2)];
};

$activeSuits = $suit === 'all' ? ['flow', 'order', 'set'] : [$suit];

echo "==== ENUM-AB | label={$label} | PHP " . PHP_VERSION
    . " | suits=" . implode(',', $activeSuits)
    . " | n(flow)={$nFlow} n(order/set)={$nOther} | iter={$iterations} ====\n";

$sink = 0;
foreach ($activeSuits as $suitName) {
    echo "-- SUIT: {$suitName} --\n";
    foreach ($suits[$suitName] as $name => $fn) {
        // warmup (olcum disi)
        $r = $fn();
        if ($r === -1) {
            printf("  %-44s YOK (arayuzde yok)\n", $name . ':');
            continue;
        }
        $sink += is_array($r) ? count($r) : (int) (is_scalar($r) ? $r : 1);

        $ms = [];
        $peak = 0;
        for ($it = 0; $it < $iterations; $it++) {
            gc_collect_cycles();
            memory_reset_peak_usage();
            $t0 = hrtime(true);
            $r = $fn();
            $ms[] = (hrtime(true) - $t0) / 1e6;
            $peak = max($peak, memory_get_peak_usage(true) - memory_get_usage(true));
            $sink += is_array($r) ? count($r) : (int) (is_scalar($r) ? $r : 1);
        }
        printf(
            "  %-44s med %9.3f ms  [%9.3f-%9.3f]  peak %6.1f MB\n",
            $name . ':',
            $median($ms),
            min($ms),
            max($ms),
            $peak / 1048576
        );
    }
}
echo "anti-DCE sink: {$sink}\n";
