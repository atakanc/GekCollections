<?php

namespace Gek\Collections\Tests\Enumerables;

use ArrayIterator;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\EnumerableChainTrait;
use Gek\Collections\Enumerables\Iterators\GeneratorIterator;
use Gek\Collections\Enumerables\Iterators\ReverseIterator;
use Gek\Collections\Enumerables\Iterators\SelectIterator;
use Gek\Collections\Enumerables\Iterators\WhereIterator;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use PHPUnit\Framework\TestCase;
use ReflectionEnum;
use ReflectionMethod;

/**
 * F.27-G1 zincir motoru testleri: YENI chain motorlarinin (Where/Select/
 * Reverse/Generator + EnumerableChainTrait) sozlesme kilidleri.
 *
 * ESKI IteratorUnitTest dogrudan-ctor testlerini (ReverseIterator 7 test)
 * YENI motor DEVRALDI — ctor `iterable` kabul ettigi icin ArrayIterator/
 * Generator girdileri aynen calisir; o testler buradaki tekrarlarin
 * kaynagi degil, ESKI davranis paritesinin kanitidir.
 */
class EnumerableChainTest extends TestCase
{
    #region findCount zinciri (E-1/E-2 count devri — pozitif kontroller)

    public function testWhereIteratorFindCountIsNull(): void
    {
        // Eleme sayiyi kaybeder: varsayilan findCount null (COUNT_NONE karsiligi).
        $it = new WhereIterator([1, 2, 3], static fn($v) => true);
        $this->assertNull($it->findCount());
    }

    public function testSelectIteratorInheritsCountFromArray(): void
    {
        $it = new SelectIterator([1, 2, 3], static fn($v) => $v);
        $this->assertSame(3, $it->findCount());
    }

    public function testSelectIteratorInheritsCountFromChainNode(): void
    {
        // Zincir: select -> select; sayim child dugumun findCount'undan devralinir.
        $inner = new SelectIterator([1, 2, 3, 4], static fn($v) => $v);
        $outer = new SelectIterator($inner, static fn($v) => $v + 1);
        $this->assertSame(4, $outer->findCount());
    }

    public function testReverseIteratorInheritsCount(): void
    {
        $it = new ReverseIterator([1, 2, 3]);
        $this->assertSame(3, $it->findCount());
    }

    public function testReverseIteratorFindCountThroughChainNode(): void
    {
        // reverse(select(dizi)): sayim zincir boyunca devralinir.
        $inner = new SelectIterator([1, 2, 3], static fn($v) => $v);
        $it = new ReverseIterator($inner);
        $this->assertSame(3, $it->findCount());
    }

    public function testReverseIteratorFindCountNullOnUnknowableSource(): void
    {
        // Generator nesnesi sayilamaz ve chain dugumu degil -> notr null.
        $gen = (static function () {
            yield 1;
            yield 2;
        })();
        $it = new ReverseIterator($gen);
        $this->assertNull($it->findCount());
    }

    public function testGeneratorIteratorFindCountUsesCtorCount(): void
    {
        $gi = new GeneratorIterator(
            static function () {
                yield 1;
                yield 2;
            },
            2
        );
        $this->assertSame(2, $gi->findCount());
    }

    public function testGeneratorIteratorFindCountNullWithoutCtorCount(): void
    {
        $gi = new GeneratorIterator(static function () {
            yield 1;
        });
        $this->assertNull($gi->findCount());
    }

    public function testEnumerableTryGetNonEnumeratedCountThroughNewMotors(): void
    {
        // E-1/E-2 karsiligi: sayim devri YENI findCount zincirinden ESKI
        // _countFn devrine bagimsiz olarak da okunabilmeli (motor seviyesi).
        $inner = new SelectIterator([1, 2, 3], static fn($v) => $v);
        $count = 0;
        $this->assertTrue($this->tryCount($inner, $count));
        $this->assertSame(3, $count);
    }

