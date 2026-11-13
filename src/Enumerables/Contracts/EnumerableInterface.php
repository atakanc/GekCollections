<?php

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
use Gek\Collections\LinkedList;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\OrderedSet;
use Gek\Collections\Queue;
use Gek\Collections\SortedDictionary;
use Gek\Collections\SortedSet;
use Gek\Collections\Stack;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use IteratorAggregate;

/**
 * LINQ sorgu motorunun akis sozlesmesi.
 *
 * Zincirleme operatörler (`where/select/orderBy/...`) yeni bir
 * `EnumerableInterface` dondurur; terminal operatörler
 * (`toArray/toList/toDictionary/toCollection/count/first/...`) son degeri uretir.
 *
 * @template TValue Akista dolasan ogelerin turu.
 */
interface EnumerableInterface extends Countable
{


    #region linq

    /**
     * Bir iterator üzerinde biriktirici işlevi uygular.
     *
     * NEDEN ARGSIZ `callable`? Bu metodun accumulator'u DEĞER dondurmaz;
     * ilk parametreyi REFERANS alip mutate eder (`function (&$acc, $v) { $acc
     * ^= $v; }` semasi). PHPStan generic callable tipleri referans + void
     * dönüşünü doğru ifade edemez; generic bir imza mevcut (ve testlerdeki)
     * referans-mutasyon kullanimlarini kirardi. Dönüş zaten `mixed` oldugundan
     * generic tip akisina katkisi yok. Bu yüzden bilinçli olarak legacy
     * `callable` birakildi. (Dipnot: 4-parametre bildirimi de yanlisti; iç
     * çağırma 2 arg gonderir.)
     *
     * @param callable $fn Biriktirme işlevi; `($acc, $value)` alir, $acc'yi
     *                     referansla mutate eder (değer dönüşü kullanılmaz).
     * @param mixed|null $start İlk biriktirici değeri. Boş bırakılırsa ilk öğe kullanılır.
     * @param callable|null $resultFn Son toplayıcı değerini sonuç değerine dönüştürme işlevi.
     * @return mixed
     * @throws InvalidOperationException dizi boşsa
     */
    public function aggregate(callable $fn, mixed $start = null, ?callable $resultFn = null): mixed;

    /**
     * Bir dizinin tüm öğelerinin bir koşulu karşılayıp karşılamadığını belirler.
     *
     * @param (callable(TValue, mixed, mixed): bool) $fn
     * @return bool
     */
    public function all(callable $fn): bool;

    /**
     * Bir dizinin herhangi bir öğesinin bir koşulu karşılayıp karşılamadığını belirler.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $fn
     * @return bool
     */
    public function any(?callable $fn = null): bool;

    /**
     * Dizinin sonuna bir deger ekler.
     *
     * F.27-G2b imza daralmasi (DECISIONS 2.28 madde 1): ESKI `$key`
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
     * F.27-G2b yeni yuzeyi. Cakisma politikasi YOKTUR: eklenen anahtar
     * mevcut bir anahtarla cakissa akis IKI kaydi da tasir; tekillik
     * gerekiyorsa terminalde cozulur. Motor streaming'dir, tamponlamaz.
     *
     * @param mixed $key  Eklenecek degerin anahtari
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    public function appendKeyed(mixed $key, mixed $item): EnumerableInterface;
    /**
     * Giriş dizisinin her öğesinde belirtilmişse bir dönüştürme işlevi çağırılarak elde edilen bir sayı değerleri dizisinin ortalamasını hesaplar .
     *
     * @param (callable(TValue, mixed, mixed): (int|float|null))|null $fn
     * @return float
     */
    public function average(?callable $fn = null): float;

    /**
     *  Öğeleri belirtilen türe dönüştürür.
     *
     * @template TCast
     * @param class-string<TCast>|callable(mixed): TCast $type Tür adı veya dönüşüm işlevi.
     * @return EnumerableInterface<TCast>
     */
    public function cast(string|callable $type): EnumerableInterface;

