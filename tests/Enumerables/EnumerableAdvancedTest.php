<?php

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Comparer;
use Gek\Collections\Dictionary;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\Grouping;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * Enumerable ileri seviye: groupBy, join, groupJoin, selectMany, zip,
 * sequenceEqual, single, cast, order/orderBy/thenBy, toDictionary,
 * toGroupedArray, toGroupedDictionary, normalizeKeys, cache.
 */
class EnumerableAdvancedTest extends TestCase
{
    // ---- groupBy ---------------------------------------------------------

    public function testGroupByBasic(): void
    {
        $data = [
            ['name' => 'Ali', 'dept' => 'IT'],
            ['name' => 'Ayşe', 'dept' => 'IT'],
            ['name' => 'Mehmet', 'dept' => 'HR'],
            ['name' => 'Fatma', 'dept' => 'HR'],
        ];

        $groups = Enumerable::wrap($data)
            ->groupBy(fn($r) => $r['dept'])
            ->toArray();

        $this->assertCount(2, $groups);

        // Her grup bir Grouping nesnesidir; getKey() ile anahtara erişilir
        $keys = array_map(fn($g) => $g->getKey(), $groups);
        $this->assertEqualsCanonicalizing(['IT', 'HR'], $keys);

        // IT grubu 2 eleman, HR grubu 2 eleman
        $itGroup = null;
        $hrGroup = null;
        foreach ($groups as $g) {
            if ($g->getKey() === 'IT') $itGroup = $g;
            if ($g->getKey() === 'HR') $hrGroup = $g;
        }
        $this->assertSame(2, $itGroup->count());
        $this->assertSame(2, $hrGroup->count());
    }

    public function testGroupByWithElementSelector(): void
    {
        $data = [
            ['name' => 'Ali', 'dept' => 'IT'],
            ['name' => 'Ayşe', 'dept' => 'IT'],
            ['name' => 'Mehmet', 'dept' => 'HR'],
        ];

        $groups = Enumerable::wrap($data)
            ->groupBy(fn($r) => $r['dept'], fn($r) => $r['name'])
            ->toArray();

        $this->assertCount(2, $groups);

        $itGroup = null;
        $hrGroup = null;
        foreach ($groups as $g) {
            if ($g->getKey() === 'IT') $itGroup = $g;
            if ($g->getKey() === 'HR') $hrGroup = $g;
        }

        $this->assertSame(['Ali', 'Ayşe'], iterator_to_array($itGroup, false));
        $this->assertSame(['Mehmet'], iterator_to_array($hrGroup, false));
    }

    public function testGroupBySingleGroup(): void
    {
        $groups = Enumerable::wrap([1, 2, 3])
            ->groupBy(fn($v) => 'all')
            ->toArray();

        $this->assertCount(1, $groups);
        $group = $groups[0];
        $this->assertSame('all', $group->getKey());
        $this->assertSame([1, 2, 3], iterator_to_array($group, false));
    }

    public function testGroupByEmpty(): void
    {
        $groups = Enumerable::empty()
            ->groupBy(fn($v) => $v)
            ->toArray();

        $this->assertSame([], $groups);
    }

    // ---- join ------------------------------------------------------------

    public function testJoinBasic(): void
    {
        $outer = [
            ['id' => 1, 'name' => 'Ali'],
            ['id' => 2, 'name' => 'Ayşe'],
            ['id' => 3, 'name' => 'Mehmet'],
        ];
        $inner = [
            ['empId' => 1, 'role' => 'Dev'],
            ['empId' => 2, 'role' => 'QA'],
        ];

        $result = Enumerable::wrap($outer)
            ->join(
                $inner,
                fn($o) => $o['id'],
                fn($i) => $i['empId'],
                fn($o, $i) => $o['name'] . ':' . $i['role']
            )
            ->toArray();

        $this->assertSame(['Ali:Dev', 'Ayşe:QA'], $result);
    }

    public function testJoinNoMatch(): void
    {
        $outer = [['id' => 1]];
        $inner = [['empId' => 99]];

        $result = Enumerable::wrap($outer)
            ->join($inner, fn($o) => $o['id'], fn($i) => $i['empId'], fn($o, $i) => 'x')
            ->toArray();

        $this->assertSame([], $result);
    }

    public function testJoinMultipleMatches(): void
    {
        $outer = [['id' => 1, 'name' => 'Ali']];
        $inner = [
            ['empId' => 1, 'role' => 'Dev'],
            ['empId' => 1, 'role' => 'Lead'],
        ];

        $result = Enumerable::wrap($outer)
            ->join($inner, fn($o) => $o['id'], fn($i) => $i['empId'], fn($o, $i) => $o['name'] . ':' . $i['role'])
            ->toArray();

        $this->assertSame(['Ali:Dev', 'Ali:Lead'], $result);
    }

