<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Exception;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\GroupingInterface;
use Gek\Collections\Enumerables\Contracts\LookupInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Exceptions\NotSupportedException;
use IteratorAggregate;
use SplFixedArray;
use Traversable;

/**
 * `groupBy`/`toLookup` sonucu: anahtar -> Grouping (eleman akisi) sozlugu.
 *
 * (F.27-G5a goc: SplFixedArray hash kovalari + F.5c 63-bit maske KORUNDU;
 * `emptyStream` paylasilan bos akis EKLENDI (KC karari); `applyResultSelector`
 * OLU oldugu icin SILINDI — GroupedIterator artik kendi groupPairs'ini
 * kullaniyor, ders 68. `CreateForJoin` G5b'de devreye girdi: tuketicileri
 * YENI zincir join motorlari (Join/GroupJoin/Left/Right/FullJoinIterator);
 * null anahtarli ic ogeler kavrama ALINMAZ (.NET paritesi, probe G1-G3).)
 *
 * @template TKey
 * @template TValue
 * @implements LookupInterface<TKey, TValue>
 * @implements IteratorAggregate<int, Grouping<TKey, TValue>>
 */
final class Lookup implements LookupInterface, IteratorAggregate
{
    #region fields

    /**
     * Eslesmeyen anahtarlar icin PAYLASILAN bos akis (bkz. offsetGet).
     *
     * NEDEN PAYLASILIR (F.27-G5a, KC karari):
     *  - `Enumerable` DURUMSUZDIR (madde 2.3): olculdu, zincir operatorleri
     *    paylasilan ornegi DEGISTIRMIYOR; herhangi bir operator yeni nesne
     *    uretiyor, kaynak ornek aynen kaliyor.
     *  - groupJoin gibi "her dis oge icin bir grup sor" desenlerinde bos akis
     *    dis akis kadar cok tahsis ediliyor: 200k eslesmeyen outer = 200k
     *    `Enumerable::empty()` tahsisi. Paylasim bu isi O(1)'e indirir.
     *
     * KIMLIK SOZLESMESI (bilincli degisiklik):
     * Paylasimdan once `lk['YOK'] === lk['YOK']` false idiyse simdi true.
     * "Eslenmeyen anahtar taze akis dondurur" diye bir garanti YOKTU ve
     * simdi de TANIMLANMIYOR; buradaki tek garanti bos akistir. ArrayAccess
     * sozlesmesi de kimlik vaat etmez.
     *
     * @var EnumerableInterface<mixed>|null
     */
    private static ?EnumerableInterface $emptyStream = null;

    protected EqualityComparerInterface $comparer;

    /** @var SplFixedArray<Grouping<TKey, TValue>|null> */
    protected SplFixedArray $groupings;

    /** @var Grouping<TKey, TValue>|null */
    protected ?Grouping $lastGrouping = null;

    protected int $count = 0;

    #endregion fields

    #region ctor

    public function __construct(?EqualityComparerInterface $equalityComparer = null)
    {
        if ($equalityComparer === null) {
            $equalityComparer = EqualityComparer::Default();
        }
        $this->comparer = $equalityComparer;
        $this->groupings = new SplFixedArray(7);
    }

    #endregion ctor

    #region methods

    /**
     * Gruplari EKLEME SIRASIYLA, ANAHTARSIZ yayar (PHP 0,1,2... sayaci).
     *
     * ANAHTAR: `yield $g` anahtarsiz oldugu icin PHP sayac uretir; grup
     * anahtari DEGIL (grup anahtari lazimsa `$g->getKey()`). ESKI docblock
     * `Generator<TKey,...>` diyordu — YANLIS idi, olcuyle duzeltildi.
     *
     * @return \Generator<int, Grouping<TKey, TValue>, mixed, void>
     */
    public function iteratorFn(): Traversable
    {
        $g = $this->lastGrouping;
        if ($g != null) {
            do {
                $g = $g->getNext();
                yield $g;
            } while ($g != $this->lastGrouping);
        }
    }

    public function internalGetHashCode(mixed $key): int
    {
        // F.5c (2026-10-01): 31-bit maske -> 63-bit. DefaultEqualityComparer
        // artik 63-bit maskeli dondurdugu icin burada tekrar 31-bit'e kismak,
        // kisa string anahtarli groupby/join'lerde ayni zincir degradasyonunu
        // yeniden dogururdu (ayni anahtar seti tek hash'e dusordu).
        return $key === null ? 0 : ($this->comparer->getHashCodeObject($key) & 0x7FFFFFFFFFFFFFFF);
    }

    /**
     * @return Grouping<TKey, TValue>|null
     */
    public function getGrouping(mixed $key, bool $create): ?Grouping
    {
        $hashCode = $this->internalGetHashCode($key);
        for ($g = $this->groupings[$hashCode % $this->groupings->count()]; $g != null; $g = $g->getHashNext()) {
            if ($g->getHashCode() == $hashCode && $this->comparer->equalsObjects($g->getKey(), $key)) {
                return $g;
            }
        }
        if ($create) {
            if ($this->count === $this->groupings->count()) {
                $this->resize();
            }
            $index = $hashCode % $this->groupings->count();
            /** @var Grouping<TKey, TValue> $g */
            $g = new Grouping();
            $g->setKey($key);
            $g->setHashCode($hashCode);
            $g->setHashNext($this->groupings[$index]);
            $this->groupings[$index] = $g;
            if ($this->lastGrouping === null) {
                $g->setNext($g);
            } else {
                $g->setNext($this->lastGrouping->getNext());
                $this->lastGrouping->setNext($g);
            }
            $this->lastGrouping = $g;
            $this->count++;
            return $g;

        }
        return null;
    }

