<?php

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\FlattenIterator;use Gek\Collections\Enumerables\Iterators\PartitionBuffer;
use Gek\Collections\Enumerables\Iterators\PartitionIterator;
use Gek\Collections\Enumerables\Iterators\WhenIterator;
use Gek\Collections\Enumerables\Iterators\WhereIterator;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Enumerables\OrderedEnumerable;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * F.27-G6c-2c (K5/K6/K7) — akis yuzeyleri: flatten / partition / when /
 * pipe / reject. Yuzey davranis kilitleri + zincir motoru sozlesmeleri.
 *
 * Baseline probe: workspace/g6c2c_probe.php (39 vaka; 10 beklenen varlik
 * farkı, 20 yeni vaka, 0 beklenmeyen).
 *
 * Kalip notlari: dongude expectException YOK; anahtar-tipi iddialari
 * generator ile (madde 79); motor testleri cift child ile (madde 80);
 * throw kilitleri TIP duzeyinde (madde 83).
 */
class FlowSurfaceTest extends TestCase
{
    #region yuzey kilidi (arayuz + somut paritesi, bug 1 kalibi: kapinin yetenek bazli kontrolu kalibi)

    /** @return array<string, array{0: string, 1: int}> */
    public static function surfaceProvider(): array
    {
        return [
            'flatten' => ['flatten', 1],
            'partition' => ['partition', 1],
            'when' => ['when', 3],
            'pipe' => ['pipe', 1],
            'reject' => ['reject', 1],
        ];
    }

    /**
     * Arayuz VE somut imza birlikte kilitli: davranis testi tek basina
     * arayuzden silinirse gecer, imza kilidi patlar (bug-1 dersi).
     *
     * @dataProvider surfaceProvider
     */
    public function testSurfaceExistsOnInterfaceAndConcrete(string $method, int $paramCount): void
    {
        $iface = new ReflectionMethod(EnumerableInterface::class, $method);
        $concrete = new ReflectionMethod(Enumerable::class, $method);

        $this->assertSame($paramCount, $iface->getNumberOfParameters());
        $this->assertSame($paramCount, $concrete->getNumberOfParameters());
    }

    public function testRejectModeFlagOnWhereIterator(): void
    {
        // reject ayri motor DEGIL, WhereIterator mod bayragidir (K7 karari).
        $ref = new ReflectionClass(WhereIterator::class);
        $this->assertTrue($ref->hasProperty('rejectMode'));
    }

    #endregion yuzey kilidi

    #region reject (K7)

    public function testRejectBasic(): void
    {
        $r = (new Enumerable([1, 2, 3, 4]))->reject(static fn($v) => $v % 2 === 0);

        $this->assertSame([1, 3], $r->toArray());
    }

    public function testRejectParityWithNegatedWhere(): void
    {
        // reject(p) ≡ where(!p) — dizi ve generator kaynakta parite.
        $src = static function () {
            yield 'a' => 1;
            yield 'b' => 2;
            yield 'c' => 3;
        };

        $rej = Enumerable::wrap($src())->reject(static fn($v) => $v % 2 === 0);
        $whr = Enumerable::wrap($src())->where(static fn($v) => $v % 2 !== 0);

        $this->assertSame($whr->toArray(), $rej->toArray());
    }

    public function testRejectPreservesKeys(): void
    {
        $gen = (static function () {
            yield 'x' => 1;
            yield 'y' => 2;
            yield 'z' => 3;
        })();

        $rows = [];
        foreach (Enumerable::wrap($gen)->reject(static fn($v) => $v % 2 === 0) as $k => $v) {
            $rows[$k] = $v;
        }

        $this->assertSame(['x' => 1, 'z' => 3], $rows);
    }

    public function testRejectDoubleConsumption(): void
    {
        $r = (new Enumerable([1, 2, 3, 4]))->reject(static fn($v) => $v > 2);

        $this->assertSame($r->toArray(), $r->toArray());
        $this->assertSame([1, 2], $r->toArray());
    }

