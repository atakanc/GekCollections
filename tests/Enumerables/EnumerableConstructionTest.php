<?php

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Exceptions\GekCollectionsException;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Enumerables\Enumerable;
use PHPUnit\Framework\TestCase;

/**
 * Aşama 1 — Enumerable: kurma (construction) + toplama (aggregation).
 * Beklenen değerler gerçek davranışla doğrulanmıştır.
 */
class EnumerableConstructionTest extends TestCase
{
    public function testWrapArray(): void
    {
        $this->assertSame([1, 2, 3], Enumerable::wrap([1, 2, 3])->toArray());
    }

    public function testWrapGenerator(): void
    {
        $gen = (function () { yield 1; yield 2; yield 3; })();
        $this->assertSame([1, 2, 3], Enumerable::wrap($gen)->toArray());
    }

    public function testWrapString(): void
    {
        $this->assertSame(['a', 'b', 'c'], Enumerable::wrap('abc')->toArray());
    }

    public function testWrapMultibyteString(): void
    {
        // "Merhaba dünya": 13 karakter — ü TEK karakter (O(n) mb_str_split)
        $chars = Enumerable::wrap('Merhaba dünya')->toArray();
        $this->assertCount(13, $chars);
        $this->assertSame('d', $chars[8]);
        $this->assertSame('ü', $chars[9]);
    }

    public function testWrapInvalidEncodingStringThrows(): void
    {
        // Tek başına $FF geçerli UTF-8 değil — temiz istisna (U+FFFD değil)
        $this->expectException(InvalidArgumentException::class);
        Enumerable::wrap("\xFF\xFE");
    }

    public function testWrapStringRewindable(): void
    {
        // Aynı string iki kez terminalden geçebilir (rewind destekli)
        $e = Enumerable::wrap('abc');
        $this->assertSame(['a', 'b', 'c'], $e->toArray());
        $this->assertSame(['a', 'b', 'c'], $e->toArray());
    }

    public function testWrapArrayIterator(): void
    {
        $this->assertSame([7, 8], Enumerable::wrap(new \ArrayIterator([7, 8]))->toArray());
    }

    public function testWrapIteratorAggregate(): void
    {
        // SplFixedArray IteratorAggregate'dir; ctor genişletilmezse bu patlardı
        $this->assertSame([9, 10], Enumerable::wrap(new \ArrayObject([9, 10]))->toArray());
    }

    public function testWrapEnumerable(): void
    {
        $inner = Enumerable::wrap([1, 2]);
        $this->assertSame([1, 2], Enumerable::wrap($inner)->toArray());
    }

    public function testWrapEmptyArray(): void
    {
        $this->assertSame([], Enumerable::wrap([])->toArray());
    }

    /**
     * @dataProvider invalidWrapProvider
     */
    public function testWrapInvalidTypeThrows(mixed $value): void
    {
        $this->expectException(GekCollectionsException::class);
        Enumerable::wrap($value);
    }

    public static function invalidWrapProvider(): array
    {
        return [
            'int' => [12345],
            'null' => [null],
            'float' => [1.5],
            'bool' => [true],
        ];
    }

    public function testRange(): void
    {
        $this->assertSame([5, 6, 7, 8], Enumerable::range(5, 4)->toArray());
        $this->assertSame([], Enumerable::range(0, 0)->toArray());
        $this->assertSame([-3, -2, -1, 0], Enumerable::range(-3, 4)->toArray());
    }

    public function testRepeat(): void
    {
        $this->assertSame(['x', 'x', 'x'], Enumerable::repeat('x', 3)->toArray());
        $this->assertSame([], Enumerable::repeat('x', 0)->toArray());
    }

    public function testEmpty(): void
    {
        $this->assertSame([], Enumerable::empty()->toArray());
        $this->assertSame(0, Enumerable::empty()->count());
    }

    // ---- Aggregation ----------------------------------------------------

    public function testSum(): void
    {
        $this->assertSame(6, Enumerable::wrap([1, 2, 3])->sum());
        $this->assertSame(60, Enumerable::wrap([1, 2, 3])->sum(fn($v) => $v * 10));
    }

    public function testSumEmptyIsZero(): void
    {
        $this->assertSame(0, Enumerable::wrap([])->sum());
        $this->assertSame(5, Enumerable::wrap([5])->sum());
    }

