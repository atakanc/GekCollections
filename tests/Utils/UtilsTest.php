<?php

namespace Gek\Collections\Tests\Utils;

use Gek\Collections\Comparer;
use Gek\Collections\Utils\BitHelper;
use Gek\Collections\Utils\CollectionHelper;
use Gek\Collections\Utils\HashHelpers;
use Gek\Collections\Utils\Str;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use PHPUnit\Framework\TestCase;
use SplFixedArray;

/**
 * Utils: HashHelpers, CollectionHelper, BitHelper, Str.
 */
class UtilsTest extends TestCase
{
    // ---- HashHelpers -----------------------------------------------------

    public function testIsPrime(): void
    {
        $this->assertTrue(HashHelpers::IsPrime(2));
        $this->assertTrue(HashHelpers::IsPrime(3));
        $this->assertTrue(HashHelpers::IsPrime(7));
        $this->assertTrue(HashHelpers::IsPrime(97));
        $this->assertFalse(HashHelpers::IsPrime(4));
        $this->assertFalse(HashHelpers::IsPrime(100));
        $this->assertFalse(HashHelpers::IsPrime(1));
    }

    public function testGetPrimeReturnsPrimeAtLeastMin(): void
    {
        $this->assertSame(3, HashHelpers::GetPrime(1));
        $this->assertSame(3, HashHelpers::GetPrime(3));
        $this->assertSame(7, HashHelpers::GetPrime(4));
        $this->assertSame(11, HashHelpers::GetPrime(8));
        // Primes dizisinde 101 yok; 100'den buyuk ilk prime 107
        $this->assertSame(107, HashHelpers::GetPrime(100));
    }

    public function testGetPrimeNegativeThrows(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        HashHelpers::GetPrime(-1);
    }

    public function testExpandPrime(): void
    {
        $this->assertGreaterThan(3, HashHelpers::ExpandPrime(3));
        $this->assertGreaterThan(7, HashHelpers::ExpandPrime(7));
        // Her zaman prime olmalı
        $expanded = HashHelpers::ExpandPrime(100);
        $this->assertTrue(HashHelpers::IsPrime($expanded));
    }

    // ---- CollectionHelper ------------------------------------------------

    public function testFloatLeft(): void
    {
        $arr = new SplFixedArray(5);
        $arr[0] = 1; $arr[1] = 2; $arr[2] = 3; $arr[3] = 4; $arr[4] = 5;

        CollectionHelper::floatLeft($arr, 1, 2);
        // [1, 2, 3, 4, 5] -> offset 1'den 2 eleman sola kaydır -> [1, 4, 5, ?, ?]
        $this->assertSame(1, $arr[0]);
        $this->assertSame(4, $arr[1]);
        $this->assertSame(5, $arr[2]);
    }

    public function testFloatLeftInvalidOffsetThrows(): void
    {
        $arr = new SplFixedArray(3);
        $arr[0] = 1; $arr[1] = 2; $arr[2] = 3;

        $this->expectException(ArgumentOutOfRangeException::class);
        CollectionHelper::floatLeft($arr, 5, 1);
    }

    public function testFloatRight(): void
    {
        $arr = new SplFixedArray(3);
        $arr[0] = 1; $arr[1] = 2; $arr[2] = 3;

        CollectionHelper::floatRight($arr, 1, 2);
        // [1, 2, 3] -> offset 1'den 2 eleman sağa kaydır -> [1, ?, ?, 2, 3]
        $this->assertSame(1, $arr[0]);
        $this->assertSame(2, $arr[3]);
        $this->assertSame(3, $arr[4]);
    }

    public function testBinarySearchFound(): void
    {
        $arr = new SplFixedArray(5);
        $arr[0] = 10; $arr[1] = 20; $arr[2] = 30; $arr[3] = 40; $arr[4] = 50;

        $this->assertSame(0, CollectionHelper::binarySearch($arr, 0, 5, 10));
        $this->assertSame(2, CollectionHelper::binarySearch($arr, 0, 5, 30));
        $this->assertSame(4, CollectionHelper::binarySearch($arr, 0, 5, 50));
    }

    public function testBinarySearchNotFound(): void
    {
        $arr = new SplFixedArray(5);
        $arr[0] = 10; $arr[1] = 20; $arr[2] = 30; $arr[3] = 40; $arr[4] = 50;

        // Bulunamazsa ~$lo (negatif) döner
        $result = CollectionHelper::binarySearch($arr, 0, 5, 25);
        $this->assertLessThan(0, $result);
    }

    public function testBinarySearchInvalidArgsThrows(): void
    {
        $arr = new SplFixedArray(3);
        $arr[0] = 1; $arr[1] = 2; $arr[2] = 3;

        $this->expectException(ArgumentOutOfRangeException::class);
        CollectionHelper::binarySearch($arr, -1, 3, 2);
    }

    // ---- BitHelper -------------------------------------------------------

