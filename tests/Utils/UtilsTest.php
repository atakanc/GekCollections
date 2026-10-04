<?php

namespace Gek\Collections\Tests\Utils;

use Gek\Collections\Comparer;
use Gek\Collections\Exceptions\InvalidArgumentException;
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

    // ---- Str: format -----------------------------------------------------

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

    public function testStrFormatDateTime(): void
    {
        $dt = new \DateTime('2026-10-03 12:34:56');
        $this->assertSame('2026-10-03 12:34:56', Str::format('{0}', $dt));
        $this->assertSame('03.10.2026', Str::format('{0:d.m.Y}', $dt));
    }

    // ---- Str: chars ------------------------------------------------------

    public function testStrCharsAscii(): void
    {
        $this->assertSame(['a', 'b', 'c'], Str::chars('abc'));
    }

    public function testStrCharsMultibyte(): void
    {
        // "Merhaba dünya": 13 karakter; 'ü' indeks 9 (M0 e1 r2 h3 a4 b5 a6 ' '7 d8 ü9)
        $chars = Str::chars('Merhaba dünya');
        $this->assertCount(13, $chars);
        $this->assertSame('d', $chars[8]);
        $this->assertSame('ü', $chars[9]);
    }

    public function testStrCharsEmpty(): void
    {
        $this->assertSame([], Str::chars(''));
    }

    public function testStrCharsInvalidEncodingThrows(): void
    {
        // $FF tek başına geçerli UTF-8 değil
        $this->expectException(InvalidArgumentException::class);
        Str::chars("\xFF\xFE", 'UTF-8');
    }

    // ---- Str: case conversion --------------------------------------------

    public function testStrToLowerUpper(): void
    {
        $this->assertSame('abc', Str::toLowerCase('ABC'));
        $this->assertSame('ABC', Str::toUpperCase('abc'));
    }

    public function testStrTurkishCaseLower(): void
    {
        // Türkçe: 'I' -> 'ı' (Any kuralı 'i' olurdu — dil farkı kanıtı)
        $this->assertSame('ı', Str::toLowerCase('I', null, 'tr'));
        $this->assertSame('i', Str::toLowerCase('İ', null, 'tr'));
        $this->assertSame('i', Str::toLowerCase('I'));
    }

    public function testStrTurkishCaseUpper(): void
    {
        // Türkçe: 'i' -> 'İ' (Any kuralı 'I' olurdu — dil farkı kanıtı)
        $this->assertSame('İ', Str::toUpperCase('i', null, 'tr'));
        $this->assertSame('I', Str::toUpperCase('ı', null, 'tr'));
        $this->assertSame('I', Str::toUpperCase('i'));
    }

    public function testStrToTitleCase(): void
    {
        $this->assertSame('Hello World', Str::toTitleCase('hello world'));
    }

    public function testStrUcFirstLcFirst(): void
    {
        $this->assertSame('Hello', Str::ucFirst('hello'));
        $this->assertSame('hello', Str::lcFirst('Hello'));
        $this->assertSame('', Str::ucFirst(''));
    }

    // ---- Str: caseInsensitiveEquals --------------------------------------

    public function testStrCaseInsensitiveEqualsNeutral(): void
    {
        // Dil-nötr fold: I/i eşittir; I/ı ve İ/i EŞİT DEĞİLDİR (byte tabanlı)
        $this->assertTrue(Str::caseInsensitiveEquals('I', 'i'));
        $this->assertTrue(Str::caseInsensitiveEquals('Merhaba', 'merhaba'));
        $this->assertFalse(Str::caseInsensitiveEquals('I', 'ı'));
        $this->assertFalse(Str::caseInsensitiveEquals('İ', 'i'));
        $this->assertFalse(Str::caseInsensitiveEquals('isik', 'işi'));
    }

    public function testStrCaseInsensitiveEqualsTurkish(): void
    {
        // .NET tr kuralı: I/ı çifti + İ/i çifti (iki ayrı eşitlik sınıfı):
        // 'I' == 'ı'  (ikisi de 'ı' olur)
        // 'İ' == 'i'  (ikisi de 'i' olur)
        // 'I' != 'i'  ve 'İ' != 'ı'  (farklı case pair)
        $this->assertTrue(Str::caseInsensitiveEquals('I', 'ı', 'tr'));
        $this->assertTrue(Str::caseInsensitiveEquals('İ', 'i', 'tr'));
        $this->assertTrue(Str::caseInsensitiveEquals('ISIK', 'ıSık', 'tr'));
        $this->assertFalse(Str::caseInsensitiveEquals('I', 'i', 'tr'));
        $this->assertFalse(Str::caseInsensitiveEquals('İ', 'ı', 'tr'));
        // s/ş AYRI karakterler — dil farkı bu ayrımı BOZMAMALI
        $this->assertFalse(Str::caseInsensitiveEquals('isik', 'işık', 'tr'));
    }

    public function testStrCaseInsensitiveEqualsGerman(): void
    {
        // de: ß == SS (üstel yol kararlaştırır)
        $this->assertTrue(Str::caseInsensitiveEquals('straße', 'STRASSE', 'de'));
        // Dil-nötr fold'da ß/SS eşit DEĞİLDİR (platform Unicode kuralı)
        $this->assertFalse(Str::caseInsensitiveEquals('straße', 'STRASSE'));
    }

    // ---- Str: search -----------------------------------------------------

    public function testStrStartsWith(): void
    {
        $this->assertTrue(Str::startsWith('hello world', 'hello'));
        $this->assertFalse(Str::startsWith('hello world', 'world'));
        $this->assertTrue(Str::startsWith('Hello World', 'hello', true));
        $this->assertFalse(Str::startsWith('hello', null));
        // 'dünya' ile BAŞLAMAZ (sonunda biter) — true case-insensitive kontrol
        $this->assertFalse(Str::startsWith('Merhaba dünya', 'dünya', true, null, 'tr'));
        $this->assertTrue(Str::startsWith('Merhaba Dünya', 'merhaba', true, null, 'tr'));
    }

    public function testStrEndsWith(): void
    {
        $this->assertTrue(Str::endsWith('hello world', 'world'));
        $this->assertFalse(Str::endsWith('hello world', 'hello'));
        $this->assertTrue(Str::endsWith('Hello World', 'WORLD', true));
        $this->assertFalse(Str::endsWith('hello', null));
    }

    public function testStrContains(): void
    {
        $this->assertTrue(Str::contains('hello world', 'world'));
        $this->assertFalse(Str::contains('hello world', 'xyz'));
        $this->assertTrue(Str::contains('Hello World', 'WORLD', true));
        $this->assertFalse(Str::contains('hello', null));
        // Türkçe: 'I' -> 'ı' (dil-duyarlı fold) — 'ı' arandığında bulunur
        $this->assertTrue(Str::contains('Istanbul', 'ı', true, null, 'tr'));
        // Dil-nötr fold'da 'I' -> 'i' -> 'ı' BULUNMAZ (platform Unicode kuralı)
        $this->assertFalse(Str::contains('Istanbul', 'ı', true));
    }

    public function testStrContainsCount(): void
    {
        // "banana" = b,a,n,a,n,a -> 3 adet 'a'
        $this->assertSame(3, Str::containsCount('banana', 'a'));
        $this->assertSame(0, Str::containsCount('banana', 'z'));
        $this->assertSame(0, Str::containsCount('banana', null));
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
        $this->assertSame(13, Str::len('Merhaba dünya'));
    }

    public function testStrEquals(): void
    {
        $this->assertTrue(Str::equals('abc', 'abc'));
        $this->assertFalse(Str::equals('abc', 'def'));
        $this->assertTrue(Str::equals('ABC', 'abc', true));
        $this->assertFalse(Str::equals('abc', 'ABC'));
    }

    // ---- Str: encoding ---------------------------------------------------

    public function testStrToUtf8FromExplicitLatin5(): void
    {
        // ISO-8859-9 "Merhaba dünya" (0xFC = ü)
        $latin5 = "Merhaba d\xFCnya";
        $this->assertSame('Merhaba dünya', Str::toUtf8($latin5, 'ISO-8859-9'));
    }

    public function testStrToUtf8Utf8PassThrough(): void
    {
        $utf8 = "Merhaba \xC3\xBCn\xC3\xA7\xC3\xBCz \xC4\xB0dil";
        $this->assertSame($utf8, Str::toUtf8($utf8, 'UTF-8'));
        // Ayraciz: UTF-8 zaten dogruysa convert YAPILMAZ (ayni string)
        $this->assertSame($utf8, Str::toUtf8($utf8));
    }

    public function testStrToUtf8DetectsLatin5(): void
    {
        // UTF-8'de GEÇERSIZ byte dizisi -> ISO-8859-9 adaya düşer
        $latin5 = "Merhaba d\xFCnya";
        $this->assertFalse(mb_check_encoding($latin5, 'UTF-8'));
        $this->assertSame('Merhaba dünya', Str::toUtf8($latin5));
    }

    public function testStrToUtf8StripsUtf8Bom(): void
    {
        // UTF-8 BOM + "dünya" (ü = C3 BC)
        $this->assertSame("d\xC3\xBCnya", Str::toUtf8("\xEF\xBB\xBF" . "d\xC3\xBCnya"));
    }

    public function testStrToUtf8StripsUtf16LeBom(): void
    {
        // UTF-16LE BOM + UTF-16LE "dünya" (d=64 00, ü=FC 00, n=6E 00, y=79 00, a=61 00)
        // BOM tanınır, body UTF-16LE olarak convert edilir, BOM sonuca DAHİL EDİLMEZ
        $utf16le = "\x64\x00\xFC\x00\x6E\x00\x79\x00\x61\x00";
        $this->assertSame("d\xC3\xBCnya", Str::toUtf8("\xFF\xFE" . $utf16le));
    }

    public function testStrToUtf8InvalidExplicitThrows(): void
    {
        // Tek başına $FF ISO-8859-9 için geçerli ama UTF-8 değil;
        // açık "UTF-8" denilip UTF-8 geçersiz veri verilirse temiz istisna
        $this->expectException(InvalidArgumentException::class);
        Str::toUtf8("\xFF\xFF", 'UTF-8');
    }

    public function testStrDetectEncodingUtf8(): void
    {
        $this->assertSame('UTF-8', Str::detectEncoding("Merhaba \xC3\xBCn\xC3\xA7\xC3\xBCz"));
    }

    public function testStrDetectEncodingLatin5(): void
    {
        $latin5 = "Merhaba d\xFCnya";
        $this->assertSame('ISO-8859-9', Str::detectEncoding($latin5));
    }

    public function testStrDetectEncodingCustomCandidates(): void
    {
        // Custom liste: UTF-8 geçersiz ama windows-1254 geçerli
        $latin5 = "Merhaba d\xFCnya";
        $this->assertSame('windows-1254', Str::detectEncoding($latin5, ['UTF-8', 'windows-1254']));
    }

    public function testStrDetectEncodingNoMatchThrows(): void
    {
        // UTF-8-only liste + UTF-8 geçersiz veri -> temiz istisna
        $this->expectException(InvalidArgumentException::class);
        Str::detectEncoding("\xFF\xFF", ['UTF-8']);
    }
}
