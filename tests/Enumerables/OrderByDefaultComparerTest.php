<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\CallableComparer;
use Gek\Collections\Comparer;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * bug 1 kalibi: kapinin yetenek bazli kontrolu (BUG 1) kilidi — `orderBy` / `orderByDescending`
 * metotlarinin ikinci parametresi (`$comparer`) varsayilanli olmali.
 *
 * Bug'in koku davranista DEGIL imzadaydi: govdedeki
 * `$comparer ??= $this->_comparer;` zaten null bekliyordu, ancak parametre
 * `= null` varsayilani OLMADAN bildirilmisti. Sonuc: en temel kullanim
 * (`$e->orderBy(fn($x) => $x)`) `ArgumentCountError` firlatiyordu.
 *
 * Kardes metotlarin dordunde (`order`, `orderDescending`, `orderByKey`,
 * `orderByKeyDescending`) ve `max`/`min`'de varsayilan VARDI; yalniz
 * `orderBy` ailesi eksikti.
 *
 * Duzeltme IKI noktada birden yapilmali (hata defteri madde 13: arayuz ve
 * somut ayni imzayi tasimali) — bu yuzden hem arayuz hem somut sinif
 * reflection ile kilitlenir.
 */
final class OrderByDefaultComparerTest extends TestCase
{
    #region imza kilitleri (asıl bug'un oldugu yer)

    /**
     * @dataProvider defaultComparerSignatureProvider
     */
    public function testInterfaceSignatureExposesDefaultComparer(string $method): void
    {
        $this->assertParameterHasNullDefault(EnumerableInterface::class, $method);
    }

    /**
     * @dataProvider defaultComparerSignatureProvider
     */
    public function testConcreteSignatureExposesDefaultComparer(string $method): void
    {
        $this->assertParameterHasNullDefault(Enumerable::class, $method);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function defaultComparerSignatureProvider(): array
    {
        return [
            'orderBy' => ['orderBy'],
            'orderByDescending' => ['orderByDescending'],
        ];
    }

    private function assertParameterHasNullDefault(string $class, string $method): void
    {
        $parameter = (new ReflectionMethod($class, $method))->getParameters()[1];

        self::assertSame('comparer', $parameter->getName());
        self::assertTrue(
            $parameter->isDefaultValueAvailable(),
            "{$class}::{$method}() ikinci parametresi varsayilanli olmali (bug 1 regresyonu)."
        );
        self::assertNull($parameter->getDefaultValue());
    }

    #endregion imza kilitleri

    #region davranis: tek argumanla cagrilabilirlik

    /** @requires extension intl */
    public function testOrderByAcceptsSingleArgument(): void
    {
        $result = Enumerable::wrap(['c', 'a', 'b'])
            ->orderBy(static fn (string $v): string => $v)
            ->toArray();

        self::assertSame(['a', 'b', 'c'], $result);
    }

    /** @requires extension intl */
    public function testOrderByDescendingAcceptsSingleArgument(): void
    {
        $result = Enumerable::wrap(['a', 'c', 'b'])
            ->orderByDescending(static fn (string $v): string => $v)
            ->toArray();

        self::assertSame(['c', 'b', 'a'], $result);
    }

    /** @requires extension intl */
    public function testOrderBySingleArgumentProducesOrderedEnumerable(): void
    {
        // thenBy zinciri ancak OrderedEnumerableInterface ile kurulabilir;
        // varsayilan comparer yolu da ayni sozlesmeyi vermeli.
        $ordered = Enumerable::wrap([3, 1, 2])
            ->orderBy(static fn (int $v): int => $v);

        self::assertInstanceOf(OrderedEnumerableInterface::class, $ordered);
        self::assertSame(
            [1, 2, 3],
            $ordered->thenBy(static fn (int $v): int => -$v)->toArray()
        );
    }

    #endregion davranis: tek argumanla cagrilabilirlik

    #region varsayilanin cozumu (per-call CMP — Enumerable stateless karari STATELESS)

    /**
     * per-call CMP'nin orderBy'ya aktarildigi olcumu, varsayilanin string'lerde
     * ne yaptigindan BAGIMSIZ olmali (`Comparer::Default()` culture-aware
     * davranabiliyor). Bu yuzden karsit kanit yontemi kullaniliyor: per-call'a
     * tam TERS yonlu comparer veriliyor; iki cikisin ayrismasi, yonun
     * per-call'dan geldigini kanitlar (ctor karsilastirici TASIMAZ).
      * @requires extension intl
     */
    public function testOrderByUsesPerCallComparerDirection(): void
    {
        $source = [3, 1, 2];
        $selector = static fn (int $v): int => $v;

        self::assertSame(
            [1, 2, 3],
            Enumerable::wrap($source)->orderBy($selector, self::ascending())->toArray()
        );
        self::assertSame(
            [3, 2, 1],
            Enumerable::wrap($source)->orderBy($selector, self::descending())->toArray()
        );
    }

    /** @requires extension intl */
    public function testOrderByDescendingUsesPerCallComparerDirection(): void
    {
        $source = [3, 1, 2];
        $selector = static fn (int $v): int => $v;

        self::assertSame(
            [3, 2, 1],
            Enumerable::wrap($source)->orderByDescending($selector, self::ascending())->toArray()
        );
        self::assertSame(
            [1, 2, 3],
            Enumerable::wrap($source)->orderByDescending($selector, self::descending())->toArray()
        );
    }

    /** @requires extension intl */
    public function testOrderByWithoutAnyComparerFallsBackToDefaultComparer(): void
    {
        // ctor karsilastirici TASIMAZ -> kullanim aninda Comparer::Default().
        self::assertSame(
            [1, 2, 3],
            Enumerable::wrap([3, 1, 2])
                ->orderBy(static fn (int $v): int => $v)
                ->toArray()
        );
    }

    /** @requires extension intl */
    public function testPerCallComparerOverridesDefault(): void
    {
        // Madde 2.3: tek yol per-call. Varsayilan ascending iken per-call ezer.
        $perCall = Comparer::createFromCallable(
            static fn (int $a, int $b): int => $b <=> $a
        );

        self::assertSame(
            [3, 2, 1],
            Enumerable::wrap([1, 2, 3])
                ->orderBy(static fn (int $v): int => $v, $perCall)
                ->toArray()
        );
    }

    #endregion varsayilanin cozumu

    #region helpers

    private static function ascending(): CallableComparer
    {
        return Comparer::createFromCallable(static fn (int $a, int $b): int => $a <=> $b);
    }

    private static function descending(): CallableComparer
    {
        return Comparer::createFromCallable(static fn (int $a, int $b): int => $b <=> $a);
    }

    #endregion helpers
}