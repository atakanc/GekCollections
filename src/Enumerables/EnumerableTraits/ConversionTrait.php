<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\CollectionType;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\HashSet;
use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\Enumerables\Contracts\LookupInterface;
use Gek\Collections\Enumerables\Iterators\Lookup;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Enumerables\KeyConflict;
use Gek\Collections\LinkedList;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\OrderedSet;
use Gek\Collections\Queue;
use Gek\Collections\SortedDictionary;
use Gek\Collections\SortedSet;
use Gek\Collections\Stack;

/**
 * Donusum/terminal (conversion) operatorleri (F.27-G6c-3d-4 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT (sozlesme dogru + test
 * kilidi) govdelerin birebir tasimasidir; kopya yalniz trait siniri referansi.
 *
 * G6c-1 SOZLESMELERI: toArray/toDictionary KeyConflict (varsayilan Throw;
 * gecersiz anahtar tipinde yonlendirme mesajli InvalidOperationException);
 * toGroupedArray/toGroupedDictionary'de cakisma politikasi YOKTUR (biriktirme
 * beklenen davranis, K5). toCollection hedef-koleksiyonun kendi kurali (TC1).
 * Ana motor anahtar-korumasi yalniz toArray(true) bayragina baglidir.
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait ConversionTrait
{
    /**
     * Bir \Gek\Collections\Enumerables\Enumerable den bir dizi oluşturur.
     *
     * @param bool $preserveKeys
     * @return array<array-key, TValue>
     * @throws \TypeError
     */
    #[\Override]
    public function toArray(bool $preserveKeys = false, KeyConflict $onConflict = KeyConflict::Throw): array
    {
        if (!$preserveKeys) {
            return iterator_to_array($this->toIterator(), false);
        }
        // F.27-G6c sozlesme gocui: ESKI `iterator_to_array(..., true)` duplicate
        // anahtari SESSIZ yutuyordu (PHP native son-kazanc). Sessiz veri kaybi
        // yasak (2.5/2.7 emsali) — cakisma artik $onConflict politikasiyla
        // cozulur, varsayilan THROW.
        $result = [];
        foreach ($this->toIterator() as $key => $value) {
            // PHP dizi anahtari yalniz int|string tasir. Gecersiz tipte
            // (object/float/null/bool) PHP'nin ham hatasi/koersiyonu beklenmez;
            // yonlendirme mesajli InvalidOperationException atar (uc politikada
            // AYNI mesaj — kopya sozlesmesi). Float koersiyonu da buraya duser:
            // sessiz float->int veri kaybi yerine fail-fast.
            if (!is_int($key) && !is_string($key)) {
                throw new InvalidOperationException(
                    'toArray(true) requires int|string keys; got ' . get_debug_type($key)
                    . '. Use toDictionary() or toHashSet() for arbitrary keys.'
                );
            }
            // array_key_exists: null-degerli anahtar "yok" sayilmaz (4.4 emsali).
            if (array_key_exists($key, $result)) {
                if ($onConflict === KeyConflict::Throw) {
                    throw new InvalidOperationException(
                        'An item with the key ' . (is_int($key) ? (string) $key : "'{$key}'")
                        . ' already exists. Choose a KeyConflict policy to resolve the conflict.'
                    );
                }
                if ($onConflict === KeyConflict::FirstWins) {
                    continue;
                }
                // LastWins: ESKI sessiz son-kazanc davranisinin acik hali.
            }
            $result[$key] = $value;
        }
        return $result;
    }

    /**
     * Belirli bir anahtar seçici işlevine, bir karşılaştırıcıya ve bir öğe seçici işlevine göre bir \Gek\Collections\Enumerables\Enumerable öğesinden bir Dictionary oluşturur .
     *
     * @template TKey
     * @template TValue2
     * @param (callable(TValue, mixed): TKey)|null $keySelector
     * @param (callable(TValue, mixed): TValue2)|null $elementSelector
     * @param EqualityComparerInterface|null $comparer
     * @return Dictionary<TKey, TValue2>
     * @throws InvalidOperationException
     */
    #[\Override]
    public function toDictionary(?callable $keySelector = null, ?callable $elementSelector = null, ?EqualityComparerInterface $comparer = null, KeyConflict $onConflict = KeyConflict::Throw): Dictionary
    {
        $d = new Dictionary(comparer: $comparer);
        foreach ($this->toIterator() as $k => $v) {
            // 2.28 m1: selector YALNIZCA ($value, $key) alir; ESKI 3. arguman
            // ($this/akis) kaldirildi.
            $key = $keySelector !== null ? $keySelector($v, $k) : $k;
            $value = $elementSelector !== null ? $elementSelector($v, $k) : $v;
            // NULL ANAHTAR: addKeyValueWithConflict D3 ile HER ZAMAN atar
            // ("Key must not be null.") — politikadan bagimsiz (kopyanin
            // "Duplicate key" yanlis mesaji alinmadi, kullanici karari 14.11).
            // B2: TEK-PROBE ekleme — "dene, olmazsa politikaya sor" deseti yok.
            $d->addKeyValueWithConflict($key, $value, $onConflict);
        }
        return $d;
    }

    /**
     * Benzersiz degerlerden kume uretir (terminal). F.27-G6c-2a (K1).
     *
     * toCollection(CollectionType::HashSet) ile AYNI motor kapisi
     * (toIterator) uzerinden calisir - paritenin yapisal garantisi;
     * ham-generator ikinci-tuketim throw paritesi de boylece korunur
     * (kopyanin $this->iterable dogrudan kullanimi yerine bilincli
     * sapma: ana repda terminal kapisi toIterator'dir).
     *
     * @param EqualityComparerInterface|null $equalityComparer
     * @return HashSet<TValue>
     */
    #[\Override]
    public function toHashSet(?EqualityComparerInterface $equalityComparer = null): SetInterface
    {
        return new HashSet($this->toIterator(), $equalityComparer);
    }

    /**
     * Akistan degerleri koruyan bir liste uretir (anahtarlar DUSER).
     *
     * @return ArrayList<TValue>
     */
    #[\Override]
    public function toList(): ListInterface
    {
        return new ArrayList($this->toIterator());
    }

    /**
     * Istenen koleksiyon tipini uretir (madde 2.17, F.25).
     *
     * @param CollectionType $type
     * @param array{comparer?: ComparerInterface|callable, equalityComparer?: EqualityComparerInterface}|null $options
     * @return ($type is CollectionType::ArrayList ? ArrayList<TValue>
     *     : ($type is CollectionType::LinkedList ? LinkedList<TValue>
     *     : ($type is CollectionType::Stack ? Stack<TValue>
     *     : ($type is CollectionType::Queue ? Queue<TValue>
     *     : ($type is CollectionType::HashSet ? HashSet<TValue>
     *     : ($type is CollectionType::OrderedSet ? OrderedSet<TValue>
     *     : ($type is CollectionType::SortedSet ? SortedSet<TValue>
     *     : ($type is CollectionType::Dictionary ? Dictionary<array-key, TValue>
     *     : ($type is CollectionType::OrderedDictionary ? OrderedDictionary<array-key, TValue>
     *     : ($type is CollectionType::SortedDictionary ? SortedDictionary<array-key, TValue>
     *     : CollectionInterface<TValue>))))))))))
     * @throws InvalidArgumentException
     */
    #[\Override]
    public function toCollection(CollectionType $type, ?array $options = null): CollectionInterface
    {
        $comparer = null;
        $equalityComparer = null;
        if ($options !== null) {
            foreach ($options as $key => $value) {
                if ($key === 'comparer') {
                    if (!$type->acceptsComparer()) {
                        throw new InvalidArgumentException(
                            "Option 'comparer' is not supported by collection type '{$type->value}'.",
                            0,
                            null,
                            'options'
                        );
                    }
                    $comparer = $value;
                } elseif ($key === 'equalityComparer') {
                    if (!$type->acceptsEqualityComparer()) {
                        throw new InvalidArgumentException(
                            "Option 'equalityComparer' is not supported by collection type '{$type->value}'.",
                            0,
                            null,
                            'options'
                        );
                    }
                    $equalityComparer = $value;
                } else {
                    throw new InvalidArgumentException(
                        "Unknown option key '{$key}' for toCollection().",
                        0,
                        null,
                        'options'
                    );
                }
            }
        }

        $items = $this->toIterator();

        return match ($type) {
            CollectionType::ArrayList => new ArrayList($items),
            CollectionType::LinkedList => new LinkedList($items),
            CollectionType::Stack => new Stack($items),
            CollectionType::Queue => new Queue($items),
            CollectionType::HashSet => new HashSet($items, $equalityComparer),
            CollectionType::OrderedSet => new OrderedSet($items, $equalityComparer),
            CollectionType::SortedSet => new SortedSet($items, $comparer),
            CollectionType::Dictionary => new Dictionary($items, $equalityComparer),
            CollectionType::OrderedDictionary => new OrderedDictionary($items, $equalityComparer),
            CollectionType::SortedDictionary => new SortedDictionary($items, $comparer),
        };
    }

    /**
     * @template TKey of array-key
     * @template TItem
     * @param (callable(TValue, mixed): TKey) $groupKeySelectorFn
     * @param (callable(TValue, mixed): TItem)|null $itemSelectorFn
     * @return array<TKey, list<TItem|TValue>>
     */
    #[\Override]
    public function toGroupedArray(callable $groupKeySelectorFn, ?callable $itemSelectorFn = null): array
    {
        $res = [];
        foreach ($this->toIterator() as $k => $v) {
            // 2.28 m1: selector'lar YALNIZCA ($value, $key) alir.
            $gKey = $groupKeySelectorFn($v, $k);
            if (!array_key_exists($gKey, $res)) {
                $res[$gKey] = [];
            }
            $res[$gKey][] = $itemSelectorFn !== null ?
                $itemSelectorFn($v, $k) :
                $v;
        }
        return $res;
    }

    /**
     * @template TKey
     * @template TItem
     * @param (callable(TValue, mixed): TKey) $groupKeySelectorFn
     * @param (callable(TValue, mixed): TItem)|null $itemSelectorFn
     * @return Dictionary<TKey, ArrayList<TItem|TValue>>
     */
    #[\Override]
    public function toGroupedDictionary(callable $groupKeySelectorFn, ?callable $itemSelectorFn = null): Dictionary
    {
        $res = new Dictionary();
        foreach ($this->toIterator() as $k => $v) {
            // 2.28 m1: selector'lar YALNIZCA ($value, $key) alir.
            $gKey = $groupKeySelectorFn($v, $k);
            // CAKISMA POLITIKASI YOKTUR: ayni anahtara biriktirme beklenen
            // davranistir. B2: tryGetValue TEK probe — grup VARSA (pratikte
            // cogunluk) tek hash odenir; YOKSA liste kurulur ve eklenir.
            // (ESKI desette containsKey + addKeyValue + offsetGet = 3 hash;
            //  A/B'de FirstWins-her-zaman varyanti da olculdu: `new ArrayList`
            //  her ogede tahsis edildigi icin 45,8→53,6 ms GERILEME — bu
            //  kalip o tuzaqa dusmez: tahsis yalniz yeni grupta.)
            if (!$res->tryGetValue($gKey, $list)) {
                $list = new ArrayList();
                $res->addKeyValue($gKey, $list);
            }
            $list->add($itemSelectorFn !== null ?
                $itemSelectorFn($v, $k) :
                $v);
        }
        return $res;
    }

    /**
     * Anahtar basina oge listeleri uretir (terminal). F.27-G6c-2a (K8).
     *
     * Lookup::Create hemen-inen terminali; elementSelector null OLDUGU
     * GIBI gecirilir - Create `?callable` kabul eder ve null dalinda
     * OGE'NIN KENDISINI ekler (kopya hizasi).
     *
     * @template TKey
     * @template TElement = TValue
     * @param (callable(TValue, mixed): TKey) $keySelector
     * @param (callable(TValue, mixed): TElement)|null $elementSelector
     * @param EqualityComparerInterface|null $equalityComparer
     * @return LookupInterface<TKey, TElement>
     */
    #[\Override]
    public function toLookup(
        callable $keySelector,
        ?callable $elementSelector = null,
        ?EqualityComparerInterface $equalityComparer = null
    ): LookupInterface {
        return Lookup::Create(
            $this->toIterator(),
            $keySelector,
            $elementSelector,
            $equalityComparer
        );
    }
}
