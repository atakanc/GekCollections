<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Iterators\ReversedCopyInterface;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, TValue>
 */
class ReverseIterator implements OuterIterator
{

    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $iterator;

    protected ?Iterator $tempIterator = null;

    #endregion fields

    #region ctor

    /**
     * ReverseIterator constructor.
     * @param Iterator<TKey, TValue> $iterator
     */
    public function __construct(Iterator $iterator)
    {
        $this->iterator = $iterator;
    }

    #endregion ctor

    #region utils

    /**
     * F.23 D-b (madde 62 kardes-motor taramasi): tampon dalindaki `foreach`
     * KALDIRILDI, yerine acik rewind + while-valid geldi (Union/TakeLast
     * kalibi). Iki sebep:
     *
     * 1. `foreach` govde icerisinde GIZLI bir rewind denemesiydi. Kaynak
     *    generator bir kez tuketildiyse bu rewind "Cannot traverse an
     *    already closed generator" firlatiyordu (kesif R1/R2: motor ornegi
     *    2x rewind). Acik rewind ayni durumda kütüphanenin tek-tuketim
     *    semantigina uygun `Throwable` atar (Stack
     *    testGeneratorSingleConsumption emsali) — sessiz bos akas DEGIL.
     * 2. Desen birligi: UnionIterator/UnionByIterator/TakeLastIterator/
     *    SkipLastIterator hepsi kaynagi acik rewind + while-valid ile
     *    tuketir; ReverseIterator desenin tek sapmasiydi.
     *
     * Kopya dali (ReversedCopyInterface) desen disi KALIR: reversedCopy()
     * kaynagi hic tuketmez, her cagrida taze bagimsiz akas uretir — kaynak
     * rewind'i gerekmez (ve gereksiz yere tuketirdi).
     *
     * @return Iterator<TKey, TValue>
     */
    protected function createTempIterator():Iterator{
        if($this->iterator instanceof ReversedCopyInterface){
            return $this->iterator->reversedCopy();
        }
        $this->iterator->rewind();
        $itr = new KvpArrayIterator();
        while ($this->iterator->valid()){
            $itr->addKeyValue($this->iterator->key(), $this->iterator->current());
            $this->iterator->next();
        }
        return $itr->reversedCopy();
    }

    #endregion utils

    #region OuterIterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return mixed Can return any type.
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->tempIterator->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->tempIterator->next();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->tempIterator->key();
    }

    /**
     * Checks if current position is valid
     * @link https://php.net/manual/en/iterator.valid.php
     * @return bool The return value will be casted to boolean and then evaluated.
     * Returns true on success or false on failure.
     */
    #[\Override]
    public function valid(): bool
    {
        return $this->tempIterator->valid();
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->tempIterator = null;
        $this->tempIterator = $this->createTempIterator();
        // F.21-2 bug duzeltmesi (KORUNDU): uretilen gecici iterator'a rewind
        // CAGRILMIYORDI. `reversedCopy()` daima generator dondurur
        // (KvpArrayIterator::createReversed); rewind ilk turemeye esdegerdir
        // ve cagrilmazsa akis bos donerdi. (F.23 D-b notu: F.21-2 donemindeki
        // "sinif-iterator" dali LinkedListIterator ile birlikte kalkti;
        // buradaki rewind artik yalniz generator tamponu icin ZORUNLU.)
        $this->tempIterator->rewind();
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