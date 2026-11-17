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
 * Filtreleme + tip secim operatorleri (F.27-G6c-3d-1 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): trait siniri kopyadaki FilteringTrait'e goz kirpar;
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
     * Bir koşul işlevini kullanarak bir değer dizisini filtreler.
     *
     * F.27-G1 (DECISIONS 2.28): yargini YALNIZCA ($value, $key) alir; ESKI
     * 3. arguman (akis) kaldirildi (kullanim olcumu 0). Motor YENI zincir
     * dugumu (chain WhereIterator); sayim COUNT_NONE (eleme sayiyi kaybeder)
     * olarak ESKI ile ayni.
     *
     * @param (callable(TValue, mixed): bool) $fn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function where(callable $fn): EnumerableInterface
    {
        // F.27-G6c-3b-2 govde gocu: eleme motoru — sayim notr (parite).
        return $this->newEnumerable(new WhereIterator($this->iterable, $fn));
    }

    /**
     * Kosulu saglayan ogeleri DISLER (where'in negasyonu; key korunur).
     *
     * F.27-G6c-2c yeni yuzeyi (DECISIONS 2.28 K7). Motor WhereIterator'in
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
     * Belirtilen bir türe göre bir \Gek\Collections\Enumerables\Enumerable öğesinin öğelerini filtreler .
     *
     * `string` dalinda type-expression kabul edilir: skaler anahtar kelimeler
     * (mixed, string, int/integer, float/double, bool/boolean, object, array,
     * iterable, callable, resource, null, true, false) + class/interface/enum
     * adlari; `"|"` birlesim, `"&"` kesim ("&" oncelikli), `"( )"` gruplama,
     * `"?"` nullable sozdusumu ("?int" = "null|int"). Gecersiz ifadeler
     * `InvalidArgumentException` atar (orn. "int||float").
     *
     * Not: Tip ifadesi runtime'da cozuldugunden sonuc turu statik olarak
     * bilinemez; donus `EnumerableInterface<mixed>` dir (class-string iletilse
     * dahi daraltma tuketici tarafindan yapilir).
     *
     * @param string|callable(mixed): bool $typeName
     * @return EnumerableInterface<mixed>
     * @throws \Gek\Collections\Exceptions\InvalidArgumentException $typeName string gecersizse
     */
    #[\Override]
    public function ofType(string|callable $typeName): EnumerableInterface
    {
        // F.27-G6b: parser OfTypeIterator icinden TypeExpressionParser'a
        // tasindi (cast strict modu ayni grameri kullanir).
        // F.27-G6c-3b-2 govde gocu (K-B2, kullanici onayi): motor artik
        // dogrudan kurulur → gecersiz tip ifadesi KURULUMDA atar (ESKI: ilk
        // tuketimde). cast ile simetri + fail-fast; gecerli girdide fark yok.
        return $this->newEnumerable(new OfTypeIterator($this->iterable, $typeName));
    }

    /**
     * Ogeleri hedef tipe zorlar (key korunur).
     *
     * F.27-G6b sozlesme gocu (kullanici karari 14.11 — kopya modeli,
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
        // F.27-G6c-3b-2 govde gocu: eager dogrulama ayri satir GEREKTIRMEZ —
        // motor artik dogrudan (tembel fabrika ICEINDE DEGIL) kuruluyor;
        // CastIterator ctor'u gecersiz hedefte ayni mesajla ayni anda atar.
        // Sayim devri COUNT_INHERIT -> CastIterator::findCount() = inheritCount.
        return $this->newEnumerable(new CastIterator($this->iterable, $type, $coerce));
    }

    /**
     * Dizi içibde farklı öğeleri döndürür. Aynı öğeleri filtreler.
     *
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|null $equalityComparer Değerleri karşılaştırmak için bir EqualityComparer .
     * @return EnumerableInterface<TValue> Tekrar eden öğeleri filtrelenmiş iterable
     */
    #[\Override]
    public function distinct(?EqualityComparerInterface $equalityComparer = null): EnumerableInterface
    {
        // F.27-G6c-3b-3 govde gocu: DistinctIterator dogrudan; sayim notr.
        return $this->newEnumerable(new DistinctIterator($this->iterable, $equalityComparer));
    }

    /**
     * Belirli bir anahtar seçici işlevine göre bir diziden farklı öğeler döndürür.
     *
     * @template TKey
     * @param (callable(TValue, mixed, mixed): TKey) $keySelectorFn
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function distinctBy(callable $keySelectorFn, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface
    {
        // F.27-G6c-3b-3 govde gocu: DistinctByIterator dogrudan; sayim notr.
        return $this->newEnumerable(new DistinctByIterator($this->iterable, $keySelectorFn, $equalityComparer));
    }
}
