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
use Gek\Collections\Enumerables\EnumerableTraits\FilteringTrait;
use Gek\Collections\Enumerables\EnumerableTraits\ProjectionTrait;
use Gek\Collections\Enumerables\EnumerableTraits\SlicingTrait;
use Gek\Collections\Enumerables\EnumerableTraits\SideEffectTrait;
use Gek\Collections\Enumerables\EnumerableTraits\KeyingTrait;
use Gek\Collections\Enumerables\EnumerableTraits\SetTrait;
use Gek\Collections\Enumerables\EnumerableTraits\OrderingTrait;
use Gek\Collections\Enumerables\EnumerableTraits\GroupingTrait;
use Gek\Collections\Enumerables\EnumerableTraits\JoiningTrait;
use Gek\Collections\Enumerables\EnumerableTraits\AggregationTrait;
use Gek\Collections\Enumerables\EnumerableTraits\QuantifierTrait;
use Gek\Collections\Enumerables\EnumerableTraits\ElementTrait;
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

    #region traits

    /** @use FilteringTrait<TValue> */
    use FilteringTrait;
    /** @use ProjectionTrait<TValue> */
    use ProjectionTrait;
    /** @use SlicingTrait<TValue> */
    use SlicingTrait;
    /** @use SideEffectTrait<TValue> */
    use SideEffectTrait;
    /** @use KeyingTrait<TValue> */
    use KeyingTrait;
    /** @use SetTrait<TValue> */
    use SetTrait;
    /** @use OrderingTrait<TValue> */
    use OrderingTrait;
    /** @use GroupingTrait<TValue> */
    use GroupingTrait;
    /** @use JoiningTrait<TValue> */
    use JoiningTrait;
    /** @use AggregationTrait<TValue> */
    use AggregationTrait;
    /** @use QuantifierTrait<TValue> */
    use QuantifierTrait;
    /** @use ElementTrait<TValue> */
    use ElementTrait;

    #endregion traits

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

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, TValue>|\Closure():Iterator<array-key, TValue> $source
     *        Kaynak: Iterator, IteratorAggregate, dizi, generator veya
     *        (dahili) iterator fabrikasi. IteratorAggregate'de getIterator()
     *        SONUCU degil kendisi saklanir; her tuketimde yeniden cagrilir.
     *
     * FINAL: `newEnumerable()` / `newOrderedEnumerable()` / `thenBy()`
     * `new static(...)` ile ayni tek parametreli imzaya guvenir. Alt sinif
     * imzayi degistirirse bu kapidan uretim sessizce kirilir; final,
     * sozlesmeyi derleme zamaninda garanti eder (PHPStan `new.static`
     * uyarisinin karsiligi da budur).
     */
    final public function __construct(iterable|\Closure $source)
    {
        // Zincir duzlestirme: Enumerable'i sarmalamak yerine kaynagini devral.
        // F.27-G6c-3b-5: sayim artik alanda TASINMAZ; count() /
        // tryGetNonEnumeratedCount() uc-kapiyla $this->iterable uzerinden
        // cozer. Bu yuzden duzlestirme sayim kisayolunu da otomatik devralir
        // (ayni iterable -> ayni kapi; ESKI `_countFn` kopyalama adimi
        // gereksizlesti).
        if ($source instanceof self) {
            $this->iterable = $source->iterable;
            return;
        }
        if ($source instanceof \Closure) {
            // Factory deseni: Closure TEK KULLANIMLIK generator uretir.
            // GeneratorIterator her tuketimde factory'yi yeniden cagirdigi
            // icin akis yeniden-tuketilebilir kalir (madde 4.12).
            $this->iterable = new GeneratorIterator($source);
            return;
        }
        $this->iterable = $source;
    }

    #endregion ctor

    // F.27-G6c-3b-4 KOPRU YIKIMI: derive/deriveCount + COUNT_* sabitleri
    // SILINDI. Son kullanicilari aile 4 (group/join) govde gocuydu; artik
    // hicbir metot kopru ureteci kullanmiyor (canli tarama kaniti: etut §5).
    // Sayim devri haritasinin yerine motor findCount()/inheritCount()/
    // sourceCount (K-A/K-N) gecti. F.27-G6c-3b-5: `_countFn` alani ve
    // `countFactoryOf` fabrikasi SILINDI; sayim artik resolveCount() uc-
    // kapiyla (chain findCount / EnumerableInterface tryGet / is_countable)
    // kaynagin tipinden aninda cozulur. F.27-G6c-3b-6 KOPRU YIKIMI:
    // factoryOf/iteratorize adacigi da SILINDI — wrap() nesne dali kendi
    // closure'unu dogrudan kuruyor; kopru ureteci KALMADI.


    #region statics

    /**
     * F.27-G6c-3b HEDEF MODEL (DECISIONS 2.29 G6c-3 KARARLARI, etut bulgusu 3):
     * 6 dalli tip agaci artik iterator FABRIKASI degil, dogrudan `$iterable`
     * KAYNAGINI uretir. ESKI `factoryOf` sarmalayicisi her kaynagi (dizi dahil)
     * bir Closure/GeneratorIterator'a cevirdigi icin `$this->iterable`'daki
     * TIP BILGISINI siliyordu. Kayip iki sey:
     *   - sayim kisayolu: dizi -> GeneratorIterator (Countable degil, findCount
     *     null) → sayim kanali NULL;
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
     * Sayim kanalinin TEK noktasi (F.27-G6c-3b-5, DECISIONS 2.29 G6c-3b-5).
     *
     * ESKI `_countFn` alani + `countFactoryOf` fabrikasi KALKTI; sayim artik
     * kaynagin TIPINDEN aninda cozulur (uc-kapi, ILK-ESESEN-KAZANIR):
     *   1. EnumerableChainInterface (zincir dugumu) -> findCount().
     *   2. EnumerableInterface (kullanicinin/kutuphanenin akis sinifi;
     *      Enumerable/OrderedEnumerable ctor zincir duzlestirmesiyle buraya
     *      DUSMEZ, kullanici kendi sinifini yazarsa yanlis kisayol tetiklenmez)
     *      -> tryGetNonEnumeratedCount().
     *   3. is_countable (dizi / Countable koleksiyon) -> CANLI count().
     *
     * DUR KURALI (K-A/K-O paritesi): bir kapi eslesip sayim URETEMEZSE
     * (findCount null / tryGet false) sonraki kapuya DUSULMEZ; null doner ve
     * tuketici tam gezintiye iner. "Motor sayimi bilmiyor" iken is_countable'a
     * dusecek hayali bir kisayol icat edilmez.
     *
     * CANLILIK: kapilar sayimi KAYDETMEZ, her sorguda yeniden okur; mutable
     * koleksiyon/Countable kaynakta sayim guncel kalir (F.22 E-1/E-2 kilidi).
     *
     * @return int|null sayim ya da notr (null -> tuketici tam gezer)
     */
    protected function resolveCount(): ?int
    {
        $src = $this->iterable;
        if ($src instanceof EnumerableChainInterface) {
            return $src->findCount();
        }
        if ($src instanceof EnumerableInterface) {
            $c = 0;
            return $src->tryGetNonEnumeratedCount($c) ? $c : null;
        }
        if (is_countable($src)) {
            return count($src);
        }
        return null;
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
     * SAYIM KISAYOLU (F.27-G6c-3b-5): kopya bu kapiyi `new OrderedEnumerable
     * ($iterable)` ile acar (sayim fabrikasi tasimaz); artik ana repo da
     * ayni — yaliniz kaynak verilir. Sayim O(1) kanali KAYBOLMAZ cunku
     * alanda tasinmiyor: OrderedIterator bir EnumerableChainInterface dugumu
     * ve resolveCount() kapi 1'den findCount() -> inheritCount() ile child
     * sayimini canli okur (siralama eleman sayisini degistirmez).
     *
     * @param iterable<array-key, TValue>|\Closure $source
     *
     * @return OrderedEnumerableInterface<TValue>
     */
    protected function newOrderedEnumerable(iterable|\Closure $source): OrderedEnumerableInterface
    {
        return new OrderedEnumerable($source);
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
     *  boş bir IEnumerable döndürür.
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public static function Empty(): EnumerableInterface
    {
        return new self(new EmptyIterator());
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
     * Akisi yeniden-tuketilebilir sekilde onbellekler.
     *
     * Ilk tuketim kaynagi bir kez gezip tamponu doldurur; sonraki tuketimler
     * tamponu okur (kaynak yeniden gezilmez). Boylece generator gibi
     * tek-tuketim kaynaklari defalarca okunabilir hale gelir.
     *
     * F.27-G6c-3b-6 HEDEF MODEL (kopya paritesi + kullanici karari 16.11):
     * closure + `$shared` memoize numarasi KALKTI; CachedIterator bir zincir
     * dugumudur ve paylasilan ornek `$iterable` alaninin kendisidir. Sayim
     * kisa yolu: cache doluysa count() tam sayi dondurur (findCount),
     * dolmadan notr — sonuc yine dogru, sadece yavas.
     *
     * BILINCLI SEMANTIK DEGISIMI (bilincli, kullanici karari): $executeIterator
     * = true CAGRI ANINDA tamponlar (ESKI: ilk gezinimde). Lazy/realtime iki
     * davranis da kullanim geregi; kilitleri CacheContractTest'te.
     *
     * @param bool $executeIterator true ise hemen degerlendirip onbellekler.
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function cache(bool $executeIterator = false): EnumerableInterface
    {
        // newEnumerable (new self DEGIL): OrderedEnumerable uzerinden gecen
        // cache, K1 tip-dusurme paritesiyle duz Enumerable dondurur
        // (OrderedEnumerableContractTest cache kilidi).
        return $this->newEnumerable(new CachedIterator($this->iterable, $executeIterator));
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


    #endregion
}