    public function testEnumerableTryGetNonEnumeratedCountFailsThroughWhere(): void
    {
        $inner = new WhereIterator([1, 2, 3], static fn($v) => $v > 1);
        $count = 0;
        $this->assertFalse($this->tryCount($inner, $count));
    }

    /**
     * Motor seviyesinde sayim sorgusu: zincir sozlesmesi uzerinden.
     */
    private function tryCount(EnumerableChainInterface $node, int &$count): bool
    {
        $c = $node->findCount();
        if ($c === null) {
            $count = 0;
            return false;
        }
        $count = $c;
        return true;
    }

    #endregion findCount zinciri

    #region reversed() sozlesmesi

    public function testPlainArrayChildReversedIsNeutralNull(): void
    {
        // Duz dizi ne zincir dugumu ne ReversedCopyInterface: notr null.
        $it = new WhereIterator([1, 2, 3], static fn($v) => true);
        $this->assertNull($it->reversed());
    }

    public function testWhereReversedReturnsCopyOriginalUntouched(): void
    {
        // Child zincir dugumu -> reversed() kopya dondurur; orijinal bozulmaz.
        $inner = new SelectIterator([1, 2, 3, 4], static fn($v) => $v * 10);
        $where = new WhereIterator($inner, static fn($v) => $v >= 20);

        $rev1 = $where->reversed();
        $rev2 = $where->reversed();
        $this->assertNotNull($rev1);
        $this->assertNotSame($rev1, $rev2, 'her cagri yeni kopya olmali');
        $this->assertSame(
            [3 => 40, 2 => 30, 1 => 20],
            iterator_to_array($rev1, true)
        );
        // Yan etki kontrolu: ayni dugum tekrar duz gezilebilir.
        $this->assertSame(
            [1 => 20, 2 => 30, 3 => 40],
            iterator_to_array($where, true)
        );
    }

    public function testSelectReversedAppliesProjectionOnReversePath(): void
    {
        // Child ZINCIR DUGUMU olmali: duz dizi child icin reversed() notr null
        // dondurur (tamponlama gerekir) — bu, testPlainArrayChildReversedIsNeutralNull'un kilididir.
        // Zincir: dis select -> ic select -> dizi. Dis reversed(), child'in
        // ters akisini sarar ve PROJEKSIYONU TERS YOLDA uygular.
        $inner = new SelectIterator([1, 2, 3], static fn($v) => $v * 10);
        $outer = new SelectIterator($inner, static fn($v) => $v + 1);
        $rev = $outer->reversed();
        $this->assertNotNull($rev);
        $this->assertSame([2 => 31, 1 => 21, 0 => 11], iterator_to_array($rev, true));
        // Yan etki kontrolu: orijinal zincir duz yolunda bozulmadi.
        $this->assertSame([0 => 11, 1 => 21, 2 => 31], iterator_to_array($outer, true));
    }

    public function testReverseOfReverseIsIdentity(): void
    {
        // Cift ters = kimlik: ReverseIterator.reversed() child'i dondurur.
        $child = new ArrayIterator([1, 2, 3]);
        $rev = new ReverseIterator($child);
        $this->assertSame($child, $rev->reversed());
    }

    public function testReverseIteratorDoubleReverseProducesOriginalOrder(): void
    {
        $rev = new ReverseIterator(new ArrayIterator([1, 2, 3]));
        $revRev = new ReverseIterator($rev);
        $this->assertSame([1, 2, 3], iterator_to_array($revRev, false));
    }

    #endregion reversed() sozlesmesi

    #region motor davranislari (ctor + akis)

    public function testWhereIteratorRejectMode(): void
    {
        $it = new WhereIterator([1, 2, 3, 4], static fn($v) => $v % 2 === 0, true);
        $this->assertSame([0 => 1, 2 => 3], iterator_to_array($it, true));
    }