    /**
     * @return void
     */
    protected function resize(): void
    {
        $newSize = $this->count * 2 + 1;
        $newGroupings = new SplFixedArray($newSize);
        $g = $this->lastGrouping;
        do {
            $g = $g->getNext();
            $index = $g->getHashCode() % $newSize;
            $g->setHashNext($newGroupings[$index]);
            $newGroupings[$index] = $g;

        } while ($g !== $this->lastGrouping);
        $this->groupings = $newGroupings;
    }

    #endregion methods

    #region LookupInterface

    /**
     * Whether a offset exists
     * @link https://php.net/manual/en/arrayaccess.offsetexists.php
     * @param mixed $offset <p>
     * An offset to check for.
     * </p>
     * @return bool true on success or false on failure.
     * </p>
     * <p>
     * The return value will be casted to boolean if non-boolean was returned.
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        return $this->contains($offset);
    }

    /**
     * Offset to retrieve
     * @link https://php.net/manual/en/arrayaccess.offsetget.php
     * @param mixed $offset <p>
     * The offset to check for.
     * </p>
     * @return Grouping<TKey, TValue>|EnumerableInterface<mixed>
     * Eslesen grup; eslesme yoksa PAYLASILAN bos akis (bkz. $emptyStream).
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        $g = $this->getGrouping($offset,false);
        if($g !== null){
            return $g;
        }
        // Eslesme yok: PAYLASILAN bos akis (sozlesme ve olcumler icin
        // $emptyStream alanina bakin).
        return self::$emptyStream ??= Enumerable::empty();
    }

    /**
     * Offset to set
     * @link https://php.net/manual/en/arrayaccess.offsetset.php
     * @param mixed $offset <p>
     * The offset to assign the value.
     * </p>
     * @param \Gek\Collections\Enumerables\Contracts\GroupingInterface<TKey, TValue> $value <p>
     * The value to set.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new NotSupportedException('This collection does not support modification.');
    }

    /**
     * Offset to unset
     * @link https://php.net/manual/en/arrayaccess.offsetunset.php
     * @param mixed $offset <p>
     * The offset to unset.
     * </p>
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
        throw new NotSupportedException('This collection does not support removing elements.');
    }

    /**
     * Count elements of an object
     * @link https://php.net/manual/en/countable.count.php
     * @return int<0,max> The custom count as an integer.
     * <p>
     * The return value is cast to an integer.
     * </p>
     */
    #[\Override]
    public function count(): int
    {
        return $this->count;
    }

    #[\Override]
    public function contains(mixed $key): bool
    {
        return $this->getGrouping($key,false) !== null;
    }

    #endregion LookupInterface

    #region IteratorAggregate

    /**
     * Gruplari EKLEME SIRASIYLA yayar (anahtarsiz — bkz. iteratorFn).
     *
     * @return \Generator<int, Grouping<TKey, TValue>, mixed, void>
     * @throws Exception on failure.
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return $this->iteratorFn();
    }

    #endregion IteratorAggregate

    #region Statics

    /**
     * Kaynagi gruplayarak Lookup uretir (sicak yol fabrikasi).
     *
     * $elementSelector NULL ISE OGE'NIN KENDISI gruba eklenir. Bu dal motorun
     * kendisinde cozulur; cagiranin `fn($i) => $i` kimlik sarmalayicisi
     * gectirmesi gerekmez (F.27-G5a: ESKI GroupedIterator sarmalayicisi kalkti).
     *
     * CALLABLE IMZASI (DECISIONS 2.28 m1): keySelector/elementSelector
     * yalnizca ($value, $key) alir; ESKI 3. parametre (akis) kaldirildi.
     *
     * @template SValue
     * @template SKey
     * @template SElement
     * @param iterable<SValue> $source
     * @param (callable(SValue, mixed): SKey) $keySelector
     * @param (callable(SValue, mixed): SElement)|null $elementSelector
     * @return ($elementSelector is null ? self<SKey, SValue> : self<SKey, SElement>)
     */
    public static function Create(iterable $source,callable $keySelector,?callable $elementSelector = null,?EqualityComparerInterface $comparer = null):self{
        $lookup = new self($comparer);
        foreach ($source as $k => $item){
            $lookup->getGrouping($keySelector($item,$k),true)
                ->add($elementSelector === null ? $item : $elementSelector($item,$k));
        }
        return $lookup;
    }

    /**
     * Join build tarafi: kaynagi gruplar, NULL anahtarli ogeleri lookup'a
     * HIC ALMAZ (join eslesmesi null anahtarla HIC yapilmaz — .NET paritesi;
     * fullJoin bu dalin disidir, bkz. FullJoinIterator sinif notu).
     *
     * CALLABLE IMZASI (DECISIONS 2.28 m1, F.27-G5b KB devri): keySelector
     * yalnizca ($value, $key) alir; ESKI 3. parametre (akis) kaldirildi.
     *
     * @template SValue
     * @param iterable<SValue> $source
     * @param (callable(SValue, mixed): mixed) $keySelector
     * @return self<mixed, SValue>
     */
    public static function CreateForJoin(iterable $source, callable $keySelector, ?EqualityComparerInterface $comparer ):self{
        $lookup = new self($comparer);
        foreach ($source as $k => $item){
            $key = $keySelector($item,$k);
            if($key !== null){
                $lookup->getGrouping($key,true)->add($item);
            }
        }
        return $lookup;
    }

    #endregion Statics

}
