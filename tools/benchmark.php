<?php

declare(strict_types=1);

/**
 * Hedef: PHP 8.2
 *
 * GekCollections kalici benchmark suite.
 *
 * SENARYOLAR (--scenario):
 *   queue     — Queue (F.19-2 kendi storage + head index) vs native \SplQueue
 *               referansi: enqueue / tam foreach (snapshot, FIFO) / dequeue. KACIS VALFI: Queue, native SplQueue
 *               ile ayni hiz sinifinda olmali (DECISIONS 1.8 "dequeue O(1)
 *               kalir" iddiasinin kaniti).
 *   stack     — Stack (array) vs native \SplStack referansi: push / tam foreach
 *               (snapshot, LIFO) / pop
 *               (F.19-0'da Spl\* sarmalayici ailesi silindi; A/B'nin diger
 *               ayagi artik dogrudan SPL sinifi — madde 36 sonucu gecerli:
 *               array kazanir, fark sabit oranda)
 *   dict      — Dictionary (yeni native-array-backing motor) vs PHP native array:
 *               insert / lookup / tam foreach (snapshot generator) / getKeys /
 *               getValues / remove (int ve string anahtar)
 *   set       — HashSet vs PHP native array (set): add / contains / tam foreach
 *               (snapshot generator) / remove
 *   list      — ArrayList vs native array vs LinkedList:
 *               append / tam foreach (AL snapshot generator, LL canli halka +
 *               reversed closure uretici) / insertHead / contains / removeFirst
 *               (n=5000 varsayilan)
 *   contains  — containsValue O(n) vs HashSet contains O(1) vs ArrayList
 *               contains (indexOf) vs LINQ containsItem vs in_array
 *   hash      — HashCode/EqualityComparer hash uretimi: int/string/float/object
 *               (konu 4: hash uretimi performansi + carpisma profili)
 *   sorted    — SortedSet (F.12, sirali native array motoru) vs native referans:
 *               build (rastgele sira, O(n^2) toplam — bilgi) / contains (binary
 *               search) / add+remove churn (O(n) memmove, K=2000) / tam foreach
 *               (snapshot generator, F.21-8b) / kucuk-N churn
 *   sorteddict— SortedDictionary (F.12b, SortedSet ile AYNI motor; iki paralel
 *               array) vs native referans: contains (binary search) / add+remove
 *               churn (2x memmove, K=2000) / tam foreach / ctor sort-once.
 *               KACIS VALFI: motor F.12'de kanitli; burada yalnizca goreli
 *               esik teyidi (SortedSet ile ayni hiz sinifi olmali).
 *   orderedset— OrderedSet (F.13, hash index + slot native array) vs HashSet
 *               (slot katmani yok) vs native referans ($a[$k]=true, PHP'nin
 *               kendi ekleme sirasi): add / contains / remove (int + str8) /
 *               tam foreach / add+remove churn (K=2000) / ctor.
 *               KACIS VALFI: OrderedSet, HashSet ile ayni hiz sinifinda
 *               olmali ve churn'da native referansi 3x'ten fazla gecmemeli.
 *   ordereddict— OrderedDictionary (F.14, hash index + slot SoA) vs Dictionary
 *               (slot katmani yok) vs native referans (assoc array): insert /
 *               contains / remove (int + str8) / tam foreach / overwrite (K-4) /
 *               add+remove churn (K=2000) / ctor.
 *               KACIS VALFI: OrderedDictionary, Dictionary ile ayni hiz
 *               sinifinda olmali ve churn'da native referansi 3x'ten fazla
 *               gecmemeli.
 *   all       — hepsi
 *
 * KULLANIM (native, WSL disinda):
 *   php tools/benchmark.php
 *   php tools/benchmark.php --scenario=dict
 *   php tools/benchmark.php --scenario=dict --n=100000 --iterations=7
 *   php tools/benchmark.php --scenario=list --n=5000
 *   php tools/benchmark.php --report     (bench/ dizinine rapor dosyasi yazar)
 *
 * KULLANIM (docker / linux, ayni PHP patch surumu):
 *   docker build -t gek-bench .
 *   docker run --rm -v "C:\works\Projeler\GekCollections:/app:ro" gek-bench php -d memory_limit=1G tools/benchmark.php
 *   (Not: `-d memory_limit=1G` zorunlu — PHP CLI default 128M, dict/set
 *    n=100k senaryolari 128M'i asar; kanit 2026-10-02, Docker run.)
 *
 * METODOLOJI (karar kurallari):
 *  - 1 warmup turu ATILIR (siniflar yuklenir, islemci/os cache'leri isi girir); olculmez.
 *  - N olculen tur; MEDYAN raporlanir (min-max araligiyla); tek tur karar verdirmez.
 *  - Olculen is SAFCALISMA-ZAMANI operasyonu; sinif yukleme maliyeti warmup'ta kalir.
 *  - MUTLAK rakamlar platformlar arasi karsilastirilMAZ (Windows/WSL2/VM/bare-metal
 *    farkli). Karar: ayni platformda, ayni raporda Goreli SIRAlara bakiilir.
 *  - anti-DCE: olculen dongulerin int/bool sonuclari $sink'e toplanir ve en sonda
 *    yazilir; donguler DCE ile silinemez.
 *  - peek gibi O(1) konfor metotlari her 1024 pop'ta bir olculur (gürültüye katkisi
 *    yok denecek kadar az; karar push/pop tarafindan verilir).
 *  - Iki islem modu:
 *      sequential  — bir turda koleksiyon bir kez olusturulur, fazlar sirayla
 *                    calisir (fill -> probe -> delete; dict/set/queue/stack).
 *      independent — her faz kendi taze koleksiyonuyla olculur (fazlar arasinda
 *                    bagimlilik yok; simdilik yalnizca hash senaryosu).
 *  - Senaryo bazli n varsayilari: queue/stack/dict/set/contains/hash/sorted = 100000,
 *    list = 5000 (insertHead/contains O(n^2) toplam is; n buyuk olursa dakika
 *    alir). --n verilirse TUM secili senaryolar icin override.
 */

use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\EqualityComparer;
use Gek\Collections\HashSet;
use Gek\Collections\LinkedList;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\OrderedSet;
use Gek\Collections\Queue;
use Gek\Collections\SortedDictionary;
use Gek\Collections\SortedSet;
use Gek\Collections\Stack;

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
$nOverride = isset($opts['n']) ? (int) $opts['n'] : 0;
$iterations = (int) ($opts['iterations'] ?? 7);
$wantReport = array_key_exists('report', $opts);

if ($iterations < 3) {
    fwrite(STDERR, "Kullanim: iterations>=3 (tek tur karar verdirmez).\n");
    exit(2);
}

#endregion args

#region veri hazirlama (her senaryo icin, once)

/**
 * @return list<int>
 */
function buildIntKeys(int $n): array
{
    return range(0, $n - 1);
}

/**
 * @return list<string>
 */
function buildStr8Keys(int $n): array
{
    $r = [];
    for ($i = 0; $i < $n; $i++) {
        $r[] = sprintf('user%04d', $i);
    }
    return $r;
}

/**
 * @return list<float>
 */
function buildFloatKeys(int $n): array
{
    $r = [];
    for ($i = 0; $i < $n; $i++) {
        $r[] = $i * 0.5;
    }
    return $r;
}

/**
 * @return list<stdClass>
 */
function buildObjectKeys(int $n): array
{
    $r = [];
    for ($i = 0; $i < $n; $i++) {
        $o = new stdClass();
        $o->id = $i;
        $r[] = $o;
    }
    return $r;
}

#endregion veri hazirlama

#region senaryo tanimlari

/**
 * @psalm-type Phase = array{
 *     name: string,
 *     step: callable(object|array|null&, int): mixed,
 *     runs: callable(int): int,  // bu fazin adim sayisi (n'e bagli olabilir)
 * }
 * @psalm-type Workload = array{
 *     name: string,
 *     mode: string,           // 'sequential' | 'independent'
 *     make: callable(): mixed,
 *     phases: list<Phase>,
 * }
 */