    public function testSelectIteratorPassesValueAndKey(): void
    {
        $it = new SelectIterator(['a' => 1, 'b' => 2], static fn($v, $k) => $k . $v);
        $this->assertSame(['a' => 'a1', 'b' => 'b2'], iterator_to_array($it, true));
    }

    public function testWhereIteratorCallableReceivesExactlyTwoArguments(): void
    {
        // DECISIONS 2.28 madde 1 pozitif kontrolu: tek-akis callable'lari
        // YALNIZCA ($value, $key) alir; 3. arguman (parent/akis) GECILMEZ.
        $seen = [];
        $it = new WhereIterator(
            [1, 2],
            static function (...$args) use (&$seen): bool {
                $seen[] = count($args);
                return true;
            }
        );
        iterator_to_array($it, false);
        $this->assertNotSame([], $seen, 'yarginic hic cagrilmadi — test bos kosar');
        foreach ($seen as $argc) {
            $this->assertSame(2, $argc, 'yarginic cagrisi 2 arguman olmali (parent kaldirildi)');
        }
    }

    public function testSelectIteratorCallableReceivesExactlyTwoArguments(): void
    {
        $seen = [];
        $it = new SelectIterator(
            [1, 2],
            static function (...$args) use (&$seen) {
                $seen[] = count($args);
                return $args[0];
            }
        );
        iterator_to_array($it, false);
        $this->assertNotSame([], $seen, 'secici hic cagrilmadi — test bos kosar');
        foreach ($seen as $argc) {
            $this->assertSame(2, $argc, 'secici cagrisi 2 arguman olmali (parent kaldirildi)');
        }
    }

    public function testGeneratorIteratorRetraversable(): void
    {
        // Factory deseni: her gezinti taze generator; akis yeniden-tuketilebilir.
        $gi = new GeneratorIterator(static function () {
            yield 1;
            yield 2;
            yield 3;
        });
        $first = iterator_to_array($gi, false);
        $second = iterator_to_array($gi, false);
        $this->assertSame([1, 2, 3], $first);
        $this->assertSame($first, $second);
    }

    public function testChainNodesAreEnumerableChainInterface(): void
    {
        $this->assertInstanceOf(
            EnumerableChainInterface::class,
            new WhereIterator([], static fn(): bool => true)
        );
        $this->assertInstanceOf(
            EnumerableChainInterface::class,
            new SelectIterator([], static fn($v) => $v)
        );
        $this->assertInstanceOf(
            EnumerableChainInterface::class,
            new ReverseIterator([])
        );
        $this->assertInstanceOf(
            EnumerableChainInterface::class,
            new GeneratorIterator(static function () {
                yield 1;
            })
        );
    }

    public function testChildIteratorRoundTrip(): void
    {
        $child = new ArrayIterator([1, 2]);
        $it = new SelectIterator($child, static fn($v) => $v);
        $this->assertSame($child, $it->getChildIterator());
        $it->setChildIterator(null);
        $this->assertNull($it->getChildIterator());
        // null child tuketimi bos akis uretir (hata degil).
        $this->assertSame([], iterator_to_array($it, false));
    }

    #endregion motor davranislari

    #region sozlesme kilidleri (imza daraltmasi — yon degisimi pozitif kontrolu)

    public function testSelectSignatureIsSingleSelector(): void
    {
        // DECISIONS 2.28: select 2. parametresini (keySelectorFn) kaybetti.
        // Kilit: imzada YALNIZ $selectorFn olmali; yanlis geri degisim yakalanir.
        $rm = new ReflectionMethod(Enumerable::class, 'select');
        $this->assertSame(1, $rm->getNumberOfParameters());
        $this->assertSame('selectorFn', $rm->getParameters()[0]->getName());
    }

    public function testEnumerableInterfaceSelectSignatureMatches(): void
    {
        $rm = new ReflectionMethod(
            \Gek\Collections\Enumerables\Contracts\EnumerableInterface::class,
            'select'
        );
        $this->assertSame(1, $rm->getNumberOfParameters());
    }

