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
 * findCount: tam-buffering oldugu icin sayiyi KESIN bilir — map boyutu.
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
     * Sayim KISAYOLU: tam-buffering map'in boyutu sayilabilir — KESIN int
     * (covariant daraltma; arayuzun ?int'i korunur).
     *
     * @return int birlesik akisin tam boyutu
     */
    #[\Override]
    public function findCount(): int
    {
        return count($this->buildMap());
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
