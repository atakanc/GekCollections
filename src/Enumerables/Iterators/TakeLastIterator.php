<?php

namespace Gek\Collections\Enumerables\Iterators;

use Countable;
use Gek\Collections\Iterators\ReversedCopyInterface;
use EmptyIterator;
use Iterator;
use OuterIterator;
use SeekableIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class TakeLastIterator implements OuterIterator
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    protected int $count;

    protected ?Iterator $temoIterator = null;

    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $iterator
     * @param int $count
     */
    public function __construct(Iterator $iterator, int $count)
    {
        $this->iterator = $iterator;
        $this->count = $count;
    }

    #endregion ctor

    #region methods

    /**
     * @return int
     */
    public function getTakeCount():int{
        return $this->count;
    }

    #endregion methods

    #region utils

    /**
     * Kaynağın son $this->count öğesini döndüren bir Iterator üretir.
     *
     * ÖNEMLİ: Bu metod yield İÇERMEZ. Eskiden hem `yield` hem de `return
     * $iterator` içeriyordu; PHP'de gövdesinde yield bulunan bir metot her
     * durumda Generator döndürür, icten yapılan `return` değeri dışarı akmaz.
     * Bu yüzden "kaynak zaten kısa" ve "Countable ama pos<=0" dalları foreach
     * için BOŞ görünüyordu (örn. takeLast(5) of [1,2,3] -> [] üretirdi).
     * Tüm " Iterator dondur" dalları artık gerçek Iterator döndürüyor,
     * akis gereken yerler ayri generator metoduna (yieldFromCurrent) taşındı.
     *
     * @return Iterator
     */
    protected function createTempIterator():Iterator{
        if($this->count <= 0){
            return new EmptyIterator();
        }

        if($this->iterator instanceof Countable){
            // Alinmasi gereken ilk index: count - take (0'in altina inmez).
            $pos = $this->iterator->count() - $this->count;
            if($pos <= 0){
                // Tum kaynak alinacak; ayni iterator'i oldugu gibi dondur.
                return $this->iterator;
            }
            if($this->iterator instanceof SeekableIterator){
                // seek() mutlak konuma gidir; onceki halde seek($pos - 1)
                // bir fazla (off-by-one) ogelik dilim uretiyordu.
                $this->iterator->seek($pos);
                return $this->yieldFromCurrent();
            }
        }

        if($this->iterator instanceof ReversedCopyInterface){
            $bufer = new KvpArrayIterator();

            $reversed = $this->iterator->reversedCopy();
            $i = 0;
            foreach ($reversed as $k => $v){
                if($i >= $this->count){
                    break;
                }
                $bufer->addKeyValue($k,$v);
                $i++;
            }
            return $bufer->reversedCopy();
        }

        // F.22 E-2 (madde 62 motor-kardesti dersi): `foreach` KALDIRILDI.
        // rewind() bu noktada `$this->iterator`'i zaten rewind etti; generator
        // kaynagi bos ise o rewind onu KAPATTI — `foreach` ikinci bir rewind
        // denemesiyle "Cannot traverse an already closed generator" firlatiyordu
        // (latent bug: E-1 `5cc086d` Dict/HS'yi generator yaptigindan beri bos
        // Dict/HS -> takeLast -> toArray ayni hatayi veriyordu; E-2 ArrayList'i
        // generator yapinca gorunur oldu). Mevcut konumdan tukeren while-
        // valid-next deseni (yieldFromCurrent ile ayni kalip) rewind'i tekrar
        // denemez; bos kaynak EmptyIterator'a duser.
        $bufer = new KvpArrayIterator();
        while ($this->iterator->valid()){
            $bufer->addKeyValue($this->iterator->key(), $this->iterator->current());
            $this->iterator->next();
        }
        if($bufer->count() === 0){
            return new EmptyIterator();
        }
        // onceki halde "- 1" oldugu icin bir fazla ogelik dilim aliniyordu
        // (takeLast(2) of [1,2,3,4] -> [2,3,4] donduruyordu).
        $pos = max(0, $bufer->count() - $this->count);
        $bufer->seek($pos);
        return $bufer;

    }

    /**
     * O anki konumdan itibaren iç iterator'ü sonuna kadar akıtır.
     * createTempIterator()'dan ayrı bir generator olmalı ki dışarı Iterator
     * olarak akmayabilsin.
     *
     * @return Iterator
     */
    protected function yieldFromCurrent():Iterator{
        while ($this->iterator->valid()){
            yield $this->iterator->key() => $this->iterator->current();
            $this->iterator->next();
        }
    }

    #endregion utils

    #region OuterIterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return  mixed Can return any type.
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->temoIterator?->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->temoIterator?->next();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->temoIterator?->key();
    }

    /**
     * Checks if current position is valid
     * @link https://php.net/manual/en/iterator.valid.php
     * @return bool The return value will be casted to boolean or false on failure.
     */
    #[\Override]
    public function valid(): bool
    {
        return (bool) $this->temoIterator?->valid();
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->iterator->rewind();
        $this->temoIterator = $this->createTempIterator();
    }

    /**
     * Returns the inner iterator for the current entry.
     * @link https://php.net/manual/en/outeriterator.getinneriterator.php
     * @return Iterator|null The inner iterator for the current entry.
     */
    #[\Override]
    public function getInnerIterator(): ?Iterator
    {
        return $this->iterator;
    }

    #endregion OuterIterator

}
