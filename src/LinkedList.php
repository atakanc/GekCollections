<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\GeneratorIterator;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Utils\LinkedListNode;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * Cift baglantili dugum listesi (halka).
 *
 * Iterasyon CANLIDIR (madde 4.10 revizyonu): foreach, halkadaki o anki
 * dugumleri gezer; tur ici mutasyon exception uretmez ve gezinmeyi bozmaz.
 * Tur ici `remove`, silinen dugumun baglanti referanslarini korudugu icin
 * tur silinen dugumun uzerinden TAMAMLANIR (F.21-2 S5 tamiri). Sonsuz tur
 * riski kullanicinin sorumlulugundadir.
 *
 * `clone` derin kopya degildir ama halka butunlugunu korur (madde 11):
 * dugumler degerleriyle yeni bir halkaya kopyalanir, dugum nesneleri
 * PAYLASILMAZ; eleman nesneleri referans olarak tasinir.
 *
 * @template TValue
 *
 * @implements CollectionInterface<TValue>
 * @implements IteratorAggregate<int, TValue>
 */
class LinkedList implements CollectionInterface, IteratorAggregate, JsonSerializable
{
    /**
     * Serileştirme formatı sürümü (madde 3.6). `v` etiketi olmayan veya
     * farklı sürüm taşıyan payload'lar BİLİNÇLİ olarak okunmaz.
     */
    private const SERIALIZATION_VERSION = 1;

    #region fields

    /** @var LinkedListNode<TValue>|null */
    protected ?LinkedListNode $head = null;

    protected int $count = 0;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TValue>|null $collection
     *
     * Madde 2.10: ctor karsilastirici ALMAZ. LinkedList'in esitlik
     * semantigi yapisal degildir; `contains`/`find`/`remove` varsayilan
     * `EqualityComparer::Default()` kullanir (`EquatableInterface` uyelerine
     * saygilidir — F.18 Q-4=B1). Ozel esitlik OPERASYONEL bir ihtiyactir:
 * `$ll->asEnumerable()->containsItem($v, $myEq)`.
     */
    public function __construct(?iterable $collection = null)
    {
        if ($collection !== null) {
            foreach ($collection as $item) {
                $this->addLast($item);
            }
        }
    }

    #endregion ctor

    #region properties

    /**
     * @return LinkedListNode<TValue>|null
     */
    public function getFirst(): ?LinkedListNode
    {
        return $this->head;
    }

    /**
     * @return LinkedListNode<TValue>|null
     */
    public function getLast(): ?LinkedListNode
    {
        return $this->head?->prev;
    }

    #endregion properties

    #region methods

