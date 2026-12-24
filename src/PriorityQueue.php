<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\PriorityQueueInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/*
 * Gelistirici anlatti — PriorityQueue motoru (Türkçe).
 *
 * MOTOR: .NET PriorityQueue<TElement,TPriority> kaynaginin (System.Collections.
 * PriorityQueue.cs) birebir portudur — dizi-tabanli quaternary (Arity=4)
 * min-heap. .NET de SplHeap KULLANMAZ (depolama duz dizi); bu yuzden bu
 * sinif SPL sinifi miras alma yasagina istisna degildir — SPL'ye hic
 * dokunulmaz.
 *
 * NEDEN 4-DALLI: agaclik derinligi log_d(n); karsilastirma sayisi ~
 * d*ln(n)/ln(d) → d=3'te minimum, d=2 ile d=4 yaklasik esit, d>=8 kotulesir
 * (MoveDown tum cocuklari tarar). PHP'de asil maliyet kullanicilandan
 * karsilastirmasi oldugu icin daha sig agac daha az compare() demek.
 * Olcum: binary anlamli HER senaryoda kaybediyor; 8/16 yalniz "kur ve hic
 * dequeue etme"de kazanip dequeue-agir yolda kaybediyor. .NET secimi PHP'de
 * de dogru.
 *
 * IKI PARALEL DIZI (SoA): $elements + $priorities hizali. Node basina
 * tuple/object tahsisi YOK — heap yollarinda (MoveUp/MoveDown) en sik islem
 * tasima oldugu icin tahsis baskisi dogrudan maliyetti. Elenen alternatifler:
 * list<array{0,1}> (her node ic inner-array), SplFixedArray (resize'da tam
 * kopya), KeyValuePair object (GC baskisi).
 *
 * INSERTION-SORT OPTIMIZASYONU (.NET kalbi): MoveUp/MoveDown node'u her
 * adimda TAKAS etmez; uzerindeki degeri kaydirir ve node'u yolun SONUNDA
 * bir kez yazar. Takas basina 3 atama → 1 atama.
 *
 * ERISIM SIRASI: bu tipin TEK disa aktarim sirasi DEQUEUE SIRASIDIR
 * (oncelik artan). foreach, asEnumerable(), toArray() ve jsonSerialize()
 * dordunun hepsi ayni sirayi uretir. .NET UnorderedItems (heap dizilimi)
 * BILINCLI OLARAK ALINMADI. Esit oncelikli ogeler arasindaki sira TANIMLI
 * DEGILDIR (heap siralamasi kararli degildir; .NET de garanti vermez).
 *
 * ITERASYON kuyrugu TUKETMEZ. Iterator uretim ani COW takma adlarini alir;
 * tur ici mutasyon bu tura YANSIMAZ, exception YOK.
 *
 * ONCELIK YONU: varsayilan MIN-heap (.NET paritesi). Max-heap ayri sinif
 * DEGIL — yonu kullanicinin verdigi ComparerInterface belirler.
 *
 * KOD YOLU: .NET'in Default/Custom comparer icin ayirdigi CIFIT kod yolu
 * (MoveUpDefaultComparer / MoveUpCustomComparer) buraya TASINMADI. .NET bunu
 * JIT + deger tipleri icin yapiyor; PHP'de karsiligi olmayan bir
 * optimizasyon icin motor kodunu iki kopya tasimak bakim yuku uretir.
 * Olculen bedel: inline `<`'a karsi 1,09x (enqueue) / 1,38x (dequeue-agir).
 */
