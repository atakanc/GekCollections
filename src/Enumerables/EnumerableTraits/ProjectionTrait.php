<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Iterators\SelectIterator;
use Gek\Collections\Enumerables\Iterators\SelectManyIterator;

/**
 * Donusum (projection) operatorleri (F.27-G6c-3d-1 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * CALLABLE IMZASI: selector yalnizca ($value, $key) alir (2.28 m1).
 * Key stratejisi: select/selectMany anahtari KORUR (motor sozlesmesi).
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait ProjectionTrait
{
    /**
     * Dizinin her bir öğesini yeni bir forma yansıtır.
     *
     * F.27-G1 (DECISIONS 2.28): secici YALNIZCA ($value, $key) alir; ESKI
     * 3. arguman (akis) ve 2. secici (keySelectorFn) kaldirildi (kullanim
     * olcumu 0). Motor YENI zincir dugumu (chain SelectIterator); sayim
     * devri COUNT_INHERIT olarak ESKI ile ayni.
     *
     * @template TSelected
     * @param (callable(TValue, mixed): TSelected) $selectorFn
     * @return EnumerableInterface<TSelected>
     */
    #[\Override]
    public function select(callable $selectorFn): EnumerableInterface
    {
        // F.27-G6c-3b-2 govde gocu: sayim devri COUNT_INHERIT ->
        // SelectIterator::findCount() = inheritCount. Tip-deristiren: TSelected.
        return $this->newTypedEnumerable(new SelectIterator($this->iterable, $selectorFn));
    }

    /**
     * Bir dizinin her öğesini bir IEnumerable<T> olarak yansıtır , elde edilen dizileri tek bir dizi halinde düzleştirir ve buradaki her öğe üzerinde bir sonuç seçici işlevi çağırır.
     *
     * @template TSelected
     * @param (callable(TValue, mixed): iterable<TSelected>) $collectionSelector
     * @return EnumerableInterface<TSelected>
     */
    #[\Override]
    public function selectMany(callable $collectionSelector): EnumerableInterface
    {
        // F.27-G6c-3b-2 govde gocu: SelectManyIterator zincir sozlemesine
        // gecirildi (yeniden-tuketilebilirlik yapisal; OuterIterator +
        // getInnerIterator kalkti). Sayim notr (parite). Tip-deristiren: TSelected.
        return $this->newTypedEnumerable(new SelectManyIterator($this->iterable, $collectionSelector));
    }
}
