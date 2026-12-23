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

/**
 * Öncelik kuyrugu (min-heap) — kutuphanenin RESMI PriorityQueue sinifi.
 *
 * MOTOR (F.28, DECISIONS madde 1.9 REVİZYONU): .NET
 * `PriorityQueue<TElement,TPriority>` kaynaginin (System.Collections.
 * PriorityQueue.cs) birebir portudur — dizi-tabanli **quaternary (Arity=4)
 * min-heap**. .NET de SplHeap KULLANMAZ (depolama duz dizi); bu yuzden bu
 * sinif madde 1.6'ya ("SPL sinifi miras alinmaz") **istisna degildir** —
 * SPL'ye hic dokunulmaz.
 *
 * NEDEN 4-DALLI (PQ-K7, olcumle secildi — phases/F.28-priorityqueue.md §4.2):
 * agaclik derinligi log_d(n); karsilastirma sayisi ~ d*ln(n)/ln(d) → d=3'te
 * minimum, d=2 ile d=4 yaklasik esit, d>=8 kotulesir (MoveDown tum cocuklari
 * tarar). PHP'de asil maliyet kullaniciland karsilastirmasi oldugu icin daha
 * sığ agac daha az compare() demek. Olcum: binary anlamli HER senaryoda
 * kaybediyor; 8/16 yalniz "kur ve hic dequeue etme"de kazanip dequeue-agir
 * yolda kaybediyor (16-ary heapify+dequeue'ta binary'den kotu). .NET secimi
 * PHP'de de dogru.
 *
 * IKI PARALEL DIZI (PQ-K1): `$elements` + `$priorities` hizali (SoA). Node
 * basina tuple/object tahsisi YOK — heap yollarinda (MoveUp/MoveDown) en
 * sik islem tasima oldugu icin tahsis baskisi dogrudan maliyetti. Elenen
 * alternatifler: `list<array{0,1}>` (her node ic inner-array), SplFixedArray
 * (resize'da tam kopya), KeyValuePair object (GC baskisi).
 *
 * INSERTION-SORT OPTIMIZASYONU (.NET kalbi): MoveUp/MoveDown node'u her
 * adimda TAKAS etmez; uzerindeki degeri kaydirir ve node'u yolun SONUNDA bir
 * kez yazar. Takas basina 3 atama → 1 atama.
 *
 * ERISIM SIRASI (PQ-K3): bu tipin TEK disa aktarim sirasi DEQUEUE SIRASIDIR
 * (oncelik artan). `foreach`, `asEnumerable()`, `toArray()` ve
 * `jsonSerialize()` dordunun hepsi ayni sirayi uretir (madde 4.2). .NET
 * `UnorderedItems` (heap dizilimi) BILINCLI OLARAK ALINMADI. Eşit oncelikli
 * ogeler arasindaki sıra TANIMLI DEGILDIR (heap siralamasi kararli degildir;
 * .NET de garanti vermez).
 *
 * ITERASYON kuyrugu TUKETMEZ. Iterator uretim ani COW takma adlarini alir
 * (madde 4.10): tur ici mutasyon bu tura YANSIMAZ, exception YOK.
 *
 * ONCELIK YONU (PQ-K5): varsayilan MIN-heap (.NET paritesi). Max-heap ayri
 * sinif DEGIL — yonu kullanicinin verdigi `ComparerInterface` belirler.
 *
 * KOD YOLU (PQ-K8): .NET'in Default/Custom comparer icin ayirdigi CIFIT kod
 * yolu (MoveUpDefaultComparer / MoveUpCustomComparer) buraya TASINMADI. .NET
 * bunu JIT + deger tipleri icin yapiyor; PHP'de karsiligi olmayan bir
 * optimizasyon icin motor kodunu iki kopya tasiyarak bakim yuku uretmek
 * madde 68/88 ruhuyla celisir. Olculen bedel: inline `<`'a karsi 1,09x
 * (enqueue) / 1,38x (dequeue-agir) — faz kapanis A/B'si gerektirirse ikinci
 * yol AYRI kararla eklenir (phases/F.28 §3 K8).
 *
 * BOS KUYRUK SOZLESMESI (PQ-K6): `dequeue` ve `peek` bos kuyrukta
 * `InvalidOperationException` atar (.NET paritesi + Queue/Stack hizasi,
 * F.21-11b D4). Sessiz akis `tryDequeue`/`tryPeek` kapisindadir.
 *
 * @template TValue    Kuyrugun tasidigi ogelerin turu (element).
 * @template TPriority Ogelerle iliskilendirilen onceligin turu.
 *
 * @implements PriorityQueueInterface<TValue, TPriority>
 * @implements IteratorAggregate<int, TValue>
 */
class PriorityQueue implements PriorityQueueInterface, IteratorAggregate, JsonSerializable
{
    #region constants

    /**
     * Format surumu etiketi (madde 3.6). Payload semasi kirilgan; versiyonsuz
     * eski veri sessiz bozuk okunurdu.
     */
    private const SERIALIZATION_VERSION = 1;