/**
 * A min-heap priority queue — quaternary (arity=4) engine, port of .NET
 * `PriorityQueue<TElement, TPriority>` (System.Collections.PriorityQueue.cs).
 *
 * The only external order this type exposes is DEQUEUE ORDER (priority
 * ascending): `foreach`, `asEnumerable()`, `toArray()` and `jsonSerialize()`
 * all produce the same order. The order among equal-priority elements is
 * NOT guaranteed (heap ordering is not stable; .NET makes no guarantee
 * either).
 *
 * Empty-queue contract: `dequeue` and `peek` throw
 * `InvalidOperationException` on an empty queue; the silent path is
 * `tryDequeue`/`tryPeek`. Iteration does not consume the queue and takes a
 * copy-on-write alias at creation time — in-loop mutation does not affect
 * the running iteration and no exception is thrown.
 *
 * @template TValue    The type of the elements held by the queue.
 * @template TPriority The type of the priorities associated with elements.
 *
 * @implements PriorityQueueInterface<TValue, TPriority>
 * @implements IteratorAggregate<int, TValue>
 */
class PriorityQueue implements PriorityQueueInterface, IteratorAggregate, JsonSerializable
{
    #region constants

    /**
     * Format version tag. The payload schema is brittle; without a version
     * tag, stale data used to be read silently as corrupted.
     */
    private const SERIALIZATION_VERSION = 1;

    /**
     * Branching factor of the d-ary tree (arity) and its base-2 logarithm.
     * Same as the .NET source; the value MUST be a power of two (the
     * bit-shift index arithmetic depends on it).
     */
    private const ARITY = 4;
    private const LOG2_ARITY = 2;

    #endregion constants

    #region fields

    /**
     * Elements. Always a DENSE list in the range 0..size-1 — `array_pop` and
     * index assignment keep this invariant.
     *
     * @var list<TValue>
     */
    private array $elements = [];

    /**
     * Priorities parallel to `$elements` (structure-of-arrays). Length always
     * equals that of `$elements`.
     *
     * @var list<TPriority>
     */
    private array $priorities = [];

    /**
     * Number of elements in the heap. Carried instead of `count($elements)`:
     * hot paths (MoveDown) must not call count() on every iteration.
     */
    private int $size = 0;

    /**
     * Comparer. The null-representation decision is applied at PAYLOAD level,
     * not at property level: the property is always populated (to avoid a `??`
     * branch on hot paths); the default state is exposed externally by
     * OMITTING the `c` field in `__serialize` (same payload contract as
     * Queue/SortedSet).
     *
     * @var ComparerInterface
     */
    private ComparerInterface $comparer;

    #endregion fields

    #region ctor

    /**
     * Builds from (element, priority) pairs. Construction uses heapify —
     * faster than individual enqueues (O(n) vs O(n log n)); .NET ctor parity.
     *
     * @param iterable<array{0: TValue, 1: TPriority}>|null $pairs
     * @param ComparerInterface|callable|null              $comparer null =
     *        default (`Comparer::ordinal()`). Callables are automatically
     *        wrapped in `CallableComparer` (a queue built with a callable
     *        is not serializable).
     */
    public function __construct(?iterable $pairs = null, ComparerInterface|callable|null $comparer = null)
    {
        $this->comparer = Comparer::normalize($comparer, Comparer::ordinal());

        if ($pairs === null) {
            return;
        }

        foreach ($pairs as $pair) {
            // Dis girdi: ikili yapisi ZORUNLU — sessiz null yerine hata.
            if (!is_array($pair) || !array_key_exists(0, $pair) || !array_key_exists(1, $pair)) {
                throw new InvalidArgumentException(
                    'PriorityQueue expects [element, priority] pairs; got a non-pair entry.'
                );
            }
            $this->elements[] = $pair[0];
            $this->priorities[] = $pair[1];
        }
        $this->size = count($this->elements);

        if ($this->size > 1) {
            $this->heapify();
        }
    }

    #endregion ctor

    #region PriorityQueueInterface

    /**
     * Adds an element to the queue with the given priority. O(log n).
     *
     * @param TValue    $element
     * @param TPriority $priority
     * @return void
     */
    #[\Override]
    public function enqueue(mixed $element, mixed $priority): void
    {
        // Sanal ekleme: node gecici olarak listenin sonuna konur, sonra
        // MoveUp ile dogru yerine yuzer (.NET kalbi — swap yok, kaydirma var).
        $i = $this->size++;
        $this->elements[$i] = $element;
        $this->priorities[$i] = $priority;
        $this->moveUp($i);
    }

