<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Iterator;
use IteratorAggregate;
use IteratorIterator;
use Traversable;

/**
 * Karsilikli ogeleri ESLER: birinci akisin n. elemani ile ikinci (ve
 * ucuncu) akisin n. elemani tek kayitta toplanir.
 *
 * SOZLESME:
 *  - En KISA akis durdurur; uzun akisin fazlasi yok sayilir.
 *  - Anahtarlar DUSER, sifirdan yeniden indekslenir (0,1,2...).
 *  - WITHOUT resultSelector the element is an `[a, b]` (or `[a, b, c]`)
 *    array.
 *  - WITH resultSelector its result is the element; the signature is
 *    `($a, $b)` or `($a, $b, $c)` depending on the stream count. This is
 *    the DELIBERATE exception to the library's single-stream callable rule:
 *    zip is not a single stream but a pairwise correlation, so the "value"
 *    concept is multi.
 *
 * AKISLAR ARASI BAGIMLILIK YOKTUR: her eleman kendi konumundaki karsiligiyla
 * eslesir; bu yuzden `findCount` = en kisa akisin boyutu (ikisi de
 * sayilabiliyorsa).
 *
 * YON-BAGIMLIDIR: reversed() override EDILMEZ (varsayilan null). Iki-akisli
 * motor kurali: ikinci akisi da ters cevremeden child'i ters cevmek YANLIS
 * es uretir (birinci akisin son elemani ikinci akisin ilk elemanina esler).
 *
 * DURUM TASIMAZ: her getIterator() cagrisinda akislar sifirdan sarilir;
 * motor ornegi birden fazla kez okunabilir (kaynaklarin kendisi tekrar
 * gezilebilir oldugu surece).
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, mixed>
 */
final class ZipIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var iterable<mixed, mixed> */
    protected iterable $second;

    /** @var iterable<mixed, mixed>|null */
    protected ?iterable $third;

    /** @var (callable(mixed, mixed, mixed): mixed)|null */
    protected $resultSelector;

    #endregion fields

    #region ctor

    /**
     * @param iterable<mixed, mixed>       $first          Birinci akis.
     * @param iterable<mixed, mixed>       $second         Ikinci akis.
     * @param iterable<mixed, mixed>|null  $third          Ucuncu akis (ops.).
     * @param (callable(mixed, mixed, mixed): mixed)|null  $resultSelector
     */
    public function __construct(
        iterable $first,
        iterable $second,
        ?iterable $third = null,
        ?callable $resultSelector = null
    ) {
        $this->setChildIterator($first);
        $this->second = $second;
        $this->third = $third;
        $this->resultSelector = $resultSelector;
    }

    #endregion ctor

    #region chain

    /**
     * Sayim KISAYOLU: zip'in boyutu en kisa akisin boyutudur.
     *
     * Uc akis da sayilabilirse tamsayi doner; biri sayilamiyorsa null
     * (notr cevap — tuketici tam sayar, sonuc yine DOGRU).
     *
     * @return int|null
     */
    #[\Override]
    public function findCount(): ?int
    {
        $sources = [$this->childIterable, $this->second];
        if ($this->third !== null) {
            $sources[] = $this->third;
        }

        $sizes = [];
        foreach ($sources as $source) {
            // K-N: sourceCount — zincir dugumu sayimini de alir.
            $c = self::sourceCount($source);
            if ($c === null) {
                return null;
            }
            $sizes[] = $c;
        }

        return min($sizes);
    }

    #endregion chain

    #region iteration

    /**
     * @return Traversable<int, mixed>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $a = self::toIterator($this->childIterable);
        $b = self::toIterator($this->second);

        if ($this->third === null) {
            yield from $this->pair($a, $b);
            return;
        }

        yield from $this->triple($a, $b, self::toIterator($this->third));
    }

    #endregion iteration

    #region utils

    /**
     * @param Iterator<mixed, mixed> $a
     * @param Iterator<mixed, mixed> $b
     * @return Traversable<int, mixed>
     */
    private function pair(Iterator $a, Iterator $b): Traversable
    {
        $selector = $this->resultSelector;
        $index = 0;

        for ($a->rewind(), $b->rewind(); $a->valid() && $b->valid(); $a->next(), $b->next()) {
            yield $index++ => $selector === null
                ? [$a->current(), $b->current()]
                : $selector($a->current(), $b->current(), null);
        }
    }

    /**
     * @param Iterator<mixed, mixed> $a
     * @param Iterator<mixed, mixed> $b
     * @param Iterator<mixed, mixed> $c
     * @return Traversable<int, mixed>
     */
    private function triple(Iterator $a, Iterator $b, Iterator $c): Traversable
    {
        $selector = $this->resultSelector;
        $index = 0;

        for (
            $a->rewind(), $b->rewind(), $c->rewind();
            $a->valid() && $b->valid() && $c->valid();
            $a->next(), $b->next(), $c->next()
        ) {
            yield $index++ => $selector === null
                ? [$a->current(), $b->current(), $c->current()]
                : $selector($a->current(), $b->current(), $c->current());
        }
    }

    /**
     * Herhangi bir girdiyi Iterator'a cevirir.
     *
     * getIterator() GOVDESINDEN cagrilir; boylece her gezinti akislari
     * bastan sarar. Eski OuterIterator hali rewind()'i disarida yapiyordu,
     * bu da bos generator kaynakta "already closed generator" hatasi
     * uretebiliyordu.
     *
     * @param iterable<array-key, mixed> $source
     * @return Iterator<array-key, mixed>
     */
    /** @param iterable<array-key, mixed> $source */
    /**
     * @param iterable<array-key, mixed> $source
     */
    private static function toIterator(iterable $source): Iterator
    {
        if ($source instanceof Iterator) {
            return $source;
        }
        if ($source instanceof IteratorAggregate) {
            return new IteratorIterator($source);
        }

        /** @var array<mixed, mixed> $source */
        return new \ArrayIterator($source);
    }

    #endregion utils
}
