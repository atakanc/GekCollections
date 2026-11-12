<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Bir yarginin her ogesini yeni bir degere donusturur (select motoru).
 *
 * SOZLESME (DECISIONS 2.28): yargini YALNIZCA ($value, $key) alir; ESKI
 * motorun 3. arguman olarak gecirdigi parent/akis ve 2. secici olarak
 * keySelectorFn kaldirilmistir (kullanim olcumu: 0). Anahtarlar aynen
 * korunur.
 *
 * findCount: sayi korunur (her ogeden birebir bir ogre) -> child'dan
 * devralinir (COUNT_INHERIT karsiligi).
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
class SelectIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region field

    /** @var callable */
    protected $selectFn;

    #endregion field

    #region ctor

    /**
     * @param iterable<array-key, mixed> $iterator Kaynak akis.
     * @param callable                   $selectFn ($value, $key) -> mixed.
     */
    public function __construct(iterable $iterator, callable $selectFn)
    {
        $this->setChildIterator($iterator);
        $this->selectFn = $selectFn;
    }

    #endregion ctor

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        $selectFn = $this->selectFn;
        $child = $this->childIterable;
        if ($child === null) {
            return;
        }
        foreach ($child as $k => $v) {
            yield $k => $selectFn($v, $k);
        }
    }

    #endregion IteratorAggregate

    #region chain

    /**
     * Sayi kaybetmeyen motor: child'in sayimini devralir.
     */
    #[\Override]
    public function findCount(): ?int
    {
        return $this->inheritCount();
    }

    /**
     * Ters akis: child'in tersini alan bir KOPYA dondurur; mevcut nesne
     * DEGISTIRMEZ. Motor yon-bagimsiz oldugu icin (her girdi bagimsiz
     * islenir) child'i ters cevmek ayni sonucu ters sirada verir. Kopya
     * deseni, ayna motoru paylasan diger zincirlerin bozulmasini onler.
     */
    #[\Override]
    public function reversed(): ?iterable
    {
        return $this->reversedViaClone();
    }

    #endregion chain
}
