<?php

namespace Gek\Collections\Enumerables;

use AppendIterator;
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
use Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface;
use Gek\Collections\Enumerables\Iterators\CachedIterator;
use Gek\Collections\Enumerables\Iterators\CastIterator;
use Gek\Collections\Enumerables\Iterators\ChunkIterator;
use Gek\Collections\Enumerables\Iterators\DefaultIfEmptyIterator;
use Gek\Collections\Enumerables\Iterators\DistinctByIterator;
use Gek\Collections\Enumerables\Iterators\DistinctIterator;
use Gek\Collections\Enumerables\Iterators\ExceptByIterator;
use Gek\Collections\Enumerables\Iterators\ExceptIterator;
use Gek\Collections\Enumerables\Iterators\GroupedIterator;
use Gek\Collections\Enumerables\Iterators\GroupJoinIterator;
use Gek\Collections\Enumerables\Iterators\IntersectByIterator;
use Gek\Collections\Enumerables\Iterators\IntersectIterator;
use Gek\Collections\Enumerables\Iterators\JoinIterator;
use Gek\Collections\Enumerables\Iterators\KvpArrayIterator;
use Gek\Collections\Enumerables\Iterators\NormalizeKeysIterator;
use Gek\Collections\Enumerables\Iterators\OfTypeIterator;
use Gek\Collections\Enumerables\Iterators\OrderedIterator;
use Gek\Collections\Enumerables\Iterators\RangeIterator;
use Gek\Collections\Enumerables\Iterators\RepeatIterator;
use Gek\Collections\Enumerables\Iterators\ReverseIterator;
use Gek\Collections\Enumerables\Iterators\SelectIterator;
use Gek\Collections\Enumerables\Iterators\SelectManyIterator;
use Gek\Collections\Enumerables\Iterators\SkipIterator;
use Gek\Collections\Enumerables\Iterators\SkipLastIterator;
use Gek\Collections\Enumerables\Iterators\SkipWhileIterator;
use Gek\Collections\Enumerables\Iterators\SortIterator;
use Gek\Collections\Enumerables\Iterators\TakeIterator;
use Gek\Collections\Enumerables\Iterators\TakeLastIterator;
use Gek\Collections\Enumerables\Iterators\TakeWhileIterator;
use Gek\Collections\Enumerables\Iterators\UnionByIterator;
use Gek\Collections\Enumerables\Iterators\UnionIterator;
use Gek\Collections\Enumerables\Iterators\ZipIterator;
use Gek\Collections\EqualityComparer;
use Gek\Collections\HashSet;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\GekCollectionsException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Iterators\StreamIterator;
use Gek\Collections\Iterators\StringIterator;
use Iterator;
use IteratorAggregate;
use LimitIterator;
use SplFixedArray;
use Traversable;

/**
 * LINQ akis motorunun somut implementasyonu. Tembel (lazy); kaynagi sarmalar.
 *
 * @template TValue Akista dolasan ogelerin turu.
 *
 * @implements EnumerableInterface<TValue>
 * @implements IteratorAggregate<array-key, TValue>
 */
class Enumerable implements EnumerableInterface, IteratorAggregate
{

    #region fields

    /**
     * @var Iterator<array-key, TValue>
     */
    protected Iterator $_iterable;

    /**
     * F.17 (S-3): bu akisin varsayilan esitlik karsilastiricisi (EQ).
     * `null` = cozulmemis; kullanim aninda `EqualityComparer::Default()`
     * (S-4). Ctor'a singleton YAZILMAZ (F.19 serialization icin kritik).
     */
    protected ?EqualityComparerInterface $_equalityComparer = null;

