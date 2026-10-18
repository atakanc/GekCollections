<?php

namespace Gek\Collections\Contracts;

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
     * @return TValue
     */
    public function peek(): mixed;
}
