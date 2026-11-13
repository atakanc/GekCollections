<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\HashSet;
use Traversable;

/**
 * KUME BIRLESIMI (union): iki akisin bileskesi, SONUC BENZERSIZ.
 *
 * KALIP (.NET System.Linq.UnionIterator ile ayni ilke): tek HashSet,
 * `addSet()` ile "ilk goren kazanir". Birinci akis ONCELIKLIDIR — ayni
 * deger iki akista da varsa birincinin konumu ve ANAHTARI kazanir.
 *
 * BENZERSIZLIK: `addSet()` tek cagrida hem "daha once goruldu mu?" kontrolu
 * hem kayit isini gorur; ayri bir yayin-seti gerekmez.
 *
 * YON-BAGIMLIDIR: `reversed()` override EDILMEZ (varsayilan null). Ters
 * akista hangi akisin/anahtarin "ilk goren" olacagi degistigi icin sonuc
 * FARKLILASIR; child'i ters cevmek ayni sonucu vermez.
 *
 * DURUM TASIMAZ: HashSet getIterator() GOVDESINDE kurulur. Motor ornegi
 * birden fazla kez okunabilir; her gezinti kendi kumesini sifirdan kurar.
 * (Eski OuterIterator hali HashSet'i ctor'da kurup her rewind'da clear()
 * ediyordu — bu, iki gezintinin ic ice yapilmasini da engelliyordu.)
 *
 * TEK-TUKETIM KAYNAKLARI: ikinci akis generator ise ilk gezintide tuketilir
 * ve ikinci gezinti bos kalir. Bu, akisin kendi siniridir; motor ikinci
 * akisi tamponlamaz (tamponlama, buyuk ikinci akista bellek patlamasi
 * riskidir). Sayilabilir/tekrar gezilebilir kaynaklar her gezintide tazedir.
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class UnionIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var iterable<TKey, TValue> */
    protected iterable $second;

    protected ?EqualityComparerInterface $equalityComparer;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue> $first  Birinci (oncelikli) akis.
     * @param iterable<TKey, TValue> $second Ikinci akis.
     * @param EqualityComparerInterface|null $equalityComparer
     *        callable KABUL ETMEZ: karsilastirma yaninda hash uretimi de
     *        gerekir (HashSet), bu yuzden yalnız EqualityComparerInterface.
     */
    public function __construct(
        iterable $first,
        iterable $second,
        ?EqualityComparerInterface $equalityComparer = null
    ) {
        $this->setChildIterator($first);
        $this->second = $second;
        $this->equalityComparer = $equalityComparer;
    }

    #endregion ctor

    #region chain

    /**
     * Sayim KISAYOLU YOKTUR: birlesimin boyutu iki akisin kesisimine bagli;
     * bunu bilmek icin en az bir akisi tam gezmek gerekir. Varsayilan null
     * (tuketici tam sayar) dogru cevaptir.
     *
     * @return null daima null
     */
    #[\Override]
    public function findCount(): ?int
    {
        return null;
    }

    #endregion chain

    #region iteration

    /**
     * @return Traversable<TKey, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $seen = new HashSet(null, $this->equalityComparer);

        // Birinci akis once: ayni degerin ikinci akistaki hali elenir,
        // boylece birincinin ANAHTARI korunur.
        foreach ($this->childIterable as $k => $v) {
            if ($seen->addSet($v)) {
                yield $k => $v;
            }
        }

        foreach ($this->second as $k => $v) {
            if ($seen->addSet($v)) {
                yield $k => $v;
            }
        }
    }

    #endregion iteration
}