$scenarios = [
    'queue' => [
        'defaultN' => 100000,
        /** @var list<Workload> $wl */
        'workloads' => [
            [
                'name' => 'Queue (F.19-2 kendi storage + head index)',
                'mode' => 'sequential',
                'make' => static fn(): object => new Queue(),
                'phases' => [
                    ['name' => 'enqueue', 'runs' => fn(int $n): int => $n, 'step' => static function (object $q, int $i): void {
                        /** @var Queue $q */
                        $q->enqueue($i);
                    }],
                    ['name' => 'iteration: tam foreach (snapshot, FIFO)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $q, int $i): int {
                        /** @var Queue $q */
                        $sum = 0;
                        foreach ($q as $v) {
                            $sum += $v;
                        }
                        return $sum;
                    }],
                    ['name' => 'dequeue', 'runs' => fn(int $n): int => $n, 'step' => static function (object $q, int $i): mixed {
                        /** @var Queue $q */
                        if (($i & 1023) === 0) {
                            $q->peek();
                        }
                        return $q->dequeue();
                    }],
                ],
            ],
            [
                'name' => 'Native \\SplQueue (referans)',
                'mode' => 'sequential',
                'make' => static fn(): object => new \SplQueue(),
                'phases' => [
                    ['name' => 'push', 'runs' => fn(int $n): int => $n, 'step' => static function (object $q, int $i): void {
                        /** @var \SplQueue $q */
                        $q->push($i);
                    }],
                    ['name' => 'pop', 'runs' => fn(int $n): int => $n, 'step' => static function (object $q, int $i): mixed {
                        /** @var \SplQueue $q */
                        if (($i & 1023) === 0) {
                            $q->bottom();
                        }
                        return $q->dequeue();
                    }],
                ],
            ],
        ],
    ],
    'stack' => [
        'defaultN' => 100000,
        /** @var list<Workload> $wl */
        'workloads' => [
            [
                'name' => 'Stack (array tabanli)',
                'mode' => 'sequential',
                'make' => static fn(): object => new Stack(),
                'phases' => [
                    ['name' => 'push', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i): void {
                        /** @var Stack $s */
                        $s->push($i);
                    }],
                    ['name' => 'iteration: tam foreach (snapshot, LIFO)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $s, int $i): int {
                        /** @var Stack $s */
                        $sum = 0;
                        foreach ($s as $v) {
                            $sum += $v;
                        }
                        return $sum;
                    }],
                    ['name' => 'pop', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i): mixed {
                        /** @var Stack $s */
                        if (($i & 1023) === 0) {
                            $s->peek();
                        }
                        return $s->pop();
                    }],
                ],
            ],
            [
                'name' => 'Native \\SplStack (referans)',
                'mode' => 'sequential',
                'make' => static fn(): object => new \SplStack(),
                'phases' => [
                    ['name' => 'push', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i): void {
                        /** @var \SplStack $s */
                        $s->push($i);
                    }],
                    ['name' => 'pop', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i): mixed {
                        /** @var \SplStack $s */
                        if (($i & 1023) === 0) {
                            $s->top();
                        }
                        return $s->pop();
                    }],
                ],
            ],
        ],
    ],
    'dict' => [
        'defaultN' => 100000,
        /** @var list<Workload> $wl */
        'workloads' => [],
    ],
    'set' => [
        'defaultN' => 100000,
        /** @var list<Workload> $wl */
        'workloads' => [],
    ],
    'list' => [
        'defaultN' => 5000,
        /** @var list<Workload> $wl */
        'workloads' => [],
    ],
    'contains' => [
        'defaultN' => 100000,
        /** @var list<Workload> $wl */
        'workloads' => [],
    ],
    'hash' => [
        'defaultN' => 100000,
        /** @var list<Workload> $wl */
        'workloads' => [],
    ],
    'sorted' => [
        'defaultN' => 100000,
        /** @var list<Workload> $wl */
        'workloads' => [],
    ],
    'orderedset' => [
        'defaultN' => 100000,
        /** @var list<Workload> $wl */
        'workloads' => [],
    ],
    'ordereddict' => [
        'defaultN' => 100000,
        /** @var list<Workload> $wl */
        'workloads' => [],
    ],
];

// dict / set / list / contains / hash worklolarini veri bagimli olarak kur.
// (Veri boyutu senaryo n'ine bagli oldugu icin tablo burada dinamik kurulur.)

$scenarios['dict']['workloads'] = [
    [
        'name' => 'Dictionary<int> (chaining)',
        'mode' => 'sequential',
        'make' => static fn(): object => new Dictionary(),
        'phases' => [
            ['name' => 'insert', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$dictIntKeys): void {
                /** @var Dictionary $d */
                $d->addKeyValue($dictIntKeys[$i], $i);
            }],
            ['name' => 'lookup', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$dictIntKeys): int {
                /** @var Dictionary $d */
                return $d->containsKey($dictIntKeys[$i]) ? 1 : 0;
            }],
            ['name' => 'iteration: tam foreach (snapshot generator)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $d, int $i): int {
                /** @var Dictionary $d */
                $sum = 0;
                foreach ($d as $v) {
                    $sum += (int) $v;
                }
                return $sum;
            }],
            ['name' => 'getKeys (closure uretici)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $d, int $i): int {
                /** @var Dictionary $d */
                $sum = 0;
                foreach ($d->getKeys() as $k) {
                    $sum += (int) $k;
                }
                return $sum;
            }],
            ['name' => 'getValues (closure uretici)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $d, int $i): int {
                /** @var Dictionary $d */
                $sum = 0;
                foreach ($d->getValues() as $v) {
                    $sum += (int) $v;
                }
                return $sum;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$dictIntKeys): int {
                /** @var Dictionary $d */
                return $d->removeByKey($dictIntKeys[$i]) ? 1 : 0;
            }],
        ],
    ],
    [
        'name' => 'PHP native array<int>',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'insert', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$dictIntKeys): void {
                $a[$dictIntKeys[$i]] = $i;
            }],
            ['name' => 'lookup', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$dictIntKeys): int {
                return isset($a[$dictIntKeys[$i]]) ? 1 : 0;
            }],
            ['name' => 'iteration: tam foreach (native)', 'runs' => static fn(int $n): int => 1, 'step' => static function (array &$a, int $i): int {
                $sum = 0;
                foreach ($a as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'array_keys', 'runs' => static fn(int $n): int => 1, 'step' => static function (array &$a, int $i): int {
                $sum = 0;
                foreach (array_keys($a) as $k) {
                    $sum += (int) $k;
                }
                return $sum;
            }],
            ['name' => 'array_values', 'runs' => static fn(int $n): int => 1, 'step' => static function (array &$a, int $i): int {
                $sum = 0;
                foreach (array_values($a) as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$dictIntKeys): int {
                unset($a[$dictIntKeys[$i]]);
                return 1;
            }],
        ],
    ],
    [
        'name' => 'Dictionary<string> (str8 user%04d)',
        'mode' => 'sequential',
        'make' => static fn(): object => new Dictionary(),
        'phases' => [
            ['name' => 'insert', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$dictStr8Keys): void {
                /** @var Dictionary $d */
                $d->addKeyValue($dictStr8Keys[$i], $i);
            }],
            ['name' => 'lookup', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$dictStr8Keys): int {
                /** @var Dictionary $d */
                return $d->containsKey($dictStr8Keys[$i]) ? 1 : 0;
            }],
            ['name' => 'iteration: tam foreach (snapshot generator)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $d, int $i): int {
                /** @var Dictionary $d */
                $sum = 0;
                foreach ($d as $v) {
                    $sum += (int) $v;
                }
                return $sum;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$dictStr8Keys): int {
                /** @var Dictionary $d */
                return $d->removeByKey($dictStr8Keys[$i]) ? 1 : 0;
            }],
        ],
    ],
    [
        'name' => 'PHP native array<string> (str8)',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'insert', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$dictStr8Keys): void {
                $a[$dictStr8Keys[$i]] = $i;
            }],
            ['name' => 'lookup', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$dictStr8Keys): int {
                return isset($a[$dictStr8Keys[$i]]) ? 1 : 0;
            }],
            ['name' => 'iteration: tam foreach (native)', 'runs' => static fn(int $n): int => 1, 'step' => static function (array &$a, int $i): int {
                $sum = 0;
                foreach ($a as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$dictStr8Keys): int {
                unset($a[$dictStr8Keys[$i]]);
                return 1;
            }],
        ],
    ],
];