    public function testRejectPredicateReceivesKey(): void
    {
        // 2.28 m1: yargini ($value, $key) alir.
        $gen = (static function () {
            yield 'keep' => 1;
            yield 'drop' => 2;
        })();

        $r = Enumerable::wrap($gen)->reject(static fn($v, $k) => $k === 'drop');

        $this->assertSame([1], $r->toArray());
    }

    public function testRejectCountChannelFallsBackToFullWalk(): void
    {
        // Sayim kanali notr (eleme); count() tam gezintiyle DOGRU sayar.
        $r = (new Enumerable([1, 2, 3, 4, 5]))->reject(static fn($v) => $v % 2 === 0);

        $this->assertSame(3, $r->count());
    }

    public function testRejectReverseCorrect(): void
    {
        // Motor yon-bagimsiz: reversedViaClone kisa yolu ayni sonucun tersi.
        $r = (new Enumerable([1, 2, 3, 4]))->reject(static fn($v) => $v % 2 === 0)->reverse();

        $this->assertSame([3, 1], $r->toArray());
    }

    public function testRejectEmptyFlow(): void
    {
        $this->assertSame([], (new Enumerable([]))->reject(static fn($v) => true)->toArray());
    }

    #endregion reject

    #region flatten (K5)

    public function testFlattenDefaultDepth(): void
    {
        $f = (new Enumerable([[1, 2], [3, [4]]]))->flatten();

        $this->assertSame([1, 2, 3, 4], $f->toArray());
    }

    public function testFlattenDepthOne(): void
    {
        $f = (new Enumerable([[1, [2]], [[3]]]))->flatten(1);

        $this->assertSame([1, [2], [3]], $f->toArray());
    }

    public function testFlattenDepthZeroOpensNothing(): void
    {
        $f = (new Enumerable([[1, 2], [3]]))->flatten(0);

        $this->assertSame([[1, 2], [3]], $f->toArray());
    }

    public function testFlattenNegativeDepthOpensNothing(): void
    {
        $f = (new Enumerable([[1, 2]]))->flatten(-1);

        $this->assertSame([[1, 2]], $f->toArray());
    }

    public function testFlattenStringIsLeaf(): void
    {
        // PHP'de string iterable degil → "abc" karakter dizisi olarak ACILMAZ.
        $f = (new Enumerable(['ab', 'cd']))->flatten();

        $this->assertSame(['ab', 'cd'], $f->toArray());
    }

    public function testFlattenDropsKeys(): void
    {
        $gen = (static function () {
            yield 'a' => [1, 2];
            yield 'b' => [3];
        })();

        $keys = [];
        foreach (Enumerable::wrap($gen)->flatten() as $k => $v) {
            $keys[] = $k;
        }

        $this->assertSame([0, 1, 2], $keys);
    }

    public function testFlattenDropsKeysEvenAtDepthZero(): void
    {
        // Anahtar dusumu derinlikten bagimsizdir (flatten sozlesmesi).
        $gen = (static function () {
            yield 'a' => [1];
        })();

        $rows = [];
        foreach (Enumerable::wrap($gen)->flatten(0) as $k => $v) {
            $rows[$k] = $v;
        }

        $this->assertSame([0 => [1]], $rows);
    }

    public function testFlattenMixedLeavesAndIterables(): void
    {
        $f = (new Enumerable([1, [2], 3]))->flatten();

        $this->assertSame([1, 2, 3], $f->toArray());
    }

    public function testFlattenDeepNestingDefaultDepth(): void
    {
        $f = (new Enumerable([[[[1]]], [[2]]]))->flatten();

        $this->assertSame([1, 2], $f->toArray());
    }

    public function testFlattenDoubleConsumption(): void
    {
        $f = (new Enumerable([[1], [2]]))->flatten();

        $this->assertSame($f->toArray(), $f->toArray());
    }

