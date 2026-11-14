<?php

namespace Gek\Collections\Tests\Enumerables;

use ArrayIterator;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\WhereIterator;
use Gek\Collections\Enumerables\Iterators\CombineIterator;
use Gek\Collections\Enumerables\Iterators\EntriesIterator;
use Gek\Collections\Enumerables\Iterators\FlipIterator;
use Gek\Collections\Enumerables\Iterators\MapWithKeysIterator;
use Gek\Collections\Enumerables\Iterators\OnlyValuesOrKeysIterator;
use Gek\Collections\Enumerables\Iterators\WithKeysIterator;
use Gek\Collections\Enumerables\TypeExpressionParser;
use Gek\Collections\Exceptions\InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * F.27-G6b — KeyingTrait kalanlari (withKeys/mapWithKeys/flip/entries/
 * values/keys/containsKey/has/combine) + TypeExpressionParser +
 * normalizeKeys kompozisyonu.
 *
 * KAE kurali (ders 69): anahtarlar KORUNUR mu, DUSER mi, URETILIR mi —
 * her testte toArray(true)/toArray(false) ayrimiyla kilitlenir.
 */
class EnumerableKeyingTest extends TestCase
{
    // ---- withKeys ----------------------------------------------------------

    public function testWithKeysProducesKeysFromIndex(): void
    {
        $result = Enumerable::wrap(['a', 'b'])
            ->withKeys(static fn($v, $i) => "k{$i}")
            ->toArray(true);

        $this->assertSame(['k0' => 'a', 'k1' => 'b'], $result);
    }

    public function testWithKeysReceivesIndexNotOldKey(): void
    {
        // Sozlesme: keyFn'in 2. parametresi SIRALAMA INDEKSI; eski anahtar
        // motor tarafindan bilincli okunmaz.
        $result = Enumerable::wrap(['x' => 1, 'y' => 2])
            ->withKeys(static fn($v, $i) => $i * 10)
            ->toArray(true);

        $this->assertSame([0 => 1, 10 => 2], $result);
    }

    public function testWithKeysPreservesCount(): void
    {
        $count = 0;
        $e = Enumerable::wrap([1, 2, 3])->withKeys(static fn($v, $i) => $i);
        $this->assertTrue($e->tryGetNonEnumeratedCount($count));
        $this->assertSame(3, $count);
    }

    public function testWithKeysDoubleConsumption(): void
    {
        // Fabrika modeli kilidi: iki tuketim de taze akis gormeli.
        $e = Enumerable::wrap(['a', 'b'])->withKeys(static fn($v, $i) => $i);
        $first = $e->toArray(true);
        $second = $e->toArray(true);
        $this->assertSame($first, $second);
    }

    // ---- mapWithKeys -------------------------------------------------------

    public function testMapWithKeysPairMapping(): void
    {
        $result = Enumerable::wrap(['a', 'b'])
            ->mapWithKeys(static fn($v, $k): ?array => [$k, strtoupper($v)])
            ->toArray(true);

        $this->assertSame([0 => 'A', 1 => 'B'], $result);
    }

    public function testMapWithKeysNullSkipsElement(): void
    {
        $result = Enumerable::wrap([1, 2, 3])
            ->mapWithKeys(static fn($v, $k): ?array => $v === 2 ? null : ["n{$v}", $v * 2])
            ->toArray(true);

        $this->assertSame(['n1' => 2, 'n3' => 6], $result);
    }

    public function testMapWithKeysInvalidReturnThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Enumerable::wrap([1])
            ->mapWithKeys(static fn($v, $k) => 'dizi-degil')
            ->toArray();
    }

    public function testMapWithKeysCountIsNone(): void
    {
        // null-atlama eleme yapar: sayim devralinamaz.
        $count = 0;
        $e = Enumerable::wrap([1, 2, 3])->mapWithKeys(static fn($v, $k): ?array => [$v, $v]);
        $this->assertFalse($e->tryGetNonEnumeratedCount($count));
    }

    // ---- flip ---------------------------------------------------------------

    public function testFlipSwapsKeysAndValues(): void
    {
        $result = Enumerable::wrap(['a' => 1, 'b' => 2])
            ->flip()
            ->toArray(true);

        $this->assertSame([1 => 'a', 2 => 'b'], $result);
    }

    public function testFlipCollisionKeepsBothRecords(): void
    {
        // CAKISMA POLITIKASI YOKTUR: akis cakisan anahtarlari tasir;
        // tekillik terminalde cozulur (G6c KeyConflict konusu).
        $stream = Enumerable::wrap(['a' => 1, 'b' => 1])->flip();
        $pairs = [];
        foreach ($stream as $k => $v) {
            $pairs[] = [$k, $v];
        }
        $this->assertSame([[1, 'a'], [1, 'b']], $pairs);
    }

    public function testFlipPreservesCount(): void
    {
        $count = 0;
        $this->assertTrue(Enumerable::wrap(['a' => 1, 'b' => 2])->flip()->tryGetNonEnumeratedCount($count));
        $this->assertSame(2, $count);
    }

    // ---- entries / values / keys --------------------------------------------

    public function testEntriesYieldsTuplesWithSequentialKeys(): void
    {
        $result = Enumerable::wrap(['a' => 1, 'b' => 2])
            ->entries()
            ->toArray(true);

        $this->assertSame([['a', 1], ['b', 2]], $result);
    }

    public function testValuesDropsKeys(): void
    {
        $result = Enumerable::wrap(['a' => 1, 'b' => 2])
            ->values()
            ->toArray(true);

        $this->assertSame([0 => 1, 1 => 2], $result);
    }

    public function testKeysYieldsOldKeysAsValues(): void
    {
        $result = Enumerable::wrap(['a' => 1, 'b' => 2])
            ->keys()
            ->toArray(false);

        $this->assertSame(['a', 'b'], $result);
    }

    public function testKeysSequentialReindexOfValues(): void
    {
        // keys() cikis anahtari sequential int'tir (yield anahtarsiz);
        // deger = eski anahtar. toArray(true) ile cikis anahtarlari gorunur.
        $result = Enumerable::wrap(['a' => 1, 'b' => 2])->keys()->toArray(true);
        $this->assertSame([0 => 'a', 1 => 'b'], $result);
    }

    public function testValuesKeysPreserveCount(): void
    {
        $c1 = 0;
        $c2 = 0;
        $this->assertTrue(Enumerable::wrap(['a' => 1])->values()->tryGetNonEnumeratedCount($c1));
        $this->assertTrue(Enumerable::wrap(['a' => 1])->keys()->tryGetNonEnumeratedCount($c2));
        $this->assertSame(1, $c1);
        $this->assertSame(1, $c2);
    }

    // ---- containsKey / has ---------------------------------------------------

    public function testContainsKey(): void
    {
        $e = Enumerable::wrap(['a' => 1, 'b' => 2]);
        $this->assertTrue($e->containsKey('a'));
        $this->assertFalse($e->containsKey('z'));
    }

    public function testContainsKeyUsesComparer(): void
    {
        // F.25-C emsali: ozel esitlik olcusu anahtar ayagina uygulanir.
        $ci = new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return is_string($x) && is_string($y) && strcasecmp($x, $y) === 0;
            }

            public function getHashCodeObject(mixed $obj): int
            {
                return is_string($obj) ? \crc32(strtolower($obj)) : 0;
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

        $this->assertTrue(Enumerable::wrap(['A' => 1])->containsKey('a', $ci));
        $this->assertFalse(Enumerable::wrap(['A' => 1])->containsKey('a'));
    }

    public function testContainsKeyFloatKeyNotCoerced(): void
    {
        // Default EC === semantigi: 1.0 float ile 1 int AYRI anahtardir
        // (madde 53 altin-model koersiyon tuzaginin Enumerable ayagi).
        // DIKKAT: dizi literalinde PHP float anahtari int'e KOERSIYONLAR —
        // float anahtari yalniz generator korur (yield anahtari oldugu gibi
        // tasir). Her iddia TAZE generator: tuketilmis generator geri sarmaz
        // (cift-tuketim kilidi degil, KAE kilidi — ders 74).
        $src = static function () {
            yield 1.0 => 'x';
        };
        $this->assertTrue(
            Enumerable::wrap($src())->containsKey(1.0),
            'float anahtar kendi tipiyle bulunur.'
        );
        $this->assertFalse(
            Enumerable::wrap($src())->containsKey(1),
            '=== ayrimi: float anahtar int ile eslesmez.'
        );
    }

    public function testHasIsContainsKeyAlias(): void
    {
        $e = Enumerable::wrap(['a' => 1]);
        $this->assertSame($e->containsKey('a'), $e->has('a'));
        $this->assertSame($e->containsKey('z'), $e->has('z'));
        $this->assertTrue($e->has('a'));
    }

    // ---- combine --------------------------------------------------------------

    public function testCombinePairsValuesWithKeys(): void
    {
        $result = Enumerable::wrap(['v1', 'v2'])
            ->combine(['k1', 'k2'])
            ->toArray(true);

        $this->assertSame(['k1' => 'v1', 'k2' => 'v2'], $result);
    }

    public function testCombineShortestStreamStops(): void
    {
        // array_combine'in esit-uzunluk sartindan bilincli sapma: uzun
        // taraftaki fazlalar SESSIZ dusurulur (kopya sozlesmesi, probe CB2/CB3).
        $short = Enumerable::wrap(['v1'])->combine(['k1', 'k2'])->toArray(true);
        $this->assertSame(['k1' => 'v1'], $short);

        $long = Enumerable::wrap(['v1', 'v2', 'v3'])->combine(['k1', 'k2'])->toArray(true);
        $this->assertSame(['k1' => 'v1', 'k2' => 'v2'], $long);
    }

    public function testCombineReadsValuesOfKeySourceNotKeys(): void
    {
        // Anahtar kaynaginin KENDI ANAHTARLARI okunmaz; degerleri anahtar olur.
        $result = Enumerable::wrap(['v1', 'v2'])
            ->combine(['ignored' => 'k1', 'ignored2' => 'k2'])
            ->toArray(true);

        $this->assertSame(['k1' => 'v1', 'k2' => 'v2'], $result);
    }

    public function testCombineCountIsMinOfSources(): void
    {
        $count = 0;
        $e = Enumerable::wrap(['v1', 'v2'])->combine([1, 2, 3]);
        $this->assertTrue($e->tryGetNonEnumeratedCount($count));
        $this->assertSame(2, $count);
    }

    public function testCombineArrayKeySourceDoubleConsumption(): void
    {
        // Fabrika modeli kilidi: dizi anahtar kaynagi her tuketimde taze
        // factory'den gelir; ikinci tuketim ayni sonucu uretir.
        $e = Enumerable::wrap(['v1', 'v2'])->combine(['k1', 'k2']);
        $first = $e->toArray(true);
        $second = $e->toArray(true);
        $this->assertSame(['k1' => 'v1', 'k2' => 'v2'], $first);
        $this->assertSame($first, $second, 'combine cift tuketimde ayni sonucu uretmeli');
    }

    // ---- normalizeKeys kompozisyon kilidi ------------------------------------

    public function testNormalizeKeysIsCompositionOfValuesAndEntries(): void
    {
        // Kompozisyon kilidi (kullanici onayi 14.11): normalizeKeys(false)
        // values(), normalizeKeys(true) entries() ile birebir ayni KAE uretir.
        $src = ['a' => 1, 'b' => 2];
        $this->assertSame(
            Enumerable::wrap($src)->values()->toArray(true),
            Enumerable::wrap($src)->normalizeKeys(false)->toArray(true)
        );
        $this->assertSame(
            Enumerable::wrap($src)->entries()->toArray(true),
            Enumerable::wrap($src)->normalizeKeys(true)->toArray(true)
        );
    }

    // ---- TypeExpressionParser --------------------------------------------------

    public function testParserScalarKeywords(): void
    {
        $int = TypeExpressionParser::compile('int');
        $this->assertTrue($int(1));
        $this->assertFalse($int('1'));
        $this->assertFalse($int(1.0));

        $str = TypeExpressionParser::compile('string');
        $this->assertTrue($str('a'));
        $this->assertFalse($str(1));
    }

    public function testParserUnionIntersectionPrecedence(): void
    {
        // "&" "|" uzerinden baskindir: "int|bool&string" = "int|(bool&string)".
        $fn = TypeExpressionParser::compile('int|bool&string');
        $this->assertTrue($fn(1));
        $this->assertFalse($fn(true));
        $this->assertFalse($fn('a'));

        // Parantez onceligi degistirir.
        $fn2 = TypeExpressionParser::compile('(int|bool)&string');
        $this->assertFalse($fn2(1));
    }

    public function testParserNullableSugar(): void
    {
        $fn = TypeExpressionParser::compile('?int');
        $this->assertTrue($fn(1));
        $this->assertTrue($fn(null));
        $this->assertFalse($fn('a'));
    }

    public function testParserClassInterfaceEnum(): void
    {
        $fn = TypeExpressionParser::compile(\Countable::class);
        // Dizi count() kabul eder ama Countable UYGULAMAZ — instanceof false.
        $this->assertFalse($fn([]));
        $this->assertTrue($fn(new \ArrayIterator([])));
        $this->assertFalse($fn(1));
    }

    public function testParserInvalidExpressionsThrow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TypeExpressionParser::compile('int||float');
    }

    public function testParserEmptyExpressionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TypeExpressionParser::compile('   ');
    }

    public function testParserUnknownTypeThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TypeExpressionParser::compile('YokBoyleBirTip');
    }

    // ---- Motor birim testleri (IteratorUnitTest kalibi: ctor + iterator_to_array) --

    public function testWithKeysIteratorUnit(): void
    {
        $it = new WithKeysIterator(new ArrayIterator(['a', 'b']), static fn($v, $i) => strtoupper($v));
        $this->assertSame(['A' => 'a', 'B' => 'b'], iterator_to_array($it, true));
        $this->assertSame(2, $it->findCount());
        // Yon-bagli: index uretigi icin reversed kisayolu YOK.
        $this->assertNull($it->reversed());
    }

    // Motor birim testleri iki child tipiyle kurulur (ikisi de ZORUNLU):
    //  - findCount kilidi: Countable child (ArrayIterator) — inheritCount'un
    //    is_countable dali. (WhereIterator child'inde null DOGRU durumdur;
    //    WhereIterator eleme motoru oldugundan sayimini devredemez.)
    //  - reversed kilidi: zincir dugumu (WhereIterator) — reversedChild'in
    //    EnumerableChainInterface dali. (Duz ArrayIterator'da reversed null
    //    dogrudur; tamponlama gerekir.)

    private function chainChild(array $items): WhereIterator
    {
        return new WhereIterator(new ArrayIterator($items), static fn(mixed $v): bool => true);
    }

    public function testMapWithKeysIteratorUnit(): void
    {
        $it = new MapWithKeysIterator(
            $this->chainChild([1, 2]),
            static fn($v, $k): ?array => $v === 2 ? null : [$v, $v * 10]
        );
        $this->assertSame([1 => 10], iterator_to_array($it, true));
        // null-atlama eleme yapar: sayim HICBIR child tipinde devralinamaz.
        $this->assertNull($it->findCount());
        $this->assertNull(
            (new MapWithKeysIterator(
                new ArrayIterator([1, 2]),
                static fn($v, $k): ?array => [$v, $v]
            ))->findCount(),
            'Countable childde de null (eleme motoru).'
        );
        $this->assertNotNull($it->reversed());
    }

    public function testFlipIteratorUnit(): void
    {
        $it = new FlipIterator($this->chainChild(['a' => 1, 'b' => 2]));
        $this->assertSame([1 => 'a', 2 => 'b'], iterator_to_array($it, true));
        $this->assertNotNull($it->reversed());
        $this->assertSame(
            2,
            (new FlipIterator(new ArrayIterator(['a' => 1, 'b' => 2])))->findCount()
        );
    }

    public function testEntriesIteratorUnit(): void
    {
        $it = new EntriesIterator($this->chainChild(['a' => 1]));
        $this->assertSame([['a', 1]], iterator_to_array($it, true));
        $this->assertNotNull($it->reversed());
        $this->assertSame(
            1,
            (new EntriesIterator(new ArrayIterator(['a' => 1])))->findCount()
        );
    }

    public function testOnlyValuesOrKeysIteratorUnit(): void
    {
        $values = new OnlyValuesOrKeysIterator($this->chainChild(['a' => 1, 'b' => 2]));
        $this->assertSame([1, 2], iterator_to_array($values, true));

        $keys = new OnlyValuesOrKeysIterator($this->chainChild(['a' => 1, 'b' => 2]), true);
        $this->assertSame(['a', 'b'], iterator_to_array($keys, false));
        $this->assertNotNull($keys->reversed());

        $countable = new OnlyValuesOrKeysIterator(new ArrayIterator(['a' => 1, 'b' => 2]));
        $this->assertSame(2, $countable->findCount());
    }

    public function testCombineIteratorUnit(): void
    {
        $it = new CombineIterator(new ArrayIterator(['v1', 'v2']), new ArrayIterator(['k1', 'k2']));
        $this->assertSame(['k1' => 'v1', 'k2' => 'v2'], iterator_to_array($it, true));
        $this->assertSame(2, $it->findCount());
        // Iki-akisli motor: ikinci akis terslenmedigi icin reversed YOK.
        $this->assertNull($it->reversed());
    }

    public function testCombineIteratorUncountableSources(): void
    {
        $gen = (static function () {
            yield 'k1';
            yield 'k2';
        })();
        $it = new CombineIterator(new ArrayIterator(['v1']), $gen);
        $this->assertNull($it->findCount());
        $this->assertSame(['k1' => 'v1'], iterator_to_array($it, true));
    }
}
