<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\QueueInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidOperationException;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * FIFO kuyruk — kutuphanenin RESMI kuyruk sinifi (kendi storage).
 *
 * F.19-2 (DECISIONS 1.8): `extends SplQueue` MIRASI BIRAKILDI; storage artik
 * kendi `protected`/`private` array'imiz + head index (DECISIONS 1.6: "SPL
 * sinifi miras alinmaz, private storage olarak kullanilabilir"). Mirasla
 * gelen dort ihlal birden kapandi:
 *  - `Iterator` uyguluyordu (madde 4.1 ihlali) → `IteratorAggregate`
 *  - `JsonSerializable` YOKTU (madde 4.1 ihlali) → uygulandi
 *  - `ArrayAccess` mirastan geliyordu; kuyruga indeks erisimi semantik
 *    olarak anlamsiz → yuzeyde DEGIL
 *  - `CollectionInterface` uygulamıyordu (madde 1.8 kapanisi) → artik
 *    `QueueInterface extends CollectionInterface`
 *
 * MOTOR (dequeue O(1) sartı — DECISIONS 1.8):
 *  - `enqueue` → `items[] = item` (tail).
 *  - `dequeue` → `items[head]` oku, slotu null'la, `head++`.
 *  - Sikistirma TEMBEL: head, dolu kismin en az yarisi oldugunda (veya kuyruk
 *    TAMAMEN tuketildiginde) `array_slice` ile bas kaydirilir. Her sikistirma
 *    en az `head` kadar dequeue'dan sonra geldigi icin AMORTIZE O(1).
 *  - ESKI dizi tabanli kuyruk `array_shift` ile her dequeue'da O(n) memmove
 *    yapiyordu (100k: ~3.5-4.1 sn) — bu desen o tuzağı YAPIDAN üretmez;
 *    native `SplQueue` referansiyla benchmark'ta dogrulandi (madde 34).
 *
 * ITERASYON SIRASI: FIFO (head → tail). `toArray()` ve iterator kuyrugu
 * TUKETMEZ. Iterasyon sirasinda mutasyon tanimsizdir (guard yok — SPL
 * davranisiyla ayni seviye).
 *
 * LSP NOTU (tarihce): Eskiden `QueueInterface` bilincli olarak DARDI cunku
 * `SplDoublyLinkedList::add(int, mixed)` ile `CollectionInterface::add(mixed)`
 * LSP catismasi vardi (hata defteri 35). Composition ile bu duvar KENDILIGINDEN
 * kalkti; arayuz artik `CollectionInterface`'ten turer (madde 1.8).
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
     * Fiziksel depolama. Gecerli aralik: [head, count(items)).
     * Head'den onceki slotlar tuketilmistir (null'lanmis olabilir).
     *
     * @var list<TValue|null>
     */
    protected array $items = [];

    /** Ilk tuketilmemis (head) ogenin fiziksel indeksi. */
    protected int $head = 0;

    /**
     * Kismi sikistirma esigi: bundan kucuk head'ler icin slice yapilmaz
     * (kucuk kuyruklarda slice'ın sabit maliyeti kazanctan buyuk).
     */
    private const COMPACTION_MIN_HEAD = 64;

    #endregion fields

    #region ctor

    /**
     * Iterable bir kaynaktan baslatir (FIFO sira korunur; kaynagin kopyasi
     * alinir, kaynaga referans tasinmaz).
     *
     * [DECISIONS 2.10] Ctor karsilastirici ALMAZ: Queue'nun esitlik
     * semantigi yapısal degil; `contains` default esitlik kullanir, ozel
     * karsilastirma gereken yer `asEnumerable()` zinciridir.
     *
     * @param iterable<TValue> $items
     */
    public function __construct(iterable $items = [])
    {
        foreach ($items as $item) {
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
        $n = count($this->items);
        if ($this->head >= $n) {
            throw new InvalidOperationException('Cannot dequeue from an empty queue.');
        }

        $value = $this->items[$this->head];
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

        return $value;
    }

    /**
     * Ondeki (ilk eklenen) ogeyi cikarmadan dondurur. O(1).
     *
     * @return TValue|null BOS kuyrukta `null` (eski dizi tabanli sozlesme
     *         korunur; `dequeue`'tan farkli olarak durum hatasi DEGIL).
     */
    #[\Override]
    public function peek(): mixed
    {
        if ($this->head >= count($this->items)) {
            return null;
        }
        return $this->items[$this->head];
    }

    #endregion QueueInterface (FIFO)

    #region CollectionInterface

    /**
     * Kuyruga oge ekler — `enqueue` ile ayni sozlesme (madde 1.8: "yeni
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
     * O(n) — kuyrukta hizli uyelik testi YOKTUR (madde 10.22: sik uyelik
     * ihtiyaci icin ArrayList/HashSet).
     *
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        $eq = EqualityComparer::Default();
        $n = count($this->items);
        for ($i = $this->head; $i < $n; $i++) {
            if ($eq($item, $this->items[$i])) {
                return true;
            }
        }
        return false;
    }

    /**
     * YON KURALI (madde 1.8): kuyrugun KENDI ERISIM SIRASI yonunde (dequeue
     * tarafi, yani head'den tail'e) ILK esleseni cikarir; kalanlarin sirasi
     * korunur. O(n).
     *
     * .NET PARITE NOTU (madde 10.23): `Queue<T>.Remove` .NET'te YOKTUR; bu
     * metot `CollectionInterface` sozlesmesini karsilamak icin verilmis
     * bilincli bir genislemedir.
     *
     * @param TValue $item
     * @return bool cikarilabildi ise true
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        $eq = EqualityComparer::Default();
        $n = count($this->items);
        for ($i = $this->head; $i < $n; $i++) {
            if ($eq($item, $this->items[$i])) {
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
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): EnumerableInterface {
        // Queue ctor'da karsilastirici TASIMAZ (madde 2.10) — yalnizca
        // per-call parametreler Enumerable'a iletilir.
        // Kaynak olarak `$this` verilir (generator DEGIL): Queue artik
        // IteratorAggregate + Countable, boylece Enumerable'in Countable hizli
        // yolu (`asEnumerable()->count()` O(1)) ve yeniden-ortalabilirligi
        // korunur.
        return new Enumerable($this, $equalityComparer, $comparer);
    }

    #endregion CollectionInterface

    #region IteratorAggregate

    /**
     * Kuyrugu FIFO sirasiyla (head → tail) dolasir; kuyrugu TUKETMEZ.
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $n = count($this->items);
        for ($i = $this->head; $i < $n; $i++) {
            yield $this->items[$i];
        }
    }

    #endregion IteratorAggregate

    #region JsonSerializable

    /**
     * JSON ciktisi FIFO deger dizisi.
     *
     * F.19-2: Miras yuzunden bu sinif JsonSerializable uygulamuyordu;
     * DECISIONS 4.1'in "bes eksik" listesinin bir ayagi buradaydi.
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
