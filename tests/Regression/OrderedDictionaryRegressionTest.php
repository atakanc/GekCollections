<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\OrderedDictionary;
use PHPUnit\Framework\TestCase;

/**
 * F.14 (2026-10-14) — `OrderedDictionary` ALTIN MODEL muhafizi.
 *
 * Metodoloji (F.12b SortedDictionaryRegressionTest deseni): rastgele
 * operasyonlar (addKeyValue / tryAddKeyValue / removeByKey / containsKey /
 * offsetGet / offsetSet-overwrite / clear) calisirken bagimsiz REFERANS
 * MODEL (native PHP assoc array) her adimda paralel guncellenir; her adimda
 * count + periyodik tam-sira `assertSame` hem ANAHTAR hem DEGER icin.
 *
 * NEDEN native assoc array = mukemmel altin model: PHP native array'in KENDI
 * insertion-order garantisi vardir; `unset` kalanlarin sirasini KORUR ve
 * re-add SONA ekler — OrderedDictionary'nin slot motorunun sozlesmesiyle
 * birebir ayni. offsetSet mevcut anahtarda degeri yerinde gunceller (K-4) —
 * native `$ref[$k] = $v` de aynisini yapar.
 *
 * ANAHTAR UZAYI UYARISI (K-2 === semantigi): native PHP array anahtari
 * `1` int / `"1"` string / `1.0` float'i ayni anahtara KOERSIYONLAR;
 * OrderedDictionary ise `===` ile AYRI anahtar sayar. Bu yuzden altin model
 * referansinin gecerli kalmasi icin her test TEK TURLU anahtar kullanir
 * (saf int VEYA saf string) — koersiyon tuzağı devre disi. `===` ayrimi
 * unit testte (testStrictEqualityDistinctKeys) ayrica kilitli.
 *
 * Sabit seed (mt_srand) → tam tekrarlanirlik.
 */
final class OrderedDictionaryRegressionTest extends TestCase
{
    private const OPS = 10_000;
    private const KEY_SPACE = 2_000;
    private const SEED = 20261014;
    private const FULL_CHECK_EVERY = 250;

