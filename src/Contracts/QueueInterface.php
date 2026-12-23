<?php

declare(strict_types=1);

namespace Gek\Collections\Contracts;

use Gek\Collections\Exceptions\InvalidOperationException;

/**
 * FIFO kuyruk sozlesmesi.
 *
 * F.19-2 (DECISIONS 1.8): `QueueInterface` artik `CollectionInterface`'ten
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
 * .NET PARITE NOTU (madde 10.23): `Queue<T>.Contains` .NET'te VARDIR (O(n));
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
     * Kuyrugun sonuna öğe ekler.
     *
     * @param TValue $item
     */
    public function enqueue(mixed $item): void;

    /**
     * Öndeki öğeyi kuyruktan çıkarır ve döndürür.
     *
     * @return TValue
     */
    public function dequeue(): mixed;

    /**
     * Öndeki öğeyi çıkarmadan döndürür.
     *
     * F.21-11b (D4, madde 38 REVIZYONU): bos kuyrukta `InvalidOperationException`
     * atar — `dequeue` ile ayni sozlesme (.NET `Queue<T>.Peek` paritesi +
     * `Stack::peek` hizasi). Sessiz akis: `tryPeek`.
     *
     * @return TValue
     * @throws InvalidOperationException kuyruk bos
     */
    public function peek(): mixed;

    /**
     * Ondeki ogeyi cikarmadan `&$result` uzerinden dondurur.
     *
     * F.21-11b (D4, .NET `Queue<T>.TryPeek` paritesi): bos kuyruk durum
     * hatasi DEGIL — `false` dondurur, `&$result` null'lanir.
     *
     * @param TValue|null $result
     * @return bool kuyruk bos degilse true
     */
    public function tryPeek(&$result): bool;

    /**
     * Ondeki ogeyi kuyruktan cikarip `&$result` uzerinden dondurur.
     *
     * F.21-11b (D4, .NET `Queue<T>.TryDequeue` paritesi): bos kuyruk durum
     * hatasi DEGIL — `false` dondurur, `&$result` null'lanir.
     *
     * @param TValue|null $result
     * @return bool kuyruk bos degilse true
     */
    public function tryDequeue(&$result): bool;
}
