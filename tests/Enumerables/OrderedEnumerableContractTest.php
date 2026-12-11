<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\OrderedEnumerable;
use Gek\Collections\Exceptions\InvalidOperationException;
use PHPUnit\Framework\TestCase;

/**
 * F.27-G6c-3 K1 + K2 sozlesme kilitleri (DECISIONS 2.29 G6c-3 KARARLARI).
 *
 * K1 — TIP DURUSTLUGU (newEnumerable override): `thenBy` yalnizca `order*`
 * ve `thenBy*` zincirinde cagrilabilir. Aradan gecen HER operator `thenBy`
 * yetkisini dusurur (.NET `IOrderedEnumerable` paritesi: OrderBy(...).Where(...)
 * artik IOrderedEnumerable DEGILDIR). Siralamanin KENDISI dusmez, dusen sey
 * `thenBy` EKLEME yetegisidir.
 *
 * K2 — IMMUTABILITE: `thenBy` ayni nesneyi mutate edip `$this` dondurmaz;
 * `new static` ile YENI nesne doner. Eski ayni-nesne-mutasyonu bir zincirin
 * iki koldan kullanildiginda spec birikimine yol aciyordu; bu kilit tersine
 * cevrilmis halidir (kopya davranisi dogru kabul edildi, kullanici karari).
 *
 * Bu dosya YENI pozitif kontrolleri tasir; eski `thenBy` davranis kilitleri
 * (OrderByDefaultComparerTest, EnumerableAdvancedTest) hâlâ gecerlidir.
 */
final class OrderedEnumerableContractTest extends TestCase
{
    #region fixtures

    /**
     * Cok-kriter test verisi. `a` birincil, `b`/`c` ikincil kriterler.
     * r0/r1 a'da esittir → ikincil kriter ayirici; r2 tek basina.
     *
     * @return list<array{id:string,a:int,b:int,c:int}>
     */
    private static function rows(): array
    {
        return [
            ['id' => 'r0', 'a' => 1, 'b' => 2, 'c' => 1],
            ['id' => 'r1', 'a' => 1, 'b' => 1, 'c' => 2],
            ['id' => 'r2', 'a' => 2, 'b' => 9, 'c' => 9],
        ];
    }

    /** @return list<string> */
    private static function ids(EnumerableInterface $e): array
    {
        return $e->select(static fn(array $r): string => $r['id'])->toArray();
    }

    #endregion fixtures

    #region K1 — aradan operator thenBy yetkisini dusurur

    /** @requires extension intl */
    public function testOrderAloneIsOrderedEnumerable(): void
    {
        $o = Enumerable::wrap(self::rows())->orderBy(static fn(array $r): int => $r['a']);

        self::assertInstanceOf(OrderedEnumerable::class, $o);
        self::assertInstanceOf(OrderedEnumerableInterface::class, $o);
    }

    /**
     * K1 cekirdek: aradan operator sonrasi tip OrderedEnumerable DEGILDIR.
     * `thenBy` yuzeyi fiziksel olarak kalkar (arayuz yalan soylemez).
      * @requires extension intl
     */
    public function testIntermediateOperatorDropsOrderedType(): void
    {
        $base = Enumerable::wrap(self::rows())->orderBy(static fn(array $r): int => $r['a']);

        $afterWhere = $base->where(static fn(): bool => true);
        self::assertNotInstanceOf(OrderedEnumerableInterface::class, $afterWhere);
        self::assertInstanceOf(EnumerableInterface::class, $afterWhere);

        // Ayni kural baska ara operatorler icin de gecerli (tek noktada
        // newEnumerable override → tum operatorleri kapsar).
        self::assertNotInstanceOf(
            OrderedEnumerableInterface::class,
            $base->select(static fn(array $r): array => $r)
        );
        self::assertNotInstanceOf(OrderedEnumerableInterface::class, $base->reverse());
        self::assertNotInstanceOf(OrderedEnumerableInterface::class, $base->cache());
    }

    /**
     * K1: aradan operator sonrasi `thenBy` cagrisi yontem yokluguna degil,
     * anlamli bir InvalidOperationException'a dusmelidir. Cagrilabilirlik
     * arayuzde durur (OrderedEnumerable uzerinde), ama `iterable` artik
     * OrderedIterator olmadigi icin kapali zincir reddedilir.
     */
    public function testThenByAfterIntermediateOperatorThrows(): void
    {
        // where OrderedEnumerable'i duz Enumerable'a dusurur; dolayisiyla
        // uzerinde thenBy cagirmak yontem yoklugu (Error) olur. K1'in
        // anlamli hata yolu ise OrderedEnumerable KALIP iterable'inin
        // OrderedIterator olmaktan ciktigi durumdur: dogrudan OrderedEnumerable
        // ornegi uzerinde dogrulanir.
        $ordered = new OrderedEnumerable([3, 1, 2]);

        $this->expectException(InvalidOperationException::class);
        $this->expectExceptionMessage('thenBy can only follow order/orderBy/thenBy');

        $ordered->thenBy(static fn(int $v): int => $v);
    }

    public function testThenByDescendingAfterIntermediateOperatorThrows(): void
    {
        $ordered = new OrderedEnumerable([3, 1, 2]);

        $this->expectException(InvalidOperationException::class);
        $this->expectExceptionMessage('thenByDescending can only follow order/orderBy/thenBy');

        $ordered->thenByDescending(static fn(int $v): int => $v);
    }

