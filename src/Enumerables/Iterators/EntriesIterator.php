<?php
declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Her ogeyi [key, value] tuple'ina cevirip sequential anahtarla akan motor.
 *
 * F.27-G6b goc (kopya kalibi, fabrika modeline uyarlandi).
 *
 * entries() ve normalizeKeys(preserveOldKeys: true) motoru. Anahtarlar
 * 0,1,2,... olur; eski anahtar degerin icine tasinir.
 *
 * G6a Entry sozlesmesiyle hizali: tuple `[$key, $value]` DIZISIDIR
 * (KeyValuePair DEGIL). Eski NormalizeKeysIterator'in KeyValuePair uretimi
 * KALKTI (madde 2.28 m2, K1 ile tutarli).
 *
 * TERS-CEVIRME DESTEKLENIR: her girdi bagimsiz cevrilir, eleme yapilmaz;
 * child'i ters cevmek ayni sonucu (ters sirada tuple'lar) uretir.
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<int, array{0: TKey, 1: TValue}>
 */
class EntriesIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region ctor

    /**
     * @param iterable<TKey, TValue> $iterable
     */
    public function __construct(iterable $iterable)
    {
        $this->setChildIterator($iterable);
    }

    #endregion ctor

    #region EnumerableChain

    /**
     * @return Traversable<int, array{0: TKey, 1: TValue}>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        foreach ($this->childIterable as $key => $value) {
            yield [$key, $value];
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