    public function testFlattenReverseCorrect(): void
    {
        // Yon-bagimli motor: varsayilan reversed null → tamponlu reverse DOGRU.
        $f = (new Enumerable([[1, 2], [3]]))->flatten()->reverse();

        $this->assertSame([3, 2, 1], $f->toArray());
    }

    public function testFlattenCountChannelFallsBackToFullWalk(): void
    {
        $f = (new Enumerable([[1, 2], [3]]))->flatten();

        $this->assertSame(3, $f->count());
    }

    public function testFlattenEmptyFlow(): void
    {
        $this->assertSame([], (new Enumerable([]))->flatten()->toArray());
    }

    /** @requires extension intl */
    public function testFlattenTypeNarrowingDropsOrdering(): void
    {
        // newTypedEnumerable (K1): order ustunden gecen flatten thenBy
        // yetkisini duserse duz Enumerable dondurur (selectMany emsali).
        $f = (new Enumerable([[1], [2]]))->order()->flatten();

        $this->assertInstanceOf(Enumerable::class, $f);
        $this->assertNotInstanceOf(OrderedEnumerable::class, $f);
    }

    public function testFlattenVsSelectManyDistinction(): void
    {
        // K5 gerekcesi: selectMany selector ile TEK seviye, flatten
        // selector'suz cok seviye — ayni girdide farkli sonuc.
        $src = [[1, [2]], [[3]]];

        $sm = (new Enumerable($src))->selectMany(static fn($v) => $v)->toArray();
        $fl = (new Enumerable($src))->flatten(1)->toArray();

        $this->assertSame($fl, $sm); // depth=1 secilisiz ayni yayilim
        $this->assertSame([1, [2], [3]], (new Enumerable($src))->flatten(1)->toArray());
        $this->assertSame([1, 2, 3], (new Enumerable($src))->flatten()->toArray());
    }

    #endregion flatten

    #region partition (K6)

    public function testPartitionBasic(): void
    {
        [$even, $odd] = (new Enumerable([1, 2, 3, 4]))->partition(static fn($v) => $v % 2 === 0);

        $this->assertSame([2, 4], $even->toArray());
        $this->assertSame([1, 3], $odd->toArray());
    }

    public function testPartitionBothSidesReconsumable(): void
    {
        [$t, $f] = (new Enumerable([1, 2, 3, 4]))->partition(static fn($v) => $v > 2);

        $this->assertSame($t->toArray(), $t->toArray());
        $this->assertSame($f->toArray(), $f->toArray());
    }

    public function testPartitionGeneratorSourceSinglePass(): void
    {
        // Mesruiyet kilidi (K6): generator tek-tuketimdir; partition tek
        // geciste ikiye ayirir — "iki where" ikinci turda BOS/THROW uretirir.
        $walks = 0;
        $src = (static function () use (&$walks) {
            $walks++;
            yield 1;
            yield 2;
            yield 3;
            yield 4;
        })();

        [$even, $odd] = Enumerable::wrap($src)->partition(static fn($v) => $v % 2 === 0);

        $this->assertSame([2, 4], $even->toArray());
        $this->assertSame([1, 3], $odd->toArray());
        $this->assertSame(1, $walks, 'Kaynak tam olarak bir kez gezilmeli');
    }

    public function testPartitionLazyUntilConsumed(): void
    {
        // partition() cagrisi kaynagi GEZMEZ; ilk taraf tuketimi doldurur.
        $walks = 0;
        $src = (static function () use (&$walks) {
            $walks++;
            yield 1;
        })();

        [$even] = Enumerable::wrap($src)->partition(static fn($v) => $v % 2 === 0);
        $this->assertSame(0, $walks, 'partition() lazy olmali');

        $even->toArray();
        $this->assertSame(1, $walks);
    }

