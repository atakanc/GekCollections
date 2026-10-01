<?php

declare(strict_types=1);

/**
 * Hedef: PHP 8.2
 *
 * GekCollections kalici benchmark suite (queue + stack senaryolari).
 *
 * KULLANIM (native, WSL disinda):
 *   php tools/benchmark.php
 *   php tools/benchmark.php --scenario=queue --n=100000 --iterations=7
 *   php tools/benchmark.php --report     (bench/ dizinine rapor dosyasi yazar)
 *
 * KULLANIM (docker / linux, ayni PHP patch surumu):
 *   docker build -t gek-bench .
 *   docker run --rm -v "C:\works\Projeler\GekCollections:/app:ro" gek-bench php tools/benchmark.php
 *
 * METODOLOJI (karar kurallari):
 *  - 1 warmup turu ATILIR (siniflar yuklenir, islemci/os cache'leri isi girir); olculmez.
 *  - N olculen tur; her tur = push(n) + pop(n) tam sikli. Medyan raporlanir
 *    (min-max araligiyla); tek tur guzelligi/uzunlugu karar verdirmez.
 *  - Olculen is SAFCALISMA-ZAMANI operasyonu; sinif yukleme maliyeti warmup'ta kalir
 *    (opcli ne olursa olsun bu dogrudur; header'da yine de raporlanir).
 *  - MUTLAK rakamlar platformlar arasi karsilastirilMAZ (Windows/WSL2/VM/bare-metal
 *    farkli). Karar: ayni platformda, ayni raporda Goreli SIRAlara bakiilir.
 *  - peek her 1024 pop'ta bir olculur (O(1) konfor metodu; karar push/pop tarafindan
 *    verilir, peek gurusuna katkisi yok denecek kadar az).
 *  - anti-DCE: pop sonuclar $sink'e toplanir ve en sonda yazilir; donguler silinemez.
 */

use Gek\Collections\Queue;
use Gek\Collections\QueueSpl;
use Gek\Collections\Stack;
use Gek\Collections\Spl\Queue as SplQueueWrapper;
use Gek\Collections\Spl\Stack as SplStackWrapper;

$root = dirname(__DIR__);

if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
} else {
    // Zero-dependency fallback (Docker: vendor mount edilmez).
    // PSR-4: Gek\Collections\ -> src/
    spl_autoload_register(static function (string $class) use ($root): void {
        $prefix = 'Gek\\Collections\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $path = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($path)) {
            require $path;
        }
    });
}

#region args

$opts = getopt('', ['scenario::', 'n::', 'iterations::', 'report']);
$scenarioArg = (string) ($opts['scenario'] ?? 'all');
$n = (int) ($opts['n'] ?? 100000);
$iterations = (int) ($opts['iterations'] ?? 7);
$wantReport = array_key_exists('report', $opts);

if ($n < 1000 || $iterations < 3) {
    fwrite(STDERR, "Kullanim: n>=1000, iterations>=3 (tek tur karar verdirmez).\n");
    exit(2);
}

#endregion args

#region workload tablosu

/**
 * @psalm-type Workload = array{
 *     name: string,
 *     make: callable(): object,
 *     push: callable(object, int): void,
 *     pop:  callable(object): mixed,
 *     peek: callable(object): mixed,
 * }
 * @var array<string, list<array{name: string, make: callable, push: callable, pop: callable, peek: callable}>> $workloads
 */
$workloads = [
    'queue' => [
        [
            'name' => 'Queue (array tabanli)',
            'make' => static fn(): object => new Queue(),
            'push' => static function (object $q, int $i): void {
                /** @var Queue $q */
                $q->enqueue($i);
            },
            'pop' => static fn(object $q): mixed => $q->dequeue(),
            'peek' => static fn(object $q): mixed => $q->peek(),
        ],
        [
            'name' => 'QueueSpl (extends SplQueue)',
            'make' => static fn(): object => new QueueSpl(),
            'push' => static function (object $q, int $i): void {
                /** @var QueueSpl $q */
                $q->push($i);
            },
            'pop' => static fn(object $q): mixed => $q->dequeue(),
            'peek' => static fn(object $q): mixed => $q->peek(),
        ],
        [
            'name' => 'Spl\Queue (ince wrapper)',
            'make' => static fn(): object => new SplQueueWrapper(),
            'push' => static function (object $q, int $i): void {
                /** @var SplQueueWrapper $q */
                $q->push($i);
            },
            'pop' => static fn(object $q): mixed => $q->dequeue(),
            'peek' => static fn(object $q): mixed => $q->top(),
        ],
    ],
    'stack' => [
        [
            'name' => 'Stack (array tabanli)',
            'make' => static fn(): object => new Stack(),
            'push' => static function (object $q, int $i): void {
                /** @var Stack $q */
                $q->push($i);
            },
            'pop' => static fn(object $q): mixed => $q->pop(),
            'peek' => static fn(object $q): mixed => $q->peek(),
        ],
        [
            'name' => 'Spl\Stack (ince wrapper)',
            'make' => static fn(): object => new SplStackWrapper(),
            'push' => static function (object $q, int $i): void {
                /** @var SplStackWrapper $q */
                $q->push($i);
            },
            'pop' => static fn(object $q): mixed => $q->pop(),
            'peek' => static fn(object $q): mixed => $q->top(),
        ],
    ],
];

