<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Enumerables\Iterators\FullJoinIterator;
use Gek\Collections\Enumerables\Iterators\GroupJoinIterator;
use Gek\Collections\Enumerables\Iterators\JoinIterator;
use Gek\Collections\Enumerables\Iterators\LeftJoinIterator;
use Gek\Collections\Enumerables\Iterators\RightJoinIterator;

/**
 * Birlestirme (join) operatorleri (F.27-G6c-3d-3 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * Her tuketimde taze Lookup (durum tasimaz); findCount null, reversed YOK —
 * join YON-BAGIMLI (G5b). fullJoin sirasi: eslesme → eslesmeyen dis →
 * eslesmeyen ic. Lookup::CreateForJoin null-anahtari kavrama-disi birakir
 * (.NET paritesi).
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait JoiningTrait
{
    /**
     * Eşleşen anahtarlara dayalı olarak iki dizinin öğelerini ilişkilendirir. Anahtarları karşılaştırmak için belirtilen bir EqualityComparer kullanılır.
     *
     * F.27-G5b (DECISIONS 2.28 m1): seciciler YALNIZCA ($value, $key) alir;
     * resultSelector ($outer, $inner). KAE: key DUSER. Eslesmeyen dis oge
     * hicbir sey uretmez. Motor durum tasimaz (her tuketimde taze Lookup).
     *
     * @template TKey
     * @template TInner
     * @template TResult
     * @param iterable<TInner> $inner
     * @param (callable(TValue, mixed): TKey) $outerKeySelector
     * @param (callable(TInner, mixed): TKey) $innerKeySelector
     * @param (callable(TValue, TInner): TResult) $resultSelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TResult>
     */
    #[\Override]
    public function join(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // F.27-G6c-3b-4 govde gocu: JoinIterator dogrudan kurulur; ic kaynak
        // HAM iterable (motor her tuketimde taze Lookup — parite). Sayim
        // paritesi: kopru COUNT_NONE → motor findCount null (cardinal carpim
        // sayiyi ongorulemez).
        return $this->newTypedEnumerable(
            new JoinIterator($this->iterable, $inner, $outerKeySelector, $innerKeySelector, $resultSelector, $comparer)
        );
    }

    /**
     * Anahtar eşitliğe dayalı olarak iki dizinin öğelerini ilişkilendirir ve sonuçları gruplandırır. Anahtarları karşılaştırmak için belirtilen bir EqualityComparer kullanılır.
     *
     * F.27-G5b (DECISIONS 2.28 m1): seciciler YALNIZCA ($value, $key) alir;
     * resultSelector ($outer, $grupAkisi). KAE: key DUSER. Her dis oge BIR
     * KEZ uretilir (cardinal carpim YOK); eslesmeyende resultSelector'a BOS
     * akis gecer. Motor durum tasimaz (her tuketimde taze Lookup).
     *
     * @template TKey
     * @template TInner
     * @template TResult
     * @param iterable<TInner> $inner
     * @param (callable(TValue, mixed): TKey) $outerKeySelector
     * @param (callable(TInner, mixed): TKey) $innerKeySelector
     * @param (callable(TValue, iterable<TInner>): TResult) $resultSelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TResult>
     */
    #[\Override]
    public function groupJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        // F.27-G6c-3b-4 govde gocu: GroupJoinIterator dogrudan kurulur; ic
        // kaynak HAM iterable — motor her tuketimde Lookup'u yeniden kurar
        // (generator ic kaynakta ikinci tuketim throw; baseline paritesi).
        // Sayim paritesi: kopru COUNT_NONE → motor findCount null.
        return $this->newTypedEnumerable(
            new GroupJoinIterator($this->iterable, $inner, $outerKeySelector, $innerKeySelector, $resultSelector, $comparer)
        );
    }

    /**
     * Sol join; eslesmeyen dis ogede inner tarafi null; keyler DUSER.
     *
     * F.27-G5b yeni yuzeyi. Eslesme varsa cardinal carpim uygulanir (ic oge
     * basina bir satir); eslesme yoksa TEK satir `resultSelector($outer,
     * null)` uretilir. Sira tamamen outer'in giris sirasidir.
     *
     * @template TKey
     * @template TInner
     * @template TResult
     * @param iterable<TInner> $inner
     * @param (callable(TValue, mixed): TKey) $outerKeySelector
     * @param (callable(TInner, mixed): TKey) $innerKeySelector
     * @param (callable(TValue, TInner|null): TResult) $resultSelector
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TResult>
     */
    #[\Override]
    public function leftJoin(
        iterable $inner,
        callable $outerKeySelector,
        callable $innerKeySelector,
        callable $resultSelector,
        ?EqualityComparerInterface $equalityComparer = null
    ): EnumerableInterface {
        // F.27-G6c-3b-4 govde gocu: LeftJoinIterator dogrudan; ic kaynak ham
        // iterable. Sayim paritesi: COUNT_NONE → findCount null.
        return $this->newTypedEnumerable(
            new LeftJoinIterator($this->iterable, $inner, $outerKeySelector, $innerKeySelector, $resultSelector, $equalityComparer)
        );
    }

    /**
     * Sag join; leftJoin'in rol takasli hali; eslesmeyen ic ogede outer
     * tarafi null; keyler DUSER.
     *
     * F.27-G5b yeni yuzeyi. ROL TAKASI: burada INNER gezilir, OUTER lookup'a
     * yuklenir. resultSelector'un parametre anlamlari DEGISMEZ (outer yine
     * birinci parametre), bu yuzden rightJoin, leftJoin'in argumanlarini ters
     * vererek elde EDILEMEZ. Sira inner'in giris sirasidir.
     *
     * @template TKey
     * @template TInner
     * @template TResult
     * @param iterable<TInner> $inner
     * @param (callable(TValue, mixed): TKey) $outerKeySelector
     * @param (callable(TInner, mixed): TKey) $innerKeySelector
     * @param (callable(TValue|null, TInner): TResult) $resultSelector
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TResult>
     */
    #[\Override]
    public function rightJoin(
        iterable $inner,
        callable $outerKeySelector,
        callable $innerKeySelector,
        callable $resultSelector,
        ?EqualityComparerInterface $equalityComparer = null
    ): EnumerableInterface {
        // F.27-G6c-3b-4 govde gocu: RightJoinIterator dogrudan; ic kaynak ham
        // iterable (ROL TAKASI motorda: lookup outer'dan kurulur, inner
        // gezilir). Sayim paritesi: COUNT_NONE → findCount null.
        return $this->newTypedEnumerable(
            new RightJoinIterator($this->iterable, $inner, $outerKeySelector, $innerKeySelector, $resultSelector, $equalityComparer)
        );
    }

    /**
     * Tam join; her iki tarafta eslesmeyenler null ile korunur; keyler DUSER.
     *
     * F.27-G5b yeni yuzeyi. Iki gecis: once outer probe edilir (eslesenler
     * cardinal carpim, eslesmeyenler `($outer, null)`), sonra HIC eslesmemis
     * inner gruplari `(null, $inner)` olarak eklenir. Sira: once tum outer
     * satirlari, sonra eslesmemis inner satirlari.
     *
     * @template TKey
     * @template TInner
     * @template TResult
     * @param iterable<TInner> $inner
     * @param (callable(TValue, mixed): TKey) $outerKeySelector
     * @param (callable(TInner, mixed): TKey) $innerKeySelector
     * @param (callable(TValue|null, TInner|null): TResult) $resultSelector
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TResult>
     */
    #[\Override]
    public function fullJoin(
        iterable $inner,
        callable $outerKeySelector,
        callable $innerKeySelector,
        callable $resultSelector,
        ?EqualityComparerInterface $equalityComparer = null
    ): EnumerableInterface {
        // F.27-G6c-3b-4 govde gocu: FullJoinIterator dogrudan; ic kaynak ham
        // iterable. Sayim paritesi: COUNT_NONE → findCount null.
        return $this->newTypedEnumerable(
            new FullJoinIterator($this->iterable, $inner, $outerKeySelector, $innerKeySelector, $resultSelector, $equalityComparer)
        );
    }
}
