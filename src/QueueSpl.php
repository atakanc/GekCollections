<?php

namespace Gek\Collections;

use Gek\Collections\Contracts\QueueInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use SplQueue;

/**
 * SPL `SplQueue` uzerine kurgulanmis FIFO kuyruk.
 *
 * ESKI halde `BaseQueueInterface` implement ediyordu ve eksik kuyruk
 * metotlarini (`addRange/contains/remove`) `__call` stub'i ile "sanki
 * varmis gibi" gosteriyordu. Bu tip kontrolunden kacan bir kagit uzeri
 * sozlesmeydi. `QueueInterface` artik `CollectionInterface`'i turevden
 * TASIMIYOR (nedeni arayuz dosyasinda aciklandi: SPL `add(int,mixed)`
 * catismasi), dolayisiyla eksik metotlari uydurmaya da gerek yok.
 * `__call` stub'i silindi.
 *
 * @template TValue
 *
 * @extends SplQueue<TValue>
 * @implements QueueInterface<TValue>
 */
class QueueSpl extends SplQueue implements QueueInterface
{
    #region overrides

    /**
     * Sayim SPL'in kendi O(1) sayacindan alinir. Eski (EnumerableTrait'li)
     * halde `count()` -> `asEnumerable()->count()` -> Countable hizli yolu ->
     * `QueueSpl::count()` dongusu sonsuz oz-yineleme (bellek tasimi)
     * olustururdu; bu override o riski kapatir.
     *
     * @return int
     */
    public function count(): int
    {
        return parent::count();
    }

    #endregion overrides

    #region QueueInterface

    /**
     * @return EnumerableInterface<TValue>
     */
    public function asEnumerable(): EnumerableInterface
    {
        return new Enumerable($this);
    }

    /**
     * Kuyrugu bosaltir.
     *
     * Eski halde `while ($this->valid()) { $this->pop(); }` kullaniliyordu;
     * SplQueue iterator'u rewind edilmedigi icin valid() ilk cagrida false
     * donebiliyor ve dongu hic calismadan kuyruk oldugu gibi kaliyordu
     * (clear() sonrasi count() 2 kalirdi). Ayrica pop() iterator durumunu
     * bozdugu icin dongu davranisi belirsizdi. Sayac tabanli dongu determinist.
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
     * Kuyrugun on (ilk eklenen) ogesini dondurur. SplQueue->bottom() kuyruk
     * basini verir; dequeue() ile FIFO olarak cikan ilk oge ile tutarlidir.
     *
     * @return TValue
     */
    public function peek(): mixed
    {
        return $this->bottom();
    }

    /**
     * Kuyrugu FIFO sirasiyla PHP native array'e cevirir.
     *
     * DIKKAT: `QueueInterface` bilincli olarak dardir; `toArray` arayuz
     * sozlesmesinin parcası degil, pratik konfor metodudur (Adim F.1
     * karari, `Queue::toArray` ile ayni semada). SplQueue `Iterator`
     * (IteratorAggregate degil) oldugundan `iterator_to_array($this, false)`
     * ekleme sirasini (head -> tail) korur; anahtarlar dusurulur.
     *
     * @return list<TValue>
     */
    public function toArray(): array
    {
        return iterator_to_array($this, false);
    }

    #endregion QueueInterface
}