    /**
     * Bir dizinin öğelerini en fazla verilen boyutta ( $size ) olacak şekilde parçalara ayırır
     *
     * F.27-G2b imza genislemesi: parca anahtari ureteci ($keySelector)
     * eklendi. Parca ici anahtarlar DUSER (her parca 0,1,... reindex;
     * ESKI davranis kilidi).
     *
     * @param int                                                        $size        Her parçanın maksimum boyutu.
     * @param (callable(EnumerableInterface<TValue>, int): mixed)|null   $keySelector Parca anahtari ureteci ($chunk, $index); null -> parca indeksi.
     * @return EnumerableInterface<TValue> Giriş dizisinin boyut parçalarına bölünmüş öğelerini içeren bir iterable.
     * @throws ArgumentOutOfRangeException $size değeri 1^in altında olduğunda
     */
    public function chunk(int $size, ?callable $keySelector = null): EnumerableInterface;
    /**
     * İki diziyi birleştirir.
     *
     * @param iterable<TValue> $second
     * @return EnumerableInterface<TValue>
     */
    public function concat(iterable $second):EnumerableInterface;

    /**
     * Belirtilen dizileri ilk diziyle birleştirir.
     *
     * @param iterable<TValue> ...$others İlk diziyle birleştirilecek diziler.
     * @return EnumerableInterface<TValue> Dizilerin birleştirilmiş öğelerini içeren bir Enumerable
     */
    public function concatAll(iterable ...$others):EnumerableInterface;

    /**
     * ANAHTAR-KORUYAN birlesme; cakisma politikalidir (F.27-G4 yeni yuzey).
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
     * Belirtilen bir EqualityComparer kullanarak bir dizinin belirtilen bir öğe içerip içermediğini belirler .
     *
     * @param mixed $value bulunacak değer.
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|null $comparer Değerleri karşılaştırmak için bir eşitlik karşılaştırıcısı.
     * @return bool truekaynak dizi, belirtilen değere sahip bir öğe içeriyorsa; Aksi takdirde, false.
     */
    public function containsItem(mixed $value, ?EqualityComparerInterface $comparer = null):bool;

    /**
     * Belirtilen dizideki kaç öğenin bir koşulu karşıladığını gösteren bir sayı döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $fn
     * @return int
     */
    public function count(?callable $fn = null): int;

    /**
     * Dizi boşsa verilen değere sahip tek öğeli bir iterable döndürür.
     *
     * @param mixed $default Kaynak boşsa tek öğeli iterable için değer.
     * @param mixed|null $defaultKey Kaynak boşsa tek öğeli iterable için anahtar.
     * @return EnumerableInterface<TValue>
     */
    public function defaultIfEmpty(mixed $default, mixed $defaultKey = null): EnumerableInterface;

