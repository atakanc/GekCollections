<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Closure;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Her eleman icin yan etki calistiran, akisa DOKUNMAYAN dekorator
 * (Enumerable::peek motoru, F.27-G2b).
 *
 * AKISA DOKUNMAZ: deger ve anahtar ic akistan aynen gecer; yalnizca her
 * adimda action yan etkisi calisir. Zinciri bozmaz (non-terminal).
 *
 * TEMBEL: yan etki yalnizca tuketim sirasinda calisir. peek() cagrisi
 * tek basina HICBIR sey yapmaz - action akis tuketilene kadar hic calismaz.
 * Bu, LINQ'nun deferred execution sozlesmesidir.
 *
 * YON-BAGIMLIDIR, reversed override YOKTUR (varsayilan null): yan etki
 * SIRASI akisin yonune baglidir. Child'i ters cevmek action'i ters sirada
 * calistirirdi, yani farkli bir program. Cagiran bilincli olarak
 * ->reverse()->peek(...) yazabilir; o zaman ters sirada calismasi
 * isteniyor demektir.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class PeekIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region ctor

    /**
     * @param iterable<array-key, mixed>     $iterator Sarilan akis.
     * @param Closure(mixed, mixed): mixed   $action   ($value, $key) alir; donusu yok sayilir.
     */
    public function __construct(iterable $iterator, private readonly Closure $action)
    {
        $this->setChildIterator($iterator);
    }

    #endregion ctor

    #region chain

    /**
     * Sayim kisa yolu: yan etki sayiyi degistirmez, child'i devralir.
     */
    #[\Override]
    public function findCount(): ?int
    {
        return $this->inheritCount();
    }

    #endregion chain

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        foreach ($this->childIterable as $k => $v) {
            // Yan etki; donus degeri yok sayilir.
            ($this->action)($v, $k);

            yield $k => $v;
        }
    }

    #endregion IteratorAggregate
}
