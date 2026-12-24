<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Contracts;

use IteratorAggregate;

/**
 * Operator zincirindeki iterator dugumlerinin ortak sozlesmesi.
 *
 * Her dugum bir alt (child) kaynaga baglidir; zincir boylece ic ice
 * sarmalanir (where -> select -> order...).
 *
 * TEK YONLU ZINCIR: dugum yalnizca child'ini bilir, kendi-
 * sini saran ustu DEGIL. Eskiden cift yonlu baglanti vardi (parentIterable)
 * ve amaci zincirin arasina iterator enjekte etmekti; bu yetenek kullanim
 * kazanmiyordu ve enjeksiyon, paylasilan alt motorlari mutasyonla bozugu
 * (bkz. reversed() sozlesmesi). Tum zincir-boyu sorgular (findCount,
 * reversed) child yonune, yani asagiya dogru calisir.
 *
 * Veri akisi da child uzerinden gelir.
 *
 * KISA YOL SOZLESMESI (findCount / reversed):
 *  - Ucunde de kural ayni: EMIN DEGILSEN NOTR cevap ver; notr cevap her
 *    zaman DOGRU sonucu uretir (yalnizca yavaslatir).
 *  - reversed() YAN ETKI TASIMAZ. Dugum kendi ic yapisini DEGISTIREREK ters
 *    akis uretemez; gerektiginde YENI bir nesne dondurur. Aksi halde ayna
 *    dugumu paylasan ust Enumerable'lar sessizce bozulur (paylasilan alt
 *    motor mutasyonu) ve ayni zincir iki kez farkli sonuc verir.
 *
 * @template TKey
 * @template TValue
 *
 * @extends IteratorAggregate<TKey, TValue>
 */
interface EnumerableChainInterface extends IteratorAggregate
{
    /*
     * BAGLANTI METOTLARI TIP-AGNOSTIKTIR (`mixed` deger tipi).
     * Child akisin eleman tipi bu sozlesmenin PARCASI DEGIL: dugum cagirmasina
     * tip gectigini varsaymaz, sorgulamaz. Bu yuzden `iterable<array-key, mixed>`.
     * @template TKey/TValue SINIFIN kendi akis tipi (IteratorAggregate sozlesmesi);
     * baglanti metotlarina tasimaz. Olculdu: trait tarafiyla BIREBIR ayni etiket
     * olmali, yoksa somut sinifta LSP covariance ihlali dogar.
     */

    /** @return iterable<array-key, mixed>|null */
    public function getChildIterator(): ?iterable;

    /**
     * Child'i baglar. Tek yonlu zincir: geri-yon bagI KURULMAZ.
     *
     * @param iterable<array-key, mixed>|null $iterable
     */
    public function setChildIterator(?iterable $iterable): void;

    /**
     * Sayimi numaralandirmadan belirleyebiliyorsa sayiyi, aksi halde null
     * dondurur. Sayim KAYBETMEYEN dugumler (cast gibi) child'dan gecirir;
     * eleyen/kisaltan dugumler (where/OfType/distinct) null dondurur.
     *
     * @return int|null
     */
    public function findCount(): ?int;

    /**
     * Bu akisin TERSINI, tamponlamadan gezebilecek bir akis olarak dondurur.
     *
     * MEVCUT NESNEYI DEGISTIRMEZ. Dondurdugu akis yeni bir nesnedir; tipik
     * olarak ayni tipin terslenmis child ile kurulmus kopyasidir (boylece
     * dugumun kendi semantigi — filtre, donusum — ters akisa da uygulanir).
     *
     * Tek yonlu kisayol sozlesmesi:
     *  - iterable donerse  -> cagiran bunu kullanir (tamponlama yok).
     *  - null donerse      -> cagiran `new ReverseIterator($this)` ile sarar
     *                         ya da kendi tamponlayarak ters cevirmesini
     *                         uygular. Sonuc DOGRU kalir, yalnizca yavaslar.
     *
     * Bu yuzden yan-etkisiz `canReverse()` ayri bir metoda gerek yoktur:
     * "yapabilir miyim?" sorusunun cevabi `reversed() !== null`'dir.
     *
     * @return iterable<array-key, mixed>|null ters akis, ya da tamponlamadan
     *         uretilemiyorsa null (etiket trait ile birebir ayni olmali)
     */
    public function reversed(): ?iterable;
}
