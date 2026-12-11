<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\ArrayList;
use Gek\Collections\CollectionType;
use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Madde 2.3 — `Enumerable` STATELESS: karsilastirici DURUMU tasimaz.
 *
 * F.21-5 ile ctor / wrap / asEnumerable karsilastirici parametrelerini
 * kaybetti. Bu dosya artik STATELES modeli kilitler:
 *  - Yuzey kilidi: Enumerable ctor ve wrap TEK parametre; asEnumerable PARAMETRESIZ.
 *  - Durum kilidi: `_equalityComparer` / `_comparer` ALANLARI YOK.
 *  - Davranis kilidi: her operasyon karsilastiricisini per-call alir;
 *    verilmezse varsayilan (`EqualityComparer::Default()` / `Comparer::Default()`)
 *    kullanim aninda cozulur.
 *  - Zincir kilidi: `derive()` taserilecek durum tasimadigi icin zincir
 *    per-call karsilastiriciyi sessizce DUSER — bu bilincli sozlesmedir.
 *
 * Eski F.17 testleri (ctor/wrap comparer, S-2 zincir aktarimi, S-1 ctor-u-ezme)
 * bu karar ile geersizlestigi icin buradan cikarildi; karsitlari asagida.
 */
final class EnumerableComparerTest extends TestCase
{
    #region helpers

    /**
     * Case-insensitive string eşitliği (EQ). Hash = crc32(lowercase) → eşit
     * nesneler aynı bucket'a düşer (F.18 uyarısı: equals + hash BİRLİKTE).
     */
    private static function ciEqualityComparer(): EqualityComparerInterface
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
                if (is_string($obj)) {
                    return \crc32(strtolower($obj));
                }
                return \spl_object_id($obj);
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

    /** Azalan (descending) sıralama (CMP). */
    private static function descendingComparer(): ComparerInterface
    {
        return new class implements ComparerInterface {
            public function compare(mixed $a, mixed $b): int
            {
                return $b <=> $a;
            }

            public function __invoke(mixed $a, mixed $b): int
            {
                return $this->compare($a, $b);
            }
        };
    }

    #endregion helpers

    #region yuzey + durum kilitleri (madde 2.3)

    /**
     * MADDE 2.3 yuzey kilidi: ureticiler karsilastirici parametresi ALMAZ.
     * Reflection ile kilitlenir ki yuzey sessizce geri gelmesin.
     */
    public function testFactoriesExposeNoComparerParameters(): void
    {
        // F.27-G6c-3b-5: ctor TEK parametre — yalniz kaynak (kopya paritesi;
        // dahili sayim fabrikasi `countFn` KALKTI, sayim resolveCount uc-
        // kapiyla kaynagin tipinden cozulur). KARSILASTIRICI parametresi
        // hâlâ YOK (madde 2.3 kilidi) — pozitif kontrol: parametre adi.
        $ctorParams = (new ReflectionMethod(Enumerable::class, '__construct'))->getParameters();
        $this->assertCount(1, $ctorParams, 'Enumerable::__construct yalniz kaynak parametresi tasimali');
        $this->assertSame('source', $ctorParams[0]->getName(), 'tek parametre source olmali (countFn geri gelmesin)');
        $this->assertSame(
            1,
            (new ReflectionMethod(Enumerable::class, 'wrap'))->getNumberOfParameters(),
            'Enumerable::wrap tek parametre (kaynak) olmali'
        );
        $this->assertSame(
            0,
            (new ReflectionMethod(AsEnumerableInterface::class, 'asEnumerable'))->getNumberOfParameters(),
            'AsEnumerableInterface::asEnumerable parametresiz olmali'
        );
    }

    /** MADDE 2.3 durum kilidi: Enumerable karsilastirici ALANI tasimaz. */
    public function testEnumerableCarriesNoComparerState(): void
    {
        $reflection = new \ReflectionClass(Enumerable::class);

        $this->assertFalse(
            $reflection->hasProperty('_equalityComparer'),
            'Enumerable: _equalityComparer ALANI OLMAMALI (madde 2.3 STATELESS)'
        );
        $this->assertFalse(
            $reflection->hasProperty('_comparer'),
            'Enumerable: _comparer ALANI OLMAMALI (madde 2.3 STATELESS)'
        );
    }

    /**
     * Tum ureticiler (arayuz + 12 uygulayici) parametresiz `asEnumerable()`
     * vermeli — Liskov: somut sinif arayuz genisletmez.
     */
    public function testAllProducersExposeParameterlessAsEnumerable(): void
    {
        $producers = [
            ArrayList::class,
            \Gek\Collections\Dictionary::class,
            \Gek\Collections\HashSet::class,
            \Gek\Collections\LinkedList::class,
            \Gek\Collections\OrderedDictionary::class,
            \Gek\Collections\OrderedSet::class,
            \Gek\Collections\SortedDictionary::class,
            \Gek\Collections\SortedSet::class,
            \Gek\Collections\Stack::class,
            \Gek\Collections\Queue::class,
            \Gek\Collections\Enumerables\Iterators\Grouping::class,
            \Gek\Collections\Enumerables\Iterators\RangeIterator::class,
        ];

        foreach ($producers as $class) {
            $this->assertSame(
                0,
                (new ReflectionMethod($class, 'asEnumerable'))->getNumberOfParameters(),
                "{$class}: asEnumerable() parametresiz olmali (madde 2.3)"
            );
        }
    }

