<?php

namespace Gek\Collections\Enumerables;

use ArrayAccess;
use ArrayIterator;
use EmptyIterator;
use Exception;
use Gek\Collections\ArrayList;
use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Contracts\GroupingInterface;
use Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\Enumerables\Iterators\CachedIterator;
use Gek\Collections\Enumerables\Iterators\CastIterator;
use Gek\Collections\Enumerables\Iterators\ChunkIterator;
use Gek\Collections\Enumerables\Iterators\ConcatIterator;
use Gek\Collections\Enumerables\Iterators\DefaultIfEmptyIterator;
use Gek\Collections\Enumerables\Iterators\DistinctByIterator;
use Gek\Collections\Enumerables\Iterators\DistinctIterator;
use Gek\Collections\Enumerables\Iterators\ExceptByIterator;
use Gek\Collections\Enumerables\Iterators\ExceptIterator;
use Gek\Collections\Enumerables\Iterators\KeyFilterIterator;use Gek\Collections\Enumerables\Iterators\MergeIterator;
use Gek\Collections\Enumerables\Iterators\GroupedIterator;
use Gek\Collections\Enumerables\Iterators\Grouping;
use Gek\Collections\Enumerables\Iterators\GroupJoinIterator;
use Gek\Collections\Enumerables\Iterators\InjectIterator;
use Gek\Collections\Enumerables\Iterators\IntersectByIterator;
use Gek\Collections\Enumerables\Iterators\IntersectIterator;
use Gek\Collections\Enumerables\Iterators\FullJoinIterator;
use Gek\Collections\Enumerables\Iterators\JoinIterator;
use Gek\Collections\Enumerables\Iterators\KeyedInjectIterator;
use Gek\Collections\Enumerables\Iterators\LeftJoinIterator;
use Gek\Collections\Enumerables\Iterators\RightJoinIterator;
use Gek\Collections\Enumerables\Iterators\NormalizeKeysIterator;use Gek\Collections\Enumerables\Iterators\OfTypeIterator;
use Gek\Collections\Enumerables\Iterators\OrderedIterator;
use Gek\Collections\Enumerables\Iterators\PeekIterator;
use Gek\Collections\Enumerables\Iterators\RangeIterator;
use Gek\Collections\Enumerables\Iterators\RepeatIterator;
use Gek\Collections\Enumerables\Iterators\ReverseIterator;
use Gek\Collections\Enumerables\Iterators\SelectIterator;
use Gek\Collections\Enumerables\Iterators\SelectManyIterator;
use Gek\Collections\Enumerables\Iterators\ShuffleIterator;
use Gek\Collections\Enumerables\Iterators\SkipIterator;
use Gek\Collections\Enumerables\Iterators\SkipLastIterator;
use Gek\Collections\Enumerables\Iterators\SkipWhileIterator;
use Gek\Collections\Enumerables\Iterators\TakeIterator;
use Gek\Collections\Enumerables\Iterators\TakeLastIterator;
use Gek\Collections\Enumerables\Iterators\TakeWhileIterator;
use Gek\Collections\Enumerables\Iterators\UnionByIterator;
use Gek\Collections\Enumerables\Iterators\UnionIterator;
use Gek\Collections\Enumerables\Iterators\WhereIterator;
use Gek\Collections\Enumerables\Iterators\ZipIterator;
use Gek\Collections\EqualityComparer;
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
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Utils\SequenceHelper;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\GekCollectionsException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Exceptions\NotSupportedException;
use Gek\Collections\Iterators\StreamIterator;
use Gek\Collections\Iterators\StringIterator;
use Gek\Collections\Enumerables\Iterators\LimitIterator;
use Iterator;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * LINQ akis motorunun somut implementasyonu. Tembel (lazy); kaynagi sarmalar.
 *
 * @template TValue Akista dolasan ogelerin turu.
 *
 * @implements EnumerableInterface<TValue>
 * @implements IteratorAggregate<array-key, TValue>
 */
class Enumerable implements EnumerableInterface, IteratorAggregate, JsonSerializable
{

    #region fields

    /**
     * MADDE 4.12 / M6 (fabrika modeli): bu akis iterator TASIMAZ, iterator
     * FABRIKASI tasir. Her terminal tuketimi (foreach, count, toArray,
     * elementAt, ...) fabrikadan TAZE zincir ceker. Eski tasarim
     * getIterator() SONUCUNU sabitledigi icin generator kaynakli
     * koleksiyonlarda count()+toArray() kalibi kiriliyordu (4.12 bloker);
     * fabrika bunu yapisal olarak cozer ve eleman basina dispatch
     * eklemez (M3/M4 sarmalayicinin hiz RED'ine karsit).
     *
     * @var \Closure():Iterator<array-key, TValue>
     */
    protected \Closure $_factory;

    /**
     * Sayim fabrikasi (K-1): tryCountCalculate'in instanceof zincirinin
     * yerini alir. null = sayim enumerasyon gerektirir (O(n)).
     *
     * @var \Closure():int|null
     */
    protected ?\Closure $_countFn = null;

    /**
     * OrderedEnumerable icin: siralama sarmalayicisi SOYULMUS taban
     * fabrika. thenBy zinciri her adimda bu fabrikadan bastan kurar.
     *
     * @var \Closure():Iterator<array-key, TValue>|null
     */
    protected ?\Closure $_baseFactory = null;

    /** derive() kurali: sayim GECERSIZ (varsayilan — guvenli taraf). */
    private const COUNT_NONE = 'none';

    /** derive() kurali: sayim kaynaktan oldugu gibi devralinir. */
    private const COUNT_INHERIT = 'inherit';

    /** derive() kurali: bos kaynak 1 ogeye cikirilir (defaultIfEmpty). */
    private const COUNT_DEFAULT_IF_EMPTY = 'defaultIfEmpty';

    /** derive() kurali: kaynak sayim + 1 (append/prepend/appendKeyed/prependKeyed). */
    private const COUNT_PLUS_ONE = 'plusOne';
    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, TValue>|\Closure():Iterator<array-key, TValue> $source
     *        Kaynak: Iterator, IteratorAggregate, dizi, generator veya
     *        (dahili) iterator fabrikasi. IteratorAggregate'de getIterator()
     *        SONUCU degil kendisi saklanir; her tuketimde yeniden cagrilir.
     * @param \Closure():int|null $countFn Dahili: sayim fabrikasi.
     */
    public function __construct(iterable|\Closure $source, ?\Closure $countFn = null)
    {
        // Zincir duzlestirme: Enumerable'i sarmalamak yerine fabrikasini
        // devral (eski convertToIterator'daki $mixed->_iterable karsiligi).
        if ($source instanceof self) {
            $this->_factory = $source->_factory;
            $this->_countFn = $source->_countFn;
            return;
        }
        if ($source instanceof \Closure) {
            $this->_factory = $source;
            $this->_countFn = $countFn;
            return;
        }
        $this->_factory = self::factoryOf($source);
        $this->_countFn = $countFn ?? self::countFactoryOf($source);
    }

    #endregion ctor

    #region derive (madde 4.12 M6: fabrika zinciri uretimi)

    /**
     * Zincirde yeni bir `Enumerable` uretir (madde 4.12 M6 fabrika modeli).
     *
     * `$wrap` alt zincirin TAZE iterator'unu alip bu halkain iterator'unu
     * kurar; zincir iterator AGACI degil closure ZINCIRI olarak yasir ve
     * her tuketimde bastan kurulur. Halka kuran ctor'larin hicbiri tuketim
     * yapmaz (F.21-5 keşif kaniti), kurulum O(1)'dir.
     *
     * SAYIM DEVRİ HARITASI (eski tryCountCalculate zincirinin karsiligi):
     *   devralir : cast, ordered, reverse, select, sort
     *   duzeltir : skip/skipLast -> max(0, c - n) ; take/takeLast -> min(n, c)
     *              defaultIfEmpty -> c == 0 ? 1 : c
     *              append/prepend/appendKeyed/prependKeyed -> c + 1
     *   gecersiz : where, distinct(By), except(By), intersect(By), union(By),
     *              groupBy, join, groupJoin, selectMany, skipWhile, takeWhile,
     *              zip, chunk, ofType, concat, limit, normalizeKeys, cache
     *
     * @template TDerived
     * @param \Closure(Iterator):Iterator<array-key, TDerived> $wrap
     * @param 'none'|'inherit'|'defaultIfEmpty'|'plusOne'|array{0:'skip'|'take',1:int} $countRule
     * @return self<TDerived>
     */
    protected function derive(\Closure $wrap, string|array $countRule = self::COUNT_NONE): self
    {
        $inner = $this->_factory;
        return new self(
            static fn(): \Iterator => $wrap($inner()),
            $this->deriveCount($countRule)
        );
    }

    /**
     * derive() icin sayim fabrikasi kurar. Kaynak sayilamiyorsa (null)
     * her kural null dondurur — sayim O(n)e duser, sonuc yanlis olmaz.
     *
     * @param 'none'|'inherit'|'defaultIfEmpty'|'plusOne'|array{0:'skip'|'take',1:int} $countRule
     * @return \Closure():int|null
     */
    private function deriveCount(string|array $countRule): ?\Closure
    {
        if ($countRule === self::COUNT_NONE) {
            return null;
        }
        if ($countRule === self::COUNT_INHERIT) {
            return $this->_countFn;
        }
        $inner = $this->_countFn;
        if ($inner === null) {
            return null;
        }
        if ($countRule === self::COUNT_DEFAULT_IF_EMPTY) {
            return static function () use ($inner): int {
                $c = $inner();
                return $c === 0 ? 1 : $c;
            };
        }
        if ($countRule === self::COUNT_PLUS_ONE) {
            return static fn(): int => $inner() + 1;
        }
        [$op, $n] = $countRule;
        if ($n < 0) {
            // Eski tryCountCalculate: negatif atlamada sayim BELIRSIZ.
            return null;
        }
        return $op === 'skip'
            ? static fn(): int => max(0, $inner() - $n)
            : static fn(): int => min($n, $inner());
    }

