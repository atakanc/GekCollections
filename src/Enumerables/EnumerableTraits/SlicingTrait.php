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
 * Slicing operators (trait split).
 *
 * @template TValue The type of the elements flowing through the stream
 *                  (declared by the using class).
 */
/*
 * Gelistirici anlatti — SlicingTrait (Türkçe).
 *
 * KOPYA NOTU: govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * SAYIM KANALI: motor findCount() sozlesmesi calisir (take/takeLast =
 * min(child,n), skip/skipLast = max(child-n,0), limit/chunk = gercek uzunluk;
 * kosullu olanlar (takeWhile/skipWhile/takeUntil/skipUntil) notr).
 */
trait SlicingTrait
{
    /**
     * Returns the specified number of contiguous elements from the start of
     * the sequence.
     *
     * @param int $count The number of elements to return.
     * @return EnumerableInterface<TValue> An enumerable containing the
     *         specified number of elements from the start of the source.
     */
    #[\Override]
    public function take(int $count): EnumerableInterface
    {
        /*
         * sayim devri deriveCount [take,n] ->
         * TakeIterator::findCount() = min(child, n). Motor negatif n icin 0
         * bilir (ESKI deriveCount muhafazakar null donerdi) — K1 kilidi:
         * testTakeNegativeCountIsZeroAndKnown.
         */
        return $this->newEnumerable(new TakeIterator($this->iterable, $count));
    }

    /**
     * Returns a new enumerable containing the specified number of elements
     * from the end of the source.
     *
     * @param int $count The number of elements to take from the end.
     * @return EnumerableInterface<TValue> An enumerable containing the
     *         specified number of elements from the end of the source.
     */
    #[\Override]
    public function takeLast(int $count): EnumerableInterface
    {
        // TakeLastIterator::findCount() = min(child, n),

        // negatif n -> 0 (K-B). B4 seekable hizli yolu + yeni dizi dilimi
        // motorun icinde; dizi artik sarmalanmadan motora ulasiyor.
        return $this->newEnumerable(new TakeLastIterator($this->iterable, $count));
    }

    /**
     * Returns elements from the sequence as long as the specified condition
     * holds.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function takeWhile(callable $whereFn): EnumerableInterface
    {
        // kosullu kesme — sayim notr (motor findCount
        // override ETMEZ), ESKI COUNT_NONE ile parite.
        return $this->newEnumerable(new TakeWhileIterator($this->iterable, $whereFn));
    }

    /**
     * Takes elements until the specified condition holds (the negation of
     * takeWhile).
     *
     * `takeUntil(fn) == takeWhile(not fn)`. The same TakeWhileIterator
     * engine is used with a negation wrapper; a separate engine would be
     * unnecessary. The first-element-edge semantics are identical to
     * takeWhile. Callable two-parameter contract: ($value, $key).
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function takeUntil(callable $whereFn): EnumerableInterface
    {
        // ayni motor, negasyon sarmalayicisi.
        return $this->newEnumerable(new TakeWhileIterator(
            $this->iterable,
            static fn(mixed $v, mixed $k): bool => !$whereFn($v, $k)
        ));
    }

    /**
     * Bypasses the specified number of elements and then returns the
     * remaining elements.
     *
     * @param int $count The number of elements to skip before returning
     *        the remaining ones.
     * @return EnumerableInterface<TValue> An enumerable containing the
     *         elements that follow the specified count in the source.
     */
    #[\Override]
    public function skip(int $count): EnumerableInterface
    {
        // sayim devri deriveCount [skip,n] ->
        // SkipIterator::findCount() = max(child - n, 0). Motor negatif n icin
        // tam sayim bilir (skip(-1) == skip(0)); ESKI deriveCount null donerdi.
        return $this->newEnumerable(new SkipIterator($this->iterable, $count));
    }

    /**
     * Returns elements from the source with the specified number of elements
     * from the end bypassed.
     *
     * @param int $count The number of elements to remove from the end.
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function skipLast(int $count): EnumerableInterface
    {
        // SkipLastIterator::findCount() = max(child - n, 0);
        // negatif n -> child sayimi (K-B).
        return $this->newEnumerable(new SkipLastIterator($this->iterable, $count));
    }

    /**
     * Bypasses elements from the sequence as long as the specified condition
     * holds, then returns the remaining elements.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function skipWhile(callable $whereFn): EnumerableInterface
    {
        // kosullu atlama — sayim notr (parite).
        return $this->newEnumerable(new SkipWhileIterator($this->iterable, $whereFn));
    }

    /**
     * Bypasses elements until the specified condition holds; after that it
     * no longer skips (the negation of skipWhile).
     *
     * `skipUntil(fn) == skipWhile(not fn)`. The same SkipWhileIterator
     * engine is used with a negation wrapper. Callable two-parameter
     * contract: ($value, $key).
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function skipUntil(callable $whereFn): EnumerableInterface
    {
        // ayni motor, negasyon sarmalayicisi.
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
        // + KAZANIM: ESKI derive'da limit icin kural
        // yoktu (COUNT_NONE) → sayim kisayolu KAPALIDI. Motor araligin gercek
        // uzunlugunu bilir: LimitIterator::findCount().
        return $this->newEnumerable(new LimitIterator($this->iterable, $skip, $take));
    }

    /**
     * Splits the elements of a sequence into chunks of the specified size
     * (at most `$size`).
     *
     * @param int                                                      $size        The maximum chunk size.
     * @param (callable(EnumerableInterface<TValue>, int): mixed)|null $keySelector Chunk key factory; null -> chunk index (0,1,...).
     * @return EnumerableInterface<TValue> An enumerable of the source split into chunks of the given size.
     * @throws ArgumentOutOfRangeException when $size is less than 1
     */
    #[\Override]
    public function chunk(int $size, ?callable $keySelector = null): EnumerableInterface
    {
        /*
         * Eager dogrulama paritesi: ChunkIterator ctor'u $size < 1 i
         * FIRLATIR. Fabrika tembel oldugundan kural, zincir kurulumunda
         * ayni kaynaktan (ctor) azalir — mesaj/bir kaynak, zamanlama eski.
         * eager dogrulama ayri satir GEREKTIRMEZ —
         * motor artik dogrudan (tembel fabrika ICEINDE DEGIL) kuruluyor, ctor
         * $size < 1 i ayni anda ve ayni kaynaktan FIRLATIR (mesaj/zamanlama
         * paritesi). KAZANIM: ChunkIterator::findCount() = ceil(child/size)
         * (ESKI derive'da kural yoktu → sayim kisayolu kapaliydi).
         */
        return $this->newEnumerable(new ChunkIterator($this->iterable, $size, false, $keySelector));
    }
}