$scenarios['set']['workloads'] = [
    [
        'name' => 'HashSet<int> (chaining)',
        'mode' => 'sequential',
        'make' => static fn(): object => new HashSet(),
        'phases' => [
            ['name' => 'add', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$setIntKeys): void {
                /** @var HashSet $s */
                $s->add($setIntKeys[$i]);
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$setIntKeys): int {
                /** @var HashSet $s */
                return $s->contains($setIntKeys[$i]) ? 1 : 0;
            }],
            ['name' => 'iteration: tam foreach (snapshot generator)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $s, int $i): int {
                /** @var HashSet $s */
                $sum = 0;
                foreach ($s as $v) {
                    $sum += (int) $v;
                }
                return $sum;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$setIntKeys): int {
                /** @var HashSet $s */
                return $s->remove($setIntKeys[$i]) ? 1 : 0;
            }],
        ],
    ],
    [
        'name' => 'PHP native array<int> (set)',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'add', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$setIntKeys): void {
                $a[$setIntKeys[$i]] = true;
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$setIntKeys): int {
                return isset($a[$setIntKeys[$i]]) ? 1 : 0;
            }],
            ['name' => 'iteration: tam foreach (native)', 'runs' => static fn(int $n): int => 1, 'step' => static function (array &$a, int $i): int {
                $sum = 0;
                foreach ($a as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$setIntKeys): int {
                unset($a[$setIntKeys[$i]]);
                return 1;
            }],
        ],
    ],
    [
        'name' => 'HashSet<string> (str8 user%04d)',
        'mode' => 'sequential',
        'make' => static fn(): object => new HashSet(),
        'phases' => [
            ['name' => 'add', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$setStr8Keys): void {
                /** @var HashSet $s */
                $s->add($setStr8Keys[$i]);
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$setStr8Keys): int {
                /** @var HashSet $s */
                return $s->contains($setStr8Keys[$i]) ? 1 : 0;
            }],
            ['name' => 'iteration: tam foreach (snapshot generator)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $s, int $i): int {
                /** @var HashSet $s */
                $sum = 0;
                foreach ($s as $v) {
                    $sum += strlen((string) $v);
                }
                return $sum;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$setStr8Keys): int {
                /** @var HashSet $s */
                return $s->remove($setStr8Keys[$i]) ? 1 : 0;
            }],
        ],
    ],
    [
        'name' => 'PHP native array<string> (set)',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'add', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$setStr8Keys): void {
                $a[$setStr8Keys[$i]] = true;
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$setStr8Keys): int {
                return isset($a[$setStr8Keys[$i]]) ? 1 : 0;
            }],
            ['name' => 'iteration: tam foreach (native)', 'runs' => static fn(int $n): int => 1, 'step' => static function (array &$a, int $i): int {
                $sum = 0;
                foreach ($a as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$setStr8Keys): int {
                unset($a[$setStr8Keys[$i]]);
                return 1;
            }],
        ],
    ],
];

// list: SEQUENTIAL mod — build(n) ile dolu liste; ardindan insertHead/contains/
// removeHead fazlari TAM LISTE uzerinde olculur (independent modda liste her
// turda bos olacagi icin O(n) fazlari O(1) olarak olcumlenirdi — yanlis olurdu).
$scenarios['list']['workloads'] = [
    [
        'name' => 'ArrayList<int>',
        'mode' => 'sequential',
        'make' => static fn(): object => new ArrayList(),
        'phases' => [
            ['name' => 'build: add(n)', 'runs' => fn(int $n): int => $n, 'step' => static function (object $l, int $i): void {
                /** @var ArrayList $l */
                $l->add($i);
            }],
            ['name' => 'iteration: tam foreach (snapshot generator)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $l, int $i): int {
                /** @var ArrayList $l */
                $sum = 0;
                foreach ($l as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'insertHead O(n): insert(0)', 'runs' => fn(int $n): int => $n, 'step' => static function (object $l, int $i): void {
                /** @var ArrayList $l */
                $l->insert(0, $i);
            }],
            ['name' => 'contains O(n): contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $l, int $i): int {
                /** @var ArrayList $l */
                return $l->contains($i) ? 1 : 0;
            }],
            ['name' => 'removeHead O(n): removeAt(0)', 'runs' => fn(int $n): int => $n, 'step' => static function (object $l, int $i): void {
                /** @var ArrayList $l */
                $l->removeAt(0);
            }],
        ],
    ],
    [
        'name' => 'PHP native array<int>',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'build: append(n)', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i): void {
                $a[] = $i;
            }],
            ['name' => 'iteration: tam foreach (native)', 'runs' => static fn(int $n): int => 1, 'step' => static function (array &$a, int $i): int {
                $sum = 0;
                foreach ($a as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'insertHead O(n): array_unshift', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i): void {
                array_unshift($a, $i);
            }],
            ['name' => 'contains O(n): in_array (strict)', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i): int {
                return in_array($i, $a, true) ? 1 : 0;
            }],
            ['name' => 'removeHead O(n): array_splice(0,1)', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i): void {
                array_splice($a, 0, 1);
            }],
        ],
    ],
    [
        'name' => 'LinkedList<int>',
        'mode' => 'sequential',
        'make' => static fn(): object => new LinkedList(),
        'phases' => [
            ['name' => 'build: addLast(n)', 'runs' => fn(int $n): int => $n, 'step' => static function (object $l, int $i): void {
                /** @var LinkedList $l */
                $l->addLast($i);
            }],
            ['name' => 'iteration: tam foreach (canli halka)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $l, int $i): int {
                /** @var LinkedList $l */
                $sum = 0;
                foreach ($l as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'reversed (closure uretici + countFn)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $l, int $i): int {
                /** @var LinkedList $l */
                $sum = 0;
                foreach ($l->reversed() as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'insertHead O(1): addFirst', 'runs' => fn(int $n): int => $n, 'step' => static function (object $l, int $i): void {
                /** @var LinkedList $l */
                $l->addFirst($i);
            }],
            ['name' => 'contains O(n): find', 'runs' => fn(int $n): int => $n, 'step' => static function (object $l, int $i): int {
                /** @var LinkedList $l */
                return $l->contains($i) ? 1 : 0;
            }],
            ['name' => 'removeHead O(1): removeFirst', 'runs' => fn(int $n): int => $n, 'step' => static function (object $l, int $i): void {
                /** @var LinkedList $l */
                $l->removeFirst();
            }],
        ],
    ],
];

// contains senaryosu: SEQUENTIAL mod. Faz 1 "build" = n eleman doldur
// (bilgi amaclI, karara girmez). Faz 2 "scan" = K adet TAM-SKAN tarama;
// sorgulanacak anahtar her zaman listenin SONUNDAN (en kotu hal: tarama
// neredeyse tam uzunlukta). O(1) hash vs O(n) linear farki net gorunur.
$CONTAIN_SCAN_K = 10;

$scenarios['contains']['workloads'] = [
    [
        'name' => 'Dictionary containsValue (O(n) tarama)',
        'mode' => 'sequential',
        'make' => static fn(): object => new Dictionary(),
        'phases' => [
            ['name' => 'build (addKeyValue n)', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$contIntKeys): void {
                /** @var Dictionary $d */
                $d->addKeyValue($contIntKeys[$i], $contIntKeys[$i]);
            }],
            ['name' => 'scan: containsValue (O(n), K=10 tarama)', 'runs' => fn(int $n): int => $CONTAIN_SCAN_K, 'step' => static function (object $d, int $i) use (&$contIntKeys, $CONTAIN_SCAN_K): int {
                // runs=K oldugu icin $i = 0..K-1; son eklenen K anahtardan
                // biri sorgulanir (en kotu hal: tarama neredeyse tam uzunlukta).
                /** @var Dictionary $d */
                return $d->containsValue($contIntKeys[count($contIntKeys) - $CONTAIN_SCAN_K + $i]) ? 1 : 0;
            }],
        ],
    ],
    [
        'name' => 'HashSet contains (O(1) hash)',
        'mode' => 'sequential',
        'make' => static fn(): object => new HashSet(),
        'phases' => [
            ['name' => 'build (add n)', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$contIntKeys): void {
                /** @var HashSet $s */
                $s->add($contIntKeys[$i]);
            }],
            ['name' => 'scan: contains (O(1), K=10 tarama)', 'runs' => fn(int $n): int => $CONTAIN_SCAN_K, 'step' => static function (object $s, int $i) use (&$contIntKeys, $CONTAIN_SCAN_K): int {
                // runs=K oldugu icin $i = 0..K-1; son eklenen K anahtardan
                // biri sorgulanir.
                /** @var HashSet $s */
                return $s->contains($contIntKeys[count($contIntKeys) - $CONTAIN_SCAN_K + $i]) ? 1 : 0;
            }],
        ],
    ],
    [
        'name' => 'ArrayList contains (indexOf, O(n))',
        'mode' => 'sequential',
        'make' => static fn(): object => new ArrayList(),
        'phases' => [
            ['name' => 'build (add n)', 'runs' => fn(int $n): int => $n, 'step' => static function (object $l, int $i) use (&$contIntKeys): void {
                /** @var ArrayList $l */
                $l->add($contIntKeys[$i]);
            }],
            ['name' => 'scan: contains (O(n), K=10 tarama)', 'runs' => fn(int $n): int => $CONTAIN_SCAN_K, 'step' => static function (object $l, int $i) use (&$contIntKeys, $CONTAIN_SCAN_K): int {
                // runs=K oldugu icin $i = 0..K-1; son eklenen K anahtardan
                // biri sorgulanir.
                /** @var ArrayList $l */
                return $l->contains($contIntKeys[count($contIntKeys) - $CONTAIN_SCAN_K + $i]) ? 1 : 0;
            }],
        ],
    ],
    [
        'name' => 'ArrayList asEnumerable()->containsItem (comparer: case-insens. str, O(n))',
        'mode' => 'sequential',
        'make' => static fn(): object => new ArrayList(),
        'phases' => [
            ['name' => 'build (str8 "User%04d")', 'runs' => fn(int $n): int => $n, 'step' => static function (object $l, int $i) use (&$contStr8Keys): void {
                /** @var ArrayList $l */
                $l->add('U' . substr($contStr8Keys[$i], 1));
            }],
            ['name' => 'scan: containsItem (comparer, O(n), K=10)', 'runs' => fn(int $n): int => $CONTAIN_SCAN_K, 'step' => static function (object $l, int $i) use (&$contStr8Keys, &$contCiComparer, $CONTAIN_SCAN_K): int {
                // runs=K oldugu icin $i = 0..K-1; kucuk harfli sorgu, buyuk
                // "User..." kayit -> tam tarama (case-insensitive comparer).
                /** @var ArrayList $l */
                return $l->asEnumerable()->containsItem($contStr8Keys[count($contStr8Keys) - $CONTAIN_SCAN_K + $i], $contCiComparer) ? 1 : 0;
            }],
        ],
    ],
    [
        'name' => 'PHP native in_array (strict, O(n))',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'build (append n)', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$contIntKeys): void {
                $a[] = $contIntKeys[$i];
            }],
            ['name' => 'scan: in_array (O(n), K=10 tarama)', 'runs' => fn(int $n): int => $CONTAIN_SCAN_K, 'step' => static function (array &$a, int $i) use (&$contIntKeys, $CONTAIN_SCAN_K): int {
                // runs=K oldugu icin $i = 0..K-1; son eklenen K anahtardan
                // biri sorgulanir.
                return in_array($contIntKeys[count($contIntKeys) - $CONTAIN_SCAN_K + $i], $a, true) ? 1 : 0;
            }],
        ],
    ],
];

