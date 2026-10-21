<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use ErrorException;
use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\EqualityComparer;
use Gek\Collections\HashSet;
use Gek\Collections\ReferenceEqualityComparer;
use Gek\Collections\Tests\Collections\Fixtures\EqAlwaysTrue;
use Gek\Collections\Tests\Collections\Fixtures\EqGood;
use Gek\Collections\Tests\Collections\Fixtures\PlainPoint;
use Gek\Collections\Tests\Collections\Fixtures\Secretive;
use Gek\Collections\Tests\Collections\Fixtures\Suit;
use Gek\Collections\Utils\HashEngine;
use Gek\Collections\ValueEqualityComparer;
use PHPUnit\Framework\TestCase;
use stdClass;
use Throwable;

/**
 * F.20d (madde 2.16) — EC portunun sozlesme testleri. ec-lab/tests/run.php
 * (P1–P15 + seed'li fuzz, 4719 kontrol) portudur; lab YESIL kapisi src'ye
 * tasmistir.
 *
 * Sozlesme (testlerin olcitu):
 *   C1: equalsObjects(x,y) === true  ==>  hash(x) === hash(y)
 *   C2: equalsObjects refleksif (NaN haric — === mirasi, dokumante)
 *   C3: equalsObjects simetrik
 *   C4: equalsObjects transitif (iyi huylu Equatable'lar icin)
 *   C5: hash iki kez cagrilinca ayni (determinizm)
 *   C6: hicbir girdi E_WARNING/E_DEPRECATED/exception uretmez
 *
 * Eski DefaultEqualityComparer'in 7 sozlesme ihlali (probe 20.10) bu
 * dosyadaki kilitlerle kalici olarak kapali tutulur:
 *   1-3. -0.0/0.0 tek hash + Dictionary/HashSet cift anahtar YOK (P14 + koleksiyon)
 *   4-5. Equatable B2 simetri (P7)
 *   6.   hashKey() 63-bit maskesi kalkti: 0 != PHP_INT_MIN (P15)
 *   7.   NaN hash'i PHP 8.5 E_WARNING uretmez (P6)
 */
final class EqualityComparerContractTest extends TestCase
{
    #region korpus

    /** @return array<string, mixed> */
    private static function corpus(): array
    {
        $fh1 = fopen('php://memory', 'rb');
        $fh2 = fopen('php://memory', 'rb');
        self::assertIsResource($fh1);
        self::assertIsResource($fh2);
        $cl1 = static fn (int $x): int => $x;
        $cl2 = static fn (int $x): int => $x;

        $p1 = new PlainPoint(1, 'a');
        $p1b = new PlainPoint(1, 'a');
        $p2 = new PlainPoint(2, 'a');

        $nodeA = new stdClass();
        $nodeA->next = $nodeA;              // kendi kendine dongu
        $nodeB = new stdClass();
        $nodeB->next = $nodeB;              // ayri nesne, ayni sekil

        $shared = new PlainPoint(7, 's');
        $dagX = ['a' => $shared, 'b' => $shared];
        $dagY = ['a' => $shared, 'b' => $shared];

        $deep = [[['x' => [1, 2, ['y' => [3, [4, [5, [6]]]]]]]]];

        return [
            'int0'        => 0,
            'int1'        => 1,
            'intNeg'      => -7,
            'intMin'      => PHP_INT_MIN,
            'intMax'      => PHP_INT_MAX,
            'float0'      => 0.0,
            'floatNeg0'   => -0.0,
            'float1'      => 1.5,
            'floatTiny'   => 1.0e-320,
            'floatInf'    => INF,
            'floatNInf'   => -INF,
            'nan'         => NAN,
            'strEmpty'    => '',
            'strA'        => 'a',
            'strNum'      => '1',
            'strLong'     => str_repeat('lorem ipsum dolor sit amet ', 4000), // ~116 KB
            'boolT'       => true,
            'boolF'       => false,
            'null'        => null,
            'arrEmpty'    => [],
            'arr12'       => [1, 2],
            'arr21'       => [2, 1],
            'arrAssoc'    => ['a' => 1, 'b' => 2],
            'arrAssocSw'  => ['b' => 2, 'a' => 1],
            'arrNested'   => [1, [2, [3, [4, [5, [6, [7]]]]]]],
            'arrDeep'     => $deep,
            'objP1'       => $p1,
            'objP1b'      => $p1b,
            'objP2'       => $p2,
            'objStd'      => new stdClass(),
            'objCycleA'   => $nodeA,
            'objCycleB'   => $nodeB,
            'dagX'        => $dagX,
            'dagY'        => $dagY,
            'eqGood5'     => new EqGood(5),
            'eqGood5b'    => new EqGood(5),
            'eqGood6'     => new EqGood(6),
            'enumH'       => Suit::Hearts,
            'enumH2'      => Suit::Hearts,
            'enumS'       => Suit::Spades,
            'closure1'    => $cl1,
            'closure2'    => $cl2,
            'res1'        => $fh1,
            'res2'        => $fh2,
            'arrWithCl'   => ['k' => $cl1],
            'arrWithRes'  => ['r' => $fh1],
            'arrMixed'    => [null, true, false, 0, -0.0, NAN, 'x', [], new stdClass()],
        ];
    }

