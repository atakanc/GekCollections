<?php
declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Traversable;

/**
 * Her ogeyi hem yeni anahtar hem yeni deger ureterek esleyen motor
 * (streaming, key + value URETIR).
 *
 * F.27-G6b goc (kopya kalibi, fabrika modeline uyarlandi).
 *
 * FN IMZASI: ($value, $key) -> array{0: TKey, 1: TNew} | null
 *
 * NULL ATLAMA: fn null dondurursa oge akisa GIRMEZ (Laravel semantigi).
 * Bu eleme davranisi yuzunden findCount devralinamaz (null doner).
 *
 * TERS-CEVIRME DESTEKLENIR: her girdi bagimsiz islenir; null-atlama
 * siraya bagli degildir, dolayisiyla child'i ters cevmek ayni sonucu
 * ters sirada uretir.
 *
 * @template TKey
 * @template TValue
 * @template TNew
 *
 * @implements EnumerableChainInterface<TKey, TNew>
 */
class MapWithKeysIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /**
     * @var callable(TValue, mixed): (array{0: TKey, 1: TNew}|null)
     */
    protected $mapFn;

    #endregion fields

    #region ctor

    /**
     * @param iterable<mixed, TValue>                            $iterable
     * @param callable(TValue, mixed): (array{0: TKey, 1: TNew}|null) $mapFn
     */
    public function __construct(iterable $iterable, callable $mapFn)
    {
        $this->setChildIterator($iterable);
        $this->mapFn = $mapFn;
    }

    #endregion ctor

    #region EnumerableChain

    /**
     * @return Traversable<TKey, TNew>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $fn = $this->mapFn;
        foreach ($this->childIterable as $key => $value) {
            $pair = $fn($value, $key);
            if ($pair === null) {
                continue;
            }
            if (!is_array($pair) || !array_key_exists(0, $pair) || !array_key_exists(1, $pair)) {
                throw new InvalidArgumentException(
                    'mapWithKeys callback must return a [key, value] pair or null.'
                );
            }
            yield $pair[0] => $pair[1];
        }
    }

    /**
     * Sayim devralinamaz: fn null dondurerek eleme yapabilir.
     *
     * @return int|null daima null
     */
    #[\Override]
    public function findCount(): ?int
    {
        return null;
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
