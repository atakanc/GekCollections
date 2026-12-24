<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Contracts;

use Countable;
use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\HashSet;
use Gek\Collections\CollectionType;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\LinkedList;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\OrderedSet;
use Gek\Collections\Queue;
use Gek\Collections\SortedDictionary;
use Gek\Collections\SortedSet;
use Gek\Collections\Stack;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use IteratorAggregate;

    /**
 * The stream contract of the LINQ query engine.
 *
 * Chained operators (`where/select/orderBy/...`) return a new
 * `EnumerableInterface`; terminal operators
 * (`toArray/toList/toDictionary/toCollection/count/first/...`) produce the
 * final value.
 *
 * @template TValue The type of the elements flowing through the stream.
 */
interface EnumerableInterface extends Countable
{


    #region linq

/**
     * Biriktirici islevi uygular (terminal).
     *
     * sozlesme gocui (K4, Enumerable motor gocu sozlesmesi m1): accumulator DEGER
     * dondurur - `($acc, $value, $key)` alir, yeni accumulator DEGERINI
     * dondurur. ESKI referans-mutasyon (`&$acc`) kaldirildi (.NET paritesi).
     * BOS AKIS (K4b): $start verilmisse bos akista resultFn($start) doner;
     * $start YOKSA bos akis InvalidOperationException atar.
     *
     * @param (callable(mixed, TValue, mixed): mixed) $fn
     * @param mixed|null $start Ilk biriktirici degeri.
     * @param (callable(mixed): mixed)|null $resultFn Sonucu donusturme islevi.
     * @return mixed
     * @throws InvalidOperationException dizi bos ve seed yoksa
     */
    public function aggregate(callable $fn, mixed $start = null, ?callable $resultFn = null): mixed;

    /**
     * Determines whether all elements of a sequence satisfy a condition.
     *
     * (2.28 m1): yargic YALNIZCA ($value, $key) alir.
     *
     * @param (callable(TValue, mixed): bool) $fn
     * @return bool
     */
    public function all(callable $fn): bool;

    /**
     * Determines whether any element of a sequence satisfies a condition.
     *
     * (2.28 m1): yargic YALNIZCA ($value, $key) alir.
     *
     * @param (callable(TValue, mixed): bool)|null $fn
     * @return bool
     */
    public function any(?callable $fn = null): bool;

    /**
     * Dizinin sonuna bir deger ekler.
     *
     * imza daralmasi: ESKI `$key`
     * parametresi KALDIRILDI. Anahtarli ekleme ayri yuzeydedir
     * (appendKeyed). Bu yuzey akisin anahtarlarina DOKUNMAZ; eklenen
     * deger akisin sonuna kendi akis konumunda eklenir.
     *
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    public function append(mixed $item): EnumerableInterface;

    /**
     * Dizinin sonuna ANAHTARLI bir deger ekler (key'li akis icin).
     *
     * Cakisma politikasi YOKTUR: eklenen anahtar
     * mevcut bir anahtarla cakissa akis IKI kaydi da tasir; tekillik
     * gerekiyorsa terminalde cozulur. Motor streaming'dir, tamponlamaz.
     *
     * @param mixed $key  Eklenecek degerin anahtari
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    public function appendKeyed(mixed $key, mixed $item): EnumerableInterface;
    /**
     * Degerlerin aritmetik ortalamasi (terminal). null degerler hesaplamaya girmez.
     *
     * bos akis ARTIK ATAR (ESKI 0.0 kaldirildi).
     *
     * @param (callable(TValue, mixed): (int|float|null))|null $fn
     * @return float
     * @throws InvalidOperationException bos akis
     */
    public function average(?callable $fn = null): float;

    /**
     * Ogeleri hedef tipe zorlar (key korunur). sozlesme gocu
     * (kullanici karari 14.11 — kopya modeli, secenek 2): varsayilan STRICT
     * kontrol; coerce=true ile donusum. ESKI callable hedef + sessiz coerce
     * (intval/strval) kaldirildi.
     *
     * strict (coerce=false): "deger zaten hedef tipe uyuyor mu?" KONTROLUDUR,
     * donusum YAPMAZ; uyusuzlukta InvalidArgumentException, uyanda deger
     * OLDUGU GIBI gecer. Hedef, TypeExpressionParser grameri: skaler anahtar
     * kelimeler + class/interface/enum adlari; "|" birlesim, "&" kesim,
     * "( )" gruplama, "?" nullable ("?int" = "null|int").
     *
     * coerce (coerce=true): PHP cast / new ile DONUSUM. Hedef tek yalin tip
     * olmali (int/float/string/bool/array/object veya concrete class-string);
     * bilesik ifade ve tanimsiz hedefler (mixed/null/iterable/callable/
     * resource/true/false/interface/enum) reddedilir.
     *
     * Ozel donusum ihtiyaci select ile karsilanir (callable hedef KALKTI).
     *
     * @param string $type Hedef tip veya tip ifadesi.
     * @param bool   $coerce true = donustur, false = kontrol et.
     * @return EnumerableInterface<mixed>
     * @throws InvalidArgumentException hedef gecersizse, strict modda uyusuz
     *         degerde veya coerce modda donusumu tanimsiz hedefte
     */
    public function cast(string $type, bool $coerce = false): EnumerableInterface;

    /**
     * Splits the elements of a sequence into chunks of the specified size (at most $size).
     *
     * imza genislemesi: parca anahtari ureteci ($keySelector)
     * eklendi. Parca ici anahtarlar DUSER (her parca 0,1,... reindex;
     * ESKI davranis kilidi).
     *
     * @param int                                                        $size        The maximum chunk size.
     * @param (callable(EnumerableInterface<TValue>, int): mixed)|null   $keySelector Parca anahtari ureteci ($chunk, $index); null -> parca indeksi.
     * @return EnumerableInterface<TValue> An enumerable of the source split into chunks of the given size.
     * @throws ArgumentOutOfRangeException when $size is less than 1
     */
    public function chunk(int $size, ?callable $keySelector = null): EnumerableInterface;
    /**
     * Concatenates two sequences.
     *
     * @param iterable<TValue> $second
     * @return EnumerableInterface<TValue>
     */
    public function concat(iterable $second):EnumerableInterface;

    /**
     * Concatenates the specified sequences with the first one.
     *
     * @param iterable<TValue> ...$others The sequences to concatenate.
     * @return EnumerableInterface<TValue> An enumerable containing the concatenated elements
     */
    public function concatAll(iterable ...$others):EnumerableInterface;

    /**
     * ANAHTAR-KORUYAN birlesme; cakisma politikalidir.
     *
     * concat/union'dan farki: anahtar korunur ve anahtar cakismasi
     * KeyConflict ile cozulur. Tam-buffering yapar; karsiliginda findCount
     * sayiyi KESIN bilir.
     *
     * @param iterable<TValue>               $other
     * @param EqualityComparerInterface|null $equalityComparer callable KABUL ETMEZ
     * @param KeyConflict                    $onConflict
     * @return EnumerableInterface<TValue>
     */
    public function merge(
        iterable $other,
        ?EqualityComparerInterface $equalityComparer = null,
        KeyConflict $onConflict = KeyConflict::Throw
    ): EnumerableInterface;

    /**
     * Determines whether a sequence contains a specified element by using a specified EqualityComparer.
     *
     * @param mixed $value The value to search for.
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|null $comparer A comparer used to compare values.
     * @return bool true if the source sequence contains an element with the specified value; otherwise, false.
     */
    public function containsItem(mixed $value, EqualityComparerInterface|callable|null $comparer = null): bool;

