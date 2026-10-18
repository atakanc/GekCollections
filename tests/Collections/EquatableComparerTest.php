<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\ArrayList;
use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\DefaultEqualityComparer;
use Gek\Collections\Dictionary;
use Gek\Collections\FixedArrayList;
use Gek\Collections\HashSet;
use Gek\Collections\LinkedList;
use Gek\Collections\ObjectStorageSet;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\OrderedSet;
use Gek\Collections\Queue;
use Gek\Collections\SortedDictionary;
use Gek\Collections\SortedSet;
use Gek\Collections\Stack;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;
use Throwable;

/**
 * F.18 — koleksiyonlarda native karsilastirma yerine comparer.
 *
 * KAPSIDIGI kararlar:
 *  - Q-4 = B1: `DefaultEqualityComparer` `EquatableInterface`'e saygilidir
 *    (`equalsObjects` + `getHashCodeObject` BIRLIKTE delege eder); olmayan
 *    nesnelerde kimlik/hizli yollar AYNEN kalir.
 *  - Madde 0 (S-3 garantisi): koleksiyonun ctor comparer'i `asEnumerable()`
 *    zincirine miraslanir; per-call verilirse O kazanir (S-1).
 *  - Madde 2 [DECISIONS 2.10 ile DEGISTI]: ArrayList/FixedArrayList/LinkedList/
 *    Stack/Queue ctor'unda karsilastirici YOK. Yuzeyin YOKLUGU kilitli (asagida).
 *  - Madde 3/4/5: `FixedArrayList::indexOf` (native `array_search` terk),
 *    `ArrayList::indexOf`, `LinkedList::find/findLast` varsayilan comparer'i kullanir.
 *  - Madde 6: `ObjectStorageSet` BILINCLI ISTISNA (SplObjectStorage kimlik
 *    semantigi sinifin varlik sebebi).
 *
 * NOT (hash/equals tutarliligi): `equals()` true diyorsa `getHashCode()` da
 * esit olmali — .NET `IEquatable` sozlesmesi. Ihlalde hash tabanli kumeler
 * ogeleri bulamaz; bu KULLANICI sorumlulugudur ve testte BILINEN SINIR olarak
 * kilitlenir (`testHashEqualsConsistencyIsUserContract`).
 */
final class EquatableComparerTest extends TestCase
{
    #region test tipleri

    /** Deger-esitlikli para birimi — kullanicinin sikayet ettigi senaryo. */
    private static function money(int $cents): EquatableInterface
    {
        return new class ($cents) implements EquatableInterface {
            public function __construct(public int $cents)
            {
            }

            public function equals(mixed $other): bool
            {
                return $other instanceof EquatableInterface
                    && $other instanceof self
                    && $other->cents === $this->cents;
            }

            public function getHashCode(): int
            {
                return $this->cents;
            }
        };
    }

    /** Azalan siralayan Comparable (CMP parite testi). */
    private static function desc(int $v): ComparableInterface
    {
        return new class ($v) implements ComparableInterface {
            public function __construct(public int $v)
            {
            }

            public function compareTo(mixed $other): int
            {
                return $other instanceof self ? $other->v <=> $this->v : 0;
            }
        };
    }

    /** Deger bazli zayif comparer (ctor/per-call oncelik testleri icin). */
    private static function moneyComparer(): EqualityComparerInterface
    {
        return new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return $x instanceof EquatableInterface
                    && $y instanceof EquatableInterface
                    && $x->equals($y);
            }

            public function getHashCodeObject(mixed $obj): int
            {
                return $obj instanceof EquatableInterface ? $obj->getHashCode() : 0;
            }

            public function equals(mixed $other): bool
            {
                return is_object($other) && get_class($other) === self::class;
            }

            public function __invoke(mixed $x, mixed $y): bool
            {
                return $this->equalsObjects($x, $y);
            }

