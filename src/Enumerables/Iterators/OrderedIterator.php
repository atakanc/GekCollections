<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use SplFixedArray;
use Traversable;

/**
 * Cok kriterli siralama motoru (IteratorAggregate + generator).
 *
 * COK-KRITER ZINCIRI: `thenBy` yeni bir OrderedIterator uretir ve `parent`
 * olarak kendine baglar. `orderedLayers()` zinciri kokten (ilk orderBy) bu
 * nesneye dogru SIRALAR; boylece karsilastirma soldan saga (birincil ->
 * ikincil) degerlendirilir.
 *
 * SIRALAMA YERLESIK `usort`'a devredilir (C'de TimSort). Ayri bir siralama
 * sinifi/iterator'u YOKTUR (ESKI IterableSorter + quickSort +
 * SplFixedArray + KeyValuePair modeli KALKTI): katmanlar dizi olarak
 * toplanir, anahtarlar bir kez onceden hesaplanir, tek bir karsilastirma
 * closure'i `usort`'a verilir.
 *
 * B1 (orderByDesc yavas yolu) ve B3 (siralama tepe bellek) borclari bu
 * dosyada kapandi; cozumler getIterator() icinde etiketli:
 *  - B1: reverse-trick (tum katmanlar descending ise karsilastirma ARTAN
 *    kurulur + tie-break DESC, cikis ters cevrilerek yayimlanir - TimSort'un
 *    azalan karsilastirmadaki gerilemesi sozlesmeyi bozmadan atlatilir).

 *
 * YENIDEN-TUKETILEBILIRLIK: `getIterator()` her cagrida kaynagi yeniden
 * tamponlar ve yeniden siralar. Motor DURUM TASIMAZ (tampon govde-ici
 * YEREL; property DEGIL). Generator kaynakta ikinci gezinti kullananin
 * sorumlulugundadir (kutuphane geneli: tek tuketim, sessiz bos akis DEGIL
 * net exception).
 *
 * KAE: anahtarlar degerlerle BIRLIKTE tamponlanir; duplicate anahtar
 * KORUNUR (ESKI KeyValuePair listesi gibi - terminalde KeyConflict karari
 * motora degil tuketiciye aittir).
 *
 * KISA YOLLAR:
 *  - findCount(): siralama sayimi KORUR -> child'dan devralinir.
 *  - reversed(): override YOKTUR (varsayilan null). Motor YON-BAGIMLIDIR:
 *    sirali akisin tersi "ayni siralamanin tersi"dir, child'i ters cevirmek
 *    ise "ters sirada yeniden siralamak" anlamina gelir; ikisi farklidir.
 *
 * BELLEK: tam-buffering (tum akis SPL slot dizilerinde tutulur). Bu,
 * siralamanin dogasi geregi kacilinilmazdir.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class OrderedIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var OrderedIterator|null */
    protected ?OrderedIterator $parent = null;

    /** @var (callable(mixed, mixed): mixed)|null */
    protected $keySelector;

    /**
     * Insa aninda normalize edilmis karsilastirici (v2'den alinan iyilesme:
     * normalize HER getIterator'da degil, yalnizca ctor'da bir kez).
     *
     * @var ComparerInterface
     */
    protected ComparerInterface $comparer;

    protected bool $descending;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, mixed>           $source
     * @param (callable(mixed, mixed): mixed)|null $keySelector
     * @param ComparerInterface|callable|null      $comparer
     * @param bool                                 $descending
     */
    public function __construct(
        iterable $source,
        ?callable $keySelector,
        ComparerInterface|callable|null $comparer,
        bool $descending
    ) {
        $this->setChildIterator($source);
        $this->keySelector = $keySelector;
        /*
         * SOZLESMENIN TEK KAPISI (v1 orderedLayers yorumundan insa anina
         * tasindi): callable, CallableComparer'a burada sarilir. Iki sey
         * icin zorunlu: (1) Savunma - CallableComparer ctor'u iki
         * parametreli olmayan callable'i reddeder; tek parametreli callable
         * karsilastirma sirasinda ArgumentCountError atardi, hata simdi
         * insa aninda. (2) Cagri tutarliligi - karsilastirma `$comparer($a,
         * $b)` der; ComparerInterface __invoke tasir. ComparerInterface
         * zaten geliyorsa normalize onu AYNEN gecirir.
         */
        $this->comparer = Comparer::normalize($comparer, Comparer::ordinal());
        $this->descending = $descending;
    }

    #endregion ctor

    #region methods

    /**
     * Siralama katmanlarini ONECELIK SIRASIYLA toplar: 0. katman birincil
     * kriterdir, sonra gelenler esitlikte devreye girer.
     *
     * NEDEN TERS CEVRILIR: `parent` zinciri bu nesneden (en son eklenen
     * kriter) koke (ilk orderBy) dogru ilerler; oncelik sirasi ise kokten
     * bu nesneye dogrudur.
     *
     * HER KATMAN: [keySelector|null, ComparerInterface, descending]
     * (comparer insa aninda normalize edilmisti; burada tekrar sarilMAZ).
     *
     * @return list<array{0: (callable(mixed, mixed): mixed)|null, 1: ComparerInterface, 2: bool}>
     */
    private function orderedLayers(): array
    {
        $layers = [];
        $node = $this;
        do {
            $layers[] = [
                $node->keySelector,
                $node->comparer,
                $node->descending,
            ];
            $node = $node->parent;
        } while ($node !== null);

        return array_reverse($layers);
    }

    /**
     * Ayni kaynaga ikinci bir kriter ekler (thenBy motoru).
     *
     * @param (callable(mixed, mixed): mixed) $keySelector
     * @param ComparerInterface|callable|null  $comparer
     * @param bool                             $descending
     */
    public function createOrderedIterator(
        callable $keySelector,
        ComparerInterface|callable|null $comparer,
        bool $descending
    ): OrderedIterator {
        $result = new OrderedIterator(
            $this->childIterable,
            $keySelector,
            $comparer,
            $descending
        );
        $result->parent = $this;
        return $result;
    }

    #endregion methods

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        $layers = $this->orderedLayers();

        /*
         * ---- B1 KAPANIŞI: reverse-trick karari ---------------------------
         * TimSort (usort) azalan karsilastirmada belirgin yavas (mikro-probe
         * 13.11, workspace/g3_b1_probe3.php: n=50k benzersiz anahtar, azalan
         * cmp 34,4 ms / artan cmp + tieDESC 26,1 ms). Girdiyi ters cevirmek
         * cozum DEGIL: azalan girdi + artan cmp de 27 ms (g3_b1_probe2 C) -
         * kazanc karsilastirmanin KENDISINDEN, girdi yonunden degil.
         * 
         * KIMLIK (tum katmanlar azalan ise gecerli):
         * stable-sort(S, -c_asc) = reverse(stable-sort-tieDesc(S, c_asc))
         * TIE kaniti: tum katmanlar esitse tie-break DESC (i2-i1) kullanilir;
         * cikis ters alininca tie'ler orijinal girise doner => stabil azalan
         * (probe3 dogruluk testi gecti). KARIŞIK katmanlarda kimlik GECERSIZ
         * (butun-karsilastirma negasyonu katman-yonlu negasyona esit degil)
         * -> trick uygulanmaz, katman-yonlu karsilastirma oldugu gibi kalir.
         */
        $allDesc = true;
        foreach ($layers as $layer) {
            if ($layer[2] === false) {
                $allDesc = false;
                break;
            }
        }
        if ($allDesc) {
            // Trick: katmanlarin yonunu kaldir (artana cevir); tie-break
            // DESC + cikis ters. GIRDI TERS CEVRILMEZ (probe2: faydasi
            // olculmedi, gereksiz O(n) kopya eklerdi).
            foreach ($layers as &$layer) {
                $layer[2] = false;
            }
            unset($layer);
        }

        /*
         * ---- B3 KAPANIŞI: SplFixedArray tampon ----------------------------
         * Uc tampon modeli olculdu (ayri surec probe, workspace/
         * g3_b3_models.php, 13.11, n=50k): pair-buffer (oge basi native
         * [key,value] dizisi) 20 MB; SoA (iki native list) 14 MB; SPL
         * (SplFixedArray key+deger) 10 MB. Kazanan SPL: sabit boyutlu
         * contiguous slot dizisi, hash-bucket yuku YOK (16 B/slot). Kalici
         * ders: "native array hafiftir" varsayimi PHP'de DOGRU DEGIL -
         * sabit boyutlu tamponlarda SplFixedArray once secenektir (Aday A/B
         * olcumu). Buyume: 2x kapasite (setSize korur),
         * sonlama gercek sayiya sabitlenir. map NATIF kalir: usort yalniz
         * native array siralar (probe SPL 90 ms / map native).
         */
        $capacity = 8;
        /** @var SplFixedArray<mixed> $entryKeys */
        $entryKeys = new SplFixedArray($capacity);
        /** @var SplFixedArray<mixed> $entryValues */
        $entryValues = new SplFixedArray($capacity);
        $count = 0;
        foreach ($this->childIterable as $k => $v) {
            if ($count === $capacity) {
                $capacity *= 2;
                $entryKeys->setSize($capacity);
                $entryValues->setSize($capacity);
            }
            $entryKeys[$count] = $k;
            $entryValues[$count] = $v;
            $count++;
        }
        if ($count === 0) {
            // ESKI IterableSorter::sort() `count <= 0` icin bos dizi
            // dondururdu; generator govdesinde erken cikis = bos akis.
            return;
        }
        if ($capacity !== $count) {
            $entryKeys->setSize($count);
            $entryValues->setSize($count);
        }

        /*
         * ANAHTARLAR ONEHDEN (katman basina 0..n-1). Semantik ESKI
         * IterableSorter::computeKeys ile BIREBIR: selector YOKSA degerin
         * kendisi, VARSA $selector($deger, $anahtar).
         * 
         * HIBRIT MODEL (B3 probe devami, g3_b3_hybrid.php): layerKeys
         * NATIF dizi - sicak karsilastirma dongusu native okur (SPL okuma
         * maliyeti usort icinde O(n log n) kez odenmez); tampon (entry*)
         * SPL'de kalir (bellek). Olcum: hibrit 84,9 ms / 12 MB (pair 92,7 /
         * 20; soa 85,0 / 14; saf spl 90,2 / 10) - hiz + bellek dengesi.
         * 
         * NEDEN ONEHDEN: selector karsilastirma icinde cagrilmazsa cagri
         * sayisi O(n log n)'den O(n)'e duser. Olculdu (n=20000, 2 katman):
         * onceden 40 000 selector cagrisi, karsilastirma icinde 1 104 216.
         */
        $keySets = [];
        foreach ($layers as [$selector, $comp, $desc]) {
            $layerKeys = [];
            if ($selector === null) {
                for ($i = 0; $i < $count; $i++) {
                    $layerKeys[$i] = $entryValues[$i];
                }
            } else {
                for ($i = 0; $i < $count; $i++) {
                    $layerKeys[$i] = $selector($entryValues[$i], $entryKeys[$i]);
                }
            }
            $keySets[] = [$layerKeys, $comp, $desc];
        }

        /*
         * KARSILASTIRMA: soldan sag oncelik. Ilk sifir-olmayan sonuc kazanir
         * ve `descending` YALNIZ o katmana uygulanir (esitlikte sonraki
         * katmana gecilir) - ESKI compareKeys semantigi. (allDesc yolunda
         * tum $desc'ler false'a cevrilmisti; yon trick'e devredildi.)
         * 
         * SON HALKA tie-break: karsilastirmayi TOTAL ORDER yapar, sonuc
         * siralama algoritmasindan BAGIMSIZ deterministik kalir (stabilite
         * sozlesmesinin gercek garantisi). Normal yolda $i1-$i2 (giris
         * sirasi korunur); allDesc yolunda $i2-$i1 - cikis ters alinacagi
         * icin ters-tie, stabil azalan sonucun giris-sira tie'sina donusur
         * (B1 kimliginin tie ayagi).
         */
        $depth = count($keySets);
        $map   = range(0, $count - 1);
        usort($map, static function (int $i1, int $i2) use ($keySets, $depth, $allDesc): int {
            for ($l = 0; $l < $depth; $l++) {
                [$layerKeys, $comp, $desc] = $keySets[$l];
                $c = $comp($layerKeys[$i1], $layerKeys[$i2]);
                if ($c !== 0) {
                    return $desc ? -$c : $c;
                }
            }
            return $allDesc ? $i2 - $i1 : $i1 - $i2;
        });

        if ($allDesc) {
            for ($i = $count - 1; $i >= 0; $i--) {
                $cur = $map[$i];
                yield $entryKeys[$cur] => $entryValues[$cur];
            }
            return;
        }
        for ($i = 0; $i < $count; $i++) {
            $cur = $map[$i];
            yield $entryKeys[$cur] => $entryValues[$cur];
        }
    }

    #endregion IteratorAggregate

    #region chain

    #[\Override]
    public function findCount(): ?int
    {
        return $this->inheritCount();
    }

    #endregion chain
}
