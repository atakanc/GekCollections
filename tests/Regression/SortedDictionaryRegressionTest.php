<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\SortedDictionary;
use PHPUnit\Framework\TestCase;

/**
 * F.12b (2026-10-13) — `SortedDictionary` ALTIN MODEL muhafizi.
 *
 * Metodoloji (F.12 SortedSetRegressionTest deseni): 10k RASTGELE operasyon
 * (addKeyValue / tryAddKeyValue / removeByKey / containsKey / offsetGet /
 * offsetSet-overwrite / clear) calisirken bagimsiz REFERANS MODEL (native
 * assoc array + ksort) her adimda paralel guncellenir; her adimda count +
 * periyodik tam-sira `assertSame` hem ANAHTAR hem DEGER icin (iki paralel
 * dizi hiza invariant'i: keys[i] <-> values[i] ayni girdi).
 *
 * Sabit seed (mt_srand) → tam tekrarlanirlik.
 *
 * NEDEN int anahtar uzayi: altin model referansi `ksort` (int sirasi) +
 * `isset`/`??` kullanir; invariant comparer int sirasi/`esitligi` ile
 * birebir ayni sonuc uretir (circular-olmayan bagimsiz referans).
 */
final class SortedDictionaryRegressionTest extends TestCase
{
    private const OPS = 10_000;
    private const KEY_SPACE = 2_000;
    private const SEED = 20261013;
    private const FULL_CHECK_EVERY = 250;

    public function testGoldenModelTenKRandomOperations(): void
    {
        mt_srand(self::SEED);
        $d = new SortedDictionary();
        /** @var array<int, int> $ref bagimsiz referans (anahtar => deger) */
        $ref = [];

        for ($op = 0; $op < self::OPS; $op++) {
            $kind = mt_rand(0, 99);
            $key = mt_rand(0, self::KEY_SPACE - 1);
            $val = mt_rand(1000, 9999);

            if ($kind < 35) {
                // ---- addKeyValue (mevcutsa ATAR; D2)
                $inRef = array_key_exists($key, $ref);
                if ($inRef) {
                    $threw = false;
                    try {
                        $d->addKeyValue($key, $val);
                    } catch (InvalidArgumentException) {
                        $threw = true;
                    }
                    $this->assertTrue($threw, "op $op: mevcut anahtar $key addKeyValue atmali");
                } else {
                    $d->addKeyValue($key, $val);
                    $ref[$key] = $val;
                }
            } elseif ($kind < 55) {
                // ---- tryAddKeyValue (mevcutsa false; null yok)
                $inRef = array_key_exists($key, $ref);
                $added = $d->tryAddKeyValue($key, $val);
                $this->assertSame(!$inRef, $added, "op $op: tryAdd($key)");
                if (!$inRef) {
                    $ref[$key] = $val;
                }
            } elseif ($kind < 70) {
                // ---- removeByKey
                $inRef = array_key_exists($key, $ref);
                $removed = $d->removeByKey($key);
                $this->assertSame($inRef, $removed, "op $op: removeByKey($key)");
                if ($inRef) {
                    unset($ref[$key]);
                }
            } elseif ($kind < 80) {
                // ---- containsKey
                $this->assertSame(
                    array_key_exists($key, $ref),
                    $d->containsKey($key),
                    "op $op: containsKey($key)"
                );
            } elseif ($kind < 88) {
                // ---- offsetGet (yoksa null)
                $this->assertSame(
                    $ref[$key] ?? null,
                    $d[$key],
                    "op $op: offsetGet($key)"
                );
            } elseif ($kind < 96) {
                // ---- offsetSet (OVERWRITE: varsa deger yazar, yoksa ekler)
                $d[$key] = $val;
                $ref[$key] = $val;
            } else {
                // ---- clear (nadir)
                $d->clear();
                $ref = [];
            }

            // ---- adim dogrulamasi
            $this->assertSame(count($ref), $d->count(), "op $op: count");
            if (($op + 1) % self::FULL_CHECK_EVERY === 0) {
                ksort($ref);
                // HIZA invariant'i: keys[i] <-> values[i] ayni girdi
                $this->assertSame(
                    array_keys($ref),
                    iterator_to_array($d->getKeys(), false),
                    "op $op: tam anahtar sirasi (altin model)"
                );
                $this->assertSame(
                    array_values($ref),
                    iterator_to_array($d->getValues(), false),
                    "op $op: tam deger hizasi (altin model)"
                );
            }
        }

        // sira kontrolu: son tam karilasma
        ksort($ref);
        $this->assertSame(array_keys($ref), iterator_to_array($d->getKeys(), false));
        $this->assertSame(array_values($ref), iterator_to_array($d->getValues(), false));

        // toArray KVP semasi: sirali + hiza
        $arr = $d->toArray();
        $this->assertCount(count($ref), $arr);
        $i = 0;
        foreach ($ref as $k => $v) {
            $this->assertSame($k, $arr[$i]->getKey(), "toArray key $i");
            $this->assertSame($v, $arr[$i]->getValue(), "toArray value $i");
            $i++;
        }
    }

    public function testGoldenModelWithStrings(): void
    {
        mt_srand(self::SEED + 1);
        $d = new SortedDictionary();
        /** @var array<string, int> $ref */
        $ref = [];

        $pool = [];
        for ($i = 0; $i < 300; $i++) {
            $pool[] = 'k' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        }

        for ($op = 0; $op < 5_000; $op++) {
            $kind = mt_rand(0, 99);
            $key = $pool[mt_rand(0, count($pool) - 1)];
            $val = $op;

            if ($kind < 40) {
                $inRef = array_key_exists($key, $ref);
                $added = $d->tryAddKeyValue($key, $val);
                $this->assertSame(!$inRef, $added, "op $op: tryAdd");
                if (!$inRef) {
                    $ref[$key] = $val;
                }
            } elseif ($kind < 70) {
                $inRef = array_key_exists($key, $ref);
                $removed = $d->removeByKey($key);
                $this->assertSame($inRef, $removed, "op $op: remove");
                if ($inRef) {
                    unset($ref[$key]);
                }
            } else {
                $this->assertSame(
                    array_key_exists($key, $ref),
                    $d->containsKey($key),
                    "op $op: containsKey"
                );
            }

            $this->assertSame(count($ref), $d->count(), "op $op: count");
            if (($op + 1) % 500 === 0) {
                ksort($ref);
                $this->assertSame(array_keys($ref), iterator_to_array($d->getKeys(), false), "op $op: anahtar sirasi");
                $this->assertSame(array_values($ref), iterator_to_array($d->getValues(), false), "op $op: deger hizasi");
            }
        }
        ksort($ref);
        $this->assertSame(array_keys($ref), iterator_to_array($d->getKeys(), false));
        $this->assertSame(array_values($ref), iterator_to_array($d->getValues(), false));
    }

    public function testNullKeyContractConsistency(): void
    {
        // null anahtar sozlesmesi: ATAN metotlar vs ATMAYAN metotlar
        $d = new SortedDictionary();

        // ATMAYAN (false/null)
        $this->assertFalse($d->containsKey(null));
        $this->assertFalse(isset($d[null]));
        $this->assertNull($d[null]);
        $this->assertFalse($d->tryAddKeyValue(null, 1));
        $this->assertFalse($d->tryGetValue(null, $x));

        // ATAN
        $this->expectException(InvalidArgumentException::class);
        $d->addKeyValue(null, 1);
    }
}
