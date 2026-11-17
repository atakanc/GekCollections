<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use EmptyIterator;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Iterators\GeneratorIterator;
use Gek\Collections\Enumerables\Iterators\RangeIterator;
use Gek\Collections\Enumerables\Iterators\RepeatIterator;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;

/**
 * Uretim (generation) statik fabrikalari (F.27-G6c-3d-4 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * STATIK + `new self`: PHP'de trait govdesindeki `self`, trait'i KULLANAN
 * sinifa (Enumerable) baglanir → davranis tasima oncesiyle birebir (etut:
 * g6c3d4_etud.php; OrderedEnumerable bu statikleri override ETMEZ, miras alir).
 * Empty adi G6c-2a'da (K2) camelCase `empty()` olarak normalize edildi
 * (madde 4.5; DECISIONS 2.28 G6c-2 K2).
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait GenerationTrait
{
    /**
     * Bos akis uretir (statik factory). F.27-G6c-2a K2 ad gocu
     * (ESKI sermaye `Empty()` -> `empty()`).
     *
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public static function empty(): EnumerableInterface
    {
        return new self(new EmptyIterator());
    }

    /**
     * Tam sayi araligi uretir (statik factory): $start'tan itibaren $count
     * adet, $step atlamayla.
     *
     * Anahtar KONUM (0..count-1), deger start + konum*step. Lazy uretilir;
     * buyuk araliklar tamponlanmaz. step=1 varsayilani ESKI davranisin
     * birebiridir (parite kilidi); step<0 azalan aralik uretir.
     *
     * OVERFLOW: start + konum*step PHP_INT_MAX'i asarsa sonuc float'a tasir
     * (PHP int→float koersiyonu + E_WARNING). Pratikte erisilemez; sonsuz
     * sayim dongulerinde hata mesajinin kaynagi burasi gorunur.
     *
     * @param int $start Dizideki ilk tamsayının değeri.
     * @param int $count Oluşturulacak sıralı tam sayıların sayısı.
     * @param int $step  Adim (varsayilan 1). 0 olamaz.
     * @return EnumerableInterface<int> Bir dizi sıralı tamsayı içeren bir \Gek\Collections\Enumerables\Enumerable
     * @throws ArgumentOutOfRangeException count 0'dan küçükse veya step 0 ise
     */
    #[\Override]
    public static function range(int $start, int $count, int $step = 1): EnumerableInterface
    {
        // RangeIterator artik CHAIN modeli (F.27-G6c-2b M2): IteratorAggregate
        // + findCount; sozlesmeye uygun Enumerable sarmayicisi dondurulur.
        return new self(new RangeIterator($start, $count, $step));
    }

    /**
     * Tekrarlanan bir değer içeren bir dizi oluşturur.
     *
     * @param mixed $item Tekrarlanacak değer.
     * @param int $count Oluşturulan dizide değerin tekrarlanma sayısı.
     * @return EnumerableInterface<mixed> Yinelenen bir değer içeren bir \Gek\Collections\Enumerables\Enumerable
     * @throws ArgumentOutOfRangeException count 0'dan küçükse
     */
    #[\Override]
    public static function repeat(mixed $item, int $count): EnumerableInterface
    {
        return new self(new RepeatIterator($item, $count));
    }

    /**
     * Sonsuz akis uretir (statik factory; lazy). F.27-G6c-2b yeni yuzeyi
     * (DECISIONS 2.28 G6c-2 K3; kopya sozlesmesi korunur).
     *
     * $generator bir INDEKS-FONKSIYONUDUR: ($index) alir, o indeksin DEGERINI
     * dondurur. Verilmezse $index'in kendisi deger olur (0,1,2,...).
     *
     *   Enumerable::infiniteSequence(fn(int $i) => $i ** 2)->take(4)  -> [0,1,4,9]
     *
     * SONLANDIRMA: akis sonsuzdur; take/takeWhile/where gibi erken-cikisli
     * operatorlerle kirpilmalidir. count()/toArray() gibi tam-tuketim
     * operatorleri sonlanmaz — docblock sozlesmesidir, motor zorlamaz.
     *
     * SAYIM BILINCLI NULL: sonsuz oldugu icin degil, uretimin sayiya bagli
     * olmamasi gerektigi icin (K3). tryGetNonEnumeratedCount false doner.
     *
     * YENIDEN-TUKETILEBILIRLIK: GeneratorIterator FACTORY deseni — her gezinti,
     * sayaci sifirdan baslatan taze generator uretir.
     *
     * SINIR: $index PHP int'idir; ~9.2e18'i asan indekslerde int overflow
     * float'a tasir. Pratikte erisilemez.
     *
     * @param (callable(int): mixed)|null $generator ($index) alir, deger dondurur.
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public static function infiniteSequence(?callable $generator = null): EnumerableInterface
    {
        if ($generator === null) {
            // Varsayilan: indeksin kendisi.
            $generator = static function (int $index): int {
                return $index;
            };
        }

        return new self(new GeneratorIterator(
            static function () use ($generator): \Generator {
                $index = 0;
                while (true) {
                    yield $generator($index);
                    $index++;
                }
            }
        ));
    }
}