    /**
     * d-ary agacin dallanma sayisi (Arity) ve 2-tabanli logaritmasi.
     * .NET kaynagiyla ayni; degerin 2'nin kuvveti olmasi ZORUNLU (bit-shift
     * indeks matemattiginin temeli).
     */
    private const ARITY = 4;
    private const LOG2_ARITY = 2;

    #endregion constants

    #region fields

    /**
     * Ogeler. Her zaman 0..size-1 araliginda SIKISIK (list) — `array_pop` ve
     * indeks atamasi bu degismezi korur.
     *
     * @var list<TValue>
     */
    private array $elements = [];

    /**
     * Ogelerle HIZALI oncelikler (PQ-K1 SoA). Uzunluk daima `$elements` ile
     * esittir.
     *
     * @var list<TPriority>
     */
    private array $priorities = [];

    /**
     * Heap'teki ogelerin sayisi. `count($elements)` yerine tasınir: hot
     * yollarda (MoveDown) her dongude count() cagirmamak icin.
     */
    private int $size = 0;

    /**
     * Karsilastirici. 2.12 null-temsil KARARI burada property duzeyinde DEGIL,
     * payload duzeyinde uygulanir: property daima doludur (hot yolda `??`
     * dalindirmamak icin); varsayilan oldugu durumu `__serialize`'da `c`
     * alani EKLENMEREK disa vurulur (Queue/SortedSet ile ayni payload sozlesmesi).
     *
     * @var ComparerInterface
     */
    private ComparerInterface $comparer;

    #endregion fields

    #region ctor

