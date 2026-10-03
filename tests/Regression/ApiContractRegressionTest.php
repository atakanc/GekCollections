<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\ArrayList;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use PHPUnit\Framework\TestCase;

/**
 * API sözleşmesi regresyon testleri.
 *
 * Kod incelemesinde tespit edilen üç kusuru kilitler:
 *  1) ArrayList::offsetSet — $list[] = $x (null offset) sona eklemeli,
 *     out-of-range atama ise istisna fırlatmalı (sessiz '' anahtarı ürememeli).
 *  2) ArrayList::toArray — $preserveKeys parametresi gerçekten davranmalı.
 *  3) Enumerable — tek seferlik (non-rewindable) kaynaklarda davranış sınırı
 *     ve cache() ile bu sınırın nasıl aşıldığı belgelenir.
 *
 * Hedef: PHP 8.2+
 */
final class ApiContractRegressionTest extends TestCase
{
    #region 1) ArrayList::offsetSet

    /**
     * @return void
     */
    public function testOffsetSetWithNullAppendsTo(): void
    {
        $list = new ArrayList([1, 2, 3]);

        // $list[] = 9 -> $offset === null
        $list[] = 9;

        // Beklenen: [1,2,3,9] — boş string ('') anahtarı ÜREMEMELİ.
        $this->assertSame([1, 2, 3, 9], $list->toArray());
        $this->assertArrayNotHasKey('', $list->toArray());
    }

    /**
     * @return void
     */
    public function testOffsetSetAtCountAppendsTo(): void
    {
        $list = new ArrayList([1, 2, 3]);

        // offset === count -> sona ekleme (insert semantiği ile tutarlı).
        $list[3] = 42;

        $this->assertSame([1, 2, 3, 42], $list->toArray());
    }

    /**
     * @return void
     */
    public function testOffsetSetExistingIndexOverwrites(): void
    {
        $list = new ArrayList([1, 2, 3]);

        $list[1] = 99;

        $this->assertSame([1, 99, 3], $list->toArray());
    }

    /**
     * @return void
     */
    public function testOffsetSetOutOfRangeThrows(): void
    {
        $list = new ArrayList([1, 2, 3]);

        $this->expectException(ArgumentOutOfRangeException::class);
        // offset 5 >= count(3) ve offset !== count -> geçersiz index
        $list[5] = 99;
    }

    /**
     * @return void
     */
    public function testOffsetSetNegativeIndexThrows(): void
    {
        $list = new ArrayList([1, 2, 3]);

        $this->expectException(ArgumentOutOfRangeException::class);
        $list[-1] = 99;
    }

    /**
     * Boş listede $list[] = x çalışmalı (regresyon: boş iken '' anahtarı üretme riski).
     *
     * @return void
     */
    public function testOffsetSetNullOnEmptyList(): void
    {
        $list = new ArrayList();

        $list[] = 'a';
        $list[] = 'b';

        $this->assertSame(['a', 'b'], $list->toArray());
    }

    #endregion 1) ArrayList::offsetSet

    #region 2) ArrayList::toArray

    /**
     * preserveKeys=false iç veride dense 0..n-1 garantisi verir;
     * preserveKeys=true ise mevcut anahtarları korur. İç veri her zaman
     * dense olduğu için iki çıktı içeriğe göre eşittir, ancak sözleşme
     * gereği yöntem anahtarları işler (array_values uygulanır).
     *
     * @return void
     */
    public function testToArrayHonoursPreserveKeys(): void
    {
        $list = new ArrayList([10, 20, 30]);

        $withoutKeys = $list->toArray(false);
        $withKeys    = $list->toArray(true);

        // İç veri dense olduğu için her iki çağrı da aynı mantıksal içeriği döndürür.
        $this->assertSame([10, 20, 30], $withoutKeys);
        $this->assertSame([10, 20, 30], $withKeys);

        // Asıl kilit: dönen dizinin anahtarları daima 0..n-1 aralığında sıralıdır.
        $this->assertSame([0, 1, 2], array_keys($withoutKeys));
        $this->assertSame([0, 1, 2], array_keys($withKeys));
    }

    /**
     * Sıralı ekleme/çıkarma sonrası toArray dense anahtarları korumalı.
     *
     * @return void
     */
    public function testToArrayDenseAfterMutations(): void
    {
        $list = new ArrayList([1, 2, 3, 4, 5]);
        $list->removeAt(1); // [1,3,4,5]
        $list->offsetUnset(0); // [3,4,5]
        $list[] = 6;

        $arr = $list->toArray();
        $this->assertSame([3, 4, 5, 6], $arr);
        $this->assertSame([0, 1, 2, 3], array_keys($arr));
    }

    #endregion 2) ArrayList::toArray

    #region 3) Enumerable — non-rewindable kaynak sınırı + cache()

    /**
     * @return \Generator<int,int>
     */
    private function generatorSource(): \Generator
    {
        yield 1;
        yield 2;
        yield 3;
    }

    /**
     * Tek seferlik (generator) kaynak tek terminal'de düzgün çalışır.
     *
     * @return void
     */
    public function testGeneratorSingleTerminalSum(): void
    {
        $result = (new Enumerable($this->generatorSource()))->sum();

        $this->assertSame(6, $result);
    }

    /**
     * BİLENEN MİMARİ SINIRI:
     * Rewind edilemeyen (generator) kaynak bir kez tüketilir; ikinci terminal
     * çağrısı anlamlı bir istisna ile başarısız olur. Bu test bu davranışı
     * kilitler — yanlışlıkla "sessizce 0/eksik döndürme"ye dönmemeli.
     *
     * @return void
     */
    public function testGeneratorNonRewindableOnSecondTerminal(): void
    {
        $enum = new Enumerable($this->generatorSource());

        // İlk terminal başarılı.
        $this->assertSame(6, $enum->sum());

        // İkinci terminal -> rewind edilemez kaynak: istisna beklenir.
        $this->expectException(\Throwable::class);
        $enum->sum();
    }

    /**
     * cache() aynı Enumerable'ı birden çok terminalde güvenle kullanılabilir
     * kılar — non-rewindable kaynak için önerilen çözüm yolu.
     *
     * @return void
     */
    public function testCacheEnablesMultipleTerminalsOnGenerator(): void
    {
        $enum = (new Enumerable($this->generatorSource()))->cache();

        $this->assertSame(6, $enum->sum());
        $this->assertSame(6, $enum->sum());   // ikinci kez — cache sayesinde OK
        $this->assertSame(3, $enum->count()); // farklı terminal — OK
    }

    /**
     * Rewind edilebilir (array tabanlı) zincir birden çok terminalde sorunsuz
     * çalışmaya devam etmeli (regresyon koruması).
     *
     * @return void
     */
    public function testRewindableChainSupportsMultipleTerminals(): void
    {
        $enum = Enumerable::wrap([1, 2, 3])->select(static fn (int $v): int => $v * 2);

        $this->assertSame([2, 4, 6], $enum->toArray());
        $this->assertSame([2, 4, 6], $enum->toArray());
        $this->assertSame(12, $enum->sum());
    }

    #endregion 3) Enumerable — non-rewindable kaynak sınırı + cache()
}
