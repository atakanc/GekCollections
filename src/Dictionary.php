<?php

namespace Gek\Collections;

use ArrayIterator;
use Countable;
use Exception;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\ListInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Utils\CollectionTrait;
use Gek\Collections\Iterators\DictionaryIterator;
use Gek\Collections\Utils\DictionaryInsertionBehavior;
use Gek\Collections\Utils\HashHelpers;
use Gek\Collections\Utils\KeyValuePair;
use Gek\Collections\Utils\NullRef;
use Gek\Collections\Exceptions\GekCollectionsException;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Iterator;
use IteratorAggregate;
use Traversable;

/**
 * Anahtar/deger esli koleksiyon. PHP array'inin (`array<TKey, TValue>`)
 * esitlik-karsilastirici destekli, kova-tabanli karsiligi.
 *
 * Generic akis: `new Dictionary(['a' => 1])` PHPStan tarafindan
 * `Dictionary<string, int>` olarak cozulur; `getValues()` =>
 * `EnumerableInterface<int>`, `getKeys()` => `EnumerableInterface<string>`.
 *
 * @template TKey   Anahtarin turu.
 * @template TValue Degerin turu.
 *
 * @implements DictionaryInterface<TKey, TValue>
 * @implements IteratorAggregate<TKey, TValue>
 */
class Dictionary implements DictionaryInterface, IteratorAggregate
{

    use CollectionTrait;

    protected const StartOfFreeList = -3;

    #region fields

    /** @var array<int, int>|null */
    protected ?array $_buckets = null;

    /**
     * @var array<int, array{h: int, n: int, k: TKey|null, v: TValue|null}>|null
     * @internal
     */
    public ?array $_entries = null;

    /**
     * @var int
     * @internal
     */
    public int $_count = 0;

    protected int $_freeList = 0;

    protected int $_freeCount = 0;

    protected ?EqualityComparerInterface $_comparer = null;

    /**
     * @var EnumerableInterface<mixed>|null
     * Not: DictionaryIterator 3 modda calisir (Normal/OnlyKeys/OnlyValues);
     * deger tipi runtime moduna bagli. Statik olarak `mixed` en dogru.
     */
    protected ?EnumerableInterface $_keys = null;

    /**
     * @var EnumerableInterface<mixed>|null
     * Not: DictionaryIterator 3 modda calisir (Normal/OnlyKeys/OnlyValues);
     * deger tipi runtime moduna bagli. Statik olarak `mixed` en dogru.
     */
    protected ?EnumerableInterface $_values = null;

    #endregion fields

    #region ctor


    /**
     * @param iterable<TKey, TValue>|null $enumerable
     * @param int|null                    $capacity
     * @param EqualityComparerInterface|null $comparer
     * @throws GekCollectionsException
     */
    public function __construct(?iterable $enumerable = null, ?int $capacity = null, ?EqualityComparerInterface $comparer = null)
    {
        if ($capacity === null) {
            $capacity = 0;
            if ($enumerable !== null && $enumerable instanceof Countable) {
                $capacity = $enumerable->count();
            }else{
                $capacity = 7;
            }
        }

        if ($capacity > 0) {
            $this->initialize($capacity);
        }

        if ($comparer !== null && $comparer != EqualityComparer::Default()) {
            $this->_comparer = $comparer;
        }

        if ($enumerable !== null) {
            $this->addRange($enumerable);
        }

    }

    #endregion ctor

    #region DictionaryInterface

    /**
     * @return EqualityComparerInterface
     */
    public function getComparer(): EqualityComparerInterface
    {
        return $this->_comparer ?? EqualityComparer::Default();
    }

    #[\Override]
    public function count(): int
    {
        return $this->_count - $this->_freeCount;
    }

    /**
     * Sozlukteki anahtarlari tembel (lazy) bir akis olarak dondurur.
     *
     * @return EnumerableInterface<TKey>
     */
    #[\Override]
    public function getKeys():EnumerableInterface{
        if($this->_keys === null){
            $this->_keys = new Enumerable(new DictionaryIterator($this,DictionaryIterator::OnlyKeys));
        }
        return $this->_keys;
    }

