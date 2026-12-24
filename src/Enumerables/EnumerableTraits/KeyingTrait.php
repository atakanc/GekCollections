<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Enumerables\Iterators\CombineIterator;
use Gek\Collections\Enumerables\Iterators\EntriesIterator;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Iterators\FlipIterator;
use Gek\Collections\HashSet;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Enumerables\Iterators\KeyFilterIterator;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Enumerables\Iterators\MapWithKeysIterator;
use Gek\Collections\Enumerables\Iterators\OnlyValuesOrKeysIterator;
use Gek\Collections\Enumerables\Iterators\WithKeysIterator;

/**
 * Anahtar (keying) operatorleri (trait bolunmesi).
 *
 * KOPYA NOTU: govdeler ana repodaki MEVCUT (sozlesme dogru + test
 * kilidi) govdelerin birebir tasimasidir; kopya yalniz trait siniri referansi.
 *
 * normalizeKeys adi kalir, govde kompozisyon (G6b karari: false≡values,
 * true≡entries). has = containsKey ALIAS'i (G6b karari). combine en-kisa-
 * taraf-durdurur (kopya sozlemesi, probe CB2/CB3/CB5).
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait KeyingTrait
{
    /**
     * Mevcut anahtarlari keyFn ile degistirir (key uretir).
     *
     * keyFn ($value, $index) alir — SIRALAMA INDEKSI,
     * eski anahtar degil (withKeys semantiginin zorunlu sonucu; reversed
     * kisayolu bu yuzden YON-BAGIMLIDIR ve devredilmez).
     *
     * @template TNewKey
     * @param callable(TValue, int): TNewKey $keyFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function withKeys(callable $keyFn): EnumerableInterface
    {
        // sayim devri COUNT_INHERIT ->
        // WithKeysIterator::findCount() = inheritCount.
        return $this->newEnumerable(new WithKeysIterator($this->iterable, $keyFn));
    }

    /**
     * Her ogeyi hem yeni anahtar hem yeni deger ureterek esler (key+value
     * uretir). fn null dondururse oge ATLANIR (Laravel semantigi).
     *
     * Sayim devralinamaz (null-atlama eleme yapar).
     *
     * @template TNewKey
     * @template TNew
     * @param callable(TValue, mixed): (array{0: TNewKey, 1: TNew}|null) $fn
     * @return EnumerableInterface<TNew>
     * @throws InvalidArgumentException when fn is not an array or not a
     *         2-element array (null excluded)
     */
    #[\Override]
    public function mapWithKeys(callable $fn): EnumerableInterface
    {
        // null-atlama eleme yapar → sayim notr
        // (MapWithKeysIterator::findCount() = null, parite). Tip-deristiren: TNew.
        return $this->newTypedEnumerable(new MapWithKeysIterator($this->iterable, $fn));
    }

    /**
     * Anahtar ve degeri yer degistirir (key uretir).
     *
     * CAKISMA POLITIKASI YOKTUR (bilincli): akis
     * cakisan anahtarlari OLDUGU GIBI tasir; tekillik terminalde cozulur.
     *
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public function flip(): EnumerableInterface
    {
        // sayim devri COUNT_INHERIT ->
        // FlipIterator::findCount() = inheritCount.
        return $this->newEnumerable(new FlipIterator($this->iterable));
    }

    /**
     * Her ogeyi [key, value] tuple'ina cevirir; anahtarlar sequential.
     *
     * G6a Entry sozlesmesiyle hizali: tuple
     * `[$key, $value]` DIZISIDIR (KeyValuePair DEGIL).
     *
     * @return EnumerableInterface<array{0: array-key, 1: TValue}>
     */
    #[\Override]
    public function entries(): EnumerableInterface
    {
        // sayim devri COUNT_INHERIT ->
        // EntriesIterator::findCount() = inheritCount. Tip-deristiren: tuple.
        return $this->newTypedEnumerable(new EntriesIterator($this->iterable));
    }

    /**
     * Anahtarlari dusurur, degerleri sequential akisa indirger.
     *
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function values(): EnumerableInterface
    {
        // sayim devri COUNT_INHERIT ->
        // OnlyValuesOrKeysIterator::findCount() = inheritCount.
        return $this->newEnumerable(new OnlyValuesOrKeysIterator($this->iterable));
    }

    /**
     * Yalnizca anahtarlardan olusan akis uretir (degerler duser).
     *
     * Eski anahtar object bile olsa artik DEGER
     * konumundadir — her tip tasinabilir.
     *
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public function keys(): EnumerableInterface
    {
        // values ile ayni motor (keys modu).
        return $this->newEnumerable(new OnlyValuesOrKeysIterator($this->iterable, true));
    }

    /**
     * Anahtar var mi? (terminal). containsItem'in anahtar-karsiti.
     *
     * Lineer tarama; ayni anahtardan birden coksa
     * ilk karsilasma yeterlidir.
     *
     * @param mixed                          $key
     * @param EqualityComparerInterface|null $equalityComparer
     * @return bool
     */
    #[\Override]
    public function containsKey(mixed $key, ?EqualityComparerInterface $equalityComparer = null): bool
    {
        $ec = $equalityComparer ?? EqualityComparer::Default();
        foreach ($this as $k => $v) {
            if ($ec->equalsObjects($key, $k)) {
                return true;
            }
        }
        return false;
    }

    /**
     * containsKey alias'i (kullanici karari 14.11: containsKey ana, has alias).
     *
     *
     * @param mixed                          $key
     * @param EqualityComparerInterface|null $equalityComparer
     * @return bool
     */
    #[\Override]
    public function has(mixed $key, ?EqualityComparerInterface $equalityComparer = null): bool
    {
        return $this->containsKey($key, $equalityComparer);
    }

    /**
     * Yalnizca verilen anahtarlara sahip ogeleri tutar (yeni yuzey;
     * anahtarlar KORUNUR).
     *
     * Motor iki yollu (KeyFilterIterator): equalityComparer null ve tum
     * anahtarlar int|string ise native hash tablosu (isset O(1)); aksi
     * halde HashSet (object/float anahtar, ozel esitlik). Anahtar kumesi
     * kurulumda TAMAMPONLANIR — generator girdisinde tek-tuketim korumasi.
     *
     * @param iterable<mixed>                $keys
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function only(iterable $keys, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface
    {
        /*
         * G4 goc notu: anahtar kumesi ZIRINCIK KURULUMUNDA tamponlanir.
         * Fabrika modeli her tuketimde yeni motor kurar; ham generator
         * ikinci tuketimde bitmis olurdu (KeyFilterIterator docblock'unun
         * "kume kurulumda tamponlanir" sozlesmesi zincir seviyesinde
         * gerceklestirildi — anahtar kumesi kuctur, tamponlama bedava).
         */
        $keyList = is_array($keys) ? $keys : iterator_to_array($keys, false);
        // anahtar kumesi KURULUMDA sabitlenir
        // (KeyFilterIterator kumeyi tamponlar); motor her tuketimde child'i
        // taze gezinir. Sayim notr (eleme).
        return $this->newEnumerable(
            new KeyFilterIterator($this->iterable, $keyList, $equalityComparer, KeyFilterIterator::MODE_ONLY)
        );
    }

    /**
     * Verilen anahtarlara sahip ogeleri DISLER (yeni yuzey;
     * anahtarlar KORUNUR). only'nun negasyonu — ayni motor, MODE_EXCEPT.
     *
     * @param iterable<mixed>                $keys
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function exceptKey(iterable $keys, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface
    {
        // Tamponlama gerekcesi only() ile ayni (bkz. only goc notu).
        $keyList = is_array($keys) ? $keys : iterator_to_array($keys, false);
        // only ile ayni motor/kalip (MODE_EXCEPT).
        return $this->newEnumerable(
            new KeyFilterIterator($this->iterable, $keyList, $equalityComparer, KeyFilterIterator::MODE_EXCEPT)
        );
    }

    /**
     * Bu akisin degerlerini baska bir anahtar akisiyla esler (key uretir).
     *
     * ESLEME: bu akisin DEGERI -> cikarinin degeri;
     * ikinci akisin DEGERI -> cikarinin ANAHTARI (ikinci akisin anahtarlari
     * okunmaz). EN KISA akis durdurur (array_combine'in esit-uzunluk
     * sartindan bilincli sapma). Iki-akisli motor kalibi (zip/G5b): anahtar
     * kaynagi her tuketimde taze factory'den gelir; sayim kisa yolu
     * min(uzunluklar).
     *
     * @param iterable<mixed> $keys Anahtar kaynagi (degerleri anahtar olur).
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function combine(iterable $keys): EnumerableInterface
    {
        // CombineIterator dogrudan; sayim motor
        // findCount'unda (K-N sourceCount: min). Anahtar kaynagi ham iterable.
        return $this->newEnumerable(new CombineIterator($this->iterable, $keys));
    }

    /**
     * Anahtarlari sequential int'e cevirir.
     *
     * gocu (kullanici onayi 14.11): ESKI NormalizeKeysIterator
     * KALKTI; govde `values()`/`entries()` kompozisyonudur. Sayim kisa yolu
     * artik korunur (ESKI COUNT_NONE bilincli kirildi — values/entries
     * sayi korur). preserveOldKeys=true eski KeyValuePair uretimini KALKTI,
     * G6a Entry tuple'ina gecti (m2).
     *
     * @param bool $preserveOldKeys
     * @return ($preserveOldKeys is true ? EnumerableInterface<array{0: mixed, 1: TValue}> : EnumerableInterface<TValue>)
     */
    #[\Override]
    public function normalizeKeys(bool $preserveOldKeys = false): EnumerableInterface
    {
        return $preserveOldKeys ? $this->entries() : $this->values();
    }
}