            public function getHashCode(): int
            {
                return 0;
            }
        };
    }

    /**
     * Saf KIMLIK comparer'i (Equatable DEGIL) — F.18 sonrasinda `Default()`
     * artik deger-esitligi gordugu icin "ctor'u ezen" per-call comparer olarak
     * kimlik davranisi istenen testlerde bu kullanilir.
     */
    private static function identityComparer(): EqualityComparerInterface
    {
        return new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }

            public function getHashCodeObject(mixed $obj): int
            {
                return is_object($obj) ? spl_object_id($obj) : (int) $obj;
            }

            public function equals(mixed $other): bool
            {
                return is_object($other) && get_class($other) === self::class;
            }

            public function __invoke(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }

            public function getHashCode(): int
            {
                return 0;
            }
        };
    }

    /** Ters siralayan Comparer (CMP aktarim testi). */
    private static function descending(): ComparerInterface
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

    #endregion test tipleri

    #region Q-4 — DefaultEqualityComparer

    public function testDefaultEqualityComparerHonoursEquatableInterface(): void
    {
        $dec = new DefaultEqualityComparer();
        $a = self::money(500);
        $b = self::money(500);

        $this->assertTrue($dec->equalsObjects($a, $b), 'deger-esit Equatable nesneler esit olmali');
        $this->assertSame(
            $dec->getHashCodeObject($a),
            $dec->getHashCodeObject($b),
            'esit nesneler ayni bucket\'a duser (hash/equals birlikte degisti)'
        );
        $this->assertFalse($dec->equalsObjects($a, self::money(600)), 'deger-farkli nesneler esit degil');
    }

    /**
     * Q-4'un diger yarisi: `EquatableInterface` OLMAYANlarda mevcut hizli
     * yollar (kimlik, int kendisi, crc) AYNEN kalmali — benchmark'ta
     * "sifir maliyet" iddiasinin kilidi.
     */
    public function testDefaultEqualityComparerKeepsIdentityForNonEquatable(): void
    {
        $dec = new DefaultEqualityComparer();

        $p1 = new stdClass();
        $p1->n = 5;
        $p2 = new stdClass();
        $p2->n = 5;

        $this->assertFalse($dec->equalsObjects($p1, $p2), 'plain object: deger-esitlik degil kimlik');
        $this->assertTrue($dec->equalsObjects($p1, $p1), 'plain object: ayni kimlik');
        $this->assertFalse($dec->equalsObjects(1, 1.0), '=== semantigi degismedi (madde 53)');
        $this->assertSame(42, $dec->getHashCodeObject(42), 'int hashi kendisidir (F.11-pre hizli yol)');
        $this->assertSame(
            spl_object_id($p1),
            $dec->getHashCodeObject($p1),
            'Equatable olmayan object: spl_object_id korunur'
        );
    }

    /**
     * YAN ETKI (bilincli): `DefaultEqualityComparer` artik `EquatableInterface`
     * oldugu icin iki farkli instance deger-esit sayilir. Eski davranista
     * kimlik farkliydi. Karsilastirma kullanan testler/kullanicilar icin
     * belge niteliginde kilit.
     */
    public function testTwoDefaultEqualityComparerInstancesAreNowValueEqual(): void
    {
        $this->assertTrue(
            (new DefaultEqualityComparer())->equalsObjects(
                new DefaultEqualityComparer(),
                new DefaultEqualityComparer()
            ),
            'F.18 yan etkisi: comparer nesneleri de EquatableInterface kontrolune girer'
        );
    }

    #endregion Q-4 — DefaultEqualityComparer

    #region Koleksiyonlarda Equatable davranisi (ana sikayet)

    /** @return array<string,array{0:string}> */
    public static function listFactories(): array
    {
        return [
            'ArrayList' => ['ArrayList'],
            'FixedArrayList' => ['FixedArrayList'],
            'LinkedList' => ['LinkedList'],
            'Stack' => ['Stack'],
        ];
    }

    /** @return array<string,array{0:string}> */
    public static function setFactories(): array
    {
        return [
            'HashSet' => ['HashSet'],
            'OrderedSet' => ['OrderedSet'],
        ];
    }

    private function newList(string $class): object
    {
        return match ($class) {
            'ArrayList' => new ArrayList(),
            'FixedArrayList' => new FixedArrayList(),
            'LinkedList' => new LinkedList(),
            'Stack' => new Stack(),
            default => $this->fail("bilinmeyen liste: {$class}"),
        };
    }

    private function newSet(string $class): object
    {
        return match ($class) {
            'HashSet' => new HashSet(),
            'OrderedSet' => new OrderedSet(),
            default => $this->fail("bilinmeyen kume: {$class}"),
        };
    }

    /**
     * LIST ailesi: `contains`/`remove` deger-esitligini gormeli; `add`
     * duplicate YOK ETMEZ (liste cok-uyedir).
     */
    public function testListContainsAndRemoveUseEquatableSemantics(): void
    {
        foreach (self::listFactories() as $name => [$class]) {
            $a = self::money(500);
            $b = self::money(500);
            $list = $this->newList($class);

            $list->add($a);
            $this->assertTrue($list->contains($b), "{$name}: deger-esit baska nesne bulunmali");

            $list->add($b);
            $this->assertSame(2, $list->count(), "{$name}: liste duplicate yok etmez");
            $this->assertTrue($list->remove($b), "{$name}: deger-esit oge silinmeli");
            $this->assertSame(1, $list->count(), "{$name}: bir oge silindi");
        }
    }

    /** SET ailesi: `add` deger-esit uzerinde benzersizlestirmeli. */
    public function testSetDeduplicatesByEquatableValue(): void
    {
        foreach (self::setFactories() as $name => [$class]) {
            $a = self::money(500);
            $b = self::money(500);
            $set = $this->newSet($class);

            $set->add($a);
            $this->assertTrue($set->contains($b), "{$name}: deger-esit baska nesne bulunmali");

            $set->add($b);
            $this->assertSame(1, $set->count(), "{$name}: deger-esit ikinci add yok sayilmali");
            $this->assertTrue($set->remove($b), "{$name}: deger-esit silme");
            $this->assertSame(0, $set->count(), "{$name}: kume bosmali");
        }
    }

    /**
     * Sozluk ailesi: deger-esit ANAHTARLAR artik duplicate sayilir.
     * `addKeyValue` sozlesme geregi duplicate'te ATAR; overwrite'in evi
     * `offsetSet` (ArrayAccess).
     */
    public function testDictionaryTreatsValueEqualKeysAsDuplicates(): void
    {
        $a = self::money(500);
        $b = self::money(500);

        $d = new Dictionary();
        $d->addKeyValue($a, 'v1');
        $this->assertTrue($d->containsKey($b), 'containsKey deger-esit anahtari gormeli');

        $threw = false;
        try {
            $d->addKeyValue($b, 'v2');
        } catch (Throwable) {
            $threw = true;
        }
        $this->assertTrue($threw, 'addKeyValue duplicate anahtarda ATMALI (sozlesme)');

        $this->assertFalse($d->tryAddKeyValue($b, 'v2'), 'tryAddKeyValue duplicate -> false');

        $w = new Dictionary();
        $w[$a] = 'v1';
        $w[$b] = 'v2';
        $this->assertSame(1, $w->count(), 'offsetSet deger-esit anahtarda overwrite eder');
        $this->assertSame('v2', $w[$a], 'overwrite degeri gunceller');

        $od = new OrderedDictionary();
        $od->addKeyValue($a, 'v');
        $this->assertTrue($od->containsKey($b), 'OrderedDictionary deger-esit anahtari gormeli');
    }

    #endregion Koleksiyonlarda Equatable davranisi (ana sikayet)

    #region Madde 3/4/5 — indexOf / find

    public function testFixedArrayListIndexOfUsesComparer(): void
    {
        $a = self::money(500);
        $list = new FixedArrayList([$a, self::money(700)]);

        $this->assertSame(0, $list->indexOf(self::money(500)), 'deger-esit indeks bulunmali');
        $this->assertSame(-1, $list->indexOf(self::money(999)), 'yok olan -1 (false-cast regresyonu kapali)');

        $second = new FixedArrayList([self::money(700), $a]);
        $this->assertSame(1, $second->indexOf(self::money(500)), 'ILK esit doner');
    }

    public function testArrayListIndexOfUsesDefaultEquatable(): void
    {
        // Madde 2.10: ArrayList ctor'u karsilastirici ALMAZ; indexOf varsayilan
        // comparer'i kullanir ve o comparer EquatableInterface'e saygilidir.
        $list = new ArrayList([self::money(500), self::money(700)]);
        $this->assertSame(0, $list->indexOf(self::money(500)));
        $this->assertSame(-1, $list->indexOf(self::money(999)));
    }

    public function testLinkedListFindHandlesNullAndComparer(): void
    {
        $list = new LinkedList([self::money(500), self::money(700)]);
        $this->assertTrue($list->contains(self::money(500)));
        $this->assertTrue($list->remove(self::money(500)));
        $this->assertSame(1, $list->count());

        // Eski ayri `null` dali kaldirildi; varsayilan comparer'da null aramasi
        // `null === $v` ile ayni sonucu vermeli (regresyon kilidi).
        $withNull = new LinkedList([null, 1]);
        $this->assertTrue($withNull->contains(null), 'null uye bulunmali');
        $this->assertTrue($withNull->remove(null), 'null uye silinmeli');
        $this->assertFalse($withNull->contains(null));
    }

    #endregion Madde 3/4/5 — indexOf / find

    #region Madde 2.10/2.12 — yapisal karsilastirici yuzeyi (10 tip -> 6 tip)

    public function testStackPerCallComparerWinsOverDefault(): void
    {
        // Madde 2.10: Stack'in yapisal comparer'i YOK. contains varsayilan
        // esitligi kullanir; ozel esitlik OPERASYONELDIR ve per-call verilir.
        $a = self::money(500);
        $stack = new Stack([$a, self::money(700)]);

        $this->assertTrue($stack->contains(self::money(500)), 'varsayilan comparer Equatable kontrolune sorar');
        $this->assertTrue($stack->remove(self::money(500)));
        $this->assertTrue(
            $stack->contains(self::money(700), self::moneyComparer()),
            'per-call comparer default u ezer'
        );
    }

    /**
     * DECISIONS 2.10 + 2.12 KILIDI: yapisal karsilastirici yuzeyi 10 tipten 6'ya
     * indi. Bes tip (ArrayList, FixedArrayList, LinkedList, Stack, Queue) ctor'da
     * karsilastirici ALMAZ ve getComparer() TASIMAZ — cunku esitlik semantikleri
     * yapisal degildir (madde 2.2 dagilimi). Ayni ilke 2.12'de arayuzler icin
     * verildi (Liskov: ObjectStorageSet'in comparer'i yok, arayuze konamaz).
     *
     * Eski test `testCtorComparerIsStoredAndExposed` bu yuzeyi VAR sayiyordu;
     * DECISIONS 2.10 ile yuzey kalktigi icin test TERSINE cevrildi: artik bu
     * yuzeyin YOKLUGU kilitlenir ki geri gelmesin.
     */
    public function testDefaultOnlyTypesExposeNoComparerSurface(): void
    {
        $types = [ArrayList::class, FixedArrayList::class, LinkedList::class, Stack::class, Queue::class];

        foreach ($types as $class) {
            $ref = new ReflectionClass($class);

            $this->assertFalse(
                $ref->hasMethod('getComparer'),
                "{$class}: getComparer() OLMAMALI (madde 2.12 — yapisal comparer yok)"
            );
            $this->assertFalse(
                $ref->hasProperty('_comparer'),
                "{$class}: _comparer ALANI OLMAMALI (madde 2.10 — tasiyici degisken olduruldu)"
            );

            $ctor = $ref->getConstructor();
            $this->assertNotNull($ctor, "{$class}: ctor olmali");
            foreach ($ctor->getParameters() as $param) {
                $this->assertStringNotContainsString(
                    'EqualityComparerInterface',
                    (string) $param->getType(),
                    "{$class} ctor: EqualityComparerInterface parametresi OLMAMALI (madde 2.10)"
                );
            }
        }
    }

    /**
     * Karsit yon: yapisal karsilastiriciyi GERCEKTEN tasiyan alti tip bunu
     * getter ile disa verir (madde 2.12 — donus daima non-null; verilmezse
     * default doner, cunku "null = default" tek kaynak).
     */
    public function testStructuralTypesStillExposeTheirComparer(): void
    {
        $cmp = self::moneyComparer();

        $this->assertSame($cmp, (new HashSet([self::money(500)], 0, $cmp))->getComparer());
        $this->assertSame($cmp, (new OrderedSet([self::money(500)], $cmp))->getComparer());
        $this->assertSame($cmp, (new Dictionary(null, null, $cmp))->getComparer());
        $this->assertSame($cmp, (new OrderedDictionary(null, $cmp))->getComparer());

        $this->assertInstanceOf(EqualityComparerInterface::class, (new HashSet())->getComparer());
        $this->assertInstanceOf(EqualityComparerInterface::class, (new Dictionary())->getComparer());
    }

    #endregion Madde 2.10/2.12 — yapisal karsilastirici yuzeyi

    #region Madde 0 — asEnumerable comparer aktarimi (S-3 garantisi)

    /**
     * AYIRT EDICI KANIT: zincire koleksiyonda OLMAYAN yeni ogeler eklenir
     * (`concat`). Aktarim calisiyorsa distinct ctor comparer'i ile deger-esit
     * ogeleri duser; aktarim olmasaydi `Default()` kullanilir ve sayi farkli
     * cikardi. Karsit kanit icin plain object (kimlik) kullanimi.
     */
    public function testAsEnumerableInheritsCtorEqualityComparer(): void
    {
        $cmp = self::moneyComparer();
        $extra = self::money(500);

        $hs = new HashSet([self::money(500)], 0, $cmp);
        $this->assertSame(1, $hs->asEnumerable()->concat([$extra])->distinct()->count(), 'HashSet EQ');

        $dict = new Dictionary(null, null, $cmp);
        $dict['k1'] = self::money(500);
        $this->assertSame(1, $dict->asEnumerable()->concat([$extra])->distinct()->count(), 'Dictionary EQ (degerler)');

        $os = new OrderedSet([self::money(500)], $cmp);
        $this->assertSame(1, $os->asEnumerable()->concat([$extra])->distinct()->count(), 'OrderedSet EQ');

        $od = new OrderedDictionary(null, $cmp);
        $od['k1'] = self::money(500);
        $this->assertSame(1, $od->asEnumerable()->concat([$extra])->distinct()->count(), 'OrderedDictionary EQ (degerler)');

        // [DECISIONS 2.10] ArrayList/LinkedList/Stack/Queue ctor'u karsilastirici
        // TASIMAZ; bu dort tipte "ctor aktarimi" testi uygulanamaz. Kopru
        // (asEnumerable parametresi) per-call haliyle kilitlenir.
        $this->assertSame(1, (new ArrayList([self::money(500)]))->asEnumerable($cmp)->concat([$extra])->distinct()->count(), 'ArrayList per-call EQ');
        $this->assertSame(1, (new LinkedList([self::money(500)]))->asEnumerable($cmp)->concat([$extra])->distinct()->count(), 'LinkedList per-call EQ');
        $this->assertSame(1, (new Stack([self::money(500)]))->asEnumerable($cmp)->concat([$extra])->distinct()->count(), 'Stack per-call EQ');
        // [F.19-2 / DECISIONS 2.10] Queue ctor karsilastirici tasimadigi icin
        // "ctor aktarimi" testi Queue'ya uygulanamaz; per-call koprunun kiliti
        // ayri testte (asagida).
        $this->assertSame(
            1,
            (new Queue([self::money(500)]))->asEnumerable($cmp)->concat([$extra])->distinct()->count(),
            'Queue per-call EQ (ctor yok, madde 2.10)'
        );
    }

    /** Karsit kanit: ctor'da comparer OLMAYAN koleksiyonda plain object'ler kimlikle ayrilir. */
    public function testAsEnumerableWithoutCtorComparerKeepsIdentity(): void
    {
        $p1 = new stdClass();
        $p2 = new stdClass();

        $this->assertSame(2, (new HashSet())->asEnumerable()->concat([$p1, $p2])->distinct()->count());
        $this->assertSame(2, (new OrderedSet())->asEnumerable()->concat([$p1, $p2])->distinct()->count());
    }

    /** S-1: per-call comparer ctor'daki comparer'i ezer. */
    public function testAsEnumerablePerCallComparerWins(): void
    {
        $cmp = self::moneyComparer();
        $extra = self::money(500);

        // ctor deger-esitleri tek'e indirir; per-call KIMLIK comparer'i
        // ctor'u ezer ve iki ayri nesneyi ayri sayar.
        $hs = new HashSet([self::money(500)], 0, $cmp);

        $this->assertSame(1, $hs->asEnumerable()->concat([$extra])->distinct()->count(), 'ctor comparer miras');
        $this->assertSame(
            2,
            $hs->asEnumerable(self::identityComparer())->concat([$extra])->distinct()->count(),
            'S-1: per-call ctor\'u ezer'
        );
    }

    /** S-3: sirali yapinin CMP ctor comparer'i `asEnumerable`'a miraslanir. */
    public function testAsEnumerableInheritsCmpComparer(): void
    {
        $desc = self::descending();

        $ss = new SortedSet([1, 2, 3], $desc);
        $this->assertSame([3, 2, 1], $ss->asEnumerable()->order()->toArray(), 'SortedSet CMP miras');
        $this->assertSame(1, $ss->asEnumerable()->max(), 'max ctor comparer ile cozulur');
        $this->assertSame(
            [1, 2, 3],
            $ss->asEnumerable(null, Comparer::ordinal())->order()->toArray(),
            'S-1: per-call CMP ctor\'u ezer'
        );

        $sd = new SortedDictionary([1 => 'a', 2 => 'b', 3 => 'c'], $desc);
        $this->assertSame(
            ['c', 'b', 'a'],
            $sd->asEnumerable()->orderByKey()->toArray(),
            'SortedDictionary CMP miras (anahtarlar azalan)'
        );
    }

    #endregion Madde 0 — asEnumerable comparer aktarimi (S-3 garantisi)

    #region CMP parite + ObjectStorageSet istisnasi

    /** CMP tarafi F.18'de DEGISMEDI — `ComparableInterface` parite kilidi. */
    public function testComparableIsHonouredInSortedCollections(): void
    {
        $ss = new SortedSet([self::desc(50), self::desc(100), self::desc(75)]);
        $order = array_map(
            static fn (ComparableInterface $c): int => $c->v,
            $ss->toArray()
        );
        $this->assertSame([100, 75, 50], $order, 'azalan compareTo siralamaya yansir');
    }

    /** Madde 6: `ObjectStorageSet` kimlik semantiginde KALIR (bilincli istisna). */
    public function testObjectStorageSetIsIdentityException(): void
    {
        $set = new ObjectStorageSet();
        $m1 = self::money(500);
        $m2 = self::money(500);

        $set->add($m1);
        $this->assertFalse($set->contains($m2), 'deger-esit ama farkli kimlik -> bulunamaz');
        $this->assertTrue($set->contains($m1), 'ayni kimlik -> bulunur');
        $this->assertFalse(
            (new ReflectionClass(ObjectStorageSet::class))->hasProperty('_comparer'),
            'ObjectStorageSet ctor\'unda comparer ALANi OLMAMALI (istisna)'
        );
    }

    #endregion CMP parite + ObjectStorageSet istisnasi

    #region hash/equals tutarliligi (bilinen sinir)

    /**
     * `equals()` true diyorsa `getHashCode()` da esit olmali. Kullanici bunu
     * ihlal ederse hash tabanli kumeler baska instance'i bulamaz — .NET'in
     * ayni sozlesmesi. Test, davranisin BILINEN SINIR oldugunu kilitler
     * (gelecekte "hata" diye degistirilmesin).
     */
    public function testHashEqualsConsistencyIsUserContract(): void
    {
        $inconsistent = new class implements EquatableInterface {
            public function equals(mixed $other): bool
            {
                return $other instanceof self;
            }

            public function getHashCode(): int
            {
                return spl_object_id($this);
            }
        };

        $set = new HashSet();
        $set->add($inconsistent);

        $this->assertTrue($set->contains($inconsistent), 'ayni instance kimlik kisa yoluyla bulunur');

        $class = get_class($inconsistent);
        $this->assertFalse(
            $set->contains(new $class()),
            'ihlal: deger-esit ama hash-farkli baska instance bulunamaz (kullanici hatasi)'
        );
    }

    #endregion hash/equals tutarliligi (bilinen sinir)
}