$scenarios['hash']['workloads'] = [
    [
        'name' => 'hash int (getHashCodeObject)',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'hash n int', 'runs' => fn(int $n): int => $n, 'step' => static function ($c, int $i) use (&$hashIntKeys, &$hashEc): int {
                $h = $hashEc->getHashCodeObject($hashIntKeys[$i]);
                return $h >= 0 ? 1 : -1;
            }],
        ],
    ],
    [
        'name' => 'hash string str8 (getHashCodeObject)',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'hash n str8', 'runs' => fn(int $n): int => $n, 'step' => static function ($c, int $i) use (&$hashStr8Keys, &$hashEc): int {
                $h = $hashEc->getHashCodeObject($hashStr8Keys[$i]);
                return $h >= 0 ? 1 : -1;
            }],
        ],
    ],
    [
        'name' => 'hash float (getHashCodeObject)',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'hash n float', 'runs' => fn(int $n): int => $n, 'step' => static function ($c, int $i) use (&$hashFloatKeys, &$hashEc): int {
                $h = $hashEc->getHashCodeObject($hashFloatKeys[$i]);
                return $h >= 0 ? 1 : -1;
            }],
        ],
    ],
    [
        'name' => 'hash object (getHashCodeObject)',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'hash n object', 'runs' => fn(int $n): int => $n, 'step' => static function ($c, int $i) use (&$hashObjectKeys, &$hashEc): int {
                $h = $hashEc->getHashCodeObject($hashObjectKeys[$i]);
                return $h >= 0 ? 1 : -1;
            }],
        ],
    ],
];

// sorted (F.12): sirali native array motorunun maliyet haritasi.
// NOT: "build" fazi O(n^2) toplam is icerir (motorun bilincli maliyeti — D-E
// karari); n=100k'ta dakikalar surer (raporda bilgi amaclI). Churn K=2000 ile
// sinirli; kucuk-N churn ayri workload olarak 100k op olculur.
$SORTED_CHURN_K = 2000;

$scenarios['sorted']['workloads'] = [
    [
        'name' => 'SortedSet<int> (sirali native array + binary search)',
        'mode' => 'sequential',
        'make' => static fn(): object => new SortedSet(),
        'phases' => [
            ['name' => 'build: add (rastgele sira, O(n^2) toplam)', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$sortedShuffled): void {
                /** @var SortedSet $s */
                $s->add($sortedShuffled[$i]);
            }],
            ['name' => 'contains (binary search O(log n))', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$sortedShuffled): int {
                /** @var SortedSet $s */
                return $s->contains($sortedShuffled[$i]) ? 1 : 0;
            }],
            ['name' => 'add+remove churn (O(n) memmove, K=2000)', 'runs' => static fn(int $n): int => $SORTED_CHURN_K, 'step' => static function (object $s, int $i) use (&$sortedExtra): int {
                /** @var SortedSet $s */
                $v = $sortedExtra[$i % count($sortedExtra)];
                return (int) $s->addSet($v) + (int) $s->remove($v);
            }],
            ['name' => 'iteration: tam foreach (snapshot generator)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $s, int $i): int {
                /** @var SortedSet $s */
                $sum = 0;
                foreach ($s as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
        ],
    ],
    [
        'name' => 'SortedSet<int> ctor (sort-once, O(n log n))',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'ctor (rastgele sira n oge)', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$sortedShuffled): int {
                /** @var list<int> $sortedShuffled */
                $s = new SortedSet($sortedShuffled);
                return $s->count();
            }],
        ],
    ],
    [
        'name' => 'Native referans (siralı array + binary search)',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'build: append (rastgele sira)', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$sortedShuffled): void {
                $a[] = $sortedShuffled[$i];
            }],
            ['name' => 'sort (usort)', 'runs' => static fn(int $n): int => 1, 'step' => static function (array &$a, int $i): void {
                sort($a);
            }],
            ['name' => 'contains (binary search O(log n))', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$sortedShuffled): int {
                $v = $sortedShuffled[$i];
                $lo = 0;
                $hi = count($a) - 1;
                while ($lo <= $hi) {
                    $mid = ($lo + $hi) >> 1;
                    if ($a[$mid] === $v) {
                        return 1;
                    }
                    if ($a[$mid] < $v) {
                        $lo = $mid + 1;
                    } else {
                        $hi = $mid - 1;
                    }
                }
                return 0;
            }],
            ['name' => 'add+remove churn (splice, K=2000)', 'runs' => static fn(int $n): int => $SORTED_CHURN_K, 'step' => static function (array &$a, int $i) use (&$sortedExtra): int {
                $v = $sortedExtra[$i % count($sortedExtra)];
                $lo = 0;
                $hi = count($a) - 1;
                $pos = count($a);
                $found = false;
                while ($lo <= $hi) {
                    $mid = ($lo + $hi) >> 1;
                    if ($a[$mid] === $v) {
                        $pos = $mid;
                        $found = true;
                        break;
                    }
                    if ($a[$mid] < $v) {
                        $lo = $mid + 1;
                    } else {
                        $hi = $mid - 1;
                    }
                }
                if ($found) {
                    array_splice($a, $pos, 1);
                    return 1;
                }
                $lo = 0;
                $hi = count($a) - 1;
                while ($lo <= $hi) {
                    $mid = ($lo + $hi) >> 1;
                    if ($a[$mid] < $v) {
                        $lo = $mid + 1;
                    } else {
                        $hi = $mid - 1;
                    }
                }
                array_splice($a, $lo, 0, [$v]);
                return 2;
            }],
            ['name' => 'iteration: tam foreach (native)', 'runs' => static fn(int $n): int => 1, 'step' => static function (array &$a, int $i): int {
                $sum = 0;
                foreach ($a as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
        ],
    ],
    [
        'name' => 'SortedSet<int> kucuk-N churn (n=50 dolu, 100k op)',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'churn (add/remove/contains, K=100000)', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i): int {
                $s = new SortedSet(range(1, 50));
                $seed = 7;
                for ($k = 0; $k < 100000; $k++) {
                    $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
                    $r = intdiv($seed, 1048576) % 3;
                    if ($r === 0) {
                        $s->add(100 + (($seed >> 8) % 200));
                    } elseif ($r === 1) {
                        $s->remove(1 + (($seed >> 4) % 55));
                    } else {
                        $s->contains($seed % 300);
                    }
                }
                return $s->count();
            }],
        ],
    ],
];

