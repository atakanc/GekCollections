<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\Dictionary;
use Gek\Collections\EqualityComparer;
use PHPUnit\Framework\TestCase;

/**
 * F.5c (2026-10-01) — hash maske degradasyon muhafizi.
 *
 * ARKA PLAN: DefaultEqualityComparer 31-bit maske (0x7FFFFFFF) donduruyordu.
 * Kisa string / float anahtarlarda tum fark high byte'larda kaldigi icin
 * 10.000 farkli "user%04d" anahtari TEK hash'e (tek zincir) dusuyordu:
 * Dictionary ekleme O(n^2) degenerdi (10k anahtar ~34 sn, 63-bit maske
 * ile 11.6 ms). Duzeltme: hash, class'in $this->hashMask (64-bit PHP'de
 * 63-bit) ile kesilir. Bu test maske 31-bit'e geri duserse KIRILIR.
 */
class HashCollisionRegressionTest extends TestCase
{
    /**
     * Ayni oneksi tasiyan 1000 string anahtari 1000 FARKLI hash uretmeli.
     * (31-bit maske altinda hepsi ayni hash'i uzerdi -> tek zincir.)
     */
    public function testSamePrefixStringKeysProduceDistinctHashes(): void
    {
        $ec = EqualityComparer::Default();
        $seen = [];
        $collisions = 0;
        for ($i = 0; $i < 1000; $i++) {
            $key = sprintf('user%04d', $i);
            $hash = $ec->getHashCodeObject($key);
            $this->assertIsInt($hash);
            if (isset($seen[$hash])) {
                $collisions++;
            }
            $seen[$hash] = ($seen[$hash] ?? 0) + 1;
        }
        $this->assertSame(
            1000,
            count($seen),
            'Ayni onekli string anahtarlari ayni hash\'e dusmus (maske kisirmis?); zincir degradasyonu riski.'
        );
        $this->assertSame(0, $collisions);
    }

    /**
     * Ayni onekali 1000 float anahtari 1000 FARKLI hash uretmeli.
     * (Float'larda bit deseninin anlamli farki ust bitlerde; 31-bit
     * maske i*0.5 serisini tek hash'e kiyiyordu.)
     */
    public function testFloatKeysProduceDistinctHashes(): void
    {
        $ec = EqualityComparer::Default();
        $seen = [];
        for ($i = 0; $i < 1000; $i++) {
            $key = $i * 0.5;
            $hash = $ec->getHashCodeObject($key);
            $this->assertIsInt($hash);
            $seen[$hash] = ($seen[$hash] ?? 0) + 1;
        }
        $this->assertSame(
            1000,
            count($seen),
            'Float anahtarlari ayni hash\'e dusmus (maske kisirmis?); zincir degradasyonu riski.'
        );
    }

    /**
     * 16-karakterlik ayni-onekli stringler de distinct olmalI.
     * (F.5c profilinde str8/str16/str64 hepsi ayni sorunu tasirdi;
     * uzun stringler ancak kuyruk bitleri dusuk maskeye duserse kurtulurdu.)
     */
    public function testLongSamePrefixStringKeysProduceDistinctHashes(): void
    {
        $ec = EqualityComparer::Default();
        $seen = [];
        for ($i = 0; $i < 1000; $i++) {
            $key = 'k' . str_pad((string) $i, 15, '0', STR_PAD_LEFT);
            $hash = $ec->getHashCodeObject($key);
            $seen[$hash] = ($seen[$hash] ?? 0) + 1;
        }
        $this->assertSame(
            1000,
            count($seen),
            'Uzun ayni-onekli stringler ayni hash\'e dusmus (maske kisirmis?); zincir degradasyonu riski.'
        );
    }

    /**
     * Islevsel kanit: ayni onekli 1000 anahtarli Dictionary'de tum
     * lookup'lar dogru degeri dondurmeli (degradasyon dongusunun
     * dogruluk boyutu; performans boyutu benchmark suite'inde).
     */
    public function testDictionarySamePrefixKeysLookupCorrectness(): void
    {
        $dict = new Dictionary();
        for ($i = 0; $i < 1000; $i++) {
            $dict->addKeyValue(sprintf('user%04d', $i), $i);
        }
        $this->assertSame(1000, $dict->count());
        for ($i = 0; $i < 1000; $i++) {
            $key = sprintf('user%04d', $i);
            $this->assertTrue($dict->containsKey($key), "containsKey basarisiz: {$key}");
            $this->assertSame($i, $dict[$key], "lookup yanlis deger: {$key}");
        }
    }
}
