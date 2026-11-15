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
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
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
use Gek\Collections\Enumerables\Iterators\CombineIterator;
use Gek\Collections\Enumerables\Iterators\EntriesIterator;
use Gek\Collections\Enumerables\Iterators\FlipIterator;
use Gek\Collections\Enumerables\Iterators\KeyFilterIterator;
use Gek\Collections\Enumerables\Iterators\MapWithKeysIterator;
use Gek\Collections\Enumerables\Iterators\MergeIterator;
use Gek\Collections\Enumerables\Iterators\OnlyValuesOrKeysIterator;
use Gek\Collections\Enumerables\Iterators\WithKeysIterator;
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
use Gek\Collections\Enumerables\Iterators\OfTypeIterator;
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
use Gek\Collections\Enumerables\Iterators\GeneratorIterator;
use Iterator;
use IteratorAggregate;
use IteratorIterator;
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
     * F.27-G6c-3 kernel modeli (DECISIONS 2.29 G6c-3 KARARLARI): akisin
     * KAYNAGI. ESKI fabrika modeli (`_factory` Closure) KALKTI; hedef model
     * kaynagi `iterable` olarak tasir ve her tuketim `toIterator()` uzerinden
     * taze bir Iterator cagirir → rewindable zincir yapisal olarak gelir.
     *
     * MADDE 4.12 KORUNUYOR: IteratorAggregate'de getIterator()'in SONUCU
     * degil KENDISI saklanir; koleksiyonlarin uretici govdesi generator
     * dondurse de her tuketim taze uretir (count()+toArray() kalibi saglam).
     *
     * @var iterable<array-key, TValue>
     */
    protected iterable $iterable;

    /**
     * Sayim fabrikasi (K-1): tryCountCalculate'in instanceof zincirinin
     * yerini alir. null = sayim enumerasyon gerektirir (O(n)).
     *
     * @var \Closure():int|null
     */
    protected ?\Closure $_countFn = null;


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
     *
     * FINAL: `newEnumerable()` / `newOrderedEnumerable()` / `thenBy()`
     * `new static(...)` ile ayni iki parametreli imzaya guvenir. Alt sinif
     * imzayi degistirirse bu kapidan uretim sessizce kirilir; final,
     * sozlesmeyi derleme zamaninda garanti eder (PHPStan `new.static`
     * uyarisinin karsiligi da budur).
     */
    final public function __construct(iterable|\Closure $source, ?\Closure $countFn = null)
    {
        // Zincir duzlestirme: Enumerable'i sarmalamak yerine kaynagini devral.
        if ($source instanceof self) {
            $this->iterable = $source->iterable;
            $this->_countFn = $source->_countFn;
            return;
        }
        if ($source instanceof \Closure) {
            // Factory deseni: Closure TEK KULLANIMLIK generator uretir.
            // GeneratorIterator her tuketimde factory'yi yeniden cagirdigi
            // icin akis yeniden-tuketilebilir kalir (madde 4.12).
            $this->iterable = new GeneratorIterator($source);
            $this->_countFn = $countFn;
            return;
        }
        $this->iterable = $source;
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
     *   devralir : cast, ordered, reverse, select, sort,
     *              flip/entries/values/keys/withKeys/normalizeKeys (F.27-G6b)
     *   duzeltir : skip/skipLast -> max(0, c - n) ; take/takeLast -> min(n, c)
     *              defaultIfEmpty -> c == 0 ? 1 : c
     *              append/prepend/appendKeyed/prependKeyed -> c + 1
     *   gecersiz : where, distinct(By), except(By), intersect(By), union(By),
     *              groupBy, join, groupJoin, selectMany, skipWhile, takeWhile,
     *              chunk, ofType, concat, limit, cache, mapWithKeys (null-atlama)
     *   iki-akisli: zip/combine -> minCount (deriveWithCount, karar 7)
     *
     * @template TDerived
     * @param \Closure(Iterator):Iterator<array-key, TDerived> $wrap
     * @param 'none'|'inherit'|'defaultIfEmpty'|'plusOne'|array{0:'skip'|'take',1:int} $countRule
     * @return self<TDerived>
     */
    protected function derive(\Closure $wrap, string|array $countRule = self::COUNT_NONE): self
    {
        // G6c-3a GECICI KATMANI: eski `$inner()` fabrika cagrisi yerine
        // `$src->toIterator()`. Her tuketim `$this->iterable` uzerinden TAZE
        // zincir ceker — eski fabrika zinciriyle ayni yeniden-tuketim
        // semantigi korunur (madde 4.12). G6c-3b'de bu metod ve tum
        // cagrilari newEnumerable(new Motor(...)) ile degistirilecek;
        // katman o zaman fiziksel olarak kalkar.
        $src = $this;
        return new self(
            static fn(): \Iterator => $wrap($src->toIterator()),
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
        // G6c-3a GECICI KATMANI — derive() ile ayni gerekce.
        $src = $this;
        return new self(
            static fn(): \Iterator => $wrap($src->toIterator()),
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
     * F.27-G6c-3b HEDEF MODEL (DECISIONS 2.29 G6c-3 KARARLARI, etut bulgusu 3):
     * 6 dalli tip agaci artik iterator FABRIKASI degil, dogrudan `$iterable`
     * KAYNAGINI uretir. ESKI `factoryOf` sarmalayicisi her kaynagi (dizi dahil)
     * bir Closure/GeneratorIterator'a cevirdigi icin `$this->iterable`'daki
     * TIP BILGISINI siliyordu. Kayip iki sey:
     *   - sayim kisayolu: dizi -> GeneratorIterator (Countable degil, findCount
     *     null) → countFactoryOf NULL;
     *   - motorlarin TIP-TANILI hizli yollari (TakeLastIterator B4 seekable).
     * Yeni modelde dizi dizi, koleksiyon koleksiyon olarak kalir → sayim O(1)
     * kanali ve hizli yollar gorunur kalir.
     *
     * @template WValue
     * @param iterable<WValue>|WValue $iterable
     * @return self<WValue>
     */
    public static function wrap(mixed $iterable): self
    {
        // Enumerable zaten hedef modelde; ctor zincir duzlestirmesi kaynagi ve
        // sayim kisayolunu dogrudan devralir (sarmalama gereksiz).
        // is_iterable: array | Iterator | IteratorAggregate (Generator dahil).
        if (is_iterable($iterable)) {
            return new self($iterable);
        }
        if (is_string($iterable)) {
            // Eski davranis paritesi: StringIterator ctor'u kod noktasi
            // dogrulamasi yapar (gecersiz kodlama -> InvalidArgumentException);
            // uretim closure DISINDA kalir ki hata zamanlamasi degismesin.
            return new self(new StringIterator($iterable));
        }
        if (is_resource($iterable)) {
            return new self(new StreamIterator($iterable));
        }
        if (is_object($iterable)) {
            // Traversable olmayan gezilebilir nesne: taze ureten factory.
            // Closure, ctor'da GeneratorIterator'a sarilir (madde 4.12).
            return new self(static function () use ($iterable): \Generator {
                foreach ($iterable as $k => $v) {
                    yield $k => $v;
                }
            });
        }
        throw new GekCollectionsException('Unsupported type for Enumerable::wrap.');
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
            // G6c-3a: `_factory` alani kalkti; taze iterator ureten factory
            // dondurulur. Closure sinif icinde tanimlandigi icin protected
            // toIterator() erisimi gecerlidir (visibility sinif seviyesinde).
            return static fn(): Iterator => $mixed->toIterator();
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
        // F.27-G6c-3b K-A (kullanici karari 15.11): zincir dugumleri
        // (EnumerableChainInterface) Countable DEGILdir; sayimi motorun
        // findCount()'undan alinir. Kurulumda BIR KEZ hesaplanir — motor
        // child'i dizi/Countable/chain dugumu oldugu icin O(1) veya null
        // (notr); akis asla tam gezilmez. Bu dal olmasaydi govde gocu
        // (newEnumerable(new Motor(...))) sayim kisayolunu sile sile
        // ilerletirdi.
        if ($mixed instanceof EnumerableChainInterface) {
            $c = $mixed->findCount();
            return $c === null ? null : static fn(): int => $c;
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


    #endregion statics

    #region utils

    /**
     * Kaynagi bir Iterator'a cevirir (array / IteratorAggregate / Iterator).
     *
     * F.27-G6c-3 kernel modeli (DECISIONS 2.29 G6c-3 KARARLARI): akis
     * kaynagi `iterable` olarak tasinir; her tuketim bu kapidan taze bir
     * Iterator gecerir. ESKI `_factory` Closure zincirinin yerini alir.
     *
     * SIRASI KORUNDU: IteratorAggregate dali birincidir. Bir nesne hem
     * Iterator hem IteratorAggregate uygulayabilir; dal sirasi boyle bir
     * kaynakta davranisi belirler, o yuzden mevcut sira degismedi.
     */
    protected function toIterator(): Iterator
    {
        if ($this->iterable instanceof IteratorAggregate) {
            // getIterator()'in donus tipi Traversable'dir; bu metodun vaat
            // ettigi Iterator DEGIL. Generator pratikte Iterator'un alt
            // tipidir ama tip bunu garanti etmez — adin vaadini tip de tasi.
            $it = $this->iterable->getIterator();
            return $it instanceof Iterator ? $it : new IteratorIterator($it);
        }
        if (is_array($this->iterable)) {
            return new ArrayIterator($this->iterable);
        }

        // Son dal: PHP Traversable'i yalnizca Iterator ve IteratorAggregate'e
        // verir, ama tip sistemi bunu bilemez. Acik kontrol hem Iterator
        // vaatini kanitlar hem davranisi degistirmez.
        return $this->iterable instanceof Iterator
            ? $this->iterable
            : new IteratorIterator($this->iterable);
    }

    /**
     * Yeni bir akis ornegi uretir (operatorlerin ortak fabrikasi).
     *
     * Late static binding: alt siniflar kendi turlerini korur;
     * OrderedEnumerable'da override ile aradan gecen her operator turu
     * dusurur (K1 — .NET IOrderedEnumerable paritesi).
     *
     * DONUS TIPI `static` DEGIL `EnumerableInterface`: `static` bildirimi
     * alt sinifin "bu operator benim turumu SURDURMUYOR" demesini imkansiz
     * kilardi. Varsayilan davranis yine `new static`.
     *
     * @param iterable<array-key, TValue>|\Closure $source
     *
     * @return EnumerableInterface<TValue>
     */
    protected function newEnumerable(iterable|\Closure $source): EnumerableInterface
    {
        return new static($source);
    }

    /**
     * Tip-DERISTIREN operatorler icin generic akis ureteci.
     *
     * newEnumerable `EnumerableInterface<TValue>` sabit dondurur (tip-koruyan
     * operatorler: where/take/append ...). select/selectMany/entries/
     * mapWithKeys gibi deger tipini DEGISTIREN operatorler bu kapiyi kullanir:
     * TNew taze bir metot-template'idir, govde `new static` (derive emsali —
     * PHPStan `static<mixed>` → `EnumerableInterface<TNew>` atamasina izin
     * verir; motorun somut deger tipi TNew'a BAGLANMAZ, boylece chunk gibi
     * deger-tipi-farkli motorlar newEnumerable'da kalip kirilmaz).
     *
     * @template TNew
     * @param iterable<array-key, TNew>|\Closure $source
     *
     * @return EnumerableInterface<TNew>
     */
    protected function newTypedEnumerable(iterable|\Closure $source): EnumerableInterface
    {
        // `new self` (new static DEGIL): self = metodun tanimlandigi sinif
        // (Enumerable), calisma sinifindan bagimsiz. ESKI `derive` da `new self`
        // kullaniyordu — boylece OrderedEnumerable uzerinden gecen tip-deristiren
        // operator (select/selectMany/entries/mapWithKeys) de `thenBy` yetkisini
        // dusurur (K1, tek nokta; OrderedEnumerable override gerekmez).
        return new self($source);
    }

    /**
     * Siralama zincirini `OrderedEnumerable` olarak surduren uretec
     * (`order*` ailesinin ortak kapisi).
     *
     * KOPYADAN BILINCLI SAPMA (madde 83 — kopya iddiadir): kopya bu kapiyi
     * `new OrderedEnumerable($iterable)` ile acar ve sayim fabrikasini
     * dusurur; `order()->count()` boylece O(1)'den O(n)'e duser. Burada
     * `_countFn` devralinir — siralama eleman sayisini degistirmez, kisayol
     * gecerlidir.
     *
     * @param iterable<array-key, TValue>|\Closure $source
     *
     * @return OrderedEnumerableInterface<TValue>
     */
    protected function newOrderedEnumerable(iterable|\Closure $source): OrderedEnumerableInterface
    {
        return new OrderedEnumerable($source, $this->_countFn);
    }
    #endregion utils

    #region IteratorAggregate

    /**
     * Retrieve an external iterator.
     *
     * @return Iterator<array-key, TValue>
     *
     * @throws Exception on failure.
     *
     * TUZAK (kritik): govdede `return` ile `yield` KESINLIKLE karismaz. Bir
     * fonksiyon govdesinde `yield` gectigi an o fonksiyon generator olur ve
     * icindeki `return <deger>` disariya <deger>'i YIELD ETMEZ, yalnizca
     * generator'un getReturn() degerini ayarlar. Onceki surumdeki
     * `if (...) return $this->iterable->getIterator();` dali bu yuzden bos
     * generator uretiyordu: zincirdeki her IteratorAggregate halkasi
     * (where/ofType/cast/distinct...) sessizce hic eleman uretmiyordu.
     *
     * `yield from` hem array hem IteratorAggregate hem Iterator ile calisir,
     * govdede `return` yoktur ve her cagri kaynagi bastan gezen TAZE bir
     * generator uretir (yeniden-tuketilebilirlik, madde 4.12).
     *
     * @link https://php.net/manual/en/iteratoraggregate.getiterator.php
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        yield from $this->iterable;
    }

    #endregion IteratorAggregate

    #region EnumerableInterface


    public function aggregate(callable $fn, mixed $start = null, ?callable $resultFn = null): mixed
    {
        $it = $this->toIterator();
        $it->rewind();
        if (!$it->valid()) {
            if ($start === null) {
                throw new InvalidOperationException('The iterator does not contain any elements.');
            }
            return $resultFn !== null ? $resultFn($start) : $start;
        }
        $total = $start;
        if ($total === null) {
            $total = $it->current();
            $it->next();
        }
        while ($it->valid()) {
            $total = $fn($total, $it->current(), $it->key());
            $it->next();
        }
        return $resultFn !== null ? $resultFn($total) : $total;
    }

    public function all(callable $fn): bool
    {
        foreach ($this->getIterator() as $k => $v) {
            if (!$fn($v, $k)) {
                return false;
            }
        }
        return true;
    }

    public function any(?callable $fn = null): bool
    {
        if ($fn === null) {
            $it = $this->toIterator();
            $it->rewind();
            return $it->valid();
        }
        foreach ($this->getIterator() as $k => $v) {
            if ($fn($v, $k)) {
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
        // F.27-G6c-3b govde gocu: sayim devri COUNT_PLUS_ONE ->

        // InjectIterator::findCount() = child + 1.
        return $this->newEnumerable(new InjectIterator($this->iterable, $item, atHead: false));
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
        return $this->newEnumerable(new KeyedInjectIterator($this->iterable, $key, $item, atHead: false));
    }    public function average(?callable $fn = null): float
    {
        $sum = 0;
        $count = 0;
        if ($fn === null) {
            foreach ($this->getIterator() as $v) {
                if ($v !== null) { $sum += $v; $count++; }
            }
        } else {
            foreach ($this->getIterator() as $k => $v) {
                $v = $fn($v, $k);
                if ($v !== null) { $sum += $v; $count++; }
            }
        }
        if ($count === 0) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $sum / $count;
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
        // F.27-G6c-3b govde gocu: eager dogrulama ayri satir GEREKTIRMEZ —
        // motor artik dogrudan (tembel fabrika ICEINDE DEGIL) kuruluyor, ctor
        // $size < 1 i ayni anda ve ayni kaynaktan FIRLATIR (mesaj/zamanlama
        // paritesi). KAZANIM: ChunkIterator::findCount() = ceil(child/size)
        // (ESKI derive'da kural yoktu → sayim kisayolu kapaliydi).
        return $this->newEnumerable(new ChunkIterator($this->iterable, $size, false, $keySelector));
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

    public function containsItem(mixed $value, EqualityComparerInterface|callable|null $comparer = null): bool
    {
        if ($comparer === null) {
            $comparer = EqualityComparer::Default();
        }
        foreach ($this as $i) {
            $hit = $comparer instanceof EqualityComparerInterface
                ? $comparer->equalsObjects($value, $i)
                : $comparer($value, $i);
            if ($hit) {
                return true;
            }
        }
        return false;
    }

    /**
     * Belirtilen dizideki kaç öğenin bir koşulu karşıladığını gösteren bir sayı döndürür.
     *
     * @param (callable(TValue, mixed): bool)|null $fn
     * @return int
     */
    #[\Override]
    public function count(?callable $fn = null): int
    {
        if ($fn !== null) {
            $count = 0;
            // 2.28 m1: predicate YALNIZCA ($value, $key) alir.
            foreach ($this->toIterator() as $k => $v) {
                if ($fn($v, $k)) {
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
        foreach ($this->toIterator() as $v) {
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
        // F.27-G6c-3b govde gocu: sayim devri COUNT_DEFAULT_IF_EMPTY ->

        // DefaultIfEmptyIterator::findCount() = (cnt > 0 ? cnt : 1).
        return $this->newEnumerable(new DefaultIfEmptyIterator($this->iterable, $default, $defaultKey));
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

    public function elementAt(int $index): mixed
    {
        $found = null;
        if ($this->tryEntryAt($found, $index)) {
            return $found[1];
        }
        throw new ArgumentOutOfRangeException('Index was out of range.', argumentName: 'index');
    }

    public function elementAtEntry(int $index): array
    {
        $found = null;
        if ($this->tryEntryAt($found, $index)) {
            return $found;
        }
        throw new ArgumentOutOfRangeException('Index was out of range.', argumentName: 'index');
    }

    public function elementByKey(mixed $key, ?EqualityComparerInterface $equalityComparer = null): mixed
    {
        $found = $this->findEntryByKey($key, $equalityComparer);
        if ($found !== null) {
            return $found[1];
        }
        throw new ArgumentOutOfRangeException('Key was not found.', argumentName: 'key');
    }

    public function get(mixed $key, mixed $default = null, ?EqualityComparerInterface $equalityComparer = null): mixed
    {
        $found = $this->findEntryByKey($key, $equalityComparer);
        return $found === null ? $default : $found[1];
    }

    public function elementAtOrDefault(int $index, mixed $default): mixed
    {
        $found = null;
        if ($this->tryEntryAt($found, $index)) {
            return $found[1];
        }
        return $default;
    }

    public function elementAtEntryOrDefault(int $index, array $defaultEntry): array
    {
        $found = null;
        if ($this->tryEntryAt($found, $index)) {
            return $found;
        }
        return $defaultEntry;
    }

    public function elementByKeyOrDefault(mixed $key, mixed $default, ?EqualityComparerInterface $equalityComparer = null): mixed
    {
        $found = $this->findEntryByKey($key, $equalityComparer);
        return $found === null ? $default : $found[1];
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
        // F.27-G6c-3b-2 govde gocu: anahtar kumesi KURULUMDA sabitlenir
        // (KeyFilterIterator kumeyi tamponlar); motor her tuketimde child'i
        // taze gezinir. Sayim notr (eleme).
        return $this->newEnumerable(
            new KeyFilterIterator($this->iterable, $keyList, $equalityComparer, KeyFilterIterator::MODE_ONLY)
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
        // F.27-G6c-3b-2 govde gocu: only ile ayni motor/kalip (MODE_EXCEPT).
        return $this->newEnumerable(
            new KeyFilterIterator($this->iterable, $keyList, $equalityComparer, KeyFilterIterator::MODE_EXCEPT)
        );
    }

    public function first(?callable $whereFn = null): mixed
    {
        $found = $this->findFirstEntry($whereFn);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function firstEntry(?callable $whereFn = null): array
    {
        $found = $this->findFirstEntry($whereFn);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found;
    }

    public function firstOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed
    {
        $found = $this->findFirstEntry($whereFn);
        return $found === null ? $defaultValue : $found[1];
    }

    public function firstEntryOrDefault(array $defaultEntry, ?callable $whereFn = null): array
    {
        return $this->findFirstEntry($whereFn) ?? $defaultEntry;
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

    public function last(?callable $whereFn = null): mixed
    {
        $found = $this->findLastEntry($whereFn);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function lastEntry(?callable $whereFn = null): array
    {
        $found = $this->findLastEntry($whereFn);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found;
    }

    public function lastOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed
    {
        $found = $this->findLastEntry($whereFn);
        return $found === null ? $defaultValue : $found[1];
    }

    public function lastEntryOrDefault(array $defaultEntry, ?callable $whereFn = null): array
    {
        return $this->findLastEntry($whereFn) ?? $defaultEntry;
    }


    public function max(ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum(null, $comparer, true);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function maxOrDefault(mixed $default, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum(null, $comparer, true);
        return $found === null ? $default : $found[1];
    }

    public function maxSelectedValue(callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[2];
    }

    public function maxSelectedValueOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        return $found === null ? $default : $found[2];
    }

    public function maxBy(callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function maxByOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        return $found === null ? $default : $found[1];
    }

    public function maxByEntry(?callable $selector = null, ComparerInterface|callable|null $comparer = null): array
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return [$found[0], $found[1]];
    }

    public function maxByEntryOrDefault(?array $defaultEntry, ?callable $selector = null, ComparerInterface|callable|null $comparer = null): ?array
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        return $found === null ? $defaultEntry : [$found[0], $found[1]];
    }

    public function min(ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum(null, $comparer, false);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function minOrDefault(mixed $default, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum(null, $comparer, false);
        return $found === null ? $default : $found[1];
    }

    public function minSelectedValue(callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[2];
    }

    public function minSelectedValueOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        return $found === null ? $default : $found[2];
    }

    public function minBy(callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function minByOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        return $found === null ? $default : $found[1];
    }

    public function minByEntry(?callable $selector = null, ComparerInterface|callable|null $comparer = null): array
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return [$found[0], $found[1]];
    }

    public function minByEntryOrDefault(?array $defaultEntry, ?callable $selector = null, ComparerInterface|callable|null $comparer = null): ?array
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        return $found === null ? $defaultEntry : [$found[0], $found[1]];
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
     * Bir dizinin öğelerini artan düzende sıralar.
     *
     * @param ComparerInterface|(callable(TValue, TValue): int)|null $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function order(callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, null, $comparer, false));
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
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, $selectorFn, $comparer, false));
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
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, $selectorFn, $comparer, true));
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
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, static fn($v, $k) => $k, $comparer, false));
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
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, static fn($v, $k) => $k, $comparer, true));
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
        return $this->newOrderedEnumerable(new OrderedIterator($this->iterable, null, $comparer, true));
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
        return $this->newEnumerable(new PeekIterator($this->iterable, $action(...)));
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
        return $this->newEnumerable(new InjectIterator($this->iterable, $item, atHead: true));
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
        return $this->newEnumerable(new KeyedInjectIterator($this->iterable, $key, $item, atHead: true));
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
        // F.27-G6c-3b-2 govde gocu: sayim devri COUNT_INHERIT ->
        // ReverseIterator::findCount() = inheritCount.
        return $this->newEnumerable(new ReverseIterator($this->iterable));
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

    public function sequenceEqual(
        iterable $second,
        EqualityComparerInterface|callable|null $equalityComparer = null,
        bool $compareKeys = false
    ): bool {
        if ($this === $second) {
            return true;
        }
        if ($second instanceof self && $second->iterable === $this->iterable) {
            return true;
        }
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
        $eq = $equalityComparer ?? EqualityComparer::Default();
        $countA = $tCountable ? static fn(): int => $tCount : null;
        $countB = $sCountable ? static fn(): int => $sCount : null;
        return SequenceHelper::sameSequence($this, $second, $eq, $compareKeys, $countA, $countB);
    }

    public function single(?callable $whereFn = null): mixed
    {
        $found = null;
        if ($this->trySingleEntry($found, $whereFn) && $found !== null) {
            return $found[1];
        }
        throw new InvalidOperationException('The sequence does not contain exactly one element.');
    }

    public function singleEntry(?callable $whereFn = null): array
    {
        $found = null;
        if ($this->trySingleEntry($found, $whereFn) && $found !== null) {
            return $found;
        }
        throw new InvalidOperationException('The sequence does not contain exactly one element.');
    }

    public function singleOrDefault(mixed $defaultValue, ?callable $whereFn = null): mixed
    {
        $found = null;
        if (!$this->trySingleEntry($found, $whereFn)) {
            throw new InvalidOperationException('The sequence contains more than one matching element.');
        }
        return $found === null ? $defaultValue : $found[1];
    }

    public function singleEntryOrDefault(array $defaultEntry, ?callable $whereFn = null): array
    {
        $found = null;
        if (!$this->trySingleEntry($found, $whereFn)) {
            throw new InvalidOperationException('The sequence contains more than one matching element.');
        }
        return $found === null ? $defaultEntry : $found;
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
        // F.27-G6c-3b govde gocu: sayim devri deriveCount [skip,n] ->
        // SkipIterator::findCount() = max(child - n, 0). Motor negatif n icin
        // tam sayim bilir (skip(-1) == skip(0)); ESKI deriveCount null donerdi.
        return $this->newEnumerable(new SkipIterator($this->iterable, $count));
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
        // F.27-G6c-3b govde gocu: SkipLastIterator::findCount() = max(child - n, 0);
        // negatif n -> child sayimi (K-B).
        return $this->newEnumerable(new SkipLastIterator($this->iterable, $count));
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
        // F.27-G6c-3b govde gocu: kosullu atlama — sayim notr (parite).
        return $this->newEnumerable(new SkipWhileIterator($this->iterable, $whereFn));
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
        // F.27-G6c-3b govde gocu: ayni motor, negasyon sarmalayicisi.
        return $this->newEnumerable(new SkipWhileIterator(
            $this->iterable,
            static fn(mixed $v, mixed $k): bool => !$whereFn($v, $k)
        ));
    }
    /**
     * Giriş dizisinin her bir öğesinde bir dönüştürme işlevi çağrılarak elde edilen  değerleri dizisinin toplamını hesaplar .
     *
     * @param (callable(TValue, mixed): (int|float|\GMP))|null $selectorFn
     * @return int|float|\GMP
     */
    #[\Override]
    public function sum(?callable $selectorFn = null): int|float|\GMP
    {
        $sum = 0;
        if ($selectorFn === null) {
            $it = $this->toIterator();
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
        foreach ($this->toIterator() as $k => $v) {
            // 2.28 m1: selector YALNIZCA ($value, $key) alir.
            $sum += $selectorFn($v, $k);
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
        // F.27-G6c-3b govde gocu: sayim devri deriveCount [take,n] ->
        // TakeIterator::findCount() = min(child, n). Motor negatif n icin 0
        // bilir (ESKI deriveCount muhafazakar null donerdi) — K1 kilidi:
        // testTakeNegativeCountIsZeroAndKnown.
        return $this->newEnumerable(new TakeIterator($this->iterable, $count));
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
        // F.27-G6c-3b govde gocu: TakeLastIterator::findCount() = min(child, n),

        // negatif n -> 0 (K-B). B4 seekable hizli yolu + yeni dizi dilimi
        // motorun icinde; dizi artik sarmalanmadan motora ulasiyor.
        return $this->newEnumerable(new TakeLastIterator($this->iterable, $count));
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
        // F.27-G6c-3b govde gocu: kosullu kesme — sayim notr (motor findCount
        // override ETMEZ), ESKI COUNT_NONE ile parite.
        return $this->newEnumerable(new TakeWhileIterator($this->iterable, $whereFn));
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
        // F.27-G6c-3b govde gocu: ayni motor, negasyon sarmalayicisi.
        return $this->newEnumerable(new TakeWhileIterator(
            $this->iterable,
            static fn(mixed $v, mixed $k): bool => !$whereFn($v, $k)
        ));
    }
    /**
     * Bir \Gek\Collections\Enumerables\Enumerable den bir dizi oluşturur.
     *
     * @param bool $preserveKeys
     * @return array<array-key, TValue>
     * @throws \TypeError
     */
    #[\Override]
    public function toArray(bool $preserveKeys = false, KeyConflict $onConflict = KeyConflict::Throw): array
    {
        if (!$preserveKeys) {
            return iterator_to_array($this->toIterator(), false);
        }
        // F.27-G6c sozlesme gocui: ESKI `iterator_to_array(..., true)` duplicate
        // anahtari SESSIZ yutuyordu (PHP native son-kazanc). Sessiz veri kaybi
        // yasak (2.5/2.7 emsali) — cakisma artik $onConflict politikasiyla
        // cozulur, varsayilan THROW.
        $result = [];
        foreach ($this->toIterator() as $key => $value) {
            // PHP dizi anahtari yalniz int|string tasir. Gecersiz tipte
            // (object/float/null/bool) PHP'nin ham hatasi/koersiyonu beklenmez;
            // yonlendirme mesajli InvalidOperationException atar (uc politikada
            // AYNI mesaj — kopya sozlesmesi). Float koersiyonu da buraya duser:
            // sessiz float->int veri kaybi yerine fail-fast.
            if (!is_int($key) && !is_string($key)) {
                throw new InvalidOperationException(
                    'toArray(true) requires int|string keys; got ' . get_debug_type($key)
                    . '. Use toDictionary() or toHashSet() for arbitrary keys.'
                );
            }
            // array_key_exists: null-degerli anahtar "yok" sayilmaz (4.4 emsali).
            if (array_key_exists($key, $result)) {
                if ($onConflict === KeyConflict::Throw) {
                    throw new InvalidOperationException(
                        'An item with the key ' . (is_int($key) ? (string) $key : "'{$key}'")
                        . ' already exists. Choose a KeyConflict policy to resolve the conflict.'
                    );
                }
                if ($onConflict === KeyConflict::FirstWins) {
                    continue;
                }
                // LastWins: ESKI sessiz son-kazanc davranisinin acik hali.
            }
            $result[$key] = $value;
        }
        return $result;
    }

    /**
     * Belirli bir anahtar seçici işlevine, bir karşılaştırıcıya ve bir öğe seçici işlevine göre bir \Gek\Collections\Enumerables\Enumerable öğesinden bir Dictionary oluşturur .
     *
     * @template TKey
     * @template TValue2
     * @param (callable(TValue, mixed): TKey)|null $keySelector
     * @param (callable(TValue, mixed): TValue2)|null $elementSelector
     * @param EqualityComparerInterface|null $comparer
     * @return Dictionary<TKey, TValue2>
     * @throws InvalidOperationException
     */
    #[\Override]
    public function toDictionary(?callable $keySelector = null, ?callable $elementSelector = null, ?EqualityComparerInterface $comparer = null, KeyConflict $onConflict = KeyConflict::Throw): Dictionary
    {
        $d = new Dictionary(comparer: $comparer);
        foreach ($this->toIterator() as $k => $v) {
            // 2.28 m1: selector YALNIZCA ($value, $key) alir; ESKI 3. arguman
            // ($this/akis) kaldirildi.
            $key = $keySelector !== null ? $keySelector($v, $k) : $k;
            $value = $elementSelector !== null ? $elementSelector($v, $k) : $v;
            // NULL ANAHTAR: addKeyValueWithConflict D3 ile HER ZAMAN atar
            // ("Key must not be null.") — politikadan bagimsiz (kopyanin
            // "Duplicate key" yanlis mesaji alinmadi, kullanici karari 14.11).
            // B2: TEK-PROBE ekleme — "dene, olmazsa politikaya sor" deseti yok.
            $d->addKeyValueWithConflict($key, $value, $onConflict);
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
        return new ArrayList($this->toIterator());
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

        $items = $this->toIterator();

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
        // F.27-G6c-3b-2 govde gocu: eleme motoru — sayim notr (parite).
        return $this->newEnumerable(new WhereIterator($this->iterable, $fn));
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
        // F.27-G6c-3b govde gocu + KAZANIM: ESKI derive'da limit icin kural
        // yoktu (COUNT_NONE) → sayim kisayolu KAPALIDI. Motor araligin gercek
        // uzunlugunu bilir: LimitIterator::findCount().
        return $this->newEnumerable(new LimitIterator($this->iterable, $skip, $take));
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
        // F.27-G6c-3b-2 govde gocu: sayim devri COUNT_INHERIT ->
        // ShuffleIterator::findCount() = inheritCount.
        return $this->newEnumerable(new ShuffleIterator($this->iterable));
    }

    /**
     * @template TKey of array-key
     * @template TItem
     * @param (callable(TValue, mixed): TKey) $groupKeySelectorFn
     * @param (callable(TValue, mixed): TItem)|null $itemSelectorFn
     * @return array<TKey, list<TItem|TValue>>
     */
    #[\Override]
    public function toGroupedArray(callable $groupKeySelectorFn, ?callable $itemSelectorFn = null): array
    {
        $res = [];
        foreach ($this->toIterator() as $k => $v) {
            // 2.28 m1: selector'lar YALNIZCA ($value, $key) alir.
            $gKey = $groupKeySelectorFn($v, $k);
            if (!array_key_exists($gKey, $res)) {
                $res[$gKey] = [];
            }
            $res[$gKey][] = $itemSelectorFn !== null ?
                $itemSelectorFn($v, $k) :
                $v;
        }
        return $res;
    }

    /**
     * @template TKey
     * @template TItem
     * @param (callable(TValue, mixed): TKey) $groupKeySelectorFn
     * @param (callable(TValue, mixed): TItem)|null $itemSelectorFn
     * @return Dictionary<TKey, ArrayList<TItem|TValue>>
     */
    #[\Override]
    public function toGroupedDictionary(callable $groupKeySelectorFn, ?callable $itemSelectorFn = null): Dictionary
    {
        $res = new Dictionary();
        foreach ($this->toIterator() as $k => $v) {
            // 2.28 m1: selector'lar YALNIZCA ($value, $key) alir.
            $gKey = $groupKeySelectorFn($v, $k);
            // CAKISMA POLITIKASI YOKTUR: ayni anahtara biriktirme beklenen
            // davranistir. B2: tryGetValue TEK probe — grup VARSA (pratikte
            // cogunluk) tek hash odenir; YOKSA liste kurulur ve eklenir.
            // (ESKI desette containsKey + addKeyValue + offsetGet = 3 hash;
            //  A/B'de FirstWins-her-zaman varyanti da olculdu: `new ArrayList`
            //  her ogede tahsis edildigi icin 45,8→53,6 ms GERILEME — bu
            //  kalip o tuzaqa dusmez: tahsis yalniz yeni grupta.)
            if (!$res->tryGetValue($gKey, $list)) {
                $list = new ArrayList();
                $res->addKeyValue($gKey, $list);
            }
            $list->add($itemSelectorFn !== null ?
                $itemSelectorFn($v, $k) :
                $v);
        }
        return $res;
    }

    /**
     * Anahtarlari sequential int'e cevirir.
     *
     * F.27-G6b gocu (kullanici onayi 14.11): ESKI NormalizeKeysIterator
     * KALKTI; govde `values()`/`entries()` kompozisyonudur. Sayim kisa yolu
     * artik korunur (ESKI COUNT_NONE bilincli kirildi — values/entries
     * sayi korur). preserveOldKeys=true eski KeyValuePair uretimini KALKTI,
     * G6a Entry tuple'ina gecti (madde 2.28 m2).
     *
     * @param bool $preserveOldKeys
     * @return ($preserveOldKeys is true ? EnumerableInterface<array{0: mixed, 1: TValue}> : EnumerableInterface<TValue>)
     */
    #[\Override]
    public function normalizeKeys(bool $preserveOldKeys = false): EnumerableInterface
    {
        return $preserveOldKeys ? $this->entries() : $this->values();
    }

    /**
     * Anahtar var mi? (terminal). containsItem'in anahtar-karsiti.
     *
     * F.27-G6b yeni yuzeyi. Lineer tarama; ayni anahtardan birden coksa
     * ilk karsilasma yeterlidir.
     *
     * @param mixed                          $key
     * @param EqualityComparerInterface|null $equalityComparer
     * @return bool
     */
    #[\Override]
    public function containsKey(mixed $key, ?EqualityComparerInterface $equalityComparer = null): bool
    {
        $ec = $equalityComparer ?? EqualityComparer::Default();
        foreach ($this as $k => $v) {
            if ($ec->equalsObjects($key, $k)) {
                return true;
            }
        }
        return false;
    }

    /**
     * containsKey alias'i (kullanici karari 14.11: containsKey ana, has alias).
     *
     * F.27-G6b yeni yuzeyi.
     *
     * @param mixed                          $key
     * @param EqualityComparerInterface|null $equalityComparer
     * @return bool
     */
    #[\Override]
    public function has(mixed $key, ?EqualityComparerInterface $equalityComparer = null): bool
    {
        return $this->containsKey($key, $equalityComparer);
    }

    /**
     * Anahtar ve degeri yer degistirir (key uretir).
     *
     * F.27-G6b yeni yuzeyi. CAKISMA POLITIKASI YOKTUR (bilincli): akis
     * cakisan anahtarlari OLDUGU GIBI tasir; tekillik terminalde cozulur.
     *
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public function flip(): EnumerableInterface
    {
        // F.27-G6c-3b-2 govde gocu: sayim devri COUNT_INHERIT ->
        // FlipIterator::findCount() = inheritCount.
        return $this->newEnumerable(new FlipIterator($this->iterable));
    }

    /**
     * Her ogeyi [key, value] tuple'ina cevirir; anahtarlar sequential.
     *
     * F.27-G6b yeni yuzeyi. G6a Entry sozlesmesiyle hizali: tuple
     * `[$key, $value]` DIZISIDIR (KeyValuePair DEGIL).
     *
     * @return EnumerableInterface<array{0: array-key, 1: TValue}>
     */
    #[\Override]
    public function entries(): EnumerableInterface
    {
        // F.27-G6c-3b-2 govde gocu: sayim devri COUNT_INHERIT ->
        // EntriesIterator::findCount() = inheritCount. Tip-deristiren: tuple.
        return $this->newTypedEnumerable(new EntriesIterator($this->iterable));
    }

    /**
     * Anahtarlari dusurur, degerleri sequential akisa indirger.
     *
     * F.27-G6b yeni yuzeyi.
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function values(): EnumerableInterface
    {
        // F.27-G6c-3b-2 govde gocu: sayim devri COUNT_INHERIT ->
        // OnlyValuesOrKeysIterator::findCount() = inheritCount.
        return $this->newEnumerable(new OnlyValuesOrKeysIterator($this->iterable));
    }

    /**
     * Yalnizca anahtarlardan olusan akis uretir (degerler duser).
     *
     * F.27-G6b yeni yuzeyi. Eski anahtar object bile olsa artik DEGER
     * konumundadir — her tip tasinabilir.
     *
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public function keys(): EnumerableInterface
    {
        // F.27-G6c-3b-2 govde gocu: values ile ayni motor (keys modu).
        return $this->newEnumerable(new OnlyValuesOrKeysIterator($this->iterable, true));
    }

    /**
     * Mevcut anahtarlari keyFn ile degistirir (key uretir).
     *
     * F.27-G6b yeni yuzeyi. keyFn ($value, $index) alir — SIRALAMA INDEKSI,
     * eski anahtar degil (withKeys semantiginin zorunlu sonucu; reversed
     * kisayolu bu yuzden YON-BAGIMLIDIR ve devredilmez).
     *
     * @template TNewKey
     * @param callable(TValue, int): TNewKey $keyFn
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function withKeys(callable $keyFn): EnumerableInterface
    {
        // F.27-G6c-3b-2 govde gocu: sayim devri COUNT_INHERIT ->
        // WithKeysIterator::findCount() = inheritCount.
        return $this->newEnumerable(new WithKeysIterator($this->iterable, $keyFn));
    }

    /**
     * Her ogeyi hem yeni anahtar hem yeni deger ureterek esler (key+value
     * uretir). fn null dondururse oge ATLANIR (Laravel semantigi).
     *
     * F.27-G6b yeni yuzeyi. Sayim devralinamaz (null-atlama eleme yapar).
     *
     * @template TNewKey
     * @template TNew
     * @param callable(TValue, mixed): (array{0: TNewKey, 1: TNew}|null) $fn
     * @return EnumerableInterface<TNew>
     * @throws InvalidArgumentException fn dizi-degil veya 2-elemanli dizi
     *         degilse (null hariç)
     */
    #[\Override]
    public function mapWithKeys(callable $fn): EnumerableInterface
    {
        // F.27-G6c-3b-2 govde gocu: null-atlama eleme yapar → sayim notr
        // (MapWithKeysIterator::findCount() = null, parite). Tip-deristiren: TNew.
        return $this->newTypedEnumerable(new MapWithKeysIterator($this->iterable, $fn));
    }

    /**
     * Bu akisin degerlerini baska bir anahtar akisiyla esler (key uretir).
     *
     * F.27-G6b yeni yuzeyi. ESLEME: bu akisin DEGERI -> cikarinin degeri;
     * ikinci akisin DEGERI -> cikarinin ANAHTARI (ikinci akisin anahtarlari
     * okunmaz). EN KISA akis durdurur (array_combine'in esit-uzunluk
     * sartindan bilincli sapma). Iki-akisli motor kalibi (zip/G5b): anahtar
     * kaynagi her tuketimde taze factory'den gelir; sayim kisa yolu
     * min(uzunluklar).
     *
     * @param iterable<mixed> $keys Anahtar kaynagi (degerleri anahtar olur).
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function combine(iterable $keys): EnumerableInterface
    {
        $keysFactory = self::factoryOf($keys);
        return $this->deriveWithCount(
            static fn(Iterator $it): Iterator => self::iteratorize(
                new CombineIterator($it, $keysFactory())
            ),
            self::minCount([$this->_countFn, self::countFactoryOf($keys)])
        );
    }

    /**
     * @param bool $executeIterator
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function cache(bool $executeIterator = false): EnumerableInterface
    {
        // G6c-3a GECICI KATMANI: memoize edilen CachedIterator artik kaynaktan
        // taze aliniyor; $shared ornegi turler arasinda paylasilir (eski
        // davranis paritesi korunur).
        $src = $this;
        $shared = null;
        return new self(
            static function () use ($src, $executeIterator, &$shared): Iterator {
                // CachedIterator kendi rewind'unda memoize eder; ayni ornek
                // tuketimler arasinda paylasilir (eski davranis paritesi).
                return $shared ??= new CachedIterator($src->toIterator(), $executeIterator);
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

#region G6a-yardimci (Entry + extremum motorlari)

    /**
     * Ekstremum taramasinin TEK motoru.
     *
     * @param (callable(TValue, mixed): mixed)|null $selector
     * @param ComparerInterface|callable|null $comparer
     * @param bool $isMax
     * @return array{0: array-key, 1: mixed, 2: mixed}|null bos akista null
     */
    protected function scanExtremum(?callable $selector, ComparerInterface|callable|null $comparer, bool $isMax): ?array
    {
        $cmp = Comparer::normalize($comparer, Comparer::invariant());
        $it = $this->toIterator();
        $it->rewind();
        if (!$it->valid()) {
            return null;
        }
        $bestKey = $it->key();
        $bestElement = $it->current();
        $bestValue = $selector !== null ? $selector($bestElement, $bestKey) : $bestElement;
        $it->next();
        while ($it->valid()) {
            $key = $it->key();
            $element = $it->current();
            $current = $selector !== null ? $selector($element, $key) : $element;
            $order = $cmp($current, $bestValue);
            if (($isMax && $order > 0) || (!$isMax && $order < 0)) {
                $bestKey = $key; $bestElement = $element; $bestValue = $current;
            }
            $it->next();
        }
        return [$bestKey, $bestElement, $bestValue];
    }

    /**
     * Kosulu saglayan ILK entry; yoksa null.
     *
     * @param (callable(TValue, mixed): bool)|null $fn
     * @return array{0: array-key, 1: mixed}|null
     */
    protected function findFirstEntry(?callable $fn = null): ?array
    {
        foreach ($this as $k => $v) {
            if ($fn === null || $fn($v, $k)) {
                return [$k, $v];
            }
        }
        return null;
    }

    /**
     * Kosulu saglayan SON entry; yoksa null.
     *
     * @param (callable(TValue, mixed): bool)|null $fn
     * @return array{0: array-key, 1: mixed}|null
     */
    protected function findLastEntry(?callable $fn = null): ?array
    {
        $found = null;
        foreach ($this as $k => $v) {
            if ($fn === null || $fn($v, $k)) {
                $found = [$k, $v];
            }
        }
        return $found;
    }

    /**
     * true+entry=tam tek; true+null=yok; false=coklu eslesme.
     *
     * @param array{0: array-key, 1: mixed}|null $foundEntry
     * @param (callable(TValue, mixed): bool)|null $fn
     * @return bool
     */
    protected function trySingleEntry(&$foundEntry, ?callable $fn = null): bool
    {
        $foundEntry = null;
        foreach ($this as $k => $v) {
            if ($fn !== null && !$fn($v, $k)) {
                continue;
            }
            if ($foundEntry !== null) {
                $foundEntry = null;
                return false;
            }
            $foundEntry = [$k, $v];
        }
        return true;
    }

    /**
     * SIRA indeksindeki entry (0-tabanli).
     *
     * @param array{0: array-key, 1: mixed}|null $foundEntry
     * @param int $index
     * @return bool
     */
    protected function tryEntryAt(&$foundEntry, int $index): bool
    {
        $foundEntry = null;
        if ($index < 0) {
            return false;
        }
        $cnt = 0;
        if ($this->tryGetNonEnumeratedCount($cnt) && $index >= $cnt) {
            return false;
        }
        $cur = 0;
        foreach ($this as $k => $v) {
            if ($cur === $index) {
                $foundEntry = [$k, $v];
                return true;
            }
            $cur++;
        }
        return false;
    }

    /**
     * ANAHTARI verilen entry; yoksa null.
     *
     * @param mixed $key
     * @param EqualityComparerInterface|null $ec
     * @return array{0: array-key, 1: mixed}|null
     */
    protected function findEntryByKey(mixed $key, ?EqualityComparerInterface $ec): ?array
    {
        $ec = $ec ?? EqualityComparer::Default();
        $it = $this->toIterator();
        if ($it instanceof ArrayAccess && $it->offsetExists($key)) {
            return [$key, $it[$key]];
        }
        foreach ($this as $k => $v) {
            if ($ec->equalsObjects($k, $key)) {
                return [$k, $v];
            }
        }
        return null;
    }

    #endregion
}
