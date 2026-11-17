<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Enumerables\Iterators\CachedIterator;
use Gek\Collections\Enumerables\Iterators\DefaultIfEmptyIterator;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Iterators\InjectIterator;
use Gek\Collections\Enumerables\Iterators\KeyedInjectIterator;
use Gek\Collections\Enumerables\Iterators\PartitionBuffer;
use Gek\Collections\Enumerables\Iterators\PartitionIterator;
use Gek\Collections\Enumerables\Iterators\WhenIterator;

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

    /**
     * Kosullu zincirleme: kosul saglanirsa $then, degilse $else (lazy).
     *
     * F.27-G6c-2c yeni yuzeyi (DECISIONS 2.28 K7). Kosul ve dallar akisin
     * KENDISINI alir; kosul ILK tuketimde degerlendirilir ve yalnizca secilen
     * dal calisir (dallar yan etki tasiyabilir — secilmeyen HIC calismaz).
     *
     * bool dogrudan verilebilir (sabit kosul); callable ise
     * ($akiz): bool imzasinda terminal sorgu yapabilir
     * (`fn($e) => $e->any(...)`). $else null ve kosul false ise akis BOS
     * uretir. Motor WhenIterator; findCount/reversed notr (dal secimi
     * tuketimde bilinir).
     *
     * @param bool|callable(EnumerableInterface<TValue>): bool $condition
     * @param (callable(EnumerableInterface<TValue>): EnumerableInterface<TValue>) $then
     * @param (callable(EnumerableInterface<TValue>): EnumerableInterface<TValue>)|null $else
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function when(bool|callable $condition, callable $then, ?callable $else = null): EnumerableInterface
    {
        $conditionFn = is_bool($condition)
            ? static fn (): bool => $condition
            : $condition(...);

        return $this->newEnumerable(
            new WhenIterator($this, $conditionFn, $then(...), $else === null ? null : $else(...))
        );
    }

    /**
     * Akisi bir callable'a ver, dondurdugu her seyi dondur (terminal).
     *
     * F.27-G6c-2c yeni yuzeyi (DECISIONS 2.28 K7). Akisi tuketip tuketmemek
     * callable'a baglidir; pipe kendisi dokunmaz (lazy zinciri bozmaz —
     * callable lazy akis dondururse sonuc da lazy'dir).
     *
     * @template TResult
     * @param (callable(EnumerableInterface<TValue>): TResult) $fn
     * @return TResult
     */
    #[\Override]
    public function pipe(callable $fn): mixed
    {
        return $fn($this);
    }

    /**
     * Predicate'e gore iki akisa boler (terminal).
     *
     * F.27-G6c-2c yeni yuzeyi (DECISIONS 2.28 K6). KAYNAK TEK KEZ GEZILIR ve
     * tamponlanir (PartitionBuffer); donen iki akis bagimsiz ve yeniden-
     * tuketilebilirdir. Iki ayri where() yazmaktan farki budur: generator gibi
     * tek-tuketim kaynaklar iki kez gezilemez (probe kaniti — "iki where"
     * ikinci turda BOS/THROW uretir), partition tek gezintide ikiye ayirir.
     *
     * Anahtarlar KORUNUR (tampon kayit cifti tasir; duplicate ve object/float
     * anahtarlar dahil, madde 79). Yargini YALNIZCA ($value, $key) alir.
     *
     * @param (callable(TValue, mixed): bool) $predicate
     * @return array{0: EnumerableInterface<TValue>, 1: EnumerableInterface<TValue>}
     *         [eslesenler, eslesmeyenler]
     */
    #[\Override]
    public function partition(callable $predicate): array
    {
        // Paylasilan tampon: kaynak bir kez gezilir; hangi taraf once
        // tuketilirse doldurur, digeri dolu bulur (tembel, idempotent).
        $buffer = new PartitionBuffer($this->iterable, $predicate(...));

        return [
            $this->newEnumerable(new PartitionIterator($buffer, true)),
            $this->newEnumerable(new PartitionIterator($buffer, false)),
        ];
    }
}