    #endregion yuzey + durum kilitleri

    #region davranis: varsayilan kullanim aninda cozulur

    public function testDistinctWithoutComparerIsStrict(): void
    {
        $e = new Enumerable(['a', 'A', 'b']);
        $this->assertSame(['a', 'A', 'b'], $e->distinct()->toArray());
    }

    public function testWrapProducesPlainEnumerable(): void
    {
        $this->assertSame([1, 2, 3], Enumerable::wrap([1, 2, 3])->toArray());
    }

    public function testAsEnumerableWithoutArgumentsUsesDefaultSemantics(): void
    {
        $list = new ArrayList(['a', 'A', 'b']);
        $this->assertSame(['a', 'A', 'b'], $list->asEnumerable()->distinct()->toArray());
    }

    /** @requires extension intl */
    public function testOrderWithoutComparerUsesDefaultComparer(): void
    {
        $this->assertSame([1, 2, 3], Enumerable::wrap([3, 1, 2])->order()->toArray());
        $this->assertSame([3, 2, 1], Enumerable::wrap([1, 3, 2])->orderDescending()->toArray());
    }

    #endregion davranis: varsayilan kullanim aninda cozulur

    #region davranis: per-call karsilastirici (tek yol)

    public function testDistinctUsesPerCallEqualityComparer(): void
    {
        $result = Enumerable::wrap(['a', 'A', 'b'])->distinct(self::ciEqualityComparer())->toArray();
        $this->assertSame(['a', 'b'], $result);
    }

    public function testExceptUsesPerCallEqualityComparer(): void
    {
        $result = Enumerable::wrap(['a', 'A', 'b'])->except(['a'], self::ciEqualityComparer())->toArray();
        $this->assertSame(['b'], array_values($result));
    }

    public function testIntersectUsesPerCallEqualityComparer(): void
    {
        // F.27-G4 sozlesme gocui (karar 2): .NET IntersectIterator kalibi
        // (TEK HashSet + remove) — birinci akistaki tekrarlar da tekillir.
        // ESKI kilit ['a','A'] idi (tekillik yok, iki oge de gecerdi); yeni
        // motor 'a' eslesmesini remove() ile tuketir, 'A' bos sete dusmez.
        $result = Enumerable::wrap(['a', 'A', 'b'])
            ->intersect(['A'], self::ciEqualityComparer())
            ->toArray();
        $this->assertSame(['a'], array_values($result));

        // Pozitif kontrol: ci esitligi gercekten calisiyor (strict olsaydi
        // 'a' da elenir, sonuc bos olurdu) + ikinci akis tekrari sonucu
        // buyutmuyor (set kurulumda tekillir).
        $this->assertSame(
            ['a'],
            array_values(Enumerable::wrap(['a', 'A', 'b'])->intersect(['A', 'A', 'A'], self::ciEqualityComparer())->toArray())
        );
    }

    public function testUnionUsesPerCallEqualityComparer(): void
    {
        $result = Enumerable::wrap(['a', 'b'])
            ->union(['A'], self::ciEqualityComparer())
            ->toArray();
        $this->assertSame(['a', 'b'], array_values($result));
    }

    public function testContainsItemUsesPerCallEqualityComparer(): void
    {
        $e = Enumerable::wrap(['a', 'b']);
        $this->assertFalse($e->containsItem('A'), 'varsayilan strict');
        $this->assertTrue($e->containsItem('A', self::ciEqualityComparer()), 'per-call kazanir');
    }

    public function testSequenceEqualUsesPerCallEqualityComparer(): void
    {
        $this->assertFalse(Enumerable::wrap(['a'])->sequenceEqual(['A']));
        $this->assertTrue(
            Enumerable::wrap(['a'])->sequenceEqual(['A'], self::ciEqualityComparer())
        );
    }

    public function testGroupByUsesPerCallEqualityComparer(): void
    {
        $groups = Enumerable::wrap(['a', 'A', 'b'])
            ->groupBy(static fn (string $v): string => $v, null, null, self::ciEqualityComparer())
            ->toArray();
        // case-insensitive: 'a' + 'A' tek grup, 'b' ayri → 2 grup
        $this->assertCount(2, $groups);
    }

    /** @requires extension intl */
    public function testOrderUsesPerCallComparer(): void
    {
        $result = Enumerable::wrap([1, 2, 3])->order(self::descendingComparer())->toArray();
        $this->assertSame([3, 2, 1], $result);
    }

