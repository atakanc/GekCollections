<?php

namespace Gek\Collections\Tests\Collections;

use ArrayIterator;
use Gek\Collections\Contracts\EquatableInterface;
use Gek\Collections\Contracts\QueueInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Queue;
use PHPUnit\Framework\TestCase;

/**
 * Queue: QueueInterface + FIFO (enqueue/dequeue/peek).
 *
 * F.5a: dizi tabanli `array_shift` surumu silindi (O(n) dequeue).
 * F.19-2 (DECISIONS 1.8): sinif composition'a gecti — `extends SplQueue`
 * birakildi, kendi storage + head index geldi (dequeue O(1) amortize).
 * Arayuz artik `CollectionInterface`'ten turer: add/addRange/contains/remove
 * MEVCUT (onceki "DAR arayuz" karari LSP duvarinin kaldirilmasiyla gectersiz
 * lasti).
 */
class QueueTest extends TestCase
{
    public function testConstructEmpty(): void
    {
        $q = new Queue();
        $this->assertInstanceOf(QueueInterface::class, $q);
        $this->assertSame(0, $q->count());
    }

    public function testConstructFromIterable(): void
    {
        $q = new Queue([1, 2, 3]);
        $this->assertSame(3, $q->count());
        // İlk eklenen (1) başta
        $this->assertSame(1, $q->peek());
    }

    public function testEnqueueDequeue(): void
    {
        $q = new Queue();
        $q->enqueue(1);
        $q->enqueue(2);
        $q->enqueue(3);

        $this->assertSame(1, $q->dequeue());
        $this->assertSame(2, $q->dequeue());
        $this->assertSame(3, $q->dequeue());
        $this->assertSame(0, $q->count());
    }

    public function testPeek(): void
    {
        $q = new Queue([1, 2, 3]);
        $this->assertSame(1, $q->peek());
        // peek öğeyi çıkarmaz
        $this->assertSame(3, $q->count());
    }

    public function testPeekEmptyThrows(): void
    {
        // F.21-11b (D4, madde 38 REVIZYONU): bos kuyrukta null DEGIL
        // InvalidOperationException — .NET Queue<T>.Peek() paritesi ve
        // Stack::peek() hizasi. ESKI DAVRANIS: sessiz null (SPL guard mirasi).
        $q = new Queue();
        $this->expectException(InvalidOperationException::class);
        $q->peek();
    }

    public function testTryPeek(): void
    {
        // D4 (.NET Queue<T>.TryPeek paritesi): bos kuyruk durum hatasi DEGIL.
        $q = new Queue([7, 8]);
        $this->assertTrue($q->tryPeek($r));
        $this->assertSame(7, $r);
        $this->assertSame(2, $q->count(), 'tryPeek tuketmez');

        $q->dequeue();
        $q->dequeue();
        $this->assertFalse($q->tryPeek($r));
        $this->assertNull($r, 'basarisiz denemede result nulllanir');
    }

    public function testTryDequeue(): void
    {
        // D4 (.NET Queue<T>.TryDequeue paritesi): sikistirma mantiginin tek
        // kaynagi — dequeue buraya devreder.
        $q = new Queue([1, 2]);
        $this->assertTrue($q->tryDequeue($r));
        $this->assertSame(1, $r);
        $this->assertSame(1, $q->count());

        $this->assertTrue($q->tryDequeue($r));
        $this->assertSame(2, $r);
        $this->assertSame(0, $q->count());

        $this->assertFalse($q->tryDequeue($r));
        $this->assertNull($r, 'basarisiz denemede result nulllanir');
        $this->assertSame(0, $q->count());
    }

    public function testTryDequeueDrivesCompaction(): void
    {
        // tryDequeue sikistirma mantiginin TEK kaynagi: 200 enqueue + 150
        // tryDequeue compactioni tetikler, FIFO bozulmaz.
        $q = new Queue(range(1, 200));
        for ($i = 1; $i <= 150; $i++) {
            $this->assertTrue($q->tryDequeue($r));
            $this->assertSame($i, $r);
        }
        $this->assertSame(50, $q->count());
        $this->assertSame(range(151, 200), $q->toArray());
    }

    public function testClear(): void
    {
        $q = new Queue([1, 2, 3]);
        $q->clear();
        $this->assertSame(0, $q->count());
    }

    public function testCountWithPredicate(): void
    {
        $q = new Queue([1, 2, 3, 4, 5, 6]);
        $this->assertSame(6, $q->count());
        $this->assertSame(3, $q->asEnumerable()->count(fn($v) => $v % 2 === 0));
    }