    /**
     * @param LinkedListNode<TValue> $node
     * @param TValue $value
     * @return LinkedListNode<TValue>
     */
    public function addAfter(LinkedListNode $node, mixed $value): LinkedListNode
    {
        $this->validateNode($node);
        $result = new LinkedListNode($value);
        $this->internalInsertNodeBefore($node->next, $result);
        return $result;
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @param LinkedListNode<TValue> $newNode
     */
    public function addAfterNode(LinkedListNode $node, LinkedListNode $newNode): void
    {
        $this->validateNode($node);
        $this->validateNewNode($newNode);
        $this->internalInsertNodeBefore($node->next, $newNode);
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @param TValue $value
     * @return LinkedListNode<TValue>
     */
    public function addBefore(LinkedListNode $node, mixed $value): LinkedListNode
    {
        $this->validateNode($node);
        $result = new LinkedListNode($value);
        $this->internalInsertNodeBefore($node, $result);
        if ($node === $this->head) {
            $this->head = $result;
        }
        return $result;
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @param LinkedListNode<TValue> $newNode
     */
    public function addBeforeNode(LinkedListNode $node, LinkedListNode $newNode): void
    {
        $this->validateNode($node);
        $this->validateNewNode($newNode);
        $this->internalInsertNodeBefore($node, $newNode);
        if ($node === $this->head) {
            $this->head = $newNode;
        }
    }

    /**
     * @param TValue $value
     * @return LinkedListNode<TValue>
     */
    public function addFirst(mixed $value): LinkedListNode
    {
        $result = new LinkedListNode($value);
        if ($this->head === null) {
            $this->internalInsertNodeToEmptyList($result);
        } else {
            $this->internalInsertNodeBefore($this->head, $result);
            $this->head = $result;
        }
        return $result;
    }

    /**
     * @param LinkedListNode<TValue> $node
     */
    public function addFirstNode(LinkedListNode $node): void
    {
        $this->validateNewNode($node);
        if ($this->head === null) {
            $this->internalInsertNodeToEmptyList($node);
        } else {
            $this->internalInsertNodeBefore($this->head, $node);
            $this->head = $node;
        }
    }

    /**
     * @param TValue $value
     * @return LinkedListNode<TValue>
     */
    public function addLast(mixed $value): LinkedListNode
    {
        $result = new LinkedListNode($value);
        if ($this->head === null) {
            $this->internalInsertNodeToEmptyList($result);
        } else {
            $this->internalInsertNodeBefore($this->head, $result);
        }
        return $result;
    }

    /**
     * @param LinkedListNode<TValue> $node
     */
    public function addLastNode(LinkedListNode $node): void
    {
        $this->validateNewNode($node);
        if ($this->head === null) {
            $this->internalInsertNodeToEmptyList($node);
        } else {
            $this->internalInsertNodeBefore($this->head, $node);
        }
    }

    /**
     * Ilk eslesen dugumu bulur (.NET `LinkedList<T>.Find(T)` — deger
     * temelli; ArrayList'in predicate tabanli `find`'indan farklidir,
     * madde 10.31 tablosuna yazilir).
     *
     * @return LinkedListNode<TValue>|null
     */
    public function find(mixed $value): ?LinkedListNode
    {
        $node = $this->head;
        if ($node !== null) {
            // Madde 2.10: yapisal comparer yok — default esitlik.
            // `EquatableInterface` uyeleri default ile saygi gorur.
            $cmp = EqualityComparer::Default();
            do {
                if ($cmp->equalsObjects($node->value, $value)) {
                    return $node;
                }
                $node = $node->next;
            } while ($node !== $this->head);
        }
        return null;
    }

    /**
     * Son eslesen dugumu bulur (.NET `LinkedList<T>.FindLast(T)`).
     *
     * @return LinkedListNode<TValue>|null
     */
    public function findLast(mixed $value): ?LinkedListNode
    {
        if ($this->head === null) {
            return null;
        }
        $last = $this->head->prev;
        $node = $last;
        if ($node !== null) {
            // Madde 2.10: find ile ayni gerekce (tek dal, default esitlik).
            $cmp = EqualityComparer::Default();
            do {
                if ($cmp->equalsObjects($node->value, $value)) {
                    return $node;
                }
                $node = $node->prev;
            } while ($node !== $last);
        }
        return null;
    }

    /**
     * @param LinkedListNode<TValue> $node
     */
    public function removeNode(LinkedListNode $node): void
    {
        $this->validateNode($node);
        $this->internalRemoveNode($node);
    }

    /**
     * @return void
     * @throws InvalidOperationException Liste boşsa.
     */
    public function removeFirst(): void
    {
        if ($this->head === null) {
            throw new InvalidOperationException('Cannot remove from an empty list.');
        }
        $this->internalRemoveNode($this->head);
    }

    /**
     * @return void
     * @throws InvalidOperationException Liste boşsa.
     */
    public function removeLast(): void
    {
        if ($this->head === null) {
            throw new InvalidOperationException('Cannot remove from an empty list.');
        }
        $this->internalRemoveNode($this->head->prev);
    }

    /**
     * @param (callable(TValue, mixed): bool)|null $fn
     */
    public function any(?callable $fn = null): bool
    {
        if ($fn === null) {
            return $this->head !== null;
        }
        return $this->asEnumerable()->any($fn);
    }

    /**
     * @param (callable(TValue, int, self<TValue>): void) $fn
     */
    public function forEach(callable $fn): void
    {
        foreach ($this as $k => $item) {
            $fn($item, $k, $this);
        }
    }

    #endregion methods

    #region overrides

    /**
     * Ogeleri ters sirada veren bir sonuc akisi uretir (.NET
     * `Enumerable.Reverse` karsiligi). ArrayList'in in-place
     * `reverse(): void` metoduyla ayni ad tasiyamazdi (iki farkli semantik,
     * ayni ad = kargasalik); F.21-2 rename, alias YOK.
     *
     * @return EnumerableInterface<TValue>
     */
    public function reversed(): EnumerableInterface
    {
        // F.22 E-2 (madde 4.12): closure uretici + CANLI sayim (SortedSet
        // `reverse` `486e13a` emsali) — `LinkedListIterator` sinifi silindi.
        // Halka sondan-basa canli gezilir; bitis kontrolu uretim anindaki
        // BASLANGIC dugumu referansina baglidir (F.21-2 I-3 — tur sirasinda
        // ilk/son dugum silinse bile halka bir kez dolanip dogru sekilde biter).
        // F.27-G6c-3b-5: ctor countFn parametresi kalkti; sayim O(1) kanali
        // GeneratorIterator'in canli sayim closure'unde (kapi 1 findCount).
        return new Enumerable(new GeneratorIterator(
            function (): \Iterator {
                $start = $this->head?->prev; // getLast
                if ($start === null) {
                    return;
                }
                $node = $start;
                $i = $this->count - 1;
                do {
                    yield $i => $node->value;
                    $node = $node->prev;
                    $i--;
                } while ($node !== $start && $node !== null);
            },
            fn(): int => $this->count
        ));
    }

    /**
     * @return int
     */
    #[\Override]
    public function count(): int
    {
        return $this->count;
    }

    /**
     * @param bool $useKeys
     * @return array<array-key, TValue>
     */
    #[\Override]
    public function toArray(bool $useKeys = false): array
    {
        return iterator_to_array($this, $useKeys);
    }

    #endregion overrides

    #region CollectionInterface

    /**
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        // Madde 2.3 (Enumerable STATELESS): zincir karsilastirici TASIMAZ.
        // Ozel esitlik/siralama gereken operasyon bunu per-call parametre ile alir;
        // koleksiyonun kendi karsilastiricisi gerekiyorsa acikca gecirilir:
        //   $set->asEnumerable()->distinct($set->getComparer())
        return new Enumerable($this);
    }

    /**
     * @param TValue $item
     * @return void
     */
    #[\Override]
    public function add(mixed $item): void
    {
        $this->addLast($item);
    }

    /**
     * @param iterable<TValue> $items
     * @return void
     */
    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $item) {
            $this->addLast($item);
        }
    }

    /**
     * Tum dugumleri listeden ayirir.
     *
     * O(n): her dugumden `list` pointer'i temizlenir — ayrilan dugumun
     * `addXxxNode` ile baska listeye eklenmeye calisilmasi artik "already
     * attached" degil, serbest dugum anlamina gelir. O(1) kopya-birakma
     * bilincli olarak secilmedi (F.21-2 P-2).
     *
     * @return void
     */
    #[\Override]
    public function clear(): void
    {
        $current = $this->head;
        if ($current !== null) {
            do {
                $next = $current->next;
                $current->detach();
                $current = $next;
            } while ($current !== $this->head);
        }
        $this->head = null;
        $this->count = 0;
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        return $this->find($item) !== null;
    }

    /**
     * @param TValue $item
     * @return bool
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        $node = $this->find($item);
        if ($node !== null) {
            $this->internalRemoveNode($node);
            return true;
        }
        return false;
    }

    #endregion CollectionInterface

    #region IteratorAggregate

    /**
     * Retrieve an external iterator
     * @link https://php.net/manual/en/iteratoraggregate.getiterator.php
     * @return Traversable<int, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        // F.22 E-2 (madde 4.12): uretici govde koleksiyonda —
        // `LinkedListIterator` sinifi silindi. Iterasyon CANLIDIR (madde 4.10
        // revizyonu): govde halkadaki dugumleri canli tarar; bitis kontrolu
        // `getFirst()` cagrisina degil, uretim anindaki BASLANGIC dugumu
        // referansina baglidir (F.21-2 I-3). Tur ici `remove`, silinen dugumun
        // baglanti referanslarini korudugu icin (detach: next/prev kalir) tur
        // silinen dugumun uzerinden TAMAMLANIR (F.21-2 S5). Sonsuz tur riski
        // kullanicinin sorumlulugundadir (tur ici addLast gorunur).
        //
        // BILINCLI YUZEY KAYBI (kullanici karari 26.10): eski
        // LinkedListIterator'in Countable/ReversedCopyInterface yuzleri
        // generator ile yapisal dustu; sayim koleksiyonun canli count()
        // uzerinden (countFn), ters akis `reversed()` karsilar.
        $start = $this->head;
        if ($start === null) {
            return;
        }
        $node = $start;
        $i = 0;
        do {
            yield $i => $node->value;
            $node = $node->next;
            $i++;
        } while ($node !== $start && $node !== null);
    }

    #endregion IteratorAggregate

    #region utils

    /**
     * @param LinkedListNode<TValue> $node
     * @return void
     * @throws InvalidOperationException
     */
    protected function validateNode(LinkedListNode $node): void
    {
        if ($node->list !== $this) {
            throw new InvalidOperationException('The node belongs to a different list instance.');
        }
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @return void
     * @throws InvalidOperationException
     */
    protected function validateNewNode(LinkedListNode $node): void
    {
        if ($node->list !== null) {
            throw new InvalidOperationException('The node is already attached to a list.');
        }
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @param LinkedListNode<TValue> $newNode
     * @return void
     */
    protected function internalInsertNodeBefore(LinkedListNode $node, LinkedListNode $newNode): void
    {
        $prev = $node->prev;
        $prev->link($prev->prev, $newNode, $this);
        $newNode->link($prev, $node, $this);
        $node->link($newNode, $node->next, $this);
        $this->count++;
    }

    /**
     * @param LinkedListNode<TValue> $newNode
     * @return void
     */
    protected function internalInsertNodeToEmptyList(LinkedListNode $newNode): void
    {
        assert($this->head === null && $this->count === 0, "Bu metot çağrıldığında LinkedList boş olmalıdır!");
        $newNode->link($newNode, $newNode, $this);
        $this->head = $newNode;
        $this->count++;
    }

    /**
     * @param LinkedListNode<TValue> $node
     * @return void
     */
    protected function internalRemoveNode(LinkedListNode $node): void
    {
        assert($node->list === $this, "Düğüm başka bir listeden siliniyor!");
        assert($this->head !== null, "Bu yöntem boş listede çağrılmamalıdır!");
        if ($node->next === $node) {
            assert($this->count === 1 && $this->head === $node, "bu sadece bir düğüm içeren bir liste için geçerli olmalıdır.");
            $this->head = null;
        } else {
            $prev = $node->prev;
            $next = $node->next;
            if ($prev === $next) {
                // 2 dugumlu halka: prev ve next ayni nesne — tek hedef
                // kendi kendine baglanmaktir (iki link yazisi cakisir).
                $prev->link($prev, $prev, $this);
            } else {
                $prev->link($prev->prev, $next, $this);
                $next->link($prev, $next->next, $this);
            }
            if ($this->head === $node) {
                $this->head = $next;
            }
        }
        // detach: next/prev KORUNUR — canli iterasyon silinen dugumun
        // uzerinden yoluna devam eder (madde 4.10 revizyonu, F.21-2 S5).
        $node->detach();
        $this->count--;
    }

    #endregion utils

    #region JsonSerializable

    /**
     * Specify data which should be serialized to JSON
     * @link https://php.net/manual/en/jsonserializable.jsonserialize.php
     * @return mixed data which can be serialized by <b>json_encode</b>,
     * which is a value of any type other than a resource.
     * @since 5.4
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    #endregion JsonSerializable

    #region Serialization

    /**
     * Madde 3.2/3.4/3.6: payload `['v' => surum, 'd' => deger listesi]`.
     * Dugum nesneleri serilestirilmez; yalnizca degerler, erisim sirasiyla
     * yazilir.
     *
     * Madde 3.1: PHP `Serializable` arayuzu ve `serialize()`/`unserialize()`
     * metotlari KALDIRILDI (F.21-2; ArrayList `e244c86` kalibi). Tek giris/
     * cikis kapisi `__serialize`/`__unserialize`.
     *
     * @return array{v: int, d: list<TValue>}
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __serialize(): array
    {
        return [
            'v' => self::SERIALIZATION_VERSION,
            'd' => $this->toArray(),
        ];
    }

    /**
     * Madde 3.8: payload dogrulamasi ZORUNLU. Eski hali `isset` kontroluyle
     * bozuk payload'i SESSIZ bos liste ceviriyordu (veri kaybi sinifi);
     * simdi kutuphane istisnasi firlatilir.
     *
     * @param array<string, mixed> $data
     * @return void
     * @throws InvalidArgumentException $data beklenen semaya uymuyorsa veya
     *         format surumu taninmiyorsa
     * @since 7.4
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __unserialize(array $data): void
    {
        if (!isset($data['v'], $data['d']) || !is_array($data['d'])) {
            throw new InvalidArgumentException(
                'Invalid serialized LinkedList payload: expected ["v" => int, "d" => array].'
            );
        }
        if ($data['v'] !== self::SERIALIZATION_VERSION) {
            throw new InvalidArgumentException(
                sprintf(
                    'Unsupported serialized LinkedList format version: %s (expected %d).',
                    var_export($data['v'], true),
                    self::SERIALIZATION_VERSION
                )
            );
        }
        foreach ($data['d'] as $item) {
            $this->addLast($item);
        }
    }

    #endregion Serialization

    #region Clone

    /**
     * Madde 11: halka butunlugunu koruyan kopya. PHP sig kopyada klonun
     * `head`'i orijinalle ayni dugumleri paylasir ve dugumlerin `list`
     * pointer'i orijinalde kalirdi — klon mutasyonu orijinalin halkasini
     * bozardi (F.21-2 C-1 kaniti). Degerler yeni dugumlere tasinir; ELEMAN
     * nesneleri referans olarak tasinir (derin kopya yok).
     *
     * Maliyet O(n) — dokumanda beyanli.
     */
    public function __clone(): void
    {
        $srcHead = $this->head;
        if ($srcHead === null) {
            return;
        }
        // Sig kopyanin paylastigi halkayi birak; degerlerden TAZE halka kur.
        // Head/count sifirlanip addLast kullanilir: link invariantlarinin tek
        // sahibi internalInsert* oldugu icin klon ayni kalibi yeniden yazmaz
        // (ve paylasilan dugumlere dokunmaz).
        $this->head = null;
        $this->count = 0;
        $src = $srcHead;
        do {
            $this->addLast($src->value);
            $src = $src->next;
        } while ($src !== $srcHead);
    }

    #endregion Clone
}
