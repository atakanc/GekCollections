<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\DictionaryInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Dictionary: DictionaryInterface + ArrayAccess + CollectionTrait.
 */
class DictionaryTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $d = new Dictionary();
        $this->assertInstanceOf(DictionaryInterface::class, $d);
        $this->assertSame(0, $d->count());
    }

    public function testConstructFromIterable(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertSame(3, $d->count());
        $this->assertSame(1, $d['a']);
        $this->assertSame(3, $d['c']);
    }

    public function testAddKeyValue(): void
    {
        $d = new Dictionary();
        $d->addKeyValue('x', 10);
        $d->addKeyValue('y', 20);
        $this->assertSame(2, $d->count());
        $this->assertTrue($d->containsKey('x'));
        $this->assertSame(10, $d['x']);
    }

    public function testAddKeyValueDuplicateThrows(): void
    {
        // F.7: duplicate key artik GekInvalidArgumentException (.NET ArgumentException
        // sadakati; HashTable ile tutarli).
        $d = new Dictionary();
        $d->addKeyValue('k', 1);
        $this->expectException(InvalidArgumentException::class);
        $d->addKeyValue('k', 2);
    }

    public function testTryAddKeyValue(): void
    {
        $d = new Dictionary();
        $this->assertTrue($d->tryAddKeyValue('k', 1));
        $this->assertFalse($d->tryAddKeyValue('k', 2));
        $this->assertSame(1, $d['k']);
        $this->assertSame(1, $d->count());
    }

    public function testAddKeyValuePair(): void
    {
        $d = new Dictionary();
        $d->add(new KeyValuePair('a', 1));
        $this->assertSame(1, $d['a']);
    }

    public function testAddNonKeyValuePairThrows(): void
    {
        // F.7: add() KVP disi item artik GekInvalidArgumentException (HashTable ile tutarli).
        $d = new Dictionary();
        $this->expectException(InvalidArgumentException::class);
        $d->add('not-a-kvp');
    }

    public function testAddRange(): void
    {
        $d = new Dictionary();
        $d->addRange(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertSame(3, $d->count());
    }

    public function testContainsKeyAndValue(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $this->assertTrue($d->containsKey('a'));
        $this->assertFalse($d->containsKey('z'));
        $this->assertTrue($d->containsValue(2));
        $this->assertFalse($d->containsValue(99));
    }

    /**
     * Madde 2.5 (X semantigi): contains yalnizca KeyValuePair kabul eder ve
     * TAM CIFt (anahtar + deger) arar. Anahtar sorgusu containsKey'in isi.
     */
    public function testContainsRequiresKeyValuePairAndMatchesFullPair(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);

        // Tam cift eslesir.
        $this->assertTrue($d->contains(new KeyValuePair('a', 1)));
        // Anahtar var, deger farkli -> cift YOK.
        $this->assertFalse($d->contains(new KeyValuePair('a', 999)));
        // Anahtar yok -> cift YOK.
        $this->assertFalse($d->contains(new KeyValuePair('z', 1)));

        // KVP-disi girdi reddedilir.
        $this->expectException(InvalidArgumentException::class);
        $d->contains('a');
    }

    /**
     * Madde 2.5 (X semantigi): remove yalnizca KeyValuePair kabul eder;
     * anahtar + deger birlikte eslesirse siler.
     */
    public function testRemoveRequiresKeyValuePairAndMatchesFullPair(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);

        // Yanlis deger -> hicbir sey silinmez.
        $this->assertFalse($d->remove(new KeyValuePair('a', 999)));
        $this->assertTrue($d->containsKey('a'));

        // Tam cift -> silinir.
        $this->assertTrue($d->remove(new KeyValuePair('a', 1)));
        $this->assertFalse($d->containsKey('a'));
        $this->assertSame(1, $d->count());

        // KVP-disi girdi reddedilir.
        $this->expectException(InvalidArgumentException::class);
        $d->remove('b');
    }

    public function testRemoveByKey(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);
        $this->assertTrue($d->removeByKey('a'));
        $this->assertFalse($d->removeByKey('a'));
        $this->assertFalse($d->removeByKey('z'));
        $this->assertSame(1, $d->count());
        $this->assertFalse($d->containsKey('a'));
    }

    public function testRemoveAndOutValue(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);
        $this->assertTrue($d->removeByKeyAndOutValue('a', $out));
        $this->assertSame(1, $out);

        $this->assertFalse($d->removeByKeyAndOutValue('z', $out));
        $this->assertNull($out);
    }

    public function testTryGetValue(): void
    {
        $d = new Dictionary(['a' => 10, 'b' => 20]);
        $this->assertTrue($d->tryGetValue('a', $v));
        $this->assertSame(10, $v);

        $this->assertFalse($d->tryGetValue('z', $v));
        $this->assertNull($v);
    }

    public function testClear(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $d->clear();
        $this->assertSame(0, $d->count());
        $this->assertFalse($d->containsKey('a'));
    }

    public function testClearThenReuse(): void
    {
        $d = new Dictionary(['a' => 1]);
        $d->clear();
        $d->addKeyValue('x', 99);
        $this->assertSame(1, $d->count());
        $this->assertSame(99, $d['x']);
    }

    public function testArrayAccess(): void
    {
        $d = new Dictionary();
        $d['a'] = 1;
        $d['b'] = 2;

        $this->assertTrue(isset($d['a']));
        $this->assertFalse(isset($d['z']));

        $this->assertSame(1, $d['a']);

        $d['a'] = 99;
        $this->assertSame(99, $d['a']);

        unset($d['a']);
        $this->assertFalse(isset($d['a']));
        $this->assertSame(1, $d->count());
    }

    /**
     * F.11-pre (2026-10-07) sozlesme: offsetGet YOKSA null doner (PHP native
     * array ruhu; .NET KeyNotFoundException'dan bilincli sapma — PHP
     * tarafinda indexer = null idiomi). Varlik ayrimi icin
     * isset/containsKey/tryGetValue.
     */
    public function testOffsetGetMissingReturnsNull(): void
    {
        $d = new Dictionary(['a' => 1]);
        $this->assertNull($d['missing']);
        $this->assertFalse(isset($d['missing']));
        $this->assertNull($d[null]); // null offset de null (asla atmaz)
    }

    public function testOffsetGetNullValueVsMissing(): void
    {
        // null VALUE serbest; 'yok' ile 'null-deger' offsetGet ile ayrilMAZ
        // (native array aynisi) — ayrim containsKey/tryGetValue'de.
        $d = new Dictionary();
        $d['var'] = null;
        $this->assertNull($d['var']);
        $this->assertTrue($d->containsKey('var'));
        $this->assertFalse($d->containsKey('yok'));
        $this->assertTrue($d->offsetExists('var'));
        $this->assertFalse($d->offsetExists('yok'));

        $v = 'x';
        $this->assertTrue($d->tryGetValue('var', $v));
        $this->assertNull($v);
        $this->assertFalse($d->tryGetValue('yok', $v));
        $this->assertNull($v);
    }

    public function testGetKeysAndValues(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);

        $keys = $d->getKeys()->toArray();
        $this->assertEqualsCanonicalizing(['a', 'b', 'c'], $keys);

        $values = $d->getValues()->toArray();
        $this->assertEqualsCanonicalizing([1, 2, 3], $values);
    }

    public function testCountWithPredicate(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4]);
        $this->assertSame(4, $d->count());
        $this->assertSame(2, $d->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testAsEnumerable(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);
        $en = $d->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(3, $en->sum());
    }

    public function testToList(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);
        $list = $d->toList();
        $this->assertSame(2, $list->count());
        $this->assertInstanceOf(KeyValuePair::class, $list[0]);
    }

    public function testNullKeyThrows(): void
    {
        // F.7: null key artik GekInvalidArgumentException (tryInsert/addKeyValue tutarli).
        $d = new Dictionary();
        $this->expectException(InvalidArgumentException::class);
        $d->addKeyValue(null, 1);
    }

    public function testCapacityParameterRemoved(): void
    {
        // F.25-K1 (madde 2.26): capacity ctor'dan kalkti — F.11'de "bilgi amaci"na
        // dusmus, bucket devriyle etkisizlesmisti (4a REVIZE). Yuzey kilidi: parametre
        // listesi [enumerable, comparer] + POZITIF kontrol (comparer 2. sirada calisiyor)
        // + negatif int artik TypeError (parametre hic yok).
        $params = [];
        foreach ((new ReflectionMethod(Dictionary::class, '__construct'))->getParameters() as $p) {
            $params[] = $p->getName();
        }
        $this->assertSame(['enumerable', 'comparer'], $params);
        $cmp = EqualityComparer::reference();
        $d = new Dictionary(null, $cmp);
        $this->assertSame($cmp, $d->getComparer(), 'pozitif kontrol: comparer 2. parametre');
        $this->expectException(\TypeError::class);
        new Dictionary(null, -1);
    }

    public function testManyInsertionsAndLookups(): void
    {
        $d = new Dictionary();
        for ($i = 0; $i < 500; $i++) {
            $d->addKeyValue("key-$i", $i);
        }
        $this->assertSame(500, $d->count());
        for ($i = 0; $i < 500; $i += 50) {
            $this->assertSame($i, $d["key-$i"]);
        }
        for ($i = 0; $i < 500; $i += 100) {
            $this->assertTrue($d->removeByKey("key-$i"));
        }
        $this->assertSame(495, $d->count());
    }

    public function testIterator(): void
    {
        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);
        $collected = [];
        foreach ($d as $k => $v) {
            $collected[$k] = $v;
        }
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], $collected);
    }


    #region F.21-3: serilestirme sozlesmesi (madde 3.2/3.4/3.6/3.8/3.9)



    /** Payload'dan surum etiketini/c comparer'i/veri listesini ayiklar. */

    private function serializePayload(Dictionary $d): array

    {

        $r = new ReflectionMethod($d, '__serialize');

        return $r->invoke($d);

    }



    public function testSerializePayloadHasVersionAndPairsOnly(): void

    {

        $d = new Dictionary(['a' => 1, 'b' => 2]);

        $payload = $this->serializePayload($d);



        $this->assertSame(1, $payload['v']);

        $this->assertSame([['a', 1], ['b', 2]], $payload['d']);

        // Madde 3.9: default comparer serilestirilmez.

        $this->assertArrayNotHasKey('c', $payload);

        // Madde 3.4: payload'da ham hash anahtari YOK (yalnizca 'v' ve 'd').

        $this->assertSame(['v', 'd'], array_keys($payload));

    }



    public function testSerializeDoesNotEmbedHashKeys(): void

    {

        // Eski PHP varsayilan serilestirme _data'nin hash anahtarlarini

        // payload'a gomuyordu (F.21-3 P15). Yeni payload'da hash gecmemeli.

        $d = new Dictionary();

        $d->addKeyValue('anahtar-1', 'deger-1');

        $hash = EqualityComparer::Default()->getHashCodeObject('anahtar-1');

        $raw = serialize($d);

        $this->assertStringNotContainsString((string) $hash, $raw);

    }



    public function testSerializeDoesNotEmbedKeysValuesCache(): void

    {

        // Madde 3.3: payload yalnizca veridir. F.21-3 P18'de cache payload'i

        // 4,4x sisiriyordu; F.22 E-1 ile cache KALKTI — kilit payload

        // kararliligini korur (getKeys/getValues cagrisi semayi degistirmez).

        $bare = new Dictionary(['a' => 1, 'b' => 2]);

        $cached = new Dictionary(['a' => 1, 'b' => 2]);

        $cached->getKeys();

        $cached->getValues();



        $this->assertStringNotContainsString('Enumerable', serialize($cached));

        $this->assertStringNotContainsString('DictionaryIterator', serialize($cached));

        // Cache durumu payload'i HIC etkilememeli: bayt bayt ayni.

        $this->assertSame(serialize($bare), serialize($cached));

    }



    public function testSerializeRoundTripRebuildsHashes(): void

    {

        // Madde 3.4: hash'ler deserialize'da yeniden uretilir.

        $d = new Dictionary();

        $d->addKeyValue('a', 1);

        $d->addKeyValue('b', 2);

        $d->removeByKey('a');

        $d->addKeyValue('c', 3);



        $u = unserialize(serialize($d));

        $this->assertSame(2, $u->count());

        $this->assertTrue($u->containsKey('b'));

        $this->assertTrue($u->containsKey('c'));

        $this->assertFalse($u->containsKey('a'));

        $this->assertSame(2, $u['b']);

        $this->assertSame(3, $u['c']);

    }



    public function testSerializeRoundTripWithCustomComparer(): void

    {

        // Madde 3.9: ozel comparer nesne olarak tasinir; hash'ler onunla

        // yeniden uretilir (madde 3.4 ile tutarllik bedavaya gelir).

        $comparer = new F21DictCaseInsensitiveComparer();

        $d = new Dictionary(null, $comparer);

        $d->addKeyValue('Anahtar', 1);

        $d->addKeyValue('IKINCI', 2);



        $payload = $this->serializePayload($d);

        $this->assertInstanceOf(F21DictCaseInsensitiveComparer::class, $payload['c']);



        $u = unserialize(serialize($d));

        $this->assertInstanceOf(F21DictCaseInsensitiveComparer::class, $u->getComparer());

        // KANIT: kucuk harf sorgusu ancak comparer + yeniden uretilmis hash

        // birlikte dogruysa calisir.

        $this->assertTrue($u->containsKey('anahtar'));

        $this->assertTrue($u->containsKey('ikinci'));

        $this->assertSame(1, $u['ANAHTAR']);

    }



    public function testSerializeRoundTripWithChains(): void

    {

        // Cakisma (zincir) yolu da pair listesine iner; sentinel payload'a GIRMEZ.

        $comparer = new F21DictFixedHashComparer();

        $d = new Dictionary(null, $comparer);

        $d->addKeyValue('a', 1);

        $d->addKeyValue('b', 2);

        $d->addKeyValue('c', 3);

        $raw = serialize($d);

        $this->assertStringNotContainsString('ChainSentinel', $raw);



        $u = unserialize($raw);

        $this->assertSame(3, $u->count());

        $this->assertSame(2, $u['b']);

        $this->assertEqualsCanonicalizing(

            [['a', 1], ['b', 2], ['c', 3]],

            $u->toArray()

        );

    }



    public function testUnserializeRejectsMissingVersion(): void

    {

        // Madde 3.6/3.8: `v` etiketi olmayan payload BILINCLI olarak okunmaz.

        $this->expectException(InvalidArgumentException::class);

        $this->expectExceptionMessage('expected ["v" => int, "d" => array].');

        $this->invokeUnserialize(['d' => [['a', 1]]]);

    }



    public function testUnserializeRejectsMissingData(): void

    {

        $this->expectException(InvalidArgumentException::class);

        $this->invokeUnserialize(['v' => 1]);

    }



    public function testUnserializeRejectsNonArrayData(): void

    {

        $this->expectException(InvalidArgumentException::class);

        $this->invokeUnserialize(['v' => 1, 'd' => 'bozuk']);

    }



    public function testUnserializeRejectsUnknownVersion(): void

    {

        $this->expectException(InvalidArgumentException::class);

        $this->expectExceptionMessage('Unsupported serialized Dictionary format version: 99 (expected 1).');

        $this->invokeUnserialize(['v' => 99, 'd' => [['a', 1]]]);

    }



    public function testUnserializeRejectsMalformedPairs(): void

    {

        // Eski halde bozuk slot SESSIZ veri kaybı uretiyordu (count>0, toArray=[]).

        $cases = [

            'scalar slot'      => ['v' => 1, 'd' => ['bozuk']],

            'tek elemanli'     => ['v' => 1, 'd' => [['a']]],

            'uc elemanli'      => ['v' => 1, 'd' => [['a', 1, 2]]],

            'bos dizi slot'    => ['v' => 1, 'd' => [[]]],

            'null slot'        => ['v' => 1, 'd' => [null]],

        ];

        foreach ($cases as $label => $payload) {

            try {

                $this->invokeUnserialize($payload);

                $this->fail("'$label' payload'i reddedilmedi.");

            } catch (InvalidArgumentException $e) {

                $this->assertStringContainsString('list of [key, value] pairs', $e->getMessage());

            }

        }

    }



    public function testUnserializeRejectsNullKeyInPayload(): void

    {

        // D3: null anahtar motorun giris kapilarindan gecmez.

        $this->expectException(InvalidArgumentException::class);

        $this->invokeUnserialize(['v' => 1, 'd' => [[null, 1]]]);

    }



    public function testUnserializeRejectsDuplicateKeyInPayload(): void

    {

        // D2: duplicate payload dogal yoldan (addKeyValue) reddedilir.

        $this->expectException(InvalidArgumentException::class);

        $this->invokeUnserialize(['v' => 1, 'd' => [['a', 1], ['a', 2]]]);

    }



    public function testUnserializeRejectsInvalidComparerType(): void

    {

        $this->expectException(InvalidArgumentException::class);

        $this->expectExceptionMessage('"c" must be an EqualityComparerInterface.');

        $this->invokeUnserialize(['v' => 1, 'd' => [], 'c' => 'comparer-degil']);

    }



    public function testUnserializeAcceptsNullComparerMeaningDefault(): void

    {

        $d = $this->invokeUnserialize(['v' => 1, 'd' => [['a', 1]], 'c' => null]);

        $this->assertSame(1, $d->count());

        $this->assertSame(1, $d['a']);

    }



    public function testUnserializeRejectsNegativeCountPayload(): void

    {

        // Eski halde _count = -1 oldugu gibi kabul ediliyordu (F.21-3 P9).

        // Yeni sozlesmede _count payload'da HIC yer almaz; sayim pair'lerden tururulur.

        $d = $this->invokeUnserialize(['v' => 1, 'd' => [], '_count' => -1]);

        $this->assertSame(0, $d->count());

    }



    public function testSerializeContractNoRawCountOrInternalFields(): void

    {

        // Sozlesme kilidi: payload anahtarlari yalnizca v/d (+ opsiyonel c).

        $d = new Dictionary(['a' => 1]);

        $d->getKeys();

        $payload = $this->serializePayload($d);

        foreach (array_keys($payload) as $key) {

            $this->assertContains($key, ['v', 'd', 'c'], "Beklenmeyen payload alani: $key");

        }

    }



    /** @param array<string, mixed> $payload */

    private function invokeUnserialize(array $payload): Dictionary

    {

        $d = new Dictionary();

        $r = new ReflectionMethod($d, '__unserialize');

        $r->invoke($d, $payload);

        return $d;

    }



    #endregion



    #region F.21-3: JsonSerializable (madde 3.3 / 4.11 / 9.8)



    public function testJsonSerializeEmitsPairList(): void

    {

        // Madde 9.8: Dictionary JSON semantigi = 4.11 pair listesi

        // (KeyValuePair dizisi DEGIL, icsel yapi DEGIL).

        $d = new Dictionary(['a' => 1, 'b' => 2]);

        $this->assertSame('[["a",1],["b",2]]', json_encode($d));

    }



    public function testJsonMatchesToArrayExactly(): void

    {

        // Madde 4.2 uctuncu kural: json ile toArray ayni sira/sekil.

        $d = new Dictionary();

        foreach (['x' => 10, 'y' => 20, 'z' => 30] as $k => $v) {

            $d->addKeyValue($k, $v);

        }

        $this->assertSame(json_encode($d->toArray()), json_encode($d));

    }



    public function testJsonDoesNotLeakInternalStructure(): void

    {

        // Eski hal: json_encode ic yapiyi disari siziyordu

        // ({"_data":{"-1677663137295778237":["a",1]},"_chains":[],"_count":2}).

        // F.33 REVİZYONU: eskiden her ic alan adi tek tek aranıyor; DECISIONS

        // 4.5 rename'i (data/chains/count) sonrasi bu aramalar ZAYIFLARDI —

        // cikti 'data' tassa da test gecerdi. Yerine ciktinin SEKLİ kilitlendi:

        // madde 4.11 gereci jsonSerialize list<array{0:key,1:value}> uretir,

        // yani JSON objesi ASLA anahtar tasiyamaz. Ic alan adindan bagimsiz,

        // rename'e dayanikli kilit (bug 13'un (b) ayagi).

        $d = new Dictionary(['a' => 1, 'b' => 2]);

        $d->getKeys();

        $json = json_encode($d);

        $this->assertIsArray(json_decode($json, true));

        $this->assertSame('[["a",1],["b",2]]', $json, '4.11: pair listesi, anahtar yok');

        // Negatif kontrol: hash uzayi da sizmamali (15+ haneli sayi yok).

        $this->assertDoesNotMatchRegularExpression('/-?\\d{15,}/', $json, 'hash uzayi sizinti');

    }



    public function testJsonWithNonStringKeys(): void

    {

        // Anahtar DEGER konumunda: object/float kayipsiz tasinir.

        $d = new Dictionary();

        $d->addKeyValue(1.5, 'float-anahtar');

        $d->addKeyValue(true, 'bool-anahtar');

        $this->assertSame('[[1.5,"float-anahtar"],[true,"bool-anahtar"]]', json_encode($d));

    }



    public function testJsonEmptyDictionary(): void

    {

        $this->assertSame('[]', json_encode(new Dictionary()));

    }



    #endregion



    #region F.21-3/F.22 E-1: clone bagimsizligi (madde 11)



    public function testCloneIndependenceWithoutCacheAndMagicClone(): void

    {

        // F.22 E-1 (madde 11): _keys/_values cache'i + __clone KALKTI — COW

        // bagimsizligi tek basina yeter (HashSet `c0eb345` emsali). F.21-3 P17

        // kilitleri pozitif klon-bagimsizligina donustu (F.21-5 dersi: yon

        // degisti ise tersine cevirme + pozitif kontrol).

        $this->assertFalse(
            method_exists(Dictionary::class, '__clone'),
            'Dictionary __clone TASIMIYOR (tembel cache yok — madde 11)'
        );

        $d = new Dictionary(['a' => 1]);

        $clone = clone $d;

        $clone->addKeyValue('b', 2);

        $this->assertSame(['a', 'b'], $clone->getKeys()->toArray());

        $this->assertSame([1, 2], $clone->getValues()->toArray());

        // Orijinal etkilenmedi.

        $this->assertSame(['a'], $d->getKeys()->toArray());

        $this->assertSame(1, $d->count());

        // CACHE YOK: iki cagri ayni Enumerable nesnesi DEGIL (K-6 hiza).

        $this->assertNotSame($d->getKeys(), $d->getKeys());

    }


    public function testCloneIndependenceWithChains(): void

    {

        $comparer = new F21DictFixedHashComparer();

        $d = new Dictionary(null, $comparer);

        $d->addKeyValue('a', 1);

        $d->addKeyValue('b', 2);



        $clone = clone $d;

        $clone->addKeyValue('c', 3);

        $clone->removeByKey('a');



        $this->assertSame(2, $clone->count());

        $this->assertSame(2, $d->count());

        $this->assertTrue($d->containsKey('a'));

        $this->assertFalse($clone->containsKey('a'));

        $this->assertTrue($clone->containsKey('c'));

        $this->assertFalse($d->containsKey('c'));

    }



    #endregion



    #region F.22 E-1: Faz C — yuzey + snapshot + parite kilitleri


    public function testGetIteratorIsFreshGenerator(): void

    {

        // F.22 E-1 yuzey kilidi: DictionaryIterator sinifi KALKTI;

        // getIterator() taze generator (madde 4.12 Faz C).

        $this->assertFalse(
            class_exists('Gek\Collections\Iterators\DictionaryIterator'),
            'DictionaryIterator sinifi kaldirilmali (Faz C)'
        );

        $d = new Dictionary(['a' => 1, 'b' => 2]);

        $it = $d->getIterator();

        $this->assertInstanceOf(\Generator::class, $it);

        $this->assertNotInstanceOf(\Countable::class, $it);

        $first = iterator_to_array($it);

        $this->assertSame(['a' => 1, 'b' => 2], $first);

        $second = iterator_to_array($d->getIterator());

        $this->assertSame($first, $second, 'taze uretim ayni icerigi vermeli');

    }


    public function testEnumerableCountIsLive(): void

    {

        // Eski testIteratorCountIsLive karsiligi: sayim CANLI — countFn

        // koleksiyonun guncel count()'sunu okur (Faz A kalibi).

        $d = new Dictionary(['a' => 1]);

        $en = $d->asEnumerable();

        $this->assertSame(1, $en->count());

        $d->addKeyValue('b', 2);

        $this->assertSame(2, $en->count());

        $this->assertSame(2, $d->getKeys()->count());

        $d->removeByKey('a');

        $this->assertSame(1, $d->getValues()->count());

    }


    public function testSnapshotDuringRemoveByKey(): void

    {

        // Madde 4.10 (kesif P2): tur ici removeByKey gezintiye gorunmez.

        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4]);

        $seen = [];

        foreach ($d as $k => $v) {

            $seen[] = $k;

            if ($k === 'b') {

                $d->removeByKey('c');

            }

        }

        $this->assertSame(['a', 'b', 'c', 'd'], $seen);

    }


    public function testSnapshotDuringClear(): void

    {

        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);

        $seen = [];

        foreach ($d as $k => $v) {

            $seen[] = $k;

            if ($k === 'a') {

                $d->clear();

            }

        }

        $this->assertSame(['a', 'b', 'c'], $seen);

    }


    public function testSnapshotDuringInsert(): void

    {

        $d = new Dictionary(['a' => 1, 'b' => 2]);

        $seen = [];

        foreach ($d as $k => $v) {

            $seen[] = $k;

            if ($k === 'a') {

                $d->addKeyValue('z', 99); // snapshot yoksa sonsuz dongu tuzaqi

            }

        }

        $this->assertSame(['a', 'b'], $seen);

    }


    public function testSnapshotInChainEngine(): void

    {

        // Zincir motorda canli _chains okuma riski (kesif P2b).

        $d = new Dictionary(null, new F21DictFixedHashComparer());

        $d->addKeyValue('a', 1);

        $d->addKeyValue('b', 2);

        $d->addKeyValue('c', 3);

        $seen = [];

        foreach ($d as $k => $v) {

            $seen[] = $k;

            if ($k === 'a') {

                $d->removeByKey('b');

            }

        }

        $this->assertSame(['a', 'b', 'c'], $seen);

    }


    public function testMixedPlacementParity(): void

    {

        // Kesif P2c (madde 4.2): karisik yerlesimde (tekil + sentinel bucket)

        // foreach = toArray = toList = json = getKeys = getValues.

        $d = new Dictionary(null, new F22DictMixedHashComparer());

        $d->addKeyValue('a', 1);

        $d->addKeyValue('b', 2);

        $d->addKeyValue('c', 3);

        $d->addKeyValue('d', 4);

        $foreachPairs = [];

        foreach ($d as $k => $v) {

            $foreachPairs[] = [$k, $v];

        }

        $listPairs = [];

        foreach ($d->toList() as $kvp) {

            $listPairs[] = [$kvp->getKey(), $kvp->getValue()];

        }

        $this->assertSame([['a', 1], ['b', 2], ['c', 3], ['d', 4]], $foreachPairs);

        $this->assertSame($foreachPairs, $d->toArray());

        $this->assertSame($foreachPairs, $listPairs);

        $this->assertSame($foreachPairs, $d->jsonSerialize());

        $this->assertSame(['a', 'b', 'c', 'd'], $d->getKeys()->toArray());

        $this->assertSame([1, 2, 3, 4], $d->getValues()->toArray());

    }


    public function testAsEnumerableDoubleConsumption(): void

    {

        // M6 kusuru kilidi: ayni ornek iki tam tuketim + iki PARALEL tuketici

        // (eski getIterator() SONUCU sabitleme paralelde cursor paylasirdi).

        $d = new Dictionary(['a' => 1, 'b' => 2, 'c' => 3]);

        $en = $d->asEnumerable();

        $this->assertSame([1, 2, 3], $en->toArray());

        $this->assertSame([1, 2, 3], $en->toArray());

        $sum = 0;

        foreach ($en as $v) {

            foreach ($en as $w) {

                $sum += $w;

            }

            break; // tek dis tur yeter — ic tur 1+2+3

        }

        $this->assertSame(6, $sum);

    }


    public function testGetKeysValuesDoubleConsumption(): void

    {

        $d = new Dictionary(['a' => 1, 'b' => 2]);

        $keys = $d->getKeys();

        $values = $d->getValues();

        $this->assertSame(['a', 'b'], $keys->toArray());

        $this->assertSame(['a', 'b'], $keys->toArray());

        $this->assertSame([1, 2], $values->toArray());

        $this->assertSame([1, 2], $values->toArray());

    }


    public function testGetKeysKeySemantics(): void

    {

        // OnlyKeys modu paritesi: current = gercek anahtar, key = 0..n-1.

        $d = new Dictionary(['x' => 10, 'y' => 20]);

        $indexed = [];

        foreach ($d->getKeys() as $k => $v) {

            $indexed[$k] = $v;

        }

        $this->assertSame([0 => 'x', 1 => 'y'], $indexed);

    }


    public function testEmptyEngineWalkSafety(): void

    {

        $d = new Dictionary();

        $this->assertSame([], iterator_to_array($d->getIterator()));

        $this->assertSame([], $d->getKeys()->toArray());

        $this->assertSame(0, $d->asEnumerable()->count());

    }


    #endregion



    #region F.21-3: yuzey kilitleri



    public function testRemoveAndOutValueRenamedNoAlias(): void

    {

        // F.21-3 K-9: removeAndOutValue -> removeByKeyAndOutValue

        // (.NET Remove(TKey, out TValue) paritesi; alias YOK — 2.20 kalibi).

        $this->assertFalse(

            method_exists(Dictionary::class, 'removeAndOutValue'),

            'Eski ad removeAndOutValue kalmamali.'

        );

        $this->assertTrue(method_exists(Dictionary::class, 'removeByKeyAndOutValue'));

    }



    public function testRemoveByKeyAndOutValueNullKeyThrows(): void

    {

        // removeByKey AILESINDENDIR: null'da ATAR (try* degil).

        $d = new Dictionary(['a' => 1]);

        $this->expectException(InvalidArgumentException::class);

        $d->removeByKeyAndOutValue(null, $out);

    }



    public function testRemoveByKeyAndOutValueClearsOutValueOnMiss(): void

    {

        $d = new Dictionary(['a' => 1]);

        $out = 'kalan-deger';

        $this->assertFalse($d->removeByKeyAndOutValue('yok', $out));

        $this->assertNull($out);

        $this->assertSame(1, $d->count());

    }



    public function testInterfaceDocblockDeclaresKeyValuePairList(): void

    {

        // K-8: DictionaryInterface::toList() docblock'u ListInterface<TValue>

        // diyordu; gercek cikis KeyValuePair.

        $doc = (new ReflectionMethod(DictionaryInterface::class, 'toList'))->getDocComment();

        $this->assertIsString($doc);

        $this->assertStringContainsString('ListInterface<KeyValuePair<TKey, TValue>>', $doc);

        $this->assertStringNotContainsString('@return ListInterface<TValue>', $doc);

    }



    public function testGetKeysDoesNotInheritConstructorComparer(): void

    {

        // F.21-3 K-4 KARARI: getKeys/getValues ctor comparer'ini MIRAS ALMAZ

        // (Default kullanir). Kilit: yon degisirse test kirilsin.

        $d = new Dictionary(null, new F21DictCaseInsensitiveComparer());

        $d->addKeyValue('Anahtar', 1);



        $this->assertTrue($d->containsKey('anahtar'), 'koleksiyon ctor CI saygili');

        $this->assertFalse(

            $d->getKeys()->containsItem('anahtar'),

            'getKeys ctor CI tasimamali (Default/birebir).'

        );

        $this->assertTrue($d->getKeys()->containsItem('Anahtar'));

    }



    #endregion

}