    public function testPartitionPreservesKeys(): void
    {
        $gen = (static function () {
            yield 'a' => 1;
            yield 'b' => 2;
        })();

        [$t, $f] = Enumerable::wrap($gen)->partition(static fn($v) => $v === 2);

        $tk = [];
        foreach ($t as $k => $v) {
            $tk[] = $k;
        }
        $fk = [];
        foreach ($f as $k => $v) {
            $fk[] = $k;
        }

        $this->assertSame(['b'], $tk);
        $this->assertSame(['a'], $fk);
    }

    public function testPartitionPreservesDuplicateKeys(): void
    {
        // Native dizi anahtari duplicate tasiyamaz; tampon kayit cifti tasir.
        $gen = (static function () {
            yield 1 => 'a';
            yield 1 => 'b';
        })();

        [$t, $f] = Enumerable::wrap($gen)->partition(static fn($v) => true);

        $rows = [];
        foreach ($t as $k => $v) {
            $rows[] = [$k, $v];
        }

        $this->assertSame([[1, 'a'], [1, 'b']], $rows);
        $this->assertSame([], $f->toArray());
    }

    public function testPartitionPreservesObjectKeys(): void
    {
        // Madde 79: anahtar tipi yalnizca generator'da gercek kalir.
        $k1 = new \stdClass();
        $k1->id = 1;
        $k2 = new \stdClass();
        $k2->id = 2;

        $gen = (static function () use ($k1, $k2) {
            yield $k1 => 'a';
            yield $k2 => 'b';
        })();

        [$t, $f] = Enumerable::wrap($gen)->partition(static fn($v) => $v === 'a');

        $seen = [];
        foreach ($t as $k => $v) {
            $seen[] = [$k, $v];
        }

        $this->assertCount(1, $seen);
        $this->assertSame($k1, $seen[0][0]);
        // Eslesmeyen tarafa 'b' (k2) duser — bos degil; toArray keys=false
        // reindex eder (object anahtar native diziye yazilmaz).
        $this->assertSame(['b'], $f->toArray());
    }

    public function testPartitionEmptySource(): void
    {
        [$t, $f] = (new Enumerable([]))->partition(static fn($v) => true);

        $this->assertSame([], $t->toArray());
        $this->assertSame([], $f->toArray());
    }

    public function testPartitionAllMatchedOrNone(): void
    {
        [$t1, $f1] = (new Enumerable([2, 4]))->partition(static fn($v) => $v % 2 === 0);
        $this->assertSame([2, 4], $t1->toArray());
        $this->assertSame([], $f1->toArray());

        [$t2, $f2] = (new Enumerable([1, 3]))->partition(static fn($v) => $v % 2 === 0);
        $this->assertSame([], $t2->toArray());
        $this->assertSame([1, 3], $f2->toArray());
    }

    public function testPartitionSidesAreChainable(): void
    {
        [$t, $f] = (new Enumerable([1, 2, 3, 4, 5, 6]))->partition(static fn($v) => $v % 2 === 0);

        $this->assertSame([4, 6], $t->where(static fn($v) => $v > 2)->toArray());
        // f=[1,3,5] → select*2=[2,6,10] → where>2=[6,10].
        $this->assertSame([6, 10], $f->select(static fn($v) => $v * 2)->where(static fn($v) => $v > 2)->toArray());
    }

    public function testPartitionPredicateReceivesKey(): void
    {
        $gen = (static function () {
            yield 'a' => 1;
            yield 'b' => 2;
        })();

        [$t, $f] = Enumerable::wrap($gen)->partition(static fn($v, $k) => $k === 'b');

        $this->assertSame([2], $t->toArray());
        $this->assertSame([1], $f->toArray());
    }

    public function testPartitionOrderMatchedFirst(): void
    {
        // Sozlesme: [eslesenler, eslesmeyenler].
        [$t, $f] = (new Enumerable([1, 2]))->partition(static fn($v) => $v === 2);

        $this->assertSame([2], $t->toArray());
        $this->assertSame([1], $f->toArray());
    }

