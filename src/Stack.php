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
 * SIRA SEMANTIGI (madde 4.2 ilkesi): bu sinifin TEK disa aktarim sirasi
 * LIFO'dur (tepe once). `foreach`, `asEnumerable()`, `toArray()` ve
 * `jsonSerialize()` dordunun hepsi ayni sirayi uretir — pop sirasi.
 * Depolama sirasi (push sirasi) disa sizmaz; ctor ile push zinciri ise
 * birebir esdegerdir (NET paritesi, madde 9.13).
 *
 * @template TValue
 *
 * @implements CollectionInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class Stack implements CollectionInterface, IteratorAggregate, JsonSerializable
{
    /**
     * Format surumu etiketi (madde 3.6). Payload semasi daha once kirildi,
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
     * SIRA = `pop()` SIRASI (TEPE ONCE). `foreach` / `asEnumerable` ile
     * BIREBIR ayni siradir.
     *
     * ILKE (madde 4.2, 18.10.2026 kullanici karari): bir koleksiyonda
     * `toArray()` ile `foreach` HICBIR ZAMAN farkli sira uretmez. Stack'te
     * erisim sirasi LIFO oldugu ici cikis kapisi da LIFO'dur.
     * .NET paritesi: `Stack<T>.ToArray()` kaynak yorumu — "Copies the Stack to
     * an array, in the same order Pop would return the items".
     *
     * ESKI DAVRANIS (<= F.19-2): depolama/push sirasi (dip once) — iterator ile
     * celisiyordu; 1.0.0 oncesi BC serbestisiyle degistirildi.
     *
     * KALDIRILAN PARAMETRE: eski `bool $preserveKeys` — tek anlami "depolama
     * sirasini anahtarlariyla koru"ydu; bu ilke ile tasiyici degisken olarak
     * Oldu. Stack'in disa suren indeks kavrami yoktur (ListInterface degil).
     *
     * @return list<TValue> tepe-önce (pop sirasi); bos yiginda []
     */
    #[\Override]
    public function toArray(): array
    {
        return array_reverse($this->_array);
    }

    #endregion methods

    #region CollectionInterface

    /**
     * Belirtilen dizideki kaç öğenin bir koşulu karşıladığını gösteren bir sayı döndürür.
     *
     * @return int Testi geçen öğe sayısı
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
     * tepesinden/basindan aramaya baslayacagina guvenilmez (F.18 Q-1 karari).
     * Sira duyarli sorgu: `asEnumerable()` zinciri (iterator LIFO siralar).
     *
     * KARSILASTIRMA (madde 2.10/2.11): Stack'in YAPISAL karsilastiricisi
     * YOKTUR — varsayilan olarak `EqualityComparer::Default()` kullanilir
     * (`EquatableInterface` uyelerine saygilidir). Ozel esitlik OPERASYONEL
     * bir ihtiyactir ve per-call verilir; callable YASAK, arayuzun kendisi
     * zorunludur (madde 2.11: esitlik iki ayaktir — equals + hash).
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
        // Madde 2.3 (Enumerable STATELESS): zincir karsilastirici TASIMAZ.
        // Ozel esitlik/siralama gereken operasyon bunu per-call parametre ile alir.
        //
        // F.21-10b (madde 4.12): sarma DOGRUDAN koleksiyondur — `getIterator()`
        // SONUCUNU sarmak uretecin tek kullanimlik olmasi yuzunden ikinci
        // tuketimi kirardi (M6 kusuru). Sayim O(1) kanali koleksiyonun kendi
        // Countable kapisindan gecer (tryGetNonEnumeratedCount kilidi testli).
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
        // F.21-10a (D2): spread kalibi string anahtarli girdide
        // `array_push() does not accept unknown named parameters` ile
        // cokuyordu (probe P12); kuyruk eklemesi degerleri anahtarsiz alir
        // (ArrayList B-1 kalibi, ArrayList/Queue davranis hizasi).
        // Traversable girdide snapshot KORUNUR: kendi-ureten girdi sonsuz
        // dongu uretemez (ArrayList B-1 test kilidi semantigi).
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
     * YON KURALI (F.21-10a, D4 — Queue madde 1.8 hizasi): yiginin KENDI
     * ERISIM SIRASI yonunde (TEPE → dip) ILK esleseni cikarir; kalanlarin
     * sirasi korunur. O(n).
     *
     * @param TValue $item
     * @return bool cikarilabildi ise true
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        // Madde 2.10: yapisal comparer yok — default esitlik. Ozel esitlik ile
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
     * F.21-10b (madde 4.12): uretici govde KOLEKSIYONDA — her tuketim taze
     * uretici alir (ayni ureticinin ikinci turu "already closed generator"
     * verir; tekrar gereken yerde taze `getIterator()`/`asEnumerable()`).
     * `StackIterator` sinifi ve `createIterator()` SILINDI.
     *
     * CANLI OKUMA TUZAGI (I-2, probe P15): govde `$this->_array`'i dogrudan
     * okursa tur ici `clear()`/`pop()` "Undefined array key" + NULL sizintisi
     * uretiyordu. Cozum: takma ad URETIM aninda alinir (COW) — mutasyon
     * yoksa sifir kopya, mutasyon aninda tek ayrisma. Sozlesme (madde 4.10):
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
     * Madde 3.6: format versiyon etiketi (`v`) ZORUNLU.
     *
     * Madde 3.1 (F.21-10a): PHP `Serializable` arayuzu ve `serialize()`/
     * `unserialize()` metotlari KALDIRILDI (8.1'den beri deprecated;
     * filtresiz `unserialize()` tasiyiciligi gadget yuzeyiydi — probe P13b:
     * payloada gomulu nesnenin `__wakeup`'u tetikleniyordu). Tek giris/
     * cikis kapisi `__serialize`/`__unserialize`.
     *
     * Stack'te yapisal karsilastirici YOKTUR (madde 2.10) — payload sade:
     * surum etiketi + depolama listesi (dip-once IC temsil; `toArray`/
     * foreach'in tepe-once sirasi DEĞIL — kurulum dogrudan ayni semayla
     * okur, round-trip sirasi birebir korunur).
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
     * Madde 3.8: payload dogrulamasi ZORUNLU. Onceki hali ham yapiya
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
