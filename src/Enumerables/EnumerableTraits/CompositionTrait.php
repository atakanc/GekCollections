<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Enumerables\Iterators\CachedIterator;
use Gek\Collections\Enumerables\Iterators\DefaultIfEmptyIterator;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Iterators\InjectIterator;
use Gek\Collections\Enumerables\Iterators\KeyedInjectIterator;

/**
 * Bilesim (composition) operatorleri (F.27-G6c-3d-4 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * append/prepend imza daralmasini G2b'de aldi ($key parametresi appendKeyed/
 * prependKeyed'e tasindi). cache hedef model (G6c-3b-6): CachedIterator zincir
 * dugumu, paylasilan $iterable memoize; cache(true) cagri-aninda EAGER
 * (bilincli semantik). defaultIfEmpty bos akista tek oge.
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait CompositionTrait
{
    /**
     * Dizinin sonuna bir deger ekler.
     *
     * F.27-G2b imza daralmasi (DECISIONS 2.28 madde 1): ESKI `$key`
     * parametresi KALDIRILDI. Anahtarli ekleme → appendKeyed.
     *
     * KAE: anahtarlar DUSER, akis 0,1,2... yeniden indekslenir
     * (InjectIterator). Anahtar korunumu gerekiyorsa appendKeyed.
     *
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function append(mixed $item): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu: sayim devri COUNT_PLUS_ONE ->

        // InjectIterator::findCount() = child + 1.
        return $this->newEnumerable(new InjectIterator($this->iterable, $item, atHead: false));
    }

    /**
     * Dizinin sonuna ANAHTARLI bir deger ekler.
     *
     * F.27-G2b yeni yuzeyi. Cakisma politikasi YOKTUR: eklenen anahtar
     * mevcut bir anahtarla cakissa akis IKI kaydi da tasir; tekillik
     * gerekiyorsa terminalde cozulur. Motor streaming'dir, tamponlamaz.
     *
     * KAE: mevcut anahtarlar KORUNUR, bir tane eklenir (KeyedInjectIterator).
     *
     * @param mixed $key  Eklenecek degerin anahtari
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function appendKeyed(mixed $key, mixed $item): EnumerableInterface
    {
        return $this->newEnumerable(new KeyedInjectIterator($this->iterable, $key, $item, atHead: false));
    }

    /**
     * Dizinin başına bir deger ekler.
     *
     * F.27-G2b imza daralmasi (DECISIONS 2.28 madde 1): ESKI `$key`
     * parametresi KALDIRILDI. Anahtarli ekleme → prependKeyed.
     *
     * KAE: anahtarlar DUSER, akis 0,1,2... yeniden indekslenir
     * (InjectIterator). Anahtar korunumu gerekiyorsa prependKeyed.
     *
     * @param mixed $item Kaynak dizinin başına eklenecek değer
     * @return EnumerableInterface<TValue> item ile başlayan yeni bir dizi
     */
    #[\Override]
    public function prepend(mixed $item): EnumerableInterface
    {
        return $this->newEnumerable(new InjectIterator($this->iterable, $item, atHead: true));
    }

    /**
     * Dizinin başına ANAHTARLI bir deger ekler.
     *
     * F.27-G2b yeni yuzeyi. Cakisma politikasi YOKTUR; tekillik
     * gerekiyorsa terminalde cozulur. Bas-model enjekte edilen kaydi
     * AKISTAN ONCE yayinladigi icin sonsuz akista da calisir.
     *
     * KAE: mevcut anahtarlar KORUNUR, bir tane eklenir (KeyedInjectIterator).
     *
     * @param mixed $key  Eklenecek degerin anahtari
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function prependKeyed(mixed $key, mixed $item): EnumerableInterface
    {
        return $this->newEnumerable(new KeyedInjectIterator($this->iterable, $key, $item, atHead: true));
    }

    /**
     * Dizi boşsa verilen değere sahip tek öğeli bir iterable döndürür.
     *
     * @param mixed $default Kaynak boşsa tek öğeli iterable için değer.
     * @param mixed|null $defaultKey Kaynak boşsa tek öğeli iterable için anahtar.
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function defaultIfEmpty(mixed $default, mixed $defaultKey = null): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu: sayim devri COUNT_DEFAULT_IF_EMPTY ->

        // DefaultIfEmptyIterator::findCount() = (cnt > 0 ? cnt : 1).
        return $this->newEnumerable(new DefaultIfEmptyIterator($this->iterable, $default, $defaultKey));
    }

    /**
     * Akisi yeniden-tuketilebilir sekilde onbellekler.
     *
     * Ilk tuketim kaynagi bir kez gezip tamponu doldurur; sonraki tuketimler
     * tamponu okur (kaynak yeniden gezilmez). Boylece generator gibi
     * tek-tuketim kaynaklari defalarca okunabilir hale gelir.
     *
     * F.27-G6c-3b-6 HEDEF MODEL (kopya paritesi + kullanici karari 16.11):
     * closure + `$shared` memoize numarasi KALKTI; CachedIterator bir zincir
     * dugumudur ve paylasilan ornek `$iterable` alaninin kendisidir. Sayim
     * kisa yolu: cache doluysa count() tam sayi dondurur (findCount),
     * dolmadan notr — sonuc yine dogru, sadece yavas.
     *
     * BILINCLI SEMANTIK DEGISIMI (bilincli, kullanici karari): $executeIterator
     * = true CAGRI ANINDA tamponlar (ESKI: ilk gezinimde). Lazy/realtime iki
     * davranis da kullanim geregi; kilitleri CacheContractTest'te.
     *
     * @param bool $executeIterator true ise hemen degerlendirip onbellekler.
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function cache(bool $executeIterator = false): EnumerableInterface
    {
        // newEnumerable (new self DEGIL): OrderedEnumerable uzerinden gecen
        // cache, K1 tip-dusurme paritesiyle duz Enumerable dondurur
        // (OrderedEnumerableContractTest cache kilidi).
        return $this->newEnumerable(new CachedIterator($this->iterable, $executeIterator));
    }
}