    /**
     * F.17 (S-3): bu akisin varsayilan siralama karsilastiricisi (CMP).
     * `order`/`orderBy`/`max`/`min` ailesi bunu varsayilan olarak kullanir.
     * `null` = cozulmemis; kullanim aninda `Comparer::Default()`.
     */
    protected ?ComparerInterface $_comparer = null;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, TValue> $_iterable Kaynak. Iterator beklenir;
     *                            IteratorAggregate, dizi ve generator gibi diğer
     *                            iterable türleri convertToIterator() ile Iterator'a çevrilir.
     * @param EqualityComparerInterface|null $equalityComparer F.17: EQ operatörleri
     *                            (distinct/except/intersect/groupBy/join/...) için
     *                            varsayilan esitlik karsilastiricisi. `null` =
     *                            kullanim aninda `EqualityComparer::Default()`.
     * @param ComparerInterface|null $comparer F.17 (S-3): siralama operatörleri
     *                            (order/orderBy/max/min) için varsayilan siralama
     *                            karsilastiricisi. `null` = kullanim aninda
     *                            `Comparer::Default()`.
     */
    public function __construct(
        iterable $_iterable,
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ) {
        $this->_iterable = self::convertToIterator($_iterable);
        $this->_equalityComparer = $equalityComparer;
        $this->_comparer = $comparer;
    }

    #endregion ctor

    #region derive (F.17 S-2 zincir aktarimi)

    /**
     * F.17 (S-2): zincirde yeni bir `Enumerable` uretir; bu akisin ctor
     * comparer'larini (`_equalityComparer` + `_comparer`) miras gecirir.
     * Boylece `where(...)->distinct()` gibi zincirlerde sessiz comparer
     * kaybi olmaz. `self` baglami korunur (OrderedEnumerable uzerinde
     * arayici cagrisi yine `Enumerable` dondurur — mevcut davranis).
     *
     * @template TDerived
     * @param iterable<array-key, TDerived> $iterator Iterator veya IteratorAggregate
     *        (orn. SortIterator); ctor `convertToIterator()` ile normalize eder.
     * @return self<TDerived>
     */
    protected function derive(iterable $iterator): self
    {
        return new self($iterator, $this->_equalityComparer, $this->_comparer);
    }

    #endregion derive


    #region statics

    /**
     * @template WValue
     * @param iterable<WValue>|WValue $iterable
     * @param EqualityComparerInterface|null $equalityComparer F.17: varsayilan EQ.
     * @param ComparerInterface|null $comparer F.17 (S-3): varsayilan CMP.
     * @return self<WValue>
     */
    public static function wrap(
        mixed $iterable,
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): self {
        return new self(self::convertToIterator($iterable), $equalityComparer, $comparer);
    }