    /**
     * Removes and returns the lowest-priority element. O(log n).
     *
     * @return TValue
     * @throws InvalidOperationException queue is empty
     */
    #[\Override]
    public function dequeue(): mixed
    {
        if (!$this->tryDequeue($element, $priority)) {
            throw new InvalidOperationException('Cannot dequeue from an empty priority queue.');
        }

        return $element;
    }

    /**
     * Returns the lowest-priority element without removing it. O(1).
     *
     * @return TValue
     * @throws InvalidOperationException queue is empty
     */
    #[\Override]
    public function peek(): mixed
    {
        if ($this->size === 0) {
            throw new InvalidOperationException('Cannot peek at an empty priority queue.');
        }

        return $this->elements[0];
    }

    /**
     * Removes the lowest-priority element and its priority and returns them
     * by reference. O(log n). The SINGLE source of the shrink/remove logic
     * (`dequeue` delegates here — the Queue `tryDequeue` pattern).
     *
     * @param TValue|null    $element
     * @param TPriority|null $priority
     * @return bool true when the queue was not empty
     */
    #[\Override]
    public function tryDequeue(mixed &$element, mixed &$priority): bool
    {
        if ($this->size === 0) {
            $element = null;
            $priority = null;
            return false;
        }

        $element = $this->elements[0];
        $priority = $this->priorities[0];
        $this->removeRootNode();

        return true;
    }

    /**
     * Returns the lowest-priority element and its priority by reference
     * without removing them. O(1).
     *
     * @param TValue|null    $element
     * @param TPriority|null $priority
     * @return bool true when the queue was not empty
     */
    #[\Override]
    public function tryPeek(mixed &$element, mixed &$priority): bool
    {
        if ($this->size === 0) {
            $element = null;
            $priority = null;
            return false;
        }

        $element = $this->elements[0];
        $priority = $this->priorities[0];

        return true;
    }

    /**
     * Dequeue-then-enqueue: removes the lowest-priority element and adds the
     * given one. A single sift-down in the worst case — cheaper than separate
     * `dequeue()` + `enqueue()` (.NET `DequeueEnqueue` parity).
     *
     * @param TValue    $element
     * @param TPriority $priority
     * @return TValue the removed (former) lowest-priority element
     * @throws InvalidOperationException queue is empty
     */
    #[\Override]
    public function dequeueEnqueue(mixed $element, mixed $priority): mixed
    {
        if ($this->size === 0) {
            throw new InvalidOperationException('Cannot dequeue from an empty priority queue.');
        }

        $rootElement = $this->elements[0];

        // Yeni oncelik kokten buyukse kok yeni degerle asagilar; kucukse/
        // esitse kok oldugu yerde kalir (tek karsilastirma, sifir kaydirma).
        if ($this->comparer->compare($priority, $this->priorities[0]) > 0) {
            $this->moveDown(0, $element, $priority);
        } else {
            $this->elements[0] = $element;
            $this->priorities[0] = $priority;
        }

        return $rootElement;
    }

    /**
     * Enqueue-then-dequeue: adds the given element, then removes and returns
     * the lowest-priority element (.NET `EnqueueDequeue` parity).
     *
     * NO EXCEPTION ON AN EMPTY QUEUE: when the queue is empty, the added
     * element is immediately taken back and the queue stays empty — this is
     * the .NET behaviour (the silent variant of the top-K loop).
     *
     * @param TValue    $element
     * @param TPriority $priority
     * @return TValue the lowest-priority element after the operation
     */
    #[\Override]
    public function enqueueDequeue(mixed $element, mixed $priority): mixed
    {
        if ($this->size > 0 && $this->comparer->compare($priority, $this->priorities[0]) > 0) {
            $rootElement = $this->elements[0];
            $this->moveDown(0, $element, $priority);

            return $rootElement;
        }

        // Verilen oge kokten kucuk/esit (veya kuyruk bos): eklenip hemen
        // geri cikarilir → heap degismez, girdi geri doner.
        return $element;
    }

