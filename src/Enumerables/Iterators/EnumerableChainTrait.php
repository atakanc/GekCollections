<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Iterators\ReversedCopyInterface;

/**
 * Zincir motorlarinin (decorator) ortak baglanti altyapisi.
 *
 * Her motor bir alt akisa (child) baglidir. Zincir TEK YONLUDUR: motor
 * yalnizca child'ini bilir, kendisini saran ustu bilmez. (Cift yonlu bag
 * kaldirildi: amaci araya iterator enjekte etmekti; enjeksiyon paylasilan
 * alt motorlari mutasyonla bozuyordu ve hicbir sorgu parent yonunu
 * okumuyordu. findCount/reversed dahil tum zincir sorgulari asagiya,
 * child yonune calisir.)
 *
 * KISA YOL FELSEFESI: findCount/reversed gibi sorgularin notr cevabi (null)
 * her zaman DOGRU sonucu uretir; kisa yol yalnizca hiz kazandirir. Bu yuzen
 * yan-etkisiz sorgular tercih edilir — mutasyon, paylasilan alt motorlari
 * sessizce bozar.
 *
 * TIP-AGNOSTIK BAGLANTI (@template BILEREK YOKTUR): bu trait child akisin
 * eleman tipini bilmez, sorgulamaz ve tasimaz; yalnizca "bir akis" oldugunu
 * bilir. Bu yuzden deger tipi `mixed`'tir. Olculdu (izole uc trait, level 6):
 *  - ham `iterable`              -> her kullanici basina 4 hata
 *  - `iterable<array-key, mixed>` -> 0 hata, kullanicilarda yan etki YOK
 *  - `@template TValue`           -> her kullanici @template + @use ister;
 *    49 motor icin maliyet, karsiliginda tip kazanci yok (zincir tipi
 *    tasimiyor). @use sinif docblock'unda kalirsa hata surer de.
 */
trait EnumerableChainTrait
{
    /** @var iterable<array-key, mixed>|null */
    protected ?iterable $childIterable = null;

    /** @return iterable<array-key, mixed>|null */
    public function getChildIterator(): ?iterable
    {
        return $this->childIterable;
    }

    /**
     * Child'i baglar. Tek yonlu zincir: geri-yon bagI KURULMAZ.
     *
     * @param iterable<array-key, mixed>|null $iterable
     *
     * @return void
     */
    public function setChildIterator(?iterable $iterable): void
    {
        $this->childIterable = $iterable;
    }

    /**
     * Sayim KISAYOLU icin varsayilan davranis: "sayamiyorum".
     *
     * Motor sayimi child'dan devralamiyorsa (ornek: eleme/gruplama yapan
     * operatorler) bu varsayilan gecerlidir; cagiran taraf akisi tam gezer.
     *
     * @return int|null
     */
    public function findCount(): ?int
    {
        return null;
    }

    /**
     * Sayi korunuyorsa child'in sayimini devralir (sayi kaybetmeyen motorlar).
     *
     * Yalnizca motor sayimi DEGISTIRMIYORSA kullanilmalidir (select, flip,
     * values, entries, withKeys ...). Eleyen/kisaltan motorlar icin YANLISTIR.
     *
     * @return int|null
     */
    /**
     * Iki/cok kaynakli motorlarin sayim kisayolu yardimcisi (F.27-G6c-3b-3,
     * karar K-N): bir kaynagin O(1) sayimini koordine eder.
     *
     * SIRA (K-A'nin motor-tarafi karsiligi):
     *  1. is_countable (dizi / Countable koleksiyon) -> count() O(1).
     *  2. EnumerableChainInterface (zincir dugumu, Countable DEGIL) ->
     *     findCount() (recursive; alt zincirin sayim kisayolu).
     *  3. diger (duz generator vb.) -> null (notr; tuketici tam sayar).
     *
     * Bu yardimci olmadan concat/zip/combine findCount'u is_countable ile
     * sinirli kalirdi; child bir zincir dugumu oldugunda sayim kaybolurdu
     * (K-A gerilemesi). resolveCount kapi 1'deki zincir mantiginin motor
     * tarafindaki karsiligidir.
     *
     * @param iterable<array-key, mixed> $source
     * @return int|null sayim ya da notr (null)
     */
    protected static function sourceCount(iterable $source): ?int
    {
        if (is_countable($source)) {
            return count($source);
        }
        if ($source instanceof EnumerableChainInterface) {
            return $source->findCount();
        }
        return null;
    }

