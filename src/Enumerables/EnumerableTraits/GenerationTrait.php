<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use EmptyIterator;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Iterators\RangeIterator;
use Gek\Collections\Enumerables\Iterators\RepeatIterator;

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
     * Belirli bir aralıkta bir tam sayı dizisi oluşturur.     *
     * @param int $start Dizideki ilk tamsayının değeri.
     * @param int $count Oluşturulacak sıralı tam sayıların sayısı.
     * @return EnumerableInterface<int> Bir dizi sıralı tamsayı içeren bir \Gek\Collections\Enumerables\Enumerable
     * @throws ArgumentOutOfRangeException count0'dan küçükse
     */
    #[\Override]
    public static function range(int $start, int $count): EnumerableInterface
    {
        // RangeIterator artik EnumerableInterface degil (sadece Iterator +
        // AsEnumerableInterface); sozlesmeye uygun Enumerable sarmayicisi dondurulur.
        return new self(new RangeIterator($start, $count));
    }

    /**
     * Tekrarlanan bir değer içeren bir dizi oluşturur.
     *
     * @param mixed $item Tekrarlanacak değer.
     * @param int $count Oluşturulan dizide değerin tekrarlanma sayısı.
     * @return EnumerableInterface<mixed> Yinelenen bir değer içeren bir \Gek\Collections\Enumerables\Enumerable
     * @throws ArgumentOutOfRangeException count0'dan küçükse
     */
    #[\Override]
    public static function repeat(mixed $item, int $count): EnumerableInterface
    {
        return new self(new RepeatIterator($item, $count));
    }
}