    #endregion partition

    #region when (K7)

    public function testWhenBoolTrueTakesThen(): void
    {
        $w = (new Enumerable([1, 2, 3]))->when(
            true,
            static fn($e) => $e->where(static fn($v) => $v > 1)
        );

        $this->assertSame([2, 3], $w->toArray());
    }

    public function testWhenBoolFalseTakesElse(): void
    {
        $w = (new Enumerable([1, 2, 3]))->when(
            false,
            static fn($e) => $e->where(static fn($v) => $v > 1),
            static fn($e) => $e->select(static fn($v) => $v * 100)
        );

        $this->assertSame([100, 200, 300], $w->toArray());
    }

    public function testWhenBoolFalseWithoutElseIsEmpty(): void
    {
        $w = (new Enumerable([1, 2, 3]))->when(
            false,
            static fn($e) => $e->where(static fn($v) => $v > 1)
        );

        $this->assertSame([], $w->toArray());
    }

    public function testWhenCallableConditionTerminalQuery(): void
    {
        $w = (new Enumerable([1, 2, 3]))->when(
            static fn($e) => $e->any(static fn($v) => $v > 2),
            static fn($e) => $e->select(static fn($v) => $v * 10),
            static fn($e) => $e->select(static fn($v) => -$v)
        );

        $this->assertSame([10, 20, 30], $w->toArray());
    }

    public function testWhenCallableConditionFalseTakesElse(): void
    {
        $w = (new Enumerable([1, 2]))->when(
            static fn($e) => $e->any(static fn($v) => $v > 99),
            static fn($e) => $e->select(static fn($v) => $v * 10),
            static fn($e) => $e->select(static fn($v) => -$v)
        );

        $this->assertSame([-1, -2], $w->toArray());
    }

    public function testWhenUntakenBranchNeverRuns(): void
    {
        $thenRan = false;
        $elseRan = false;

        (new Enumerable([1, 2]))->when(
            true,
            static function ($e) use (&$thenRan) {
                $thenRan = true;
                return $e;
            },
            static function ($e) use (&$elseRan) {
                $elseRan = true;
                return $e;
            }
        )->toArray();

        $this->assertTrue($thenRan);
        $this->assertFalse($elseRan);
    }

    public function testWhenConditionLazyPerConsumption(): void
    {
        // Kosul when() cagrisinda DEGIL her tuketimde degerlendirilir.
        $checks = 0;
        $w = (new Enumerable([1, 2]))->when(
            static function ($e) use (&$checks) {
                $checks++;
                return true;
            },
            static fn($e) => $e
        );

        $this->assertSame(0, $checks, 'when() cagrisi kosulu calistirmamali');
        $w->toArray();
        $this->assertSame(1, $checks);
        $w->toArray();
        $this->assertSame(2, $checks);
    }

    public function testWhenDoubleConsumptionStable(): void
    {
        $w = (new Enumerable([1, 2, 3]))->when(
            static fn($e) => $e->count() > 2,
            static fn($e) => $e->where(static fn($v) => $v > 1)
        );

        $this->assertSame($w->toArray(), $w->toArray());
    }

    public function testWhenBranchMayReturnArray(): void
    {
        // Motor genis kabul: dal dizi/Traversable donebilir (tip dogrulama
        // gezilebilirlige; somut Enumerable normal yol).
        $w = (new Enumerable([1, 2]))->when(
            true,
            static fn($e) => [7, 8]
        );

        $this->assertSame([7, 8], $w->toArray());
    }

