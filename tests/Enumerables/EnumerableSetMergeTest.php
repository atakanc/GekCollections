<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\Exceptions\InvalidOperationException;
use PHPUnit\Framework\TestCase;

/**
 * F.27-G4 — kume + birlesme ailesi sozlesme kilitleri.
 *
 * Kapsam (faz dosyasi G4 + kullanici onayli 8 karar):
 *  - karar 1: concat/concatAll anahtar DUSER (Enumerable seviyesi; motor
 *    seviyesi ConcatIteratorTest'te kilitli)
 *  - karar 2: intersect .NET tekillik kalibi (remove)
 *  - karar 3: exceptBy ikinci akis HAM anahtar (unionBy/intersectBy parite)
 *  - karar 4: merge yeni yuzey — uc politika, sira, sayim, EC
 *  - karar 7: sayim kisayollari (concat toplam, zip min, merge COUNT_NONE)
 *  - yeni yuzey: only / exceptKey (KeyFilterIterator iki yol + generator
 *    tampon korumasi + yon-bagimsiz reversed kisayolu)
 *  - F1/F3 kapanisi: bos generator ikinci akis artik THROW degil
 */
final class EnumerableSetMergeTest extends TestCase
{
    private const CI = 'ci';

    private static function ci(): EqualityComparerInterface
    {
        return new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                if (is_string($x) && is_string($y)) {
                    return strcasecmp($x, $y) === 0;
                }
                return $x === $y;
            }

            public function getHashCodeObject(mixed $obj): int
            {
                return is_string($obj) ? crc32(strtolower($obj)) : spl_object_id($obj);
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
    }

    #region karar 1: concat anahtar DUSER (zincir seviyesi)

    public function testConcatDropsKeysAtChainLevel(): void
    {
        $result = Enumerable::wrap(['a' => 1, 'b' => 2])->concat(['c' => 3])->toArray(true);
        $this->assertSame([0 => 1, 1 => 2, 2 => 3], $result);
    }

    public function testConcatAllDropsKeysAtChainLevel(): void
    {
        $result = Enumerable::wrap(['a' => 1])->concatAll(['b' => 2], ['c' => 3])->toArray(true);
        $this->assertSame([1, 2, 3], $result);
    }

    #endregion karar 1

    #region karar 2: intersect tekillik

    public function testIntersectDedupsFirstStreamRepeats(): void
    {
        // ESKI [2,2,3] idi; remove kalibi birinci akis tekrarini da tuketir.
        $this->assertSame([2, 3], Enumerable::wrap([1, 2, 2, 3])->intersect([2, 3])->toArray());
    }

    public function testIntersectSecondStreamRepeatsDoNotGrowResult(): void
    {
        $this->assertSame([2], Enumerable::wrap([1, 2, 3])->intersect([2, 2, 2])->toArray());
    }

    public function testIntersectKeysPreservedFirstSeen(): void
    {
        // Kume operatorleri anahtar KORUR (ilk gorulen) — SetTrait stratejisi.
        $result = Enumerable::wrap(['b' => 2, 'c' => 2, 'd' => 3])->intersect([2, 3])->toArray(true);
        $this->assertSame(['b' => 2, 'd' => 3], $result);
    }

    #endregion karar 2

    #region karar 3: exceptBy ikinci akis ham anahtar

    public function testExceptBySecondStreamCarriesRawKeys(): void
    {
        // Selector yalnizca birinci akisa; ['HELLO'] ham anahtari 'hello'
        // secimiyle eslesmez → hicbir sey elenmez.
        $result = Enumerable::wrap(['Hello', 'World'])
            ->exceptBy(['HELLO'], static fn(string $s): string => strtolower($s))
            ->toArray();
        $this->assertSame(['Hello', 'World'], $result);
    }

    public function testExceptByRawKeyMatchRemovesElement(): void
    {
        // Pozitif kontrol: ham anahtar eslesirse eleme gerceklesir.
        $result = Enumerable::wrap(['Hello', 'World'])
            ->exceptBy(['hello'], static fn(string $s): string => strtolower($s))
            ->toArray();
        $this->assertSame(['World'], $result);
    }

    #endregion karar 3

    #region karar 4: merge

