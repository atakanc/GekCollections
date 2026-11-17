<?php

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\CollectionType;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\HashSet;
use PHPUnit\Framework\TestCase;

/**
 * Enumerable::count() rewind eksiği ve hash terminali argüman aktarımının
 * (toHashSet → F.25-B'den sonra toCollection(CollectionType::HashSet))
 * regresyon testleri.
 */
class EnumerableRegressionTest extends TestCase
{
    /**
     * count() her zaman tazeliği korur. Tarihsel hata: DictionaryIterator bir
     * generator sardığı için tüketildikten sonra rewind edilmezse 0 dönerdi.
     * F.22 E-1 (Faz C) sonrası sayım kanalı asEnumerable() → countFn (O(1));
     * davranış kilidi duruyor (F.21-5 dersi: davranış kilidi silinmez).
     */
    public function testCountRewindsUnderlyingIterator(): void
    {
        $d = new Dictionary();
        $d->addKeyValue('a', 1);
        $d->addKeyValue('b', 2);
        $d->addKeyValue('c', 3);

        $enumerable = $d->asEnumerable();

        $this->assertSame(3, $enumerable->count());
        $this->assertSame(3, $enumerable->count(), 'aynı Enumerable üzerinde ikinci count() de 3 dönmeli');
    }

    public function testCountCallableAndPlainCountAgree(): void
    {
        $e = Enumerable::wrap([1, 2, 3, 4, 5]);

        $this->assertSame(5, $e->count());
        $this->assertSame(2, $e->count(fn($v) => $v % 2 === 0));
        $this->assertSame(5, $e->count(), 'callable sayımdan sonra düz count bozulmamalı');
        $this->assertSame(3, $e->count(fn($v) => $v % 2 === 1));
    }

    /**
     * Countable hızlı yolu hâlâ çalışmalı (rewind eklenirken bozulmamalı).
     */
    public function testCountUsesCountableFastPath(): void
    {
        $e = Enumerable::wrap([1, 2, 3]);

        $this->assertSame(3, $e->count());

        $empty = Enumerable::empty();
        $this->assertSame(0, $empty->count());
    }

    /**
     * Tarihce: toHashSet(), comparer'ı HashSet::__construct'un 3. parametresi
     * yerine 2. parametresine (int $capacity) gönderiyordu -> TypeError.
     * F.25-K1 (madde 2.26): capacity kalktı. F.25-B (madde 2.17 revizyon):
     * toHashSet kalktı; kilit aynı savı artık toCollection(CollectionType::
     * HashSet) üzerinden yaşatır (equalityComparer ctor'a doğru parametreden
     * ulaşır, sessiz veri kaybı yok).
     */
    public function testHashSetTerminalDeduplicates(): void
    {
        $set = Enumerable::wrap([1, 2, 2, 3, 1])->toCollection(CollectionType::HashSet);

        $this->assertInstanceOf(HashSet::class, $set);
        $this->assertSame(3, $set->count());
        $this->assertTrue($set->contains(2));
        $this->assertFalse($set->contains(4));
    }

    public function testHashSetTerminalWithStrings(): void
    {
        $set = Enumerable::wrap(['a', 'b', 'a', 'c'])->toCollection(CollectionType::HashSet);

        $this->assertSame(3, $set->count());
        $this->assertEqualsCanonicalizing(['a', 'b', 'c'], $set->asEnumerable()->toArray());
    }

    public function testHashSetTerminalAcceptsCustomEqualityComparer(): void
    {
        $comparer = new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return strtolower((string)$x) === strtolower((string)$y);
            }

            public function getHashCodeObject(mixed $obj): int
            {
                return crc32(strtolower((string)$obj));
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

        $set = Enumerable::wrap(['a', 'A', 'b', 'B', 'b'])
            ->toCollection(CollectionType::HashSet, ['equalityComparer' => $comparer]);

        $this->assertSame(2, $set->count(), 'case-insensitive comparer ile a/A ve b/B tek sayılmalı');
    }

    public function testHashSetTerminalOnEmptyEnumerable(): void
    {
        $set = Enumerable::empty()->toCollection(CollectionType::HashSet);

        $this->assertSame(0, $set->count());
    }
}