    #endregion sozlesme kilidleri

    #region KeyConflict

    public function testKeyConflictCases(): void
    {
        $cases = KeyConflict::cases();
        $this->assertCount(3, $cases);
        $names = array_map(static fn(KeyConflict $c): string => $c->name, $cases);
        $this->assertSame(['FirstWins', 'LastWins', 'Throw'], $names);
    }

    public function testKeyConflictIsPureEnum(): void
    {
        // Saf enum: backed degil (DECISIONS 2.28 madde 3 — politikalar anahtar
        // tipiyle degil, vaka ile tasinir).
        $this->assertNull((new ReflectionEnum(KeyConflict::class))->getBackingType());
    }

    #endregion KeyConflict

    #region Enumerable entegrasyonu (yeni motorlar zincirde)

    public function testEnumerableWhereUsesNewMotorAndKeepsFactorySemantics(): void
    {
        // Closure-factory kaynagi 2x tuketilebilir (ESKI fabrika semantigi).
        $e = new Enumerable(static function () {
            yield 1;
            yield 2;
            yield 3;
        });
        $w = $e->where(static fn($v) => $v > 1);
        $this->assertSame([2, 3], $w->toArray());
        $this->assertSame([2, 3], $w->toArray());
    }

    public function testEnumerableReverseKeepsCountInheritance(): void
    {
        $e = new Enumerable([1, 2, 3]);
        $r = $e->reverse();
        $count = 0;
        $this->assertTrue($r->tryGetNonEnumeratedCount($count));
        $this->assertSame(3, $count);
        $this->assertSame([3, 2, 1], $r->toArray());
    }

    public function testEnumerableWhereResetsCountShortcut(): void
    {
        // ESKI COUNT_NONE semantigi: where sonrasi sayim kisayolu kapanir.
        $e = new Enumerable([1, 2, 3]);
        $w = $e->where(static fn($v) => true);
        $count = 0;
        $this->assertFalse($w->tryGetNonEnumeratedCount($count));
        $this->assertSame(3, $w->count());
    }

    public function testEnumerableSelectKeepsCountShortcut(): void
    {
        $e = new Enumerable([1, 2, 3]);
        $s = $e->select(static fn($v) => $v);
        $count = 0;
        $this->assertTrue($s->tryGetNonEnumeratedCount($count));
        $this->assertSame(3, $count);
    }

    public function testEnumerableOrderThenWhereChainStillWorks(): void
    {
        // order() ESKI motor; where() YENI motor — karisik zincir paritesi.
        $e = new Enumerable([
            ['n' => 3],
            ['n' => 1],
            ['n' => 2],
        ]);
        $result = $e->orderBy(static fn(array $r) => $r['n'])
            ->where(static fn(array $r) => $r['n'] > 1)
            ->select(static fn(array $r) => $r['n'])
            ->toArray();
        $this->assertSame([2, 3], $result);
    }

    #endregion Enumerable entegrasyonu

    #region EnumerableChainTrait sozlesme metotlari (sozlesme tablosu)

    /**
     * Trait'in varsayilanlari sozlesmenin bel kemigidir; yanlis override
     * zincir sessizce kirilir. Bu test varsayilanlari kilitler.
     */
    public function testChainTraitDefaults(): void
    {
        $node = new class implements EnumerableChainInterface {
            use EnumerableChainTrait;

            public function getIterator(): \Traversable
            {
                yield from ($this->childIterable ?? []);
            }
        };
        $this->assertNull($node->findCount(), 'varsayilan sayim: sayamiyorum');
        $this->assertNull($node->reversed(), 'varsayilan ters akis: tamponlamadan uretemem');
        $this->assertNull($node->getChildIterator());
    }

    #endregion EnumerableChainTrait sozlesme metotlari (sozlesme tablosu)
}