    /**
     * Test amacli ZAYIF-HASH comparer: TUM anahtarlar ayni hash → her
     * ekleme cakisma zincirine duser. Altin model hash'ten bagimsiz
     * (sadece sira tutar), dolayisiyla zincir yolu da ayni referansa
     * karsi dogrulanir.
     */
    private static function weakHashComparer(): EqualityComparerInterface
    {
        return new class implements EqualityComparerInterface {
            #[\Override]
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }

            #[\Override]
            public function getHashCodeObject(mixed $obj): int
            {
                return 0;
            }

            #[\Override]
            public function equals(mixed $other): bool
            {
                return $other instanceof self;
            }

            #[\Override]
            public function getHashCode(): int
            {
                return 0;
            }

            #[\Override]
            public function __invoke(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }
        };
    }

    public function testGoldenModelIntKeysTenKOperations(): void
    {
        mt_srand(self::SEED);
        $d = new OrderedDictionary();
        /** @var array<int, int> $ref bagimsiz referans (ekleme sirasi) */
        $ref = [];

        for ($op = 0; $op < self::OPS; $op++) {
            $kind = mt_rand(0, 99);
            $key = mt_rand(0, self::KEY_SPACE - 1);
            $val = mt_rand(1000, 9999);

            if ($kind < 35) {
                // ---- addKeyValue (mevcutsa ATAR; D2/K-7)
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
                // ---- tryAddKeyValue (mevcutsa false)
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
                // ---- offsetSet (OVERWRITE/APPEND: native ile ayni semanti)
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
                // native array SIRASI = ekleme sirasi (ksort YOK — bu sorted degil!)
                $this->assertSame(
                    array_keys($ref),
                    iterator_to_array($d->getKeys(), false),
                    "op $op: tam anahtar sirasi (ekleme sirasi, altin model)"
                );
                $this->assertSame(
                    array_values($ref),
                    iterator_to_array($d->getValues(), false),
                    "op $op: tam deger hizasi (altin model)"
                );
            }
        }

        // sira kontrolu: son tam karilasma (SIRALAMA YOK — ekleme sirasi)
        $this->assertSame(array_keys($ref), iterator_to_array($d->getKeys(), false));
        $this->assertSame(array_values($ref), iterator_to_array($d->getValues(), false));

        // toArray KVP semasi: ekleme sirasi + hiza
        $arr = $d->toArray();
        $this->assertCount(count($ref), $arr);
        $i = 0;
        foreach ($ref as $k => $v) {
            $this->assertSame($k, $arr[$i]->getKey(), "toArray key $i");
            $this->assertSame($v, $arr[$i]->getValue(), "toArray value $i");
            $i++;
        }
    }

    public function testGoldenModelStringKeysFiveKOperations(): void
    {
        mt_srand(self::SEED + 1);
        $d = new OrderedDictionary();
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
                $this->assertSame(array_keys($ref), iterator_to_array($d->getKeys(), false), "op $op: anahtar sirasi");
                $this->assertSame(array_values($ref), iterator_to_array($d->getValues(), false), "op $op: deger hizasi");
            }
        }
        $this->assertSame(array_keys($ref), iterator_to_array($d->getKeys(), false));
        $this->assertSame(array_values($ref), iterator_to_array($d->getValues(), false));
    }

    public function testGoldenModelWeakHashFiveKOperations(): void
    {
        // TUM anahtarlar ayni hash → her ekleme/silme ZINCIR yolundan gecer
        // (settleChain + zincir overwrite + zincir remove). Altin model
        // hash'ten bagimsiz oldugu icin zincir yolu da ayni referansa karsi
        // dogrulanir. Saf string anahtar → koersiyon tuzağı yok.
        mt_srand(self::SEED + 2);
        $d = new OrderedDictionary(null, self::weakHashComparer());
        /** @var array<string, int> $ref */
        $ref = [];

        $pool = [];
        for ($i = 0; $i < 200; $i++) {
            $pool[] = 'w' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        }

        for ($op = 0; $op < 5_000; $op++) {
            $kind = mt_rand(0, 99);
            $key = $pool[mt_rand(0, count($pool) - 1)];
            $val = $op;

            if ($kind < 35) {
                $inRef = array_key_exists($key, $ref);
                if ($inRef) {
                    $threw = false;
                    try {
                        $d->addKeyValue($key, $val);
                    } catch (InvalidArgumentException) {
                        $threw = true;
                    }
                    $this->assertTrue($threw, "op $op: zincirde duplicate addKeyValue atmali");
                } else {
                    $d->addKeyValue($key, $val);
                    $ref[$key] = $val;
                }
            } elseif ($kind < 55) {
                $inRef = array_key_exists($key, $ref);
                $added = $d->tryAddKeyValue($key, $val);
                $this->assertSame(!$inRef, $added, "op $op: zincir tryAdd");
                if (!$inRef) {
                    $ref[$key] = $val;
                }
            } elseif ($kind < 75) {
                $inRef = array_key_exists($key, $ref);
                $removed = $d->removeByKey($key);
                $this->assertSame($inRef, $removed, "op $op: zincir remove");
                if ($inRef) {
                    unset($ref[$key]);
                }
            } elseif ($kind < 88) {
                $this->assertSame(
                    array_key_exists($key, $ref),
                    $d->containsKey($key),
                    "op $op: zincir containsKey"
                );
            } else {
                // offsetSet (zincirde overwrite/append)
                $d[$key] = $val;
                $ref[$key] = $val;
            }

            $this->assertSame(count($ref), $d->count(), "op $op: count");
            if (($op + 1) % 250 === 0) {
                $this->assertSame(array_keys($ref), iterator_to_array($d->getKeys(), false), "op $op: zincir anahtar sirasi");
                $this->assertSame(array_values($ref), iterator_to_array($d->getValues(), false), "op $op: zincir deger hizasi");
            }
        }
        $this->assertSame(array_keys($ref), iterator_to_array($d->getKeys(), false));
        $this->assertSame(array_values($ref), iterator_to_array($d->getValues(), false));
    }

    public function testNullKeyContractConsistency(): void
    {
        // null anahtar sozlesmesi (K-3/D3): ATAN metotlar vs ATMAYAN metotlar
        $d = new OrderedDictionary();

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
