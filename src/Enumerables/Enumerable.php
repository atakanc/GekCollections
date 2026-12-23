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
    /** @use ConversionTrait<TValue> */
    use ConversionTrait;
    /** @use CompositionTrait<TValue> */
    use CompositionTrait;
    /** @use GenerationTrait<TValue> */
    use GenerationTrait;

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