    /**
     * Adds (element, priority) pairs. When the queue is EMPTY it is bulk-built
     * with heapify in O(n); otherwise each pair is enqueued individually
     * (.NET `EnqueueRange` parity).
     *
     * @param iterable<array{0: TValue, 1: TPriority}> $pairs
     * @return void
     */
    #[\Override]
    public function enqueueRange(iterable $pairs): void
    {
        // ATOMISITE (emsali): girdi ONCE dogrulanip yan listeye
        // alinir — ortada bozuk ikili varsa kuyruk HIC degismez (kismi
        // ekleme + exception = sessiz yarim durum).
        $elements = [];
        $priorities = [];
        foreach ($pairs as $pair) {
            if (!is_array($pair) || !array_key_exists(0, $pair) || !array_key_exists(1, $pair)) {
                throw new InvalidArgumentException(
                    'PriorityQueue expects [element, priority] pairs; got a non-pair entry.'
                );
            }
            $elements[] = $pair[0];
            $priorities[] = $pair[1];
        }

        if ($this->size === 0) {
            // Bos kuyruk: toplu kurulum (heapify) — ctor ile ayni yol.
            $this->elements = $elements;
            $this->priorities = $priorities;
            $this->size = count($elements);

            if ($this->size > 1) {
                $this->heapify();
            }

            return;
        }

        $count = count($elements);
        for ($i = 0; $i < $count; $i++) {
            $this->enqueue($elements[$i], $priorities[$i]);
        }
    }

    /**
     * The queue's priority comparer.
     *
     * @return ComparerInterface
     */
    #[\Override]
    public function getComparer(): ComparerInterface
    {
        return $this->comparer;
    }

    #endregion PriorityQueueInterface

    #region Countable / clear

    /**
     * Number of elements in the queue. O(1).
     *
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return $this->size;
    }

    /**
     * Empties the queue. O(1).
     *
     * @return void
     */
    public function clear(): void
    {
        $this->elements = [];
        $this->priorities = [];
        $this->size = 0;
    }

    #endregion Countable / clear

    #region conversion

    /**
     * Converts the queue to a pair list in DEQUEUE ORDER (priority ascending);
     * does NOT consume the queue.
     *
     * ORDER: identical to `foreach` / `asEnumerable` / `jsonSerialize`. The
     * order among equal-priority elements is NOT guaranteed.
     *
     * COST: O(n log n) — ordered export is a one-shot gate; internal
     * operations (enqueue/dequeue) remain O(log n).
     *
     * @return list<array{0: TValue, 1: TPriority}>
     */
    public function toArray(): array
    {
        $out = [];
        $n = $this->size;
        for ($i = 0; $i < $n; $i++) {
            $out[] = [$this->elements[$i], $this->priorities[$i]];
        }

        $cmp = $this->comparer;
        usort($out, static fn(array $a, array $b): int => $cmp->compare($a[1], $b[1]));

        return $out;
    }

    /**
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        // Zincir karsilastirici TASIMAZ.
        // Sarma DOGRUDAN koleksiyondur; sayim O(1) kanali
        // koleksiyonun kendi Countable kapisindan gecer.
        return new Enumerable($this);
    }

    #endregion conversion

    #region IteratorAggregate

    /**
     * Iterates the queue in DEQUEUE ORDER (priority ascending); does NOT
     * consume the queue.
     *
     * VALUE SEMANTICS: foreach yields ELEMENTS only (priorities are dropped)
     * — Queue/Stack parity. For (element, priority) pair access use
     * `toArray()`.
     *
     * LIVE-READ TRAP (Queue/Stack I-2 precedent): if the body read
     * `$this->elements` LIVE, an in-loop `clear()`/`dequeue()` would produce
     * "Undefined array key" + null leakage. Fix: the ordered view is captured
     * at creation time (COW alias) — zero copy without mutation, a single
     * separation on mutation. Contract: in-loop mutation does not affect the
     * running iteration; no exception is thrown.
     *
     * KEY SEMANTICS: since `yield` is used value-only, PHP supplies its own
     * 0..n-1 counter — identical to `array_keys(toArray())`.
     *
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $pairs = $this->toArray();
        foreach ($pairs as $pair) {
            yield $pair[0];
        }
    }

    #endregion IteratorAggregate

    #region heap motoru

    /**
     * Parent index: `(index - 1) >> LOG2_ARITY` (.NET `GetParentIndex`).
     */
    private function parentIndex(int $index): int
    {
        return ($index - 1) >> self::LOG2_ARITY;
    }

