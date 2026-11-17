<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Enumerables\Iterators\ChunkIterator;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Iterators\LimitIterator;
use Gek\Collections\Enumerables\Iterators\SkipIterator;
use Gek\Collections\Enumerables\Iterators\SkipLastIterator;
use Gek\Collections\Enumerables\Iterators\SkipWhileIterator;
use Gek\Collections\Enumerables\Iterators\TakeIterator;
use Gek\Collections\Enumerables\Iterators\TakeLastIterator;
use Gek\Collections\Enumerables\Iterators\TakeWhileIterator;

/**
 * Dilimleme (slicing) operatorleri (F.27-G6c-3d-1 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * SAYIM KANALI: motor findCount() sozlesmesi calisir (take/takeLast =
 * min(child,n), skip/skipLast = max(child-n,0), limit/chunk = gercek uzunluk;
 * kosullu olanlar (takeWhile/skipWhile/takeUntil/skipUntil) notr).
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait SlicingTrait
{
    /**
     * Bir dizinin başlangıcından itibaren belirtilen sayıda bitişik öğeyi döndürür.
     *
     * @param int $count Döndürülecek öğelerin sayısı.
     * @return EnumerableInterface<TValue> Giriş dizisinin başlangıcından itibaren belirtilen sayıda öğeyi içeren bir \Gek\Collections\Enumerables\Enumerable
     */
    #[\Override]
    public function take(int $count): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu: sayim devri deriveCount [take,n] ->
        // TakeIterator::findCount() = min(child, n). Motor negatif n icin 0
        // bilir (ESKI deriveCount muhafazakar null donerdi) — K1 kilidi:
        // testTakeNegativeCountIsZeroAndKnown.
        return $this->newEnumerable(new TakeIterator($this->iterable, $count));
    }

    /**
     * Kaynağın sonundan belirtilen sayıda öğeleri içeren yeni bir \Gek\Collections\Enumerables\Enumerable döndürür.
     *
     * @param int $count Koleksiyonun sonundan alınacak öğe sayısı.
     * @return EnumerableInterface<TValue> Kaynak dizinin sonundan belirtilen sayıda  öğelerini içeren yeni bir \Gek\Collections\Enumerables\Enumerable.
     */
    #[\Override]
    public function takeLast(int $count): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu: TakeLastIterator::findCount() = min(child, n),

        // negatif n -> 0 (K-B). B4 seekable hizli yolu + yeni dizi dilimi
        // motorun icinde; dizi artik sarmalanmadan motora ulasiyor.
        return $this->newEnumerable(new TakeLastIterator($this->iterable, $count));
    }

    /**
     * Belirtilen koşul doğru olduğu sürece bir diziden öğeler döndürür.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function takeWhile(callable $whereFn): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu: kosullu kesme — sayim notr (motor findCount
        // override ETMEZ), ESKI COUNT_NONE ile parite.
        return $this->newEnumerable(new TakeWhileIterator($this->iterable, $whereFn));
    }

    /**
     * Kosul DOGRU OLANA KADAR alir (takeWhile'in negasyonu).
     *
     * F.27-G2b yeni yuzeyi: `takeUntil(fn) == takeWhile(not fn)`. Ayni
     * TakeWhileIterator motoru negasyon sarmalayicisiyla kullanilir; ayri
     * motor gereksiz. Ilk-oge-esik semantigi takeWhile ile birebirdir.
     * Callable 2-parametre sozlesmesi: ($value, $key) (DECISIONS 2.28 m1).
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function takeUntil(callable $whereFn): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu: ayni motor, negasyon sarmalayicisi.
        return $this->newEnumerable(new TakeWhileIterator(
            $this->iterable,
            static fn(mixed $v, mixed $k): bool => !$whereFn($v, $k)
        ));
    }

    /**
     * Bir dizideki belirli sayıda öğeyi atlar ve ardından kalan öğeleri döndürür.
     *
     * @param int $count Kalan öğeler döndürülmeden önce atlanacak öğe sayısı.
     * @return EnumerableInterface<TValue> Girdi dizisinde belirtilen "count"tan sonra oluşan öğeleri içeren bir \Gek\Collections\Enumerables\Enumerable.
     */
    #[\Override]
    public function skip(int $count): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu: sayim devri deriveCount [skip,n] ->
        // SkipIterator::findCount() = max(child - n, 0). Motor negatif n icin
        // tam sayim bilir (skip(-1) == skip(0)); ESKI deriveCount null donerdi.
        return $this->newEnumerable(new SkipIterator($this->iterable, $count));
    }

    /**
     * Kaynak koleksiyonun sonundan belirtilen sayı kadar öğeleri atlanmış olarak kaynaktan öğeleri içeren yeni bir dizi döndürür.
     *
     * @param int $count Koleksiyonun sonundan çıkarılacak öğelerin sayısı.
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function skipLast(int $count): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu: SkipLastIterator::findCount() = max(child - n, 0);
        // negatif n -> child sayimi (K-B).
        return $this->newEnumerable(new SkipLastIterator($this->iterable, $count));
    }

    /**
     * Belirtilen koşul doğru olduğu sürece bir dizideki öğeleri atlar ve ardından kalan öğeleri döndürür.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function skipWhile(callable $whereFn): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu: kosullu atlama — sayim notr (parite).
        return $this->newEnumerable(new SkipWhileIterator($this->iterable, $whereFn));
    }

    /**
     * Kosul DOGRU OLANA KADAR atlar; gectikten sonra bir daha atmaz
     * (skipWhile'in negasyonu).
     *
     * F.27-G2b yeni yuzeyi: `skipUntil(fn) == skipWhile(not fn)`. Ayni
     * SkipWhileIterator motoru negasyon sarmalayicisiyla kullanilir.
     * Callable 2-parametre sozlesmesi: ($value, $key) (DECISIONS 2.28 m1).
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function skipUntil(callable $whereFn): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu: ayni motor, negasyon sarmalayicisi.
        return $this->newEnumerable(new SkipWhileIterator(
            $this->iterable,
            static fn(mixed $v, mixed $k): bool => !$whereFn($v, $k)
        ));
    }

    /**
     * @param int $skip
     * @param int $take
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function limit(int $skip, int $take = -1): EnumerableInterface
    {
        // F.27-G6c-3b govde gocu + KAZANIM: ESKI derive'da limit icin kural
        // yoktu (COUNT_NONE) → sayim kisayolu KAPALIDI. Motor araligin gercek
        // uzunlugunu bilir: LimitIterator::findCount().
        return $this->newEnumerable(new LimitIterator($this->iterable, $skip, $take));
    }

    /**
     * Bir dizinin öğelerini en fazla verilen boyutta ( $size ) olacak şekilde parçalara ayırır
     *
     * F.27-G2b imza genislemesi: parca anahtari ureteci ($keySelector)
     * eklendi (DECISIONS 2.28 madde 1: keySelector dogal imzasinda
     * ($chunk, $index) alir). Parca ici anahtarlar DUSER (her parca
     * 0,1,... reindex; ESKI davranis kilidi).
     *
     * @param int                                                      $size        Her parçanın maksimum boyutu.
     * @param (callable(EnumerableInterface<TValue>, int): mixed)|null $keySelector Parca anahtari ureteci; null -> parca indeksi (0,1,...).
     * @return EnumerableInterface<TValue> Giriş dizisinin boyut parçalarına bölünmüş öğelerini içeren bir iterable.
     * @throws ArgumentOutOfRangeException $size değeri 1^in altında olduğunda
     */
    #[\Override]
    public function chunk(int $size, ?callable $keySelector = null): EnumerableInterface
    {
        // Eager dogrulama paritesi: ChunkIterator ctor'u $size < 1 i
        // FIRLATIR. Fabrika tembel oldugundan kural, zincir kurulumunda
        // ayni kaynaktan (ctor) azalir — mesaj/bir kaynak, zamanlama eski.
        // F.27-G6c-3b govde gocu: eager dogrulama ayri satir GEREKTIRMEZ —
        // motor artik dogrudan (tembel fabrika ICEINDE DEGIL) kuruluyor, ctor
        // $size < 1 i ayni anda ve ayni kaynaktan FIRLATIR (mesaj/zamanlama
        // paritesi). KAZANIM: ChunkIterator::findCount() = ceil(child/size)
        // (ESKI derive'da kural yoktu → sayim kisayolu kapaliydi).
        return $this->newEnumerable(new ChunkIterator($this->iterable, $size, false, $keySelector));
    }
}
