<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Bir yarginin kosul saglayan ogelerini gecirir (where motoru).
 *
 * $rejectMode = true iken kosulun TERSINI uygular (reject yuzeyi ayni
 * motoru kullanir; iki ayri sinif yerine tek motor + mod bayragi).
 *
 * SOZLESME (DECISIONS 2.28): yargini YALNIZCA ($value, $key) alir; ESKI
 * motorun 3. arguman olarak gecirdigi parent/akis kaldirilmistir.
 *
 * findCount varsayilan null: eleme sayiyi kaybeder (COUNT_NONE karsiligi).
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
class WhereIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    protected bool $rejectMode;

    /** @var callable */
    protected $filterFn;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, mixed> $iterable   Kaynak akis.
     * @param callable                   $filterFn   ($value, $key) -> bool.
     * @param bool                       $rejectMode true ise kosulun tersi.
     */
    public function __construct(iterable $iterable, callable $filterFn, bool $rejectMode = false)
    {
        $this->setChildIterator($iterable);
        $this->filterFn = $filterFn;
        $this->rejectMode = $rejectMode;
    }

    #endregion ctor

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        $fn = $this->filterFn;
        if ($this->rejectMode) {
            foreach ($this->childIterable as $k => $v) {
                if (!$fn($v, $k)) {
                    yield $k => $v;
                }
            }
        } else {
            foreach ($this->childIterable as $k => $v) {
                if ($fn($v, $k)) {
                    yield $k => $v;
                }
            }
        }
    }

    #endregion IteratorAggregate

    #region chain

    /**
     * Ters akis: child'in tersini alan bir KOPYA dondurur; mevcut nesne
     * DEGISTIRMEZ. Motor yon-bagimsiz oldugu icin (her girdi bagimsiz
     * islenir, eleme siraya bagli degil) child'i ters cevmek ayni sonucu
     * ters sirada verir. Kopya deseni, ayna motoru paylasan diger
     * zincirlerin bozulmasini onler.
     */
    #[\Override]
    public function reversed(): ?iterable
    {
        return $this->reversedViaClone();
    }

    #endregion chain
}