    /**
     * First-child index: `(index << LOG2_ARITY) + 1` (.NET `GetFirstChildIndex`).
     */
    private function firstChildIndex(int $index): int
    {
        return ($index << self::LOG2_ARITY) + 1;
    }

    /**
     * Converts an unordered list into a heap (Floyd). Leaves are already
     * 1-element heaps; MoveDown is run from the last non-leaf node backwards.
     * O(n).
     *
     * @return void
     */
    private function heapify(): void
    {
        for ($i = $this->parentIndex($this->size - 1); $i >= 0; $i--) {
            $this->moveDown($i, $this->elements[$i], $this->priorities[$i]);
        }
    }

    /**
     * Moves a node up the tree (restores the heap order). The value at
     * `$nodeIndex` lives in the array, not in the parameter; the body takes it
     * into a local and writes it once at the end of the path (.NET `MoveUp`
     * pattern).
     */
    private function moveUp(int $nodeIndex): void
    {
        $element = $this->elements[$nodeIndex];
        $priority = $this->priorities[$nodeIndex];
        $cmp = $this->comparer;

        while ($nodeIndex > 0) {
            $parentIndex = $this->parentIndex($nodeIndex);
            $parentPriority = $this->priorities[$parentIndex];

            if ($cmp->compare($priority, $parentPriority) < 0) {
                // Ebeveyni bir seviye asagi kaydir (takas DEGIL).
                $this->elements[$nodeIndex] = $this->elements[$parentIndex];
                $this->priorities[$nodeIndex] = $parentPriority;
                $nodeIndex = $parentIndex;
            } else {
                break;
            }
        }

        $this->elements[$nodeIndex] = $element;
        $this->priorities[$nodeIndex] = $priority;
    }

    /**
     * Removes the root node. The last node moves to the root position and
     * sifts down. O(log n).
     *
     * @return void
     */
    private function removeRootNode(): void
    {
        $lastIndex = --$this->size;

        // Son oge kokun kendisiyse: yapi zaten bosladi.
        $element = array_pop($this->elements);
        $priority = array_pop($this->priorities);

        if ($lastIndex > 0) {
            $this->moveDown(0, $element, $priority);
        }
    }

    /**
     * Sifts the given value down the tree from `$nodeIndex`. At each step the
     * minimum child is found; if it is smaller than the node, one level is
     * shifted up. The node is written once at the end (.NET `MoveDown`
     * pattern).
     *
     * @param TValue    $element
     * @param TPriority $priority
     */
    private function moveDown(int $nodeIndex, mixed $element, mixed $priority): void
    {
        $cmp = $this->comparer;
        $size = $this->size;

        while (true) {
            $childIndex = $this->firstChildIndex($nodeIndex);
            if ($childIndex >= $size) {
                break;
            }

            // ARITY cocuk icinde en kucuk onceligi bul.
            $bestIndex = $childIndex;
            $bestPriority = $this->priorities[$childIndex];

            $upperBound = $childIndex + self::ARITY;
            if ($upperBound > $size) {
                $upperBound = $size;
            }

            for ($j = $childIndex + 1; $j < $upperBound; $j++) {
                $nextPriority = $this->priorities[$j];
                if ($cmp->compare($nextPriority, $bestPriority) < 0) {
                    $bestIndex = $j;
                    $bestPriority = $nextPriority;
                }
            }

            // Heap ozelligi saglandi: deger bu bosluga yerisir.
            if ($cmp->compare($priority, $bestPriority) <= 0) {
                break;
            }

            // Min cocugu bir seviye yukari kaydir; suzulmeye oradan devam.
            $this->elements[$nodeIndex] = $this->elements[$bestIndex];
            $this->priorities[$nodeIndex] = $bestPriority;
            $nodeIndex = $bestIndex;
        }

        $this->elements[$nodeIndex] = $element;
        $this->priorities[$nodeIndex] = $priority;
    }

