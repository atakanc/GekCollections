<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Ic ice akislari $depth seviyeye kadar duzlestirir; anahtarlar DUSER.
 *
 * F.27-G6c-2c yeni yuzeyi (DECISIONS 2.28 K5). selector ALMAZ: duzlestirilecek
 * sey elemanlarin KENDISIDIR. Bu yuzden selectMany'den ayrilir — selectMany bir
 * selector ile TEK seviye acar, flatten ise selector olmaksizin $depth seviye
 * acar (farkli imza, farkli is; kanitsiz cift yuzey degil).
 *
 * DERINLIK SOZLESMESI: kaynak seviye 0'dir; yalnizca ONUN ELEMANLARI acilir.
 * depth=1 tek seviye, depth=2 iki seviye, PHP_INT_MAX (varsayilan) tum
 * seviyeler. depth <= 0 ise hicbir sey acilmaz, akis aynen gecer. Acilacak
 * seviye kalmayince iterable eleman YAPRAK olarak oldugu gibi gecirilir.
 *
 * YAPRAK TANIMI: is_iterable() false olan her sey. PHP'de string foreach
 * edilemedigi icin stringler dogal olarak yapraktir — yani "abc" bir karakter
 * dizisi olarak ACILMAZ.
 *
 * KAE: anahtarlar DUSER — her seviyede anahtar okunmadan `yield $item` verilir,
 * cikis 0,1,2... yeniden indekslenir (selectMany ile ayni kural).
 *
 * findCount/reversed override YOKTUR (varsayilan null): acilacak eleman sayisi
 * yalnizca tuketimde bilinir; dis akisi ters cevirmek ic akislarin tersini
 * vermez (yon-bagimli; SelectManyIterator emsali).
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class FlattenIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    private int $depth;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue> $iterator
     * @param int                    $depth    acilacak maksimum seviye
     */
    public function __construct(iterable $iterator, int $depth = PHP_INT_MAX)
    {
        $this->setChildIterator($iterator);
        $this->depth = $depth;
    }

    #endregion ctor

    #region iteration

    /**
     * Taze bir generator uretir.
     *
     * ONEMLI: Bu govdede `yield` GECMEZ. Bir fonksiyon govdesi `yield`
     * icerirse o fonksiyon generator olur ve icindeki `return $deger` disariya
     * degeri YIELD ETMEZ, yalnizca getReturn()'u ayarlar. `return` ile `yield`
     * ayni govdede bulusmadigi icin uretici govde ayri metoda (open) alindi.
     *
     * @return Traversable<array-key, mixed>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return $this->open($this->childIterable, $this->depth);
    }

    /**
     * Bir kaynagi $depth seviyeye kadar acip ANAHTARSIZ yayar.
     *
     * `yield from` BILINCLI olarak kullanilmadi: `yield from` anahtarlari
     * tasir, oysa flatten'in sozlesmesi anahtarlari DUSURMEK. Ic generator
     * `foreach (... as $sub)` ile (anahtari okumadan) gezilip `yield $sub`
     * (anahtarsiz) veriliyor; boylece her seviyede anahtar atilir ve dis
     * generator'in anahtari 0,1,2... olur.
     *
     * @param iterable<mixed> $source
     * @param int             $depth kalan acilacak seviye
     *
     * @return Traversable<int, mixed> ANAHTARSIZ yayim: govde `yield $sub` /
     *         `yield $item` kullaniyor, PHP sayac uretir.
     */
    private function open(iterable $source, int $depth): Traversable
    {
        foreach ($source as $item) {
            if ($depth > 0 && is_iterable($item)) {
                foreach ($this->open($item, $depth - 1) as $sub) {
                    yield $sub;
                }
                continue;
            }
            yield $item;
        }
    }

    #endregion iteration
}