    /**
     * derive()nin HAM sayim fabrikasi alan varyanti (F.27-G4).
     *
     * Cok kaynakli motorlarin (concat/concatAll/zip) sayim kurali, tek
     * kaynakli COUNT_* sabitleriyle ifade edilemez: kaynak sayilabilirlikleri
     * KOMBINE edilmelidir (toplam / en kisa). Kural, cagiran taraf
     * sumCount()/minCount() ile kurar; burasi yalnizca fabrikayi tasir.
     *
     * @template TDerived
     * @param \Closure(Iterator):Iterator<array-key, TDerived> $wrap
     * @param \Closure():int|null $countFn
     * @return self<TDerived>
     */
    protected function deriveWithCount(\Closure $wrap, ?\Closure $countFn): self
    {
        $inner = $this->_factory;
        return new self(
            static fn(): \Iterator => $wrap($inner()),
            $countFn
        );
    }

    /**
     * Sayim fabrikalarini TOPLAR (F.27-G4 concat/concatAll; karar 7).
     *
     * ConcatIterator::findCount paritesi: kaynaklarin TAMAMI sayilabilirse
     * toplam, biri sayilamiyorsa null (notr cevap — tuketici tam sayar,
     * sonuc yine dogru).
     *
     * @param array<int, \Closure():int|null> $counts
     * @return \Closure():int|null
     */
    private static function sumCount(array $counts): ?\Closure
    {
        foreach ($counts as $c) {
            if ($c === null) {
                return null;
            }
        }
        return static function () use ($counts): int {
            $sum = 0;
            foreach ($counts as $c) {
                $sum += $c();
            }
            return $sum;
        };
    }

    /**
     * Sayim fabrikalarinin EN KISASI (F.27-G4 zip; karar 7).
     *
     * ZipIterator::findCount paritesi: kaynaklarin TAMAMI sayilabilirse
     * min(boyutlar), biri sayilamiyorsa null.
     *
     * @param array<int, \Closure():int|null> $counts
     * @return \Closure():int|null
     */
    private static function minCount(array $counts): ?\Closure
    {
        foreach ($counts as $c) {
            if ($c === null) {
                return null;
            }
        }
        return static function () use ($counts): int {
            $sizes = [];
            foreach ($counts as $c) {
                $sizes[] = $c();
            }
            return min($sizes);
        };
    }

    #endregion derive


    #region statics

    /**
     * @template WValue
     * @param iterable<WValue>|WValue $iterable
     * @return self<WValue>
     */
    public static function wrap(mixed $iterable): self
    {
        return new self(self::factoryOf($iterable), self::countFactoryOf($iterable));
    }

    /**
     * Kaynaktan iterator FABRIKASI uretir (madde 4.12 M6).
     *
     * Kritik fark (eski convertToIterator'a karsi): IteratorAggregate
     * dalinda getIterator() SONUCU degil cAGRISI saklanir. Koleksiyonlarin
     * uretici govdesi koleksiyonun icinde yasadigi icin (4.12) generator
     * dondurmeleri artik zinciri kirmez — her tuketim taze uretir.
     *
     * @return \Closure():Iterator
     */
    public static function factoryOf(mixed $mixed): \Closure
    {
        if ($mixed instanceof Enumerable) {
            return $mixed->_factory;
        }
        if ($mixed instanceof Iterator) {
            return static fn(): Iterator => $mixed;
        }
        if ($mixed instanceof IteratorAggregate) {
            return static fn(): Iterator => self::iteratorize($mixed);
        }
        if (is_array($mixed)) {
            return static fn(): Iterator => new ArrayIterator($mixed);
        }
        if (is_string($mixed)) {
            // Eski davranis paritesi: StringIterator ctor'u kod noktasi
            // dogrulamasi yapar (gecersiz kodlama -> InvalidArgumentException);
            // uretim closure DISINDA kalir ki hata zamanlamasi degismesin.
            // StringIterator rewind edilebilir; ayni ornek yeniden kullanilabilir.
            $strIt = new StringIterator($mixed);
            return static fn(): Iterator => $strIt;
        }
        if (is_object($mixed)) {
            return static function () use ($mixed): \Generator {
                foreach ($mixed as $k => $v) {
                    yield $k => $v;
                }
            };
        }
        if (is_resource($mixed)) {
            return static fn(): Iterator => new StreamIterator($mixed);
        }
        throw new GekCollectionsException('Unsupported type for Enumerable::wrap.');
    }

    /**
     * Kaynak sayilabiliyorsa O(1) sayim fabrikasi uretir; sayim
     * enumerasyon gerektiriyorsa null (madde 4.12 M6, K-1).
     *
     * IteratorAggregate'da aggregate'in KENDI count()'su kullanilir;
     * 10 koleksiyonun hepsinde aggregate ve iterator sayimi esittir
     * (eski tryCountCalculate'in Countable kapisiyla ayni semantik).
     *
     * @return \Closure():int|null
     */
    private static function countFactoryOf(mixed $mixed): ?\Closure
    {
        if ($mixed instanceof Enumerable) {
            return $mixed->_countFn;
        }
        if (is_array($mixed)) {
            // Dizi Countable DEGIL (count() kabul eder, instanceof
            // hayir). Eski zincirde dizi once ArrayIterator'a donusup
            // Countable kapisindan gecerdi; burada dogrudan cozulur.
            return static fn(): int => count($mixed);
        }
        if ($mixed instanceof \Countable) {
            return static fn(): int => count($mixed);
        }
        return null;
    }

    /**
     * Traversable'i taze Iterator'a cevirir.
     *
     * OrderedIterator/ShuffleIterator gibi IteratorAggregate halkalar fabrika
     * zincirine Iterator olarak girmelidir (eski convertToIterator'in
     * IteratorAggregate dali getIterator() sonucunu verirdi - davranis
     * paritesi; bu motorlar siralama/karistirmayi getIterator()'da yapar,
     * yani islem her tuketimde tazelenir).
     *
     * @param \Traversable<mixed, mixed> $t
     */
    protected static function iteratorize(\Traversable $t): Iterator
    {
        // Traversable = Iterator | IteratorAggregate birlesimi; her
        // IteratorAggregate katmani getIterator() ile soyulur (runtime'da
        // koleksiyon getIterator'lari Iterator dondurur, dongu 1 turda
        // cikar; dongu yalnizca ic ice aggregate'e karsi savunmalidir).
        $guard = 0;
        while ($t instanceof IteratorAggregate) {
            $t = $t->getIterator();
            if (++$guard > 16) {
                throw new GekCollectionsException('iteratorize: nested IteratorAggregate depth exceeded.');
            }
        }
        if (!$t instanceof Iterator) {
            throw new GekCollectionsException('iteratorize: Traversable did not resolve to Iterator.');
        }
        return $t;
    }

    /**
     * Tek seferlik Iterator uretimi (BC: haric kullanicilar icin durur).
     * Dahili akis factoryOf() uzerindendir.
     */
    public static function convertToIterator(mixed $mixed): Iterator
    {
        return (self::factoryOf($mixed))();
    }

    #endregion statics

    #region IteratorAggregate