    // ---- groupJoin -------------------------------------------------------

    public function testGroupJoin(): void
    {
        $outer = [
            ['id' => 1, 'name' => 'Ali'],
            ['id' => 2, 'name' => 'Ayşe'],
            ['id' => 3, 'name' => 'Mehmet'],
        ];
        $inner = [
            ['empId' => 1, 'task' => 'A'],
            ['empId' => 1, 'task' => 'B'],
            ['empId' => 2, 'task' => 'C'],
        ];

        $result = Enumerable::wrap($outer)
            ->groupJoin(
                $inner,
                fn($o) => $o['id'],
                fn($i) => $i['empId'],
                fn($o, $tasks) => $o['name'] . ':' . count($tasks)
            )
            ->toArray();

        $this->assertSame(['Ali:2', 'Ayşe:1', 'Mehmet:0'], $result);
    }

    // ---- selectMany ------------------------------------------------------

    public function testSelectManyBasic(): void
    {
        $result = Enumerable::wrap([1, 2, 3])
            ->selectMany(fn($v) => range(1, $v))
            ->toArray();

        $this->assertSame([1, 1, 2, 1, 2, 3], $result);
    }

    public function testSelectManyWithStrings(): void
    {
        $result = Enumerable::wrap(['ab', 'cd'])
            ->selectMany(fn($s) => str_split($s))
            ->toArray();

        $this->assertSame(['a', 'b', 'c', 'd'], $result);
    }

    public function testSelectManyEmptyInner(): void
    {
        $result = Enumerable::wrap([1, 2, 3])
            ->selectMany(fn($v) => $v === 2 ? [] : [$v])
            ->toArray();

        $this->assertSame([1, 3], $result);
    }

    // ---- zip -------------------------------------------------------------

    public function testZipTwo(): void
    {
        $result = Enumerable::wrap([1, 2, 3])
            ->zip(['a', 'b', 'c', 'd'])
            ->toArray();

        // Kısa dizi kadar (3)
        $this->assertCount(3, $result);
        $this->assertSame([1, 'a'], $result[0]);
        $this->assertSame([2, 'b'], $result[1]);
        $this->assertSame([3, 'c'], $result[2]);
    }

    public function testZipTwoWithSelector(): void
    {
        $result = Enumerable::wrap([1, 2, 3])
            ->zip(['a', 'b', 'c'], null, fn($x, $y) => "$x$y")
            ->toArray();

        $this->assertSame(['1a', '2b', '3c'], $result);
    }

    public function testZipThree(): void
    {
        $result = Enumerable::wrap([1, 2])
            ->zip(['a', 'b'], [10, 20])
            ->toArray();

        $this->assertCount(2, $result);
        $this->assertSame([1, 'a', 10], $result[0]);
        $this->assertSame([2, 'b', 20], $result[1]);
    }

    public function testZipThreeWithSelector(): void
    {
        $result = Enumerable::wrap([1, 2])
            ->zip(['a', 'b'], [10, 20], fn($x, $y, $z) => $x + $z)
            ->toArray();

        $this->assertSame([11, 22], $result);
    }

    public function testZipEmpty(): void
    {
        $result = Enumerable::empty()->zip([1, 2])->toArray();
        $this->assertSame([], $result);
    }

    // ---- sequenceEqual ---------------------------------------------------

    public function testSequenceEqualTrue(): void
    {
        $this->assertTrue(
            Enumerable::wrap([1, 2, 3])->sequenceEqual([1, 2, 3])
        );
    }

    public function testSequenceEqualFalseDifferentOrder(): void
    {
        $this->assertFalse(
            Enumerable::wrap([1, 2, 3])->sequenceEqual([3, 2, 1])
        );
    }

    public function testSequenceEqualFalseDifferentLength(): void
    {
        $this->assertFalse(
            Enumerable::wrap([1, 2])->sequenceEqual([1, 2, 3])
        );
    }

    public function testSequenceEqualEmpty(): void
    {
        $this->assertTrue(Enumerable::empty()->sequenceEqual([]));
        $this->assertFalse(Enumerable::empty()->sequenceEqual([1]));
    }

    /** F.25-C B1 REVIZE — POZITIF: varsayilan LINQ semantigi, anahtarlar olcuye girmez. */
    public function testSequenceEqualCompareKeysFalseIgnoresKeys(): void
    {
        $this->assertTrue(
            Enumerable::wrap(['a' => 1, 'b' => 2])->sequenceEqual([1, 2]),
            'compareKeys varsayilani false: degerler esit ise anahtar farki onemsiz.'
        );
    }

