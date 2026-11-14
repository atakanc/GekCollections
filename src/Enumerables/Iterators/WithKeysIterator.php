<?php
declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Anahtarlari keyFn ile yeniden ureten motor (streaming, key URETIR).
 *
 * F.27-G6b goc (kopya kalibi, fabrika modeline uyarlandi).
 *
 * KEY FN IMZASI: ($value, $index) — yani SIRALAMA INDEKSI, eski anahtar
 * degil. Eski anahtar motor tarafindan bilincli olarak okunmaz; foreach
 * deger-temellidir. Bu, `withKeys`'in "bastan sona sayarak anahtar ver"
 * semantiginin zorunlu sonucudur (EnumerableInterface sozlesmesi).
 *
 * TERS-CEVIRME KISAYOLU DESTEKLENMEZ: keyFn index urettigi icin child'i
 * ters cevmek anahtarlari da tersine cevirir ve SONUC DEGISIR. Kisa yol
 * kurali (kisa yol, normal yolun urettigi sonucu uretmek zorundadir) geregi
 * reversed() override EDILMEZ; trait varsayilani null doner ve tuketici
 * tamponlayarak cevirir (dogru ama yavas yol).
 *
 * ANAHTAR TIPI: keyFn'in urettigi anahtar `yield` anahtari olur. `foreach`
 * ve `current()/key()` uzerinde her tip tasinabilir; ancak anahtari PHP
 * dizisine cevirilen terminal'lerde (toArray, toDictionary) int|string
 * disindaki anahtarlar TypeError uretir.
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<TKey, TValue>
 */
class WithKeysIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /**
     * @var callable(TValue, int): TKey
     */
    protected $keyFn;

    #endregion fields

    #region ctor

    /**
     * @param iterable<mixed, TValue>     $iterable
     * @param callable(TValue, int): TKey $keyFn ($value, $index) -> yeni anahtar
     */
    public function __construct(iterable $iterable, callable $keyFn)
    {
        $this->setChildIterator($iterable);
        $this->keyFn = $keyFn;
    }

    #endregion ctor

    #region EnumerableChain

    /**
     * @return Traversable<TKey, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $fn = $this->keyFn;
        $index = 0;
        foreach ($this->childIterable as $value) {
            yield $fn($value, $index) => $value;
            $index++;
        }
    }

    /**
     * Sayi korunur: her girdi birebir bir cikariya karsilik gelir.
     *
     * @return int|null
     */
    #[\Override]
    public function findCount(): ?int
    {
        return $this->inheritCount();
    }

    #endregion EnumerableChain
}
