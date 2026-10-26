<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Stack;
use PHPUnit\Framework\TestCase;

/**
 * Stack: CollectionInterface + LIFO (push/pop/peek).
 */
class StackTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $s = new Stack();
        $this->assertInstanceOf(CollectionInterface::class, $s);
        $this->assertSame(0, $s->count());
    }

    public function testConstructFromIterable(): void
    {
        $s = new Stack([1, 2, 3]);
        $this->assertSame(3, $s->count());
        // Son eklenen (3) tepede
        $this->assertSame(3, $s->peek());
    }

    public function testPushPop(): void
    {
        $s = new Stack();
        $s->push(1);
        $s->push(2);
        $s->push(3);

        $this->assertSame(3, $s->pop());
        $this->assertSame(2, $s->pop());
        $this->assertSame(1, $s->pop());
        $this->assertSame(0, $s->count());
    }

    public function testPeek(): void
    {
        $s = new Stack([1, 2, 3]);
        $this->assertSame(3, $s->peek());
        // peek öğeyi çıkarmaz
        $this->assertSame(3, $s->count());
    }

    public function testPeekEmptyThrows(): void
    {
        $s = new Stack();
        $this->expectException(InvalidOperationException::class);
        $s->peek();
    }

    public function testPopEmptyThrows(): void
    {
        $s = new Stack();
        $this->expectException(InvalidOperationException::class);
        $s->pop();
    }

    public function testTryPeek(): void
    {
        $s = new Stack([1, 2]);
        $this->assertTrue($s->tryPeek($v));
        $this->assertSame(2, $v);

        $s->clear();
        $this->assertFalse($s->tryPeek($v));
        $this->assertNull($v);
    }

    public function testTryPop(): void
    {
        $s = new Stack([1, 2]);
        $this->assertTrue($s->tryPop($v));
        $this->assertSame(2, $v);
        $this->assertSame(1, $s->count());

        $s->clear();
        $this->assertFalse($s->tryPop($v));
        $this->assertNull($v);
    }

    public function testAddIsPush(): void
    {
        $s = new Stack();
        $s->add(10);
        $this->assertSame(10, $s->peek());
    }

    public function testAddRange(): void
    {
        $s = new Stack([1]);
        $s->addRange([2, 3]);
        $this->assertSame(3, $s->count());
        $this->assertSame(3, $s->peek());
    }

    public function testContains(): void
    {
        $s = new Stack([1, 2, 3]);
        $this->assertTrue($s->contains(2));
        $this->assertFalse($s->contains(99));
    }

    public function testRemove(): void
    {
        $s = new Stack([1, 2, 3, 2]);
        $this->assertTrue($s->remove(2));
        $this->assertSame(3, $s->count());
        $this->assertFalse($s->remove(99));
    }

    public function testClear(): void
    {
        $s = new Stack([1, 2, 3]);
        $s->clear();
        $this->assertSame(0, $s->count());
    }

    public function testCountWithPredicate(): void
    {
        $s = new Stack([1, 2, 3, 4, 5, 6]);
        $this->assertSame(6, $s->count());
        $this->assertSame(3, $s->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testToArrayIsPopOrder(): void
    {
        $s = new Stack([1, 2, 3]);
        // toArray() = pop sirasi (TEPE ONCE) — foreach ile birebir ayni (madde 4.2).
        // .NET paritesi: Stack<T>.ToArray() "in the same order Pop would return".
        $this->assertSame([3, 2, 1], $s->toArray());
    }

    public function testToArrayMatchesForeachAndEnumerable(): void
    {
        // ILKE KILIDI: toArray, foreach ve asEnumerable HICBIR ZAMAN farkli
        // sira uretmez (madde 4.2, 18.10.2026 kullanici karari).
        $s = new Stack(['a', 'b', 'c']);

        $viaForeach = [];
        foreach ($s as $v) {
            $viaForeach[] = $v;
        }

        $this->assertSame($viaForeach, $s->toArray());
        $this->assertSame(
            $viaForeach,
            iterator_to_array($s->asEnumerable(), false),
            'asEnumerable ile toArray sirasi ayni olmali'
        );
        // toArray tuketmez / mutasyon yapmaz:
        $this->assertSame(3, $s->count());
        $this->assertSame('c', $s->peek());
    }

    public function testToArrayMatchesPopSequence(): void
    {
        // toArray sirasi, ayri bir ayni yiginin pop dizisiyle birebir ayni olmali.
        $s = new Stack([5, 9, 2, 7]);
        $expected = $s->toArray();

        $drain = new Stack([5, 9, 2, 7]);
        $popped = [];
        while ($drain->count() > 0) {
            $popped[] = $drain->pop();
        }
        $this->assertSame($popped, $expected);
    }

    public function testIteratorIsLifo(): void
    {
        $s = new Stack([1, 2, 3]);
        $collected = [];
        foreach ($s as $v) {
            $collected[] = $v;
        }
        $this->assertSame([3, 2, 1], $collected);
    }

    public function testAsEnumerable(): void
    {
        $s = new Stack([1, 2, 3]);
        $en = $s->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(6, $en->sum());
    }

    public function testJsonSerialize(): void
    {
        $s = new Stack([1, 2, 3]);
        // JSON cikisi = toArray() = pop sirasi (tepe once). Ayni koleksiyonun
        // iki disa aktarim kapisi arasinda sira farki yoktur (madde 4.2).
        $this->assertSame('[3,2,1]', json_encode($s));
    }

    public function testSerializeRoundTrip(): void
    {
        $s = new Stack([1, 2, 3]);
        $restored = unserialize(serialize($s));
        $this->assertInstanceOf(Stack::class, $restored);
        $this->assertSame(3, $restored->count());
        $this->assertSame(3, $restored->peek());
    }

    #region F.21-10a: serialize sozlesmesi (madde 3.1/3.6/3.8)

    public function testSerializableSurfaceRemoved(): void
    {
        // Madde 3.1 (F.21-10a): Serializable + serialize()/unserialize()
        // SILINDI — filtresiz unserialize() tasiyiciligi gadget yuzeyiydi
        // (probe P13b: gomulu nesnenin __wakeup'u tetikleniyordu).
        $this->assertFalse(is_subclass_of(Stack::class, \Serializable::class));
        $this->assertFalse(method_exists(Stack::class, 'serialize'));
        $this->assertFalse(method_exists(Stack::class, 'unserialize'));
    }

    public function testSerializePayloadSchema(): void
    {
        // Madde 3.6: v etiketi ZORUNLU; d = depolama listesi (dip-once).
        $s = new Stack([1, 2, 3]);
        $this->assertSame(
            ['v' => 1, 'd' => [1, 2, 3]],
            $s->__serialize()
        );
    }

    public function testSerializeRoundTripPreservesFullOrder(): void
    {
        $s = new Stack(['a', 'b', 'c']);
        $restored = unserialize(serialize($s));
        $this->assertInstanceOf(Stack::class, $restored);
        $this->assertSame($s->toArray(), $restored->toArray());
        $this->assertSame('c', $restored->peek());
    }

    public function testUnserializeRejectsLegacyPayloadWithoutVersion(): void
    {
        // BILINCLI KIRILMA: v etiketi olmayan eski payload okunmaz —
        // sessiz bozuk okuma yerine InvalidArgumentException.
        $this->expectException(InvalidArgumentException::class);
        (new Stack())->__unserialize(['d' => [1, 2]]);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidPayloadProvider(): array
    {
        return [
            'bos'            => [[]],
            'd_yok'          => [['v' => 1]],
            'd_scalar'       => [['v' => 1, 'd' => 5]],
            'd_null'         => [['v' => 1, 'd' => null]],
            'd_string'       => [['v' => 1, 'd' => 'abc']],
            'v_bos_sifir'    => [['v' => 0, 'd' => [1]]],
            'v_ikinci_surum' => [['v' => 2, 'd' => [1]]],
        ];
    }

    /**
     * @dataProvider invalidPayloadProvider
     */
    public function testUnserializeRejectsInvalidPayload(array $payload): void
    {
        // Madde 3.8: dogrulama ZORUNLU — onceki hali ham TypeError/Warning
        // sizdiriyordu (probe P2 A/B/C vakalari).
        $this->expectException(InvalidArgumentException::class);
        (new Stack())->__unserialize($payload);
    }
    public function testUnserializeRepairsKeyedPayload(): void
    {
        // Probe D vakasi: anahtarli dizi payloadi once count dogru ama
        // peek/foreach KIRIK koleksiyon uretiyordu; simdi array_values ile
        // liste degismezine cekilir — peek/pop/foreach TUTARLI.
        $s = new Stack();
        $s->__unserialize(['v' => 1, 'd' => ['a' => 10, 'b' => 20]]);
        $this->assertSame(2, $s->count());
        $this->assertSame(20, $s->peek());
        $this->assertSame([20, 10], $s->toArray());
        $this->assertSame([20, 10], iterator_to_array($s, false));
    }

    public function testUnserializeRepairsSparsePayload(): void
    {
        // Probe E/P17 vakasi: seyrek dizi → peek=NULL + pop='y' CELISKISI
        // vardi; simdi yapisal kapanir.
        $s = new Stack();
        $s->__unserialize(['v' => 1, 'd' => [7 => 'x', 9 => 'y']]);
        $this->assertSame(2, $s->count());
        $this->assertSame('y', $s->peek());
        $this->assertSame('y', $s->pop());
        $this->assertSame('x', $s->pop());
    }

    #endregion F.21-10a serialize

    #region F.21-10a: addRange (D2) + remove yon kurali (D4)

    public function testAddRangeAcceptsStringKeyedArray(): void
    {
        // Probe P12: spread kalibi string anahtarli girdide
        // ArgumentCountError ile cokuyordu; degerler anahtarsiz eklenir
        // (ArrayList/Queue davranis hizasi).
        $s = new Stack([1]);
        $s->addRange(['a' => 10, 'b' => 20]);
        $this->assertSame(3, $s->count());
        $this->assertSame(20, $s->peek());
        $this->assertSame([20, 10, 1], $s->toArray());
    }

    public function testAddRangeAcceptsStringKeyedTraversable(): void
    {
        $s = new Stack([1]);
        $s->addRange(new \ArrayIterator(['a' => 10, 'b' => 20]));
        $this->assertSame([20, 10, 1], $s->toArray());
    }

    public function testAddRangeTraversableSnapshot(): void
    {
        // ArrayList B-1 kalibi: Traversable girdide snapshot — kendi-ureten
        // girdi sonsuz dongu uretemez, kopyasi eklenir.
        $s = new Stack();
        $g = (function () use ($s): \Generator {
            for ($i = 0; $i < 10; $i++) {
                $s->push(-1); // girdi tuketilirken koleksiyonu buyutur
                yield $i;
            }
        })();
        $s->addRange($g);
        $this->assertSame(20, $s->count());
    }

    public function testRemoveFollowsAccessOrder(): void
    {
        // D4 YON KURALI (Queue madde 1.8 hizasi): erisim sirasi yonunde
        // (TEPE → dip) ILK eslesen silinir. Depolama [a,b,c,b]; tepeye en
        // yakin 'b' (son eleman) silinir → kalan tepe-once [c,b,a].
        $s = new Stack(['a', 'b', 'c', 'b']);
        $this->assertTrue($s->remove('b'));
        $this->assertSame(['c', 'b', 'a'], $s->toArray());
        $this->assertSame(3, $s->count());
    }

    #endregion F.21-10a addRange/remove

    #region F.21-10a: clone (madde 11 + 2.23 kontrolu)

    public function testCloneIndependence(): void
    {
        // COW ile native array zaten bagimsiz; tembel cache yok → __clone
        // GEREKMIYOR (HashSet C-1 emsali: davranis + yokluk kilidi).
        $a = new Stack([1, 2, 3]);
        $b = clone $a;
        $b->push(4);
        $this->assertSame(3, $a->count());
        $this->assertSame(4, $b->count());
        $this->assertSame(3, $a->peek());
        $this->assertSame(4, $b->peek());
    }

    public function testNoCloneMethodDefined(): void
    {
        $this->assertFalse(
            (new \ReflectionClass(Stack::class))->hasMethod('__clone'),
            'Stack COW ile zaten bagimsiz; __clone gereksiz (madde 2.23).'
        );
    }

    #endregion F.21-10a clone

    #region F.21-10b: Faz C (madde 4.12) — uretici govde + yuzey kilitleri

    public function testGetIteratorFreshGeneratorAndSurfaceRemoved(): void
    {
        // 4.12: uretici govde koleksiyonda — getIterator() taze Generator;
        // StackIterator sinifi ve createIterator() SILINDI.
        $s = new Stack([1]);
        $this->assertInstanceOf(\Generator::class, $s->getIterator());
        $this->assertFalse(method_exists(Stack::class, 'createIterator'));
        $this->assertFalse(
            class_exists('Gek\\Collections\\Iterators\\StackIterator'),
            'StackIterator sinifi Faz C ile kalkmali.'
        );
    }

    public function testGeneratorSingleConsumption(): void
    {
        // 4.12 sozlesmesi: ayni uretici ikinci turda bos/kapali — taze
        // getIterator()/asEnumerable() sart (7b/8b/9b emsali bilincli fark).
        $s = new Stack([1, 2, 3]);
        $it = $s->getIterator();
        $first = iterator_to_array($it, false);
        $this->assertSame([3, 2, 1], $first);
        $this->expectException(\Throwable::class);
        iterator_to_array($it, false);
    }

    public function testIteratorKeysMatchToArrayKeys(): void
    {
        // I-3 kilidi: anahtar ureticinin kendi 0..n-1 sayaci — depolama
        // indeksi DISA SIZMAZ; foreach anahtarlari array_keys(toArray()) ile
        // birebir ayni (eski: {2,1,0} vs [0,1,2] celiskisi).
        $s = new Stack(['a', 'b', 'c']);
        $fk = [];
        foreach ($s as $k => $v) {
            $fk[$k] = $v;
        }
        $this->assertSame(array_keys($s->toArray()), array_keys($fk));
        $this->assertSame([0, 1, 2], array_keys($fk));
        $this->assertSame(['c', 'b', 'a'], array_values($fk));
    }

    public function testIteratorSnapshotDuringPop(): void
    {
        // I-2 kilidi (madde 4.10): tur ici pop — snapshot, exception YOK,
        // NULL sizintisi YOK (eski: govde CANLI okuyordu).
        $s = new Stack([1, 2, 3, 4, 5]);
        $out = [];
        foreach ($s as $v) {
            $out[] = $v;
            $s->pop();
        }
        $this->assertSame([5, 4, 3, 2, 1], $out);
        $this->assertSame(0, $s->count());
    }

    public function testIteratorSnapshotDuringClear(): void
    {
        // I-2 kilidi: tur ici clear — eski hali [5,null,null,null,null] +
        // 4 "Undefined array key" uyarisi uretiyordu (probe P4).
        $s = new Stack([1, 2, 3, 4, 5]);
        $out = [];
        foreach ($s as $v) {
            $out[] = $v;
            $s->clear();
        }
        $this->assertSame([5, 4, 3, 2, 1], $out);
        $this->assertSame(0, $s->count());
    }

    public function testIteratorSnapshotDuringPush(): void
    {
        // Eylemin ekledigi oge bu tura YANSIMAZ (COW snapshot, 4.10).
        $s = new Stack([1, 2, 3]);
        $out = [];
        foreach ($s as $v) {
            $out[] = $v;
            $s->push(99);
        }
        $this->assertSame([3, 2, 1], $out);
        $this->assertSame(6, $s->count());
        $this->assertSame(99, $s->peek());
    }

    public function testAsEnumerableDoubleConsumption(): void
    {
        // 4.12: asEnumerable() koleksiyonu sarar — ayni Enumerable iki kez
        // tuketilebilir (eski: getIterator() SONUCU sabitleniyordu, M6
        // kusuru; 7b/8b/9b emsali).
        $s = new Stack([1, 2, 3]);
        $en = $s->asEnumerable();
        $this->assertSame([3, 2, 1], iterator_to_array($en, false));
        $this->assertSame([3, 2, 1], iterator_to_array($en, false));
    }

    public function testAsEnumerableCountChannelIsO1(): void
    {
        // Sayim O(1) kanali: koleksiyonun kendi Countable kapisindan gecer.
        $s = new Stack(range(1, 1000));
        $en = $s->asEnumerable();
        $count = 0;
        $this->assertTrue($en->tryGetNonEnumeratedCount($count));
        $this->assertSame(1000, $count);
        $this->assertSame(1000, $en->count());
    }

    public function testEmptyStackInConcatChain(): void
    {
        // Madde 60 (PHP bug #60961): bos koleksiyon = bos generator;
        // ConcatIterator zinciri bos kaynakla KIRILMAZ.
        $empty = new Stack();
        $full  = new Stack([1, 2, 3]);
        $this->assertSame(
            [3, 2, 1],
            $empty->asEnumerable()->concat($full)->toArray(false)
        );
        $this->assertSame(
            [3, 2, 1],
            $full->asEnumerable()->concat($empty)->toArray(false)
        );
    }

    #endregion F.21-10b Faz C
}