    public function testIteratorIsFifo(): void
    {
        $q = new Queue([1, 2, 3]);
        $collected = [];
        foreach ($q as $v) {
            $collected[] = $v;
        }
        $this->assertSame([1, 2, 3], $collected);
    }

    public function testAsEnumerable(): void
    {
        $q = new Queue([1, 2, 3]);
        $en = $q->asEnumerable();
        $this->assertInstanceOf(Enumerable::class, $en);
        $this->assertSame(6, $en->sum());
    }

    // ---- F.19-2: composition + CollectionInterface sozlesmeleri (DECISIONS 1.8) ----

    public function testCompositionSurface(): void
    {
        $q = new Queue();

        // Mirasla gelen yuzeyler KALKTI (DECISIONS 1.8 dort ihlal)
        $this->assertNotInstanceOf(\SplQueue::class, $q);
        $this->assertNotInstanceOf(\SplDoublyLinkedList::class, $q);
        $this->assertNotInstanceOf(\Iterator::class, $q);
        $this->assertNotInstanceOf(\ArrayAccess::class, $q);

        // Zorunlu set (DECISIONS 4.1) + yeni arayuz hiyerarsisi (madde 1.8)
        $this->assertInstanceOf(QueueInterface::class, $q);
        $this->assertInstanceOf(\Gek\Collections\Contracts\CollectionInterface::class, $q);
        $this->assertInstanceOf(\Countable::class, $q);
        $this->assertInstanceOf(\IteratorAggregate::class, $q);
        $this->assertInstanceOf(\JsonSerializable::class, $q);
    }

    public function testAddIsAliasForEnqueue(): void
    {
        $q = new Queue();
        $q->add(1);
        $q->add(2);
        $this->assertSame(1, $q->dequeue());
        $this->assertSame(2, $q->dequeue());
    }

    public function testAddRange(): void
    {
        $q = new Queue();
        $q->addRange([1, 2]);
        $q->addRange(new ArrayIterator([3]));
        $this->assertSame([1, 2, 3], $q->toArray());
    }

    public function testContainsUsesDefaultEquality(): void
    {
        $q = new Queue([1, '1', 2]);
        $this->assertTrue($q->contains(1));
        $this->assertTrue($q->contains('1'));   // varsayilan ===: ayri uyeler, ikisi de var
        $this->assertFalse($q->contains(3));
        $this->assertFalse($q->contains(true)); // 1 ile koleksiyon degil (strict)
    }

    public function testRemoveFollowsAccessDirection(): void
    {
        // YON KURALI (madde 1.8): dequeue tarafi (head) yonunde ILK eslesen.
        $a = 'a';
        $q = new Queue([$a, 'b', $a]);

        $this->assertTrue($q->remove($a));
        // Ilk 'a' cikti; kalanlarin sirasi korundu: [b, a]
        $this->assertSame(['b', 'a'], $q->toArray());
        $this->assertSame('b', $q->dequeue());
    }

    public function testRemoveNotFoundReturnsFalse(): void
    {
        $q = new Queue([1, 2]);
        $this->assertFalse($q->remove(99));
        $this->assertSame(2, $q->count());
    }

    public function testDequeueEmptyThrows(): void
    {
        $q = new Queue();
        // .NET Queue<T>.Dequeue() paritesi: bos kuyruk durum hatasi.
        $this->expectException(InvalidOperationException::class);
        $q->dequeue();
    }

    public function testJsonSerialize(): void
    {
        $q = new Queue([1, 2, 3]);
        $this->assertSame([1, 2, 3], $q->jsonSerialize());
        // DECISIONS 4.1 gerekcesi: JsonSerializable yoksa json_encode sessiz {} uretirir.
        $this->assertSame('[1,2,3]', json_encode($q));
    }

    public function testForeachDoesNotConsume(): void
    {
        $q = new Queue([1, 2, 3]);
        $first = iterator_to_array($q->getIterator(), false);
        $second = iterator_to_array($q->getIterator(), false);
        $this->assertSame([1, 2, 3], $first);
        $this->assertSame([1, 2, 3], $second);
        $this->assertSame(3, $q->count());
    }

    public function testAsEnumerableCountDoesNotRecurse(): void
    {
        // Eski SplWrapperRegressionTest::testQueueCountDoesNotRecurse mirasi:
        // Enumerable'in Countable hizli yolu Queue::count() ile sonlanmali.
        $q = new Queue(['a', 'b', 'c']);
        $this->assertSame(3, $q->count());
        $this->assertSame(2, $q->asEnumerable()->count(fn($v) => $v !== 'b'));
        $this->assertSame(3, $q->count(), 'callable sayimdan sonra duz count korunmali');
    }

