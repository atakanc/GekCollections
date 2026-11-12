<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Kosul true olana kadar oge atlayan, gectikten sonra kalanin TAMAMINI
 * veren tembel sarici (Enumerable::skipWhile motoru).
 *
 * F.27-G2 + KRITIK HATA DUZELTMESI (DECISIONS 2.28 madde 1):
 * Eski `valid()` govdesi predicate'i soyle cagirmisti:
 *   $whereFn($this->iterator->key(), $this->iterator->valid(), $this->iterator)
 * Yani predicate'e elemanin DEGERI hic gitmiyordu; birinci parametre anahtar,
 * ikinci `valid()`'in bool'u idi. skipWhile bu haliyle dogru calisamadi ve
 * ESKI test kilidi (EnumerableFilteringTest::testTakeWhileSkipWhile) bu
 * BOZUK davranisi ([1,2,3,1] -> [1]) yanlislikla yesile kilitledi. Yeni
 * sozlesme `($value, $key)` iki parametredir; kilit bu fazda tersine
 * cevrildi (dogru sonuc [3,1]) + pozitif kontrol eklendi.
 *
 * Ikinci eski sorun: `valid()` icinde `next()` cagrilip ilerleme yapiliyordu;
 * `valid()` yan-etkisiz olmali. Generator modeli bunu yapisal olarak imkansiz
 * kilar.
 *
 * KISAYOLLAR:
 *  - findCount: override YOK (null). Atlanacak oge sayisi kosula bagli.
 *  - reversed : override YOK (null). Motor YON-BAGIMLIDIR.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class SkipWhileIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var (callable(mixed, mixed): bool) */
    private readonly mixed $predicate;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, mixed>     $iterator
     * @param (callable(mixed, mixed): bool) $predicate
     */
    public function __construct(iterable $iterator, callable $predicate)
    {
        $this->setChildIterator($iterator);
        $this->predicate = $predicate;
    }

    #endregion ctor

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        $fn = $this->predicate;
        $skipping = true;

        foreach ($this->childIterable as $k => $v) {
            if ($skipping) {
                if ($fn($v, $k)) {
                    continue;
                }
                $skipping = false;
            }
            yield $k => $v;
        }
    }

    #endregion IteratorAggregate
}
