<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * LIFO yigin (dizi tabanli).
 *
 * SIRA SEMANTIGI (ilkesi): bu sinifin TEK disa aktarim sirasi
 * LIFO'dur (tepe once). `foreach`, `asEnumerable()`, `toArray()` ve
 * `jsonSerialize()` dordunun hepsi ayni sirayi uretir — pop sirasi.
 * Depolama sirasi (push sirasi) disa sizmaz; ctor ile push zinciri ise
 * birebir esdegerdir (NET paritesi).
 *
 * @template TValue
 *
 * @implements CollectionInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class Stack implements CollectionInterface, IteratorAggregate, JsonSerializable
{
    /**
     * Format surumu etiketi. Payload semasi daha once kirildi,
     * yine kirilacak; versiyonsuz eski veri sessiz bozuk okunurdu.
     */
    private const SERIALIZATION_VERSION = 1;

    #region fields
    /** @var list<TValue> */
    protected array $_array;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null $collection
     */
    public function __construct(?iterable $collection = null)
    {
        $this->_array = $collection === null
            ? []
            : (is_array($collection) ? array_values($collection) : iterator_to_array($collection, false));
    }

    #endregion ctor

    #region methods

    /**
     * @return TValue
     * @throws InvalidOperationException the stack is empty
     */
    public function peek(): mixed
    {
        if (empty($this->_array)) {
            throw new InvalidOperationException('Cannot peek at an empty stack.');
        }
        $size = count($this->_array) - 1;
        return $this->_array[$size];
    }

    /**
     * @param TValue|null $result
     * @return bool
     */
    public function tryPeek(&$result): bool
    {
        if (empty($this->_array)) {
            $result = null;
            return false;
        }
        $size = count($this->_array) - 1;
        $result = $this->_array[$size];
        return true;
    }

    /**
     * @return TValue
     * @throws InvalidOperationException the stack is empty
     */
    public function pop(): mixed
    {
        if (empty($this->_array)) {
            throw new InvalidOperationException('Cannot pop from an empty stack.');
        }
        return array_pop($this->_array);
    }

    /**
     * @param TValue|null $result
     * @return bool
     */
    public function tryPop(&$result): bool
    {
        if (empty($this->_array)) {
            $result = null;
            return false;
        }
        $result = array_pop($this->_array);
        return true;
    }

    /**
     * @param TValue $item
     * @return void
     */
    public function push(mixed $item): void
    {
        $this->_array[] = $item;
    }

    /**
     * Koleksiyonu PHP native array'e cevirir.
     *
     * ORDER = the `pop()` order (TOP FIRST). Identical order to `foreach` /
     * `asEnumerable`.
     *
     * PRINCIPLE: in a collection, `toArray()` and `foreach` NEVER produce
     * different orders. In Stack the access order is LIFO, so the internal
     * exit gate is LIFO too. .NET parity: the `Stack<T>.ToArray()` source
     * comment — "Copies the Stack to an array, in the same order Pop would
     * return the items".
     *
     * OLD BEHAVIOUR: storage/push order (bottom first) — it clashed with
     * the iterator; changed under the pre-1.0.0 BC freedom.
     *
     * REMOVED PARAMETER: the old `bool $preserveKeys` — its only meaning
     * was "keep storage order with keys"; it became a carrier variable with
     * this principle. Stack has no externally exposed index concept (it is
     * not a ListInterface).
     *
     * @return list<TValue> top-first (pop order); [] on an empty stack
     */
    #[\Override]
    public function toArray(): array
    {
        return array_reverse($this->_array);
    }

    #endregion methods

    #region CollectionInterface

    /**
     * Counts the number of elements in the sequence that satisfy a condition.
     *
     * @return int The number of elements that pass the test
     */
    #[\Override]
    public function count(): int
    {
        return count($this->_array);
    }

    /**
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        $this->_array = [];
    }

    /**
     * LIFO/FIFO SIRASI GARANTi EDILMEZ: `contains` icerik sorgusudur, yiginin
     * tepesinden/basindan aramaya baslayacagina guvenilmez.
     * Sira duyarli sorgu: `asEnumerable()` zinciri (iterator LIFO siralar).
     *
     * KARSILASTIRMA: Stack'in YAPISAL karsilastiricisi
     * YOKTUR — varsayilan olarak `EqualityComparer::Default()` kullanilir
     * (`EquatableInterface` uyelerine saygilidir). Ozel esitlik OPERASYONEL
     * bir ihtiyactir ve per-call verilir; callable YASAK, arayuzun kendisi
     * zorunludur (esitlik iki ayaktir — equals + hash).
     *
     * @param TValue                     $item
     * @param EqualityComparerInterface|null $equalityComparer per-call; null ise default
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item, ?EqualityComparerInterface $equalityComparer = null): bool
    {
        $equalityComparer ??= EqualityComparer::Default();
        foreach ($this->_array as $value) {
            if ($equalityComparer->equalsObjects($item, $value)) {
                return true;
            }
        }
        return false;
    }


    /**
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        /*
         * Zincir karsilastirici TASIMAZ.
         * Ozel esitlik/siralama gereken operasyon bunu per-call parametre ile alir.
         *
         * sarma DOGRUDAN koleksiyondur — `getIterator()`
         * SONUCUNU sarmak uretecin tek kullanimlik olmasi yuzunden ikinci
         * tuketimi kirardi (M6 kusuru). Sayim O(1) kanali koleksiyonun kendi
         * Countable kapisindan gecer (tryGetNonEnumeratedCount kilidi testli).
         */
        return new Enumerable($this);
    }

    /**
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function add(mixed $item): void
    {
        $this->push($item);
    }

    /**
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        /*
         * spread kalibi string anahtarli girdide
         * `array_push() does not accept unknown named parameters` ile
         * cokuyordu (probe P12); kuyruk eklemesi degerleri anahtarsiz alir
         * (ArrayList B-1 kalibi, ArrayList/Queue davranis hizasi).
         * Traversable girdide snapshot KORUNUR: kendi-ureten girdi sonsuz
         * dongu uretemez (ArrayList B-1 test kilidi semantigi).
         */
        if (is_array($items)) {
            foreach ($items as $item) {
                $this->_array[] = $item;
            }

            return;
        }

        foreach (iterator_to_array($items, false) as $item) {
            $this->_array[] = $item;
        }
    }

    /**
     * YON KURALI (D4 — Queue Queue/Stack hizalamasi hizasi): yiginin KENDI
     * ERISIM SIRASI yonunde (TEPE → dip) ILK esleseni cikarir; kalanlarin
     * sirasi korunur. O(n).
     *
     * @param TValue $item
     * @return bool cikarilabildi ise true
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        // Yapisal comparer yok — default esitlik. Ozel esitlik ile
        // silme ihtiyaci icin asEnumerable zinciri kullanilir.
        $eq = EqualityComparer::Default();
        $arr = $this->_array;
        for ($i = count($arr) - 1; $i >= 0; $i--) {
            if ($eq->equalsObjects($item, $arr[$i])) {
                unset($arr[$i]);
                $this->_array = array_values($arr);
                return true;
            }
        }
        return false;
    }

    #endregion CollectionInterface

    #region IteratorAggregate

    /**
     * Yigini LIFO sirasiyla (TEPE → dip) dolasir; yigini TUKETMEZ.
     *
     * uretici govde KOLEKSIYONDA — her tuketim taze
     * uretici alir (ayni ureticinin ikinci turu "already closed generator"
     * verir; tekrar gereken yerde taze `getIterator()`/`asEnumerable()`).
     * `StackIterator` sinifi ve `createIterator()` SILINDI.
     *
     * CANLI OKUMA TUZAGI (I-2, probe P15): govde `$this->_array`'i dogrudan
     * okursa tur ici `clear()`/`pop()` "Undefined array key" + NULL sizintisi
     * uretiyordu. Cozum: takma ad URETIM aninda alinir (COW) — mutasyon
     * yoksa sifir kopya, mutasyon aninda tek ayrisma. Sozlesme:
     * tur ici mutasyon bu tura YANSIMAZ, exception YOK.
     *
     * ANAHTAR SEMANTIGI (I-3): anahtar ureticinin kendi 0..n-1 sayacidir;
     * depolama indeksi DISA SIZMAZ (OrderedSet K-4 emsali). Boylece foreach
     * anahtarlari `array_keys(toArray())` ile birebir ayni olur.
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $arr = $this->_array;
        $k   = 0;
        for ($i = count($arr) - 1; $i >= 0; $i--) {
            yield $k++ => $arr[$i];
        }
    }

    #endregion IteratorAggregate

    #region Serialization

    /**
     * Returns array containing all the necessary state of the object.
     *
     * Format versiyon etiketi (`v`) ZORUNLU.
     *
     * PHP `Serializable` arayuzu ve `serialize()`/
     * The `unserialize()` methods were REMOVED (deprecated since 8.1;
     * unfiltered `unserialize()` as a carrier was a gadget surface — probe
     * P13b: the payload-embedded object's `__wakeup` was triggered). The
     * single entry/exit gate is `__serialize`/`__unserialize`.
     *
     * Stack has NO structural comparer — the payload is plain:
     * version tag + storage list (bottom-first internal representation;
     * NOT the top-first order of `toArray`/foreach — construction reads the
     * same schema directly, the round-trip order is preserved exactly).
     *
     * @return array{v: int, d: list<TValue>}
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __serialize(): array
    {
        return [
            'v' => self::SERIALIZATION_VERSION,
            'd' => $this->_array,
        ];
    }

    /**
     * Restores the object state from the given data array.
     *
     * Payload dogrulamasi ZORUNLU. Onceki hali ham yapiya
     * guveniyordu: `d` yoksa/scalarsa ham `TypeError` sizintisi; anahtarli
     * veya seyrek dizi payloadi KABUL edilip count dogru ama peek/pop/
     * foreach KIRIK koleksiyon uretiyordu (probe P2/P17 — sessiz yapisal
     * bozukluk).
     *
     * BILINCLI KIRILMA: `v` etiketi olmayan eski payload'lar okunmaz —
     * sessiz bozuk okuma yerine InvalidArgumentException.
     *
     * @param array<string, mixed> $data
     * @return void
     * @throws InvalidArgumentException $data beklenen semaya uymuyorsa veya
     *         format surumu taninmiyorsa
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __unserialize(array $data): void
    {
        if (!isset($data['v'], $data['d']) || !is_array($data['d'])) {
            throw new InvalidArgumentException(
                'Invalid serialized Stack payload: expected ["v" => int, "d" => array].'
            );
        }
        if ($data['v'] !== self::SERIALIZATION_VERSION) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unsupported serialized Stack format version: %s (expected %d).',
                    var_export($data['v'], true),
                    self::SERIALIZATION_VERSION
                )
            );
        }
        // Payload dis girdi: anahtarlar yeniden surekliye cekilir — liste
        // degismezini (0..n-1) dis payload bozamaz; peek/pop/foreach ayni
        // yapiyi okur (probe D/E vakalari yapisal kapanir).
        $this->_array = array_values($data['d']);
    }

    #endregion Serialization

    #region JsonSerializable

    /**
     * JSON ciktisi = `toArray()` ile ayni sira: pop sirasi (TEPE ONCE).
     *
     * `toArray()` ile `jsonSerialize()` arasinda sira farki yaratmak, ayni
     * koleksiyonun iki disa aktarim kapisi arasinda celiski demek olurdu;
     * ikisi de erisim sirasini (LIFO) izler.
     *
     * @return list<TValue>
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    #endregion JsonSerializable

}
