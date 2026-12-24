<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\QueueInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * A FIFO queue — the library's OFFICIAL queue class (own storage).
 *
 * `extends SplQueue` inheritance was DROPPED; storage is now our own
 * `protected`/`private` array + head index ("an SPL class is not inherited
 * from; it may be used as private storage"). Four inherited violations
 * closed at once:
 *  - it implemented `Iterator` (a violation) -> `IteratorAggregate`
 *  - it had NO `JsonSerializable` (a violation) -> implemented
 *  - `ArrayAccess` came from inheritance; index access on a queue is
 *    semantically meaningless -> NOT on the surface
 *  - it did not implement `CollectionInterface` -> now
 *    `QueueInterface extends CollectionInterface`
 *
 * ENGINE (the dequeue O(1) requirement):
 *  - `enqueue` -> `items[] = item` (tail).
 *  - `dequeue` -> read `items[head]`, null the slot, `head++`.
 *  - Compaction is LAZY: head shifts the front with `array_slice` when the
 *    head is at least half of the filled part (or when the queue is fully
 *    consumed). Every compaction follows at least `head` dequeues, so it is
 *    AMORTIZED O(1).
 *  - The OLD array-based queue did an O(n) memmove per dequeue with
 *    `array_shift` (100k: ~3.5-4.1 s) — this pattern does not produce that
 *    trap by construction; verified in a benchmark against native `SplQueue`.
 *
 * ITERATION ORDER: FIFO (head -> tail). `toArray()` and the iterator do
 * NOT consume the queue. The iterator takes COW aliases at creation time:
 * in-loop mutation does not affect the running iteration, no exception
 * (the previous body read LIVE and leaked null).
 *
 * EMPTY-QUEUE CONTRACT: `dequeue` and `peek` throw
 * `InvalidOperationException` on an empty queue (.NET parity + Stack
 * alignment); the silent path is `tryDequeue`/`tryPeek`.
 *
 * LSP NOTE (history): `QueueInterface` used to be deliberately NARROW
 * because `SplDoublyLinkedList::add(int, mixed)` clashed with
 * `CollectionInterface::add(mixed)` (error log 35). With composition that
 * wall fell by itself; the interface now derives from
 * `CollectionInterface`.
 *
 * @template TValue Kuyrugun tasidigi ogelerin turu.
 *
 * @implements QueueInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class Queue implements QueueInterface, IteratorAggregate, JsonSerializable
{

    #region fields

    /**
     * Format version tag. The payload schema was broken before and will be
     * broken again; without a version tag, stale data used to be read
     * silently as corrupted.
     */
    private const SERIALIZATION_VERSION = 1;

    /**
     * Physical storage. Valid range: [head, count(items)).
     * Slots before the head have been consumed (may be null).
     *
     * @var list<TValue|null>
     */
    protected array $items = [];

    /** Physical index of the first unconsumed (head) element. */
    protected int $head = 0;

    /**
     * Partial compaction threshold: no slice for heads below this
     * (in small queues the slice's fixed cost exceeds the gain).
     */
    private const COMPACTION_MIN_HEAD = 64;

    #endregion fields

    #region ctor

    /**
     * Initializes from an iterable source (FIFO order is preserved; a copy
     * of the source is taken, no reference to the source is carried).
     *
     * [structural/operational comparison distinction] The ctor does NOT
     * take a comparer: Queue's equality semantics are not structural;
     * `contains` uses the default equality, and places needing custom
     * comparison use the `asEnumerable()` chain.
     *
     * (D5): `null` is ACCEPTED — aligned with `new Stack(null)`
     * (used to be a TypeError; exact counterpart of `new Queue()`).
     *
     * @param iterable<TValue>|null $items
     */
    public function __construct(?iterable $items = null)
    {
        foreach ($items ?? [] as $item) {
            $this->items[] = $item;
        }
    }

    #endregion ctor

    #region QueueInterface (FIFO)

    /**
     * Kuyrugun sonuna oge ekler. O(1) amortize.
     *
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function enqueue(mixed $item): void
    {
        $this->items[] = $item;
    }

    /**
     * Ondeki (ilk eklenen) ogeyi kuyruktan cikarir ve dondurur. O(1) amortize.
     *
     * @return TValue
     * @throws InvalidOperationException kuyruk bos (.NET `Queue<T>.Dequeue()`
     *         paritesi — bos kuyruk durum hatasidir, sessiz null DEGIL)
     */
    #[\Override]
    public function dequeue(): mixed
    {
        // bos kontrolu + cikarma + sikistirma tek kaynakta
        // (`tryDequeue`) — iki kopya arasinda senkron kaymasi riski kalkti.
        if (!$this->tryDequeue($value)) {
            throw new InvalidOperationException('Cannot dequeue from an empty queue.');
        }

        return $value;
    }

    /**
     * Ondeki (ilk eklenen) ogeyi cikarmadan dondurur. O(1).
     *
     * (D4, kullanici karari): bos kuyrukta `null` DEGIL
     * `InvalidOperationException` atar — .NET `Queue<T>.Peek()` paritesi ve
     * `Stack::peek()` hizasi (kutuphanede "bos koleksiyondan okuma" tek
     * sozlesmedir). Sessiz akis isteyen `tryPeek()` kapisini kullanir.
     * ESKI DAVRANIS: bos kuyrukta `null` (ki SPL
     * guard mirasi); 1.0.0 oncesi BC serbestisiyle degistirildi.
     *
     * @return TValue
     * @throws InvalidOperationException kuyruk bos
     */
    #[\Override]
    public function peek(): mixed
    {
        if ($this->head >= count($this->items)) {
            throw new InvalidOperationException('Cannot peek at an empty queue.');
        }
        return $this->items[$this->head];
    }

    /**
     * Ondeki (ilk eklenen) ogeyi cikarmadan `&$result` uzerinden dondurur.
     * O(1). Bos kuyruk durum hatasi DEGIL — `false` dondurur (Stack
     * `tryPeek` ailesi; .NET `Queue<T>.TryPeek` paritesi).
     *
     * @param TValue|null $result
     * @return bool kuyruk bos degilse true
     */
    #[\Override]
    public function tryPeek(&$result): bool
    {
        if ($this->head >= count($this->items)) {
            $result = null;
            return false;
        }
        $result = $this->items[$this->head];
        return true;
    }

    /**
     * Ondeki (ilk eklenen) ogeyi kuyruktan cikarip `&$result` uzerinden
     * dondurur. O(1) amortize. Bos kuyruk durum hatasi DEGIL — `false`
     * dondurur (Stack `tryPop` ailesi; .NET `Queue<T>.TryDequeue` paritesi).
     * Sikistirma mantiginin TEK kaynagidir (`dequeue` buraya
     * devreder).
     *
     * @param TValue|null $result
     * @return bool kuyruk bos degilse true
     */
    #[\Override]
    public function tryDequeue(&$result): bool
    {
        $n = count($this->items);
        if ($this->head >= $n) {
            $result = null;
            return false;
        }

        $result = $this->items[$this->head];
        $this->items[$this->head] = null; // referans birak
        $this->head++;

        if ($this->head === $n) {
            // Kuyruk tamamen tuketildi: tam boslama (amortize O(1)).
            $this->items = [];
            $this->head = 0;
        } elseif (
            $this->head >= self::COMPACTION_MIN_HEAD
            && $this->head * 2 >= $n
        ) {
            // Kismi sikistirma: en az `head` dequeue'dan sonra kosulur →
            // amortize O(1).
            $this->items = array_slice($this->items, $this->head);
            $this->head = 0;
        }

        return true;
    }

    #endregion QueueInterface (FIFO)

    #region CollectionInterface

    /**
     * Kuyruga oge ekler — `enqueue` ile ayni sozlesme ("yeni
     * eleman koleksiyona katilir").
     *
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function add(mixed $item): void
    {
        $this->enqueue($item);
    }

    /**
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $item) {
            $this->items[] = $item;
        }
    }

    /**
     * Default esitlikle (`EqualityComparer::Default()`) icerik sorgusu.
     * O(n) — kuyrukta hizli uyelik testi YOKTUR (sik uyelik
     * ihtiyaci icin ArrayList/HashSet).
     *
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        /*
         * esitligin RESMI ayagi `equalsObjects` —
         * `$eq(...)` callable kapiyi arayuz bildiriyor ve varsayilan
         * uygulaması equalsObjects'a devrediyor; ancak ozel bir comparer
         * `__invoke`'u farkli yazarsa buradan sessiz sapma uretebilirdi.
         * Stack/ArrayList/LinkedList kalibiyla hizalandi.
         */
        $eq = EqualityComparer::Default();
        $n = count($this->items);
        for ($i = $this->head; $i < $n; $i++) {
            if ($eq->equalsObjects($item, $this->items[$i])) {
                return true;
            }
        }
        return false;
    }

    /**
     * YON KURALI: kuyrugun KENDI ERISIM SIRASI yonunde (dequeue
     * tarafi, yani head'den tail'e) ILK esleseni cikarir; kalanlarin sirasi
     * korunur. O(n).
     *
     * .NET PARITE NOTU: `Queue<T>.Remove` .NET'te YOKTUR; bu
     * metot `CollectionInterface` sozlesmesini karsilamak icin verilmis
     * bilincli bir genislemedir.
     *
     * @param TValue $item
     * @return bool cikarilabildi ise true
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        // bkz. contains — `equalsObjects` cagrilir.
        $eq = EqualityComparer::Default();
        $n = count($this->items);
        for ($i = $this->head; $i < $n; $i++) {
            if ($eq->equalsObjects($item, $this->items[$i])) {
                // $i >= head oldugu icin head indeksi gecerli kalir.
                array_splice($this->items, $i, 1);
                return true;
            }
        }
        return false;
    }

    /**
     * Kuyrugu bosaltir. O(1) (eski SPL tabanli surum n x dequeue idi).
     *
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        $this->items = [];
        $this->head = 0;
    }

    /**
     * Kuyruktaki ogelerin sayisi. O(1).
     *
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return count($this->items) - $this->head;
    }

    /**
     * Kuyrugu FIFO sirasiyla PHP native array'e cevirir; kuyrugu TUKETMEZ.
     *
     * @return list<TValue>
     */
    #[\Override]
    public function toArray(): array
    {
        return array_slice($this->items, $this->head);
    }

    /**
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        /*
         * Zincir karsilastirici TASIMAZ.
         * Ozel esitlik/siralama gereken operasyon bunu per-call parametre ile alir;
         * koleksiyonun kendi karsilastiricisi gerekiyorsa acikca gecirilir:
         *   $set->asEnumerable()->distinct($set->getComparer())
         */
        return new Enumerable($this);
    }

    #endregion CollectionInterface

    #region IteratorAggregate

    /**
     * Kuyrugu FIFO sirasiyla (head → tail) dolasir; kuyrugu TUKETMEZ.
     *
     * CANLI OKUMA TUZAGI (Stack I-2 emsali, probe P1/P12):
     * eski govde `$this->items`/`$this->head`'i CANLI okuyordu; tur ici
     * `clear()` → [1,null,null,null,null] + "Undefined array key", tur ici
     * `remove()` → NULL sizintisi + uyari, compaction (head kaymasi)
     * sirasinda iterator → NULL. Cozum: takma adlar URETIM aninda alinir
     * (COW) — mutasyon yoksa sifir kopya, mutasyon aninda tek ayrisma.
     * Sozlesme: tur ici mutasyon bu tura YANSIMAZ, exception
     * YOK.
     *
     * ANAHTAR SEMANTIGI: `yield` deger-tek kullanildigi icin PHP kendi
     * 0..n-1 sayacini verir — `array_keys(toArray())` ile birebir (mevcut
     * davranis korundu; Stack I-3 emsali).
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $items = $this->items;
        $head  = $this->head;
        $n     = count($items);
        for ($i = $head; $i < $n; $i++) {
            yield $items[$i];
        }
    }

    #endregion IteratorAggregate

    #region Serialization

    /**
     * Returns array containing all the necessary state of the object.
     *
     * Sinifta `__serialize`/`__unserialize` HIC YOKTU;
     * PHP varsayilan payload'i `items`'in TAMAMINI (tuketilmis null slotlar
     * dâhil) ve `head` sayisini gomuyordu — ic temsil semasi disariya sizdi.
     * Kanitlar (probe P3/P4): 100 canli uye + 900 olu slot payloadi taze
     * kuyruktan BUYUK; `head` payloadda oynanan veri → `count()` NEGATIF
     * okunabiliyordu (P6: head=99 → count=-96).
     *
     * Ayni ruh (ic durum serilestirilmez, kurulumda yeniden
     * uretilir): payload YALNIZ canli listenin FIFO kopyasidir — `head` ve
     * olu slotlar payload'a GIRMEZ, kurulum `head = 0` ile temiz baslar.
     *
     * Format versiyon etiketi (`v`) ZORUNLU.
     *
     * Queue'nun yapisal karsilastiricisi YOKTUR— payload sade,
     * `'c'` dali yok.
     *
     * @return array{v: int, d: list<TValue>}
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __serialize(): array
    {
        return [
            'v' => self::SERIALIZATION_VERSION,
            'd' => $this->toArray(),
        ];
    }

    /**
     * Restores the object state from the given data array.
     *
     * Payload dogrulamasi ZORUNLU. Varsayilan payload'da dogrulama
     * imkâni yoktu: `head` alani uzerinden oynama `count()` NEGATIF /
     * count-toArray CELISKISI uretiyordu (probe P5/P6: head=99 → count=-96;
     * head=-1 → count=4 ama toArray=[3]; `items` anahtarli → foreach
     * [null,null] sessiz bozukluk).
     *
     * BILINCLI KIRILMA: `v` etiketi olmayan (varsayilan `items`+`head`
     * semali) eski payload'lar okunmaz — sessiz bozuk okuma yerine
     * InvalidArgumentException.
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
                'Invalid serialized Queue payload: expected ["v" => int, "d" => array].'
            );
        }
        if ($data['v'] !== self::SERIALIZATION_VERSION) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unsupported serialized Queue format version: %s (expected %d).',
                    var_export($data['v'], true),
                    self::SERIALIZATION_VERSION
                )
            );
        }
        // Payload dis girdi: liste degismezini (0..n-1) dis payload bozamaz;
        // head sifirdan kurulur — ic temsil (head + olu slot) geri yuklenmez.
        $this->items = array_values($data['d']);
        $this->head  = 0;
    }

    #endregion Serialization

    #region JsonSerializable

    /**
     * JSON ciktisi FIFO deger dizisi.
     *
     * Miras yuzunden bu sinif JsonSerializable uygulamuyordu;
     * zorunlu arayuz seti'in "bes eksik" listesinin bir ayagi buradaydi.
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