    /**
     * Belirtilen dizideki kac ogenin bir kosulu karsiladigini gosteren bir
     * sayi dondurur.
     *
     * (2.28 m1): predicate YALNIZCA ($value, $key) alir; ESKI
     * 3. arguman ($this/akis) kaldirildi.
     *
     * @param (callable(TValue, mixed): bool)|null $fn
     * @return int
     */
    public function count(?callable $fn = null): int;

    /**
     * Returns a single-element iterable with the given value when the source is empty.
     *
     * @param mixed $default The value for the single-element iterable when the source is empty.
     * @param mixed|null $defaultKey The key for the single-element iterable when the source is empty.
     * @return EnumerableInterface<TValue>
     */
    public function defaultIfEmpty(mixed $default, mixed $defaultKey = null): EnumerableInterface;

    /**
     * Returns distinct elements from a sequence. Filters out same elements.
     *
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|null $equalityComparer The equality comparer used to compare values bir EqualityComparer .
     * @return EnumerableInterface<TValue> An iterable with the duplicate elements filtered out
     */
    public function distinct(?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

    /**
     * Returns distinct elements from a sequence according to a specified key selector function.
     *
     * @template TKey
     * @param (callable(TValue, mixed, mixed): TKey) $keySelectorFn
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    public function distinctBy(callable $keySelectorFn, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

/**
     * SIRA INDEKSINDEKI oge (terminal; 0-tabanli). (K2): SIRA konusur
     * (ESKI anahtar semantigi kaldirildi); anahtar icin elementByKey.
     *
     * @param int $index
     * @return TValue
     * @throws ArgumentOutOfRangeException indeks aralik disindaysa
     */
    public function elementAt(int $index): mixed;

    /**
     * SIRA INDEKSINDEKI ogeyi ANAHTARIYLA dondurur (terminal; K1 Entry).
     *
     * @param int $index
     * @return array{0: array-key, 1: TValue}
     * @throws ArgumentOutOfRangeException indeks aralik disindaysa
     */
    public function elementAtEntry(int $index): array;

    /**
     * ANAHTARDAKI oge (terminal). Ayni anahtardan birden coksa ILK bulunan.
     *
     * @param mixed $key
     * @param EqualityComparerInterface|null $equalityComparer
     * @return TValue
     * @throws ArgumentOutOfRangeException anahtar yoksa
     */
    public function elementByKey(mixed $key, ?EqualityComparerInterface $equalityComparer = null): mixed;

    /**
     * elementByKeyOrDefault alias'i (default varsayilanli null).
     *
     * @param mixed $key
     * @param mixed $default
     * @param EqualityComparerInterface|null $equalityComparer
     * @return mixed
     */
    public function get(mixed $key, mixed $default = null, ?EqualityComparerInterface $equalityComparer = null): mixed;

/**
     * SIRA INDEKSINDEKI oge veya varsayilan (terminal).
     *
     * @template TDefault
     * @param int $index
     * @param TDefault $default
     * @return TValue|TDefault
     */
    public function elementAtOrDefault(int $index, mixed $default): mixed;

    /**
     * SIRA INDEKSINDEKI ogeyi anahtariyla veya varsayilanla dondurur (K1).
     *
     * @param int $index
     * @param array{0: array-key, 1: mixed} $defaultEntry
     * @return array{0: array-key, 1: mixed}
     */
    public function elementAtEntryOrDefault(int $index, array $defaultEntry): array;

    /**
     * ANAHTARDAKI oge veya varsayilan (terminal).
     *
     * @template TDefault
     * @param mixed $key
     * @param TDefault $default
     * @param EqualityComparerInterface|null $equalityComparer
     * @return TValue|TDefault
     */
    public function elementByKeyOrDefault(mixed $key, mixed $default, ?EqualityComparerInterface $equalityComparer = null): mixed;

    /**
     * Akisi tuketir, her oge icin yan etki cagrir (terminal).
     *
     * peek'ten farki: peek tembel/non-terminaldir
     * (akis tuketilene kadar action calismaz, zincir devam eder); each
     * cagri aninda akisin TAMAMINI tuketir ve HICBIR sey dondurmez.
     *
     * @param (callable(TValue, mixed): void) $action ($value, $key) alir.
     * @return void
     */
    public function each(callable $action): void;


    /**
     * Bos akis uretir (statik factory).
     *
     * (K2, Enumerable motor gocu sozlesmesi G6c-2): ad normalizasyonu - ESKI
     * sermaye `Empty()` camelCase `empty()` oldu (v0.x BC
     * serbesti). wrap([])'den kisa ve sezgisel; Lookup::$emptyStream
     * paylasimi birinci sinif tuketicidir.
     *
     * @return EnumerableInterface<mixed>
     */
    public static function empty(): EnumerableInterface;

    /**
     * Produces the set difference of two sequences by using the specified EqualityComparer.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function except(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Produces the set difference of two sequences according to a specified key selector function.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(mixed, mixed, mixed): TKey) $selectorFn
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function exceptBy(iterable $second, callable $selectorFn, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Yalnizca verilen anahtarlara sahip ogeleri tutar (yeni yuzey;
     * anahtarlar KORUNUR).
     *
     * @param iterable<mixed>                $keys
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    public function only(iterable $keys, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

    /**
     * Verilen anahtarlara sahip ogeleri DISLER (yeni yuzey;
     * anahtarlar KORUNUR). only'nun negasyonu.
     *
     * @param iterable<mixed>                $keys
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    public function exceptKey(iterable $keys, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

/**
     * Kosulu saglayan ilk oge (terminal). (K1): includeKey kaldirildi;
     * anahtar isteyen firstEntry.
     *
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return TValue
     * @throws InvalidOperationException bos veya eslesme yoksa
     */
    public function first(?callable $whereFn = null): mixed;

    /**
     * Kosulu saglayan ilk ogeyi ANAHTARIYLA dondurur (terminal; K1 Entry).
     *
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return array{0: array-key, 1: TValue}
     * @throws InvalidOperationException bos veya eslesme yoksa
     */
    public function firstEntry(?callable $whereFn = null): array;

/**
     * Ilk oge veya varsayilan (terminal). default yalnizca "yok" halinde doner.
     *
     * @template TDefault
     * @param TDefault $defaultValue
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return TValue|TDefault
     */
    public function firstOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed;

    /**
     * Ilk ogeyi anahtariyla veya varsayilanla dondurur (terminal; K1).
     *
     * @param array{0: array-key, 1: mixed} $defaultEntry
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return array{0: array-key, 1: mixed}
     */
    public function firstEntryOrDefault(array $defaultEntry, ?callable $whereFn = null): array;


    /**
     * keySelector'a gore gruplar (grup anahtari akis anahtari olur).
     *
     * sozlesme gocui (m1 + KE karari):
     *  - keySelector/elementSelector YALNIZCA ($value, $key) alir.
     *  - $elementSelector null ise OGE'NIN KENDISI gruba eklenir.
     *  - resultSelector ($key, $grouping) alir; akisin ANAHTARI her durumda
     *    GRUP ANAHTARIDIR (sayac degil) — `toArray(true)` grup anahtarini
     *    korur. Gruplar ilk-gorunme (insertion) sirasiyla verilir.
     *
     * @template TKey
     * @template TElement
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param (callable(TValue, mixed): TElement)|null $elementSelector
     * @param (callable(TKey, GroupingInterface<TKey, TElement>): mixed)|null $resultSelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<GroupingInterface<TKey, TElement>>
     */
    public function groupBy(callable $keySelector, ?callable $elementSelector = null, ?callable $resultSelector = null, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Anahtar basina (key, count) ciftleri uretir (key uretir).
     *
     * groupBy + resultSelector kompozisyonudur (ayri
     * motor yok). Akis anahtari GRUP ANAHTARIDIR; `toArray(true)` ile
     * ['tek'=>2,'cift'=>2] elde edilir.
     *
     * @template TKey
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<KeyValuePair<TKey, int>>
     */
    public function countBy(callable $keySelector, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

    /**
     * Anahtar basina biriktirme yapar (key uretir).
     *
     * groupBy + resultSelector kompozisyonu.
     * accumulator her grup icin $seed'den baslar; ucuncu parametre olarak
     * GRUP ANAHTARI alir (elemanin akis anahtari degil).
     *
     * @template TKey
     * @template TAccumulate
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param TAccumulate $seed Grup basina baslangic degeri.
     * @param (callable(TAccumulate, TValue, mixed): TAccumulate) $accumulator
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<KeyValuePair<TKey, TAccumulate>>
     */
    public function aggregateBy(callable $keySelector, mixed $seed, callable $accumulator, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;


    /**
     * Her dis oge icin BIR KEZ calisir; resultSelector'a eslesen inner'larin
     * grubunu verir (eslesmeyende bos grup); keyler DUSER.
     *
     * sozlesme gocui (m1): seciciler YALNIZCA
     * ($value, $key) alir. resultSelector'un ikinci parametresi bir AKISTIR,
     * tek deger degil: eslesme yoksa bos akis, varsa o anahtarin ogeleri.
     * groupJoin cardinal carpim URETMEZ — dis akisla birebir ayni uzunlukta
     * sonuc verir.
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
    public function groupJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface;
    /**
     * Produces the set intersection of two sequences by using the specified EqualityComparer.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function intersect(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Produces the set intersection of two sequences according to a specified key selector function.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(mixed, mixed, mixed): TKey) $keySelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function intersectBy(iterable $second, callable $keySelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Eslesen anahtarlara gore iki akisi iliskilendirir (inner join).
     * Eslesmeyen dis oge hicbir sey uretmez; keyler DUSER.
     *
     * sozlesme gocui (m1): seciciler YALNIZCA
     * ($value, $key) alir; resultSelector ($outer, $inner). NULL anahtar
     * eslesme icin HICBIR ZAMAN kullanilmaz (.NET paritesi). Sira: outer'in
     * giris sirasi; eslesen her ic oge icin bir satir (cardinal carpim).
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
    public function join(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Sol join; eslesmeyen dis ogede inner tarafi null; keyler DUSER.
     *
     * Eslesme varsa cardinal carpim uygulanir (ic oge
     * basina bir satir); eslesme yoksa TEK satir `resultSelector($outer,
     * null)` uretilir. Sira outer'in giris sirasidir.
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
    public function leftJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

    /**
     * Sag join; leftJoin'in rol takasli hali; eslesmeyen ic ogede outer
     * tarafi null; keyler DUSER.
     *
     * ROL TAKASI: burada INNER gezilir, OUTER
     * lookup'a yuklenir. resultSelector'un parametre anlamlari DEGISMEZ
     * (outer yine birinci parametre), bu yuzden rightJoin, leftJoin'in
     * argumanlarini ters vererek elde EDILEMEZ. Sira inner'in giris
     * sirasidir.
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
    public function rightJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

    /**
     * Tam join; her iki tarafta eslesmeyenler null ile korunur; keyler DUSER.
     *
     * Iki gecis: once outer probe edilir (eslesenler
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
    public function fullJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;
/**
     * Kosulu saglayan son oge (terminal). (K1): includeKey kaldirildi.
     *
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return TValue
     * @throws InvalidOperationException bos veya eslesme yoksa
     */
    public function last(?callable $whereFn = null): mixed;

    /**
     * Kosulu saglayan son ogeyi ANAHTARIYLA dondurur (terminal; K1 Entry).
     *
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return array{0: array-key, 1: TValue}
     * @throws InvalidOperationException bos veya eslesme yoksa
     */
    public function lastEntry(?callable $whereFn = null): array;

/**
     * Son oge veya varsayilan (terminal).
     *
     * @template TDefault
     * @param TDefault $defaultValue
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return TValue|TDefault
     */
    public function lastOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed;

    /**
     * Son ogeyi anahtariyla veya varsayilanla dondurur (terminal; K1).
     *
     * @param array{0: array-key, 1: mixed} $defaultEntry
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return array{0: array-key, 1: mixed}
     */
    public function lastEntryOrDefault(array $defaultEntry, ?callable $whereFn = null): array;

/**
     * Akistaki MAKSIMUM OGE (terminal). (K3/K7): selector kaldirildi
     * (maxSelectedValue'ye devretti); bos akis ARTIK ATAR (ESKI 0 kaldirildi).
     *
     * @param ComparerInterface|callable|null $comparer
     * @return TValue
     * @throws InvalidOperationException bos akis
     */
    public function max(ComparerInterface|callable|null $comparer = null): mixed;

    /**
     * MAKSIMUM OGE veya varsayilan (terminal). Bos akista default.
     *
     * @template TDefault
     * @param TDefault $default
     * @param ComparerInterface|callable|null $comparer
     * @return TValue|TDefault
     */
    public function maxOrDefault(mixed $default, ComparerInterface|callable|null $comparer = null): mixed;

    /**
     * Kriterin MAKSIMUM DEGERI (terminal; K7 - ESKI max(selector) karsiligi).
     *
     * @param (callable(TValue, mixed): mixed) $selector
     * @param ComparerInterface|callable|null $comparer
     * @return mixed
     * @throws InvalidOperationException bos akis
     */
    public function maxSelectedValue(callable $selector, ComparerInterface|callable|null $comparer = null): mixed;

    /**
     * Kriterin MAKSIMUM DEGERI veya varsayilan (terminal).
     *
     * @template TDefault
     * @param TDefault $default
     * @param (callable(TValue, mixed): mixed) $selector
     * @param ComparerInterface|callable|null $comparer
     * @return mixed|TDefault
     */
    public function maxSelectedValueOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed;

/**
     * Kriteri MAKSIMUM olan OGE (terminal). (K6): selector ZORUNLU.
     *
     * @template TKey
     * @param (callable(TValue, mixed): TKey) $selector
     * @param ComparerInterface|callable|null $comparer
     * @return TValue
     * @throws InvalidOperationException bos akis
     */
    public function maxBy(callable $selector, ComparerInterface|callable|null $comparer = null): mixed;

    /**
     * Kriteri MAKSIMUM olan OGE veya varsayilan (terminal).
     *
     * @template TDefault
     * @param TDefault $default
     * @param (callable(TValue, mixed): mixed) $selector
     * @param ComparerInterface|callable|null $comparer
     * @return TValue|TDefault
     */
    public function maxByOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed;

    /**
     * Kriteri MAKSIMUM olan OGEYI ANAHTARIYLA dondurur (terminal; K1 Entry).
     *
     * @param (callable(TValue, mixed): mixed)|null $selector null -> oge kendisi
     * @param ComparerInterface|callable|null $comparer
     * @return array{0: array-key, 1: mixed}
     * @throws InvalidOperationException bos akis
     */
    public function maxByEntry(?callable $selector = null, ComparerInterface|callable|null $comparer = null): array;

    /**
     * Kriteri MAKSIMUM olan ogeyi anahtariyla/varsayilanla dondurur (K1).
     *
     * @param array{0: array-key, 1: mixed}|null $defaultEntry
     * @param (callable(TValue, mixed): mixed)|null $selector
     * @param ComparerInterface|callable|null $comparer
     * @return array{0: array-key, 1: mixed}|null
     */
    public function maxByEntryOrDefault(?array $defaultEntry, ?callable $selector = null, ComparerInterface|callable|null $comparer = null): ?array;

/**
     * Akistaki MINIMUM OGE (terminal). (K3/K7): selector kaldirildi;
     * bos akis ARTIK ATAR.
     *
     * @param ComparerInterface|callable|null $comparer
     * @return TValue
     * @throws InvalidOperationException bos akis
     */
    public function min(ComparerInterface|callable|null $comparer = null): mixed;

    /**
     * MINIMUM OGE veya varsayilan (terminal). Bos akista default.
     *
     * @template TDefault
     * @param TDefault $default
     * @param ComparerInterface|callable|null $comparer
     * @return TValue|TDefault
     */
    public function minOrDefault(mixed $default, ComparerInterface|callable|null $comparer = null): mixed;

    /**
     * Kriterin MINIMUM DEGERI (terminal; K7 - ESKI min(selector) karsiligi).
     *
     * @param (callable(TValue, mixed): mixed) $selector
     * @param ComparerInterface|callable|null $comparer
     * @return mixed
     * @throws InvalidOperationException bos akis
     */
    public function minSelectedValue(callable $selector, ComparerInterface|callable|null $comparer = null): mixed;

    /**
     * Kriterin MINIMUM DEGERI veya varsayilan (terminal).
     *
     * @template TDefault
     * @param TDefault $default
     * @param (callable(TValue, mixed): mixed) $selector
     * @param ComparerInterface|callable|null $comparer
     * @return mixed|TDefault
     */
    public function minSelectedValueOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed;

/**
     * Kriteri MINIMUM olan OGE (terminal). (K6): selector ZORUNLU.
     *
     * @template TKey
     * @param (callable(TValue, mixed): TKey) $selector
     * @param ComparerInterface|callable|null $comparer
     * @return TValue
     * @throws InvalidOperationException bos akis
     */
    public function minBy(callable $selector, ComparerInterface|callable|null $comparer = null): mixed;

    /**
     * Kriteri MINIMUM olan OGE veya varsayilan (terminal).
     *
     * @template TDefault
     * @param TDefault $default
     * @param (callable(TValue, mixed): mixed) $selector
     * @param ComparerInterface|callable|null $comparer
     * @return TValue|TDefault
     */
    public function minByOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed;

    /**
     * Kriteri MINIMUM olan OGEYI ANAHTARIYLA dondurur (terminal; K1 Entry).
     *
     * @param (callable(TValue, mixed): mixed)|null $selector null -> oge kendisi
     * @param ComparerInterface|callable|null $comparer
     * @return array{0: array-key, 1: mixed}
     * @throws InvalidOperationException bos akis
     */
    public function minByEntry(?callable $selector = null, ComparerInterface|callable|null $comparer = null): array;

    /**
     * Kriteri MINIMUM olan ogeyi anahtariyla/varsayilanla dondurur (K1).
     *
     * @param array{0: array-key, 1: mixed}|null $defaultEntry
     * @param (callable(TValue, mixed): mixed)|null $selector
     * @param ComparerInterface|callable|null $comparer
     * @return array{0: array-key, 1: mixed}|null
     */
    public function minByEntryOrDefault(?array $defaultEntry, ?callable $selector = null, ComparerInterface|callable|null $comparer = null): ?array;

    /**
     * Filters the elements of an Enumerable according to a specified type.
     *
     * `string` dalinda type-expression kabul edilir: skaler anahtar kelimeler
     * (mixed, string, int/integer, float/double, bool/boolean, object, array,
     * iterable, callable, resource, null, true, false) + class/interface/enum
     * adlari; `"|"` birlesim, `"&"` kesim ("&" oncelikli), `"( )"` gruplama,
     * `"?"` nullable sozdusumu ("?int" = "null|int"). Gecersiz ifadeler
     * `InvalidArgumentException` atar (orn. "int||float").
     * Not: Tip ifadesi runtime'da cozuldugunden sonuc turu statik olarak
     * bilinemez; donus `EnumerableInterface<mixed>` dir (class-string iletilse
     * dahi daraltma tuketici tarafindan yapilir).
     * @param string|callable(mixed): bool $typeName
     * @return EnumerableInterface<mixed>
     * @throws \Gek\Collections\Exceptions\InvalidArgumentException $typeName string gecersizse
     */
    public function ofType(string|callable $typeName): EnumerableInterface;

    /**
     * Sorts the elements of a sequence in ascending order.
     *
     * @param ComparerInterface|(callable(TValue, TValue): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    public function order(ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Sorts the elements of a sequence in ascending order by using a specified comparer.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    public function orderBy(callable $selectorFn, ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Sorts the elements of a sequence in descending order by using a specified comparer.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    public function orderByDescending(callable $selectorFn, ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Sorts the elements of a sequence in ascending order by its keys.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer A comparer used to compare keys Comparer
     * @return OrderedEnumerableInterface<TValue> An ordered enumerable of the sorted elements
     */
    public function orderByKey(ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Sorts the elements of a sequence in descending order by its keys.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer A comparer used to compare keys Comparer
     * @return OrderedEnumerableInterface<TValue> An ordered enumerable of the sorted elements
     */
    public function orderByKeyDescending(ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Sorts the elements of a sequence in descending order.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer A comparer used to compare keys Comparer
     * @return OrderedEnumerableInterface<TValue> An ordered enumerable of the sorted elements
     */
    public function orderDescending(ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Her oge icin yan etki calistirir; akisa dokunmaz (non-terminal).
     *
     * Yan etki TEMBEL'dir: akis tuketilene kadar
     * action hic calismaz; peek() cagrisi tek basina HICBIR sey yapmaz
     * (LINQ deferred execution). Anahtarlar ve sayim kisa yolu korunur.
     * each ile karistirmayin: each terminaldir, cagri aninda tuketir.
     *
     * @param (callable(TValue, mixed): void) $action ($value, $key) alir.
     * @return EnumerableInterface<TValue>
     */
    public function peek(callable $action): EnumerableInterface;

    /**
     * Prepends a single value to a sequence.
     *
     * imza daralmasi: ESKI `$key`
     * parametresi KALDIRILDI. Anahtarli ekleme ayri yuzeydedir
     * (prependKeyed). Bu yuzey akisin anahtarlarina DOKUNMAZ; eklenen
     * deger akisin basina kendi akis konumunda eklenir.
     *
     * @param mixed $item The value to prepend to the source sequence
     * @return EnumerableInterface<TValue> A new sequence starting with item
     */
    public function prepend(mixed $item): EnumerableInterface;

    /**
     * Prepends a KEYED single value to a sequence (for a keyed stream).
     *
     * Cakisma politikasi YOKTUR; tekillik
     * gerekiyorsa terminalde cozulur. Bas-model enjekte edilen kaydi
     * AKISTAN ONCE yayinladigi icin sonsuz akista da calisir.
     *
     * @param mixed $key  Eklenecek degerin anahtari
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    public function prependKeyed(mixed $key, mixed $item): EnumerableInterface;
    /**
     * Tam sayi araligi uretir: $start'tan itibaren $count adet, $step atlamayla.
     *
     * Anahtar KONUM (0..count-1), deger start + konum*step. step=1 varsayilani
     * ESKI davranisin birebiridir; step<0 azalan aralik uretir.
     *
     * @param int $start The value of the first integer in the sequence.
     * @param int $count The number of sequential integers to generate.
     * @param int $step  Adim (varsayilan 1). 0 olamaz.
     * @return EnumerableInterface<int> An enumerable containing a sequence of integers
     * @throws ArgumentOutOfRangeException when count is less than 0 or step is 0
     */
    public static function range(int $start, int $count, int $step = 1): EnumerableInterface;

    /**
     * Creates a sequence that contains a repeated element.
     *
     * @param mixed $item The value to repeat.
     * @param int $count The number of times the value is repeated.
     * @return EnumerableInterface<mixed> An enumerable containing the repeated element
     * @throws ArgumentOutOfRangeException when count is less than 0
     */
    public static function repeat(mixed $item, int $count): EnumerableInterface;

    /**
     * Sonsuz akis uretir (statik factory; lazy).
     *
     * $generator bir INDEKS-FONKSIYONUDUR: ($index) alir, o indeksin DEGERINI
     * dondurur. Verilmezse $index'in kendisi deger olur (0,1,2,...).
     *
     *   Enumerable::infiniteSequence(fn(int $i) => $i ** 2)->take(4)  -> [0,1,4,9]
     *
     * SONLANDIRMA: akis sonsuzdur; take/takeWhile/where ile kirpilmalidir.
     * count()/toArray() tam-tuketim operatorleri sonlanmaz.
     *
     * SAYIM BILINCLI NULL: uretim sayiya bagli olmamalidir.
     *
     * @param (callable(int): mixed)|null $generator ($index) alir, deger dondurur.
     * @return EnumerableInterface<mixed>
     */
    public static function infiniteSequence(?callable $generator = null): EnumerableInterface;

    /**
     * Inverts the order of the elements in a sequence.
     *
     * @return EnumerableInterface<TValue> A sequence of elements corresponding to the elements of the source sequence in reverse order
     */
    public function reverse(): EnumerableInterface;

    /**
     * Ogeleri rastgele sirada yayar (key korunur). Siralama zincirini DUSER.
     *
     * Motor ShuffleIterator (tamponlar, karistirir);
     * sayim kisa yolu korunur. PHP varsayilan PRNG; kriptografik degil.
     *
     * @return EnumerableInterface<TValue>
     */
    public function shuffle(): EnumerableInterface;

    /**
     * Projects each element of a sequence into a new form.
     *
     * The selector takes ($value, $key) only; the old 3rd argument
     * (stream/parent) and the 2nd selector (keySelectorFn) were removed
     * (usage measurement 0). Keys are preserved as-is.
     *
     * @template TSelected
     * @param (callable(TValue, mixed): TSelected) $selectorFn
     * @return EnumerableInterface<TSelected>
     */
    public function select(callable $selectorFn): EnumerableInterface;

    /**
     * Projects each element of a sequence as an IEnumerable<T>, flattening the resulting sequences into one sequence.
     *
     * @template TSelected
     * @param (callable(TValue, mixed): iterable<TSelected>) $collectionSelector
     * @return EnumerableInterface<TSelected>
     */
    public function selectMany(callable $collectionSelector): EnumerableInterface;

    /**
     * Ic ice akislari duzlestirir; anahtarlar DUSER.
     * selector ALMAZ — elemanlarin
     * kendisi iterable'dir; $depth kadar seviye acilir (selectMany selector ile
     * TEK seviye acar; flatten selector'suz cok seviye).
     *
     * @param int $depth acilacak maksimum seviye (varsayilan: tum seviyeler)
     * @return EnumerableInterface<mixed>
     */
    public function flatten(int $depth = PHP_INT_MAX): EnumerableInterface;

    /**
     * Iki akisi ERISIM SIRASIYLA deger bazinda karsilastirir (LINQ
     * SequenceEqual semantigi).
     *
     * compareKeys = true (LINQ'dan BILINCLI genisleme; remove
     * emsali): pozisyon bazinda ANAHTAR ayagi da esitlik kosuluna girer —
     * sozluk/assoc akislari icin. Anahtar olcusu (A karari): degerlerle
     * AYNI $equalityComparer (null -> default). Varsayilan false = anahtarlar
     * olcuye girmez (saf LINQ deger semantigi).
     *
     * Motor: SequenceHelper (sameSequence kapi -> walk; tek gecis, kisa
devre). Sayim kisayolu
     * iki taraf da sayilabiliyorsa yuruyusu hic baslatmaz.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $equalityComparer
     * @param bool $compareKeys
     * @return bool
     */
    public function sequenceEqual(
        iterable $second,
        EqualityComparerInterface|callable|null $equalityComparer = null,
        bool $compareKeys = false
    ): bool;

/**
     * Kosulu saglayan TEK oge (terminal). Eslesme YOKSA ve birden FAZLA ise
     * atar. (K1): includeKey kaldirildi.
     *
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return TValue
     * @throws InvalidOperationException eslesme yoksa veya birden fazlaysa
     */
    public function single(?callable $whereFn = null): mixed;

    /**
     * Kosulu saglayan TEK ogeyi ANAHTARIYLA dondurur (terminal; K1 Entry).
     *
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return array{0: array-key, 1: TValue}
     * @throws InvalidOperationException eslesme yoksa veya birden fazlaysa
     */
    public function singleEntry(?callable $whereFn = null): array;

/**
     * TEK oge veya varsayilan (terminal). default YALNIZCA eslesme yoksa doner;
     * birden fazla eslesme her zaman atar.
     *
     * @template TDefault
     * @param TDefault $defaultValue
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return TValue|TDefault
     * @throws InvalidOperationException birden fazla eslesme
     */
    public function singleOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed;

    /**
     * TEK ogeyi anahtariyla veya varsayilanla dondurur (terminal; K1).
     *
     * @param array{0: array-key, 1: mixed} $defaultEntry
     * @param (callable(TValue, mixed): bool)|null $whereFn
     * @return array{0: array-key, 1: mixed}
     * @throws InvalidOperationException birden fazla eslesme
     */
    public function singleEntryOrDefault(array $defaultEntry, ?callable $whereFn = null): array;

    /**
     * Bypasses the specified number of elements and then returns the remaining elements.
     *
     * @param int $count The number of elements to skip before returning the remaining ones.
     * @return EnumerableInterface<TValue> An enumerable containing the elements that follow the specified count in the source.
     */
    public function skip(int $count): EnumerableInterface;

    /**
     * Returns elements from the source with the specified number of elements from the end bypassed.
     *
     * @param int $count The number of elements to remove from the end.
     * @return EnumerableInterface<TValue>
     */
    public function skipLast(int $count): EnumerableInterface;


    /**
     * Bypasses elements from the sequence as long as the specified condition holds, then returns the remaining elements.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    public function skipWhile(callable $whereFn): EnumerableInterface;

    /**
     * Kosul DOGRU OLANA KADAR atlar; gectikten sonra bir daha atmaz
     * (skipWhile'in negasyonu).
     *
     * Anahtarlar korunur.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    public function skipUntil(callable $whereFn): EnumerableInterface;

    /**
     * Sums the sequence of values obtained by invoking a transform function on each element of the input sequence.
     *
     * (2.28 m1): selector YALNIZCA ($value, $key) alir; ESKI
     * 3. arguman ($this/akis) kaldirildi.
     *
     * @param (callable(TValue, mixed): (int|float|\GMP))|null $selectorFn
     * @return int|float|\GMP
     */
    public function sum(?callable $selectorFn = null): int|float|\GMP;

    /**
     * Returns the specified number of contiguous elements from the start of the sequence.
     *
     * @param int $count The number of elements to return.
     * @return EnumerableInterface<TValue> An enumerable containing the specified number of elements from the start of the source
     */
    public function take(int $count): EnumerableInterface;

    /**
     * Returns a new enumerable containing the specified number of elements from the end of the source.
     *
     * @param int $count The number of elements to take from the end.
     * @return EnumerableInterface<TValue> An enumerable containing the specified number of elements from the end of the source.
     */
    public function takeLast(int $count): EnumerableInterface;

    /**
     * Returns elements from the sequence as long as the specified condition holds.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    public function takeWhile(callable $whereFn): EnumerableInterface;

    /**
     * Kosul DOGRU OLANA KADAR alir (takeWhile'in negasyonu).
     *
     * `takeWhile(fn) == takeUntil(not fn)`.
     * Ilk-oge-esik semantigi takeWhile ile birebirdir: kosul ilk ogede
     * true ise akis HIC baslamaz. Anahtarlar korunur.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    public function takeUntil(callable $whereFn): EnumerableInterface;

    /**
     * Bir Enumerable'dan bir dizi olusturur (terminal).
     *
     * sozlesme gocui (kopya ConversionTrait hizasi, kullanici
     * karari 14.11): ESKI `toArray(true)` duplicate anahtari SESSIZ
     * yutuyordu (PHP native son-kazanc — probe TA1/TA2). Sessiz veri
     * kaybi yasak (2.5/2.7 emsali); cakisma artik $onConflict politikasiyla
     * cozulur ve varsayilan THROW'dur.
     *
     * UC KAPI:
     *  1. preserveKeys=false -> anahtarlar duser (sequential); cakisma
     *     imkansiz, $onConflict anlamsiz.
     *  2. preserveKeys=true, cakisma yok -> anahtarlar korunur.
     *  3. preserveKeys=true + duplicate anahtar -> $onConflict:
     *     Throw (varsayilan) / FirstWins (ilk deger kalir) /
     *     LastWins (son deger kalir — ESKI sessiz davranisin acik hali).
     *
     * PHP SINIRI (anahtar tipi): PHP dizi anahtari yalniz int|string tasir.
     * Gecersiz anahtar tipinde (object/float/null/bool) PHP'nin ham hatasi
     * beklenmez; InvalidOperationException yonlendirme mesajyla atar —
     * uc politikada da AYNI mesaj (kopya sozlesmesi).
     *
     * @param bool        $preserveKeys false ise anahtarlar sequential'a doner.
     * @param KeyConflict $onConflict   anahtar cakismasinda politika.
     * @return array<array-key, TValue>
     * @throws InvalidOperationException Throw politikasinda cakisma veya
     *         gecersiz anahtar tipi (object/float/null/bool).
     * @throws \TypeError
     */
    public function toArray(bool $preserveKeys = false, KeyConflict $onConflict = KeyConflict::Throw): array;

    /**
     * Belirli bir anahtar secici islevine, bir karsilastiriciya ve bir oge
     * secici islevine gore Enumerable'dan Dictionary olusturur (terminal).
     *
     * sozlesme gocui (kopya ConversionTrait hizasi):
     *  - CALLABLE IMZASI (2.28 m1): selector'lar YALNIZCA ($value, $key)
     *    alir; ESKI 3. arguman ($this/akis) kaldirildi.
     *  - CAKISMA: $onConflict politikasi (varsayilan Throw). ESKI'de
     *    cakisma Dictionary::addKeyValue'nin InvalidArgumentException'ina
     *    siziyordu; artik politikadir (2.28 m3).
     *  - ANAHTAR TIPI: hedef Dictionary kendi hash motorunu kullanir;
     *    object/float gibi PHP dizisinin tasimayacagi anahtarlar TASINIR.
     *  - NULL ANAHTAR: HER ZAMAN InvalidArgumentException("Key must not be
     *    null.") — politikalardan bagimsiz, D3 sozlesmesi (kopyanin
     *    "Duplicate key" yanlis mesaji alinmadi, kullanici karari 14.11).
     *  - CAKISMA ISTISNASI: hedef koleksiyonun KENDI ekleme sozlesmesi —
     *    Dictionary D2 = InvalidArgumentException. ESKI'de de cakisma
     *    Dictionary::addKeyValue'nin InvalidArgumentException'ina sizyordu;
     *    tip DEGISMEDI, yalnizca Throw disindaki politikalar yeni yuzeydir
     *    (kopyanin InvalidOperationException'i bilincli alinmadi — hedef
     *    tipin D2 kilidiyle birebir parite, sifir kirilma).
     *  - B2 (performans): ekleme TEK-PROBE `addKeyValueWithConflict`
     *    uzerinden yapilir; "dene, olmazsa politikaya sor" cift-hash
     *    deseti YOKTUR.
     *
     * @template TKey
     * @template TValue2
     * @param (callable(TValue, mixed): TKey)|null $keySelector null ise AKIS ANAHTARI kullanilir.
     * @param (callable(TValue, mixed): TValue2)|null $elementSelector null ise OGE'NIN KENDISI.
     * @param EqualityComparerInterface|null $comparer
     * @param KeyConflict $onConflict cakisma politikasi.
     * @return DictionaryInterface<TKey, TValue2>
     * @throws InvalidArgumentException null anahtar (D3) veya Throw
     *         politikasinda anahtar cakismasi (D2).
     */
    public function toDictionary(?callable $keySelector = null, ?callable $elementSelector = null, ?EqualityComparerInterface $comparer = null, KeyConflict $onConflict = KeyConflict::Throw): DictionaryInterface;

    /**
     * Benzersiz degerlerden kume uretir (terminal).
     *
     * (K1, Enumerable motor gocu sozlesmesi G6c-2): kaldirmasi REVIZE -
     * toList/toDictionary ile ayni sinifta, sik kullanilan terminal;
     * .NET HashSet<T> karsiligi. toArrayList GELMIYOR: toList zaten
     * ArrayList uretir (ikinci ad gereksiz asimetri).
     *
     * PARITE (probe kaniti): toHashSet($ec) = toCollection(
     * CollectionType::HashSet, [equalityComparer => $ec]) kisa yoludur;
     * iki yol TEK motor kapisi (toIterator) uzerinden ayni davranir.
     * Anahtarlar DUSER; tekillik hedef kumenin EC sozlesmesidir.
     *
     * DONUS TIPI (K1-A formulu, G6c-3c emsali): native SetInterface +
     * docblock somut HashSet - arayuze uygunluk ve somut tip bilgisi
     * birlikte tasinir (PHPStan ikisini de gorur).
     *
     * @param EqualityComparerInterface|null $equalityComparer
     * @return HashSet<TValue>
     */
    public function toHashSet(?EqualityComparerInterface $equalityComparer = null): SetInterface;

    /**
     * Akistan degerleri koruyan bir liste uretir (anahtarlar DUSER).
     *
     * Donmus karar (revizyon): anahtarlar dusurulur,
     * preserveKeys YOK. Anahtari korumak isteyen `select` ile KVP uretip
     * `toDictionary` kullanir. Somut tip ArrayList'tir (docblock ile daralir).
     *
     * @return ArrayList<TValue>
     */
    public function toList(): ListInterface;

    /**
     * Istenen koleksiyon tipini uretir.
     *
     * options sozlesmesi (tip x opsiyon matrisi README'de):
     *  - "comparer" (ComparerInterface|callable): yalniz Sorted* tipleri
     *  - "equalityComparer" (EqualityComparerInterface): yalniz hash tipleri
     * Bilinmeyen anahtar veya tipe ait olmayan anahtar -> InvalidArgumentException.
     * capacity options'a GIRMEZ.
     *
     * PHPStan conditional return: cagri noktasi somut tipi statik olarak gorur.
     *
     * @param CollectionType $type
     * @param array{comparer?: ComparerInterface|callable, equalityComparer?: EqualityComparerInterface}|null $options
     * @return ($type is CollectionType::ArrayList ? ArrayList<TValue>
     *     : ($type is CollectionType::LinkedList ? LinkedList<TValue>
     *     : ($type is CollectionType::Stack ? Stack<TValue>
     *     : ($type is CollectionType::Queue ? Queue<TValue>
     *     : ($type is CollectionType::HashSet ? HashSet<TValue>
     *     : ($type is CollectionType::OrderedSet ? OrderedSet<TValue>
     *     : ($type is CollectionType::SortedSet ? SortedSet<TValue>
     *     : ($type is CollectionType::Dictionary ? Dictionary<array-key, TValue>
     *     : ($type is CollectionType::OrderedDictionary ? OrderedDictionary<array-key, TValue>
     *     : ($type is CollectionType::SortedDictionary ? SortedDictionary<array-key, TValue>
     *     : CollectionInterface<TValue>))))))))))
     * @throws \Gek\Collections\Exceptions\InvalidArgumentException
     */
    public function toCollection(CollectionType $type, ?array $options = null): CollectionInterface;

    /**
     * Tries to determine the number of elements in a sequence without forcing an enumeration.
     *
     * @param int $count When this method returns, contains the number of elements in the source, or 0 if the count cannot be determined without enumeration.
     * @return bool true if the source count can be determined without enumeration; otherwise, false.
     */
    public function tryGetNonEnumeratedCount(int &$count): bool;

    /**
     * Produces the set union of two sequences.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function union(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Produces the set union of two sequences according to a specified key selector function.
     *
     * The keySelector takes ($value, $key) only; the second stream also
     * passes through the selector (engine contract — unlike the three-way
     * generalization in the SetTrait docblock, in unionBy the selector is
     * ALSO applied to the second stream, .NET UnionBy parity).
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function unionBy(iterable $second, callable $keySelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface;



    /**
     * Filters a sequence of values based on a predicate.
     *
     * The predicate takes ($value, $key) only; the old 3rd argument
     * (stream/parent) was removed (usage measurement 0).
     *
     * @param (callable(TValue, mixed): bool) $fn
     * @return EnumerableInterface<TValue>
     */
    public function where(callable $fn): EnumerableInterface;

    /**
     * Kosulu saglayan ogeleri DISLER (where'in negasyonu; key korunur).
     *
     * @param (callable(TValue, mixed): bool) $predicate
     * @return EnumerableInterface<TValue>
     */
    public function reject(callable $predicate): EnumerableInterface;

    /**
     * Applies a function to the corresponding elements of two or three sequences, producing a sequence of the results.
     *
     * @template TSecond
     * @template TThird = mixed
     * @template TResult = mixed
     * @param iterable<TSecond> $second
     * @param iterable<TThird>|null $third
     * @param (callable(TValue, TSecond, TThird): TResult)|null $resultSelector
     * @return EnumerableInterface<TResult>
     */
    public function zip(iterable $second, ?iterable $third = null,?callable $resultSelector = null):EnumerableInterface;

    /**
     * @param int $skip
     * @param int $take
     * @return EnumerableInterface<TValue>
     */
    public function limit(int $skip, int $take = -1): EnumerableInterface;


    /**
     * order() alias'i (karsilastirma callable'i ile artan).
     *
     * ESKI SortIterator (asort + array_reverse) KALKTI; sort*
     * ailesi order* ALIAS'ina devreder (tek siralama motoru, key korur,
     * stabil). .
     *
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return EnumerableInterface<TValue>
     */
    public function sort(?callable $compareFn = null): EnumerableInterface;

    /**
     * orderDescending() alias'i (bkz. sort).
     *
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return EnumerableInterface<TValue>
     */
    public function sortDesc(?callable $compareFn = null): EnumerableInterface;

    /**
     * orderByKey() alias'i (bkz. sort).
     *
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return EnumerableInterface<TValue>
     */
    public function sortKey(?callable $compareFn = null): EnumerableInterface;

    /**
     * orderByKeyDescending() alias'i (bkz. sort).
     *
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return EnumerableInterface<TValue>
     */
    public function sortKeyDesc(?callable $compareFn = null): EnumerableInterface;

    /**
     * Anahtar basina oge listeleri olan bir PHP dizisi uretir (terminal).
     *
     * (2.28 m1): selector'lar YALNIZCA ($value, $key) alir.
     * GRUP ANAHTARI PHP DIZI ANAHTARI OLMALIDIR (int|string); selector
     * object/float uretirirse PHP kendi hatasini verir — on-yapili kontrol
     * BILINCLI YOK (kopya hizasi: dogru hedef zaten toGroupedDictionary).
     *
     * @template TKey of array-key
     * @template TItem
     * @param (callable(TValue, mixed): TKey) $groupKeySelectorFn
     * @param (callable(TValue, mixed): TItem)|null $itemSelectorFn
     * @return array<TKey, list<TItem|TValue>>
     */
    public function toGroupedArray(callable $groupKeySelectorFn, ?callable $itemSelectorFn = null): array;

    /**
     * Anahtar basina oge listeleri iceren Dictionary uretir (terminal).
     *
     * (2.28 m1): selector'lar YALNIZCA ($value, $key) alir.
     * CAKISMA POLITIKASI YOKTUR: ayni anahtara birden cok deger biriktirilir,
     * "duplicate" beklenen davranistir (kopya sozlesmesi).
     *
     * @template TKey
     * @template TItem
     * @param (callable(TValue, mixed): TKey) $groupKeySelectorFn
     * @param (callable(TValue, mixed): TItem)|null $itemSelectorFn
     * @return Dictionary<TKey, ArrayList<TItem|TValue>>
     */
    public function toGroupedDictionary(callable $groupKeySelectorFn, ?callable $itemSelectorFn = null): Dictionary;

    /**
     * Anahtar basina oge listeleri uretir (terminal; LookupInterface).
     *
     * Lookup::Create'in yuzey karsiligi. groupBy'dan
     * farki: groupBy LAZY akis (her tuketimde taze Lookup) uretir,
     * toLookup HEMEN inler ve LookupInterface dondurur.
     *
     * $elementSelector null ise OGE'NIN KENDISI gruba eklenir (null
     * oldugu gibi Create'e gecirilir; cagiran kimlik callable uydurmaz).
     * CAKISMA POLITIKASI YOKTUR: ayni anahtara birden cok deger
     * biriktirilir - toGrouped* paritesi, "duplicate" beklenen davranis.
     * NULL ANAHTAR TASINIR (CreateForJoin'in kavrama-disi dalindan
     * farkli; .NET Lookup paritesi - probe TL8 kilidi).
     *
     * ERISIM KAPILARI: uzerinde foreach SAYAC anahtari (0,1,...) uretir;
     * grup-anahtarli erisim offsetGet iledir ($lookup[$key]).
     *
     * @template TKey
     * @template TElement = TValue
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param (callable(TValue, mixed): TElement)|null $elementSelector
     * @param EqualityComparerInterface|null $equalityComparer grup anahtarlarini
     *        karsilastirir; groupBy ile ayni secenek.
     * @return LookupInterface<TKey, TElement>
     */
    public function toLookup(
        callable $keySelector,
        ?callable $elementSelector = null,
        ?EqualityComparerInterface $equalityComparer = null
    ): LookupInterface;

    /**
     * Anahtarlari sequential int'e cevirir. gocu: ESKI
     * NormalizeKeysIterator KALKTI; govde `values()`/`entries()`
     * kompozisyonudur (kullici onayi 14.11).
     *
     *  - preserveOldKeys=false -> anahtarlar DUSER, ogeler aynen kalir
     *    (values); sayim kisa yolu korunur (ESKI COUNT_NONE bilincli kirildi).
     *  - preserveOldKeys=true  -> eski anahtar degerin icine [key,value]
     *    tuple olarak tasinir (entries; G6a Entry sozlesmesi — ESKI
     *    KeyValuePair uretimi KALKTI).
     *
     * DONUS TIPI KOSULLUDUR: `true` dalinda oge artik TValue DEGIL
     * `array{0: mixed, 1: TValue}` tuplidir.
     *
     * @param bool $preserveOldKeys
     * @return ($preserveOldKeys is true ? EnumerableInterface<array{0: mixed, 1: TValue}> : EnumerableInterface<TValue>)
     */
    public function normalizeKeys(bool $preserveOldKeys = false): EnumerableInterface;

    #region keying (yeni yuzeyler)

    /**
     * Anahtar var mi? (terminal). containsItem'in anahtar-karsiti.
     * Ayni anahtardan birden coksa ilk karsilasma yeterlidir (lineer tarama).
     *
     *
     * @param mixed                          $key
     * @param EqualityComparerInterface|null $equalityComparer
     * @return bool
     */
    public function containsKey(mixed $key, ?EqualityComparerInterface $equalityComparer = null): bool;

    /**
     * containsKey alias'i (kullici karari 14.11: containsKey ana, has alias).
     *
     *
     * @param mixed                          $key
     * @param EqualityComparerInterface|null $equalityComparer
     * @return bool
     */
    public function has(mixed $key, ?EqualityComparerInterface $equalityComparer = null): bool;

    /**
     * Anahtar ve degeri yer degistirir (key uretir). yeni yuzeyi.
     *
     * CAKISMA POLITIKASI YOKTUR (bilincli): ayni degerden birden cok varsa
     * akis cakisan anahtarlari OLDUGU GIBI tasir; tekillik terminalde
     * cozulur (toArray(preserveKeys: true) / toDictionary KeyConflict).
     *
     * @return EnumerableInterface<mixed>
     */
    public function flip(): EnumerableInterface;

    /**
     * Her ogeyi [key, value] tuple'ina cevirir; anahtarlar sequential
     * (key+value uretir). yeni yuzeyi.
     *
     * @return EnumerableInterface<array{0: array-key, 1: TValue}>
     */
    public function entries(): EnumerableInterface;

    /**
     * Anahtarlari dusurur, degerleri sequential akisa indirger.
     *
     * @return EnumerableInterface<TValue>
     */
    public function values(): EnumerableInterface;

    /**
     * Yalnizca anahtarlardan olusan akis uretir (degerler duser; anahtar
     * object bile olsa artik deger konumundadir). yeni yuzeyi.
     *
     * @return EnumerableInterface<mixed>
     */
    public function keys(): EnumerableInterface;

    /**
     * Mevcut anahtarlari keyFn ile degistirir (key uretir).
     *
     * keyFn ($value, $index) alir — SIRALAMA INDEKSI, eski anahtar degil.
     *
     * @template TNewKey
     * @param callable(TValue, int): TNewKey $keyFn
     * @return EnumerableInterface<TValue>
     */
    public function withKeys(callable $keyFn): EnumerableInterface;

    /**
     * Her ogeyi hem yeni anahtar hem yeni deger ureterek esler (key+value
     * uretir). fn null dondururse oge ATLANIR (Laravel semantigi).
     *
     * @template TNewKey
     * @template TNew
     * @param callable(TValue, mixed): (array{0: TNewKey, 1: TNew}|null) $fn
     * @return EnumerableInterface<TNew>
     * @throws InvalidArgumentException fn dizi-degil veya 2-elemanli dizi
     *         is not an array or not a 2-element array (null excluded)
     */
    public function mapWithKeys(callable $fn): EnumerableInterface;

    /**
     * Bu akisin degerlerini baska bir anahtar akisiyla esler (key uretir).
     *
     * ESLEME: bu akisin DEGERI -> cikarinin degeri; ikinci akisin DEGERI ->
     * cikarinin ANAHTARI (ikinci akisin anahtarlari okunmaz). Akislar
     * paralel ilerler, EN KISA akis durdurur (array_combine'in esit-uzunluk
     * sartindan bilincli sapma). Iki kaynak da sayilabilirsa sayim kisa
     * yolu min(uzunluklar).
     *
     * @param iterable<mixed> $keys Anahtar kaynagi (degerleri anahtar olur).
     * @return EnumerableInterface<TValue>
     */
    public function combine(iterable $keys): EnumerableInterface;

    #endregion keying

    /**
     * Kosullu zincirleme: kosul saglanirsa $then, degilse $else (lazy).
     * Kosul ve dallar akisin
     * KENDISINI alir; kosul ILK tuketimde degerlendirilir, yalnizca secilen
     * dal calisir.
     *
     * @param bool|callable(EnumerableInterface<TValue>): bool $condition
     * @param (callable(EnumerableInterface<TValue>): EnumerableInterface<TValue>) $then
     * @param (callable(EnumerableInterface<TValue>): EnumerableInterface<TValue>)|null $else
     * @return EnumerableInterface<TValue>
     */
    public function when(bool|callable $condition, callable $then, ?callable $else = null): EnumerableInterface;

    /**
     * Akisi bir callable'a ver, dondurdugu her seyi dondur (terminal).
     *
     * @template TResult
     * @param (callable(EnumerableInterface<TValue>): TResult) $fn
     * @return TResult
     */
    public function pipe(callable $fn): mixed;

    /**
     * Predicate'e gore iki akisa boler (terminal).
     * Kaynak TEK KEZ gezilir ve
     * tamponlanir; donen iki akis bagimsiz ve yeniden-tuketilebilirdir.
     * Anahtarlar KORUNUR (duplicate ve object/float anahtarlar dahil).
     *
     * @param (callable(TValue, mixed): bool) $predicate
     * @return array{0: EnumerableInterface<TValue>, 1: EnumerableInterface<TValue>}
     *         [eslesenler, eslesmeyenler]
     */
    public function partition(callable $predicate): array;

    /**
     * @param bool $executeIterator
     * @return EnumerableInterface<TValue>
     */
    public function cache(bool $executeIterator = false):EnumerableInterface;

    #endregion linq

}