    /**
     * Dizi içibde farklı öğeleri döndürür. Aynı öğeleri filtreler.
     *
     * @param \Gek\Collections\Contracts\EqualityComparerInterface|null $equalityComparer Değerleri karşılaştırmak için bir EqualityComparer .
     * @return EnumerableInterface<TValue> Tekrar eden öğeleri filtrelenmiş iterable
     */
    public function distinct(?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

    /**
     * Belirli bir anahtar seçici işlevine göre bir diziden farklı öğeler döndürür.
     *
     * @template TKey
     * @param (callable(TValue, mixed, mixed): TKey) $keySelectorFn
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    public function distinctBy(callable $keySelectorFn, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

    /**
     * Bir dizide belirtilen anahtardaki öğeyi döndürür.
     *
     * @param mixed $key alınacak öğenin anahtarı
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue> : TValue)
     * @throws ArgumentOutOfRangeException anahtar, dizinin sınırları dışındasa
     */
    public function elementAt(mixed $key, bool $includeKey = false): mixed;

    /**
     * Bir dizide belirtilen anahtardaki öğeyi döndürür. Öğe bulunamazsa verilen varsayılan ($default) değeri döndürür.
     *
     * @template TDefault Bulunamayan öğenin yerine döndürülecek varsayılan değerin türü.
     * @param mixed $key alınacak öğenin anahtarı
     * @param TDefault $default öğe bulunamamsı durumunda döndürülecek varsayılan değer.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @param mixed|null $defaultKey öğe bulunamamsı durumunda döndürülecek varsayılan değerin anahtarı.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue|TDefault> : TValue|TDefault)
     */
    public function elementAtOrDefault(mixed $key, mixed $default, bool $includeKey = false, mixed $defaultKey = null,): mixed;

    /**
     * Bir dizide belirtilen anahtardaki öğeyi döndürür. Öğe bulunamazsa NULL döndürür.
     *
     * @param mixed $key alınacak öğenin anahtarı
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    public function elementAtOrNull(mixed $key, bool $includeKey = false): mixed;

    /**
     * Akisi tuketir, her oge icin yan etki cagrir (terminal).
     *
     * F.27-G2b yeni yuzeyi. peek'ten farki: peek tembel/non-terminaldir
     * (akis tuketilene kadar action calismaz, zincir devam eder); each
     * cagri aninda akisin TAMAMINI tuketir ve HICBIR sey dondurmez.
     *
     * @param (callable(TValue, mixed): void) $action ($value, $key) alir.
     * @return void
     */
    public function each(callable $action): void;


    /**
     *  boş bir IEnumerable döndürür.
     * @return EnumerableInterface<mixed>
     */
    public static function Empty(): EnumerableInterface;

    /**
     * Değerleri karşılaştırmak için belirtilen EqualityComparer öğesini kullanarak iki dizinin  küme farkını üretir.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function except(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Belirli bir  seçici işlevine göre iki dizinin küme farkını üretir.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(mixed, mixed, mixed): TKey) $selectorFn
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function exceptBy(iterable $second, callable $selectorFn, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Yalnizca verilen anahtarlara sahip ogeleri tutar (F.27-G4 yeni yuzey;
     * anahtarlar KORUNUR).
     *
     * @param iterable<mixed>                $keys
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    public function only(iterable $keys, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

    /**
     * Verilen anahtarlara sahip ogeleri DISLER (F.27-G4 yeni yuzey;
     * anahtarlar KORUNUR). only'nun negasyonu.
     *
     * @param iterable<mixed>                $keys
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    public function exceptKey(iterable $keys, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;

    /**
     * Belirli bir koşulu karşılayan bir dizideki ilk öğeyi döndürür. Koşul verilmezse ilk öğeyi döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue> : TValue)
     * @throws InvalidOperationException
     */
    public function first(?callable $whereFn = null, bool $includeKey = false): mixed;

    /**
     *  Koşul verilmişse dizinin bir koşulu karşılayan ilk öğesini, verilmemişse dizinin ilk öğesini veya böyle bir öğe bulunmazsa belirtilen bir varsayılan değeri döndürür.
     *
     * @template TDefault Bulunamayan öğenin yerine döndürülecek varsayılan değerin türü.
     * @param TDefault $defaultValue Dizi boşsa döndürülecek varsayılan değer.
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @param mixed|null $defaultKey Dizi boşsa döndürülecek varsayılan değerin anahtarı.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue|TDefault> : TValue|TDefault)
     */
    public function firstOrDefault(mixed $defaultValue, ?callable $whereFn = null, bool $includeKey = false, mixed $defaultKey = null): mixed;


    /**
     *  Koşul verilmişse dizinin bir koşulu karşılayan ilk öğesini, verilmemişse dizinin ilk öğesini veya böyle bir öğe bulunmazsa NULL döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    public function firstOrNull(?callable $whereFn = null, bool $includeKey = false): mixed;
    /**
     * keySelector'a gore gruplar (grup anahtari akis anahtari olur).
     *
     * F.27-G5a sozlesme gocui (DECISIONS 2.28 m1 + KE karari):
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
     * F.27-G5a yeni yuzeyi: groupBy + resultSelector kompozisyonudur (ayri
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
     * F.27-G5a yeni yuzeyi: groupBy + resultSelector kompozisyonu.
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
     * F.27-G5b sozlesme gocui (DECISIONS 2.28 m1): seciciler YALNIZCA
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
     * Değerleri karşılaştırmak için belirtilen EqualityComparer kullanarak iki dizinin küme kesişimini üretir .
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function intersect(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Belirtilen bir tuş seçici işlevine göre iki dizinin küme kesişimini üretir.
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
     * F.27-G5b sozlesme gocui (DECISIONS 2.28 m1): seciciler YALNIZCA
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
     * F.27-G5b yeni yuzeyi. Eslesme varsa cardinal carpim uygulanir (ic oge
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
     * F.27-G5b yeni yuzeyi. ROL TAKASI: burada INNER gezilir, OUTER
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
    public function fullJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface;
    /**
     * Belirli bir koşulu karşılayan bir dizinin son öğesini döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue> : TValue)
     * @throws InvalidOperationException
     */
    public function last(?callable $whereFn = null, bool $includeKey = false): mixed;

    /**
     * Bir koşulu karşılayan bir dizinin son öğesini veya böyle bir öğe bulunmazsa belirtilen bir varsayılan değeri döndürür.
     *
     * @template TDefault Bulunamayan öğenin yerine döndürülecek varsayılan değerin türü.
     * @param TDefault $defaultValue Dizi boşsa döndürülecek varsayılan değer.
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Her öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @param mixed|null $defaultKey Dizi boşsa döndürülecek varsayılan değer,m anahtarı.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue|TDefault> : TValue|TDefault)
     */
    public function lastOrDefault(mixed $defaultValue, ?callable $whereFn = null, bool $includeKey = false, mixed $defaultKey = null): mixed;

    /**
     * Bir koşulu karşılayan bir dizinin son öğesini veya böyle bir öğe bulunmazsa null döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    public function lastOrNull(?callable $whereFn = null, bool $includeKey = false): mixed;

    /**
     * Genel bir dizinin her öğesinde bir dönüştürme işlevini çağırır ve elde edilen maksimum değeri döndürür.
     *
     * F.27-G1 (DECISIONS 2.28): selectorFn select'e devredilir; tek-akis callable
     * sozlesmesi geregi YALNIZCA ($value, $key) alir (parent kaldirildi).
     *
     * @param (callable(TValue, mixed): (int|float))|null $selectorFn Her öğeye uygulanacak bir dönüştürme işlevi.
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için Comparer
     * @return int|float Dizideki maksimum değer.
     */
    public function max(?callable $selectorFn = null, ComparerInterface|callable|null $comparer = null): int|float;

    /**
     * Belirtilen bir anahtar seçici işlevine ve anahtar karşılaştırıcıya göre genel bir sıradaki maksimum değeri döndürür.
     *
     * @template TKey
     * @param (callable(TValue, mixed, mixed): TKey)|null $selectorFn
     * @param ComparerInterface|(callable(TKey, TKey): int)|null $comparer
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    public function maxBy(?callable $selectorFn = null, ComparerInterface|callable|null $comparer = null, bool $includeKey = false): mixed;

    /**
     * Genel bir dizinin her öğesinde bir dönüştürme işlevini çağırır ve elde edilen minumum değeri döndürür.
     *
     * F.27-G1 (DECISIONS 2.28): selectorFn select'e devredilir; tek-akis callable
     * sozlesmesi geregi YALNIZCA ($value, $key) alir (parent kaldirildi).
     *
     * @param (callable(TValue, mixed): (int|float))|null $selectorFn Her öğeye uygulanacak bir dönüştürme işlevi.
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için Comparer
     * @return int|float Dizideki minimum değer.
     */
    public function min(?callable $selectorFn = null, ComparerInterface|callable|null $comparer = null): int|float;

    /**
     * Belirtilen bir anahtar seçici işlevine ve anahtar karşılaştırıcıya göre genel bir sıradaki minimum değeri döndürür.
     *
     * @template TKey
     * @param (callable(TValue, mixed, mixed): TKey)|null $selectorFn
     * @param ComparerInterface|(callable(TKey, TKey): int)|null $comparer
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    public function minBy(?callable $selectorFn = null, ComparerInterface|callable|null $comparer = null, bool $includeKey = false): mixed;

    /**
     * Belirtilen bir türe göre bir Enumerable öğesinin öğelerini filtreler .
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
     * Bir dizinin öğelerini artan düzende sıralar.
     *
     * @param ComparerInterface|(callable(TValue, TValue): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    public function order(ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Belirli bir karşılaştırıcıyı kullanarak bir dizinin öğelerini artan düzende sıralar.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    public function orderBy(callable $selectorFn, ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Belirli bir karşılaştırıcıyı kullanarak bir dizinin öğelerini azalan düzende sıralar.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    public function orderByDescending(callable $selectorFn, ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Bir dizinin öğelerini abahtarına göre artan düzende sıralar.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için bir Comparer
     * @return OrderedEnumerableInterface<TValue> Öğeleri sıralanan bir OrderedEnumerable
     */
    public function orderByKey(ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Bir dizinin öğelerini abahtarına göre azalan düzende sıralar.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için bir Comparer
     * @return OrderedEnumerableInterface<TValue> Öğeleri sıralanan bir OrderedEnumerable
     */
    public function orderByKeyDescending(ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Bir dizinin öğelerini azalan düzende sıralar.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için bir Comparer
     * @return OrderedEnumerableInterface<TValue> Öğeleri sıralanan bir OrderedEnumerable
     */
    public function orderDescending(ComparerInterface|callable|null $comparer = null): OrderedEnumerableInterface;

    /**
     * Her oge icin yan etki calistirir; akisa dokunmaz (non-terminal).
     *
     * F.27-G2b yeni yuzeyi. Yan etki TEMBEL'dir: akis tuketilene kadar
     * action hic calismaz; peek() cagrisi tek basina HICBIR sey yapmaz
     * (LINQ deferred execution). Anahtarlar ve sayim kisa yolu korunur.
     * each ile karistirmayin: each terminaldir, cagri aninda tuketir.
     *
     * @param (callable(TValue, mixed): void) $action ($value, $key) alir.
     * @return EnumerableInterface<TValue>
     */
    public function peek(callable $action): EnumerableInterface;

    /**
     * Dizinin başına bir değer ekler.
     *
     * F.27-G2b imza daralmasi (DECISIONS 2.28 madde 1): ESKI `$key`
     * parametresi KALDIRILDI. Anahtarli ekleme ayri yuzeydedir
     * (prependKeyed). Bu yuzey akisin anahtarlarina DOKUNMAZ; eklenen
     * deger akisin basina kendi akis konumunda eklenir.
     *
     * @param mixed $item Kaynak dizinin başına eklenecek değer
     * @return EnumerableInterface<TValue> item ile başlayan yeni bir dizi
     */
    public function prepend(mixed $item): EnumerableInterface;

    /**
     * Dizinin başına ANAHTARLI bir deger ekler (key'li akis icin).
     *
     * F.27-G2b yeni yuzeyi. Cakisma politikasi YOKTUR; tekillik
     * gerekiyorsa terminalde cozulur. Bas-model enjekte edilen kaydi
     * AKISTAN ONCE yayinladigi icin sonsuz akista da calisir.
     *
     * @param mixed $key  Eklenecek degerin anahtari
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    public function prependKeyed(mixed $key, mixed $item): EnumerableInterface;
    /**
     * Belirli bir aralıkta bir tam sayı dizisi oluşturur.
     *
     * @param int $start Dizideki ilk tamsayının değeri.
     * @param int $count Oluşturulacak sıralı tam sayıların sayısı.
     * @return EnumerableInterface<int> Bir dizi sıralı tamsayı içeren bir Enumerable
     * @throws ArgumentOutOfRangeException count0'dan küçükse
     */
    public static function range(int $start, int $count): EnumerableInterface;

    /**
     * Tekrarlanan bir değer içeren bir dizi oluşturur.
     *
     * @param mixed $item Tekrarlanacak değer.
     * @param int $count Oluşturulan dizide değerin tekrarlanma sayısı.
     * @return EnumerableInterface<mixed> Yinelenen bir değer içeren bir Enumerable
     * @throws ArgumentOutOfRangeException count0'dan küçükse
     */
    public static function repeat(mixed $item, int $count): EnumerableInterface;

    /**
     * Bir dizideki öğelerin sırasını tersine çevirir.
     *
     * @return EnumerableInterface<TValue> Öğeleri giriş dizisininkilere ters sırada karşılık gelen bir dizi.
     */
    public function reverse(): EnumerableInterface;

    /**
     * Ogeleri rastgele sirada yayar (key korunur). Siralama zincirini DUSER.
     *
     * F.27-G3 yeni yuzeyi. Motor ShuffleIterator (tamponlar, karistirir);
     * sayim kisa yolu korunur. PHP varsayilan PRNG; kriptografik degil.
     *
     * @return EnumerableInterface<TValue>
     */
    public function shuffle(): EnumerableInterface;

    /**
     * Dizinin her bir öğesini yeni bir forma yansıtır.
     *
     * F.27-G1 (DECISIONS 2.28): seçici YALNIZCA ($value, $key) alır; ESKI
     * 3. argüman (akış/parent) ve 2. seçici (keySelectorFn) kaldırıldı
     * (kullanım ölçümü 0). Anahtarlar aynen korunur.
     *
     * @template TSelected
     * @param (callable(TValue, mixed): TSelected) $selectorFn
     * @return EnumerableInterface<TSelected>
     */
    public function select(callable $selectorFn): EnumerableInterface;

    /**
     * Bir dizinin her öğesini bir IEnumerable<T> olarak yansıtır , elde edilen dizileri tek bir dizi halinde düzleştirir ve buradaki her öğe üzerinde bir sonuç seçici işlevi çağırır.
     *
     * @template TSelected
     * @param (callable(TValue, mixed, mixed): iterable<TSelected>) $collectionSelector
     * @return EnumerableInterface<TSelected>
     */
    public function selectMany(callable $collectionSelector): EnumerableInterface;

    /**
     * Iki akisi ERISIM SIRASIYLA deger bazinda karsilastirir (LINQ
     * SequenceEqual semantigi; madde 2.17, F.25-C).
     *
     * compareKeys = true (LINQ'dan BILINCLI genisleme; madde 1.8 remove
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
        ?EqualityComparerInterface $equalityComparer = null,
        bool $compareKeys = false
    ): bool;

    /**
     * Dizinin belirtilen koşulu karşılayan tek öğesini döndürür ve bu türden birden fazla öğe varsa bir istisna atar.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Bir öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue> : TValue)
     * @throws InvalidOperationException Hiçbir öğe koşulu karşılamazsa veya birden fazla eleman koşulu sağlarsa ya da kaynak dizisi boş.
     */
    public function single(?callable $whereFn = null, bool $includeKey = false): mixed;

    /**
     * Belirli bir koşulu karşılayan bir dizinin tek öğesini veya böyle bir öğe yoksa belirtilen bir varsayılan değeri döndürür; birden fazla öğe koşulu karşılıyorsa bu yöntem bir istisna atar.
     *
     * @template TDefault Bulunamayan öğenin yerine döndürülecek varsayılan değerin türü.
     * @param TDefault $defaultValue Dizi boşsa döndürülecek varsayılan değer.
     * @param mixed|null $defaultValueKeu Dizi boşsa döndürülecek varsayılan değerim anahtarı.. [sic: parametre adı tarihsel; BC kırılmadı]
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Bir öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue|TDefault> : TValue|TDefault)
     * @throws InvalidOperationException Birden fazla eleman koşulu sağlarsa.
     */
    public function singleOrDefault(mixed $defaultValue, mixed $defaultValueKeu = null, ?callable $whereFn = null, bool $includeKey = false): mixed;

    /**
     * Belirli bir koşulu karşılayan bir dizinin tek öğesini veya böyle bir öğe yoksa null döndürür; birden fazla öğe koşulu karşılıyorsa bu yöntem bir istisna atar.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Bir öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     * @throws InvalidOperationException Birden fazla eleman koşulu sağlarsa.
     */
    public function singleOrNull(?callable $whereFn = null, bool $includeKey = false): mixed;

    /**
     * Bir dizideki belirli sayıda öğeyi atlar ve ardından kalan öğeleri döndürür.
     *
     * @param int $count Kalan öğeler döndürülmeden önce atlanacak öğe sayısı.
     * @return EnumerableInterface<TValue> Girdi dizisinde belirtilen "count"tan sonra oluşan öğeleri içeren bir Enumerable.
     */
    public function skip(int $count): EnumerableInterface;

    /**
     * Kaynak koleksiyonun sonundan belirtilen sayı kadar öğeleri atlanmış olarak kaynaktan öğeleri içeren yeni bir dizi döndürür.
     *
     * @param int $count Koleksiyonun sonundan çıkarılacak öğelerin sayısı.
     * @return EnumerableInterface<TValue>
     */
    public function skipLast(int $count): EnumerableInterface;


    /**
     * Belirtilen koşul doğru olduğu sürece bir dizideki öğeleri atlar ve ardından kalan öğeleri döndürür.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    public function skipWhile(callable $whereFn): EnumerableInterface;

    /**
     * Kosul DOGRU OLANA KADAR atlar; gectikten sonra bir daha atmaz
     * (skipWhile'in negasyonu).
     *
     * F.27-G2b yeni yuzeyi. Anahtarlar korunur.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    public function skipUntil(callable $whereFn): EnumerableInterface;

    /**
     * Giriş dizisinin her bir öğesinde bir dönüştürme işlevi çağrılarak elde edilen  değerleri dizisinin toplamını hesaplar .
     *
     * @param (callable(TValue, mixed, mixed): (int|float|\GMP))|null $selectorFn
     * @return int|float|\GMP
     */
    public function sum(?callable $selectorFn = null): int|float|\GMP;

    /**
     * Bir dizinin başlangıcından itibaren belirtilen sayıda bitişik öğeyi döndürür.
     *
     * @param int $count Döndürülecek öğelerin sayısı.
     * @return EnumerableInterface<TValue> Giriş dizisinin başlangıcından itibaren belirtilen sayıda öğeyi içeren bir Enumerable
     */
    public function take(int $count): EnumerableInterface;

    /**
     * Kaynağın sonundan belirtilen sayıda öğeleri içeren yeni bir Enumerable döndürür.
     *
     * @param int $count Koleksiyonun sonundan alınacak öğe sayısı.
     * @return EnumerableInterface<TValue> Kaynak dizinin sonundan belirtilen sayıda  öğelerini içeren yeni bir Enumerable.
     */
    public function takeLast(int $count): EnumerableInterface;

    /**
     * Belirtilen koşul doğru olduğu sürece bir diziden öğeler döndürür.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    public function takeWhile(callable $whereFn): EnumerableInterface;

    /**
     * Kosul DOGRU OLANA KADAR alir (takeWhile'in negasyonu).
     *
     * F.27-G2b yeni yuzeyi: `takeWhile(fn) == takeUntil(not fn)`.
     * Ilk-oge-esik semantigi takeWhile ile birebirdir: kosul ilk ogede
     * true ise akis HIC baslamaz. Anahtarlar korunur.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    public function takeUntil(callable $whereFn): EnumerableInterface;

    /**
     * Bir Enumerable den bir dizi oluşturur.
     *
     * @param bool $preserveKeys
     * @return array<array-key, TValue>
     * @throws \TypeError
     */
    public function toArray(bool $preserveKeys = false): array;

    /**
     * Belirli bir anahtar seçici işlevine, bir karşılaştırıcıya ve bir öğe seçici işlevine göre bir Enumerable öğesinden bir Dictionary oluşturur .
     *
     * @template TKey
     * @template TValue2
     * @param (callable(TValue, mixed, mixed): TKey)|null $keySelector
     * @param (callable(TValue, mixed, mixed): TValue2)|null $elementSelector
     * @param EqualityComparerInterface|null $comparer
     * @return DictionaryInterface<TKey, TValue2>
     * @throws InvalidOperationException
     */
    public function toDictionary(?callable $keySelector = null, ?callable $elementSelector = null, ?EqualityComparerInterface $comparer = null): DictionaryInterface;

    /**
     * Akistan degerleri koruyan bir liste uretir (anahtarlar DUSER).
     *
     * Donmus karar (madde 2.17 revizyon, F.25): anahtarlar dusurulur,
     * preserveKeys YOK. Anahtari korumak isteyen `select` ile KVP uretip
     * `toDictionary` kullanir. Somut tip ArrayList'tir (docblock ile daralir).
     *
     * @return ArrayList<TValue>
     */
    public function toList(): ListInterface;

    /**
     * Istenen koleksiyon tipini uretir (madde 2.17, F.25).
     *
     * options sozlesmesi (tip x opsiyon matrisi README'de):
     *  - "comparer" (ComparerInterface|callable): yalniz Sorted* tipleri (madde 2.11)
     *  - "equalityComparer" (EqualityComparerInterface): yalniz hash tipleri
     * Bilinmeyen anahtar veya tipe ait olmayan anahtar -> InvalidArgumentException.
     * capacity options'a GIRMEZ (madde 2.26).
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
     * Numaralandırmayı zorlamadan bir dizideki öğelerin sayısını belirlemeye çalışır.
     *
     * @param int $count Bu yöntem geri döndüğünde, kaynaktaki öğelerin sayısını veya numaralandırma olmadan sayı belirlenemezse 0'ı içerir.
     * @return bool true kaynak sayısı numaralandırma olmadan belirlenebiliyorsa; Aksi takdirde, false.
     */
    public function tryGetNonEnumeratedCount(int &$count): bool;

    /**
     * Verilen dizi ile küme birleşimini içeren Enumerable oluşturur.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function union(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface;

    /**
     * Belirtilen bir  seçici işlevine göre iki dizinin küme birleşimini üretir.
     *
     * F.27-G4 (DECISIONS 2.28 m1): keySelector YALNIZCA ($value, $key) alır;
     * ikinci akış da selector'dan geçer (motor sozlesmesi — SetTrait
     * docblock'unun uclu genellemesinden farkli olarak unionBy'da ikinci
     * akışa DA selector uygulanır, .NET UnionBy paritesi).
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    public function unionBy(iterable $second, callable $keySelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface;



    /**
     * Bir koşul işlevini kullanarak bir değer dizisini filtreler.
     *
     * F.27-G1 (DECISIONS 2.28): yargıç YALNIZCA ($value, $key) alır; ESKI
     * 3. argüman (akış/parent) kaldırıldı (kullanım ölçümü 0).
     *
     * @param (callable(TValue, mixed): bool) $fn
     * @return EnumerableInterface<TValue>
     */
    public function where(callable $fn): EnumerableInterface;

    /**
     * Sonuçların bir dizisini üreterek, iki ya da üç dizinin karşılık gelen öğelerine belirtilen bir işlevi uygular.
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
     * F.27-G3: ESKI SortIterator (asort + array_reverse) KALKTI; sort*
     * ailesi order* ALIAS'ina devreder (tek siralama motoru, key korur,
     * stabil). DECISIONS 2.28 sozlesmesi.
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
     * @template TKey of array-key
     * @template TItem
     * @param (callable(TValue, mixed, mixed): TKey) $groupKeySelectorFn
     * @param (callable(TValue, mixed, mixed): TItem)|null $itemSelectorFn
     * @return array<TKey, list<TItem|TValue>>
     */
    public function toGroupedArray(callable $groupKeySelectorFn, ?callable $itemSelectorFn = null): array;

    /**
     * @template TKey
     * @template TItem
     * @param (callable(TValue, mixed, mixed): TKey) $groupKeySelectorFn
     * @param (callable(TValue, mixed, mixed): TItem)|null $itemSelectorFn
     * @return Dictionary<TKey, ArrayList<TItem|TValue>>
     */
    public function toGroupedDictionary(callable $groupKeySelectorFn, ?callable $itemSelectorFn = null): Dictionary;

    /**
     * @param bool $preverseOldKeys
     * @return EnumerableInterface<TValue>
     */
    public function normalizeKeys(bool $preverseOldKeys = false):EnumerableInterface;

    /**
     * @param bool $executeIterator
     * @return EnumerableInterface<TValue>
     */
    public function cache(bool $executeIterator = false):EnumerableInterface;

    #endregion linq

}