    public static function convertToIterator(mixed $mixed): Iterator
    {
        if (($mixed instanceof Enumerable)) {
            $mixed = $mixed->_iterable;
        }
        if ($mixed instanceof Iterator) {
            return $mixed;
        } elseif ($mixed instanceof IteratorAggregate) {
            return $mixed->getIterator();
        }elseif (is_array($mixed)) {
            return new ArrayIterator($mixed);
        } elseif (is_string($mixed)) {
            return new StringIterator($mixed);
        } elseif (is_object($mixed)) {
            $genFn = function () use ($mixed) {
                foreach ($mixed as $k => $v) {
                    yield $k => $v;
                }
            };
            return $genFn();
        } elseif (is_resource($mixed)) {
            return new StreamIterator($mixed);

        } else {
            throw new GekCollectionsException('Unsupported type for Enumerable::wrap.');
        }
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
        return $this->_iterable;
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
        $this->_iterable->rewind();
        if (!$this->_iterable->valid()) {
            throw new InvalidOperationException('The iterator does not contain any elements.');
        }
        $total = $start;
        if ($total === null) {
            $total = $this->_iterable->current();
            $this->_iterable->next();
        }
        while ($this->_iterable->valid()) {
            $fn($total, $this->_iterable->current());
            $this->_iterable->next();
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
        foreach ($this->_iterable as $k => $v) {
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
            $this->_iterable->rewind();
            return $this->_iterable->valid();
        }

        foreach ($this->_iterable as $k => $v) {
            if ($fn($v, $k, $this)) {
                return true;
            }
        }
        return false;


    }

    /**
     * Dizinin sonuna bir değer ekler.
     *
     * @param mixed $item Eklenecek değer
     * @param mixed|null $key Eklenecek değerin anahtarı
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function append(mixed $item, mixed $key = null): EnumerableInterface
    {
        $ai = new AppendIterator();
        $ai->append($this->_iterable);
        $ai->append(new ArrayIterator([$key ?? 0 => $item]));
        return $this->derive($ai);
    }

    /**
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
            foreach ($this->_iterable as $v) {
                if ($v !== null) {
                    $sum += $v;
                    $count++;
                }
            }
        } else {
            foreach ($this->_iterable as $k => $v) {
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

        return $this->derive(new CastIterator($this->_iterable, $type));
    }


    /**
     * Bir dizinin öğelerini en fazla verilen boyutta ( $size ) olacak şekilde parçalara ayırır
     *
     * @param int $size Her parçanın maksimum boyutu.
     * @return EnumerableInterface<TValue> Giriş dizisinin boyut parçalarına bölünmüş öğelerini içeren bir iterable.
     * @throws ArgumentOutOfRangeException $size değeri 1^in altında olduğunda
     */
    #[\Override]
    public function chunk(int $size): EnumerableInterface
    {
        return $this->derive(new ChunkIterator($this->_iterable, $size));
    }


    /**
     * İki diziyi birleştirir.
     *
     * @param iterable<TValue> $second
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function concat(iterable $second): EnumerableInterface
    {
        $i = new AppendIterator();
        $i->append($this->_iterable);
        $i->append(static::convertToIterator($second));
        return $this->derive($i);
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
        $i = new AppendIterator();
        $i->append($this->_iterable);
        foreach ($others as $other) {
            $i->append(self::convertToIterator($other));
        }
        return $this->derive($i);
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
        $comparer ??= $this->_equalityComparer;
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
        if ($this->_iterable instanceof \Countable) {
            return $this->_iterable->count();
        }
        $count = 0;
        // Sayim dongusu duruma bagimlidir; iterator daha once tuketilmis olabilir.
        // callable dallinda foreach zaten rewound yaptigi icin iki dalli tutarli
        // kilmak icin buraya da rewind eklenir.
        $this->_iterable->rewind();
        while ($this->_iterable->valid()) {
            $count++;
            $this->_iterable->next();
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
        return $this->derive(new DefaultIfEmptyIterator($this->_iterable, $default, $defaultKey));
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
        $equalityComparer ??= $this->_equalityComparer;
        return $this->derive(new DistinctIterator($this->_iterable, $equalityComparer));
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
        $equalityComparer ??= $this->_equalityComparer;
        return $this->derive(new DistinctByIterator($this->_iterable, $keySelectorFn, $equalityComparer));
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
        if ($this->_iterable instanceof ArrayAccess) {
            // offsetExists kontrolu: onceki halde dogrudan $this->_iterable[$key]
            // okunuyordu; anahtar yoksa PHP "Undefined array key" uyarisi verip
            // null donduruyordu, oysa docblock "key sinirlarin disindaysa throw"
            // vaat ediyor. Kontrol eklenince akis asagidaki throw'a dogru ilerler.
            if ($this->_iterable->offsetExists($key)) {
                $res = $this->_iterable[$key];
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
        if ($this->_iterable instanceof ArrayAccess) {
            if ($this->_iterable->offsetExists($key)) {
                $res = $this->_iterable[$key];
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
        if ($this->_iterable instanceof ArrayAccess) {
            if ($this->_iterable->offsetExists($key)) {
                $res = $this->_iterable[$key];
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
        $comparer ??= $this->_equalityComparer;
        return $this->derive(new ExceptIterator($this->_iterable, self::convertToIterator($second), $comparer));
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
        $comparer ??= $this->_equalityComparer;
        return $this->derive(new ExceptByIterator($this->_iterable, self::convertToIterator($second), $selectorFn, $comparer));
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
     * @template TKey
     * @template TElement
     * @param (callable(TValue, mixed, mixed): TKey) $keySelector
     * @param (callable(TValue, mixed, mixed): TElement)|null $elementSelector
     * @param (callable(TKey, iterable<TElement>): mixed)|null $resultSelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<\Gek\Collections\Enumerables\Contracts\GroupingInterface<TKey, TElement>>
     */
    #[\Override]
    public function groupBy(callable $keySelector, ?callable $elementSelector = null, ?callable $resultSelector = null, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        $comparer ??= $this->_equalityComparer;
        if ($elementSelector === null) {
            $elementSelector = fn($i) => $i;
        }
        return $this->derive(new GroupedIterator($this->_iterable, $keySelector, $elementSelector, $comparer, $resultSelector));
    }

    /**
     * Anahtar eşitliğe dayalı olarak iki dizinin öğelerini ilişkilendirir ve sonuçları gruplandırır. Anahtarları karşılaştırmak için belirtilen bir EqualityComparer kullanılır.
     *
     * @template TKey
     * @template TInner
     * @template TResult
     * @param iterable<TInner> $inner
     * @param (callable(TValue, mixed, mixed): TKey) $outerKeySelector
     * @param (callable(TInner, mixed, mixed): TKey) $innerKeySelector
     * @param (callable(TValue, iterable<TInner>): TResult) $resultSelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TResult>
     */
    #[\Override]
    public function groupJoin(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        $comparer ??= $this->_equalityComparer;
        return $this->derive(new GroupJoinIterator($this->_iterable, self::convertToIterator($inner), $outerKeySelector, $innerKeySelector, $resultSelector, $comparer));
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
        $comparer ??= $this->_equalityComparer;
        return $this->derive(new IntersectIterator($this->_iterable, self::convertToIterator($second), $comparer));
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
        $comparer ??= $this->_equalityComparer;

        return $this->derive(new IntersectByIterator($this->_iterable, self::convertToIterator($second), $keySelector, $comparer));
    }

    /**
     * Eşleşen anahtarlara dayalı olarak iki dizinin öğelerini ilişkilendirir. Anahtarları karşılaştırmak için belirtilen bir EqualityComparer kullanılır.
     *
     * @template TKey
     * @template TInner
     * @template TResult
     * @param iterable<TInner> $inner
     * @param (callable(TValue, mixed, mixed): TKey) $outerKeySelector
     * @param (callable(TInner, mixed, mixed): TKey) $innerKeySelector
     * @param (callable(TValue, TInner): TResult) $resultSelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TResult>
     */
    #[\Override]
    public function join(iterable $inner, callable $outerKeySelector, callable $innerKeySelector, callable $resultSelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        $comparer ??= $this->_equalityComparer;
        return $this->derive(new JoinIterator($this->_iterable, self::convertToIterator($inner), $outerKeySelector, $innerKeySelector, $resultSelector, $comparer));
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
     * @param (callable(TValue, mixed, mixed): (int|float))|null $selectorFn Her öğeye uygulanacak bir dönüştürme işlevi.
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için Comparer
     * @return int|float Dizideki maksimum değer.
     */
    #[\Override]
    public function max(?callable $selectorFn = null, callable|ComparerInterface|null $comparer = null): int|float
    {
        $comparer ??= $this->_comparer;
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
        $comparer ??= $this->_comparer;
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
     * @param (callable(TValue, mixed, mixed): (int|float))|null $selectorFn Her öğeye uygulanacak bir dönüştürme işlevi.
     * @param \Gek\Collections\Contracts\ComparerInterface|callable|null $comparer Anahtarları karşılaştırmak için Comparer
     * @return int|float Dizideki minimum değer.
     */
    #[\Override]
    public function min(?callable $selectorFn = null, callable|ComparerInterface|null $comparer = null): int|float
    {
        $comparer ??= $this->_comparer;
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
        $comparer ??= $this->_comparer;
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
        return $this->derive(new OfTypeIterator($this->_iterable, $typeName));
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
        $comparer ??= $this->_comparer;
        return new OrderedEnumerable(new OrderedIterator($this->_iterable, null, $comparer, false), $this->_equalityComparer, $this->_comparer);
    }

    /**
     * Belirli bir karşılaştırıcıyı kullanarak bir dizinin öğelerini artan düzende sıralar.
     *
     * @param (callable(TValue, mixed, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function orderBy(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        $comparer ??= $this->_comparer;
        return new OrderedEnumerable(new OrderedIterator($this->_iterable, $selectorFn, $comparer, false), $this->_equalityComparer, $this->_comparer);
    }

    /**
     * Belirli bir karşılaştırıcıyı kullanarak bir dizinin öğelerini azalan düzende sıralar.
     *
     * @param (callable(TValue, mixed, mixed): mixed) $selectorFn
     * @param ComparerInterface|(callable(mixed, mixed): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function orderByDescending(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        $comparer ??= $this->_comparer;
        return new OrderedEnumerable(new OrderedIterator($this->_iterable, $selectorFn, $comparer, true), $this->_equalityComparer, $this->_comparer);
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
        $comparer ??= $this->_comparer;
        return new OrderedEnumerable(new OrderedIterator($this->_iterable, fn($i, $k) => $k, $comparer, false), $this->_equalityComparer, $this->_comparer);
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
        $comparer ??= $this->_comparer;
        return new OrderedEnumerable(new OrderedIterator($this->_iterable, fn($i, $k) => $k, $comparer, true), $this->_equalityComparer, $this->_comparer);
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
        $comparer ??= $this->_comparer;
        return new OrderedEnumerable(new OrderedIterator($this->_iterable, null, $comparer, true), $this->_equalityComparer, $this->_comparer);
    }

    /**
     * Dizinin başına bir değer ekler.
     *
     * @param mixed $item Kaynak dizinin başına eklenecek değer
     * @param mixed|null $key Kaynak dizinin başına eklenecek değerin anahtarı
     * @return EnumerableInterface<TValue> item ile başlayan yeni bir dizi
     */
    #[\Override]
    public function prepend(mixed $item, mixed $key = null): EnumerableInterface
    {
        $it = new AppendIterator();
        $kvp = new KvpArrayIterator();
        $kvp->addKeyValue($key ?? 0, $item);
        $it->append($kvp);
        $it->append($this->_iterable);
        return $this->derive($it);
    }

    /**
     * Belirli bir aralıkta bir tam sayı dizisi oluşturur.
     *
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
     * @return EnumerableInterface<TValue> Öğeleri giriş dizisininkilere ters sırada karşılık gelen bir dizi.
     */
    #[\Override]
    public function reverse(): EnumerableInterface
    {
        return $this->derive(new ReverseIterator($this->_iterable));
    }

    /**
     * Dizinin her bir öğesini yeni bir forma yansıtır.
     *
     * @template TSelected
     * @param (callable(TValue, mixed, mixed): TSelected) $selectorFn
     * @param (callable(TValue, mixed, mixed): array-key)|null $keySelectorFn
     * @return EnumerableInterface<TSelected>
     */
    #[\Override]
    public function select(callable $selectorFn, ?callable $keySelectorFn = null): EnumerableInterface
    {
        return $this->derive(new SelectIterator($this->_iterable, $selectorFn, $keySelectorFn));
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
        return $this->derive(new SelectManyIterator($this->_iterable, $collectionSelector));
    }

    /**
     * Belirtilen bir EqualityComparer kullanarak öğelerini karşılaştırarak iki dizinin eşit olup olmadığını belirler .
     *
     * @param iterable<TValue> $second
     * @param EqualityComparerInterface|null $comparer
     * @return bool trueiki kaynak dizisi eşit uzunluktaysa ve karşılık gelen elemanları şuna göre eşitse comparer; Aksi takdirde, false.
     */
    #[\Override]
    public function sequenceEqual(iterable $second, ?EqualityComparerInterface $comparer = null): bool
    {
        $comparer ??= $this->_equalityComparer;
        if ($this === $second) {
            return true;
        }
        if ($this->_iterable === $second) {
            return true;
        }
        if (!($second instanceof EnumerableInterface)) {
            $second = new self(self::convertToIterator($second));
        }
        $tCount = 0;
        if ($this->tryGetNonEnumeratedCount($tCount)) {
            $sCount = 0;
            if ($second->tryGetNonEnumeratedCount($sCount)) {
                if ($tCount != $sCount) {
                    return false;
                }
            }
        }

        if ($comparer === null) {
            $comparer = EqualityComparer::Default();
        }


        /** @var Iterator $it1 */
        $it1 = $this->getIterator();
        /** @var Iterator $it2 */
        $it2 = self::convertToIterator($second);
        $it1->rewind();
        $it2->rewind();
        while ($it1->valid()) {
            if (!($it2->valid() && $comparer->equalsObjects($it1->current(), $it2->current()) && $comparer->equalsObjects($it1->key(), $it2->key()))) {
                return false;
            }
            $it1->next();
            $it2->next();
        }
        if ($it2->valid()) {
            return false;
        }

        return true;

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
            // where() arayuz sozlesmesi geregi EnumerableInterface dondurur;
            // bu arayuz IteratorAggregate DEGIL, dolayisiyla dogrudan foreach
            // edilemez. Enumerable::convertToIterator() hem somut Enumerable'i
            // (ic Iterator'ini vererek) hem de diger iterable'lariIterator'a
            // cevirir; runtime davranisi birebir ayni kalir.
            foreach (self::convertToIterator($this->where($whereFn)) as $k => $v) {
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
        return $this->derive(new SkipIterator($this->_iterable, $count));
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
        return $this->derive(new SkipLastIterator($this->_iterable, $count));
    }

    /**
     * Belirtilen koşul doğru olduğu sürece bir dizideki öğeleri atlar ve ardından kalan öğeleri döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function skipWhile(callable $whereFn): EnumerableInterface
    {
        return $this->derive(new SkipWhileIterator($this->_iterable, $whereFn));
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
            $this->_iterable->rewind();
            // Eski halde valid() kontrolu yapilmadan current() cagrilirdi;
            // EmptyIterator'da BadMethodCallException firlatirdi.
            if (!$this->_iterable->valid()) {
                return 0;
            }
            $sum = $this->_iterable->current() ?? 0;
            $this->_iterable->next();
            while ($this->_iterable->valid()){
                $sum += $this->_iterable->current();
                $this->_iterable->next();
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
        return $this->derive(new TakeIterator($this->_iterable, $count));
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
        return $this->derive(new TakeLastIterator($this->_iterable, $count));
    }

    /**
     * Belirtilen koşul doğru olduğu sürece bir diziden öğeler döndürür.
     *
     * @param (callable(TValue, mixed, mixed): bool) $whereFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function takeWhile(callable $whereFn): EnumerableInterface
    {
        return $this->derive(new TakeWhileIterator($this->_iterable, $whereFn));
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
        return iterator_to_array($this->_iterable, $preserveKeys);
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
        $comparer ??= $this->_equalityComparer;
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
     * Anahtarları karşılaştırmak için karşılaştırıcıyı kullanarak bir \Gek\Collections\Enumerables\Enumerable öğesinden bir HashSet oluşturur.
     *
     * @param EqualityComparerInterface|null $comparer
     * @return HashSet<TValue>
     */
    #[\Override]
    public function toHashSet(?EqualityComparerInterface $comparer = null): HashSet
    {
        $comparer ??= $this->_equalityComparer;
        // HashSet::__construct(?iterable $collection, int $capacity, comparer $comparer)
        // seklinde; $comparer, 3. parametredir. Eskiden 2. parametreye (capacity)
        // gonderildigi icin TypeError firliordu.
        return new HashSet($this->_iterable, 0, $comparer);
    }

    /**
     * \Gek\Collections\Enumerables\Enumerable değerlerini içeren bir ArrayList oluşturur.
     *
     * @return ArrayList<TValue>
     */
    #[\Override]
    public function toArrayList(): ArrayList
    {
        return new ArrayList($this->_iterable);
    }

    /**
     * @param Traversable<int|string, mixed> $iterator
     */
    protected function tryCountCalculate(Traversable $iterator, int &$count):bool{

        if ($iterator instanceof \Countable){
            $count  = $iterator->count();
            return true;
        }

        if($iterator instanceof CastIterator){
            return $this->tryCountCalculate($iterator->getInnerIterator(),$count);
        }

        if($iterator instanceof DefaultIfEmptyIterator){
            if($this->tryCountCalculate($iterator->getInnerIterator(),$count)){
                if($count === 0){
                    $count = 1;
                }
                return true;
            }
        }

        if($iterator instanceof OrderedIterator){
            return $this->tryCountCalculate($iterator->getInnerIterator(),$count);
        }

        if($iterator instanceof ReverseIterator){
            return $this->tryCountCalculate($iterator->getInnerIterator(),$count);
        }

        if($iterator instanceof SelectIterator){
            return $this->tryCountCalculate($iterator->getInnerIterator(),$count);
        }

        if($iterator instanceof SkipIterator || $iterator instanceof SkipLastIterator){
            if($this->tryCountCalculate($iterator->getInnerIterator(),$count)){
                $skiped = $iterator->getSkipCount();
                if($skiped < 0){
                    $count = 0;
                    return false;
                }
                $count -= $skiped;
                $count = max($count,0);
                return true;
            }
        }

        if($iterator instanceof SortIterator){
            return $this->tryCountCalculate($iterator->getIterator(),$count);
        }

        if($iterator instanceof TakeIterator || $iterator instanceof TakeLastIterator){
            if ($this->tryCountCalculate($iterator->getInnerIterator(),$count)){
                $take = $iterator->getTakeCount();
                if($take < 0){
                    $count = 0;
                    return false;
                }
                $count = min($take,$count);
                return true;
            }
        }

        $count = 0;
        return false;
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
        return $this->tryCountCalculate($this->_iterable,$count);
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
        $comparer ??= $this->_equalityComparer;
        return $this->derive(new UnionIterator($this->_iterable, self::convertToIterator($second), $comparer));
    }

    /**
     * Belirtilen bir  seçici işlevine göre iki dizinin küme birleşimini üretir.
     *
     * @template TKey
     * @param iterable<mixed> $second
     * @param (callable(mixed, mixed, mixed): TKey) $keySelector
     * @param EqualityComparerInterface|null $comparer
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function unionBy(iterable $second, callable $keySelector, ?EqualityComparerInterface $comparer = null): EnumerableInterface
    {
        $comparer ??= $this->_equalityComparer;
        return $this->derive(new UnionByIterator($this->_iterable, self::convertToIterator($second), $keySelector, $comparer));
    }

    /**
     * Bir koşul işlevini kullanarak bir değer dizisini filtreler.
     *
     * @param (callable(TValue, mixed, mixed): bool) $fn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function where(callable $fn): EnumerableInterface
    {
       return $this->derive(new \CallbackFilterIterator($this->_iterable, $fn));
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
        if ($third !== null) {
            $third = self::convertToIterator($third);
        }
        $second = self::convertToIterator($second);
        return $this->derive(new ZipIterator($this->_iterable, $second, $third, $resultSelector));
    }

    /**
     * @param int $skip
     * @param int $take
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function limit(int $skip, int $take = -1): EnumerableInterface
    {
        return $this->derive(new LimitIterator($this->_iterable, $skip, $take));
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sort(?callable $compareFn = null): EnumerableInterface
    {
        return $this->derive(new SortIterator($this->_iterable, $compareFn));
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortDesc(?callable $compareFn = null): EnumerableInterface
    {
        return $this->derive(new SortIterator($this->_iterable, $compareFn, true));
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortKey(?callable $compareFn = null): EnumerableInterface
    {
        return $this->derive(new SortIterator($this->_iterable, $compareFn, false, true));
    }

    /**
     * @param (callable(mixed, mixed): int)|null $compareFn
     * @return \Gek\Collections\Enumerables\Enumerable<TValue>
     */
    #[\Override]
    public function sortKeyDesc(?callable $compareFn = null): EnumerableInterface
    {
        return $this->derive(new SortIterator($this->_iterable, $compareFn, true, true));
    }

    /**
     * @return SplFixedArray<TValue>
     */
    #[\Override]
    public function toSplFixedArray(): SplFixedArray
    {
        return SplFixedArray::fromArray($this->toArray());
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
        return $this->derive(new NormalizeKeysIterator($this->_iterable,$preverseOldKeys));
    }

    /**
     * @param bool $executeIterator
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function cache(bool $executeIterator = false):EnumerableInterface{
        return $this->derive(new CachedIterator($this->_iterable,$executeIterator));
    }

    #endregion EnumerableInterface
}