    /**
     * Retrieve an external iterator
     * @link https://php.net/manual/en/iteratoraggregate.getiterator.php
     * @return Iterator<array-key, TValue>
     * @throws Exception on failure.
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return ($this->_factory)();
    }

    #endregion IteratorAggregate

    #region EnumerableInterface


    /**
     * Bir iterator üzerinde biriktirici işlevi uygular.
     *
     * NEDEN ARGSIZ `callable`? Bu metodun accumulator'u DEĞER dondurmaz; ilk
     * parametreyi REFERANS alip mutate eder (`function (&$acc, $v) { $acc ^=
     * $v; }` semasi). PHPStan generic callable tipleri referans + void
     * dönüşünü doğru ifade edemez; generic bir imza mevcut ve testlerdeki
     * referans-mutasyon kullanimlarini kirardi. Dönüş zaten `mixed`
     * oldugundan generic tip akisina katkisi yok. Bilinçli olarak legacy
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
    #[\Override]
    public function aggregate(callable $fn, mixed $start = null, ?callable $resultFn = null): mixed    {
        $it = ($this->_factory)();
        $it->rewind();
        if (!$it->valid()) {
            throw new InvalidOperationException('The iterator does not contain any elements.');
        }
        $total = $start;
        if ($total === null) {
            $total = $it->current();
            $it->next();
        }
        while ($it->valid()) {
            $fn($total, $it->current());
            $it->next();
        }
        return $resultFn === null ? $total : $resultFn($total);
    }

    /**
     * Bir dizinin tüm öğelerinin bir koşulu karşılayıp karşılamadığını belirler.
     *
     * @param (callable(TValue, mixed, mixed): bool) $fn
     * @return bool
     */
    #[\Override]
    public function all(callable $fn): bool
    {
        foreach ($this->getIterator() as $k => $v) {
            if (!$fn($v, $k, $this)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Bir dizinin herhangi bir öğesinin bir koşulu karşılayıp karşılamadığını belirler.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $fn
     * @return bool
     */
    #[\Override]
    public function any(?callable $fn = null): bool
    {
        if ($fn === null) {
            $it = ($this->_factory)();
            $it->rewind();
            return $it->valid();
        }

        foreach ($this->getIterator() as $k => $v) {
            if ($fn($v, $k, $this)) {
                return true;
            }
        }
        return false;


    }

    /**
     * Dizinin sonuna bir deger ekler.
     *
     * F.27-G2b imza daralmasi (DECISIONS 2.28 madde 1): ESKI `$key`
     * parametresi KALDIRILDI. Anahtarli ekleme → appendKeyed.
     *
     * KAE: anahtarlar DUSER, akis 0,1,2... yeniden indekslenir
     * (InjectIterator). Anahtar korunumu gerekiyorsa appendKeyed.
     *
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function append(mixed $item): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new InjectIterator($it, $item, atHead: false)),
            self::COUNT_PLUS_ONE
        );
    }

    /**
     * Dizinin sonuna ANAHTARLI bir deger ekler.
     *
     * F.27-G2b yeni yuzeyi. Cakisma politikasi YOKTUR: eklenen anahtar
     * mevcut bir anahtarla cakissa akis IKI kaydi da tasir; tekillik
     * gerekiyorsa terminalde cozulur. Motor streaming'dir, tamponlamaz.
     *
     * KAE: mevcut anahtarlar KORUNUR, bir tane eklenir (KeyedInjectIterator).
     *
     * @param mixed $key  Eklenecek degerin anahtari
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function appendKeyed(mixed $key, mixed $item): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new KeyedInjectIterator($it, $key, $item, atHead: false)
            ),
            self::COUNT_PLUS_ONE
        );
    }    /**
     * Giriş dizisinin her öğesinde belirtilmişse bir dönüştürme işlevi çağırılarak elde edilen bir sayı değerleri dizisinin ortalamasını hesaplar .
     *
     * @param (callable(TValue, mixed, mixed): (int|float|null))|null $fn
     * @return float
     */
    #[\Override]
    public function average(?callable $fn = null): float
    {
        $sum = 0;
        $count = 0;
        if ($fn === null) {
            foreach ($this->getIterator() as $v) {
                if ($v !== null) {
                    $sum += $v;
                    $count++;
                }
            }
        } else {
            foreach ($this->getIterator() as $k => $v) {
                $v = $fn($v, $k, $this);
                if ($v !== null) {
                    $sum += $v;
                    $count++;
                }
            }
        }
        if ($count === 0) {
            return 0;
        }
        return $sum / $count;
    }

    /**
     *  Öğeleri belirtilen türe dönüştürür.
     *
     * @template TCast
     * @param class-string<TCast>|callable(mixed): TCast $type Tür adı veya dönüşüm işlevi.
     * @return EnumerableInterface<TCast>
     */
    #[\Override]
    public function cast(callable|string $type): EnumerableInterface
    {

        // Eager dogrulama paritesi: CastIterator ctor'u gecersiz tip
        // adinda InvalidArgumentException atar (zamanlama degismesin).
        new CastIterator(new ArrayIterator([]), $type);
        return $this->derive(
            static fn(Iterator $it): Iterator => new CastIterator($it, $type),
            self::COUNT_INHERIT
        );
    }


    /**
     * Bir dizinin öğelerini en fazla verilen boyutta ( $size ) olacak şekilde parçalara ayırır
     *
     * F.27-G2b imza genislemesi: parca anahtari ureteci ($keySelector)
     * eklendi (DECISIONS 2.28 madde 1: keySelector dogal imzasinda
     * ($chunk, $index) alir). Parca ici anahtarlar DUSER (her parca
     * 0,1,... reindex; ESKI davranis kilidi).
     *
     * @param int                                                      $size        Her parçanın maksimum boyutu.
     * @param (callable(EnumerableInterface<TValue>, int): mixed)|null $keySelector Parca anahtari ureteci; null -> parca indeksi (0,1,...).
     * @return EnumerableInterface<TValue> Giriş dizisinin boyut parçalarına bölünmüş öğelerini içeren bir iterable.
     * @throws ArgumentOutOfRangeException $size değeri 1^in altında olduğunda
     */
    #[\Override]
    public function chunk(int $size, ?callable $keySelector = null): EnumerableInterface
    {
        // Eager dogrulama paritesi: ChunkIterator ctor'u $size < 1 i
        // FIRLATIR. Fabrika tembel oldugundan kural, zincir kurulumunda
        // ayni kaynaktan (ctor) azalir — mesaj/bir kaynak, zamanlama eski.
        new ChunkIterator(new ArrayIterator([]), $size);
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new ChunkIterator($it, $size, false, $keySelector))
        );
    }

    /**
     * Iki akisi uca uca ekler; anahtarlar DUSER, TEKILLIK YOKTUR
     * (F.27-G4 sozlesme gocui: ESKI anahtar-koruma birakildi, akis
     * 0,1,2... yeniden indekslenir; anahtarli birlesme isteyen merge
     * kullanir). Sayim kisa yolu (karar 7): iki kaynak da sayilabilirse
     * TOPLAM.
     *
     * @param iterable<TValue> $second
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function concat(iterable $second): EnumerableInterface
    {
        $secondFactory = self::factoryOf($second);
        return $this->deriveWithCount(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new ConcatIterator([$it, $secondFactory()])
            ),
            self::sumCount([$this->_countFn, self::countFactoryOf($second)])
        );
    }

    /**
     * Belirtilen dizileri ilk diziyle birleştirir.
     *
     * @param iterable<TValue> ...$others İlk diziyle birleştirilecek diziler.
     * @return EnumerableInterface<TValue> Dizilerin birleştirilmiş öğelerini içeren bir \Gek\Collections\Enumerables\Enumerable
     */
    #[\Override]
    public function concatAll(iterable ...$others): EnumerableInterface
    {
        $factories = array_map(static fn(iterable $o): \Closure => self::factoryOf($o), $others);
        $counts = [$this->_countFn];
        foreach ($others as $other) {
            $counts[] = self::countFactoryOf($other);
        }
        return $this->deriveWithCount(
            static function (Iterator $it) use ($factories): Iterator {
                $parts = [$it];
                foreach ($factories as $f) {
                    $parts[] = $f();
                }
                return self::iteratorize(new ConcatIterator($parts));
            },
            self::sumCount($counts)
        );
    }

    /**
     * ANAHTAR-KORUYAN birlesme; cakisma politikalidir (F.27-G4 yeni yuzey).
     *
     * concat/union'dan farki: anahtar korunur ve cakisma KeyConflict ile
     * cozulur. Tam-buffering yapar (politikanin anlamli olmasi icin mevcut
     * anahtarlar gorulmelidir); karsiliginda findCount sayiyi KESIN bilir.
     * Sayim fabrikasi KURULMAZ (karar 7): tam-buffering sayimi cift-is
     * uretiririrdi, sayim O(n)'e duser (sonuc yine dogru).
     *
     * @param iterable<TValue>                   $other
     * @param EqualityComparerInterface|null     $equalityComparer callable KABUL ETMEZ
     * @param KeyConflict                        $onConflict
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function merge(
        iterable $other,
        ?EqualityComparerInterface $equalityComparer = null,
        KeyConflict $onConflict = KeyConflict::Throw
    ): EnumerableInterface {
        $otherFactory = self::factoryOf($other);
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new MergeIterator($it, $otherFactory(), $equalityComparer, $onConflict)
            )
        );
    }

    /**
     * Belirtilen bir EqualityComparer kullanarak bir dizinin belirtilen bir öğe içerip içermediğini belirler .
     *
     * @param mixed $value bulunacak değer.
     * @param EqualityComparerInterface|null $comparer Değerleri karşılaştırmak için bir eşitlik karşılaştırıcısı.
     * @return bool truekaynak dizi, belirtilen değere sahip bir öğe içeriyorsa; Aksi takdirde, false.
     */
    #[\Override]
    public function containsItem(mixed $value, ?EqualityComparerInterface $comparer = null): bool
    {
        $comparer = $comparer ?? EqualityComparer::Default();
        foreach ($this as $i) {
            if ($comparer->equalsObjects($value, $i)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Belirtilen dizideki kaç öğenin bir koşulu karşıladığını gösteren bir sayı döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $fn
     * @return int
     */
    #[\Override]
    public function count(?callable $fn = null): int
    {
        if ($fn !== null) {
            $count = 0;
            foreach ($this as $k => $v) {
                if ($fn($v, $k, $this)) {
                    $count++;
                }
            }
            return $count;
        }
        if ($this->_countFn !== null) {
            return ($this->_countFn)();
        }
        $count = 0;
        // Sayim her zaman TAZE iterator uzerinden yapilir; onceki bir
        // tuketimin birakabileceği konum durumu miras alinmaz.
        foreach (($this->_factory)() as $v) {
            $count++;
        }
        return $count;
    }

    /**
     * Dizi boşsa verilen değere sahip tek öğeli bir iterable döndürür.
     *
     * @param mixed $default Kaynak boşsa tek öğeli iterable için değer.
     * @param mixed|null $defaultKey Kaynak boşsa tek öğeli iterable için anahtar.
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function defaultIfEmpty(mixed $default, mixed $defaultKey = null): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new DefaultIfEmptyIterator($it, $default, $defaultKey)),
            self::COUNT_DEFAULT_IF_EMPTY
        );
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
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new DistinctIterator($it, $equalityComparer))
        );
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
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new DistinctByIterator($it, $keySelectorFn, $equalityComparer))
        );
    }

    /**
     * Bir dizide belirtilen anahtardaki öğeyi döndürür.
     *
     * @param mixed $key alınacak öğenin anahtarı
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue> : TValue)
     * @throws ArgumentOutOfRangeException anahtar, dizinin sınırları dışındasa
     */
    #[\Override]
    public function elementAt(mixed $key, bool $includeKey = false): mixed
    {
        $it = ($this->_factory)();
        if ($it instanceof ArrayAccess) {
            // offsetExists kontrolu: anahtar yoksa docblock'un vaat ettigi
            // throw akisina ilerlenir (PHP "Undefined array key" uyarisi degil).
            if ($it->offsetExists($key)) {
                $res = $it[$key];
                if (!$includeKey) {
                    return $res;
                }
                return new KeyValuePair($key, $res);
            }
        } else {
            $ec = EqualityComparer::Default();
            foreach ($this as $k => $v) {
                if ($ec->equalsObjects($key, $k)) {
                    if (!$includeKey) {
                        return $v;
                    }
                    return new KeyValuePair($k, $v);
                }
            }
        }

        throw new ArgumentOutOfRangeException('Index was out of range.', argumentName: 'key');
    }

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
    #[\Override]
    public function elementAtOrDefault(mixed $key, mixed $default, bool $includeKey = false, mixed $defaultKey = null): mixed
    {
        $it = ($this->_factory)();
        if ($it instanceof ArrayAccess) {
            if ($it->offsetExists($key)) {
                $res = $it[$key];
                if (!$includeKey) {
                    return $res;
                }
                return new KeyValuePair($key, $res);
            }
            if (!$includeKey) {
                return $default;
            }
            return new KeyValuePair($defaultKey, $default);
        }
        $ec = EqualityComparer::Default();
        foreach ($this as $k => $v) {
            if ($ec->equalsObjects($key, $k)) {
                if (!$includeKey) {
                    return $v;
                }
                return new KeyValuePair($k, $v);
            }
        }

        if (!$includeKey) {
            return $default;
        }
        return new KeyValuePair($defaultKey, $default);

    }

    /**
     * Bir dizide belirtilen anahtardaki öğeyi döndürür. Öğe bulunamazsa NULL döndürür.
     *
     * @param mixed $key alınacak öğenin anahtarı
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    #[\Override]
    public function elementAtOrNull(mixed $key, bool $includeKey = false): mixed
    {
        $it = ($this->_factory)();
        if ($it instanceof ArrayAccess) {
            if ($it->offsetExists($key)) {
                $res = $it[$key];
                if (!$includeKey) {
                    return $res;
                }
                return new KeyValuePair($key, $res);
            }
            return null;
        }
        $ec = EqualityComparer::Default();
        foreach ($this as $k => $v) {
            if ($ec->equalsObjects($key, $k)) {
                if (!$includeKey) {
                    return $v;
                }
                return new KeyValuePair($k, $v);
            }
        }
        return null;
    }

    /**
     * Akisi tuketir, her oge icin yan etki cagrir (terminal).
     *
     * F.27-G2b yeni yuzeyi. peek ile karistirmayin: peek tembel ve
     * non-terminaldir (akis tuketilene kadar action calismaz, zincir
     * devam eder); each cagri aninda akisin TAMAMINI tuketir ve HICBIR
     * sey dondurmez. Callable 2-parametre sozlesmesi: ($value, $key)
     * (DECISIONS 2.28 m1).
     *
     * @param (callable(TValue, mixed): void) $action
     * @return void
     */
    #[\Override]
    public function each(callable $action): void
    {
        foreach ($this as $k => $v) {
            $action($v, $k);
        }
    }
    /**
     *  boş bir IEnumerable döndürür.
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public static function Empty(): EnumerableInterface
    {
        return new self(new EmptyIterator());
    }
    /**
     * Değerleri karşılaştırmak için belirtilen EqualityComparer öğesini kullanarak iki dizinin  küme farkını üretir.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function except(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new ExceptIterator($it, self::factoryOf($second)(), $comparer))
        );
    }

    /**
     * Belirli bir  seçici işlevine göre iki dizinin küme farkını üretir.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(mixed, mixed, mixed): TKey) $selectorFn
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function exceptBy(iterable $second, callable $selectorFn, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new ExceptByIterator($it, self::factoryOf($second)(), $selectorFn, $comparer))
        );
    }

    /**
     * Yalnizca verilen anahtarlara sahip ogeleri tutar (F.27-G4 yeni yuzey;
     * anahtarlar KORUNUR).
     *
     * Motor iki yollu (KeyFilterIterator): equalityComparer null ve tum
     * anahtarlar int|string ise native hash tablosu (isset O(1)); aksi
     * halde HashSet (object/float anahtar, ozel esitlik). Anahtar kumesi
     * kurulumda TAMAMPONLANIR — generator girdisinde tek-tuketim korumasi.
     *
     * @param iterable<mixed>                $keys
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function only(iterable $keys, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface
    {
        // G4 goc notu: anahtar kumesi ZIRINCIK KURULUMUNDA tamponlanir.
        // Fabrika modeli her tuketimde yeni motor kurar; ham generator
        // ikinci tuketimde bitmis olurdu (KeyFilterIterator docblock'unun
        // "kume kurulumda tamponlanir" sozlesmesi zincir seviyesinde
        // gerceklestirildi — anahtar kumesi kuctur, tamponlama bedava).
        $keyList = is_array($keys) ? $keys : iterator_to_array($keys, false);
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new KeyFilterIterator($it, $keyList, $equalityComparer, KeyFilterIterator::MODE_ONLY)
            )
        );
    }

    /**
     * Verilen anahtarlara sahip ogeleri DISLER (F.27-G4 yeni yuzey;
     * anahtarlar KORUNUR). only'nun negasyonu — ayni motor, MODE_EXCEPT.
     *
     * @param iterable<mixed>                $keys
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function exceptKey(iterable $keys, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface
    {
        // Tamponlama gerekcesi only() ile ayni (bkz. only goc notu).
        $keyList = is_array($keys) ? $keys : iterator_to_array($keys, false);
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new KeyFilterIterator($it, $keyList, $equalityComparer, KeyFilterIterator::MODE_EXCEPT)
            )
        );
    }

    /**
     * Belirli bir koşulu karşılayan bir dizideki ilk öğeyi döndürür. Koşul verilmezse ilk öğeyi döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue> : TValue)
     * @throws InvalidOperationException
     */
    #[\Override]
    public function first(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if ($whereFn === null) {
            foreach ($this as $k => $v) {
                if (!$includeKey) {
                    return $v;
                }
                return new KeyValuePair($k, $v);
            }
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        foreach ($this as $k => $v) {
            if ($whereFn($v, $k, $this)) {
                if (!$includeKey) {
                    return $v;
                }
                return new KeyValuePair($k, $v);
            }
        }
        throw new InvalidOperationException('The sequence contains no matching element.');
    }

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
    #[\Override]
    public function firstOrDefault(mixed $defaultValue, ?callable $whereFn = null, bool $includeKey = false, mixed $defaultKey = null): mixed
    {
        if ($whereFn === null) {
            foreach ($this as $k => $v) {
                if (!$includeKey) {
                    return $v;
                }
                return new KeyValuePair($k, $v);
            }
            if (!$includeKey) {
                return $defaultValue;
            }
            return new KeyValuePair($defaultKey, $defaultValue);
        }
        foreach ($this as $k => $v) {
            if ($whereFn($v, $k, $this)) {
                if (!$includeKey) {
                    return $v;
                }
                return new KeyValuePair($k, $v);
            }
        }
        if (!$includeKey) {
            return $defaultValue;
        }
        return new KeyValuePair($defaultKey, $defaultValue);
    }

    /**
     *  Koşul verilmişse dizinin bir koşulu karşılayan ilk öğesini, verilmemişse dizinin ilk öğesini veya böyle bir öğe bulunmazsa NULL döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    #[\Override]
    public function firstOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if ($whereFn === null) {
            foreach ($this as $k => $v) {
                if (!$includeKey) {
                    return $v;
                }
                return new KeyValuePair($k, $v);
            }
            return null;
        }
        foreach ($this as $k => $v) {
            if ($whereFn($v, $k, $this)) {
                if (!$includeKey) {
                    return $v;
                }
                return new KeyValuePair($k, $v);
            }
        }
        return null;
    }

    /**
     * Bir dizinin öğelerini belirtilen bir tuş seçici işlevine göre gruplandırır ve her gruptan ve anahtarından bir sonuç değeri oluşturur. Anahtar değerler, belirtilen bir karşılaştırıcı kullanılarak karşılaştırılır ve her grubun öğeleri, belirtilen bir işlev kullanılarak tahmin edilir.
     *
     * F.27-G5a (DECISIONS 2.28 m1 + KE karari):
     *  - callable'lar YALNIZCA ($value, $key) alir (3. parametre kaldirildi).
     *  - $elementSelector NULL ISE oge'nin kendisi gruba eklenir (motor
     *    karsilar; ESKI `fn($i) => $i` sarmalayicisi kalkti).
     *  - resultSelector verilirse akisin ANAHTARI grup anahtari olmaya
     *    devam eder (ESKI applyResultSelector yolu PHP sayac anahtari
     *    uretiyor, toArray(true) grup anahtarini kaybediyordu — kusurdu).
     *  - Motor durum TASIMAZ: her tuketimde taze Lookup (G4 kalibi).
     *
     * @template TKey
     * @template TElement
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param (callable(TValue, mixed): TElement)|null $elementSelector
     * @param (callable(TKey, GroupingInterface<TKey, TElement>): mixed)|null $resultSelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<\Gek\Collections\Enumerables\Contracts\GroupingInterface<TKey, TElement>>
     */
    #[\Override]
    public function groupBy(callable $keySelector, ?callable $elementSelector = null, ?callable $resultSelector = null, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new GroupedIterator($it, $keySelector, $elementSelector, $comparer, $resultSelector)
            )
        );
    }

    /**
     * Anahtar basina (key, count) ciftleri uretir (key uretir).
     *
     * F.27-G5a yeni yuzeyi (kopya kalibi): ayri motor URETMEZ — groupBy +
     * resultSelector kompozisyonudur. Gruplama (hash kovalari, ilk-gorunme
     * sirasi, ec uygulamasi) tek yerde, GroupedIterator'da yasir.
     *
     * KAE: akis anahtari GRUP ANAHTARIDIR, sayac degil; boylece
     * `countBy(...)->toArray(true)` -> ['tek'=>2,'cift'=>2] calisir.
     *
     * @template TKey
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<KeyValuePair<TKey, int>>
     */
    #[\Override]
    public function countBy(callable $keySelector, ?EqualityComparerInterface $equalityComparer = null): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new GroupedIterator(
                $it,
                $keySelector,
                null,
                $equalityComparer,
                static fn(mixed $key, Grouping $grouping): KeyValuePair
                    => new KeyValuePair($key, $grouping->count())
            ))
        );
    }