    public function testCompactionKeepsFifoInvariant(): void
    {
        // Tembel sikistirma (head >= 64 ve head*2 >= n) sonrasi tutarlilik.
        $q = new Queue();
        for ($i = 0; $i < 200; $i++) {
            $q->enqueue($i);
        }
        for ($i = 0; $i < 150; $i++) {
            $this->assertSame($i, $q->dequeue());
        }
        for ($i = 200; $i < 250; $i++) {
            $q->enqueue($i);
        }

        $this->assertSame(100, $q->count());
        $this->assertSame(150, $q->peek());

        $expected = array_merge(range(150, 199), range(200, 249));
        $this->assertSame($expected, $q->toArray());

        // Tam tuketim sirasi da FIFO kalmali.
        foreach ($expected as $v) {
            $this->assertSame($v, $q->dequeue());
        }
        $this->assertSame(0, $q->count());
    }

    public function testClearAfterPartialDrain(): void
    {
        $q = new Queue(range(1, 100));
        $q->dequeue();
        $q->clear();
        $this->assertSame(0, $q->count());
        // F.21-11b (D4): bos kuyrukta peek artik atiyor; sessiz kontrol tryPeek.
        $this->assertFalse($q->tryPeek($r));
        $q->enqueue('yeniden');
        $this->assertSame(['yeniden'], $q->toArray());
    }

    #region F.21-11a: serialize sozlesmesi (madde 3.2/3.6/3.8)

    public function testSerializePayloadSchemaIsFifoLiveList(): void
    {
        // Madde 3.2/3.4: payload = surum etiketi + CANLI listenin FIFO
        // kopyasi. head sayaci ve olu slotlar payload'a GIRMEZ.
        $q = new Queue([1, 2, 3]);
        $this->assertSame(['v' => 1, 'd' => [1, 2, 3]], $q->__serialize());

        $q->dequeue();
        $q->dequeue();
        $q->enqueue(4);
        // items = [null, null, 3, 4], head = 2 → payload yalniz [3, 4]
        $this->assertSame(['v' => 1, 'd' => [3, 4]], $q->__serialize());
    }

    public function testSerializeDropsDeadSlots(): void
    {
        // Probe P4: 100 canli uye + 900 olu slotun varsayilan payloadi taze
        // kuyruktan BUYUKTU; simdi payload canli sayiyla orantili.
        $drained = new Queue(range(1, 1000));
        for ($i = 0; $i < 900; $i++) {
            $drained->dequeue();
        }
        $fresh = new Queue(range(901, 1000));
        $this->assertSame($fresh->toArray(), $drained->toArray());
        $this->assertSame(
            strlen(serialize($fresh)),
            strlen(serialize($drained)),
            'Olu slotlar payloada sizmamali.'
        );
    }

    public function testSerializeRoundTripPreservesOrderAndHead(): void
    {
        $q = new Queue(range(1, 10));
        for ($i = 0; $i < 4; $i++) {
            $q->dequeue();
        }
        $restored = unserialize(serialize($q));
        $this->assertInstanceOf(Queue::class, $restored);
        $this->assertSame($q->toArray(), $restored->toArray());
        $this->assertSame(6, $restored->count());
        $this->assertSame(5, $restored->peek());
        // Kurulum head=0 ile temiz: dequeue akisi ayni devam eder.
        $this->assertSame(5, $restored->dequeue());
        $this->assertSame(5, $restored->count());
    }

