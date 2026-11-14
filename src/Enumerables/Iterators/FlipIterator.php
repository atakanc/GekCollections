<?php
declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Anahtar ve degeri yer degistiren motor (streaming, key URETIR).
 *
 * F.27-G6b goc (kopya kalibi, fabrika modeline uyarlandi).
 *
 * CAKISMA POLITIKASI YOKTUR (bilincli): ayni degerden birden cok varsa akis
 * cakisan anahtarlari OLDUGU GIBI tasir; `foreach` hepsini gorur. Tekillik
 * terminalde cozulur — toArray(preserveKeys: true) / toDictionary kendi
 * KeyConflict politikasini uygular.
 *
 * ANAHTAR TIPI: eski deger yeni anahtar olur. `foreach` ve `current()/key()`
 * uzerinde her tip tasinabilir; ancak anahtari PHP dizisine cevirilen
 * terminal'lerde int|string disindaki anahtar TypeError uretir.
 *
 * TERS-CEVIRME DESTEKLENIR: her girdi bagimsiz cevrilir, eleme yapilmaz.
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<mixed, TKey>
 */
class FlipIterator implements EnumerableChainInterface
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
     * @return Traversable<mixed, TKey>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        foreach ($this->childIterable as $key => $value) {
            yield $value => $key;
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