    /**
     * K1 pozitif: aradan operator YOKSA thenBy calisir (zincir saglam).
      * @requires extension intl
     */
    public function testThenByDirectAfterOrderWorks(): void
    {
        $result = self::ids(
            Enumerable::wrap(self::rows())
                ->orderBy(static fn(array $r): int => $r['a'])
                ->thenBy(static fn(array $r): int => $r['b'])
        );

        self::assertSame(['r1', 'r0', 'r2'], $result);
    }

    #endregion K1

    #region K2 — thenBy immutable, iki kol bagimsiz

    /**
     * K2 cekirdek: `thenBy` ayni nesneyi MUTASYONA UGRATMAZ; yeni nesne
     * doner. Ayni `orderBy` tabanindan kurulan IKI kol birbirinden
     * bagimsizdir — spec birikimi (eski mutasyon hatasi) olusmaz.
     *
     * Eski ayni-nesne-mutasyonunda:
     *   $kolB = $o->thenBy(b) → $o'yu [a,b] yapardi
     *   $kolC = $o->thenBy(c) → [a,b,c] birikir, c hic devreye girmezdi
     * Immutable dogru: her kol $o'nun kendi [a] spec'inden baslar.
      * @requires extension intl
     */
    public function testThenByIsImmutableAndBranchesAreIndependent(): void
    {
        $o = Enumerable::wrap(self::rows())
            ->orderBy(static fn(array $r): int => $r['a']);

        $kolB = $o->thenBy(static fn(array $r): int => $r['b']);
        $kolC = $o->thenBy(static fn(array $r): int => $r['c']);

        // Nesne kimlikleri: ne taban ne iki kol ayni nesne.
        self::assertNotSame($o, $kolB, 'thenBy yeni nesne donmeli (immutable).');
        self::assertNotSame($o, $kolC, 'thenBy yeni nesne donmeli (immutable).');
        self::assertNotSame($kolB, $kolC, 'her thenBy cagrisi bagimsiz nesne.');

        // Taban BOZULMADI: sadece a ile, stabil sira (r0,r1,r2).
        self::assertSame(['r0', 'r1', 'r2'], self::ids($o), 'taban spec bozulmadi.');

        // Kol B: a, sonra b → r1(b1),r0(b2),r2.
        self::assertSame(['r1', 'r0', 'r2'], self::ids($kolB));

        // Kol C: a, sonra c → r0(c1),r1(c2),r2.
        // MUTASYON OLSAYDI buraya [r1,r0,r2] cakardi (b birikintisi).
        self::assertSame(['r0', 'r1', 'r2'], self::ids($kolC), 'Kol C, Kol B den bagimsiz.');
    }

    /**
     * K2: zincirleme thenBy da immutable — her adim yeni nesne, onceki
     * adim doner ve bozulmaz.
      * @requires extension intl
     */
    public function testThenByChainEachStepIsNewObject(): void
    {
        $step1 = Enumerable::wrap(self::rows())
            ->orderBy(static fn(array $r): int => $r['a']);
        $step2 = $step1->thenBy(static fn(array $r): int => $r['b']);
        $step3 = $step2->thenBy(static fn(array $r): int => $r['c']);

        self::assertNotSame($step1, $step2);
        self::assertNotSame($step2, $step3);

        // step2 donup tekrar kullanilabilir (spec birikmedi).
        self::assertSame(['r1', 'r0', 'r2'], self::ids($step2));
        self::assertInstanceOf(OrderedEnumerableInterface::class, $step3);
    }

    #endregion K2

    #region sayim devri (order O(1) kisayolunu korur)

    /** @requires extension intl */
    public function testOrderPreservesCountShortCircuit(): void
    {
        $ordered = Enumerable::wrap([3, 1, 2])->orderBy(static fn(int $v): int => $v);

        self::assertSame(3, $ordered->count());

        $count = 0;
        self::assertTrue(
            $ordered->tryGetNonEnumeratedCount($count),
            'order sayim kisayolunu dusurmeli (kopyadan bilincli sapma).'
        );
        self::assertSame(3, $count);
    }

    /** @requires extension intl */
    public function testThenByPreservesCountShortCircuit(): void
    {
        $ordered = Enumerable::wrap([3, 1, 2])
            ->orderBy(static fn(int $v): int => $v)
            ->thenBy(static fn(int $v): int => -$v);

        $count = 0;
        self::assertTrue($ordered->tryGetNonEnumeratedCount($count));
        self::assertSame(3, $count);
    }

    #endregion sayim devri

    #region sonuc dogrulugu (K1/K2 davranis paritesi)

    /** @requires extension intl */
    public function testOrderByThenByDescendingResult(): void
    {
        $result = self::ids(
            Enumerable::wrap(self::rows())
                ->orderBy(static fn(array $r): int => $r['a'])
                ->thenByDescending(static fn(array $r): int => $r['b'])
        );

        // a=1 grubu b azalan → r0(b2),r1(b1); sonra r2.
        self::assertSame(['r0', 'r1', 'r2'], $result);
    }

    #endregion sonuc dogrulugu
}
