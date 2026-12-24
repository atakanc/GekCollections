<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\TypeExpressionParser;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Traversable;

/**
 * Yalnizca verilen tipe uyan ogeleri gecirir (key korunur).
 *
 * migration (copy pattern, adapted to the factory model). The recursive-
 * descent parser embedded in the old OuterIterator-based version moved to
 * TypeExpressionParser — the cast (strict mode) uses the same grammar;
 * single source.
 *
 * Filtre turu runtime'da belirlenir: ya type-expression string (orn.
 * "int|float", "?int", "Countable&object") ya da bool donduren callable.
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<TKey, mixed>
 */
class OfTypeIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var \Closure(mixed): bool */
    protected \Closure $checkFn;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue> $source
     * @param string|callable(mixed): bool $typeName
     * @throws InvalidArgumentException string ifade bos ya da gecersizse
     */
    public function __construct(iterable $source, string|callable $typeName)
    {
        $this->setChildIterator($source);
        $this->checkFn = is_callable($typeName)
            ? $typeName(...)
            : TypeExpressionParser::compile($typeName);
    }

    #endregion ctor

    #region iteration

    /**
     * @return Traversable<TKey, mixed>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $fn = $this->checkFn;
        foreach ($this->childIterable as $k => $v) {
            if ($fn($v)) {
                yield $k => $v;
            }
        }
    }

    #endregion iteration

    #region chain

    /**
     * Ters akis: child'in tersini alan bir KOPYA dondurur; mevcut nesne
     * DEGISTIRMEZ. Motor yon-bagimsiz oldugu icin (her girdi bagimsiz islenir,
     * eleme siraya bagli degil) child'i ters cevmek ayni sonucu ters sirada
     * verir. Kopya deseni, ayna motoru paylasan diger zincirlerin
     * bozulmasini onler.
     */
    #[\Override]
    public function reversed(): ?iterable
    {
        return $this->reversedViaClone();
    }

    #endregion chain
}