    /** Warning/deprecation dahil her PHP hatasini exception'a cevirir (P6 altyapisi). */
    private static function strictMode(callable $fn): mixed
    {
        set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
            throw new ErrorException("PHP hata: [$no] $msg @ $file:$line");
        });
        try {
            return $fn();
        } finally {
            restore_error_handler();
        }
    }

    #endregion korpus

    #region P12: sabit hash'ler celissiz

    public function testConstantHashesAreDistinctAndNonZero(): void
    {
        $consts = [
            'NULL'       => HashEngine::NULL_HASH,
            'TRUE'       => HashEngine::TRUE_HASH,
            'FALSE'      => HashEngine::FALSE_HASH,
            'NAN'        => HashEngine::NAN_HASH,
            'FZERO'      => HashEngine::FZERO_HASH,
            'DEPTH_STOP' => HashEngine::DEPTH_STOP,
            'EMPTY_ARR'  => HashEngine::EMPTY_ARR,
        ];
        $seen = [];
        foreach ($consts as $name => $c) {
            $this->assertIsInt($c, "{$name} int olmali");
            $this->assertNotSame(0, $c, "{$name} sifir olamaz");
            $this->assertArrayNotHasKey($c, $seen, $name . ' celisti: ' . (string) ($seen[$c] ?? '') . ' ile ayni sabit');
            $seen[$c] = $name;
        }
    }

    #endregion P12: sabit hash'ler celissiz

    #region P1/P2/P3/P5: esitlik aksiyomlari

    /** @return array<string, array{0: 'ref'|'val'}> */
    public static function comparerProvider(): array
    {
        return ['reference' => ['ref'], 'value' => ['val']];
    }

    private function comparer(string $which): ReferenceEqualityComparer|ValueEqualityComparer
    {
        return $which === 'ref'
            ? EqualityComparer::reference()
            : EqualityComparer::value();
    }

    /** P1 refleksif (NaN haric — === mirasi, dokumante). */
    public function testReflexivity(): void
    {
        foreach (['ref', 'val'] as $cname) {
            $cmp = $this->comparer($cname);
            foreach (self::corpus() as $name => $v) {
                if ($name === 'nan') {
                    continue;
                }
                $ok = self::strictMode(static fn (): bool => $cmp->equalsObjects($v, $v));
                $this->assertTrue($ok, "{$cname}.P1: {$name} kendi kendine esit degil");
            }
        }
    }

    /** P2 simetri (ufek tarama: korpusun tum ikilileri). */
    public function testSymmetry(): void
    {
        $corpus = self::corpus();
        foreach (['ref', 'val'] as $cname) {
            $cmp = $this->comparer($cname);
            foreach ($corpus as $xn => $x) {
                foreach ($corpus as $yn => $y) {
                    $fwd = self::strictMode(static fn (): bool => $cmp->equalsObjects($x, $y));
                    $bwd = self::strictMode(static fn (): bool => $cmp->equalsObjects($y, $x));
                    $this->assertSame(
                        $fwd,
                        $bwd,
                        "{$cname}.P2: {$xn}~{$yn} asimetrik"
                    );
                }
            }
        }
    }

    /** P3 transitif (kucuk temsilci kume uzerinde). */
    public function testTransitivity(): void
    {
        $corpus = self::corpus();
        $tri = ['int1', 'strNum', 'arr12', 'arr21', 'objP1', 'objP1b', 'objP2',
                'eqGood5', 'eqGood5b', 'eqGood6', 'float0', 'floatNeg0', 'null'];
        foreach (['ref', 'val'] as $cname) {
            $cmp = $this->comparer($cname);
            foreach ($tri as $a) {
                foreach ($tri as $b) {
                    foreach ($tri as $c) {
                        $ab = $cmp->equalsObjects($corpus[$a], $corpus[$b]);
                        $bc = $cmp->equalsObjects($corpus[$b], $corpus[$c]);
                        if ($ab && $bc) {
                            $this->assertTrue(
                                $cmp->equalsObjects($corpus[$a], $corpus[$c]),
                                "{$cname}.P3: {$a}~{$b}~{$c} transitif kirildi"
                            );
                        }
                    }
                }
            }
        }
    }

    /** P5 determinizm: ayni girdi iki kez ayni hash. */
    public function testHashDeterminism(): void
    {
        foreach (['ref', 'val'] as $cname) {
            $cmp = $this->comparer($cname);
            foreach (self::corpus() as $name => $v) {
                $h1 = self::strictMode(static fn (): int => $cmp->getHashCodeObject($v));
                $h2 = self::strictMode(static fn (): int => $cmp->getHashCodeObject($v));
                $this->assertSame($h1, $h2, "{$cname}.P5: {$name} iki hash farkli");
            }
        }
    }

    #endregion P1/P2/P3/P5: esitlik aksiyomlari

    #region P4: esitlik => hash esitligi

    /** @return array<string, array{0: 'ref'|'val', 1: string, 2: string}> */
    public static function equalPairsProvider(): array
    {
        return [
            'val arrAssoc/arrAssocSw' => ['val', 'arrAssoc', 'arrAssocSw'],
            'val objP1/objP1b'        => ['val', 'objP1', 'objP1b'],
            'val eqGood5/eqGood5b'    => ['val', 'eqGood5', 'eqGood5b'],
            'val enumH/enumH2'        => ['val', 'enumH', 'enumH2'],
            'val float0/floatNeg0'    => ['val', 'float0', 'floatNeg0'],
            'val dagX/dagY'           => ['val', 'dagX', 'dagY'],
            'val arr12/arr12'         => ['val', 'arr12', 'arr12'],
            'ref enumH/enumH2'        => ['ref', 'enumH', 'enumH2'],
            'ref float0/floatNeg0'    => ['ref', 'float0', 'floatNeg0'],
            'ref arr12/arr12'         => ['ref', 'arr12', 'arr12'],
            'ref int1/int1'           => ['ref', 'int1', 'int1'],
        ];
    }

    /** @dataProvider equalPairsProvider */
    public function testEqualityImpliesHashEquality(string $cn, string $a, string $b): void
    {
        $corpus = self::corpus();
        $cmp = $this->comparer($cn);
        $x = $corpus[$a];
        $y = $corpus[$b];
        if (!$cmp->equalsObjects($x, $y)) {
            $this->markTestSkipped("cift artik esit degil: {$a}~{$b}");
        }
        $this->assertSame(
            $cmp->getHashCodeObject($x),
            $cmp->getHashCodeObject($y),
            "{$cn}.P4: {$a}~{$b} esit ama hash farkli"
        );
    }

    /** P4 fuzz: seed sabit, esit ciftlerde hash esitligi + sifir exception. */
    public function testEqualityImpliesHashEqualityFuzz(): void
    {
        mt_srand(20261020);
        $makeFuzz = function (int $depth) use (&$makeFuzz): mixed {
            $r = mt_rand(0, $depth > 0 ? 11 : 6);
            switch ($r) {
                case 0: return mt_rand(-1000, 1000);
                case 1: return (string) mt_rand(-1000, 1000);
                case 2: return (float) mt_rand(-100, 100) / mt_rand(1, 7);
                case 3: return [true, false, null][mt_rand(0, 2)];
                case 4: return 's' . mt_rand(0, 50);
                case 5: return new PlainPoint(mt_rand(0, 3), 'p' . mt_rand(0, 3));
                case 6: return new EqGood(mt_rand(0, 3));
                case 7: case 8: case 9:
                    $a = [];
                    for ($i = 0, $m = mt_rand(0, 6); $i < $m; $i++) {
                        $a['k' . mt_rand(0, 4)] = $makeFuzz($depth - 1);
                    }
                    return $a;
                case 10:
                    $o = new stdClass();
                    for ($i = 0, $m = mt_rand(0, 3); $i < $m; $i++) {
                        $o->{'f' . $i} = $makeFuzz($depth - 1);
                    }
                    return $o;
                default:
                    return Suit::from(['H', 'S'][mt_rand(0, 1)]);
            }
        };
        $pool = [];
        for ($i = 0; $i < 3000; $i++) {
            $pool[] = $makeFuzz(3);
        }
        foreach (['ref', 'val'] as $cname) {
            $cmp = $this->comparer($cname);
            $violations = 0;
            $err = '';
            $cnt = count($pool);
            for ($i = 0; $i < $cnt; $i++) {
                for ($j = $i; $j < $cnt; $j += max(1, intdiv($cnt, 300))) {
                    $x = $pool[$i];
                    $y = $pool[$j];
                    try {
                        $eq = self::strictMode(static fn (): bool => $cmp->equalsObjects($x, $y));
                        if ($eq) {
                            $hx = self::strictMode(static fn (): int => $cmp->getHashCodeObject($x));
                            $hy = self::strictMode(static fn (): int => $cmp->getHashCodeObject($y));
                            if ($hx !== $hy) {
                                $violations++;
                                $err = "fuzz#{$i}/#{$j}";
                            }
                        }
                    } catch (Throwable $e) {
                        $violations++;
                        $err = 'exception: ' . $e->getMessage();
                    }
                }
            }
            $this->assertSame(0, $violations, "{$cname}.P4-fuzz: {$violations} ihlal ({$err})");
        }
    }

    #endregion P4: esitlik => hash esitligi

    #region P6: NaN/resource/closure yollari uyarısiz

    public function testNoWarningsOnSpecialPaths(): void
    {
        $corpus = self::corpus();
        $ref = EqualityComparer::reference();
        $val = EqualityComparer::value();
        self::strictMode(static function () use ($ref, $val, $corpus): void {
            $ref->getHashCodeObject(NAN);
            $val->getHashCodeObject(NAN);
            $ref->equalsObjects(NAN, NAN);
            $val->equalsObjects(NAN, NAN);
            $val->getHashCodeObject($corpus['arrWithCl']);
            $val->getHashCodeObject($corpus['arrWithRes']);
            $val->equalsObjects($corpus['arrWithCl'], $corpus['arrWithCl']);
            $val->equalsObjects($corpus['arrWithRes'], $corpus['arrWithRes']);
            $ref->getHashCodeObject($corpus['arrDeep']);
            $val->getHashCodeObject($corpus['arrDeep']);
        });
        $this->assertTrue(true, 'P6: hicbir uyari/exception uretilmedi');
    }

    /** P9: closure/resource iceren yapi hash/equals HIC exception atmaz. */
    public function testClosureAndResourceStructuresNeverThrow(): void
    {
        $fh = fopen('php://memory', 'rb');
        self::assertIsResource($fh);
        $nested = ['a' => ['b' => ['c' => static fn (): int => 1]], 'r' => $fh];
        $ref = EqualityComparer::reference();
        $val = EqualityComparer::value();
        $h1 = $val->getHashCodeObject($nested);
        $h2 = $ref->getHashCodeObject($nested);
        $this->assertIsInt($h1);
        $this->assertIsInt($h2);
        $val->equalsObjects($nested, $nested);
        $ref->equalsObjects($nested, $nested);
        $this->assertTrue(true);
    }

    #endregion P6: NaN/resource/closure yollari uyarısiz

    #region P7: Equatable her yonde ezer (B2 simetri)

    public function testEquatableOverridesSymmetrically(): void
    {
        $ref = EqualityComparer::reference();
        $val = EqualityComparer::value();
        $eqT = new EqAlwaysTrue();
        $plain = new stdClass();

        $this->assertSame(
            $ref->equalsObjects($eqT, $plain),
            $ref->equalsObjects($plain, $eqT),
            'ref.P7: B2 simetrik degil'
        );
        $this->assertTrue($ref->equalsObjects($eqT, $plain), 'ref.P7b: Equatable ezmedi');
        $this->assertSame(
            $val->equalsObjects($eqT, $plain),
            $val->equalsObjects($plain, $eqT),
            'val.P7: B2 simetrik degil'
        );

        $g5 = new EqGood(5);
        $g5x = new EqGood(5);
        $this->assertTrue($ref->equalsObjects($g5, $g5x), 'ref.P7c: EqGood esit olmali');
        $this->assertSame(
            $ref->getHashCodeObject($g5),
            $ref->getHashCodeObject($g5x),
            'ref.P7d: EqGood hash delege etmiyor'
        );
    }

    #endregion P7: Equatable her yonde ezer (B2 simetri)

    #region P8: Value semantigi

    public function testValueSemantics(): void
    {
        $val = EqualityComparer::value();
        $corpus = self::corpus();
        $p1 = new PlainPoint(1, 'a');
        $p1b = new PlainPoint(1, 'a');
        $p2 = new PlainPoint(2, 'a');
        $cl1 = static fn (int $x): int => $x;
        $cl2 = static fn (int $x): int => $x;
        $fh1 = fopen('php://memory', 'rb');
        $fh2 = fopen('php://memory', 'rb');
        self::assertIsResource($fh1);
        self::assertIsResource($fh2);

        $this->assertFalse($val->equalsObjects([1, 2], [2, 1]), 'val.P8a: ayni anahtar, farkli deger → false');
        $this->assertTrue($val->equalsObjects(['a' => 1, 'b' => 2], ['b' => 2, 'a' => 1]), 'val.P8b: sira farkli → esit');
        $this->assertTrue($val->equalsObjects($p1, $p1b), 'val.P8c: ayni sinif+deger esit');
        $this->assertFalse($val->equalsObjects($p1, $p2), 'val.P8d: farkli deger');
        $this->assertFalse($val->equalsObjects($p1, new stdClass()), 'val.P8e: farkli sinif');
        $this->assertFalse($val->equalsObjects(1, '1'), 'val.P8f: strict scalar');
        $this->assertTrue($val->equalsObjects($cl1, $cl1), 'val.P8g: closure identity');
        $this->assertFalse($val->equalsObjects($cl1, $cl2), 'val.P8h: farkli closure');
        $this->assertTrue($val->equalsObjects($fh1, $fh1), 'val.P8i: resource identity');
        $this->assertFalse($val->equalsObjects($fh1, $fh2), 'val.P8j: farkli resource');
        $this->assertFalse($val->equalsObjects(Suit::Hearts, Suit::Spades), 'val.P8k: enum case');
        $this->assertFalse(
            $val->equalsObjects($corpus['objCycleA'], $corpus['objCycleB']),
            'val.P8l: dongude identity kurali'
        );
        $this->assertTrue($val->equalsObjects($corpus['objCycleA'], $corpus['objCycleA']), 'val.P8m: kendi kendine esit');
        $this->assertTrue($val->equalsObjects($corpus['dagX'], $corpus['dagY']), 'val.P8n: DAG esitligi');
        $this->assertSame(
            $val->getHashCodeObject($corpus['dagX']),
            $val->getHashCodeObject($corpus['dagY']),
            'val.P8o: DAG hash esitligi'
        );
        $this->assertTrue(
            $val->equalsObjects(new Secretive(1, 1), new Secretive(1, 2)),
            'val.P8p: private alan karsilastirma disi'
        );
        $this->assertSame(
            $val->getHashCodeObject(new Secretive(1, 1)),
            $val->getHashCodeObject(new Secretive(1, 2)),
            'val.P8q: private alan hash disi'
        );
    }

    #endregion P8: Value semantigi

    #region P10/P11/P13: string hash + butce + sira duyarligi

    public function testLongStringHashNoCollisionAdversarial(): void
    {
        $base = str_repeat('The quick brown fox jumps over the lazy dog. ', 2000);
        $seen = [];
        $collisions = 0;
        for ($i = 0; $i < 500; $i++) {
            $s = substr($base, 0, 4096) . str_repeat('x', 1000) . $i
               . str_repeat('y', 1000) . substr($base, -4096);
            $h = HashEngine::hashString($s);
            if (isset($seen[$h])) {
                $collisions++;
            }
            $seen[$h] = 1;
        }
        $this->assertSame(0, $collisions, 'P10a: adversarial 100KB — ornekleme geri gelirse cakisma patlar');
        $mb = str_repeat('q', 1024 * 1024);
        $this->assertSame(HashEngine::hashString($mb), HashEngine::hashString($mb), 'P10b: 1MB determinizm');
    }

    public function testReferenceBudgetIsConstantTime(): void
    {
        // P11: Reference butceli — 1M elemanli dizide hash O(1) (esik gevsek:
        // makine gurtusu; kritik olan degerin buyuklugu, sabit oldugu
        // determinizm kilidiyle ayrica kilitli).
        $big = range(1, 1000000);
        $ref = EqualityComparer::reference();
        $t0 = hrtime(true);
        $hRefBig = $ref->getHashCodeObject($big);
        $tRefMs = (hrtime(true) - $t0) / 1e6;
        $this->assertLessThan(50.0, $tRefMs, sprintf('P11a: Reference butce asimi: %.3f ms', $tRefMs));
        $this->assertSame($hRefBig, $ref->getHashCodeObject($big), 'P11b: Reference hash determinizmi');
    }

    public function testOrderSensitivity(): void
    {
        $ref = EqualityComparer::reference();
        $val = EqualityComparer::value();
        $shuf = ['a' => 1, 'b' => 2];
        $shuf2 = array_reverse($shuf, true);
        $this->assertSame(
            $val->getHashCodeObject($shuf),
            $val->getHashCodeObject($shuf2),
            'val.P13a: Value sira hashi degistirmemeli'
        );
        $ord1 = ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5, 'f' => 6, 'g' => 7, 'h' => 8, 'i' => 9, 'j' => 10];
        $ord2 = array_reverse($ord1, true);
        $this->assertNotSame(
            $ref->getHashCodeObject($ord1),
            $ref->getHashCodeObject($ord2),
            'ref.P13b: Reference sira hashi degistirmeli (rolling)'
        );
    }

    #endregion P10/P11/P13: string hash + butce + sira duyarligi

    #region P14/P15: ihlal regresyon kilitleri

    /** IHIAL 1 regresyon kilidi: -0.0/0.0 — esitlik VE tek hash (iki comparer). */
    public function testNegativeZeroConsistency(): void
    {
        foreach (['ref', 'val'] as $cn) {
            $cmp = $this->comparer($cn);
            $eq = $cmp->equalsObjects(0.0, -0.0);
            $hashEqual = $cmp->getHashCodeObject(0.0) === $cmp->getHashCodeObject(-0.0);
            $this->assertTrue($eq, "{$cn}.P14: 0.0 === -0.0 esit olmali");
            $this->assertTrue($hashEqual, "{$cn}.P14: 0.0/-0.0 ayni hash olmali (eski BUG 1)");
        }
    }

    /** IHIAL 2+3 canli bug kilidi: Dictionary/HashSet 0.0/-0.0 ile CIFT ANAHTAR URETEZ. */
    public function testNegativeZeroProducesSingleKeyInHashCollections(): void
    {
        $d = new Dictionary();
        $d->addKeyValue(0.0, 'sifir');
        $this->assertFalse($d->tryAddKeyValue(-0.0, 'eksi-sifir'), 'Dictionary: -0.0 ikinci anahtar olamaz');
        $this->assertSame(1, $d->count(), 'Dictionary: 0.0/-0.0 tek anahtar (canli bug regresyonu)');
        $this->assertSame('sifir', $d[-0.0], 'Dictionary: -0.0 ile erisim ayni degeri dondurur');

        $hs = new HashSet();
        $hs->add(0.0);
        $hs->add(-0.0);
        $this->assertSame(1, $hs->count(), 'HashSet: 0.0/-0.0 tek uye (canli bug regresyonu)');
        $this->assertTrue($hs->contains(-0.0));
    }

    /** IHIAL 6 kilidi: hashKey() 63-bit maskesi kalkti — 0 ile PHP_INT_MIN ayrilmali. */
    public function testZeroAndPhpIntMinHaveDistinctHashes(): void
    {
        $ref = EqualityComparer::reference();
        $this->assertNotSame(
            $ref->getHashCodeObject(0),
            $ref->getHashCodeObject(PHP_INT_MIN),
            'ref.P15: int hash degeri kendisidir; 0 != INT_MIN (eski maske cakismasi)'
        );
        // Motor seviyesinde de ayrilmali: HashSet ikisini ayri uye saymali
        // (int hash = degerin kendisi → cakisma ancak maske varsa olurdu).
        $hs = new HashSet([0, PHP_INT_MIN]);
        $this->assertSame(2, $hs->count(), 'HashSet: 0 ve PHP_INT_MIN ayri uyeler');
    }

    #endregion P14/P15: ihlal regresyon kilitleri

    #region yuzey sozlesmesi (madde 2.16)

    public function testSurfaceSingletonsAndAlias(): void
    {
        $this->assertSame(EqualityComparer::reference(), EqualityComparer::reference());
        $this->assertSame(EqualityComparer::value(), EqualityComparer::value());
        $this->assertSame(EqualityComparer::reference(), EqualityComparer::Default());
        $this->assertInstanceOf(ReferenceEqualityComparer::class, EqualityComparer::Default());
        $this->assertInstanceOf(ValueEqualityComparer::class, EqualityComparer::value());
    }

    /** Hash TAM aralik int: negatif hash ureten girdi koleksiyonda calisirlidir. */
    public function testNegativeHashKeysWorkInCollections(): void
    {
        // int hash = degerin kendisi → PHP_INT_MIN negatif hash uretir.
        // Motorlar negatif native array anahtariyla calismak ZORUNDA.
        $hs = new HashSet();
        $hs->add(PHP_INT_MIN);
        $this->assertTrue($hs->contains(PHP_INT_MIN));
        $hs->add(-1);
        $this->assertTrue($hs->contains(-1));
        $this->assertSame(2, $hs->count());
        $this->assertTrue($hs->remove(PHP_INT_MIN));
        $this->assertFalse($hs->contains(PHP_INT_MIN));
        $this->assertSame(1, $hs->count());

        $d = new Dictionary();
        $d->addKeyValue(PHP_INT_MIN, 'min');
        $d->addKeyValue(-1, 'eksi-bir');
        $this->assertSame(2, $d->count());
        $this->assertSame('min', $d[PHP_INT_MIN]);
        $this->assertSame('eksi-bir', $d[-1]);
        $this->assertTrue($d->removeByKey(PHP_INT_MIN));
        $this->assertFalse($d->containsKey(PHP_INT_MIN));
    }

    /** Eski ihlal 7 kardesi: HashCodeHelper'ın (string) NAN/serialize yollari artik EC yolu degil. */
    public function testEquatableUserContractIsDocumentedByLock(): void
    {
        // equals() true diyorsa getHashCode() da esit olmali; ihlal KULLANICI
        // hatasidir ve hash tabanli kumeler baska instance'i bulamaz (madde
        // 10.40, .NET Equals/GetHashCode sozlesmesi).
        $inconsistent = new class implements EquatableInterface {
            public function equals(mixed $other): bool
            {
                return $other instanceof self;
            }

            public function getHashCode(): int
            {
                return spl_object_id($this);
            }
        };
        $hs = new HashSet();
        $hs->add($inconsistent);
        $this->assertTrue($hs->contains($inconsistent), 'ayni instance bulunur');
        $class = get_class($inconsistent);
        $this->assertFalse(
            $hs->contains(new $class()),
            'ihlal: deger-esit ama hash-farkli baska instance bulunamaz (kullanici hatasi)'
        );
    }

    #endregion yuzey sozlesmesi (madde 2.16)
}
