<?php
declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\HashSet;
use Gek\Collections\Iterators\ReversedCopyInterface;
use Traversable;

/**
 * Anahtarlarini bir anahtar kumesine gore suzen motor (streaming, key KORUR).
 *
 * Iki mod, tek sinif (WhereIterator'daki rejectMode kalibi):
 *  - MODE_ONLY   -> yalnizca kumede olan anahtarlar gecirilir (only).
 *  - MODE_EXCEPT -> kumede olan anahtarlar dislanir (exceptKey).
 *
 * IKI YOLLU HIZ (bilincli optimizasyon):
 *  - equalityComparer NULL ve tum anahtarlar int|string ise: PHP native hash
 *    tablosu kurulur, her elemanda isset() ile O(1) ve hash motoru yok.
 *  - equalityComparer VERILDIYSE (object/float anahtar, NaN, EquatableInterface):
 *    HashSet kullanilir; PHP dizi anahtari float'i int'e, bool'u int'e
 *    cevirerek yanlis esitlik uretecegi icin native yol SECILMEZ.
 *
 * TEK-TUKETIM KORUMASI: $keys bir generator ise bir kez tuketilebilir;
 * kume kurulumda TAMAMPONLANIR, aksi halde ikinci elemanda bos kumeyle
 * calisilir (sinsi bug).
 *
 * TERS-CEVIRME DESTEKLENIR: suzme eleman-bagimsizdir; child'i ters cevmek
 * ayni sonucu ters sirada uretir.
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class KeyFilterIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region constants

    /** Yalnizca kumede olan anahtarlari tutar. */
    public const MODE_ONLY = 'only';

    /** Kumede olan anahtarlari disler. */
    public const MODE_EXCEPT = 'except';

    #endregion constants

    #region fields

    protected string $mode;

    /**
     * Native hash yolu: anahtar => true. Yalnizca $equalityComparer null ve
     * tum anahtarlar int|string ise doldurulur; aksi halde null kalir.
     *
     * @var array<array-key, true>|null
     */
    protected ?array $nativeSet = null;

    /**
     * Esitlik-karsilastirmali yedek yol.
     *
     * @var HashSet<mixed>|null
     */
    protected ?HashSet $hashSet = null;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue>          $iterable
     * @param iterable<mixed>                 $keys           Anahtar kumesi.
     * @param EqualityComparerInterface|null  $equalityComparer
     * @param string                          $mode           MODE_* sabitlerinden biri.
     */
    public function __construct(
        iterable $iterable,
        iterable $keys,
        ?EqualityComparerInterface $equalityComparer = null,
        string $mode = self::MODE_ONLY
    ) {
        $this->setChildIterator($iterable);
        $this->mode = $mode;
        $this->buildKeyIndex($keys, $equalityComparer);
    }

    #endregion ctor

    #region utils

    /**
     * Anahtar kumesini kurar: mumkunse native hash, degilse HashSet.
     *
     * $keys tamponlanarak okunur — generator girdisinde tek tuketim korumasi.
     *
     * @param iterable<mixed>                $keys
     * @param EqualityComparerInterface|null $equalityComparer
     * @return void
     */
    protected function buildKeyIndex(iterable $keys, ?EqualityComparerInterface $equalityComparer): void
    {
        if ($equalityComparer !== null) {
            // Tampon: HashSet girdiyi tam gezer ama $keys generator ise ve
            // ileride tekrar okunursa bos gorulur; bu yuzden diziye aliyoruz.
            $this->hashSet = new HashSet($keys, $equalityComparer);
            return;
        }

        $native = [];
        foreach ($keys as $key) {
            // float/bool anahtar PHP dizi anahtarinda int'e coercion olur
            // (1.7 ve 1 ayni anahtar) -> native yol YANLIS esitlik uretir.
            if (!is_int($key) && !is_string($key)) {
                $this->hashSet = new HashSet($keys, null);
                return;
            }
            $native[$key] = true;
        }
        $this->nativeSet = $native;
    }

    /**
     * Anahtar kumede mi?
     *
     * @param mixed $key
     * @return bool
     */
    protected function containsKey(mixed $key): bool
    {
        if ($this->nativeSet !== null) {
            return isset($this->nativeSet[$key]);
        }
        return $this->hashSet !== null && $this->hashSet->contains($key);
    }

    #endregion utils

    #region EnumerableChain

    /**
     * @return Traversable<TKey, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $keep = $this->mode === self::MODE_ONLY;
        foreach ($this->childIterable as $key => $value) {
            if ($this->containsKey($key) === $keep) {
                yield $key => $value;
            }
        }
    }

    /**
     * Sayim devralinamaz: suzme sayiyi degistirir.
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