// sorteddict (F.12b): SortedDictionary — SortedSet ile AYNI motor (iki paralel
// array + binary search). KACIS VALFI: motor F.12'de kanitlandi; burada amac
// yalnizca goreli esik teyidi — SortedDictionary, SortedSet ile ayni hiz
// sinifinda olmali (2x memmove sabit carpani hariç). Agir build (O(n^2))
// tekrarlanmaz; ctor sort-once + contains + churn + iteration yeterli.
$SD_CHURN_K = 2000;

$scenarios['sorteddict']['defaultN'] = 100000;
$scenarios['sorteddict']['workloads'] = [
    [
        'name' => 'SortedDictionary<int> ctor (sort-once, O(n log n))',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'ctor (rastgele sira n oge)', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$sdShuffled): int {
                /** @var list<int> $sdShuffled */
                $d = new SortedDictionary(array_combine($sdShuffled, $sdShuffled));
                return $d->count();
            }],
        ],
    ],
    [
        // KURULUM NOTU: koleksiyon `make`'TE ctor sort-once ile doldurulur
        // (O(n log n)); ayri bir O(n^2) 'build' fazi OLCULMEZ — motor F.12'de
        // kanitlandi, burada amac yalnizca goreli kacis valfi teyidi.
        'name' => 'SortedDictionary<int> (sirali native array + binary search)',
        'mode' => 'sequential',
        'make' => static function () use (&$sdShuffled): object {
            /** @var list<int> $sdShuffled */
            return new SortedDictionary(array_combine($sdShuffled, $sdShuffled));
        },
        'phases' => [
            ['name' => 'contains (binary search O(log n))', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$sdShuffled): int {
                /** @var SortedDictionary $d */
                return $d->containsKey($sdShuffled[$i]) ? 1 : 0;
            }],
            ['name' => 'add+remove churn (2x memmove, K=2000)', 'runs' => static fn(int $n): int => $SD_CHURN_K, 'step' => static function (object $d, int $i) use (&$sdExtra): int {
                /** @var SortedDictionary $d */
                $v = $sdExtra[$i % count($sdExtra)];
                $d->addKeyValue($v, $v);
                return (int) $d->removeByKey($v);
            }],
            ['name' => 'iteration: tam foreach (snapshot generator)', 'runs' => static fn(int $n): int => 1, 'step' => static function (object $d, int $i): int {
                /** @var SortedDictionary $d */
                $sum = 0;
                foreach ($d as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
        ],
    ],
    [
        'name' => 'Native referans (siralı keys + parallel values + binary search)',
        'mode' => 'sequential',
        'make' => static function () use (&$sdShuffled, &$sdValues): array {
            /** @var list<int> $sdShuffled */
            $a = $sdShuffled;
            sort($a);
            $sdValues = $a; // _keys ile hizali paralel deger listesi
            return $a;
        },
        'phases' => [
            ['name' => 'contains (binary search O(log n))', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$sdShuffled): int {
                $v = $sdShuffled[$i];
                $lo = 0;
                $hi = count($a) - 1;
                while ($lo <= $hi) {
                    $mid = ($lo + $hi) >> 1;
                    if ($a[$mid] === $v) {
                        return 1;
                    }
                    if ($a[$mid] < $v) {
                        $lo = $mid + 1;
                    } else {
                        $hi = $mid - 1;
                    }
                }
                return 0;
            }],
            ['name' => 'add+remove churn (2x splice, K=2000)', 'runs' => static fn(int $n): int => $SD_CHURN_K, 'step' => static function (array &$a, int $i) use (&$sdExtra, &$sdValues): int {
                $v = $sdExtra[$i % count($sdExtra)];
                $lo = 0;
                $hi = count($a) - 1;
                while ($lo <= $hi) {
                    $mid = ($lo + $hi) >> 1;
                    if ($a[$mid] === $v) {
                        array_splice($a, $mid, 1);
                        array_splice($sdValues, $mid, 1);
                        return 1;
                    }
                    if ($a[$mid] < $v) {
                        $lo = $mid + 1;
                    } else {
                        $hi = $mid - 1;
                    }
                }
                array_splice($a, $lo, 0, [$v]);
                array_splice($sdValues, $lo, 0, [$v]);
                return 2;
            }],
            ['name' => 'iteration: tam foreach (native)', 'runs' => static fn(int $n): int => 1, 'step' => static function (array &$a, int $i): int {
                $sum = 0;
                foreach ($a as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
        ],
    ],
];

// orderedset (F.13): hash index + slot native array motoru.
// KACIS VALFI (F.12b esikleri tasinir):
//   (1) OrderedSet, HashSet ile ayni hiz sinifinda olmali (slot katmaninin
//       ek maliyeti kucuk sabit carpan olmali — iki native array yazimi).
//   (2) churn'da native referansi ($a[$k]=true) 3x'ten fazla gecmemeli.
// Agir O(n^2) build YOK (motor hash tabanli, add O(1)); add/contains/remove
// uclusu + tam foreach + churn + ctor olculur.
$OS_CHURN_K = 2000;

$scenarios['orderedset']['workloads'] = [
    [
        'name' => 'OrderedSet<int> (hash index + slot native array)',
        'mode' => 'sequential',
        'make' => static fn(): object => new OrderedSet(),
        'phases' => [
            ['name' => 'add', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osIntKeys): void {
                /** @var OrderedSet<int> $s */
                $s->add($osIntKeys[$i]);
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osIntKeys): int {
                /** @var OrderedSet<int> $s */
                return $s->contains($osIntKeys[$i]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osIntKeys): int {
                /** @var OrderedSet<int> $s */
                return (int) $s->remove($osIntKeys[$i]);
            }],
        ],
    ],
    [
        'name' => 'HashSet<int> (referans: slot katmani YOK)',
        'mode' => 'sequential',
        'make' => static fn(): object => new HashSet(),
        'phases' => [
            ['name' => 'add', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osIntKeys): void {
                /** @var HashSet<int> $s */
                $s->add($osIntKeys[$i]);
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osIntKeys): int {
                /** @var HashSet<int> $s */
                return $s->contains($osIntKeys[$i]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osIntKeys): int {
                /** @var HashSet<int> $s */
                return (int) $s->remove($osIntKeys[$i]);
            }],
        ],
    ],
    [
        'name' => 'PHP native array<int,true> (referans: PHP kendi ekleme sirasi)',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'add', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$osIntKeys): void {
                $a[$osIntKeys[$i]] = true;
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$osIntKeys): int {
                return isset($a[$osIntKeys[$i]]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$osIntKeys): int {
                $hit = isset($a[$osIntKeys[$i]]);
                unset($a[$osIntKeys[$i]]);
                return (int) $hit;
            }],
        ],
    ],
    [
        'name' => 'OrderedSet<str8> (hash index + slot native array)',
        'mode' => 'sequential',
        'make' => static fn(): object => new OrderedSet(),
        'phases' => [
            ['name' => 'add', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osStr8Keys): void {
                /** @var OrderedSet<string> $s */
                $s->add($osStr8Keys[$i]);
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osStr8Keys): int {
                /** @var OrderedSet<string> $s */
                return $s->contains($osStr8Keys[$i]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osStr8Keys): int {
                /** @var OrderedSet<string> $s */
                return (int) $s->remove($osStr8Keys[$i]);
            }],
        ],
    ],
    [
        'name' => 'HashSet<str8> (referans)',
        'mode' => 'sequential',
        'make' => static fn(): object => new HashSet(),
        'phases' => [
            ['name' => 'add', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osStr8Keys): void {
                /** @var HashSet<string> $s */
                $s->add($osStr8Keys[$i]);
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osStr8Keys): int {
                /** @var HashSet<string> $s */
                return $s->contains($osStr8Keys[$i]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $s, int $i) use (&$osStr8Keys): int {
                /** @var HashSet<string> $s */
                return (int) $s->remove($osStr8Keys[$i]);
            }],
        ],
    ],
    [
        'name' => 'PHP native array<str8,true> (referans)',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'add', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$osStr8Keys): void {
                $a[$osStr8Keys[$i]] = true;
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$osStr8Keys): int {
                return isset($a[$osStr8Keys[$i]]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$osStr8Keys): int {
                $hit = isset($a[$osStr8Keys[$i]]);
                unset($a[$osStr8Keys[$i]]);
                return (int) $hit;
            }],
        ],
    ],
    [
        // independent: her faz kendi 100k'lik koleksiyonunu kendisi kurar
        // (fazlar farkli tipler; make null — ctor workload deseni).
        // OLCUM NOTU (A isi, 27.10): adim ici ctor ile koleksiyon KURULUR —
        // sure ctor + foreach TOPLAMIDIR (ayrica ctor fazinda tek basina
        // olculuyor). dict/set/list senaryolarindan fark: orada iteration
        // sequential workload icinde, koleksiyon dolu halde olculur.
        'name' => 'iteration: tam foreach (n=100k dolu, her faz kendi koleksiyonu)',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'OrderedSet foreach (snapshot generator)', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$osIntKeys): int {
                /** @var list<int> $osIntKeys */
                $s = new OrderedSet($osIntKeys);
                $sum = 0;
                foreach ($s as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'HashSet foreach', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$osIntKeys): int {
                /** @var list<int> $osIntKeys */
                $s = new HashSet($osIntKeys);
                $sum = 0;
                foreach ($s as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'native array foreach', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$osIntKeys): int {
                /** @var list<int> $osIntKeys */
                $sum = 0;
                foreach ($osIntKeys as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
        ],
    ],
    [
        'name' => 'churn: OrderedSet add+remove (K=2000, 100k dolu)',
        'mode' => 'sequential',
        'make' => static function () use (&$osIntKeys): object {
            /** @var list<int> $osIntKeys */
            return new OrderedSet($osIntKeys);
        },
        'phases' => [
            ['name' => 'OrderedSet add+remove churn', 'runs' => static fn(int $n): int => $OS_CHURN_K, 'step' => static function (object $s, int $i) use (&$osExtra): int {
                /** @var OrderedSet<int> $s */
                $v = $osExtra[$i % count($osExtra)];
                return (int) $s->add($v) + (int) $s->remove($v);
            }],
        ],
    ],
    [
        'name' => 'churn: native array referans (K=2000, 100k dolu)',
        'mode' => 'sequential',
        'make' => static function () use (&$osIntKeys): array {
            /** @var list<int> $osIntKeys */
            $a = [];
            foreach ($osIntKeys as $k) {
                $a[$k] = true;
            }
            return $a;
        },
        'phases' => [
            ['name' => 'native add+remove churn', 'runs' => static fn(int $n): int => $OS_CHURN_K, 'step' => static function (array &$a, int $i) use (&$osExtra): int {
                $v = $osExtra[$i % count($osExtra)];
                $hit = isset($a[$v]);
                $a[$v] = true;
                unset($a[$v]);
                return (int) $hit;
            }],
        ],
    ],
    [
        'name' => 'churn: HashSet (K=2000, 100k dolu)',
        'mode' => 'sequential',
        'make' => static function () use (&$osIntKeys): object {
            /** @var list<int> $osIntKeys */
            return new HashSet($osIntKeys);
        },
        'phases' => [
            ['name' => 'HashSet add+remove churn', 'runs' => static fn(int $n): int => $OS_CHURN_K, 'step' => static function (object $s, int $i) use (&$osExtra): int {
                /** @var HashSet<int> $s */
                $v = $osExtra[$i % count($osExtra)];
                return (int) $s->add($v) + (int) $s->remove($v);
            }],
        ],
    ],
    [
        'name' => 'ctor (iterable, n oge — tek gecis)',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'OrderedSet ctor', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$osIntKeys): int {
                /** @var list<int> $osIntKeys */
                $s = new OrderedSet($osIntKeys);
                return $s->count();
            }],
            ['name' => 'HashSet ctor', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$osIntKeys): int {
                /** @var list<int> $osIntKeys */
                $s = new HashSet($osIntKeys);
                return $s->count();
            }],
        ],
    ],
];

