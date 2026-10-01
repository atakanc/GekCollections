<?php

declare(strict_types=1);

/**
 * flow-check.php — Kalici tip-akisi muhafizi.
 *
 * tests/FlowProbes/ dizinini ayri bir PHPStan config'i (phpstan-flow.neon,
 * level 8) ile analiz eder ve IKI yonlu assert uygular:
 *
 *   [1] EKSIK HATA : probe'daki her `@flow-expect <etiket>` en az bir hatayla
 *                    karsilanmali. Karsilanmazsa -> tip akisi cozulmus (ghost
 *                    cagrisi artik hata uretmeyecek kadar 'mixed'e dustu).
 *
 *   [2] BEKLENMEYEN: raporlanan her hata bir `@flow-expect` etiketiyle
 *                    aciklanabilmeli. Aciklanamazsa -> asiri daralma ya da
 *                    beklenmeyen tip kirilmasi.
 *
 * Cikis kodu: 0 = muhafiz yesil, 1 = kirmizi (regresyon).
 *
 * Kullanim:  composer flow:check     (veya  php tools/flow-check.php)
 */

chdir(dirname(__DIR__)); // proje koku (tools/ un bir ustu)

$probeDir   = 'tests/FlowProbes';
$configFile = 'phpstan-flow.neon';
$reportFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gek-flow-report.json';
$probeFile  = $probeDir . '/TypeFlowProbe.php';
if (!is_file($probeFile) || !is_file($configFile)) {
    fwrite(STDERR, "Probe veya config bulunamadi ($probeFile / $configFile)\n");
    exit(1);
}

// --- 1) Probe'daki @flow-expect etiketlerini topla --------------------------

$probeSrc = (string) file_get_contents($probeFile);
$expects  = [];
// Yalnizca kendi basina satir olan `// @flow-expect <etiket>` yorumlarini
// yakala; docblock prosasindaki (`Her @flow-expect etiketi ...`, `... bir
// @flow-expect ile ...`) gecisler etiket SAYILMAZ. Aksi halde turkce
// kelimeler (`etiketi`, `ile`) sahte beklenen-etiket olarak sizerdi.
$tagRe = '/^[ \t]*\/\/[ \t]*@flow-expect[ \t]+([A-Za-z0-9_]+)[ \t]*\r?$/m';
if (preg_match_all($tagRe, $probeSrc, $m)) {
    $expects = array_values(array_unique($m[1]));
}

if ($expects === []) {
    fwrite(STDERR, "Probe'da hic @flow-expect etiketi yok; muhafiz anlamsiz.\n");
    exit(1);
}

// --- 2) PHPStan'i yalnizca probe dizini uzerinde calistir -------------------

if (is_file($reportFile)) {
    @unlink($reportFile);
}

$binary = 'vendor/bin/phpstan';

// PHPStan 2.x'te `-o` secenegi yok; JSON stdout'a yazilir. exitCode:
//   0 = hata yok, 1 = hata var (bizde ghost hatalari BEKLIYORUZ), >=2 = calisma hatasi.
$cmd = sprintf(
    'php -d memory_limit=1G %s analyse %s -c %s --error-format=json --no-progress --autoload-file vendor/autoload.php',
    $binary,
    $probeDir,
    $configFile
);

exec($cmd, $outLines, $exitCode);

if ($exitCode >= 2) {
    fwrite(STDERR, "PHPStan calistirilamadi (exit=$exitCode). Cikti:\n"
        . implode("\n", $outLines) . "\n");
    exit(1);
}

// stdout'da tek JSON blogu bulunur; oncesi/sonrasi bilgi satirlarini at.
$json   = '';
foreach ($outLines as $line) {
    $line = trim($line);
    if ($line !== '' && ($line[0] === '{')) {
        $json = $line;
        break;
    }
}

$report = $json === '' ? null : json_decode($json, true);

if (!is_array($report)) {
    fwrite(STDERR, "PHPStan JSON raporu cozumlenemedi (exit=$exitCode). Ham cikti:\n"
        . implode("\n", $outLines) . "\n");
    exit(1);
}

// --- 3) Raporlanan hatalari topla --------------------------------------------

$reported = [];
foreach ($report['files'] ?? [] as $path => $data) {
    foreach ($data['messages'] ?? [] as $msg) {
        $line     = $msg['line'] ?? '?';
        $reported[] = sprintf('%s:%s  %s', basename((string) $path), $line, $msg['message']);
    }
}
$allText = implode("\n", $reported);

// --- 4) Ikinci yonlu assert ---------------------------------------------------

// [1] Eksik hata: her etiket en az bir mesajda gecmeli.
$missing = [];
foreach ($expects as $label) {
    if (strpos($allText, $label) === false) {
        $missing[] = $label;
    }
}

// [2] Beklenmeyen hata: her mesaj en az bir etiketi icermeli.
$unexplained = [];
foreach ($reported as $line) {
    foreach ($expects as $label) {
        if (strpos($line, $label) !== false) {
            continue 2;
        }
    }
    $unexplained[] = $line;
}

// --- 5) Sonuc -----------------------------------------------------------------

echo "flow-check — tip akisi muhafizi\n";
echo str_repeat('=', 50) . "\n";
printf("Beklenen ghost sayisi : %d\n", count($expects));
printf("Raporlanan hata sayisi: %d\n", count($reported));

$ok = true;

if ($missing !== []) {
    $ok = false;
    echo "\n[KIRMIZI] Asagidaki ghost'lar ARTIK hata uretmiyor — tip akisi cozulmus:\n";
    foreach ($missing as $label) {
        echo "  - $label\n";
    }
    echo "  => Ilgili metot argsiz callable/@return'a donmus ya da generic zinciri\n";
    echo "     kirilmis olabilir. Somut + arayuz PHPDoc'unu kontrol edin.\n";
}

if ($unexplained !== []) {
    $ok = false;
    echo "\n[KIRMIZI] Asagidaki hatalar hicbir @flow-expect ile aciklanamiyor\n";
    echo "          (asiri daralma veya beklenmeyen tip kirilmasi):\n";
    foreach ($unexplained as $line) {
        echo "  - $line\n";
    }
    echo "  => Zincirde beklenmeyen tip hatasi var: ya gercek bozulma ya da\n";
    echo "     probe'a yeni @flow-expect eklenmeli.\n";
}

if ($ok) {
    echo "\n[YESIL] Tip akisi korunuyor; tum ghost'lar yakalandi, beklenmeyen\n";
    printf("        hata yok. (%d akis dogrulandi.)\n", count($expects));
    exit(0);
}

echo "\nMUHAFIZ KIRMIZI.\n";
exit(1);