    public function testBitHelperMarkUnmark(): void
    {
        $arr = [0, 0];
        $bh = new BitHelper($arr, true);

        $bh->markBit(0);
        $this->assertTrue($bh->isMarked(0));
        $this->assertFalse($bh->isMarked(1));

        $bh->markBit(1);
        $this->assertTrue($bh->isMarked(0));
        $this->assertTrue($bh->isMarked(1));

        $bh->unmarkBit(0);
        $this->assertFalse($bh->isMarked(0));
        $this->assertTrue($bh->isMarked(1));
    }

    public function testBitHelperClear(): void
    {
        $arr = [5, 10];
        $bh = new BitHelper($arr, true);
        $this->assertSame([0, 0], $arr);
    }

    public function testToIntArrayLength(): void
    {
        $intSize = PHP_INT_SIZE * 8;
        $this->assertSame(0, BitHelper::ToIntArrayLength(0));
        $this->assertSame(1, BitHelper::ToIntArrayLength(1));
        $this->assertSame(1, BitHelper::ToIntArrayLength($intSize));
        $this->assertSame(2, BitHelper::ToIntArrayLength($intSize + 1));
    }

    // ---- Str -------------------------------------------------------------

    public function testStrFormat(): void
    {
        $this->assertSame('Merhaba Ali', Str::format('Merhaba {0}', 'Ali'));
        $this->assertSame('1 + 2 = 3', Str::format('{0} + {1} = {2}', 1, 2, 3));
        $this->assertSame('true', Str::format('{0}', true));
    }

    public function testStrFormatArrayParam(): void
    {
        $this->assertSame('a-b-c', Str::format('{0}-{1}-{2}', ['a', 'b', 'c']));
    }

    public function testStrFormatEscapedBraces(): void
    {
        $this->assertSame('{literal}', Str::format('{{literal}}'));
    }

    public function testStrEnsureMaximumLength(): void
    {
        $this->assertSame('abc', Str::ensureMaximumLength('abcdef', 3));
        $this->assertSame('abc...', Str::ensureMaximumLength('abcdef', 3, '...'));
        $this->assertSame('ab', Str::ensureMaximumLength('ab', 5));
    }

    public function testStrFixSpaces(): void
    {
        $this->assertSame('a b c', Str::fixSpaces('a   b  c'));
        $this->assertSame('a b c', Str::fixSpaces("a\tb\nc"));
    }

    public function testStrToArray(): void
    {
        $this->assertSame(['a', 'b', 'c'], Str::toArray('abc'));
        $this->assertSame(['ab', 'cd', 'e'], Str::toArray('abcde', null, 2));
    }

    public function testStrStartsWith(): void
    {
        $this->assertTrue(Str::startsWith('hello world', 'hello'));
        $this->assertFalse(Str::startsWith('hello world', 'world'));
        $this->assertTrue(Str::startsWith('Hello World', 'hello', true));
        $this->assertFalse(Str::startsWith('hello', null));
    }

    public function testStrEndsWith(): void
    {
        $this->assertTrue(Str::endsWith('hello world', 'world'));
        $this->assertFalse(Str::endsWith('hello world', 'hello'));
        $this->assertTrue(Str::endsWith('Hello World', 'WORLD', true));
    }

    public function testStrContains(): void
    {
        $this->assertTrue(Str::contains('hello world', 'world'));
        $this->assertFalse(Str::contains('hello world', 'xyz'));
        $this->assertTrue(Str::contains('Hello World', 'WORLD', true));
        $this->assertFalse(Str::contains('hello', null));
    }

    public function testStrContainsCount(): void
    {
        // "banana" = b,a,n,a,n,a -> 3 adet 'a'
        $this->assertSame(3, Str::containsCount('banana', 'a'));
        $this->assertSame(0, Str::containsCount('banana', 'z'));
    }

    public function testStrIndexOf(): void
    {
        // "hello" = h(0),e(1),l(2),l(3),o(4)
        $this->assertSame(0, Str::indexOf('hello', 'h'));
        $this->assertSame(2, Str::indexOf('hello', 'l'));
        $this->assertFalse(Str::indexOf('hello', 'z'));
    }

    public function testStrLastIndexOf(): void
    {
        $this->assertSame(3, Str::lastIndexOf('hello', 'l'));
        $this->assertSame(0, Str::lastIndexOf('hello', 'h'));
    }

    public function testStrLen(): void
    {
        $this->assertSame(5, Str::len('hello'));
        $this->assertSame(0, Str::len(''));
    }

    public function testStrEquals(): void
    {
        $this->assertTrue(Str::equals('abc', 'abc'));
        $this->assertFalse(Str::equals('abc', 'def'));
        $this->assertTrue(Str::equals('ABC', 'abc', true));
        $this->assertFalse(Str::equals('abc', 'ABC'));
    }

    public function testStrToLowerUpper(): void
    {
        $this->assertSame('abc', Str::toLowerCase('ABC'));
        $this->assertSame('ABC', Str::toUpperCase('abc'));
    }

    public function testStrUcFirstLcFirst(): void
    {
        $this->assertSame('Hello', Str::ucFirst('hello'));
        $this->assertSame('hello', Str::lcFirst('Hello'));
        $this->assertSame('', Str::ucFirst(''));
    }

    public function testStrToTitleCase(): void
    {
        $this->assertSame('Hello World', Str::toTitleCase('hello world'));
    }
}