// ordereddict (F.14): hash index + slot SoA motoru (OrderedSet motorunun
// sozluk versiyonu — uc tablo: _index + _slotKeys + _slotValues).
// KACIS VALFI (F.13 esikleri tasinir):
//   (1) OrderedDictionary, Dictionary (hash, sirasiz) ile ayni hiz sinifinda
//       olmali (slot katmaninin ek maliyeti kucuk sabit carpan).
//   (2) churn'da native referansi (assoc array) 3x'ten fazla gecmemeli.
// Agir O(n^2) build YOK (motor hash tabanli, add O(1)); add/contains/remove
// uclusu + tam foreach + churn + ctor + overwrite olculur.
$OD_CHURN_K = 2000;

$scenarios['ordereddict']['workloads'] = [
    [
        'name' => 'OrderedDictionary<int> (hash index + slot SoA)',
        'mode' => 'sequential',
        'make' => static fn(): object => new OrderedDictionary(),
        'phases' => [
            ['name' => 'insert', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odIntKeys): void {
                /** @var OrderedDictionary<int, int> $d */
                $d->addKeyValue($odIntKeys[$i], $i);
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odIntKeys): int {
                /** @var OrderedDictionary<int, int> $d */
                return $d->containsKey($odIntKeys[$i]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odIntKeys): int {
                /** @var OrderedDictionary<int, int> $d */
                return (int) $d->removeByKey($odIntKeys[$i]);
            }],
        ],
    ],
    [
        'name' => 'Dictionary<int> (referans: slot katmani YOK)',
        'mode' => 'sequential',
        'make' => static fn(): object => new Dictionary(),
        'phases' => [
            ['name' => 'insert', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odIntKeys): void {
                /** @var Dictionary<int, int> $d */
                $d->addKeyValue($odIntKeys[$i], $i);
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odIntKeys): int {
                /** @var Dictionary<int, int> $d */
                return $d->containsKey($odIntKeys[$i]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odIntKeys): int {
                /** @var Dictionary<int, int> $d */
                return (int) $d->removeByKey($odIntKeys[$i]);
            }],
        ],
    ],
    [
        'name' => 'PHP native array<int> (referans: PHP kendi ekleme sirasi)',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'insert', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$odIntKeys): void {
                $a[$odIntKeys[$i]] = $i;
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$odIntKeys): int {
                return isset($a[$odIntKeys[$i]]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$odIntKeys): int {
                $hit = isset($a[$odIntKeys[$i]]);
                unset($a[$odIntKeys[$i]]);
                return (int) $hit;
            }],
        ],
    ],
    [
        'name' => 'OrderedDictionary<str8> (hash index + slot SoA)',
        'mode' => 'sequential',
        'make' => static fn(): object => new OrderedDictionary(),
        'phases' => [
            ['name' => 'insert', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odStr8Keys): void {
                /** @var OrderedDictionary<string, int> $d */
                $d->addKeyValue($odStr8Keys[$i], $i);
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odStr8Keys): int {
                /** @var OrderedDictionary<string, int> $d */
                return $d->containsKey($odStr8Keys[$i]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odStr8Keys): int {
                /** @var OrderedDictionary<string, int> $d */
                return (int) $d->removeByKey($odStr8Keys[$i]);
            }],
        ],
    ],
    [
        'name' => 'Dictionary<str8> (referans)',
        'mode' => 'sequential',
        'make' => static fn(): object => new Dictionary(),
        'phases' => [
            ['name' => 'insert', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odStr8Keys): void {
                /** @var Dictionary<string, int> $d */
                $d->addKeyValue($odStr8Keys[$i], $i);
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odStr8Keys): int {
                /** @var Dictionary<string, int> $d */
                return $d->containsKey($odStr8Keys[$i]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odStr8Keys): int {
                /** @var Dictionary<string, int> $d */
                return (int) $d->removeByKey($odStr8Keys[$i]);
            }],
        ],
    ],
    [
        'name' => 'PHP native array<str8> (referans)',
        'mode' => 'sequential',
        'make' => static fn(): array => [],
        'phases' => [
            ['name' => 'insert', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$odStr8Keys): void {
                $a[$odStr8Keys[$i]] = $i;
            }],
            ['name' => 'contains', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$odStr8Keys): int {
                return isset($a[$odStr8Keys[$i]]) ? 1 : 0;
            }],
            ['name' => 'remove', 'runs' => fn(int $n): int => $n, 'step' => static function (array &$a, int $i) use (&$odStr8Keys): int {
                $hit = isset($a[$odStr8Keys[$i]]);
                unset($a[$odStr8Keys[$i]]);
                return (int) $hit;
            }],
        ],
    ],
    [
        // independent: her faz kendi 100k'lik koleksiyonunu kendisi kurar.
        // OLCUM NOTU (A isi, 27.10): adim ici ctor ile koleksiyon KURULUR —
        // sure ctor + foreach TOPLAMIDIR (ayrica ctor fazinda tek basina
        // olculuyor). dict/set/list senaryolarindan fark: orada iteration
        // sequential workload icinde, koleksiyon dolu halde olculur.
        'name' => 'iteration: tam foreach (n=100k dolu, her faz kendi koleksiyonu)',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'OrderedDictionary foreach (snapshot generator)', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$odIntKeys): int {
                /** @var list<int> $odIntKeys */
                $d = new OrderedDictionary(array_combine($odIntKeys, $odIntKeys));
                $sum = 0;
                foreach ($d as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'Dictionary foreach', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$odIntKeys): int {
                /** @var list<int> $odIntKeys */
                $d = new Dictionary(array_combine($odIntKeys, $odIntKeys));
                $sum = 0;
                foreach ($d as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
            ['name' => 'native array foreach', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$odIntKeys): int {
                /** @var list<int> $odIntKeys */
                $a = array_combine($odIntKeys, $odIntKeys);
                $sum = 0;
                foreach ($a as $v) {
                    $sum += $v;
                }
                return $sum;
            }],
        ],
    ],
    [
        'name' => 'overwrite: mevcut anahtara deger yazimi (K-4, n adim)',
        'mode' => 'sequential',
        'make' => static function () use (&$odIntKeys): object {
            /** @var list<int> $odIntKeys */
            return new OrderedDictionary(array_combine($odIntKeys, $odIntKeys));
        },
        'phases' => [
            ['name' => 'OrderedDictionary overwrite', 'runs' => fn(int $n): int => $n, 'step' => static function (object $d, int $i) use (&$odIntKeys): void {
                /** @var OrderedDictionary<int, int> $d */
                $d[$odIntKeys[$i]] = $i + 1;
            }],
        ],
    ],
    [
        'name' => 'churn: OrderedDictionary add+remove (K=2000, 100k dolu)',
        'mode' => 'sequential',
        'make' => static function () use (&$odIntKeys): object {
            /** @var list<int> $odIntKeys */
            return new OrderedDictionary(array_combine($odIntKeys, $odIntKeys));
        },
        'phases' => [
            ['name' => 'OrderedDictionary add+remove churn', 'runs' => static fn(int $n): int => $OD_CHURN_K, 'step' => static function (object $d, int $i) use (&$odExtra): int {
                /** @var OrderedDictionary<int, int> $d */
                $v = $odExtra[$i % count($odExtra)];
                $d->addKeyValue($v, $v);
                return (int) $d->removeByKey($v);
            }],
        ],
    ],
    [
        'name' => 'churn: native array referans (K=2000, 100k dolu)',
        'mode' => 'sequential',
        'make' => static function () use (&$odIntKeys): array {
            /** @var list<int> $odIntKeys */
            return array_combine($odIntKeys, $odIntKeys);
        },
        'phases' => [
            ['name' => 'native add+remove churn', 'runs' => static fn(int $n): int => $OD_CHURN_K, 'step' => static function (array &$a, int $i) use (&$odExtra): int {
                $v = $odExtra[$i % count($odExtra)];
                $hit = isset($a[$v]);
                $a[$v] = $v;
                unset($a[$v]);
                return (int) $hit;
            }],
        ],
    ],
    [
        'name' => 'churn: Dictionary (K=2000, 100k dolu)',
        'mode' => 'sequential',
        'make' => static function () use (&$odIntKeys): object {
            /** @var list<int> $odIntKeys */
            return new Dictionary(array_combine($odIntKeys, $odIntKeys));
        },
        'phases' => [
            ['name' => 'Dictionary add+remove churn', 'runs' => static fn(int $n): int => $OD_CHURN_K, 'step' => static function (object $d, int $i) use (&$odExtra): int {
                /** @var Dictionary<int, int> $d */
                $v = $odExtra[$i % count($odExtra)];
                $d->addKeyValue($v, $v);
                return (int) $d->removeByKey($v);
            }],
        ],
    ],
    [
        'name' => 'ctor (iterable, n oge — tek gecis)',
        'mode' => 'independent',
        'make' => static fn(): null => null,
        'phases' => [
            ['name' => 'OrderedDictionary ctor', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$odIntKeys): int {
                /** @var list<int> $odIntKeys */
                $d = new OrderedDictionary(array_combine($odIntKeys, $odIntKeys));
                return $d->count();
            }],
            ['name' => 'Dictionary ctor', 'runs' => static fn(int $n): int => 1, 'step' => static function ($c, int $i) use (&$odIntKeys): int {
                /** @var list<int> $odIntKeys */
                $d = new Dictionary(array_combine($odIntKeys, $odIntKeys));
                return $d->count();
            }],
        ],
    ],
];