    /** F.25-C B1 REVIZE — NEGATIF KONTROL: ayni girdi, bayrak acik -> false. */
    public function testSequenceEqualCompareKeysTrueRejectsKeyMismatch(): void
    {
        $this->assertFalse(
            Enumerable::wrap(['a' => 1, 'b' => 2])->sequenceEqual([1, 2], null, true),
            'Bayrak acikken anahtar uyusmazligi false uretmeli (pozitif+negatif cifti).'
        );
        $this->assertTrue(
            Enumerable::wrap(['a' => 1, 'b' => 2])->sequenceEqual(['a' => 1, 'b' => 2], null, true),
            'Anahtarlar da esit ise bayrak acikken true.'
        );
    }

    /** F.25-C A KARARI — anahtar olcusu degerle ayni equality comparer. */
    public function testSequenceEqualCompareKeysUsesSameComparerForKeys(): void
    {
        $ci = new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                if (is_string($x) && is_string($y)) {
                    return strcasecmp($x, $y) === 0;
                }
                return $x === $y;
            }

            public function getHashCodeObject(mixed $obj): int
            {
                return is_string($obj) ? \crc32(strtolower($obj)) : \spl_object_id($obj);
            }

            public function __invoke(mixed $x, mixed $y): bool
            {
                return $this->equalsObjects($x, $y);
            }

            public function equals(mixed $other): bool
            {
                return false;
            }

