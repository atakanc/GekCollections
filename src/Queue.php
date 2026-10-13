<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\QueueInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Enumerable;
use SplQueue;

/**
 * SPL `SplQueue` tabanli FIFO kuyruk — kutuphanenin RESMI kuyruk sinifi.
 *
 * TARiHCE (F.5a, 2026-10-01): Eskiden iki kuyruk vardi:
 *  - `Gek\Queue` (dizi tabanli; `array_shift` ile O(n) dequeue)
 *  - `QueueSpl` (bu sinifin eski hali; `extends SplQueue`)
 * Windows + Linux (Docker) benchmark'i iki platformda da kararli sekilde
 * SPL'i gosterdi (100k dequeue: dizi ~3.5-4.1 sn vs SPL ~2-5 ms; ~700-1800x).
 * Karar: dizi tabanli surum silindi; `QueueSpl` bu (`Gek\`)Queue adini
 * devraldi. `Spl\Queue` ince sarmalayici ailesi ayni kaldi (dokunulmadi).
 *
 * LSP NOTU: `QueueInterface` .NET sadagiyla DAR (enqueue/dequeue/peek +
 * asEnumerable); `extends CollectionInterface` DEGIL (F.5a karari). Bu
 * yuzden `SplDoublyLinkedList::add(int, mixed)` catismasi burada ORTAYA
 * CIKMAZ; dar arayuz uzerinde SplQueue extend etmek sorunsuzdur (5.35).
 *
 * @template TValue Kuyrugun tasidigi ogelerin turu.
 *
 * @extends SplQueue<TValue>
 * @implements QueueInterface<TValue>
 */
class Queue extends SplQueue implements QueueInterface
{
    #region ctor

    /**
     * Iterable bir kaynaktan baslatir (FIFO sira korunur; kaynagin kopyasi
     * alinir, kaynaga referans tasinmaz).
     *
     * @param iterable<TValue> $items
     */
    public function __construct(iterable $items = [])
    {
        foreach ($items as $item) {
            $this->push($item);
        }
    }

    #endregion ctor

    #region overrides

    /**
     * Sayim SPL'in kendi O(1) sayacindan alinir. Bu override,
     * `asEnumerable()` zincirindeki Countable hizli yolunun
     * (`Enumerable::count`) sonsuz oz-yinelemeye girmesini engeller
     * (5.29; regression: SplWrapperRegressionTest::testQueueCountDoesNotRecurse).
     *
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return parent::count();
    }

    #endregion overrides

    #region QueueInterface

    /**
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(
        ?EqualityComparerInterface $equalityComparer = null,
        ?ComparerInterface $comparer = null
    ): EnumerableInterface
    {
        return new Enumerable($this, $equalityComparer, $comparer);
    }

    /**
     * Kuyrugun sonuna oge ekler. `SplQueue::push()` ile ayni sozlesme
     * (alias; benchmark'larda iki ad da kullanilir).
     *
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function enqueue(mixed $item): void
    {
        $this->push($item);
    }

    /**
     * Ondeki (ilk eklenen) ogeyi cikarmadan dondurur.
     *
     * `SplQueue::bottom()` kuyruk basini verir; `dequeue()` ile FIFO olarak
     * cikan ilk oge ile tutarli. BOS kuyrukta `bottom()` RuntimeException
     * atar (5.39) — eski (dizi tabanli) sozlesmeye uyarak burada `null`
     * dondurulur.
     *
     * @return TValue|null
     */
    #[\Override]
    public function peek(): mixed
    {
        if (parent::count() === 0) {
            return null;
        }
        return $this->bottom();
    }

    #endregion QueueInterface

    #region konfor (arayuz sozlesmesi disi)

    /**
     * Kuyrugu bosaltir (tum ogeler dequeue edilir).
     *
     * SPL'in `clear()` metodu YOK; sayac tabanli dongu determinist. Eski
     * hallerde `while ($this->valid())` kullanilirdi; SplQueue iterator'u
     * rewind edilmedigi icin valid() ilk cagrida false donerdi ve kuyruk
     * oldugu gibi kalirdi.
     *
     * @return void
     */
    public function clear(): void
    {
        for ($i = parent::count(); $i > 0; $i--) {
            $this->dequeue();
        }
    }

    /**
     * Kuyrugu FIFO sirasiyla PHP native array'e cevirir.
     *
     * `QueueInterface` bilincli olarak dardir; `toArray` arayuz sozlesmesinin
     * parcası degil, pratik konfor metodudur (Adim F.1; eski dizi tabanli
     * `Queue::toArray` ile ayni sema: FIFO degerleri, anahtarlar dusulur).
     * `iterator_to_array($this, false)` ekleme sirasini (head -> tail)
     * korur.
     *
     * @return list<TValue>
     */
    public function toArray(): array
    {
        return iterator_to_array($this, false);
    }

    #endregion konfor
}