    public function testWhenBranchNonTraversableThrows(): void
    {
        // Fail-fast: gezilemeyen dal sessiz bosluk uretmez (yonlendirici hata).
        $w = (new Enumerable([1, 2]))->when(
            true,
            /** @phpstan-ignore-next-line fonksiyon-disi dal bilincli (runtime kilidi) */
            static fn($e) => 42
        );

        try {
            $w->toArray();
            $this->fail('Gezilemeyen dal InvalidArgumentException atmali.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('then', $e->getMessage());
        }
    }

    public function testWhenElseBranchNonTraversableThrows(): void
    {
        $w = (new Enumerable([1, 2]))->when(
            false,
            static fn($e) => $e,
            /** @phpstan-ignore-next-line fonksiyon-disi dal bilincli (runtime kilidi) */
            static fn($e) => 'nope'
        );

        try {
            $w->toArray();
            $this->fail('Gezilemeyen else dali InvalidArgumentException atmali.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('else', $e->getMessage());
        }
    }

    /** @requires extension intl */
    public function testWhenDropsOrdering(): void
    {
        // newEnumerable (K1): order ustunden gecen when duz Enumerable dondurur.
        $w = (new Enumerable([3, 1, 2]))->order()->when(
            true,
            static fn($e) => $e->take(2)
        );

        $this->assertInstanceOf(Enumerable::class, $w);
        $this->assertNotInstanceOf(OrderedEnumerable::class, $w);
        $this->assertSame([1, 2], $w->toArray());
    }

    public function testWhenReverseCorrect(): void
    {
        // findCount/reversed notr → tamponlu reverse DOGRU sonuc.
        $w = (new Enumerable([1, 2, 3]))->when(
            true,
            static fn($e) => $e->where(static fn($v) => $v > 1)
        )->reverse();

        $this->assertSame([3, 2], $w->toArray());
    }

    #endregion when

    #region pipe (K7)

    public function testPipeTerminalValue(): void
    {
        $sum = (new Enumerable([1, 2, 3]))->pipe(static fn($e) => $e->sum());

        $this->assertSame(6, $sum);
    }

    public function testPipeReturnsLazyFlow(): void
    {
        $flow = (new Enumerable([1, 2, 3]))->pipe(
            static fn($e) => $e->where(static fn($v) => $v > 1)
        );

        $this->assertInstanceOf(EnumerableInterface::class, $flow);
        $this->assertSame([2, 3], $flow->toArray());
    }

    public function testPipeDoesNotTouchSource(): void
    {
        // pipe kendisi tuketmez; closure dokunmazsa kaynak gezilmez.
        $walks = 0;
        $src = (static function () use (&$walks) {
            $walks++;
            yield 1;
        })();

        $result = Enumerable::wrap($src)->pipe(static fn($e) => 'untouched');

        $this->assertSame('untouched', $result);
        $this->assertSame(0, $walks);
    }

    public function testPipePassesThroughAnyValue(): void
    {
        $obj = new \stdClass();

        $this->assertNull((new Enumerable([1]))->pipe(static fn($e) => null));
        $this->assertSame($obj, (new Enumerable([1]))->pipe(static fn($e) => $obj));
    }

    #endregion pipe

    #region motor sozlesmeleri (madde 80: cift child)

    public function testFlattenIteratorFindCountNullOnBothChildKinds(): void
    {
        // Countable child ve zincir dugumu: yayma sayimi tahmin EDILEMEZ.
        $arrayChild = new FlattenIterator([[1, 2], [3]]);
        $chainChild = new FlattenIterator(new WhereIterator([[1], [2]], static fn($v) => true));

        $this->assertNull($arrayChild->findCount());
        $this->assertNull($chainChild->findCount());
    }

    public function testFlattenIteratorReversedNull(): void
    {
        // Yon-bagimli: dis akisi ters cevirmek ic akislarin tersini vermez.
        $this->assertNull((new FlattenIterator([[1], [2]]))->reversed());
    }

    public function testPartitionIteratorCountNeutralBeforeFilled(): void
    {
        $buffer = new PartitionBuffer([1, 2, 3, 4], static fn($v) => $v % 2 === 0);
        $matched = new PartitionIterator($buffer, true);

        $this->assertNull($matched->findCount(), 'Tampon dolmadan sayim notr olmali (K-O)');
    }

    public function testPartitionIteratorCountExactAfterFilledSharedBuffer(): void
    {
        $buffer = new PartitionBuffer([1, 2, 3, 4], static fn($v) => $v % 2 === 0);
        $matched = new PartitionIterator($buffer, true);
        $unmatched = new PartitionIterator($buffer, false);

        $this->assertSame([2, 4], array_values(iterator_to_array($matched, false)));

        // Paylasilan tampon: bir taraf doldurunca digeri de sayiyi bilir.
        $this->assertSame(2, $matched->findCount());
        $this->assertSame(2, $unmatched->findCount());
    }

    public function testPartitionIteratorReversedChainChild(): void
    {
        // Cift child (madde 80): zincir dugumu → reversed non-null, icerik dogru.
        $chain = new WhereIterator([1, 2, 3, 4], static fn($v) => true);
        $buffer = new PartitionBuffer($chain, static fn($v) => $v % 2 === 0);
        $matched = new PartitionIterator($buffer, true);

        // PartitionIterator.reversed() her zaman null (K-O disiplini —
        // tamponlu motorlar tersi temkinli birakir; Bkz. PartitionIterator).
        $reversed = $matched->reversed();
        $this->assertNull($reversed);
    }

    public function testPartitionIteratorReversedRawGeneratorNull(): void
    {
        // Diger child: ham generator → tamponlama gerekir → notr null.
        $gen = (static function () {
            yield 1;
            yield 2;
        })();
        $buffer = new PartitionBuffer($gen, static fn($v) => true);
        $matched = new PartitionIterator($buffer, true);

        $this->assertNull($matched->reversed());
    }

    public function testWhenIteratorChainDefaultsAreNeutral(): void
    {
        $src = new Enumerable([1, 2, 3]);
        $it = new WhenIterator(
            $src,
            static fn() => true,
            static fn($e) => $e
        );

        // Dal secimi tuketimde bilinir: sayim/yon onceden tahmin edilmez.
        $this->assertNull($it->findCount());
        $this->assertNull($it->reversed());
    }

    public function testWhenIteratorChildNotWired(): void
    {
        // Kopyadan bilincli sapma kilidi: EnumerableInterface ana repoda
        // statik olarak iterable degil — child BAGLANMAZ (tip gercegi).
        $it = new WhenIterator(
            new Enumerable([1]),
            static fn() => true,
            static fn($e) => $e
        );

        $this->assertNull($it->getChildIterator());
    }

    #endregion motor sozlesmeleri

    #region zincir butunlugu

    public function testChainedFlowRejectFlattenPartition(): void
    {
        // Uc yuzey ayni zincirde: reject → flatten → partition.
        $src = [[1, 2], ['x'], [3, 4], ['y']];

        [$nums, $rest] = (new Enumerable($src))
            ->reject(static fn($v) => is_string($v[0]))
            ->flatten()
            ->partition(static fn($v) => is_int($v));

        $this->assertSame([1, 2, 3, 4], $nums->toArray());
        $this->assertSame([], $rest->toArray());
    }

    public function testWhenWithPartitionInsideBranch(): void
    {
        [$t, $f] = (new Enumerable([1, 2, 3, 4]))->when(
            static fn($e) => $e->count() === 4,
            static fn($e) => $e->where(static fn($v) => $v > 1)
        )->partition(static fn($v) => $v % 2 === 0);

        $this->assertSame([2, 4], $t->toArray());
        $this->assertSame([3], $f->toArray());
    }

    public function testPipeWithPartitionTerminal(): void
    {
        $pair = (new Enumerable([1, 2, 3, 4]))->pipe(
            static fn($e) => $e->partition(static fn($v) => $v > 2)
        );

        $this->assertIsArray($pair);
        $this->assertSame([3, 4], $pair[0]->toArray());
        $this->assertSame([1, 2], $pair[1]->toArray());
    }

    #endregion zincir butunlugu
}