    /**
     * Sozlukteki degerleri tembel (lazy) bir akis olarak dondurur.
     *
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function getValues():EnumerableInterface{
        if($this->_values === null){
            $this->_values = new Enumerable(new DictionaryIterator($this,DictionaryIterator::OnlyValues));
        }
        return $this->_values;
    }


    /**
     * Degerler uzerinde LINQ akisi baslatir (`asEnumerable()` sozlesmesi
     * degerleri sayar; anahtarlara `getKeys()` veya `getIterator()` ile
     * erisilir).
     *
     * @return EnumerableInterface<TValue>
     * @throws Exception
     */
    #[\Override]
    public function asEnumerable(): EnumerableInterface
    {
        // Davranis AYNEN korunur: eskiden `new Enumerable($this->getIterator())`
        // idi (DictionaryIterator::Normal). Yalnizca donus tipi PHPDoc olarak
        // zenginlestirildi; icerik degisti ise testler kirilir.
        return new Enumerable($this->getIterator());
    }

    #[\Override]
    public function add(mixed $item): void
    {
        if ($item instanceof KeyValuePair) {
            $this->addKeyValue($item->getKey(), $item->getValue());
            return;
        }
        throw new InvalidArgumentException('Item must be a KeyValuePair.', argumentName: 'item');
    }

    #[\Override]
    public function addRange(iterable $items): void
    {
        foreach ($items as $key => $item) {
            $this->addKeyValue($key, $item);
        }
    }

    #[\Override]
    public function clear(): void
    {
        $count = $this->_count;
        if ($count > 0) {
            assert($this->_buckets != null, "_buckets should be non-null");
            assert($this->_entries != null, "_entries should be non-null");

            $this->_buckets = array_fill(0, count($this->_buckets), 0);
            $this->_count = 0;
            $this->_freeList = -1;
            $this->_freeCount = 0;
            $this->_entries = array_fill(0, count($this->_entries), ["h" => 0, "n" => 0, "k" => null, "v" => null]);
        }
    }

    /**
     * @param mixed $item
     * @return bool
     */
    #[\Override]
    public function contains(mixed $item): bool
    {
        return $this->containsKey($item);
    }

    /**
     * @param mixed $item
     * @return bool
     * @throws GekCollectionsException
     */
    #[\Override]
    public function remove(mixed $item): bool
    {
        return $this->removeByKey($item);
    }

    /**
     * @param TValue|null $outValues
     * @throws InvalidArgumentException $key null ise
     */
    public function removeAndOutValue(mixed $key, &$outValues):bool{
        if($key === null){
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        if($this->_buckets !== null){
            assert($this->_entries !== null, "entries should be non-null");
            $collisionCount = 0;
            $comparer = $this->_comparer ?? EqualityComparer::Default();
            $hashCode = $comparer->getHashCodeObject($key) & 0x7FFFFFFFFFFFFFFF;

            $bucket = &$this->getBucket($hashCode);
            $last = -1;
            $i = $bucket - 1;
            while ($i >= 0){
                $entry = &$this->_entries[$i];
                if($entry["h"] == $hashCode && $comparer->equalsObjects($entry["k"],$key) ){
                    if($last < 0){
                        $bucket = $entry["n"] + 1;
                    }else{
                        $this->_entries[$last]["n"] = $entry["n"];
                    }
                    $outValues = $entry["v"];
                    assert((self::StartOfFreeList - $this->_freeList) < 0, "shouldn't underflow because max hashtable length is MaxPrimeArrayLength = 0x7FEFFFFD(2146435069) _freelist underflow threshold 2147483646");
                    $entry["n"] = self::StartOfFreeList - $this->_freeList;

                    $entry["k"] = null;
                    $entry["v"] = null;
                    $this->_freeList = $i;
                    $this->_freeCount++;
                    return true;
                }

                $last = $i;
                $i = $entry["n"];
                $collisionCount++;
                if($collisionCount > count($this->_entries)){
                    throw new InvalidOperationException('Internal invariant violated: collision chain exceeds entry count (possible structural corruption).');
                }
            }
        }

        $outValues = null;
        return false;
    }

    /**
     * @return Traversable<TKey, TValue>&Iterator
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return new DictionaryIterator($this,DictionaryIterator::Normal);
    }

    /**
     * @param mixed $offset
     * @return bool
     */
    #[\Override]
    public function offsetExists(mixed $offset): bool
    {
        if($offset === null){
            return false;
        }
        return $this->containsKey($offset);
    }

    /**
     * @param TKey $offset
     * @return TValue
     * @throws GekCollectionsException anahtar sozlukte yoksa
     */
    #[\Override]
    public function offsetGet(mixed $offset): mixed
    {
        if($offset !== null){
            $val  = $this->findValue($offset);
            if(!($val instanceof NullRef)){
                return $val;
            }
        }
        throw new GekCollectionsException('Key not found.');

    }

    /**
     * @param TKey   $offset
     * @param TValue $value
     * @return void
     */
    #[\Override]
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $modified = $this->tryInsert($offset, $value, DictionaryInsertionBehavior::OverwriteExisting );
        assert($modified);
    }

