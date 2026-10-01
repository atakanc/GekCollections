<?php

namespace Gek\Collections\Contracts;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;

/**
 * FIFO kuyruk sozlesmesi.
 *
 * NEDEN `extends CollectionInterface` DEGIL?
 * ------------------------------------------
 * SPL tabanli kuyruk implementasyonlari (`QueueSpl extends SplQueue`)
 * `SplDoublyLinkedList::add(int $index, mixed $value): void` (zorunlu 2
 * parametre) metoduyla dogar. `CollectionInterface::add(mixed $item): void`
 * ise 1 parametreli sozlesme dayatir; PHP 8.2 native overload desteklemedigi
 * icin bu iki imza LSP acisindan uyumsuzdur. Onceki `BaseQueueInterface`
 * bu catismayi "metotlari @method PHPDoc olarak tanimlayip `__call` stub'ina
 * birakmak" gibi tip kontrolsuz bir kagit uzeri sozlesmeyle asiyordu; bu,
 * hem arayuz sozlesmesini askiya aliyor hem IDE/PHPStan desteklerini yok
 * ediyordu.
 *
 * Bunun yerine arayuzu **olmasi gerektigi kadar** dar tutuyoruz: `Queue`
 * yalnizca FIFO sozlesmesi (`enqueue`/`dequeue`/`peek`) + `asEnumerable()`
 * verir. `count()` / `IteratorAggregate` gibi dogal SPL yetenekleri
 * `Countable` ve `AsEnumerableInterface` (kendi basina) uzerinden gelir;
 * `add`/`addRange` gibi catismali isimler burada TANIMLI DEGIL.
 *
 * @template TValue Kuyrugun tasidigi ogelerin turu.
 *
 * @extends AsEnumerableInterface<TValue>
 *
 * @see \Gek\Collections\QueueSpl
 * @see \Gek\Collections\Spl\Queue
 */
interface QueueInterface extends AsEnumerableInterface
{
    /**
     * Kuyruğun sonuna öğe ekler.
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
