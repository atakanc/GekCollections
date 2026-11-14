<?php
declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Akisi ya yalnizca degerlere ya da yalnizca anahtarlara indirgeyen motor.
 *
 * F.27-G6b goc (kopya kalibi, fabrika modeline uyarlandi).
 *
 * Iki mod, tek sinif (WhereIterator'daki rejectMode kalibinin karsiligi):
 *  - onlyKeys = false -> values(): degerler akar, anahtarlar DUSER.
 *  - onlyKeys = true  -> keys()  : eski anahtarlar DEGER olarak akar.
 *
 * Her iki modda da cikis anahtari sequential int'tir (yield anahtarsizdir,
 * PHP 0,1,2,... atar). Bu yuzden `keys()` modunda eski anahtar object bile
 * olsa tasinabilir — o artik deger konumundadir, anahtar degil.
 *
 * TERS-CEVIRME DESTEKLENIR: eleme yapilmaz, her girdi birebir bire cikar;
 * child'i ters cevmek ayni sonucu ters sirada uretir.
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<int, mixed>
 */
class OnlyValuesOrKeysIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** true -> anahtarlar akar (keys); false -> degerler akar (values). */
    protected bool $onlyKeys;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue> $iterable
     * @param bool                   $onlyKeys
     */
    public function __construct(iterable $iterable, bool $onlyKeys = false)
    {
        $this->setChildIterator($iterable);
        $this->onlyKeys = $onlyKeys;
    }

    #endregion ctor

    #region EnumerableChain

    /**
     * @return Traversable<int, mixed>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        if ($this->onlyKeys) {
            foreach ($this->childIterable as $key => $value) {
                yield $key;
            }
            return;
        }
        foreach ($this->childIterable as $value) {
            yield $value;
        }
    }

    /**
     * @return int|null
     */
    #[\Override]
    public function findCount(): ?int
    {
        return $this->inheritCount();
    }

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

    #endregion EnumerableChain
}
