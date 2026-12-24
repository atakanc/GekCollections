<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\KeyConflict;
use Traversable;

/**
 * ANAHTAR-KORUYAN birlesme: iki key'li akisi anahtar bazinda birlestirir.
 *
 * concat/union'dan FARKI: anahtar korunur ve cakisma politikalidir.
 *  - concat  : anahtar duser, degerler oldugu gibi eklenir (tekillik yok).
 *  - union   : DEGER bazinda tekillir, cakisma politikasi yok (ilk goren).
 *  - merge   : ANAHTAR bazinda birlestirir, cakismada KeyConflict uygulanir.
 *
 * CAKISMA POLITIKASI (KeyConflict):
 *  - FirstWins : mevcut deger kalir, gelen yok sayilir.
 *  - LastWins  : gelen deger mevcut degerin uzerine yazar.
 *  - Throw     : InvalidOperationException (varsayilan — sessiz veri
 *                kaybini onler).
 *
 * TAM-BUFFERING: cakisma politikasinin anlamli olmasi icin mevcut anahtarlari
 * gormek gerekir; bu yuzden akis MergeKeyMap'e yuklenir ve gezinti ancak
 * kaynaklarin IKISI de tuketildikten sonra baslar. Ekleme sirasi korunur;
 * cakismada girdinin KONUMU degismez (ilk goruldugu yer kalir), yalnizca
 * DEGER politikaya gore secilir.
 *
 * findCount: KAPALI (K-O, null). Sayimi buildMap() kesin bilse de KURULUMDA
 * O(n) gezinti + cakisma Throw'un erken atmasi LAZY'yi kirdigi icin bilincli
 * null; tuketici tam gezer (kopru COUNT_NONE paritesi).
 *
 * YON-BAGIMLIDIR: reversed() override EDILMEZ (varsayilan null). Ters akista
 * FirstWins/LastWins hangi degerin "mevcut" olacagi degistigi icin sonuc
 * FARKLILASIR.
 *
 * DURUM TASIMAZ: MergeKeyMap getIterator() GOVDESINDE kurulur; motor ornegi
 * birden fazla kez okunabilir.
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class MergeIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var iterable<TKey, TValue> */
    protected iterable $other;

    protected ?EqualityComparerInterface $equalityComparer;

    private readonly KeyConflict $onConflict;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue> $first Birinci (oncelikli) akis.
     * @param iterable<TKey, TValue> $other Birlesilecek akis.
     * @param EqualityComparerInterface|null $equalityComparer
     *        callable KABUL ETMEZ: cakisma karsilastirmasi hash kovasi
     *        uzerinden yapilir, dolayisiyla hash uretimi de gerekir.
     * @param KeyConflict $onConflict Cakisma politikasi.
     */
    public function __construct(
        iterable $first,
        iterable $other,
        ?EqualityComparerInterface $equalityComparer = null,
        KeyConflict $onConflict = KeyConflict::Throw
    ) {
        $this->setChildIterator($first);
        $this->other = $other;
        $this->equalityComparer = $equalityComparer;
        $this->onConflict = $onConflict;
    }

    #endregion ctor

    #region chain

    /**
     * Sayim KAPALI (K-O): null. buildMap() sayimi kesin bilse de KURULUMDA
     * O(n) gezinti + cakisma Throw'un erken atmasina yol acardi (LAZY ihlali).
     * Kopru modeli de COUNT_NONE idi; tuketici akisi tam gezer, sonuc dogru.
     *
     * @return int|null daima null
     */
    #[\Override]
    public function findCount(): ?int
    {
        /*
         * K-O: sayim KAPALI (null). buildMap() tam-buffering
         * oldugu icin sayimi "kesin" bilse de bu sayim KURULUMDA (ctor
         * resolveCount kapi 1 -> findCount) O(n) tam gezinti + cakisma Throw'un
         * erken atmasi demekti (LAZY ihlali; probe g6c3b3_lazy_probe). Kopru
         * modeli de COUNT_NONE idi (baseline try=false parite); hedef modelde
         * null ile hem LAZY korunur hem throw-zamanlamasi tuketimde kalir.
         */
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
        foreach ($this->buildMap() as [$k, $v]) {
            yield $k => $v;
        }
    }

    #endregion iteration

    #region utils

    /**
     * Iki akisi MergeKeyMap'e yukler ve sirali [key, value] satirlarini
     * dondurur.
     *
     * Sirada birinci akis (child) once gelir; cakismada "mevcut" olan odur,
     * yani FirstWins birinci akisin degerini korur.
     *
     * @return list<array{0: mixed, 1: mixed}>
     */
    private function buildMap(): array
    {
        $map = new MergeKeyMap($this->equalityComparer, $this->onConflict);

        foreach ($this->childIterable as $k => $v) {
            $map->add($k, $v);
        }
        foreach ($this->other as $k => $v) {
            $map->add($k, $v);
        }

        return $map->ordered();
    }

    #endregion utils
}