    /**
     * (element, oncelik) ikililerinden kurar. KURULUM heapify ile yapilir —
     * tek tek enqueue'den hizlidir (O(n) vs O(n log n)); .NET ctor paritesi.
     *
     * @param iterable<array{0: TValue, 1: TPriority}>|null $pairs
     * @param ComparerInterface|callable|null              $comparer null =
     *        varsayilan (`Comparer::invariant()`). Callable otomatik
     *        `CallableComparer`'a sarilir (madde 2.11; callable ile kurulan
     *        kuyruk serilestirilemez).
     */
    public function __construct(?iterable $pairs = null, ComparerInterface|callable|null $comparer = null)
    {
        $this->comparer = Comparer::normalize($comparer, Comparer::invariant());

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
     * Ogeyi verilen oncelikle kuyruga ekler. O(log n).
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
     * En dusuk oncelikli ogeyi cikarir ve dondurur. O(log n).
     *
     * @return TValue
     * @throws InvalidOperationException kuyruk bos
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
     * En dusuk oncelikli ogeyi cikarmadan dondurur. O(1).
     *
     * @return TValue
     * @throws InvalidOperationException kuyruk bos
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
     * En dusuk oncelikli ogeyi ve onceligini cikarip referans uzerinden
     * dondurur. O(log n). Sikistirma/cikarma mantiginin TEK kaynagidir
     * (`dequeue` buraya devreder — Queue `tryDequeue` kalibi).
     *
     * @param TValue|null    $element
     * @param TPriority|null $priority
     * @return bool kuyruk bos degilse true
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
     * En dusuk oncelikli ogeyi ve onceligini cikarmadan referans uzerinden
     * dondurur. O(1).
     *
     * @param TValue|null    $element
     * @param TPriority|null $priority
     * @return bool kuyruk bos degilse true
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
     * Cikar-then-ekle: en dusuk oncelikli ogeyi cikarir, verilen ogeyi ekler.
     * En kotu durumda TEK sift-down — ayri `dequeue()` + `enqueue()`'den
     * verimlidir (.NET `DequeueEnqueue` paritesi).
     *
     * @param TValue    $element
     * @param TPriority $priority
     * @return TValue cikarilan (eski) en dusuk oncelikli oge
     * @throws InvalidOperationException kuyruk bos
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
     * Ekle-then-cikar: verilen ogeyi ekler, ardindan en dusuk oncelikli ogeyi
     * cikarip dondurur (.NET `EnqueueDequeue` paritesi).
     *
     * BOS KUYRUKTA EXCEPTION YOK: kuyruk bos ise eklenen oge hemen geri
     * alinir ve kuyruk bos kalir — bu .NET davranisidir (top-K dongusunun
     * sessiz varyanti).
     *
     * @param TValue    $element
     * @param TPriority $priority
     * @return TValue islem sonrasi en dusuk oncelikli oge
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
     * (element, oncelik) ikililerini ekler. Kuyruk BOS ise heapify ile O(n)
     * toplu kurulur; degilse her ikili tek tek enqueue edilir (.NET
     * `EnqueueRange` paritesi).
     *
     * @param iterable<array{0: TValue, 1: TPriority}> $pairs
     * @return void
     */
    #[\Override]
    public function enqueueRange(iterable $pairs): void
    {
        // ATOMISITE (F.21-9b emsali): girdi ONCE dogrulanip yan listeye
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
     * Kuyrugun oncelik karsilastiricisi.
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
     * Kuyruktaki ogelerin sayisi. O(1).
     *
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return $this->size;
    }

    /**
     * Kuyrugu bosaltir. O(1).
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
     * Kuyrugu DEQUEUE SIRASIYLA (oncelik artan) ikili dizisine cevirir;
     * kuyrugu TUKETMEZ.
     *
     * SIRA (PQ-K3): `foreach` / `asEnumerable` / `jsonSerialize` ile birebir
     * ayni siradir (madde 4.2). Eşit oncelikler arasindaki sıra TANIMLI
     * DEGILDIR.
     *
     * MALIYET: O(n log n) — sirali disa-aktarim bir kerelik kapidir; ic islem
     * (enqueue/dequeue) O(log n) kalmaya devam eder.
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
        // Madde 2.3 (Enumerable STATELESS): zincir karsilastirici TASIMAZ.
        // Madde 4.12: sarma DOGRUDAN koleksiyondur; sayim O(1) kanali
        // koleksiyonun kendi Countable kapisindan gecer.
        return new Enumerable($this);
    }

    #endregion conversion

    #region IteratorAggregate

    /**
     * Kuyrugu DEQUEUE SIRASIYLA (oncelik artan) dolasir; kuyrugu TUKETMEZ.
     *
     * DEGER semantigi: foreach yalnizca ONGEYI verir (oncelik dusurulur) —
     * Queue/Stack paritesi. Ikili (element, oncelik) erisimi: `toArray()`.
     *
     * CANLI OKUMA TUZAGI (madde 4.10, Queue/Stack I-2 emsali): govde
     * `$this->elements`'i CANLI okursa tur ici `clear()`/`dequeue()` "Undefined
     * array key" + NULL sizintisi uretir. Cozum: sirali gorunum URETIM aninda
     * alinir (COW takma ad) — mutasyon yoksa sifir kopya, mutasyon aninda tek
     * ayrisma. Sozlesme: tur ici mutasyon bu tura YANSIMAZ, exception YOK.
     *
     * ANAHTAR SEMANTIGI: `yield` deger-tek kullanildigi icin PHP kendi
     * 0..n-1 sayacini verir — `array_keys(toArray())` ile birebir.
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
     * Ebeveyn indeksi: `(index - 1) >> LOG2_ARITY` (.NET `GetParentIndex`).
     */
    private function parentIndex(int $index): int
    {
        return ($index - 1) >> self::LOG2_ARITY;
    }

    /**
     * Ilk cocuk indeksi: `(index << LOG2_ARITY) + 1` (.NET `GetFirstChildIndex`).
     */
    private function firstChildIndex(int $index): int
    {
        return ($index << self::LOG2_ARITY) + 1;
    }

    /**
     * Sırasiz listeyi heap'e cevirir (Floyd). Yapraklar zaten 1-ogeli heap'tir;
     * cocuklu son dugumden geriye dogru MoveDown kosulur. O(n).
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
     * Node'u agacın yukarisina tasir (heap duzenini kurar). $nodeIndex
     * konumundaki node'un DEGERI parametre degil, dizide durur; govde onu
     * yerel alir ve yolun sonunda bir kez yazar (.NET `MoveUp` kalibi).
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
     * Diger bir degisle: kok dugumunu cikarir. Son node kok'e tasinir ve
     * asagiya suzulur. O(log n).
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
     * Verilen degeri $nodeIndex'ten agacın asagisina suzuldurur. Her adimda
     * cocuklarin minimumu bulunur; min node'dan kucukse bir yukari kaydirilir.
     * Node en sonda bir kez yazilir (.NET `MoveDown` kalibi).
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
     * Payload: surum etiketi + canli (element, oncelik) ikilileri.
     *
     * Madde 3.4'un ruhu (ic durum serilestirilmez, kurulumda yeniden uretilir):
     * heap DIZILIMI ve `size` payload'a GIRMEZ — `d` dequeue sirasiyla
     * (oncelik artan) yazilir, kurulum `heapify` ile yapiyi yeniden kurar.
     * Boylece payload deterministiktir (ayni icerik = ayni payload) ve ic
     * temsil semasi disariya sizmaz.
     *
     * Madde 3.6: format versiyon etiketi (`v`) ZORUNLU.
     * Madde 3.9: varsayilan karsilastirici payload'a GIRMEZ; ozel comparer
     * `c` dalindadir (callable ile kurulan kuyruk serilestirilemez —
     * `CallableComparer::__serialize()` NotSupportedException atar).
     *
     * @return array{v: int, d: list<array{0: TValue, 1: TPriority}>, c?: ComparerInterface}
     */
    public function __serialize(): array
    {
        $payload = [
            'v' => self::SERIALIZATION_VERSION,
            'd' => $this->toArray(),
        ];

        if ($this->comparer !== Comparer::invariant()) {
            $payload['c'] = $this->comparer;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $data
     * @return void
     * @throws InvalidArgumentException $data beklenen semaya uymuyorsa veya
     *         format surumu taninmiyorsa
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
        // Madde 3.9: 'c' alani varsa ComparerInterface olmali.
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
            : Comparer::invariant();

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
     * JSON ciktisi = `toArray()` ile ayni sira: dequeue sirasi (oncelik artan),
     * `[element, priority]` ikilileri.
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
