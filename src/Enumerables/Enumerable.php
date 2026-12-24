<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables;

use ArrayIterator;
use Exception;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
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
use Gek\Collections\Enumerables\EnumerableTraits\ConversionTrait;
use Gek\Collections\Enumerables\EnumerableTraits\CompositionTrait;
use Gek\Collections\Enumerables\EnumerableTraits\GenerationTrait;
use Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface;
use Gek\Collections\Enumerables\Iterators\OrderedIterator;
use Gek\Collections\Enumerables\Iterators\TakeLastIterator;
use Gek\Collections\Exceptions\GekCollectionsException;
use Gek\Collections\Exceptions\NotSupportedException;
use Gek\Collections\Iterators\StreamIterator;
use Gek\Collections\Iterators\StringIterator;
use Gek\Collections\Enumerables\Iterators\GeneratorIterator;
use Iterator;
use IteratorAggregate;
use IteratorIterator;
use JsonSerializable;
use Traversable;

/**
 * Concrete implementation of the LINQ query engine. Lazy; wraps the source.
 *
 * @template TValue The type of the elements flowing through the stream.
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
    /** @use ConversionTrait<TValue> */
    use ConversionTrait;
    /** @use CompositionTrait<TValue> */
    use CompositionTrait;
    /** @use GenerationTrait<TValue> */
    use GenerationTrait;

    #endregion traits

    #region fields

    /**
     * The SOURCE of the stream (kernel model). Every consumption goes
     * through `toIterator()`, which produces a fresh Iterator each time, so
     * the rewindable chain holds structurally.
     *
     * For IteratorAggregate sources the aggregate ITSELF is stored, not the
     * RESULT of getIterator(); even when a collection's producer body returns
     * a generator, every consumption produces a fresh one (the
     * count()+toArray() pattern stays sound).
     *
     * @var iterable<array-key, TValue>
     */
    protected iterable $iterable;

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, TValue>|\Closure():Iterator<array-key, TValue> $source
     *        Source: Iterator, IteratorAggregate, array, generator or an
     *        (inner) iterator factory. For IteratorAggregate the aggregate
     *        ITSELF is stored, not the RESULT of getIterator(); it is
     *        re-invoked on every consumption.
     */
    /*
     * Gelistirici anlatti — ctor FINAL notu (Türkçe).
     *
     * FINAL: `newEnumerable()` / `newOrderedEnumerable()` / `thenBy()`
     * `new static(...)` ile ayni tek parametreli imzaya guvenir. Alt sinif
     * imzayi degistirirse bu kapidan uretim sessizce kirilir; final,
     * sozlesmeyi derleme zamaninda garanti eder (PHPStan `new.static`
     * uyarisinin karsiligi da budur).
     */
    final public function __construct(iterable|\Closure $source)
    {
        /*
         * Zincir duzlestirme: Enumerable'i sarmalamak yerine kaynagini devral.
         * sayim artik alanda TASINMAZ; count() /
         * tryGetNonEnumeratedCount() uc-kapiyla $this->iterable uzerinden
         * cozer. Bu yuzden duzlestirme sayim kisayolunu da otomatik devralir
         * (ayni iterable -> ayni kapi; ESKI `_countFn` kopyalama adimi
         * gereksizlesti).
         */
        if ($source instanceof self) {
            $this->iterable = $source->iterable;
            return;
        }
        if ($source instanceof \Closure) {
            // Factory deseni: Closure TEK KULLANIMLIK generator uretir.
            // GeneratorIterator her tuketimde factory'yi yeniden cagirdigi
            // icin akis yeniden-tuketilebilir kalir.
            $this->iterable = new GeneratorIterator($source);
            return;
        }
        $this->iterable = $source;
    }

    #endregion ctor

    /*
     * KOPRU YIKIMI: derive/deriveCount + COUNT_* sabitleri
     * SILINDI. Son kullanicilari aile 4 (group/join) govde gocuydu; artik
     * hicbir metot kopru ureteci kullanmiyor (canli tarama kaniti: etut §5).
     * Sayim devri haritasinin yerine motor findCount()/inheritCount()/
     * sourceCount (K-A/K-N) gecti. `_countFn` alani ve
     * `countFactoryOf` fabrikasi SILINDI; sayim artik resolveCount() uc-
     * kapiyla (chain findCount / EnumerableInterface tryGet / is_countable)
     * kaynagin tipinden aninda cozulur. KOPRU YIKIMI:
     * factoryOf/iteratorize adacigi da SILINDI — wrap() nesne dali kendi
     * closure'unu dogrudan kuruyor; kopru ureteci KALMADI.
     */


    #region statics

    /**
     * Wraps a value into an Enumerable.
     *
     * The type tree produces the `$iterable` SOURCE directly, not an iterator
     * factory. Arrays stay arrays and collections stay collections, so the
     * O(1) counting channel and the type-aware engine fast paths remain
     * visible.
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
            // Closure, ctor'da GeneratorIterator'a sarilir.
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
     * Converts the source to an Iterator (array / IteratorAggregate / Iterator).
     *
     * Branch order preserved: the IteratorAggregate branch is first. An object
     * may implement both Iterator and IteratorAggregate; the branch order
     * determines the behaviour for such a source, so the existing order is
     * unchanged.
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
     * The SINGLE point of the counting channel. The count is resolved from
     * the source TYPE, three gates, first match wins:
     *   1. EnumerableChainInterface (chain node) -> findCount().
     *   2. EnumerableInterface (the library's/user's stream class;
     *      Enumerable/OrderedEnumerable ctor chain-flattening does NOT fall
     *      into this gate, so a user's own class cannot trigger a wrong
     *      shortcut) -> tryGetNonEnumeratedCount().
     *   3. is_countable (array / Countable collection) -> LIVE count().
     *
     * STALL RULE: if a gate matches but CANNOT produce a count (findCount
     * null / tryGet false), it does NOT fall through to the next gate; it
     * returns null and the consumer performs a full traversal. No imaginary
     * shortcut is invented when "the engine does not know the count".
     *
     * LIVENESS: the gates do not CACHE the count; it is re-read on every
     * query, so the count stays current for mutable collections/Countable
     * sources.
     *
     * @return int|null the count, or neutral (null -> the consumer traverses fully)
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
     * Produces a new stream instance (the common factory of operators).
     *
     * Late static binding: subclasses keep their own type; in
     * OrderedEnumerable an override drops the type for every operator that
     * passes through (.NET IOrderedEnumerable parity).
     *
     * Return type is `EnumerableInterface`, NOT `static`: a `static`
     * declaration made it impossible for a subclass to say "this operator
     * does NOT continue my type". The default behaviour is still `new static`.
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
        /*
         * `new self` (new static DEGIL): self = metodun tanimlandigi sinif
         * (Enumerable), calisma sinifindan bagimsiz. ESKI `derive` da `new self`
         * kullaniyordu — boylece OrderedEnumerable uzerinden gecen tip-deristiren
         * operator (select/selectMany/entries/mapWithKeys) de `thenBy` yetkisini
         * dusurur (K1, tek nokta; OrderedEnumerable override gerekmez).
         */
        return new self($source);
    }

    /**
     * Siralama zincirini `OrderedEnumerable` olarak surduren uretec
     * (`order*` ailesinin ortak kapisi).
     *
     * SAYIM KISAYOLU: kopya bu kapiyi `new OrderedEnumerable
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
     * generator uretir (yeniden-tuketilebilirlik).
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


    #endregion EnumerableInterface

    #region Serialization

    /**
     * An Enumerable is not serializable.
     *
     * A stream is a computation recipe, not data (same rationale as .NET
     * IEnumerable). Fail-fast: relying on PHP's own "Serialization of
     * 'Closure' is not allowed" error does not tell the user what to do.
     *
     * @throws NotSupportedException Always; materialize it with toArray().
     */
    public function __serialize(): array
    {
        throw new NotSupportedException(
            'An Enumerable is a computation recipe, not data, and cannot be serialized; '
            . 'materialize it with toArray() (or toList()/toDictionary()) first.'
        );
    }

    /**
     * An Enumerable cannot be JSON-encoded.
     *
     * JsonSerializable is implemented, but the sole purpose here is to
     * prevent a silent `{}`: the mandatory interface set's "skipping
     * JsonSerializable makes json_encode emit a silent {}" rationale does
     * not apply to Enumerable — a stream is not data, so it must throw.
     *
     * @throws NotSupportedException Always; materialize it with toArray().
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

