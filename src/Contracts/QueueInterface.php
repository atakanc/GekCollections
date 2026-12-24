<?php

declare(strict_types=1);

namespace Gek\Collections\Contracts;

use Gek\Collections\Exceptions\InvalidOperationException;

/**
 * FIFO kuyruk sozlesmesi.
 *
 * `QueueInterface` artik `CollectionInterface`'ten
 * turer. Eskiden bilincli olarak DARDI (yalnizca `enqueue`/`dequeue`/`peek`
 * + `asEnumerable`) cunku `Queue extends SplQueue` mirasinda
 * `SplDoublyLinkedList::add(int $index, mixed $value)` ile
 * `CollectionInterface::add(mixed $item)` LSP catismasi vardi — PHP boyle bir
 * sinifi hic yuklemezdi (hata defteri 35). Queue composition'a gectigi icin
 * bu duvar KENDILIGINDEN kalkti; arayuz artik cekirdek koleksiyon sozlesmesini
 * tasiyor.
 *
 * KAZANC: `function process(CollectionInterface $c)` yazan kullanici icin
 * Queue da bir koleksiyondur — tip secimini cagiran tarafa birakabilir.
 *
 * EK METOTLAR (CollectionInterface'ten gelenler):
 *  - `add`  → `enqueue` ile ayni sozlesme ("yeni ogeler kuyruga katilir").
 *  - `contains` → default esitlikle O(n) icerik sorgusu.
 *  - `remove` → kuyrugun ERISIM SIRASI yonunde (head'den tail'e) ilk esleseni
 *    cikarir; kalanlarin sirasi korunur. O(n).
 *
 * .NET PARITE NOTU: `Queue<T>.Contains` .NET'te VARDIR (O(n));
 * `Queue<T>.Remove` YOKTUR — `remove`, `CollectionInterface` sozlesmesini
 * karsilamak icin verilmis bilincli bir genislemedir.
 *
 * @template TValue Kuyrugun tasidigi ogelerin turu.
 *
 * @extends CollectionInterface<TValue>
 *
 * @see \Gek\Collections\Queue
 */
interface QueueInterface extends CollectionInterface
{
    /**
     * Adds an element to the end of the queue.
     *
     * @param TValue $item
     */
    public function enqueue(mixed $item): void;

    /**
     * Removes and returns the element at the front of the queue.
     *
     * @return TValue
     */
    public function dequeue(): mixed;

    /**
     * Returns the element at the front of the queue without removing it.
     *
     * Throws `InvalidOperationException` on an empty queue — same contract
     * as `dequeue` (.NET `Queue<T>.Peek` parity + `Stack::peek` alignment).
     * Silent path: `tryPeek`.
     *
     * @return TValue
     * @throws InvalidOperationException when the queue is empty
     */
    public function peek(): mixed;

    /**
     * Ondeki ogeyi cikarmadan `&$result` uzerinden dondurur.
     *
     * (D4, .NET `Queue<T>.TryPeek` paritesi): bos kuyruk durum
     * hatasi DEGIL — `false` dondurur, `&$result` null'lanir.
     *
     * @param TValue|null $result
     * @return bool kuyruk bos degilse true
     */
    public function tryPeek(&$result): bool;

    /**
     * Ondeki ogeyi kuyruktan cikarip `&$result` uzerinden dondurur.
     *
     * (D4, .NET `Queue<T>.TryDequeue` paritesi): bos kuyruk durum
     * hatasi DEGIL — `false` dondurur, `&$result` null'lanir.
     *
     * @param TValue|null $result
     * @return bool kuyruk bos degilse true
     */
    public function tryDequeue(&$result): bool;
}