    public function testUnserializeRejectsLegacyDefaultPayload(): void
    {
        // BILINCLI KIRILMA: varsayilan (items+head) semali eski payload
        // okunmaz — sessiz bozuk okuma yerine InvalidArgumentException.
        $legacy = 'O:21:"Gek\\Collections\\Queue":2:{s:8:"' . "\0*\0" . 'items";a:2:{i:0;i:1;i:1;i:2;}s:7:"' . "\0*\0" . 'head";i:0;}';
        $this->expectException(InvalidArgumentException::class);
        unserialize($legacy);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function brokenPayloadProvider(): array
    {
        return [
            'bos'              => [[]],
            'd yok'            => [['v' => 1]],
            'v yok'            => [['d' => [1, 2]]],
            'd dizi degil'     => [['v' => 1, 'd' => 'abc']],
            'd null'           => [['v' => 1, 'd' => null]],
            'v string'         => [['v' => 'bir', 'd' => [1]]],
            'v desteklenmeyen' => [['v' => 2, 'd' => [1]]],
        ];
    }

    /**
     * @dataProvider brokenPayloadProvider
     */
    public function testUnserializeRejectsBrokenPayload(array $payload): void
    {
        // Madde 3.8: dogrulama ZORUNLU.
        $this->expectException(InvalidArgumentException::class);
        (new Queue())->__unserialize($payload);
    }

    public function testUnserializeRepairsKeyedPayload(): void
    {
        // Probe P5 items_anahtarli vakasi: anahtarli dizi foreach=[null,null]
        // sessiz bozuklugu uretiyordu; simdi liste degismezine cekilir.
        $q = new Queue();
        $q->__unserialize(['v' => 1, 'd' => ['x' => 10, 'y' => 20]]);
        $this->assertSame(2, $q->count());
        $this->assertSame([10, 20], $q->toArray());
        $this->assertSame(10, $q->peek());
        $this->assertSame([10, 20], iterator_to_array($q, false));
    }

    public function testUnserializeCannotForgeNegativeCount(): void
    {
        // Probe P6 kaniti: varsayilan payloadda head ile oynama count()
        // NEGATIF okuyordu (head=99 → count=-96). Yeni semada head alani
        // payloadda YOK — olumsuzluk yapidan imkânsiz.
        $q = new Queue([1, 2, 3]);
        $payload = $q->__serialize();
        $this->assertArrayNotHasKey('head', $payload);
        $q->__unserialize($payload);
        $this->assertSame(3, $q->count());
        $this->assertGreaterThanOrEqual(0, $q->count());
    }

    #endregion F.21-11a serialize

    #region F.21-11a: ctor null (D5) + esitlik semantigi kilidi (D3)

    public function testConstructAcceptsNull(): void
    {
        // D5: new Stack(null) ile hiza — onceki hali TypeError atiyordu.
        $q = new Queue(null);
        $this->assertSame(0, $q->count());
        $this->assertSame([], $q->toArray());
        $q->enqueue(1);
        $this->assertSame([1], $q->toArray());
    }

    public function testDefaultEqualitySemanticsUnchanged(): void
    {
        // D3 yalniz cagri kapisi degistirir ($eq(...) → equalsObjects) —
        // varsayilan esitlik semantigi (=== temelli strict) BIREBIR korunur.
        $q = new Queue([1, '1', 2]);
        $this->assertTrue($q->contains(1));
        $this->assertTrue($q->contains('1'));
        $this->assertFalse($q->contains(3));
        $this->assertFalse($q->contains(true));
    }

    public function testContainsAndRemoveRespectEquatableMembers(): void
    {
        // D3 semantiK kilidi: equalsObjects'un Equatable devri (madde 2.16)
        // contains/remove akislarinda GECERLI — cagri kapisi equalsObjects
        // oldugunun gozlemlenebilir kaniti (F.18 Q-4=B1 kalici semantigi).
        $x = new F21QueueEquatable(5);
        $q = new Queue([new F21QueueEquatable(7), $x]);
        $this->assertTrue($q->contains(new F21QueueEquatable(5)));
        $this->assertFalse($q->contains(new F21QueueEquatable(6)));

        $this->assertTrue($q->remove(new F21QueueEquatable(5)));
        $this->assertSame(1, $q->count());
        $this->assertSame(7, $q->peek()->cents);
    }

    #endregion F.21-11a ctor/esitlik

    #region F.21-11a: clone (madde 11 + 2.23 kontrolu)

    public function testCloneIndependence(): void
    {
        // COW ile native array zaten bagimsiz; tembel cache yok → __clone
        // GEREKMIYOR (HashSet/Stack C-1 emsali).
        $a = new Queue([1, 2, 3]);
        $b = clone $a;
        $b->enqueue(4);
        $b->dequeue();
        $this->assertSame([1, 2, 3], $a->toArray());
        $this->assertSame([2, 3, 4], $b->toArray());
    }

    public function testNoCloneMethodDefined(): void
    {
        $this->assertFalse(
            (new \ReflectionClass(Queue::class))->hasMethod('__clone'),
            'Queue COW ile zaten bagimsiz; __clone gereksiz (madde 2.23).'
        );
    }

    #endregion F.21-11a clone

    #region F.21-11b: iterator COW sozlesmesi (madde 4.10, D2)

    public function testMidLoopDequeueDoesNotAffectCurrentTour(): void
    {
        // Probe P1: eski govde CANLI okuyordu; dequeue sans eseri dogru
        // cikiyordu (iterator head onunde kosuyor) — kırılganlik, garanti
        // degildi. Simdi URETIM ani takma adlarini alir: tur sabit gorus.
        $q = new Queue([1, 2, 3, 4, 5]);
        $out = [];
        foreach ($q as $v) {
            $out[] = $v;
            $q->dequeue();
        }
        $this->assertSame([1, 2, 3, 4, 5], $out);
        $this->assertSame(0, $q->count());
    }

    public function testMidLoopClearDoesNotLeakNulls(): void
    {
        // Probe P1 kaniti: tur ici clear → [1,null,null,null,null] + 4
        // "Undefined array key" uyarisi. COW takma adi ile vaka kapandi.
        $q = new Queue([1, 2, 3, 4, 5]);
        $out = [];
        $warnings = [];
        set_error_handler(function (int $no, string $msg) use (&$warnings): bool {
            $warnings[] = $msg;
            return true;
        });
        try {
            foreach ($q as $v) {
                $out[] = $v;
                $q->clear();
            }
        } finally {
            restore_error_handler();
        }
        $this->assertSame([1, 2, 3, 4, 5], $out);
        $this->assertSame([], $warnings, 'Null sizintisi/uyari beklenmiyordu.');
        $this->assertSame(0, $q->count());
    }

    public function testMidLoopRemoveDoesNotLeakNulls(): void
    {
        // Probe P1 kaniti: tur ici remove → [1,2,4,5,null] + uyari.
        $q = new Queue([1, 2, 3, 4, 5]);
        $out = [];
        $warnings = [];
        set_error_handler(function (int $no, string $msg) use (&$warnings): bool {
            $warnings[] = $msg;
            return true;
        });
        try {
            foreach ($q as $v) {
                $out[] = $v;
                $q->remove(3);
            }
        } finally {
            restore_error_handler();
        }
        $this->assertSame([1, 2, 3, 4, 5], $out);
        $this->assertSame([], $warnings);
    }

    public function testMidLoopEnqueueIsNotSeen(): void
    {
        // Tur ici enqueue da bu tura YANSIMAZ (madde 4.10 sozlesmesi).
        $q = new Queue([1, 2, 3]);
        $out = [];
        foreach ($q as $v) {
            $out[] = $v;
            $q->enqueue(99);
        }
        $this->assertSame([1, 2, 3], $out);
        $this->assertSame([1, 2, 3, 99, 99, 99], $q->toArray());
    }

    public function testCompactionDoesNotBreakLiveIterator(): void
    {
        // Probe P12 kaniti: compaction (array_slice head kaymasi) sirasinda
        // canli iterator NULL donuyordu. COW ile iterator kendi kopyasinda
        // yurur; compaction onu ilgilendirmez.
        $q = new Queue(range(1, 200));
        $it = $q->getIterator();
        $it->rewind();
        $first = $it->current();
        for ($i = 0; $i < 150; $i++) {
            $q->dequeue(); // compaction tetiklenir (head>=64 && head*2>=n)
        }
        $it->next();
        $this->assertSame(1, $first);
        $this->assertSame(2, $it->current());
    }

    public function testIteratorKeysMatchArrayKeysOfToArray(): void
    {
        // Anahtar semantigi kilidi (Stack I-3 emsali): foreach anahtarlari =
        // array_keys(toArray()). dequeue sonrasi da 0..n-1 kalmali.
        $q = new Queue(['a', 'b', 'c']);
        $q->dequeue();
        $keys = [];
        foreach ($q as $k => $v) {
            $keys[] = $k;
        }
        $this->assertSame(array_keys($q->toArray()), $keys);
        $this->assertSame([0, 1], $keys);
    }

    public function testInterfaceExposesTrySurface(): void
    {
        // D4 arayuz kilidi: tryPeek/tryDequeue sozlesmenin parcasidir.
        $ri = new \ReflectionClass(QueueInterface::class);
        $this->assertTrue($ri->hasMethod('tryPeek'));
        $this->assertTrue($ri->hasMethod('tryDequeue'));
    }

    #endregion F.21-11b iterator COW
}

/**
 * Equatable uyeli test uyesi — F.21-11a D3 semantik kilidi icin
 * (adlandirilmis sinif: anonim sinif serialize edilemez, F.21-6a dersi).
 */
final class F21QueueEquatable implements EquatableInterface
{
    public function __construct(public int $cents)
    {
    }

    public function equals(mixed $other): bool
    {
        return $other instanceof self && $other->cents === $this->cents;
    }

    public function getHashCode(): int
    {
        return $this->cents;
    }
}