    /**
     * Anahtar basina biriktirme yapar (key uretir).
     *
     * F.27-G5a yeni yuzeyi (kopya kalibi): groupBy + resultSelector
     * kompozisyonu; ayri motor yok.
     *
     * accumulator her grup icin $seed'den baslar; ucuncu parametre olarak
     * GRUP ANAHTARI alir (elemanin akis anahtari DEGIL — Grouping yalnizca
     * deger biriktirir, elemanin geldigi anahtari saklamaz).
     *
     * @template TKey
     * @template TAccumulate
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param TAccumulate $seed Grup basina baslangic degeri.
     * @param (callable(TAccumulate, TValue, mixed): TAccumulate) $accumulator
     * @param EqualityComparerInterface|null $equalityComparer
     * @return EnumerableInterface<KeyValuePair<TKey, TAccumulate>>
     */
    #[\Override]
    public function aggregateBy(
        callable $keySelector,
        mixed $seed,
        callable $accumulator,
        ?EqualityComparerInterface $equalityComparer = null
    ): EnumerableInterface {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new GroupedIterator(
                $it,
                $keySelector,
                null,
                $equalityComparer,
                static function (mixed $key, Grouping $grouping) use ($seed, $accumulator): KeyValuePair {
                    $result = $seed;
                    foreach ($grouping as $element) {
                        $result = $accumulator($result, $element, $key);
                    }

                    return new KeyValuePair($key, $result);
                }
            ))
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
        // Fabrika modeli: ic kaynak her tuketimde TAZE uretilir (dışarıda bir
        // kez üretip paylaşmak generator kaynaklı zincirleri ikinci turda
        // bitirirdi — G4 concat/zip kalıbı).
        $innerFactory = self::factoryOf($inner);
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new GroupJoinIterator($it, $innerFactory(), $outerKeySelector, $innerKeySelector, $resultSelector, $comparer)
            )
        );
    }

    /**
     * Değerleri karşılaştırmak için belirtilen EqualityComparer kullanarak iki dizinin küme kesişimini üretir .
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function intersect(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new IntersectIterator($it, self::factoryOf($second)(), $comparer))
        );
    }

    /**
     * Belirtilen bir tuş seçici işlevine göre iki dizinin küme kesişimini üretir.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(mixed, mixed, mixed): TKey) $keySelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function intersectBy(iterable $second, callable $keySelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {

        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new IntersectByIterator($it, self::factoryOf($second)(), $keySelector, $comparer))
        );
    }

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
        // Fabrika modeli: ic kaynak her tuketimde TAZE uretilir (G4 concat/zip
        // kalibi — disarida bir kez uretip paylasmak generator kaynakli
        // zincirleri ikinci turda bitirirdi).
        $innerFactory = self::factoryOf($inner);
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new JoinIterator($it, $innerFactory(), $outerKeySelector, $innerKeySelector, $resultSelector, $comparer)
            )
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
        $innerFactory = self::factoryOf($inner);
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new LeftJoinIterator($it, $innerFactory(), $outerKeySelector, $innerKeySelector, $resultSelector, $equalityComparer)
            )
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
        $innerFactory = self::factoryOf($inner);
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new RightJoinIterator($it, $innerFactory(), $outerKeySelector, $innerKeySelector, $resultSelector, $equalityComparer)
            )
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
        $innerFactory = self::factoryOf($inner);
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new FullJoinIterator($it, $innerFactory(), $outerKeySelector, $innerKeySelector, $resultSelector, $equalityComparer)
            )
        );
    }

    /**
     * Belirli bir koşulu karşılayan bir dizinin son öğesini döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue> : TValue)
     * @throws InvalidOperationException
     */
    #[\Override]
    public function last(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        $last = $this->lastOrNull($whereFn, $includeKey);
        if ($last !== null) {
            return $last;
        }
        throw new InvalidOperationException('The sequence contains no elements.');
    }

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
    #[\Override]
    public function lastOrDefault(mixed $defaultValue, ?callable $whereFn = null, bool $includeKey = false, mixed $defaultKey = null): mixed
    {
        $last = $this->lastOrNull($whereFn, $includeKey);
        if ($last === null) {
            $last = $includeKey ? new KeyValuePair($defaultKey, $defaultValue) : $defaultValue;
        }
        return $last;
    }

    /**
     * Bir koşulu karşılayan bir dizinin son öğesini veya böyle bir öğe bulunmazsa null döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    #[\Override]
    public function lastOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        if ($whereFn === null) {
            $last = null;
            foreach ($this as $k => $v) {
                $last = new KeyValuePair($k, $v);
            }
            return $includeKey ? $last : $last?->getValue();
        }

        $last = null;
        foreach ($this as $k => $v) {
            if ($whereFn($v, $k, $this)) {
                $last = new KeyValuePair($k, $v);
            }
        }
        return $includeKey ? $last : $last?->getValue();
    }

    /**
     * Genel bir dizinin her öğesinde bir dönüştürme işlevini çağırır ve elde edilen maksimum değeri döndürür.
     *
     * F.27-G1 (DECISIONS 2.28): selectorFn select'e devredilir; select tek-akis
     * callable sozlesmesi geregi YALNIZCA ($value, $key) alir (parent kaldirildi).
     *
     * @param (callable(TValue, mixed): (int|float))|null $selectorFn Her öğeye uygulanacak bir dönüştürme işlevi.
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için Comparer
     * @return int|float Dizideki maksimum değer.
     */
    #[\Override]
    public function max(?callable $selectorFn = null, callable|ComparerInterface|null $comparer = null): int|float
    {
        if ($selectorFn !== null) {
            return $this->select($selectorFn)
                ->max(null, $comparer);
        }
        $hasValue = false;
        $value = null;
        if ($comparer !== null) {
            foreach ($this as $x) {
                if ($hasValue) {
                    if ($comparer($value, $x) < 0) {
                        $value = $x;
                    }

                } else {
                    $hasValue = true;
                    $value = $x;
                }
            }
        } else {
            foreach ($this as $x) {
                if ($hasValue) {
                    if ($x > $value) {
                        $value = $x;
                    }

                } else {
                    $hasValue = true;
                    $value = $x;
                }
            }
        }
        return $hasValue ? $value : 0;
    }

    /**
     * Belirtilen bir anahtar seçici işlevine ve anahtar karşılaştırıcıya göre genel bir sıradaki maksimum değeri döndürür.
     *
     * @template TKey
     * @param (callable(TValue, mixed, mixed): TKey)|null $selectorFn
     * @param ComparerInterface|(callable(TKey, TKey): int)|null $comparer
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    #[\Override]
    public function maxBy(?callable $selectorFn = null, callable|ComparerInterface|null $comparer = null, bool $includeKey = false): mixed
    {
        if ($comparer === null) {
            $comparer = Comparer::Default();
        }
        $hasValue = false;
        $value = null;
        $checkVal = null;
        foreach ($this as $k => $v) {
            if ($hasValue) {
                $curVal = $selectorFn !== null ?
                    $selectorFn($v, $k, $this) :
                    $v;
                if ($comparer($checkVal, $curVal) < 0) {
                    $value = new KeyValuePair($k, $v);
                    $checkVal = $curVal;
                }


            } else {
                $hasValue = true;
                $value = new KeyValuePair($k, $v);
                $checkVal = $selectorFn !== null ?
                    $selectorFn($v, $k, $this) :
                    $v;
            }
        }
        if (!$hasValue) {
            return null;
        }
        return $includeKey ? $value : $value->getValue();
    }

    /**
     * Genel bir dizinin her öğesinde bir dönüştürme işlevini çağırır ve elde edilen minumum değeri döndürür.
     *
     * F.27-G1 (DECISIONS 2.28): selectorFn select'e devredilir; select tek-akis
     * callable sozlesmesi geregi YALNIZCA ($value, $key) alir (parent kaldirildi).
     *
     * @param (callable(TValue, mixed): (int|float))|null $selectorFn Her öğeye uygulanacak bir dönüştürme işlevi.
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için Comparer
     * @return int|float Dizideki minimum değer.
     */
    #[\Override]
    public function min(?callable $selectorFn = null, callable|ComparerInterface|null $comparer = null): int|float
    {
        if ($selectorFn !== null) {
            return $this->select($selectorFn)
                ->min(null, $comparer);
        }
        $hasValue = false;
        $value = null;
        if ($comparer !== null) {
            foreach ($this as $x) {
                if ($hasValue) {
                    if ($comparer($x, $value) < 0) {
                        $value = $x;
                    }

                } else {
                    $hasValue = true;
                    $value = $x;
                }
            }
        } else {
            foreach ($this as $x) {
                if ($hasValue) {
                    if ($x < $value) {
                        $value = $x;
                    }

                } else {
                    $hasValue = true;
                    $value = $x;
                }
            }
        }
        return $hasValue ? $value : 0;
    }

    /**
     * Belirtilen bir anahtar seçici işlevine ve anahtar karşılaştırıcıya göre genel bir sıradaki minimum değeri döndürür.
     *
     * @template TKey
     * @param (callable(TValue, mixed, mixed): TKey)|null $selectorFn
     * @param ComparerInterface|(callable(TKey, TKey): int)|null $comparer
     * @param bool $includeKey
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     */
    #[\Override]
    public function minBy(?callable $selectorFn = null, callable|ComparerInterface|null $comparer = null, bool $includeKey = false): mixed
    {
        if ($comparer === null) {
            $comparer = Comparer::Default();
        }
        $hasValue = false;
        $value = null;
        $checkVal = null;
        foreach ($this as $k => $v) {
            if ($hasValue) {
                $curVal = $selectorFn !== null ?
                    $selectorFn($v, $k, $this) :
                    $v;
                if ($comparer($curVal, $checkVal) < 0) {
                    $value = new KeyValuePair($k, $v);
                    $checkVal = $curVal;
                }


            } else {
                $hasValue = true;
                $value = new KeyValuePair($k, $v);
                $checkVal = $selectorFn !== null ?
                    $selectorFn($v, $k, $this) :
                    $v;
            }
        }
        if (!$hasValue) {
            return null;
        }
        return $includeKey ? $value : $value->getValue();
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
        return $this->derive(
            static fn(Iterator $it): Iterator => new OfTypeIterator($it, $typeName)
        );
    }

    /**
     * Bir dizinin öğelerini artan düzende sıralar.
     *
     * @param ComparerInterface|(callable(TValue, TValue): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function order(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return new OrderedEnumerable(
            $this->_factory,
            [[null, $comparer, false]],
            $this->_countFn
        );
    }

    /**
     * Belirli bir karşılaştırıcıyı kullanarak bir dizinin öğelerini artan düzende sıralar.
     *
     * F.27-G3 (DECISIONS 2.28 m1): seçici YALNIZCA ($value, $key) alır.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function orderBy(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return new OrderedEnumerable(
            $this->_factory,
            [[$selectorFn, $comparer, false]],
            $this->_countFn
        );
    }

    /**
     * Belirli bir karşılaştırıcıyı kullanarak bir dizinin öğelerini azalan düzende sıralar.
     *
     * F.27-G3 (DECISIONS 2.28 m1): seçici YALNIZCA ($value, $key) alır.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function orderByDescending(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return new OrderedEnumerable(
            $this->_factory,
            [[$selectorFn, $comparer, true]],
            $this->_countFn
        );
    }

    /**
     * Bir dizinin öğelerini abahtarına göre artan düzende sıralar.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için bir Comparer
     * @return OrderedEnumerableInterface<TValue> Öğeleri sıralanan bir OrderedEnumerable
     */
    #[\Override]
    public function orderByKey(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return new OrderedEnumerable(
            $this->_factory,
            [[fn($i, $k) => $k, $comparer, false]],
            $this->_countFn
        );
    }

    /**
     * Bir dizinin öğelerini abahtarına göre azalan düzende sıralar.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için bir Comparer
     * @return OrderedEnumerableInterface<TValue> Öğeleri sıralanan bir OrderedEnumerable
     */
    #[\Override]
    public function orderByKeyDescending(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return new OrderedEnumerable(
            $this->_factory,
            [[fn($i, $k) => $k, $comparer, true]],
            $this->_countFn
        );
    }

    /**
     * Bir dizinin öğelerini azalan düzende sıralar.
     *
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için bir Comparer
     * @return OrderedEnumerableInterface<TValue> Öğeleri sıralanan bir OrderedEnumerable
     */
    #[\Override]
    public function orderDescending(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return new OrderedEnumerable(
            $this->_factory,
            [[null, $comparer, true]],
            $this->_countFn
        );
    }

    /**
     * Her oge icin yan etki calistirir; akisa dokunmaz (non-terminal).
     *
     * F.27-G2b yeni yuzeyi. Yan etki TEMBEL'dir: akis tuketilene kadar
     * action hic calismaz; peek() cagrisi tek basina HICBIR sey yapmaz
     * (LINQ deferred execution). Anahtarlar ve sayim kisa yolu korunur.
     * each ile karistirmayin: each terminaldir, cagri aninda tuketir.
     * Callable 2-parametre sozlesmesi: ($value, $key) (DECISIONS 2.28 m1).
     *
     * @param (callable(TValue, mixed): void) $action
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function peek(callable $action): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new PeekIterator($it, $action(...))),
            self::COUNT_INHERIT
        );
    }

    /**
     * Dizinin başına bir deger ekler.
     *
     * F.27-G2b imza daralmasi (DECISIONS 2.28 madde 1): ESKI `$key`
     * parametresi KALDIRILDI. Anahtarli ekleme → prependKeyed.
     *
     * KAE: anahtarlar DUSER, akis 0,1,2... yeniden indekslenir
     * (InjectIterator). Anahtar korunumu gerekiyorsa prependKeyed.
     *
     * @param mixed $item Kaynak dizinin başına eklenecek değer
     * @return EnumerableInterface<TValue> item ile başlayan yeni bir dizi
     */
    #[\Override]
    public function prepend(mixed $item): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new InjectIterator($it, $item, atHead: true)),
            self::COUNT_PLUS_ONE
        );
    }

    /**
     * Dizinin başına ANAHTARLI bir deger ekler.
     *
     * F.27-G2b yeni yuzeyi. Cakisma politikasi YOKTUR; tekillik
     * gerekiyorsa terminalde cozulur. Bas-model enjekte edilen kaydi
     * AKISTAN ONCE yayinladigi icin sonsuz akista da calisir.
     *
     * KAE: mevcut anahtarlar KORUNUR, bir tane eklenir (KeyedInjectIterator).
     *
     * @param mixed $key  Eklenecek degerin anahtari
     * @param mixed $item Eklenecek deger
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function prependKeyed(mixed $key, mixed $item): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new KeyedInjectIterator($it, $key, $item, atHead: true)
            ),
            self::COUNT_PLUS_ONE
        );
    }
    /**
     * Belirli bir aralıkta bir tam sayı dizisi oluşturur.     *
     * @param int $start Dizideki ilk tamsayının değeri.
     * @param int $count Oluşturulacak sıralı tam sayıların sayısı.
     * @return EnumerableInterface<int> Bir dizi sıralı tamsayı içeren bir \Gek\Collections\Enumerables\Enumerable
     * @throws ArgumentOutOfRangeException count0'dan küçükse
     */
    #[\Override]
    public static function range(int $start, int $count): EnumerableInterface
    {
        // RangeIterator artik EnumerableInterface degil (sadece Iterator +
        // AsEnumerableInterface); sozlesmeye uygun Enumerable sarmayicisi dondurulur.
        return new self(new RangeIterator($start, $count));
    }

    /**
     * Tekrarlanan bir değer içeren bir dizi oluşturur.
     *
     * @param mixed $item Tekrarlanacak değer.
     * @param int $count Oluşturulan dizide değerin tekrarlanma sayısı.
     * @return EnumerableInterface<mixed> Yinelenen bir değer içeren bir \Gek\Collections\Enumerables\Enumerable
     * @throws ArgumentOutOfRangeException count0'dan küçükse
     */
    #[\Override]
    public static function repeat(mixed $item, int $count): EnumerableInterface
    {
        return new self(new RepeatIterator($item, $count));
    }

    /**
     * Bir dizideki öğelerin sırasını tersine çevirir.
     *
     * F.27-G1: motor YENI zincir dugumu (chain ReverseIterator); sayim
     * devri COUNT_INHERIT olarak ESKI ile ayni.
     *
     * @return EnumerableInterface<TValue> Öğeleri giriş dizisininkilere ters sırada karşılık gelen bir dizi.
     */
    #[\Override]
    public function reverse(): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new ReverseIterator($it)),
            self::COUNT_INHERIT
        );
    }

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
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new SelectIterator($it, $selectorFn)),
            self::COUNT_INHERIT
        );
    }

    /**
     * Bir dizinin her öğesini bir IEnumerable<T> olarak yansıtır , elde edilen dizileri tek bir dizi halinde düzleştirir ve buradaki her öğe üzerinde bir sonuç seçici işlevi çağırır.
     *
     * @template TSelected
     * @param (callable(TValue, mixed, mixed): iterable<TSelected>) $collectionSelector
     * @return EnumerableInterface<TSelected>
     */
    #[\Override]
    public function selectMany(callable $collectionSelector): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => new SelectManyIterator($it, $collectionSelector)
        );
    }

    /**
     * Iki akisi ERISIM SIRASIYLA deger bazinda karsilastirir (LINQ
     * SequenceEqual semantigi; madde 2.17, F.25-C).
     *
     * compareKeys = true (LINQ'dan BILINCLI genisleme; madde 1.8 remove
     * emsali): pozisyon bazinda ANAHTAR ayagi da esitlik kosuluna girer.
     * Anahtar olcusu (A karari): degerlerle AYNI $equalityComparer.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $equalityComparer
     * @param bool $compareKeys
     * @return bool
     */
    #[\Override]
    public function sequenceEqual(
        iterable $second,
        ?EqualityComparerInterface $equalityComparer = null,
        bool $compareKeys = false
    ): bool {
        if ($this === $second) {
            return true;
        }
        if ($second instanceof self && $second->_factory === $this->_factory) {
            return true;
        }

        // SAYIM KISAYOLU (B2): motor sayim kavramini bilmez; sayilabilirlik
        // burada cozulur ve fabrikalar walk'a devredilir. Eski hali sayimi
        // cozup kendi iterator dongusunu kurardi; F.25-C'de yuruyusun tek
        // kaynagi SequenceHelper::walk.
        $tCount = 0;
        $sCount = 0;
        $tCountable = $this->tryGetNonEnumeratedCount($tCount);
        $sCountable = false;
        if ($second instanceof self) {
            $sCountable = $second->tryGetNonEnumeratedCount($sCount);
        } elseif (is_countable($second)) {
            $sCount = count($second);
            $sCountable = true;
        }
        if ($tCountable && $sCountable && $tCount !== $sCount) {
            return false;
        }

        // Kapi: sameSequence (EC cozumu + deger [+ anahtar] olcusu). Anahtar
        // olcusu (A karari): degerlerle ayni esitlik olcusu —
        // ValueEqualityComparer'in (k,v) iki ayakli kalibiyla hizali.
        $eq = $equalityComparer ?? EqualityComparer::Default();
        $countA = $tCountable ? static fn(): int => $tCount : null;
        $countB = $sCountable ? static fn(): int => $sCount : null;

        return SequenceHelper::sameSequence($this, $second, $eq, $compareKeys, $countA, $countB);
    }

    /**
     * Dizinin belirtilen koşulu karşılayan tek öğesini döndürür ve bu türden birden fazla öğe varsa bir istisna atar.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Bir öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue> : TValue)
     * @throws InvalidOperationException Hiçbir öğe koşulu karşılamazsa veya birden fazla eleman koşulu sağlarsa ya da kaynak dizisi boş.
     */
    #[\Override]
    public function single(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        $kvp = $this->singleOrNull($whereFn, $includeKey);
        if ($kvp === null) {
            throw new InvalidOperationException('The sequence does not contain exactly one element.');
        }
        return $kvp;
    }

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
    #[\Override]
    public function singleOrDefault(mixed $defaultValue, mixed $defaultValueKeu = null, ?callable $whereFn = null, bool $includeKey = false): mixed
    {
        $kvp = $this->singleOrNull($whereFn, $includeKey);
        if ($kvp === null) {
            return $includeKey ?
                new KeyValuePair($defaultValueKeu, $defaultValue) :
                $defaultValue;
        }
        return $kvp;
    }

    /**
     * Belirli bir koşulu karşılayan bir dizinin tek öğesini veya böyle bir öğe yoksa null döndürür; birden fazla öğe koşulu karşılıyorsa bu yöntem bir istisna atar.
     *
     * @param (callable(TValue, mixed, mixed): bool)|null $whereFn Bir öğeyi bir koşul için test etme işlevi.
     * @param bool $includeKey true olursa sonuç anahtarıda içeren bir KeyValuePair mesmesi olarak döndürülür.
     * @return ($includeKey is true ? KeyValuePair<array-key, TValue>|null : TValue|null)
     * @throws InvalidOperationException Birden fazla eleman koşulu sağlarsa.
     */
    #[\Override]
    public function singleOrNull(?callable $whereFn = null, bool $includeKey = false): mixed
    {
        $hasValue = false;
        $kvp = null;
        if ($whereFn === null) {
            foreach ($this as $k => $v) {
                if ($hasValue) {
                    return null;
                }
                $kvp = new KeyValuePair($k, $v);
                $hasValue = true;
            }
        } else {
            // F.27-G1: where() artik tek-akis callable sozlesmesinde ($value,
            // $key) ve predicate'i 3. arguman (parent) GECMEZ. singleOrNull ise
            // G6 sozlesme gocune kadar ESKI 3-argimanli predicate semantigini
            // korumak zorunda; bu yuzden where() uzerinden dolanmak yerine
            // predicate'i dogrudan ($v, $k, $this) ile cagiran bir dongu
            // kullanilir. Runtime davranisi ESKI ile birebir ayni kalir.
            foreach ($this as $k => $v) {
                if (!$whereFn($v, $k, $this)) {
                    continue;
                }
                if ($hasValue) {
                    return null;
                }
                $kvp = new KeyValuePair($k, $v);
                $hasValue = true;
            }
        }
        // Bos dizide $kvp null kalir; eski hali $kvp->getValue() ile fatal
        // verirdi. null-safe erisim, "OrNull" sozunu gercekten yerine getirir.
        return $includeKey ? $kvp : $kvp?->getValue();
    }

    /**
     * Bir dizideki belirli sayıda öğeyi atlar ve ardından kalan öğeleri döndürür.
     *
     * @param int $count Kalan öğeler döndürülmeden önce atlanacak öğe sayısı.
     * @return EnumerableInterface<TValue> Girdi dizisinde belirtilen "count"tan sonra oluşan öğeleri içeren bir \Gek\Collections\Enumerables\Enumerable.
     */
    #[\Override]
    public function skip(int $count): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new SkipIterator($it, $count)),
            ['skip', $count]
        );
    }

    /**
     * Kaynak koleksiyonun sonundan belirtilen sayı kadar öğeleri atlanmış olarak kaynaktan öğeleri içeren yeni bir dizi döndürür.
     *
     * @param int $count Koleksiyonun sonundan çıkarılacak öğelerin sayısı.
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function skipLast(int $count): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new SkipLastIterator($it, $count)),
            ['skip', $count]
        );
    }

    /**
     * Belirtilen koşul doğru olduğu sürece bir dizideki öğeleri atlar ve ardından kalan öğeleri döndürür.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function skipWhile(callable $whereFn): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new SkipWhileIterator($it, $whereFn))
        );
    }

    /**
     * Kosul DOGRU OLANA KADAR atlar; gectikten sonra bir daha atmaz
     * (skipWhile'in negasyonu).
     *
     * F.27-G2b yeni yuzeyi: `skipUntil(fn) == skipWhile(not fn)`. Ayni
     * SkipWhileIterator motoru negasyon sarmalayicisiyla kullanilir.
     * Callable 2-parametre sozlesmesi: ($value, $key) (DECISIONS 2.28 m1).
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function skipUntil(callable $whereFn): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new SkipWhileIterator(
                    $it,
                    static fn(mixed $v, mixed $k): bool => !$whereFn($v, $k)
                )
            )
        );
    }
    /**
     * Giriş dizisinin her bir öğesinde bir dönüştürme işlevi çağrılarak elde edilen  değerleri dizisinin toplamını hesaplar .
     *
     * @param (callable(TValue, mixed, mixed): (int|float|\GMP))|null $selectorFn
     * @return int|float|\GMP
     */
    #[\Override]
    public function sum(?callable $selectorFn = null): int|float|\GMP
    {
        $sum = 0;
        if ($selectorFn === null) {
            $it = ($this->_factory)();
            $it->rewind();
            // Eski halde valid() kontrolu yapilmadan current() cagrilirdi;
            // EmptyIterator'da BadMethodCallException firlatirdi.
            if (!$it->valid()) {
                return 0;
            }
            $sum = $it->current() ?? 0;
            $it->next();
            while ($it->valid()) {
                $sum += $it->current();
                $it->next();
            }
            return $sum;
        }
        foreach ($this as $k => $v) {
            $sum += $selectorFn($v, $k, $this);
        }
        return $sum;
    }

    /**
     * Bir dizinin başlangıcından itibaren belirtilen sayıda bitişik öğeyi döndürür.
     *
     * @param int $count Döndürülecek öğelerin sayısı.
     * @return EnumerableInterface<TValue> Giriş dizisinin başlangıcından itibaren belirtilen sayıda öğeyi içeren bir \Gek\Collections\Enumerables\Enumerable
     */
    #[\Override]
    public function take(int $count): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new TakeIterator($it, $count)),
            ['take', $count]
        );
    }

    /**
     * Kaynağın sonundan belirtilen sayıda öğeleri içeren yeni bir \Gek\Collections\Enumerables\Enumerable döndürür.
     *
     * @param int $count Koleksiyonun sonundan alınacak öğe sayısı.
     * @return EnumerableInterface<TValue> Kaynak dizinin sonundan belirtilen sayıda  öğelerini içeren yeni bir \Gek\Collections\Enumerables\Enumerable.
     */
    #[\Override]
    public function takeLast(int $count): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new TakeLastIterator($it, $count)),
            ['take', $count]
        );
    }

    /**
     * Belirtilen koşul doğru olduğu sürece bir diziden öğeler döndürür.
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function takeWhile(callable $whereFn): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new TakeWhileIterator($it, $whereFn))
        );
    }

    /**
     * Kosul DOGRU OLANA KADAR alir (takeWhile'in negasyonu).
     *
     * F.27-G2b yeni yuzeyi: `takeUntil(fn) == takeWhile(not fn)`. Ayni
     * TakeWhileIterator motoru negasyon sarmalayicisiyla kullanilir; ayri
     * motor gereksiz. Ilk-oge-esik semantigi takeWhile ile birebirdir.
     * Callable 2-parametre sozlesmesi: ($value, $key) (DECISIONS 2.28 m1).
     *
     * @param (callable(TValue, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function takeUntil(callable $whereFn): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new TakeWhileIterator(
                    $it,
                    static fn(mixed $v, mixed $k): bool => !$whereFn($v, $k)
                )
            )
        );
    }
    /**
     * Bir \Gek\Collections\Enumerables\Enumerable den bir dizi oluşturur.
     *
     * @param bool $preserveKeys
     * @return array<array-key, TValue>
     * @throws \TypeError
     */
    #[\Override]
    public function toArray(bool $preserveKeys = false): array
    {
        return iterator_to_array(($this->_factory)(), $preserveKeys);
    }

    /**
     * Belirli bir anahtar seçici işlevine, bir karşılaştırıcıya ve bir öğe seçici işlevine göre bir \Gek\Collections\Enumerables\Enumerable öğesinden bir Dictionary oluşturur .
     *
     * @template TKey
     * @template TValue2
     * @param (callable(TValue, mixed, mixed): TKey)|null $keySelector
     * @param (callable(TValue, mixed, mixed): TValue2)|null $elementSelector
     * @param EqualityComparerInterface|null $comparer
     * @return Dictionary<TKey, TValue2>
     * @throws InvalidOperationException
     */
    #[\Override]
    public function toDictionary(?callable $keySelector = null, ?callable $elementSelector = null, ?EqualityComparerInterface $comparer = null): Dictionary
    {
        $d = new Dictionary(comparer:$comparer);
        foreach ($this as $k => $v){
            $key = $keySelector !== null ?
                $keySelector($v,$k,$this):
                $k;
            $value = $elementSelector !== null ?
                $elementSelector($v,$k,$this):
                $v;
            $d->addKeyValue($key,$value);
        }
        return $d;
    }

    /**
     * Akistan degerleri koruyan bir liste uretir (anahtarlar DUSER).
     *
     * @return ArrayList<TValue>
     */
    #[\Override]
    public function toList(): ListInterface
    {
        return new ArrayList(($this->_factory)());
    }

    /**
     * Istenen koleksiyon tipini uretir (madde 2.17, F.25).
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
     * @throws InvalidArgumentException
     */
    #[\Override]
    public function toCollection(CollectionType $type, ?array $options = null): CollectionInterface
    {
        $comparer = null;
        $equalityComparer = null;
        if ($options !== null) {
            foreach ($options as $key => $value) {
                if ($key === 'comparer') {
                    if (!$type->acceptsComparer()) {
                        throw new InvalidArgumentException(
                            "Option 'comparer' is not supported by collection type '{$type->value}'.",
                            0,
                            null,
                            'options'
                        );
                    }
                    $comparer = $value;
                } elseif ($key === 'equalityComparer') {
                    if (!$type->acceptsEqualityComparer()) {
                        throw new InvalidArgumentException(
                            "Option 'equalityComparer' is not supported by collection type '{$type->value}'.",
                            0,
                            null,
                            'options'
                        );
                    }
                    $equalityComparer = $value;
                } else {
                    throw new InvalidArgumentException(
                        "Unknown option key '{$key}' for toCollection().",
                        0,
                        null,
                        'options'
                    );
                }
            }
        }

        $items = ($this->_factory)();

        return match ($type) {
            CollectionType::ArrayList => new ArrayList($items),
            CollectionType::LinkedList => new LinkedList($items),
            CollectionType::Stack => new Stack($items),
            CollectionType::Queue => new Queue($items),
            CollectionType::HashSet => new HashSet($items, $equalityComparer),
            CollectionType::OrderedSet => new OrderedSet($items, $equalityComparer),
            CollectionType::SortedSet => new SortedSet($items, $comparer),
            CollectionType::Dictionary => new Dictionary($items, $equalityComparer),
            CollectionType::OrderedDictionary => new OrderedDictionary($items, $equalityComparer),
            CollectionType::SortedDictionary => new SortedDictionary($items, $comparer),
        };
    }

    /**
     * Numaralandırmayı zorlamadan bir dizideki öğelerin sayısını belirlemeye çalışır.
     *
     * @param int $count Bu yöntem geri döndüğünde, kaynaktaki öğelerin sayısını veya numaralandırma olmadan sayı belirlenemezse 0'ı içerir.
     * @return bool true kaynak sayısı numaralandırma olmadan belirlenebiliyorsa; Aksi takdirde, false.
     */
    #[\Override]
    public function tryGetNonEnumeratedCount(int &$count): bool
    {
        if ($this->_countFn === null) {
            $count = 0;
            return false;
        }
        $count = ($this->_countFn)();
        return true;
    }

    /**
     * Verilen dizi ile küme birleşimini içeren \Gek\Collections\Enumerables\Enumerable oluşturur.
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function union(iterable $second, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new UnionIterator($it, self::factoryOf($second)(), $comparer))
        );
    }

    /**
     * Belirtilen bir  seçici işlevine göre iki dizinin küme birleşimini üretir.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(TValue, mixed): TKey) $keySelector F.27-G4 (DECISIONS 2.28 m1): tek-akis callable YALNIZCA ($value, $key) alir.
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function unionBy(iterable $second, callable $keySelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new UnionByIterator($it, self::factoryOf($second)(), $keySelector, $comparer))
        );
    }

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
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new WhereIterator($it, $fn))
        );
    }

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
    #[\Override]
    public function zip(iterable $second, ?iterable $third = null, ?callable $resultSelector = null): EnumerableInterface
    {
        // Fabrika modeli: ikinci/ucuncu kaynaklar da her tuketimde
        // TAZE uretilir (disarida bir kez uretip paylasmak generator
        // kaynakli zincirleri ikinci tuketimde bitirirdi).
        $secondFactory = self::factoryOf($second);
        $thirdFactory = $third !== null ? self::factoryOf($third) : null;
        $counts = [$this->_countFn, self::countFactoryOf($second)];
        if ($third !== null) {
            $counts[] = self::countFactoryOf($third);
        }
        return $this->deriveWithCount(
            static fn(Iterator $it): Iterator => self::iteratorize(new ZipIterator(
                $it,
                $secondFactory(),
                $thirdFactory !== null ? $thirdFactory() : null,
                $resultSelector
            )),
            self::minCount($counts)
        );
    }

    /**
     * @param int $skip
     * @param int $take
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function limit(int $skip, int $take = -1): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new LimitIterator($it, $skip, $take))
        );
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sort(?callable $compareFn = null): EnumerableInterface
    {
        // F.27-G3: ESKI SortIterator (asort + array_reverse) KALKTI; sort*
        // ailesi order* ALIAS'ina devreder (tek siralama motoru, key korur,
        // stabil). DECISIONS 2.28 sozlesmesi.
        return $this->order($compareFn);
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortDesc(?callable $compareFn = null): EnumerableInterface
    {
        // F.27-G3: orderDescending alias'i (bkz. sort). ESKI array_reverse
        // tie-bozma davranisi KALKTI; artik stabil (tie yon uygulamaz).
        return $this->orderDescending($compareFn);
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortKey(?callable $compareFn = null): EnumerableInterface
    {
        // F.27-G3: orderByKey alias'i (bkz. sort).
        return $this->orderByKey($compareFn);
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortKeyDesc(?callable $compareFn = null): EnumerableInterface
    {
        // F.27-G3: orderByKeyDescending alias'i (bkz. sort).
        return $this->orderByKeyDescending($compareFn);
    }

    /**
     * Ogeleri rastgele sirada yayar (key korunur). Siralama zincirini DUSER.
     *
     * F.27-G3 yeni yuzeyi. Motor ShuffleIterator (tamponlar, karistirir);
     * sayim kisa yolu korunur, reversed override YOK (yon-bagli). PHP'nin
     * varsayilan PRNG'si; kriptografik degil.
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function shuffle(): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => self::iteratorize(new ShuffleIterator($it)),
            self::COUNT_INHERIT
        );
    }

    /**
     * @template TKey of array-key
     * @template TItem
     * @param (callable(TValue, mixed, mixed): TKey) $groupKeySelectorFn
     * @param (callable(TValue, mixed, mixed): TItem)|null $itemSelectorFn
     * @return array<TKey, list<TItem|TValue>>
     */
    #[\Override]
    public function toGroupedArray(callable $groupKeySelectorFn, ?callable $itemSelectorFn = null): array
    {
        $res = [];
        foreach ($this as $k => $v) {
            $gKey = $groupKeySelectorFn($v, $k, $this);
            if (!array_key_exists($gKey, $res)) {
                $res[$gKey] = [];
            }
            $res[$gKey][] = $itemSelectorFn !== null ?
                $itemSelectorFn($v, $k, $this) :
                $v;
        }
        return $res;
    }

    /**
     * @template TKey
     * @template TItem
     * @param (callable(TValue, mixed, mixed): TKey) $groupKeySelectorFn
     * @param (callable(TValue, mixed, mixed): TItem)|null $itemSelectorFn
     * @return Dictionary<TKey, ArrayList<TItem|TValue>>
     */
    #[\Override]
    public function toGroupedDictionary(callable $groupKeySelectorFn, ?callable $itemSelectorFn = null): Dictionary
    {
        $res = new Dictionary();
        foreach ($this as $k => $v) {
            $gKey = $groupKeySelectorFn($v, $k, $this);
            if (!$res->containsKey($gKey)) {
                $res->addKeyValue($gKey, new ArrayList());
            }
            $res[$gKey]->add($itemSelectorFn !== null ?
                $itemSelectorFn($v, $k, $this) :
                $v);
        }
        return $res;
    }

    /**
     * @param bool $preverseOldKeys
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function normalizeKeys(bool $preverseOldKeys = false): EnumerableInterface
    {
        return $this->derive(
            static fn(Iterator $it): Iterator => new NormalizeKeysIterator($it, $preverseOldKeys)
        );
    }

    /**
     * @param bool $executeIterator
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function cache(bool $executeIterator = false):EnumerableInterface{
        $inner = $this->_factory;
        $shared = null;
        return new self(
            static function () use ($inner, $executeIterator, &$shared): Iterator {
                // CachedIterator kendi rewind'unda memoize eder; ayni ornek
                // tuketimler arasinda paylasilir (eski davranis paritesi).
                return $shared ??= new CachedIterator($inner(), $executeIterator);
            }
        );
    }

    #endregion EnumerableInterface

    #region Serialization (madde 3.3)

    /**
     * Enumerable serileştirilemez (madde 3.3).
     *
     * Bir akış bir hesaplama tarifi, veri değildir (.NET IEnumerable ile aynı
     * gerekçe). Fail-fast: PHP'nin kendi "Serialization of 'Closure' is not
     * allowed" hatasına güvenmek kullanıcıya ne yapacağını söylemez.
     *
     * @throws NotSupportedException Her zaman; materyalize etmek için toArray().
     */
    public function __serialize(): array
    {
        throw new NotSupportedException(
            'An Enumerable is a computation recipe, not data, and cannot be serialized; '
            . 'materialize it with toArray() (or toList()/toDictionary()) first.'
        );
    }

    /**
     * Enumerable JSON'a dönüştürülemez (madde 3.3).
     *
     * JsonSerializable uygulanırdı ama burada tek amaç sessiz `{}` üretmeyi
     * engellemek: DECISIONS 4.1'in "JsonSerializable atlanırsa json_encode
     * sessiz {} üretir" gerekçesi Enumerable için geçerli değildir — akış veri
     * olmadığı için hata vermesi gerekir.
     *
     * @throws NotSupportedException Her zaman; materyalize etmek için toArray().
     */
    public function jsonSerialize(): mixed
    {
        throw new NotSupportedException(
            'An Enumerable cannot be JSON-encoded; materialize it with toArray() first.'
        );
    }

    #endregion Serialization
}