if ($scenarioArg !== 'all') {
    if (!isset($workloads[$scenarioArg])) {
        fwrite(STDERR, 'Bilinmeyen senaryo: ' . $scenarioArg . ' (secenekler: ' . implode(', ', array_keys($workloads)) . ", all)\n");
        exit(2);
    }
    $workloads = array($scenarioArg => $workloads[$scenarioArg]);
}

#endregion workload tablosu

#region olcum

$opcacheState = (int) ini_get('opcache.enable_cli') === 1 ? 'acik' : 'kapali';

ob_start();

echo "== GekCollections benchmark ==\n";
echo 'PHP        : ' . PHP_VERSION . "\n";
echo 'OS         : ' . PHP_OS . "\n";
echo 'opcache_cli: ' . $opcacheState . " (siniflar warmup'ta yuklenir; olculen is saf runtime)\n";
echo "Kural      : MUTLAK rakamlar platformlar arasi karsilastirilMAZ; karar ayni platformdaki goreli siraya goredir.\n";
echo "Sikil      : push(n) + pop(n) tam dongu; peek her 1024 pop'ta bir.\n\n";

/**
 * Tek olculen tur: n push + n pop (peek her 1024 pop'ta bir).
 *
 * @return array{0: float, 1: float} [push ms, pop ms]
 */
function runCycle(object $q, callable $push, callable $pop, callable $peek, int $n, int &$sink): array
{
    $t0 = hrtime(true);
    for ($i = 0; $i < $n; $i++) {
        $push($q, $i);
    }
    $t1 = hrtime(true);
    for ($i = 0; $i < $n; $i++) {
        $sink += (int) $pop($q);
        if (($i & 1023) === 0) {
            $sink += (int) $peek($q);
        }
    }
    $t2 = hrtime(true);

    return [($t1 - $t0) / 1e6, ($t2 - $t1) / 1e6];
}

/**
 * @param array<int, float> $xs
 */
function median(array $xs): float
{
    sort($xs);
    return $xs[intdiv(count($xs) - 1, 2)];
}

/**
 * @param array<int, float> $xs
 */
function fmt(array $xs): string
{
    return sprintf('med %9.3f ms  [%9.3f - %9.3f]', median($xs), min($xs), max($xs));
}

$sink = 0;

foreach ($workloads as $scenario => $entries) {
    echo '=== senaryo: ' . $scenario . ' | n=' . $n . ' | iterations=' . $iterations . ' | warmup=1 ===' . "\n";
    foreach ($entries as $w) {
        // Warmup: bir tam tur atilir, siniflar yuklenir, olculmez.
        $warm = ($w['make'])();
        runCycle($warm, $w['push'], $w['pop'], $w['peek'], $n, $sink);

        $pushMs = [];
        $popMs = [];
        for ($it = 0; $it < $iterations; $it++) {
            $q = ($w['make'])();
            [$pe, $pd] = runCycle($q, $w['push'], $w['pop'], $w['peek'], $n, $sink);
            $pushMs[] = $pe;
            $popMs[] = $pd;
        }

        printf("  %-28s | push %s | pop  %s\n", $w['name'], fmt($pushMs), fmt($popMs));
    }
    echo "\n";
}

echo 'anti-DCE sink: ' . $sink . "\n";

#endregion olcum

$out = (string) ob_get_clean();
echo $out;

if ($wantReport) {
    $benchDir = $root . '/bench';
    if (!is_dir($benchDir)) {
        mkdir($benchDir, 0775, true);
    }
    $file = sprintf(
        '%s/bench-%s-php-%s-%s.txt',
        $benchDir,
        str_replace(' ', '_', PHP_OS),
        str_replace('.', '-', PHP_VERSION),
        date('Ymd-His')
    );
    file_put_contents($file, $out);
    fwrite(STDERR, 'Rapor yazildi: ' . $file . "\n");
}