// Senaryo filtresi.
if ($scenarioArg !== 'all') {
    if (!isset($scenarios[$scenarioArg])) {
        fwrite(STDERR, 'Bilinmeyen senaryo: ' . $scenarioArg . ' (secenekler: ' . implode(', ', array_keys($scenarios)) . ", all)\n");
        exit(2);
    }
    $scenarios = array($scenarioArg => $scenarios[$scenarioArg]);
}

#endregion senaryo tanimlari

#region olcum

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

/**
 * Tek faz olculumu: step'i $runs kez calistirir.
 *
 * @param object|array|null $coll
 */
function runPhase(&$coll, callable $step, int $runs, int &$sink): float
{
    $t0 = hrtime(true);
    for ($i = 0; $i < $runs; $i++) {
        $r = $step($coll, $i);
        if (is_int($r)) {
            $sink += $r;
        } elseif (is_bool($r)) {
            $sink += (int) $r;
        }
    }
    return (hrtime(true) - $t0) / 1e6;
}

$opcacheState = (int) ini_get('opcache.enable_cli') === 1 ? 'acik' : 'kapali';

ob_start();

echo "== GekCollections benchmark ==\n";
echo 'PHP        : ' . PHP_VERSION . "\n";
echo 'OS         : ' . PHP_OS . "\n";
echo 'opcache_cli: ' . $opcacheState . " (siniflar warmup'ta yuklenir; olculen is saf runtime)\n";
echo "Kural      : MUTLAK rakamlar platformlar arasi karsilastirilMAZ; karar ayni platformdaki goreli siraya goredir.\n";
echo "Modlar     : sequential (bir turda fazlar sirayla) | independent (her faz taze koleksiyon).\n\n";

$sink = 0;
$ciComparer = new class implements EqualityComparerInterface
{
    public function equalsObjects(mixed $x, mixed $y): bool
    {
        return is_string($x) && is_string($y) && strcasecmp($x, $y) === 0;
    }

    public function getHashCodeObject(mixed $obj): int
    {
        // ArrayList asEnumerable()->containsItem yolu hash kullanmaz; bu sadece
        // arayuz doldurmacasi.
        return is_string($obj) ? crc32(mb_strtolower($obj)) : 0;
    }

    public function equals(mixed $other): bool
    {
        return $other instanceof self;
    }

    public function __invoke(mixed $x, mixed $y): bool
    {
        return $this->equalsObjects($x, $y);
    }

    public function getHashCode(): int
    {
        return 0;
    }
};

