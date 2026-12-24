<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Enumerables\Iterators\CastIterator;
use Gek\Collections\Enumerables\Iterators\DistinctByIterator;
use Gek\Collections\Enumerables\Iterators\DistinctIterator;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Enumerables\Iterators\OfTypeIterator;
use Gek\Collections\Enumerables\Iterators\WhereIterator;

/**
 * Filtreleme + tip secim operatorleri (trait bolunmesi).
 *
 * KOPYA NOTU: trait siniri kopyadaki FilteringTrait'e goz kirpar;
 * govdeler ana repodaki MEVCUT (sozlesme dogru + test kilidi) govdelerin
 * birebir tasimasidir — kopyadan govde ALINMADI.
 *
 * CALLABLE IMZASI: predicate/selector yalnizca ($value, $key) alir (2.28 m1).
 * Key stratejisi: bu gruptaki TUM operatorler key KORUR.
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait FilteringTrait
{
    /**
     * Filters a sequence of values based on a predicate.
     *
     * The predicate takes ($value, $key) only; the old 3rd argument (the
     * stream) was removed (usage measurement 0). The engine is a new chain
     * node (WhereIterator); counting is COUNT_NONE (filtering loses the
     * count), same as before.
     *
     * @param (callable(TValue, mixed): bool) $fn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function where(callable $fn): EnumerableInterface
    {
        // eleme motoru — sayim notr (parite).
        return $this->newEnumerable(new WhereIterator($this->iterable, $fn));
    }

    /**
     * Kosulu saglayan ogeleri DISLER (where'in negasyonu; key korunur).
     *
     * Motor WhereIterator'in
     * rejectMode=true dalidir (iki ayri sinif yerine tek motor + mod bayragi).
     * Yargini YALNIZCA ($value, $key) alir (2.28 m1).
     *
     * @param (callable(TValue, mixed): bool) $predicate
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function reject(callable $predicate): EnumerableInterface
    {
        // Sayim notr (eleme; WhereIterator findCount varsayilan null) +
        // reversed yon-bagimsiz kisayolu motorun kendisinde (parite).
        return $this->newEnumerable(new WhereIterator($this->iterable, $predicate, true));
    }

    /**
     * Filters the elements of a \Gek\Collections\Enumerables\Enumerable
     * according to a specified type.
     *
     * The `string` branch accepts a type-expression: scalar key words
     * (mixed, string, int/integer, float/double, bool/boolean, object,
     * array, iterable, callable, resource, null, true, false) +
     * class/interface/enum names; `"|"` union, `"&"` intersection ("&"
     * binds tighter), `"( )"` grouping, `"?"` nullable syntax ("?int" =
     * "null|int"). Invalid expressions throw `InvalidArgumentException`
     * (e.g. "int||float").
     *
     * NOTE: because the type expression is resolved at runtime, the result
     * type cannot be known statically; the return is
     * `EnumerableInterface<mixed>` (even when a class-string is given,
     * narrowing is done by the consumer).
     *
     * @param string|callable(mixed): bool $typeName
     * @return EnumerableInterface<mixed>
     * @throws \Gek\Collections\Exceptions\InvalidArgumentException $typeName string gecersizse
     */
    #[\Override]
    public function ofType(string|callable $typeName): EnumerableInterface
    {
        /*
         * parser OfTypeIterator icinden TypeExpressionParser'a
         * tasindi (cast strict modu ayni grameri kullanir).
         * motor artik
         * dogrudan kurulur → gecersiz tip ifadesi KURULUMDA atar (ESKI: ilk
         * tuketimde). cast ile simetri + fail-fast; gecerli girdide fark yok.
         */
        return $this->newEnumerable(new OfTypeIterator($this->iterable, $typeName));
    }

    /**
     * Ogeleri hedef tipe zorlar (key korunur).
     *
     * sozlesme gocu (kullanici karari 14.11 — kopya modeli,
     * secenek 2): varsayilan STRICT kontrol; coerce=true ile donusum.
     * ESKI callable hedef + sessiz coerce (intval/strval) KALKTI; ozel
     * donusumun evi select. Hedef, TypeExpressionParser grameri (strict:
     * "int|float", "?int", "Countable&object"; coerce: yalin tip).
     *
     * @param string $type Hedef tip veya tip ifadesi.
     * @param bool   $coerce true = donustur, false = kontrol et.
     * @return EnumerableInterface<mixed>
     * @throws InvalidArgumentException hedef gecersizse, strict modda uyusuz
     *         degerde veya coerce modda tanimsiz hedefte
     */
    #[\Override]
    public function cast(string $type, bool $coerce = false): EnumerableInterface
    {
        /*
         * eager dogrulama ayri satir GEREKTIRMEZ —
         * motor artik dogrudan (tembel fabrika ICEINDE DEGIL) kuruluyor;
         * CastIterator ctor'u gecersiz hedefte ayni mesajla ayni anda atar.
         * Sayim devri COUNT_INHERIT -> CastIterator::findCount() = inheritCount.
         */
        return $this->newEnumerable(new CastIterator($this->iterable, $type, $coerce));
    }

    /**
     * Returns distinct elements from a sequence. Filters out same elements.
     *
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|null $equalityComparer The equality comparer
     * @return EnumerableInterface<TValue> An iterable with the duplicate elements filtered out
     */
    #[\Override]
    public function distinct(?EqualityComparerInterface $equalityComparer = null): EnumerableInterface
    {
        // DistinctIterator dogrudan; sayim notr.
        return $this->newEnumerable(new DistinctIterator($this->iterable, $equalityComparer));
    }

    /**
     * Returns distinct elements from a sequence according to a specified key
     * selector function.
     *
     * @template TKey
     * @param (callable(TValue, mixed, mixed): TKey) $keySelectorFn
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function distinctBy(callable $keySelectorFn, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface
    {
        // DistinctByIterator dogrudan; sayim notr.
        return $this->newEnumerable(new DistinctByIterator($this->iterable, $keySelectorFn, $equalityComparer));
    }
}