    /** @requires extension intl */
    public function testOrderByUsesPerCallComparer(): void
    {
        $result = Enumerable::wrap([1, 2, 3])
            ->orderBy(static fn ($v) => $v, self::descendingComparer())
            ->toArray();
        $this->assertSame([3, 2, 1], $result);
    }

    /** @requires extension intl */
    public function testMaxUsesPerCallComparer(): void
    {
        // F.27-G6a (K7): max'ta selector kalkti, comparer 1. parametre.
        // descending comparer'da "maksimum" en kucuktur.
        $this->assertSame(3, Enumerable::wrap([1, 2, 3])->max());
        $this->assertSame(1, Enumerable::wrap([1, 2, 3])->max(self::descendingComparer()));
    }

    /** @requires extension intl */
    public function testMinUsesPerCallComparer(): void
    {
        // F.27-G6a (K7): min'de comparer 1. parametre.
        $this->assertSame(1, Enumerable::wrap([1, 2, 3])->min());
        $this->assertSame(3, Enumerable::wrap([1, 2, 3])->min(self::descendingComparer()));
    }

    public function testToCollectionHashSetUsesPerCallEqualityComparer(): void
    {
        // F.25-B gocu: toHashSet kalkti; per-call esitlik karsilastiricisi
        // ayni iddiayi toCollection'un equalityComparer opsiyonundan gecer.
        $set = Enumerable::wrap(['a', 'A', 'b'])
            ->toCollection(CollectionType::HashSet, ['equalityComparer' => self::ciEqualityComparer()]);
        $this->assertCount(2, $set);
    }

    public function testToDictionaryUsesPerCallComparer(): void
    {
        // per-call EQ case-insensitive → 'a' ve 'A' aynı anahtar → duplicate ATAR
        $this->expectException(\Gek\Collections\Exceptions\InvalidArgumentException::class);
        Enumerable::wrap(['a', 'A'])
            ->toDictionary(
                static fn ($v) => $v,
                static fn ($v) => $v,
                self::ciEqualityComparer()
            );
    }

    #endregion davranis: per-call karsilastirici (tek yol)

    #region zincir: per-call karsilastirici kalici degildir (STATELESS kaniti)

    /**
     * MADDE 2.3 ZINCIR KILIDI: bir halkada verilen per-call karsilastirici
     * sonraki halkaya TASINMAZ — `derive()` taserilecek durum tasimaz.
     * Kullanici her halkada acikca vermeli; bu, stateless kararinin dogal
     * sonucudur ve sessiz "comparer aktarildi" beklentisini engeller.
     */
    public function testPerCallComparerDoesNotLeakIntoNextLink(): void
    {
        $e = Enumerable::wrap(['a', 'A', 'b']);

        // AYIRT EDICI KURGU: ilk halka case-insensitive (ci) ile calisir; ikinci
        // halka ('except') karsilastirici ALMAZ. ci ikinci halkaya sizsaydi
        // except(['A']) 'a'yi da eler ve 1 kalirdi. SIZDIGI ICIN 2 kalmali.
        $this->assertSame(
            2,
            $e->distinct(self::ciEqualityComparer())
                ->except(['A'])
                ->count(),
            'onceki halkanin per-call comparer\'i sonraki halkaya taserilmez'
        );

        // Karsit kanit: ayni zincirde ikinci halkaya ACIK ci verilirse 'a' da
        // elenir → 1. Yani yukaridaki 2, "except'in ci'yi gormediginin" olcumu.
        $this->assertSame(
            1,
            $e->distinct(self::ciEqualityComparer())
                ->except(['A'], self::ciEqualityComparer())
                ->count(),
            'acik verilen per-call comparer ikinci halkada gecerli'
        );
    }

    /** Zincir boyunca her halka kendi per-call comparer'ini alabilir. */
    public function testEachLinkTakesItsOwnPerCallComparer(): void
    {
        $result = Enumerable::wrap(['a', 'A', 'b', 'B'])
            ->where(static fn ($v) => true)
            ->select(static fn ($v) => $v)
            ->distinct(self::ciEqualityComparer())
            ->toArray();
        $this->assertSame(['a', 'b'], $result);
    }

    #endregion zincir: per-call karsilastirici kalici degildir

    #region arayuz sozlesmesi

    public function testAsEnumerableReturnsEnumerableInterface(): void
    {
        $this->assertInstanceOf(
            EnumerableInterface::class,
            (new ArrayList([1, 2, 3]))->asEnumerable()
        );
    }

    /** @requires extension intl */
    public function testComparerDefaultResolvesAtUseSite(): void
    {
        // S-4 mirasi: varsayilan ureticide SAKLANMAZ, kullanim aninda cozulur.
        $this->assertSame(
            [1, 2, 3],
            Enumerable::wrap([2, 1, 3])->order(Comparer::Default())->toArray()
        );
    }

    #endregion arayuz sozlesmesi
}