    /**
     * @param mixed $offset
     * @return void
     */
    #[\Override]
    public function offsetUnset(mixed $offset): void
    {
       $this->removeByKey($offset);
    }

    /**
     * @param TKey   $key
     * @param TValue $value
     * @return void
     * @throws GekCollectionsException
     */
    #[\Override]
    public function addKeyValue(mixed $key, mixed $value): void
    {
        $modified = $this->tryInsert($key, $value, DictionaryInsertionBehavior::ThrowOnExisting);
        assert($modified);
    }

    /**
     * @param TKey   $key
     * @param TValue $value
     * @return bool
     */
    #[\Override]
    public function tryAddKeyValue(mixed $key, mixed $value): bool
    {
       return $this->tryInsert($key,$value,DictionaryInsertionBehavior::None);
    }

    /**
     * @param TKey $key
     * @return bool
     */
    #[\Override]
    public function containsKey(mixed $key): bool
    {
        $v = $this->findValue($key);
        return !($v instanceof NullRef);
    }

    /**
     * @param TValue                          $value
     * @param EqualityComparerInterface|null  $comparer
     */
    public function containsValue(mixed $value, ?EqualityComparerInterface $comparer = null): bool
    {
        if ($comparer === null) {
            $comparer = EqualityComparer::Default();
        }
        for ($i = 0; $i < $this->_count; $i++) {
            if ($this->_entries[$i]["n"] >= -1 && $comparer->equalsObjects($this->_entries[$i]["v"], $value)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param TKey $key
     * @return bool
     * @throws InvalidArgumentException $key null ise
     */
    #[\Override]
    public function removeByKey(mixed $key): bool
    {
        if($key === null){
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        if($this->_buckets !== null){
            $collisionCount = 0;
            $comparer = $this->_comparer ?? EqualityComparer::Default();
            $hashCode = $comparer->getHashCodeObject($key) & 0x7FFFFFFFFFFFFFFF;

            $bucket = &$this->getBucket($hashCode);

            $last = -1;
            $i = $bucket - 1;
            while ($i >= 0){

                $entry = &$this->getRefArrVal($this->_entries,$i);
                if($entry["h"] == $hashCode && $comparer->equalsObjects($entry["k"],$key)){
                    if($last < 0){
                        $bucket = $entry["n"] + 1;
                    }else{
                        $this->_entries[$last]["n"] = $entry["n"];
                    }
                    assert((self::StartOfFreeList - $this->_freeList) < 0, "shouldn't underflow because max hashtable length is MaxPrimeArrayLength = 0x7FEFFFFD(2146435069) _freelist underflow threshold 2147483646");
                    $entry["n"] = self::StartOfFreeList - $this->_freeList;
                    $entry["k"] = null;
                    $entry["v"] = null;
                    $this->_freeList = $i;
                    $this->_freeCount++;
                    return true;
                }

                $last = $i;
                $i = $entry["n"];
                $collisionCount++;
                if($collisionCount > count($this->_entries)){
                    throw new InvalidOperationException('Internal invariant violated: collision chain exceeds entry count (possible structural corruption).');
                }

            }
        }

        return false;
    }



    /**
     * @param TKey            $key
     * @param TValue|null     $value Bulunan deger; yoksa null.
     */
    public function tryGetValue(mixed $key, &$value):bool{
        $refVal = &$this->findValue($key);
        if(!($refVal instanceof NullRef)){
            $value = $refVal;
            return true;
        }
        $value = null;
        return false;
    }




    #endregion DictionaryInterface

    #region utils

    /**
     * @param array<int, mixed> $arr
     */
    protected function getArrVal( array &$arr, int $i):mixed{
        if($i < 0){
            return $arr[count($arr) + $i];
        }
        return $arr[$i];
    }

    /**
     * @param array<int, mixed> $arr
     */
    protected function &getRefArrVal( array &$arr, int $i):mixed{
        if($i < 0){
            $res = &$arr[count($arr) + $i];
        }else{
            $res = & $arr[$i];
        }
        return $res;

    }

    protected function initialize(int $capacity): int
    {
        $size = HashHelpers::GetPrime($capacity);

        $buckets = array_fill(0, $size, 0);
        $entries = array_fill(0, $size, ["h" => 0, "n" => 0, "k" => null, "v" => null]);

        $this->_freeList = -1;
        $this->_buckets = $buckets;
        $this->_entries = $entries;

        return $size;
    }

    protected function &findValue(mixed $key): mixed
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        $entry = ["v" => null];
        if ($this->_buckets != null) {
            $comparer = $this->_comparer ?? EqualityComparer::Default();
            assert($comparer != null);
            $hashCode = $comparer->getHashCodeObject($key) & 0x7FFFFFFFFFFFFFFF;

            $ir = $this->getBucket($hashCode);
            $i = $ir;
            $collisionCount = 0;
            $i--;

            do {
                if ($i < 0) {
                    // $bucket 0 (kova bos) veya zincir -1 ile sonlandiginda i
                    // 0'in altina iner. onceki halde yalnizca yukari siniri
                    // kontrol ediyordu; bu yuzden bos kovuye yapilan bakis
                    // 0. girisi yanlislikla tarar, zincir bittiginde de
                    // "ConcurrentOperation" (InvalidOperationException) firlatirdi.
                    goto ReturnNotFound;
                }
                if ($i >= count($this->_entries)) {
                    goto ReturnNotFound;
                }
                $entry = &$this->getRefArrVal($this->_entries,$i);




                if ($entry["h"] == $hashCode && $comparer($entry["k"], $key)) {
                    goto ReturnFound;
                }

                $i = $entry["n"];

                $collisionCount++;
                // var_dump($collisionCount);
            } while ($collisionCount <= count($this->_entries));

            goto ConcurrentOperation;


        }
        goto ReturnNotFound;

        ConcurrentOperation:
        throw new InvalidOperationException('Internal invariant violated: collision chain exceeds entry count (possible structural corruption).');
        ReturnFound:
        $value = &$entry["v"];
        goto ReturnValue;
        ReturnValue:
        return $value;
        ReturnNotFound:
        $value = &NullRef::Instance();
        goto ReturnValue;


    }

    protected function tryInsert(mixed $key, mixed $value, DictionaryInsertionBehavior $behavior): bool
    {
        if ($key === null) {
            throw new InvalidArgumentException('Key must not be null.', argumentName: 'key');
        }
        if ($this->_buckets === null) {
            $this->initialize(0);
        }
        assert($this->_buckets !== null);
        $comparer = $this->_comparer ?? EqualityComparer::Default();
        $hashCode = $comparer->getHashCodeObject($key) & 0x7FFFFFFFFFFFFFFF;


        $collisionCount = 0;
        $bucket = &$this->getBucket($hashCode);

        $i = $bucket - 1;
        while ($i >= 0) {
            if ($i >= count($this->_entries)) {
                break;
            }

            if ($this->_entries[$i]["h"] == $hashCode && $comparer($this->_entries[$i]["k"], $key)) {
                if ($behavior == DictionaryInsertionBehavior::OverwriteExisting) {
                    $this->_entries[$i]["v"] = $value;
                    return true;
                }
                if ($behavior == DictionaryInsertionBehavior::ThrowOnExisting) {
                    throw new InvalidArgumentException('An item with the same key has already been added.', argumentName: 'key');
                }
                return false;
            }

            $i = $this->_entries[$i]["n"];

            $collisionCount++;
            if ($collisionCount > count($this->_entries)) {
                throw new InvalidOperationException('Internal invariant violated: collision chain exceeds entry count (possible structural corruption).');
            }
        }

        if ($this->_freeCount > 0) {
            $index = $this->_freeList;
            assert((self::StartOfFreeList - $this->_entries[$this->_freeList]["n"]) >= -1, "shouldn't overflow because `next` cannot underflow");
            $this->_freeList = self::StartOfFreeList - $this->_entries[$this->_freeList]["n"];
            $this->_freeList--;

        } else {
            $count = $this->_count;
            if ($count == count($this->_entries)) {
                $this->resize();
                $bucket = &$this->getBucket($hashCode);
            }
            $index = $count;
            $this->_count = $count + 1;
        }
        $entry = &$this->_entries[$index];
        $entry["h"] = $hashCode;
        $entry["n"] = $bucket - 1;
        $entry["k"] = $key;
        $entry["v"] = $value;
        // Bucket, zincirin yeni basina (bu entry) isaret etmeli.
        // Eski halde `$bucket + 1` kullaniliyordu; bu da her zaman 1'e
        // esit oluyordu ve tum bucket'lar ayni entry'yi (index 0)
        // gostermeye basliyordu. Dogru deger: $index + 1 (1-tabanlı).
        $bucket = $index + 1;
        if ($collisionCount > HashHelpers::HashCollisionThreshold) {
            $this->resize(count($this->_entries), true);
        }

        return true;
    }

    /**
     * @return void
     */
    protected function resize(?int $newSize = null, bool $forceNewHashCodes = false): void
    {
        if ($newSize === null) {
            $newSize = HashHelpers::ExpandPrime($this->_count);
        }
        assert($newSize >= count($this->_entries));
        $count = $this->_count;
        $entries = array_merge(
            $this->_entries,
            array_fill(0, ($newSize - count($this->_entries)), ["h" => 0, "n" => 0, "k" => null, "v" => null])
        );
        if ($forceNewHashCodes) {
            $comparer = $this->_comparer ?? EqualityComparer::Default();
            for ($i = 0; $i < $count; $i++) {
                if ($entries[$i]["n"] >= -1) {
                    $entries[$i]["h"] = $comparer->getHashCodeObject($entries[$i]["k"]) & 0x7FFFFFFFFFFFFFFF;
                }
            }
        }
        $this->_buckets = array_fill(0, $newSize, 0);
        for ($i = 0; $i < $count; $i++) {
            if ($entries[$i]["n"] >= -1) {
                $bucket = &$this->getBucket($entries[$i]["h"]);
                $entries[$i]["n"] = $bucket - 1;
                $bucket = $i + 1;

            }
        }
        $this->_entries = $entries;


    }

    /**
     * @param array<int, array{h: int, n: int, k: TKey|null, v: TValue|null}> $entries
     */
    protected function copyEntries(array $entries, int $count): void
    {
        assert($this->_entries !== null);
        $newEntries = $this->_entries;
        $newCount = 0;
        for ($i = 0; $i < $count; $i++) {
            $hashCode = $entries[$i]["h"];
            if ($entries[$i]["n"] >= -1) {
                $entry =  &$newEntries[$newCount];
                $entry = $entries[$i];
                $bucket = &$this->getBucket($hashCode);
                $entry["n"] = $bucket - 1;
                $bucket = $newCount + 1;
                $newCount++;
            }
        }

        $this->_count = $newCount;
        $this->_freeCount = 0;

    }

    protected function &getBucket(int $hashCode): int
    {
        $res = &$this->_buckets[$hashCode % count($this->_buckets)];
        return $res;
    }



    #endregion utils

    /**
     * Her girisi (anahtar, deger) cifti olarak `KeyValuePair` seklinde
     * sıralı bir listeye cevirir.
     *
     * @return ListInterface<KeyValuePair<TKey, TValue>>
     */
    #[\Override]
    public function toList(): ListInterface
    {
        // `asEnumerable()` deger-odakli bir akis (EnumerableInterface<TValue>)
        // oldugundan anahtar tipi (TKey) akista tutulur ve `select` her
        // giriyi KeyValuePair'e cevirir. `toArrayList()` native `ArrayList`
        // dondurur; PHPDoc ile generic arguman sabitlenir (PHPStan'in
        // `toArrayList()`'i argsiz gormesi ihtimaline karsi assert yerine
        // `@phpstan-var` ile baglama notu dusulur).
        /** @phpstan-var ArrayList<KeyValuePair<TKey, TValue>> $list */
        $list = $this->asEnumerable()
            ->select(fn($v, $k) => new KeyValuePair($k, $v))
            ->toArrayList();

        return $list;
    }

    /**
     * Koleksiyonu PHP native array'e cevirir (CollectionInterface::toArray).
     *
     * SOZLESME KARARI (Adim F.1): PHP array anahtari yalnizca `int|string`
     * tasir; `Dictionary` ise object/float/resource dahil her turde anahtar
     * tutabilir. Bu yuzden anahtarlar KORUNAMAZ; her girdi bir
     * `KeyValuePair<TKey, TValue>` olarak sirali (0,1,2,...) int anahtarli
     * diziye donusturulur (.NET `KeyValuePair<K,V>[]` semasi). Anahtarlara
     * `KeyValuePair::getKey()` ile erisilir.
     *
     * @return list<KeyValuePair<TKey|null, TValue|null>>
     */
    #[\Override]
    public function toArray(): array
    {
        $result = [];
        if ($this->_entries === null) {
            return $result;
        }
        for ($i = 0; $i < $this->_count; $i++) {
            if ($this->_entries[$i]["n"] >= -1) {
                $result[] = new KeyValuePair($this->_entries[$i]["k"], $this->_entries[$i]["v"]);
            }
        }
        return $result;
    }
}