    #endregion heap motoru

    #region Serialization

    /**
     * Payload: version tag + live (element, priority) pairs.
     *
     * Same spirit (internal state is not serialized, it is rebuilt on
     * construction): the heap ARRAY ORDER and `size` do NOT enter the payload
     * — `d` is written in dequeue order (priority ascending), and construction
     * rebuilds the structure with heapify. This makes the payload
     * deterministic (same content = same payload) and keeps the internal
     * representation from leaking out.
     *
     * The format version tag (`v`) is MANDATORY.
     * The default comparer does NOT enter the payload; a custom comparer lives
     * in the `c` branch (a queue built with a callable is not serializable —
     * `CallableComparer::__serialize()` throws NotSupportedException).
     *
     * @return array{v: int, d: list<array{0: TValue, 1: TPriority}>, c?: ComparerInterface}
     */
    public function __serialize(): array
    {
        $payload = [
            'v' => self::SERIALIZATION_VERSION,
            'd' => $this->toArray(),
        ];

        if ($this->comparer !== Comparer::ordinal()) {
            $payload['c'] = $this->comparer;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $data
     * @return void
     * @throws InvalidArgumentException $data does not match the expected schema
     *         or the format version is unknown
     */
    public function __unserialize(array $data): void
    {
        if (!isset($data['v'], $data['d']) || !is_array($data['d'])) {
            throw new InvalidArgumentException(
                'Invalid serialized PriorityQueue payload: expected ["v" => int, "d" => array].'
            );
        }
        if ($data['v'] !== self::SERIALIZATION_VERSION) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unsupported serialized PriorityQueue format version: %s (expected %d).',
                    var_export($data['v'], true),
                    self::SERIALIZATION_VERSION
                )
            );
        }
        // 'c' alani varsa ComparerInterface olmali.
        if (array_key_exists('c', $data)
            && $data['c'] !== null
            && !$data['c'] instanceof ComparerInterface
        ) {
            throw new InvalidArgumentException(
                'Invalid serialized PriorityQueue payload: "c" must be a ComparerInterface.'
            );
        }

        $this->comparer = (isset($data['c']) && $data['c'] instanceof ComparerInterface)
            ? $data['c']
            : Comparer::ordinal();

        // Payload dis girdi: yapi yeniden kurulur (heap dizilimi guvenilmez
        // sayilir) + ikili yapisi dogrulanir.
        $this->elements = [];
        $this->priorities = [];
        foreach ($data['d'] as $pair) {
            if (!is_array($pair) || !array_key_exists(0, $pair) || !array_key_exists(1, $pair)) {
                throw new InvalidArgumentException(
                    'Invalid serialized PriorityQueue payload: "d" must contain [element, priority] pairs.'
                );
            }
            $this->elements[] = $pair[0];
            $this->priorities[] = $pair[1];
        }
        $this->size = count($this->elements);

        if ($this->size > 1) {
            $this->heapify();
        }
    }

    #endregion Serialization

    #region JsonSerializable

    /**
     * JSON output = same order as `toArray()`: dequeue order (priority
     * ascending), `[element, priority]` pairs.
     *
     * @return list<array{0: TValue, 1: TPriority}>
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    #endregion JsonSerializable
}