    public function testAverage(): void
    {
        $this->assertSame(4.0, Enumerable::wrap([2, 4, 6])->average());
        // F.27-G6a (K3): bos akista average artik ATAR (ESKI 0.0 kaldirildi).
        $this->expectException(\Gek\Collections\Exceptions\InvalidOperationException::class);
        Enumerable::wrap([])->average();
    }

    /** @requires extension intl */
    public function testMinMax(): void
    {
        $this->assertSame(1, Enumerable::wrap([3, 1, 2])->min());
        $this->assertSame(3, Enumerable::wrap([3, 1, 2])->max());
        // F.27-G6a (K3): bos akista min/max artik ATAR (ESKI 0 kaldirildi).
        $this->expectException(\Gek\Collections\Exceptions\InvalidOperationException::class);
        Enumerable::wrap([])->min();
    }

    /** @requires extension intl */
    public function testMinMaxWithSelector(): void
    {
        // F.27-G6a (K7): max/min selector kaybetti; kriterin degeri maxSelectedValue.
        $this->assertSame(6, Enumerable::wrap([1, 2, 3])->maxSelectedValue(fn($v) => $v * 2));
        $this->assertSame(2, Enumerable::wrap([1, 2, 3])->minSelectedValue(fn($v) => $v * 2));
    }

    public function testAggregate(): void
    {
        // F.27-G6a (K4): accumulator DEGER dondurur (referans-mutasyon kalkti).
        $add = fn(int $r, int $i): int => $r + $i;

        $this->assertSame(6, Enumerable::wrap([1, 2, 3])->aggregate($add, 0));
        // start yoksa ilk ogeler seed olur
        $this->assertSame(6, Enumerable::wrap([1, 2, 3])->aggregate($add));
        // resultFn donusumu
        $this->assertSame(600, Enumerable::wrap([1, 2, 3])->aggregate($add, 0, fn($r) => $r * 100));
    }

    public function testAggregateOnEmptyThrows(): void
    {
        // F.27-G6a (K4b): seed YOKKEN bos akis atar; seed VARSA resultFn(seed) doner.
        $this->expectException(\Gek\Collections\Exceptions\InvalidOperationException::class);
        Enumerable::wrap([])->aggregate(fn(int $r, int $i): int => $r + $i);
    }

    public function testCount(): void
    {
        $this->assertSame(3, Enumerable::wrap([1, 2, 3])->count());
        $this->assertSame(2, Enumerable::wrap([1, 2, 3, 4])->count(fn($v) => $v % 2 === 0));
    }

    // ---- tryGetNonEnumeratedCount --------------------------------------

    public function testTryGetNonEnumeratedCountForArray(): void
    {
        $count = 0;
        $this->assertTrue(Enumerable::wrap([1, 2, 3])->tryGetNonEnumeratedCount($count));
        $this->assertSame(3, $count);
    }

    public function testTryGetNonEnumeratedCountThroughSkipTake(): void
    {
        $count = 0;
        $this->assertTrue(Enumerable::range(0, 10)->skip(3)->tryGetNonEnumeratedCount($count));
        $this->assertSame(7, $count);

        $this->assertTrue(Enumerable::range(0, 10)->take(4)->tryGetNonEnumeratedCount($count));
        $this->assertSame(4, $count);
    }

    /**
     * Ctor'un ilk parametresi `iterable` kalmali (daralma = regresyon).
     *
     * Eski hali `Iterator` idi; IteratorAggregate olan nesneleri (o donemde
     * Spl sarmalayicilar) reddediyordu. Spl ailesi kaldirilsa da (F.19-0)
     * kilit gecerli: `Enumerable::wrap()` ve `asEnumerable()` her turlu
     * iterable'i kabul etmeli. (SplWrapperRegressionTest'ten tasindi.)
     */
    public function testConstructorFirstParamIsIterable(): void
    {
        $param = (new \ReflectionMethod(Enumerable::class, '__construct'))->getParameters()[0];

        // M6: tip `iterable|\Closure`. Reflection PHP 8.2+ `iterable`i
        // `Traversable|array` olarak acar; kilidin ruhu: her turlu
        // iterable girebilmeli + fabrika kabul edilmeli (genisleme).
        $type = (string) $param->getType();
        $this->assertStringContainsString('Traversable', $type);
        $this->assertStringContainsString('array', $type);
        $this->assertStringContainsString('Closure', $type);
    }
}
