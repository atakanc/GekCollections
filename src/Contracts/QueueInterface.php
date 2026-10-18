<?php

namespace Gek\Collections\Contracts;

use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;

/**
 * FIFO kuyruk sozlesmesi.
 *
 * NEDEN `extends CollectionInterface` DEGIL?
 * ------------------------------------------
 * Tarihsel gerekce (F.5a): SPL tabanli kuyruk (`Queue extends SplQueue`)
 * `SplDoublyLinkedList::add(int $index, mixed $value): void` (zorunlu 2
 * parametre) metoduyla dogar; `CollectionInterface::add(mixed $item): void`
 * ise 1 parametreli sozlesme dayatir — iki imza LSP acisindan uyumsuzdur
 * (hata defteri 35).
 *
 * [NOT 18.10.2026 — DECISIONS 1.8]: `Queue` composition'a geciyor (kendi
 * storage'i, `extends SplQueue` birakiyor). LSP duvari kalktigi icin Queue
 * CollectionInterface uygulayacak; bu arayuz de o fazda CollectionInterface'
 * e tureyecek ya da birlesilecek (karar: QueueInterface kalir, CI'dan turer).
 *
 * @template TValue Kuyrugun tasidigi ogelerin turu.
 *
 * @extends AsEnumerableInterface<TValue>
 *
 * @see \Gek\Collections\Queue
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
