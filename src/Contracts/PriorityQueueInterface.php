<?php

declare(strict_types=1);

namespace Gek\Collections\Contracts;

use Countable;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Exceptions\InvalidOperationException;

/**
 * Öncelik kuyrugu sozlesmesi (min-heap).
 *
 * F.28 (DECISIONS madde 1.9 REVİZYON): kutuphanenin resmi PriorityQueue
 * sozlesmesi. Motor, .NET `PriorityQueue<TElement,TPriority>` kaynaginin
 * (System.Collections.PriorityQueue.cs) birebir portudur: dizi-tabanli
 * quaternary (Arity=4) min-heap; SPL miras ALINMAZ (madde 1.6 temiz kalir —
 * .NET de kendi heap'ini yazar, SplHeap kullanimaz).
 *
 * NEDEN `CollectionInterface` DEGIL (PQ-K2, kullanici karari 11.12.2026):
 *  - `CollectionInterface::add(mixed $item)` TEK arguman alir; PriorityQueue'da
 *    bir ogenin eklenmesi AYRICA bir oncelik gerektirir → `add(mixed)` semantik
 *    olarak tanimsiz (LSP catismasi; emsal: hata defteri 35 — Queue/Spl hikayesi).
 *  - .NET'te de `PriorityQueue` `ICollection`/`IEnumerable` UYGULAMAZ. Yani bu
 *    dar sozlesme .NET paritesidir, keyfi bir daraltma degildir.
 *  - KAZANC: `add/contains/remove` gibi "tek-degerli koleksiyon" varsayimlari
 *    bu tipe yuklenmez; yuzey yalnizca oncelik-kuyrugu sozlesmesidir.
 *
 * ERISIM SIRASI (PQ-K3): bu tipin tek disa aktarim sirasi DEQUEUE SIRASIDIR
 * (oncelik artan). `foreach`, `toArray()`, `asEnumerable()` ve `jsonSerialize()`
 * dordunun hepsi ayni sirayi uretir (madde 4.2: bir koleksiyonda toArray ile
 * foreach HICBIR ZAMAN farkli sira uretmez). .NET `UnorderedItems` (heap
 * dizilimi) BILINCLI OLARAK ALINMADI — kullanici karari: "unordered PHP'de
 * anlamsiz". Ic islem (enqueue/dequeue) O(log n) kalmaya devam eder; sirali
 * disa-aktarim bir kerelik kapidir.
 *
 * ONCELIK YONU (PQ-K5): varsayilan MIN-heap (en dusuk oncelik once cikar —
 * .NET paritesi). Max-heap ayri sinif DEGIL; yonu kullanicinin verdigi
 * `ComparerInterface` belirler (ters comparer → max-heap semantigi).
 *
 * @template TValue Kuyrugun tasidigi ogelerin turu (element).
 * @template TPriority Ogelerle iliskilendirilen onceligin turu.
 *
 * @extends AsEnumerableInterface<TValue>
 *
 * @see \Gek\Collections\PriorityQueue
 */
interface PriorityQueueInterface extends Countable, AsEnumerableInterface
{
    /**
     * Ogeyi verilen oncelikle kuyruga ekler. O(log n).
     *
     * @param TValue    $element
     * @param TPriority $priority
     * @return void
     */
    public function enqueue(mixed $element, mixed $priority): void;

    /**
     * En dusuk oncelikli ogeyi kuyruktan cikarir ve dondurur. O(log n).
     *
     * @return TValue
     * @throws InvalidOperationException kuyruk bos (.NET `Dequeue` paritesi;
     *         sessiz akis: `tryDequeue`)
     */
    public function dequeue(): mixed;

    /**
     * En dusuk oncelikli ogeyi cikarmadan dondurur. O(1).
     *
     * @return TValue
     * @throws InvalidOperationException kuyruk bos (.NET `Peek` paritesi;
     *         sessiz akis: `tryPeek`)
     */
    public function peek(): mixed;

    /**
     * En dusuk oncelikli ogeyi ve onceligini cikarip referans uzerinden
     * dondurur. O(log n). Bos kuyruk durum hatasi DEGIL — `false` dondurur
     * (.NET `TryDequeue` paritesi; F.21-11b D4 kalibi).
     *
     * @param TValue|null    $element
     * @param TPriority|null $priority
     * @return bool kuyruk bos degilse true
     */
    public function tryDequeue(mixed &$element, mixed &$priority): bool;

    /**
     * En dusuk oncelikli ogeyi ve onceligini cikarmadan referans uzerinden
     * dondurur. O(1). Bos kuyrukta `false` (.NET `TryPeek` paritesi).
     *
     * @param TValue|null    $element
     * @param TPriority|null $priority
     * @return bool kuyruk bos degilse true
     */
    public function tryPeek(mixed &$element, mixed &$priority): bool;

    /**
     * En dusuk oncelikli ogeyi cikarir, ardindan verilen ogeyi ekler ve
     * cikarilan ogeyi dondurur. En kotu durumda TEK sift-down (extract-then-
     * insert) — ayri `dequeue()` + `enqueue()`'den verimlidir (.NET
     * `DequeueEnqueue` paritesi).
     *
     * @param TValue    $element
     * @param TPriority $priority
     * @return TValue cikarilan (eski) en dusuk oncelikli oge
     * @throws InvalidOperationException kuyruk bos
     */
    public function dequeueEnqueue(mixed $element, mixed $priority): mixed;

    /**
     * Verilen ogeyi ekler, ardindan en dusuk oncelikli ogeyi cikarip dondurur.
     * En kotu durumda TEK sift-down (insert-then-extract; .NET
     * `EnqueueDequeue` paritesi). Bos kuyrukta eklenen oge hemen geri alinir
     * (kuyruk bos kalir) — bu .NET davranisidir, exception DEGIL.
     *
     * @param TValue    $element
     * @param TPriority $priority
     * @return TValue islem sonrasi en dusuk oncelikli oge
     */
    public function enqueueDequeue(mixed $element, mixed $priority): mixed;

    /**
     * (element, oncelik) ikililerini kuyruga ekler. Kuyruk BOS ise heapify ile
     * O(n) toplu kurulur; degilse her ikili tek tek enqueue edilir (.NET
     * `EnqueueRange` paritesi).
     *
     * @param iterable<array{0: TValue, 1: TPriority}> $pairs
     * @return void
     */
    public function enqueueRange(iterable $pairs): void;

    /**
     * Kuyrugun oncelik karsilastiricisi. Ozel bir comparer verilmemisse
     * varsayilan (`Comparer::invariant()`).
     *
     * @return ComparerInterface
     */
    public function getComparer(): ComparerInterface;
}
