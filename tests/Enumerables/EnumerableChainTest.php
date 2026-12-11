<?php

namespace Gek\Collections\Tests\Enumerables;

use ArrayIterator;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Iterators\ChunkIterator;
use Gek\Collections\Enumerables\Iterators\DefaultIfEmptyIterator;
use Gek\Collections\Enumerables\Iterators\EnumerableChainTrait;
use Gek\Collections\Enumerables\Iterators\GeneratorIterator;
use Gek\Collections\Enumerables\Iterators\InjectIterator;
use Gek\Collections\Enumerables\Iterators\LimitIterator;
use Gek\Collections\Enumerables\Iterators\KeyedInjectIterator;
use Gek\Collections\Enumerables\Iterators\ReverseIterator;
use Gek\Collections\Enumerables\Iterators\PeekIterator;
use Gek\Collections\Enumerables\Iterators\SelectIterator;
use Gek\Collections\Enumerables\Iterators\SkipIterator;
use Gek\Collections\Enumerables\Iterators\SkipLastIterator;
use Gek\Collections\Enumerables\Iterators\SkipWhileIterator;
use Gek\Collections\Enumerables\Iterators\TakeIterator;
use Gek\Collections\Enumerables\Iterators\TakeLastIterator;
use Gek\Collections\Enumerables\Iterators\TakeWhileIterator;
use Gek\Collections\Enumerables\Iterators\WhereIterator;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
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

    /** @requires extension intl */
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

    #region G2 dilimleme + yan etki motorlari (findCount parite + akis)

    public function testTakeIteratorFindCountParity(): void
    {
        // ESKI deriveCount ['take', n] paritesi: min(n, child); n<=0 -> 0.
        $this->assertSame(2, (new TakeIterator([1, 2, 3], 2))->findCount());
        $this->assertSame(3, (new TakeIterator([1, 2, 3], 10))->findCount());
        $this->assertSame(0, (new TakeIterator([1, 2, 3], 0))->findCount());
        $this->assertSame(0, (new TakeIterator([1, 2, 3], -1))->findCount());
        // Child sayilamiyorsa notr null (ESKI: _countFn null -> null).
        $gen = (static function () {
            yield 1;
        })();
        $this->assertNull((new TakeIterator($gen, 2))->findCount());
    }

    public function testSkipIteratorFindCountParity(): void
    {
        // ESKI deriveCount ['skip', n] paritesi: max(child - n, 0); n<0 -> belirsiz.
        $this->assertSame(1, (new SkipIterator([1, 2, 3], 2))->findCount());
        $this->assertSame(0, (new SkipIterator([1, 2, 3], 10))->findCount());
        $this->assertSame(3, (new SkipIterator([1, 2, 3], 0))->findCount());
        // Motor, ESKI deriveCount'un muhafazakar null'undan DAHA iyi bilir:
        // skip(-1) = skip(0) oldugu icin sayim tam ve 3'tur. (Kopru fazinda
        // Enumerable seviyesi henuz ESKI _countFn'i kullanir; bu kirilma
        // degil, motor seviyesinin kesinlesme adimidir — G6'da tek kaynak.)
        $this->assertSame(3, (new SkipIterator([1, 2, 3], -1))->findCount());
    }

    public function testTakeLastSkipLastFindCountParity(): void
    {
        $this->assertSame(2, (new TakeLastIterator([1, 2, 3], 2))->findCount());
        $this->assertSame(3, (new TakeLastIterator([1, 2, 3], 10))->findCount());
        $this->assertSame(0, (new TakeLastIterator([1, 2, 3], 0))->findCount());
        $this->assertSame(1, (new SkipLastIterator([1, 2, 3], 2))->findCount());
        $this->assertSame(0, (new SkipLastIterator([1, 2, 3], 10))->findCount());
        $this->assertSame(3, (new SkipLastIterator([1, 2, 3], 0))->findCount());
    }

    public function testPredicateSlicingFindCountIsNull(): void
    {
        // takeWhile/skipWhile eleme yapar: sayim bilinemez (ESKI COUNT_NONE).
        $this->assertNull((new TakeWhileIterator([1, 2, 3], static fn($v) => true))->findCount());
        $this->assertNull((new SkipWhileIterator([1, 2, 3], static fn($v) => false))->findCount());
    }

    public function testLimitIteratorFindCountFullRange(): void
    {
        // limit, skip->take zincirinden FARKLI olarak sayimi TAM bilir.
        $this->assertSame(2, (new LimitIterator([1, 2, 3, 4, 5], 1, 2))->findCount());
        $this->assertSame(4, (new LimitIterator([1, 2, 3, 4, 5], 1))->findCount());
        $this->assertSame(0, (new LimitIterator([1, 2, 3, 4, 5], 10))->findCount());
        $this->assertSame(0, (new LimitIterator([1, 2, 3, 4, 5], 0, 0))->findCount());
    }

    public function testChunkIteratorFindCountCeil(): void
    {
        // chunk -> ceil(child / size); bos akis 0 (null DEGIL).
        $this->assertSame(2, (new ChunkIterator([1, 2, 3, 4], 2))->findCount());
        $this->assertSame(3, (new ChunkIterator([1, 2, 3, 4, 5], 2))->findCount());
        $this->assertSame(0, (new ChunkIterator([], 2))->findCount());
    }

    public function testDefaultIfEmptyIteratorFindCount(): void
    {
        $this->assertSame(3, (new DefaultIfEmptyIterator([1, 2, 3], 0))->findCount());
        $this->assertSame(1, (new DefaultIfEmptyIterator([], 99))->findCount());
    }

    public function testSlicingMotorsAreDirectionDependentNeutralReversed(): void
    {
        // G2 motorlari YON-BAGIMLIDIR: reversed() varsayilan null'da kalmali
        // (take'in tersi takeLast'tur; child'i ters cevirmek ayni sonucu vermez).
        $this->assertNull((new TakeIterator([1, 2, 3], 2))->reversed());
        $this->assertNull((new TakeLastIterator([1, 2, 3], 2))->reversed());
        $this->assertNull((new SkipIterator([1, 2, 3], 1))->reversed());
        $this->assertNull((new SkipLastIterator([1, 2, 3], 1))->reversed());
        $this->assertNull((new LimitIterator([1, 2, 3], 1, 1))->reversed());
        $this->assertNull((new ChunkIterator([1, 2, 3], 1))->reversed());
    }

    public function testSlicingMotorsPreserveKeys(): void
    {
        // Key stratejisi: kesme operatorleri key KORUR.
        $src = ['a' => 1, 'b' => 2, 'c' => 3];
        $this->assertSame(['a' => 1, 'b' => 2], iterator_to_array(new TakeIterator($src, 2), true));
        $this->assertSame(['b' => 2, 'c' => 3], iterator_to_array(new SkipIterator($src, 1), true));
        $this->assertSame(['b' => 2, 'c' => 3], iterator_to_array(new TakeLastIterator($src, 2), true));
        $this->assertSame(['a' => 1, 'b' => 2], iterator_to_array(new SkipLastIterator($src, 1), true));
        $this->assertSame(['b' => 2], iterator_to_array(new LimitIterator($src, 1, 1), true));
    }

    public function testChunkMotorEmitsReindexableChunks(): void
    {
        // chunk key URETIR (parca indeksi); parca ici anahtarlar duser (ESKI parite).
        $it = new ChunkIterator(['a' => 1, 'b' => 2, 'c' => 3], 2);
        $chunks = iterator_to_array($it, true);
        $this->assertSame([0, 1], array_keys($chunks));
        $this->assertSame([1, 2], iterator_to_array($chunks[0], false));
        $this->assertSame([3], iterator_to_array($chunks[1], false));
        // Parca yeniden-tuketilebilir (Closure-factory deseni).
        $this->assertSame([1, 2], iterator_to_array($chunks[0], false));
    }

    public function testChunkMotorRejectsInvalidSize(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        new ChunkIterator([1, 2], 0);
    }

    public function testDefaultIfEmptyMotorInjectsOnlyOnEmpty(): void
    {
        $this->assertSame(['x' => 99], iterator_to_array(new DefaultIfEmptyIterator([], 99, 'x'), true));
        $this->assertSame([1, 2], iterator_to_array(new DefaultIfEmptyIterator([1, 2], 99), false));
        // Yeniden-tuketilebilirlik: bos child 2x tuketilde ayni default'u verir.
        $it = new DefaultIfEmptyIterator([], 99);
        $this->assertSame([99], iterator_to_array($it, false));
        $this->assertSame([99], iterator_to_array($it, false));
    }

    public function testEnumerableSkipTakeCountShortcutThroughNewMotors(): void
    {
        // Uctan uca: ESKI _countFn devri + YENI motorlar (derive henuz koprude).
        $count = 0;
        $this->assertTrue(Enumerable::range(0, 10)->skip(3)->take(4)->tryGetNonEnumeratedCount($count));
        $this->assertSame(4, $count);
        $this->assertTrue(Enumerable::range(0, 10)->take(4)->skip(3)->tryGetNonEnumeratedCount($count));
        $this->assertSame(1, $count);
    }

    public function testSlicingMotorsRetraversableWithArrayChild(): void

    {

        // Generator motorlari dizi child ile yeniden-tuketilebilir (durum alanindan

        // bagimsizlik — ESKI OuterIterator $index sayaci bug'inin kalici kilidi).

        foreach ([

            new TakeIterator([1, 2, 3], 2),

            new TakeLastIterator([1, 2, 3], 2),

            new SkipIterator([1, 2, 3], 1),

            new SkipLastIterator([1, 2, 3], 1),

            new LimitIterator([1, 2, 3], 1, 1),

        ] as $it) {

            $first = iterator_to_array($it, false);

            $second = iterator_to_array($it, false);

            $this->assertSame($first, $second, $it::class . ' yeniden-tuketilebilir olmali');

        }

    }



    public function testTakeLastSeekableFastPathMatchesRingBuffer(): void

    {

        // G2a B4 kapisi: child SeekableIterator+Countable ise seek hizli yolu

        // ring-buffer ile AYNI sonucu vermeli (kaydirma + sinir durumlar).

        // ArrayObject iterable ama SeekableIterator DEGIL -> ring-buffer yolu.

        $src = ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5];

        foreach ([1, 2, 4, 5, 6, 0, -1] as $n) {

            $seekable = new TakeLastIterator(new ArrayIterator($src), $n);

            $ring = new TakeLastIterator(new \ArrayObject($src), $n);

            $this->assertSame(

                iterator_to_array($ring, true),

                iterator_to_array($seekable, true),

                'seek yolu ring-buffer ile ayni olmali (n=' . $n . ')'

            );

        }

    }



    public function testTakeLastSeekableFastPathActuallySeeks(): void

    {

        // Pozitif kontrol 1: seekable child'de seek CAGRILMALI (hizli yol olmusu).

        $src = range(1, 5);

        $probe = new class ($src) extends ArrayIterator {

            public int $seekCalls = 0;



            public function seek($offset): void

            {

                $this->seekCalls++;

                parent::seek($offset);

            }

        };

        $it = new TakeLastIterator($probe, 2);

        $this->assertSame([3 => 4, 4 => 5], iterator_to_array($it, true));

        $this->assertSame(1, $probe->seekCalls, 'n<total iken seek hizli yolu devreye girmeli');



        // Pozitif kontrol 2: n >= total ise seek GEREKMEZ (bastan akit).

        $probe2 = new class ($src) extends ArrayIterator {

            public int $seekCalls = 0;



            public function seek($offset): void

            {

                $this->seekCalls++;

                parent::seek($offset);

            }

        };

        $it2 = new TakeLastIterator($probe2, 10);

        $this->assertSame($src, iterator_to_array($it2, false));

        $this->assertSame(0, $probe2->seekCalls, 'n>=total iken seek cagrilmamali');

    }



    #region G2b yeni yuzey + imza gocu (takeUntil/skipUntil/peek/each/append*/prepend*/chunk keySelector)

    // --- takeUntil / skipUntil (negasyon sarmalayicilari) ---

    public function testTakeUntilStopsWhenPredicateTrue(): void
    {
        $r = Enumerable::wrap([1, 2, 3, 4])->takeUntil(static fn(int $v): bool => $v >= 3);
        $this->assertSame([1, 2], $r->toArray());
    }

    public function testSkipUntilSkipsWhilePredicateFalse(): void
    {
        $r = Enumerable::wrap([1, 2, 3, 4])->skipUntil(static fn(int $v): bool => $v >= 3);
        $this->assertSame([3, 4], $r->toArray());
    }

    public function testTakeUntilKeepsKeys(): void
    {
        $r = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3])
            ->takeUntil(static fn(int $v): bool => $v >= 3);
        $this->assertSame(['a' => 1, 'b' => 2], $r->toArray(true));
    }

    public function testTakeUntilCallableReceivesExactlyTwoArguments(): void
    {
        $arity = null;
        Enumerable::wrap([1, 2])->takeUntil(static function (...$args) use (&$arity): bool {
            $arity = count($args);

            return false;
        })->toArray();
        $this->assertSame(2, $arity, 'takeUntil predicate 2 arguman (DECISIONS 2.28 m1)');
    }

    public function testSkipUntilCallableReceivesExactlyTwoArguments(): void
    {
        $arity = null;
        Enumerable::wrap([1, 2])->skipUntil(static function (...$args) use (&$arity): bool {
            $arity = count($args);

            return true;
        })->toArray();
        $this->assertSame(2, $arity, 'skipUntil predicate 2 arguman (DECISIONS 2.28 m1)');
    }

    public function testTakeUntilSkipUntilFindCountIsNull(): void
    {
        // Kosullu kesme: sayim notr (takeWhile/skipWhile paritesi).
        $e = Enumerable::wrap([1, 2, 3]);
        $c = 0;
        $this->assertFalse($e->takeUntil(static fn(): bool => false)->tryGetNonEnumeratedCount($c));
        $this->assertFalse($e->skipUntil(static fn(): bool => true)->tryGetNonEnumeratedCount($c));
    }

    // --- peek (tembel, non-terminal) ---

    public function testPeekIsLazyAndNonTerminal(): void
    {
        $log = [];
        $peeped = Enumerable::wrap([1, 2, 3])->peek(static function (int $v) use (&$log): void {
            $log[] = $v;
        });
        $this->assertSame([], $log, 'peek() cagrisi tek basina action calistirmaz (tembel)');
        $this->assertSame([1, 2, 3], $peeped->toArray());
        $this->assertSame([1, 2, 3], $log, 'action tuketim sirasinda calisir');
    }

    public function testPeekKeepsKeysAndInheritsCount(): void
    {
        $e = Enumerable::wrap(['x' => 1, 'y' => 2])->peek(static function (): void {});        $this->assertSame(['x' => 1, 'y' => 2], $e->toArray(true));
        $c = 0;
        $this->assertTrue($e->tryGetNonEnumeratedCount($c));
        $this->assertSame(2, $c);
    }

    public function testPeekCallableReceivesExactlyTwoArguments(): void
    {
        $arity = null;
        Enumerable::wrap([1, 2])->peek(static function (...$args) use (&$arity): void {
            $arity = count($args);
        })->toArray();
        $this->assertSame(2, $arity);
    }

    public function testPeekIteratorFindCountInheritsAndReversedNull(): void
    {
        $it = new PeekIterator([1, 2, 3], static function (): void {});
        $this->assertSame(3, $it->findCount());
        $this->assertNull($it->reversed(), 'peek yon-bagimlidir (yan etki sirasi)');
    }

    // --- each (terminal) ---

    public function testEachIsTerminalAndRunsImmediately(): void
    {
        $log = [];
        Enumerable::wrap([1, 2, 3])->each(static function (int $v, mixed $k) use (&$log): void {
            $log[] = [$v, $k];
        });
        $this->assertSame([[1, 0], [2, 1], [3, 2]], $log, 'each cagri aninda akisin tamamini tuketir');
    }

    public function testEachCallableReceivesExactlyTwoArguments(): void
    {
        $arity = null;
        Enumerable::wrap([1])->each(static function (...$args) use (&$arity): void {
            $arity = count($args);
        });
        $this->assertSame(2, $arity);
    }

    // --- append / prepend (imza daralmasi: KAE duser, reindex) ---

    public function testAppendReindexesKeys(): void
    {
        // F.27-G2b imza daralmasinin KAE sonucu: anahtarlar duser, 0,1,2 reindex.
        $e = Enumerable::wrap(['a' => 1, 'b' => 2]);
        $this->assertSame([0 => 1, 1 => 2, 2 => 9], $e->append(9)->toArray(true));
    }

    public function testPrependReindexesKeys(): void
    {
        $e = Enumerable::wrap(['a' => 1, 'b' => 2]);
        $this->assertSame([0 => 0, 1 => 1, 2 => 2], $e->prepend(0)->toArray(true));
    }

    public function testAppendPrependFindCountPlusOne(): void
    {
        $e = Enumerable::wrap([1, 2, 3]);
        foreach (['append', 'prepend'] as $m) {
            $c = 0;
            $this->assertTrue($e->{$m}(9)->tryGetNonEnumeratedCount($c), "{$m} sayim devreder");
            $this->assertSame(4, $c, "{$m} sayim +1");
        }
        foreach (['appendKeyed', 'prependKeyed'] as $m) {
            $c = 0;
            $this->assertTrue($e->{$m}('k', 9)->tryGetNonEnumeratedCount($c), "{$m} sayim devreder");
            $this->assertSame(4, $c, "{$m} sayim +1");
        }
    }

    public function testInjectIteratorFindCountAndReversed(): void
    {
        $it = new InjectIterator([1, 2, 3], 9, atHead: false);
        $this->assertSame(4, $it->findCount());
        $this->assertNull($it->reversed(), 'append yon-bagimlidir (basa/sona ekleme farkli)');
    }

    // --- appendKeyed / prependKeyed (KAE korur, cakisma iki kayit) ---

    public function testAppendKeyedPreservesKeys(): void
    {
        $e = Enumerable::wrap(['a' => 1, 'b' => 2]);
        $this->assertSame(['a' => 1, 'b' => 2, 'z' => 9], $e->appendKeyed('z', 9)->toArray(true));
    }

    public function testPrependKeyedPreservesKeys(): void
    {
        $e = Enumerable::wrap(['a' => 1, 'b' => 2]);
        $this->assertSame(['z' => 0, 'a' => 1, 'b' => 2], $e->prependKeyed('z', 0)->toArray(true));
    }

    public function testAppendKeyedConflictKeepsBothRecords(): void
    {
        // Cakisma politikasi YOK: eklenen anahtar mevcutla carissa IKI kayit.
        // iterator_to_array duplicate anahtari ezer; akis foreach ile sayilir.
        $seen = [];
        foreach (Enumerable::wrap(['a' => 1, 'b' => 2])->appendKeyed('a', 9) as $k => $v) {
            $seen[] = [$k, $v];
        }
        $this->assertSame([['a', 1], ['b', 2], ['a', 9]], $seen);
    }

    public function testKeyedInjectIteratorFindCountAndReversed(): void
    {
        $it = new KeyedInjectIterator([1, 2, 3], 'z', 9, atHead: false);
        $this->assertSame(4, $it->findCount());
        $this->assertNull($it->reversed());
    }

    public function testPrependKeyedHeadEmitsBeforeChild(): void
    {
        // Bas-model: ilk kayit akis tuketilmeden once yayinlanir (lazy child).
        $lazy = (static function (): \Generator {
            yield 1;
            yield 2;
        })();
        $it  = new KeyedInjectIterator($lazy, 'z', 0, atHead: true);
        $first = null;
        foreach ($it as $k => $v) {
            $first = [$k, $v];
            break;
        }
        $this->assertSame(['z', 0], $first, 'bas-model ilk kaydi akistan once verir');
    }

    // --- chunk keySelector (imza genislemesi) ---

    public function testChunkKeySelectorSetsChunkKeys(): void
    {
        $c = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4])
            ->chunk(2, static fn($chunk, int $i): string => 'p' . $i);
        $keys = [];
        foreach ($c as $k => $part) {
            $keys[] = $k;
        }
        $this->assertSame(['p0', 'p1'], $keys);
    }

    public function testChunkKeySelectorKeepsInnerReindex(): void
    {
        // Parca ici anahtarlar DUSER (ESKI kilit), keySelector olsa bile.
        $c = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3])
            ->chunk(2, static fn($chunk, int $i): string => 'p' . $i);
        $parts = [];
        foreach ($c as $part) {
            $parts[] = $part->toArray(true);
        }
        $this->assertSame([[0 => 1, 1 => 2], [0 => 3]], $parts);
    }

    public function testChunkWithoutKeySelectorKeepsIndexKeys(): void
    {
        // ESKI parite: keySelector YOK -> parca indeksi 0,1,2.
        $keys = [];
        foreach (Enumerable::wrap([1, 2, 3, 4])->chunk(2) as $k => $part) {
            $keys[] = $k;
        }
        $this->assertSame([0, 1], $keys);
    }

    public function testChunkKeySelectorFindCountStillCeil(): void
    {
        // Motor seviyesi: keySelector findCount'u etkilemez (ceil paritesi).
        $it = new ChunkIterator([1, 2, 3, 4, 5], 2, false, static fn($c, int $i): int => $i);
        $this->assertSame(3, $it->findCount());
    }

    // --- imza kilidleri (reflection; yon degisimi pozitif kontrolu) ---

    public function testAppendPrependSignatureNarrowed(): void
    {
        // F.27-G2b: append/prepend tek parametre ($key kaldirildi).
        $this->assertSame(1, (new ReflectionMethod(Enumerable::class, 'append'))->getNumberOfParameters());
        $this->assertSame(1, (new ReflectionMethod(Enumerable::class, 'prepend'))->getNumberOfParameters());
    }

    public function testChunkSignatureWidened(): void
    {
        $this->assertSame(2, (new ReflectionMethod(Enumerable::class, 'chunk'))->getNumberOfParameters());
    }

    public function testG2bNewSurfaceExistsOnInterfaceAndClass(): void
    {
        foreach (['appendKeyed', 'prependKeyed', 'takeUntil', 'skipUntil', 'peek', 'each'] as $m) {
            $this->assertTrue(
                (new ReflectionMethod(EnumerableInterface::class, $m))->isPublic(),
                "arayuzde {$m} olmali"
            );
            $this->assertTrue(
                (new ReflectionMethod(Enumerable::class, $m))->isPublic(),
                "sinifta {$m} olmali"
            );
        }
    }

    #endregion G2b yeni yuzey + imza gocu

    #endregion G2 dilimleme + yan etki motorlari (findCount parite + akis)


    #region G6c-3b-1: kernel swap sonrasi sayim kanali (K-A) + negatif slice (K-B)

    public function testNegativeSliceCountsAreNowKnown(): void
    {
        // K-B (kullanici karari 15.11): motor seviyesi negatif dilim argumaninda
        // ESKI deriveCount'un muhafazakar null'undan DAHA iyi bilir. Sayim
        // kanali false -> true OLUR (icerik/anahtar DEGISMEZ, yalniz kanalda
        // bilgi belirir). Pozitif kontrol: deger de dogru.
        $e = Enumerable::wrap([1, 2, 3, 4, 5]);
        $c = 0;

        // take(-1) = bos akis -> sayim 0 ve BILINIR.
        $this->assertTrue($e->take(-1)->tryGetNonEnumeratedCount($c), 'take(-1) sayim kanali acik olmali');
        $this->assertSame(0, $c, 'take(-1) sayimi 0');
        $this->assertSame([], $e->take(-1)->toArray(), 'take(-1) icerigi bos (degismedi)');

        // takeLast(-1) = bos akis -> sayim 0 ve BILINIR.
        $this->assertTrue($e->takeLast(-1)->tryGetNonEnumeratedCount($c), 'takeLast(-1) sayim kanali acik');
        $this->assertSame(0, $c, 'takeLast(-1) sayimi 0');
        $this->assertSame([], $e->takeLast(-1)->toArray(), 'takeLast(-1) icerigi bos (degismedi)');

        // skip(-1) == skip(0) -> tum akis, sayim tam (5).
        $this->assertTrue($e->skip(-1)->tryGetNonEnumeratedCount($c), 'skip(-1) sayim kanali acik');
        $this->assertSame(5, $c, 'skip(-1) sayimi 5');
        $this->assertSame([1, 2, 3, 4, 5], $e->skip(-1)->toArray(), 'skip(-1) icerigi tam (degismedi)');

        // skipLast(-1) == skipLast(0) -> tum akis, sayim tam (5).
        $this->assertTrue($e->skipLast(-1)->tryGetNonEnumeratedCount($c), 'skipLast(-1) sayim kanali acik');
        $this->assertSame(5, $c, 'skipLast(-1) sayimi 5');
        $this->assertSame([1, 2, 3, 4, 5], $e->skipLast(-1)->toArray(), 'skipLast(-1) icerigi tam (degismedi)');
    }

    public function testLimitCountShortCircuitArrived(): void
    {
        // K-A KAZANIM: ESKI derive'da limit icin sayim kurali YOKTU (COUNT_NONE)
        // -> kisayol kapaliydi. Motor araligin gercek uzunlugunu bilir.
        $e = Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5]);
        $c = 0;

        $this->assertTrue($e->limit(2, 2)->tryGetNonEnumeratedCount($c), 'limit(2,2) kisayol geldi');
        $this->assertSame(2, $c);
        $this->assertTrue($e->limit(2, -1)->tryGetNonEnumeratedCount($c), 'limit(2,-1) sinirsiz kuyruk');
        $this->assertSame(3, $c);
        $this->assertTrue($e->limit(99, 2)->tryGetNonEnumeratedCount($c), 'limit(99,2) tasma -> 0');
        $this->assertSame(0, $c);
        // icerik paritesi: kisayol acilmasi uretimi degistirmez (anahtarlar korunur).
        $this->assertSame(['c' => 3, 'd' => 4], $e->limit(2, 2)->toArray(true));
    }

    public function testChunkCountShortCircuitArrived(): void
    {
        // K-A KAZANIM: ChunkIterator::findCount() = ceil(child/size).
        // ESKI derive'da kural yoktu -> kisayol kapaliydi.
        $c = 0;
        $this->assertTrue(Enumerable::wrap([1, 2, 3, 4, 5])->chunk(2)->tryGetNonEnumeratedCount($c), 'chunk(5/2) kisayol geldi');
        $this->assertSame(3, $c);
        $this->assertTrue(Enumerable::wrap([1, 2, 3, 4])->chunk(2)->tryGetNonEnumeratedCount($c), 'chunk(4/2) tam bolunme');
        $this->assertSame(2, $c);
        $this->assertTrue(Enumerable::wrap([])->chunk(1)->tryGetNonEnumeratedCount($c), 'chunk(bos) -> 0 parca');
        $this->assertSame(0, $c);
        // icerik paritesi.
        $this->assertSame([[1, 2], [3, 4], [5]], array_map('iterator_to_array', iterator_to_array(Enumerable::wrap([1, 2, 3, 4, 5])->chunk(2), false)));
    }

    public function testWrapArrayKeepsCountChannelAndSliceFastPath(): void
    {
        // K-A temeli: wrap artik diziyi GeneratorIterator'a sarmalamiyor;
        // $iterable'da dizi KENDISI kalir -> sayim O(1) kanali + motorlarin
        // tip-tanili hizli yollari gorunur. (Eski wrap: Countable kapisi
        // GeneratorIterator'a toslar, sayim NULL olurdu.)
        $e = Enumerable::wrap([1, 2, 3, 4, 5]);
        $c = 0;
        $this->assertTrue($e->tryGetNonEnumeratedCount($c), 'wrap(array) sayim O(1) kanali acik olmali');
        $this->assertSame(5, $c);

        // B4 dizi dilimi: takeLast dizi child'da dogru sonuc vermeli (hiz ayri bench).
        $this->assertSame([3 => 4, 4 => 5], $e->takeLast(2)->toArray(true));
        $this->assertSame([3 => 4, 4 => 5], $e->takeLast(2)->toArray(true), 'takeLast dizi dilimi yeniden-tuketilebilir');

        // Motor zinciri boyunca sayim korunur (K-A zincir devri).
        $this->assertTrue(Enumerable::range(0, 10)->skip(3)->take(4)->tryGetNonEnumeratedCount($c), 'skip->take zincir sayim');
        $this->assertSame(4, $c);
        $this->assertTrue(Enumerable::range(0, 10)->take(4)->skip(3)->tryGetNonEnumeratedCount($c), 'take->skip zincir sayim');
        $this->assertSame(1, $c);
    }

    #endregion G6c-3b-1: kernel swap sonrasi sayim kanali (K-A) + negatif slice (K-B)
}