foreach ($scenarios as $scenario => $def) {
    $n = $nOverride > 0 ? $nOverride : (int) $def['defaultN'];

    // Senaryo verileri (once, olculu disinda).
    if ($scenario === 'dict') {
        $dictIntKeys = buildIntKeys($n);
        $dictStr8Keys = buildStr8Keys($n);
    } elseif ($scenario === 'set') {
        $setIntKeys = buildIntKeys($n);
        $setStr8Keys = buildStr8Keys($n);
    } elseif ($scenario === 'list') {
        // list verileri step icinde $i'den uretilir (ayri dizi gerekmez).
    } elseif ($scenario === 'contains') {
        $contIntKeys = buildIntKeys($n);
        $contStr8Keys = buildStr8Keys($n);
        $contCiComparer = $ciComparer;
    } elseif ($scenario === 'hash') {
        $hashIntKeys = buildIntKeys($n);
        $hashStr8Keys = buildStr8Keys($n);
        $hashFloatKeys = buildFloatKeys($n);
        $hashObjectKeys = buildObjectKeys($n);
        $hashEc = EqualityComparer::Default();
    } elseif ($scenario === 'sorted') {
        $sortedIntKeys = buildIntKeys($n);
        $sortedShuffled = $sortedIntKeys;
        shuffle($sortedShuffled); // rastgele sira (worst-case egimi)
        $sortedExtra = range($n, 2 * $n - 1); // churn: set'te olmayan yeni degerler
        shuffle($sortedExtra);
    } elseif ($scenario === 'orderedset') {
        $osIntKeys = buildIntKeys($n);
        $osStr8Keys = buildStr8Keys($n);
        $osExtra = range($n, 2 * $n - 1); // churn: set'te olmayan yeni degerler
        shuffle($osExtra);
    } elseif ($scenario === 'sorteddict') {
        $sdIntKeys = buildIntKeys($n);
        $sdShuffled = $sdIntKeys;
        shuffle($sdShuffled); // rastgele sira (ctor sort-once girdisi)
        $sdExtra = range($n, 2 * $n - 1); // churn: sozlukte olmayan yeni anahtarlar
        shuffle($sdExtra);
        $sdValues = []; // native referans: _keys ile hizali paralel deger listesi
    } elseif ($scenario === 'ordereddict') {
        $odIntKeys = buildIntKeys($n);
        $odStr8Keys = buildStr8Keys($n);
        $odExtra = range($n, 2 * $n - 1); // churn: sozlukte olmayan yeni anahtarlar
        shuffle($odExtra);
    }

    echo '=== senaryo: ' . $scenario . ' | n=' . $n . ' | iterations=' . $iterations . ' | warmup=1 ===' . "\n";

    foreach ($def['workloads'] as $w) {
        $phaseNames = array_map(static fn(array $p): string => $p['name'], $w['phases']);
        /** @var array<string, list<float>> $phaseMs */
        $phaseMs = array_fill_keys($phaseNames, []);

        if ($w['mode'] === 'sequential') {
            // Warmup: bir tam tur atilir (siniflar yuklenir, olculmez).
            $warm = ($w['make'])();
            foreach ($w['phases'] as $p) {
                runPhase($warm, $p['step'], (int) $p['runs']($n), $sink);
            }
            for ($it = 0; $it < $iterations; $it++) {
                $coll = ($w['make'])();
                foreach ($w['phases'] as $p) {
                    $phaseMs[$p['name']][] = runPhase($coll, $p['step'], (int) $p['runs']($n), $sink);
                }
            }
        } else {
            // independent: her faz kendi taze koleksiyonuyla.
            foreach ($w['phases'] as $p) {
                $warm = ($w['make'])();
                runPhase($warm, $p['step'], (int) $p['runs']($n), $sink);
                for ($it = 0; $it < $iterations; $it++) {
                    $coll = ($w['make'])();
                    $phaseMs[$p['name']][] = runPhase($coll, $p['step'], (int) $p['runs']($n), $sink);
                }
            }
        }

        printf("  %s\n", $w['name']);
        foreach ($phaseNames as $pn) {
            printf("    %-34s %s\n", $pn . ':', fmt($phaseMs[$pn]));
        }
    }

    // orderedset senaryosu: bellek profili (olculu disinda, tek sefer).
    // OLCULEN GERCEK (F.13, 2026-10-12, n=100k int): OrderedSet = HashSet'in
    // TAM 2.0x'i (Win 83.9/41.9, Linux 42.0/21.0 B/oge). Neden 2x: motor IKI
    // native hash table tasir — _index (hash->slotKey) + _slots (slotKey->oge,
    // sira kaynagi). Bu, "ekleme sirasi koruyan hash set" icinin KACINILMAZ
    // bedelidir; sirayi tutan ikinci bir yapidir. Karsilastirma: node tabanli
    // alternatif desen 188 B/oge olculmustu (HashSet'in ~4.5x'i) — slot deseni
    // ona gore %55 ucuz (K-1 kararinin gercek gerekcesi bellek ORANI degil,
    // node'a gore mutlak tasarruf + COW clone + 2x hiz).
    if ($scenario === 'orderedset') {
        $memOf = static function (callable $make) use ($n): float {
            gc_collect_cycles();
            $base = memory_get_usage();
            $keep = $make();
            $used = memory_get_usage() - $base;
            unset($keep);
            gc_collect_cycles();
            return $used / max(1, $n);
        };
        echo '  Bellek profili (N=' . $n . ', int uyeler, B/oge):' . "\n";
        printf("    %-14s %7.1f B/oge\n", 'OrderedSet:', $memOf(static function () use (&$osIntKeys): OrderedSet {
            /** @var list<int> $osIntKeys */
            return new OrderedSet($osIntKeys);
        }));
        printf("    %-14s %7.1f B/oge\n", 'HashSet:', $memOf(static function () use (&$osIntKeys): HashSet {
            /** @var list<int> $osIntKeys */
            return new HashSet($osIntKeys);
        }));
        printf("    %-14s %7.1f B/oge\n", 'native:', $memOf(static function () use (&$osIntKeys): array {
            /** @var list<int> $osIntKeys */
            $a = [];
            foreach ($osIntKeys as $k) {
                $a[$k] = true;
            }
            return $a;
        }));
        echo "\n";
    }

    // ordereddict senaryosu: bellek profili (olculu disinda, tek sefer).
    // F.14 K-1 on-olcumu (workspace/f14_motor_ab.php): Aday A (SoA) int
    // 126,0 B/oge — Aday B (pair) 300,1 (2,4×) → A secildi. Uc tablo
    // (_index + _slotKeys + _slotValues) = Dictionary'nin ~2 katina yakin;
    // kacilmaz bedel: sira + anahtar + deger uc bilgi.
    if ($scenario === 'ordereddict') {
        $memOfOd = static function (callable $make) use ($n): float {
            gc_collect_cycles();
            $base = memory_get_usage();
            $keep = $make();
            $used = memory_get_usage() - $base;
            unset($keep);
            gc_collect_cycles();
            return $used / max(1, $n);
        };
        echo '  Bellek profili (N=' . $n . ', int anahtar/deger, B/oge):' . "\n";
        printf("    %-18s %7.1f B/oge\n", 'OrderedDictionary:', $memOfOd(static function () use (&$odIntKeys): OrderedDictionary {
            /** @var list<int> $odIntKeys */
            return new OrderedDictionary(array_combine($odIntKeys, $odIntKeys));
        }));
        printf("    %-18s %7.1f B/oge\n", 'Dictionary:', $memOfOd(static function () use (&$odIntKeys): Dictionary {
            /** @var list<int> $odIntKeys */
            return new Dictionary(array_combine($odIntKeys, $odIntKeys));
        }));
        printf("    %-18s %7.1f B/oge\n", 'native:', $memOfOd(static function () use (&$odIntKeys): array {
            /** @var list<int> $odIntKeys */
            return array_combine($odIntKeys, $odIntKeys);
        }));
        echo "\n";
    }

    // hash senaryosu: carpisma profili (olculu disinda, tek sefer).
    if ($scenario === 'hash') {
        $profiles = [
            'int' => $hashIntKeys,
            'string str8' => $hashStr8Keys,
            'float' => $hashFloatKeys,
            'object' => $hashObjectKeys,
        ];
        echo '  Carpisma profili (N=' . $n . ', DefaultEqualityComparer 63-bit maske):' . "\n";
        foreach ($profiles as $label => $keys) {
            $seen = [];
            $maxChain = 0;
            foreach ($keys as $k) {
                $h = $hashEc->getHashCodeObject($k);
                $seen[$h] = ($seen[$h] ?? 0) + 1;
                if ($seen[$h] > $maxChain) {
                    $maxChain = $seen[$h];
                }
            }
            printf("    %-14s farkli hash: %-8d max zincir: %d\n", $label . ':', count($seen), $maxChain);
        }
        echo "\n";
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