            public function getHashCode(): int
            {
                return 0;
            }
        };

        $this->assertTrue(
            Enumerable::wrap(['A' => 1])->sequenceEqual(['a' => 1], $ci, true),
            'A karari: anahtar ayagi degerle ayni olcuyu kullanir (case-insensitive).'
        );
        $this->assertFalse(
            Enumerable::wrap(['A' => 1])->sequenceEqual(['a' => 1], null, true),
            'Default (strict) olcuyle "A" != "a".'
        );
    }

    /** F.25-C — bayrak acikken deger uyusmazligi yine false. */
    public function testSequenceEqualCompareKeysValueMismatchStillFalse(): void
    {
        $this->assertFalse(
            Enumerable::wrap(['a' => 1, 'b' => 2])->sequenceEqual(['a' => 1, 'b' => 99], null, true)
        );
    }

    /** F.25-C B2 — sayim kisayolu yuruyusu bastirir (sayilabilir ama tuketilemez kaynak). */
    public function testSequenceEqualCountShortcutSkipsEnumeration(): void
    {
        $second = new class implements \Countable, \IteratorAggregate {
            public function count(): int
            {
                return 2;
            }

            public function getIterator(): \Iterator
            {
                throw new \LogicException('Sayim kisayolu varken iterasyon baslamamali.');
            }
        };

        $this->assertFalse(Enumerable::wrap([1, 2, 3])->sequenceEqual($second));
    }

    public function testSequenceEqualSurfaceLock(): void
    {
        // F.27-G6a (K5, madde 2.11 REV): esitlik tarafinda callable SERBEST.
        foreach ([EnumerableInterface::class, Enumerable::class] as $class) {
            $params = (new \ReflectionMethod($class, 'sequenceEqual'))->getParameters();
            $this->assertCount(3, $params, $class);
            $this->assertSame(
                ['second', 'equalityComparer', 'compareKeys'],
                array_map(static fn(\ReflectionParameter $p): string => $p->getName(), $params),
                $class
            );
            $this->assertStringContainsString(
                'callable',
                (string) $params[1]->getType(),
                $class . ': esitlik tarafinda callable SERBEST (madde 2.11 REV).'
            );
            $this->assertFalse($params[2]->getDefaultValue(), $class);
        }
    }

    // ---- single / singleOrNull / singleOrDefault -------------------------

    public function testSingle(): void
    {
        $this->assertSame(42, Enumerable::wrap([42])->single());
    }

    public function testSingleEmptyThrows(): void
    {
        $this->expectException(InvalidOperationException::class);
        Enumerable::empty()->single();
    }

    public function testSingleMultipleThrows(): void
    {
        $this->expectException(InvalidOperationException::class);
        Enumerable::wrap([1, 2])->single();
    }

    public function testSingleWithPredicate(): void
    {
        $this->assertSame(2, Enumerable::wrap([1, 2, 3])->single(fn($v) => $v === 2));
    }

    public function testSingleOrNullEmpty(): void
    {
        // F.27-G6a (K1): OrNull kalkti. "yok" -> singleEntry ATAR;
        // singleEntryOrDefault gercek default doner (nullable DEGIL).
        $this->assertSame([0, 'D'], Enumerable::empty()->singleEntryOrDefault([0, 'D']));
        $this->expectException(\Gek\Collections\Exceptions\InvalidOperationException::class);
        Enumerable::empty()->singleEntry();
    }

    public function testSingleOrNullMultiple(): void
    {
        // F.27-G6a (K1 + m4): coklu eslesme hicbir varyantta YUTULMAZ, atar.
        $this->expectException(\Gek\Collections\Exceptions\InvalidOperationException::class);
        Enumerable::wrap([1, 2])->singleEntryOrDefault([0, 'D']);
    }

    public function testSingleOrDefault(): void
    {
        $this->assertSame(99, Enumerable::empty()->singleOrDefault(99));
        $this->assertSame(42, Enumerable::wrap([42])->singleOrDefault(99));
    }

    // ---- cast (F.27-G6b sozlesme gocu: strict varsayilan + coerce bayragi) --
    // ESKI kilitler (sessiz intval/strval/floatval coerce + callable hedef)
    // YON DEGISTIRDI (kullanici karari 14.11 — secenek 2, kopya modeli);
    // kilitler SILINMEDI, tersine cevrildi + pozitif kontrol eklendi (ders 76).

    public function testCastToInt(): void
    {
        // YON DEGISTI: varsayilan STRICT — '1' string'i int degil, atar
        // (ESKI sessiz intval(['1','2','3'])->[1,2,3] kaldirildi).
        $this->expectException(InvalidArgumentException::class);
        Enumerable::wrap(['1', '2', '3'])->cast('int')->toArray();
    }

    public function testCastToIntCoerce(): void
    {
        // Pozitif kontrol: coerce=true ESKI donusum semantiginin yerini alir.
        $this->assertSame(
            [1, 2, 3],
            Enumerable::wrap(['1', '2', '3'])->cast('int', coerce: true)->toArray()
        );
    }

    public function testCastToString(): void
    {
        // YON DEGISTI: strict modda int -> string uyusmaz, atar.
        $this->expectException(InvalidArgumentException::class);
        Enumerable::wrap([1, 2, 3])->cast('string')->toArray();
    }

    public function testCastToStringCoerce(): void
    {
        $this->assertSame(
            ['1', '2', '3'],
            Enumerable::wrap([1, 2, 3])->cast('string', coerce: true)->toArray()
        );
    }

    public function testCastToFloat(): void
    {
        // YON DEGISTI: strict modda int -> float uyusmaz, atar.
        $this->expectException(InvalidArgumentException::class);
        Enumerable::wrap([1, 2, 3])->cast('float')->toArray();
    }

    public function testCastToFloatCoerce(): void
    {
        $this->assertSame(
            [1.0, 2.0, 3.0],
            Enumerable::wrap([1, 2, 3])->cast('float', coerce: true)->toArray()
        );
    }

    public function testCastWithCallable(): void
    {
        // YON DEGISTI (madde 2.28 yuzey daralmas1): callable hedef KALKTI
        // (imza string) — TypeError. Ozel donusumun evi select (asagida).
        $this->expectException(\TypeError::class);
        Enumerable::wrap([1, 2, 3])->cast(fn($v) => $v * 10);
    }

    public function testCastSelectIsTheTransformationHome(): void
    {
        // Pozitif kontrol: callable cast'in kullanim amaci select ile aynen
        // karsilaniyor (yuzey kalkti, yetenek kalkmadi).
        $this->assertSame(
            [10, 20, 30],
            Enumerable::wrap([1, 2, 3])->select(fn($v) => $v * 10)->toArray()
        );
    }

    public function testCastStrictPassesMatchingValuesUnchanged(): void
    {
        // strict uyum: deger OLDUGU GIBI gecer, donusum YOK (kimlik).
        $obj = new \stdClass();
        $result = Enumerable::wrap([1, 2])->cast('int')->toArray();
        $this->assertSame([1, 2], $result);
        $objResult = Enumerable::wrap([$obj])->cast('object')->toArray();
        $this->assertSame([$obj], $objResult, 'strict ayni nesneyi kopyalamaz/cevirmez');
    }

    public function testCastStrictTypeExpression(): void
    {
        // strict hedef TypeExpressionParser grameri: bilesik ifade serbest.
        // DIKKAT: strict ELEMEZ, kontrol eder — uyusuz deger akista olursa
        // atar (ofType'dan fark1; eleme istenirse ofType).
        $this->assertSame(
            [1, 2.5],
            Enumerable::wrap([1, 2.5])->cast('int|float')->toArray()
        );
        $this->assertSame(
            [1, null],
            Enumerable::wrap([1, null])->cast('?int')->toArray()
        );
    }

    public function testCastStrictCompoundRejectsMismatchedValue(): void
    {
        // Pozitif kontrol: bilesik ifade de ELEMEZ — uyusuz degerde atar.
        $this->expectException(InvalidArgumentException::class);
        Enumerable::wrap([1, 'a'])->cast('int|float')->toArray();
    }

    public function testCastCoerceRejectsCompoundExpression(): void
    {
        // coerce hedefi yalin tip ister; bilesik ifade reddedilir (eager).
        $this->expectException(InvalidArgumentException::class);
        Enumerable::wrap([1])->cast('int|float', coerce: true);
    }

    public function testCastCoerceClassConstructs(): void
    {
        // coerce + concrete class: new $type($v) (ESKI class dal1 paritesi).
        $result = Enumerable::wrap(['2020-01-01'])
            ->cast(\DateTime::class, coerce: true)
            ->toArray();
        $this->assertInstanceOf(\DateTime::class, $result[0]);
        $this->assertSame('2020-01-01', $result[0]->format('Y-m-d'));
    }

    public function testCastCoerceRejectsInterface(): void
    {
        // interface/enum `new` ile uretilemez — tanimsiz hedef (eager).
        $this->expectException(InvalidArgumentException::class);
        Enumerable::wrap([1])->cast(\Countable::class, coerce: true);
    }

    public function testCastInvalidTargetThrowsEager(): void
    {
        // Eager parite: gecersiz hedef tuketimden ONCE atar (ESKI zamanlama).
        $this->expectException(InvalidArgumentException::class);
        Enumerable::wrap([1])->cast('YokBoyleBirTip');
    }

    // ---- order / orderBy / thenBy ----------------------------------------

    /** @requires extension intl */
    public function testOrderAscending(): void
    {
        $result = Enumerable::wrap([3, 1, 2])->order()->toArray();
        $this->assertSame([1, 2, 3], $result);
    }

    /** @requires extension intl */
    public function testOrderDescending(): void
    {
        $result = Enumerable::wrap([1, 3, 2])->orderDescending()->toArray();
        $this->assertSame([3, 2, 1], $result);
    }

    /** @requires extension intl */
    public function testOrderBy(): void
    {
        $data = [
            ['name' => 'Charlie', 'age' => 30],
            ['name' => 'Alice', 'age' => 25],
            ['name' => 'Bob', 'age' => 35],
        ];

        $result = Enumerable::wrap($data)
            ->orderBy(fn($r) => $r['age'], null)
            ->select(fn($r) => $r['name'])
            ->toArray();

        $this->assertSame(['Alice', 'Charlie', 'Bob'], $result);
    }

    /** @requires extension intl */
    public function testOrderByDescending(): void
    {
        $data = [
            ['name' => 'Charlie', 'age' => 30],
            ['name' => 'Alice', 'age' => 25],
            ['name' => 'Bob', 'age' => 35],
        ];

        $result = Enumerable::wrap($data)
            ->orderByDescending(fn($r) => $r['age'], null)
            ->select(fn($r) => $r['name'])
            ->toArray();

        $this->assertSame(['Bob', 'Charlie', 'Alice'], $result);
    }

    /** @requires extension intl */
    public function testThenBy(): void
    {
        $data = [
            ['dept' => 'IT', 'name' => 'Zara'],
            ['dept' => 'IT', 'name' => 'Ali'],
            ['dept' => 'HR', 'name' => 'Mehmet'],
            ['dept' => 'HR', 'name' => 'Ayşe'],
        ];

        $result = Enumerable::wrap($data)
            ->orderBy(fn($r) => $r['dept'], null)
            ->thenBy(fn($r) => $r['name'], null)
            ->select(fn($r) => $r['name'])
            ->toArray();

        $this->assertSame(['Ayşe', 'Mehmet', 'Ali', 'Zara'], $result);
    }

    /** @requires extension intl */
    public function testThenByDescending(): void
    {
        $data = [
            ['dept' => 'IT', 'name' => 'Zara'],
            ['dept' => 'IT', 'name' => 'Ali'],
            ['dept' => 'HR', 'name' => 'Mehmet'],
            ['dept' => 'HR', 'name' => 'Ayşe'],
        ];

        $result = Enumerable::wrap($data)
            ->orderBy(fn($r) => $r['dept'], null)
            ->thenByDescending(fn($r) => $r['name'], null)
            ->select(fn($r) => $r['name'])
            ->toArray();

        $this->assertSame(['Mehmet', 'Ayşe', 'Zara', 'Ali'], $result);
    }

    /** @requires extension intl */
    public function testOrderByKey(): void
    {
        // Anahtarlar alfabetik: a, b, c -> değerler: 1, 2, 3
        $result = Enumerable::wrap(['c' => 3, 'a' => 1, 'b' => 2])
            ->orderByKey()
            ->toArray(true);

        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $result);
    }

    // ---- toDictionary ----------------------------------------------------

    public function testToDictionary(): void
    {
        $d = Enumerable::wrap([1, 2, 3, 4])
            ->toDictionary(fn($v) => "key$v", fn($v) => $v * 10);

        $this->assertInstanceOf(Dictionary::class, $d);
        $this->assertSame(4, $d->count());
        $this->assertSame(10, $d['key1']);
        $this->assertSame(40, $d['key4']);
    }

    public function testToDictionaryWithKeys(): void
    {
        $d = Enumerable::wrap(['a' => 1, 'b' => 2])
            ->toDictionary();

        $this->assertSame(1, $d['a']);
        $this->assertSame(2, $d['b']);
    }

    // ---- toGroupedArray / toGroupedDictionary ----------------------------

    public function testToGroupedArray(): void
    {
        $result = Enumerable::wrap([1, 2, 3, 4, 5, 6])
            ->toGroupedArray(fn($v) => $v % 2 === 0 ? 'even' : 'odd');

        $this->assertSame([1, 3, 5], $result['odd']);
        $this->assertSame([2, 4, 6], $result['even']);
    }

    public function testToGroupedDictionary(): void
    {
        $d = Enumerable::wrap([1, 2, 3, 4])
            ->toGroupedDictionary(fn($v) => $v % 2 === 0 ? 'even' : 'odd');

        $this->assertInstanceOf(Dictionary::class, $d);
        $this->assertSame(2, $d->count());
    }

    // ---- normalizeKeys (F.27-G6b: values/entries kompozisyonu) -----------

    public function testNormalizeKeys(): void
    {
        $result = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3])
            ->normalizeKeys()
            ->toArray();

        $this->assertSame([0 => 1, 1 => 2, 2 => 3], $result);
    }

    /**
     * F.27-G6b: preserveOldKeys=true ESKI KeyValuePair uretimini KALKTI,
     * G6a Entry tuple'ina gecti (madde 2.28 m2). ESKI kilit KeyValuePair
     * alanlarini okuyordu; yon degisti, tersine cevrildi + pozitif kontrol.
     */
    public function testNormalizeKeysPreserveOldKeysYieldsEntryTuple(): void
    {
        $result = Enumerable::wrap(['a' => 1, 'b' => 2])
            ->normalizeKeys(true)
            ->toArray();

        $this->assertSame([['a', 1], ['b', 2]], $result);
        // Pozitif kontrol: KeyValuePair DEGIL, dizi.
        $this->assertIsArray($result[0]);
        $this->assertNotInstanceOf(KeyValuePair::class, $result[0]);
    }

    /**
     * F.27-G6b iyilestirmesi: sayim kisa yolu artik korunur (ESKI
     * COUNT_NONE bilincli kirildi — values/entries sayi korur).
     */
    public function testNormalizeKeysCountShortcutPreserved(): void
    {
        $count = 0;
        $this->assertTrue(
            Enumerable::wrap(['a' => 1, 'b' => 2])->normalizeKeys()->tryGetNonEnumeratedCount($count),
            'normalizeKeys sayim kisa yolunu korumali (G6b).'
        );
        $this->assertSame(2, $count);
    }

    // ---- cache -----------------------------------------------------------

    public function testCache(): void
    {
        $counter = 0;
        $gen = (function () use (&$counter) {
            for ($i = 1; $i <= 5; $i++) {
                $counter++;
                yield $i;
            }
        })();

        $cached = Enumerable::wrap($gen)->cache();

        $this->assertSame([1, 2, 3, 4, 5], $cached->toArray());
        $countAfterFirst = $counter;

        // İkinci turda generator tekrar çalışmamalı
        $this->assertSame([1, 2, 3, 4, 5], $cached->toArray());
        $this->assertSame($countAfterFirst, $counter);
    }

    // ---- elementAt / elementAtOrDefault / elementAtOrNull ----------------

    public function testElementAt(): void
    {
        $this->assertSame(2, Enumerable::wrap([1, 2, 3])->elementAt(1));
    }

    public function testElementAtOutOfRangeThrows(): void
    {
        $this->expectException(\Gek\Collections\Exceptions\ArgumentOutOfRangeException::class);
        Enumerable::wrap([1, 2])->elementAt(5);
    }

    public function testElementAtOrDefault(): void
    {
        $this->assertSame(99, Enumerable::wrap([1, 2])->elementAtOrDefault(5, 99));
        $this->assertSame(2, Enumerable::wrap([1, 2])->elementAtOrDefault(1, 99));
    }

    public function testElementAtOrNull(): void
    {
        // F.27-G6a (K1/K2): elementAtOrNull kalkti; elementAtOrDefault(int,null).
        $this->assertNull(Enumerable::wrap([1, 2])->elementAtOrDefault(5, null));
        $this->assertSame(2, Enumerable::wrap([1, 2])->elementAtOrDefault(1, null));
    }

    // ---- first / last / firstOrDefault / lastOrDefault -------------------

    public function testFirst(): void
    {
        $this->assertSame(1, Enumerable::wrap([1, 2, 3])->first());
    }

    public function testFirstEmptyThrows(): void
    {
        $this->expectException(InvalidOperationException::class);
        Enumerable::empty()->first();
    }

    public function testFirstWithPredicate(): void
    {
        $this->assertSame(3, Enumerable::wrap([1, 2, 3])->first(fn($v) => $v > 2));
    }

    public function testLast(): void
    {
        $this->assertSame(3, Enumerable::wrap([1, 2, 3])->last());
    }

    public function testLastEmptyThrows(): void
    {
        $this->expectException(InvalidOperationException::class);
        Enumerable::empty()->last();
    }

    public function testFirstOrDefault(): void
    {
        $this->assertSame(99, Enumerable::empty()->firstOrDefault(99));
        $this->assertSame(1, Enumerable::wrap([1, 2])->firstOrDefault(99));
    }

    public function testLastOrDefault(): void
    {
        $this->assertSame(99, Enumerable::empty()->lastOrDefault(99));
        $this->assertSame(3, Enumerable::wrap([1, 2, 3])->lastOrDefault(99));
    }

    // ---- all / any -------------------------------------------------------

    public function testAll(): void
    {
        $this->assertTrue(Enumerable::wrap([2, 4, 6])->all(fn($v) => $v % 2 === 0));
        $this->assertFalse(Enumerable::wrap([2, 3, 6])->all(fn($v) => $v % 2 === 0));
        $this->assertTrue(Enumerable::empty()->all(fn($v) => false));
    }

    public function testAny(): void
    {
        $this->assertTrue(Enumerable::wrap([1, 2, 3])->any());
        $this->assertFalse(Enumerable::empty()->any());
        $this->assertTrue(Enumerable::wrap([1, 2, 3])->any(fn($v) => $v > 2));
        $this->assertFalse(Enumerable::wrap([1, 2])->any(fn($v) => $v > 2));
    }

    // ---- maxBy / minBy ---------------------------------------------------

    /** @requires extension intl */
    public function testMaxBy(): void
    {
        $data = [
            ['name' => 'Ali', 'score' => 80],
            ['name' => 'Ayşe', 'score' => 95],
            ['name' => 'Mehmet', 'score' => 70],
        ];

        $result = Enumerable::wrap($data)->maxBy(fn($r) => $r['score']);
        $this->assertSame('Ayşe', $result['name']);
    }

    /** @requires extension intl */
    public function testMinBy(): void
    {
        $data = [
            ['name' => 'Ali', 'score' => 80],
            ['name' => 'Ayşe', 'score' => 95],
            ['name' => 'Mehmet', 'score' => 70],
        ];

        $result = Enumerable::wrap($data)->minBy(fn($r) => $r['score']);
        $this->assertSame('Mehmet', $result['name']);
    }

    /** @requires extension intl */
    public function testMaxByEmpty(): void
    {
        // F.27-G6a (K3): bos akista maxBy artik ATAR (ESKI null kaldirildi).
        $this->expectException(\Gek\Collections\Exceptions\InvalidOperationException::class);
        Enumerable::empty()->maxBy(fn($v) => $v);
    }

    // ---- toList ------------------------------------------------------------

    public function testToList(): void
    {
        // F.25-B gocu: toArrayList kalkti; ayni iddia toList uzerinden
        // yasiyor (madde 2.17 revizyon — kilidin yonu cevrildi, silinmedi).
        $al = Enumerable::wrap([1, 2, 3])->toList();
        $this->assertInstanceOf(\Gek\Collections\ArrayList::class, $al);
        $this->assertSame([1, 2, 3], $al->toArray());
    }

    // ---- exceptBy / intersectBy / unionBy --------------------------------

    public function testExceptBy(): void
    {
        // F.27-G4 sozlesme gocui (karar 3): ikinci akis karsilastirilacak
        // ANAHTARLARIN KENDISINI tasir; selector yalnizca birinci akisa
        // uygulanir (.NET ExceptBy paritesi). ESKI kilit ['World','Hi'] idi
        // (ikinci akisa da selector uygulanirdi) — yon degisti, tersine
        // cevrildi + pozitif kontrol asagida.
        $result = Enumerable::wrap(['Hello', 'World', 'Hi'])
            ->exceptBy(['HELLO'], fn($s) => strtolower($s))
            ->toArray();

        $this->assertSame(['Hello', 'World', 'Hi'], $result);

        // Pozitif kontrol: ikinci akis selector'un urettigi anahtari HAM
        // tasirsa eleme gerceklesir (selector bos mu, semantik mi ayrimi).
        $this->assertSame(
            ['World', 'Hi'],
            Enumerable::wrap(['Hello', 'World', 'Hi'])
                ->exceptBy(['hello'], fn($s) => strtolower($s))
                ->toArray(),
            'ikinci akis ham anahtarla eslesirse oge elenir'
        );
    }

    public function testIntersectBy(): void
    {
        $result = Enumerable::wrap(['Hello', 'World'])
            ->intersectBy(['hello', 'FOO'], fn($s) => strtolower($s))
            ->toArray();

        $this->assertSame(['Hello'], $result);
    }

    public function testUnionBy(): void
    {
        $result = Enumerable::wrap(['Hello', 'World'])
            ->unionBy(['hello', 'FOO'], fn($s) => strtolower($s))
            ->toArray();

        $this->assertCount(3, $result);
        $this->assertContains('Hello', $result);
        $this->assertContains('World', $result);
        $this->assertContains('FOO', $result);
    }

    // ---- F.26-F1: Grouping yuzey kilidi (debug_backtrace + Iterator RED) --

    /**
     * Madde 7.1 tedavisi + madde 4.1/4.12: Grouping'de magic uclus ve
     * InternalAccessPerms beyaz-listesi OLMAMALI (debug_backtrace anti-pattern'i
     * silindi; Lookup'un tum erisimi public getter/setter uzerinden) ve sinif
     * Iterator DEGIL IteratorAggregate uygulamali (generator govde, madde 4.12).
     */
    public function testGroupingSurfaceLocks(): void
    {
        $rc = new \ReflectionClass(Grouping::class);

        // Magic uclus + whitelist YOK (olu kod geri gelmesin)
        foreach (['__get', '__set', '__call'] as $magic) {
            $this->assertFalse($rc->hasMethod($magic), "Grouping::{$magic}() OLMAMALI (madde 7.1)");
        }
        $this->assertFalse(
            array_key_exists('InternalAccessPerms', $rc->getConstants()),
            'InternalAccessPerms sabiti OLMAMALI'
        );

        // Iterator DEGIL, IteratorAggregate (madde 4.1 + 4.12)
        $this->assertFalse(
            $rc->implementsInterface(\Iterator::class),
            'Grouping Iterator UYGULAMAMALI (madde 4.1)'
        );
        $this->assertTrue(
            $rc->implementsInterface(\IteratorAggregate::class),
            'Grouping IteratorAggregate uygulamali (madde 4.12)'
        );

        // Gezinti durumu alani YOK (Iterator state'i self'te yasardi)
        $this->assertFalse($rc->hasProperty('index'), 'index alanı OLMAMALI');
    }

    /**
     * Cift tuketim kilidi: ayni Grouping uzerinde iki ayri foreach taze
     * uretec gormeli. Eski Iterator modelinde gezinme durumu self'te
     * yasadigi icin ikinci tur bos/eksik donerdi (madde 4.12 self-Iterator RED
     * kaniti). Ayni sekilde ic ice iki tur (zip deseni) bagimsiz olmali.
     */
    public function testGroupingDoubleConsumption(): void
    {
        $group = Enumerable::wrap([1, 2, 3])
            ->groupBy(fn($v) => 'all')
            ->toArray()[0];

        $first = iterator_to_array($group, false);
        $second = iterator_to_array($group, false);
        $this->assertSame([1, 2, 3], $first);
        $this->assertSame([1, 2, 3], $second, 'ikinci tuketim ayni sirayi vermeli');

        // Ic ice iki tur: 3x3=9 (self-Iterator tuzağinda 3 cikardi)
        $product = 0;
        foreach ($group as $a) {
            foreach ($group as $b) {
                $product += $a * $b;
            }
        }
        $this->assertSame(36, $product, 'ic ice turlar bagimsiz uretec gormeli');
    }
}