    public function testMergeKeepsKeysAndInsertionOrder(): void
    {
        $result = Enumerable::wrap(['a' => 1, 'b' => 2])
            ->merge(['c' => 3, 'a' => 9], null, KeyConflict::FirstWins)
            ->toArray(true);
        // Cakismada KONUM degismez: 'a' ilk gordugu yerde kalir, deger FirstWins.
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $result);
    }

    public function testMergeFirstWins(): void
    {
        $result = Enumerable::wrap(['a' => 1])
            ->merge(['a' => 9], null, KeyConflict::FirstWins)
            ->toArray(true);
        $this->assertSame(['a' => 1], $result);
    }

    public function testMergeLastWins(): void
    {
        $result = Enumerable::wrap(['a' => 1])
            ->merge(['a' => 9], null, KeyConflict::LastWins)
            ->toArray(true);
        $this->assertSame(['a' => 9], $result);
    }

    public function testMergeThrowIsDefault(): void
    {
        $this->expectException(InvalidOperationException::class);
        Enumerable::wrap(['a' => 1])->merge(['a' => 9])->toArray();
    }

    public function testMergeNoConflictWithThrowSucceeds(): void
    {
        // Pozitif kontrol: Throw politikasi cakissiz akista sessiz gecmeli.
        $result = Enumerable::wrap(['a' => 1])->merge(['b' => 2])->toArray(true);
        $this->assertSame(['a' => 1, 'b' => 2], $result);
    }

    public function testMergeUsesEqualityComparerForKeys(): void
    {
        // ci EC: 'A' ile 'a' ayni anahtar → cakisma FirstWins ile cozulur.
        $result = Enumerable::wrap(['a' => 1])
            ->merge(['A' => 9], self::ci(), KeyConflict::FirstWins)
            ->toArray();
        $this->assertCount(1, $result);
        $this->assertSame(1, array_values($result)[0]);
    }

    public function testMergeCountIsExactDespiteNoCountShortcut(): void
    {
        // Karar 7 + K-O: MergeIterator::findCount null (LAZY korunur); sayim
        // O(n) tam gezintiyle DOGRU olmali. F.27-G6c-3b-5: kapi 1 (chain
        // findCount) null → DUR kurali → tam gezinti; try=false parite.
        $e = Enumerable::wrap(['a' => 1, 'b' => 2])->merge(['c' => 3]);
        $n = 0;
        $this->assertFalse($e->tryGetNonEnumeratedCount($n), 'merge sayim kisayolu YOK (karar 7)');
        $this->assertSame(3, $e->count());
    }

    public function testMergeDoubleConsumption(): void
    {
        // DURUM TASIMAZ: motor ornegi iki kez okunabilir (map getIterator
        // govdesinde kurulur).
        $e = Enumerable::wrap(['a' => 1])->merge(['b' => 2]);
        $this->assertSame(['a' => 1, 'b' => 2], $e->toArray(true));
        $this->assertSame(['a' => 1, 'b' => 2], $e->toArray(true));
    }

    #endregion karar 4

    #region yeni yuzey: only / exceptKey

    public function testOnlyKeepsMatchingKeys(): void
    {
        $result = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3])->only(['a', 'c'])->toArray(true);
        $this->assertSame(['a' => 1, 'c' => 3], $result);
    }

    public function testExceptKeyDropsMatchingKeys(): void
    {
        $result = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3])->exceptKey(['a', 'c'])->toArray(true);
        $this->assertSame(['b' => 2], $result);
    }

    public function testOnlyWithNonScalarKeysUsesHashSetPath(): void
    {
        // float anahtar native yolda int'e cast olur (1.5 -> 1) ve 2 ile
        // CARISIRDI — motor bu tuzaigi fark edip HashSet yoluna duser.
        // Yanlis yol secilseydi sonuc 'y' olurdu (1.5→1→2 eslesmesi).
        // Anahtarlar addKeyValue + generator ile verilir: PHP dizi literal'i
        // float'i int'e cast ettigi icin literal bu testi KURAMAZ.
        $src = new Dictionary();
        $src->addKeyValue(1.5, 'x');
        $src->addKeyValue(2, 'y');
        $keys = (static function (): \Generator {
            yield 1.5;
        })();
        $result = $src->asEnumerable()->only($keys)->toArray();
        $this->assertCount(1, $result);
        $this->assertSame('x', array_values($result)[0], 'HashSet yolu: 1.5 != 2');
    }

    public function testOnlyWithEqualityComparerObjectKeys(): void
    {
        // ICERİK-hash üreten EC: object'lerde spl_object_id DEGIL id
        // property hash'lenir — aksi halde "esit ama farkli hash" kovasi
        // nedeniyle contains bulunamaz (EC sozlesmesi: equals ⇒ esit hash).
        $ec = new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                if ($x instanceof \stdClass && $y instanceof \stdClass) {
                    return $x->id === $y->id;
                }
                return $x === $y;
            }

            public function getHashCodeObject(mixed $obj): int
            {
                return $obj instanceof \stdClass ? crc32((string) $obj->id) : spl_object_id($obj);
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
        $k1 = new \stdClass();
        $k1->id = 'a';
        $k2 = new \stdClass();
        $k2->id = 'a';
        // Ayni icerikli farkli object anahtarlar: EC ile eslesir (identity
        // olsaydi eslesmez, sonuc bos kalirdi — ayirt edici kurgu).
        $src = new Dictionary(null, $ec);
        $src->addKeyValue($k1, 'v');
        $result = $src->asEnumerable()->only([$k2], $ec)->toArray();
        $this->assertCount(1, $result);
        $this->assertSame('v', array_values($result)[0]);
    }

    public function testOnlyBuffersGeneratorKeys(): void
    {
        // TEK-TUKETIM KORUMASI: $keys generator'i kurulumda tamponlanir;
        // zincir iki kez okunsa da kume dolu kalir.
        $keys = (static function (): \Generator {
            yield 'b';
            yield 'd';
        })();
        $e = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4])->only($keys);
        $this->assertSame(['b' => 2, 'd' => 4], $e->toArray(true));
        $this->assertSame(['b' => 2, 'd' => 4], $e->toArray(true), 'ikinci tur da tam kumeyle calismali');
    }

    public function testKeyFilterIsDirectionIndependent(): void
    {
        // Yon-bagimsiz motor: reversed kisayolu (reversedViaClone) sonucu
        // ters sirada AYNEN uretmeli.
        $e = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3])->only(['a', 'c']);
        $this->assertSame(['c' => 3, 'a' => 1], $e->reverse()->toArray(true));
    }

    #endregion yeni yuzey

    #region karar 7: sayim kisayollari

    public function testConcatCountIsSum(): void
    {
        $e = Enumerable::wrap([1, 2])->concat([3]);
        $n = 0;
        $this->assertTrue($e->tryGetNonEnumeratedCount($n));
        $this->assertSame(3, $n);
    }

    public function testConcatAllCountIsSum(): void
    {
        $e = Enumerable::wrap([1])->concatAll([2], [3, 4]);
        $n = 0;
        $this->assertTrue($e->tryGetNonEnumeratedCount($n));
        $this->assertSame(4, $n);
    }

    public function testConcatWithGeneratorSourceHasNoCount(): void
    {
        $gen = (static function (): \Generator {
            yield 9;
        })();
        $n = 0;
        $this->assertFalse(Enumerable::wrap([1])->concat($gen)->tryGetNonEnumeratedCount($n));
    }

    public function testZipCountIsMin(): void
    {
        $e = Enumerable::wrap([1, 2, 3])->zip(['a', 'b']);
        $n = 0;
        $this->assertTrue($e->tryGetNonEnumeratedCount($n));
        $this->assertSame(2, $n);
    }

    public function testZipCountWithGeneratorHasNoCount(): void
    {
        $gen = (static function (): \Generator {
            yield 'a';
        })();
        $n = 0;
        $this->assertFalse(Enumerable::wrap([1, 2])->zip($gen)->tryGetNonEnumeratedCount($n));
    }

    #endregion karar 7

    #region F1/F3 kapanisi: bos generator ikinci akis

    public function testEmptyGeneratorSecondStreamNoLongerThrows(): void
    {
        // ESKI Except/ExceptBy rewind-foreach tuzağı (F.27 faz dosyasi F1/F3
        // probe vakalari): "Cannot traverse an already closed generator".
        // Yeni motor new HashSet($second) ile tek geciste kurar.
        $empty = (static function (): \Generator {
            yield from [];
        })();
        $this->assertSame([1, 2], Enumerable::wrap([1, 2])->except($empty)->toArray());

        $empty2 = (static function (): \Generator {
            yield from [];
        })();
        $this->assertSame([1, 2], Enumerable::wrap([1, 2])->exceptBy($empty2, static fn($v) => $v)->toArray());
    }

    public function testSetFamilyDoubleConsumptionWithArraySources(): void
    {
        // DURUM TASIMAZ kilidi: dizi kaynaklarla iki tur esit (ESKI G1
        // probe paritesi; motor artik ctor'da set kurmuyor).
        $e = Enumerable::wrap([1, 2, 2, 3])->intersect([2, 3]);
        $first = $e->toArray();
        $second = $e->toArray();
        $this->assertSame([2, 3], $first);
        $this->assertSame($first, $second);
    }

    #endregion F1/F3 kapanisi
}