    protected function inheritCount(): ?int
    {
        if (is_countable($this->childIterable)) {
            return count($this->childIterable);
        }
        if ($this->childIterable instanceof EnumerableChainInterface) {
            return $this->childIterable->findCount();
        }
        return null;
    }

    /**
     * Ters akis KISAYOLU icin varsayilan davranis: "tamponlamadan uretemem".
     *
     * Motorlar yalnizca ters cevirmenin SONUCU DEGISTIRMEDIGI durumlarda
     * (yon-bagimsiz motorlar) bu metodu override eder.
     *
     * YON-BAGIMSIZ (override eder): where, reject, select, cast, ofType,
     * entries, values, keys, flip, keyFilter(only/exceptKey), mapWithKeys —
     * her eleman bagimsiz islenir, eleme siraya bagli degildir.
     *
     * YON-BAGIMLI (varsayilan null'da KALIR): distinct, distinctBy, take,
     * takeLast, takeWhile, skip, skipLast, skipWhile, limit, chunk, groupBy,
     * join, combine, concat, withKeys — ters akis FARKLI sonuc verir.
     * (distinct ornegi: [1,2,1,3] duz akista [1,2,3], ters akista [3,1,2]
     * verir; take'in tersi takeLast'tir, skip'inki skipLast'tir.)
     *
     * @return iterable<array-key, mixed>|null daima null (varsayilan)
     */
    public function reversed(): ?iterable
    {
        return null;
    }

    /**
     * Child'in ters akisini, mumkunse tamponlamadan uretir.
     *
     * Yon-bagimsiz motorlarin reversed() override'inda yeniden kullanilir:
     *  - child zincir dugumu ise -> child->reversed(); yoksa ReverseIterator.
     *  - child ReversedCopyInterface ise -> ReverseIterator (reversedCopy O(1)).
     *  - baska bir sey (duz generator) ise -> null (tamponlama gerekir).
     *
     * @return iterable<array-key, mixed>|null child'in ters akisi ya da uretilemiyorsa null
     */
    protected function reversedChild(): ?iterable
    {
        $child = $this->childIterable;
        if ($child instanceof EnumerableChainInterface) {
            return $child->reversed() ?? new ReverseIterator($child);
        }
        if ($child instanceof ReversedCopyInterface) {
            return new ReverseIterator($child);
        }
        return null;
    }

    /**
     * YON-BAGIMSIZ motorlar icin reversed() deseninin tek satirlik hali.
     *
     * Child'in ters akisini alir, bu motorun bir KOPYASINI kurup child'ini
     * ona baglar ve kopyayi dondurur. Mevcut nesneye dokunmaz; boylece ayna
     * motoru paylasan diger zincirler (orn. ayni `where`yi hem duz hem ters
     * kullanan iki Enumerable) etkilenmez.
     *
     * clone, motorun tum ctor alanlarini (predicate, selector, ec ...) aynen
     * tasidigi icin her motorda ayri bir kurulum kodu gerekmez.
     *
     * YALNIZCA yon-bagimsiz motorlar cagirmalidir (where, select, cast,
     * ofType, entries, values, keys, flip, keyFilter, mapWithKeys). Yon-
     * bagimli motorlar (distinct, take, skip, takeWhile, chunk, groupBy,
     * join, combine, concat, withKeys) varsayilan reversed() = null'da
     * kalmalidir; aksi halde ters akis FARKLI sonuc verir.
     *
     * @return iterable<array-key, mixed>|null ters akis (kopya), ya da child terslenemiyorsa null
     */
    protected function reversedViaClone(): ?iterable
    {
        $reversedChild = $this->reversedChild();
        if ($reversedChild === null) {
            return null;
        }
        $clone = clone $this;
        // Klon yeni bir zincirin tepesi olur: child'i ters akisa baglanir.
        // Motorun kendi alanlari (predicate, selector, ec ...) clone ile
        // aynen tasindigi icin semantik korunur.
        $clone->setChildIterator($reversedChild);
        return $clone;
    }
}
