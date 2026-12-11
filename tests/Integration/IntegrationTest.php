<?php

namespace Gek\Collections\Tests\Integration;

use Gek\Collections\ArrayList;
use Gek\Collections\Comparer;
use Gek\Collections\Dictionary;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\HashSet;
use Gek\Collections\LinkedList;
use Gek\Collections\Queue;
use Gek\Collections\Stack;
use PHPUnit\Framework\TestCase;

/**
 * Integration test: birden fazla koleksiyonun birlikte kullanıldığı
 * gerçek dünya senaryoları.
 */
class IntegrationTest extends TestCase
{
    // ---- Senaryo 1: E-ticaret sepeti -------------------------------------

    public function testShoppingCartPipeline(): void
    {
        // Ürünler (Dictionary: sku -> ürün)
        $products = new Dictionary();
        $products->addKeyValue('SKU-001', ['name' => 'Klavye', 'price' => 500, 'stock' => 10]);
        $products->addKeyValue('SKU-002', ['name' => 'Fare', 'price' => 200, 'stock' => 25]);
        $products->addKeyValue('SKU-003', ['name' => 'Monitör', 'price' => 3000, 'stock' => 5]);
        $products->addKeyValue('SKU-004', ['name' => 'Kablo', 'price' => 50, 'stock' => 100]);

        // Sepet (ArrayList: [sku, quantity])
        $cart = new ArrayList([
            ['sku' => 'SKU-001', 'qty' => 2],
            ['sku' => 'SKU-002', 'qty' => 1],
            ['sku' => 'SKU-003', 'qty' => 1],
            ['sku' => 'SKU-004', 'qty' => 5],
        ]);

        // Toplam tutar
        $total = $cart->asEnumerable()
            ->select(fn($item) => $products[$item['sku']]['price'] * $item['qty'])
            ->sum();
        $this->assertSame(500 * 2 + 200 * 1 + 3000 * 1 + 50 * 5, $total);

        // Stok kontrolü: sepetteki miktar > stok olan ürünler
        $outOfStock = $cart->asEnumerable()
            ->where(fn($item) => $item['qty'] > $products[$item['sku']]['stock'])
            ->select(fn($item) => $item['sku'])
            ->toArray();
        $this->assertSame([], $outOfStock);

        // İndirimli ürünler (200 TL altı)
        $cheapProducts = $products->asEnumerable()
            ->where(fn($v) => $v['price'] < 200)
            ->select(fn($v) => $v['name'])
            ->toArray();
        $this->assertSame(['Kablo'], $cheapProducts);
    }

    // ---- Senaryo 2: Öğrenci notları --------------------------------------

    /** @requires extension intl */
    public function testStudentGradesPipeline(): void
    {
        // Öğrenciler (Dictionary: id -> notlar)
        $students = new Dictionary();
        $students->addKeyValue(1, ['name' => 'Ali', 'math' => 85, 'sci' => 90, 'eng' => 70]);
        $students->addKeyValue(2, ['name' => 'Ayşe', 'math' => 92, 'sci' => 88, 'eng' => 95]);
        $students->addKeyValue(3, ['name' => 'Mehmet', 'math' => 60, 'sci' => 75, 'eng' => 80]);
        $students->addKeyValue(4, ['name' => 'Fatma', 'math' => 78, 'sci' => 82, 'eng' => 88]);

        // Ortalama not > 85 olan öğrenciler
        $topStudents = $students->asEnumerable()
            ->where(fn($s) => ($s['math'] + $s['sci'] + $s['eng']) / 3 > 85)
            ->select(fn($s) => $s['name'])
            ->toArray();
        $this->assertEqualsCanonicalizing(['Ayşe'], $topStudents);

        // Matematik ortalaması
        $mathAvg = $students->asEnumerable()
            ->select(fn($s) => $s['math'])
            ->average();
        $this->assertEquals(78.75, $mathAvg);

        // En yüksek matematik notu
        $bestMath = $students->asEnumerable()
            ->maxBy(fn($s) => $s['math'])['name'];
        $this->assertSame('Ayşe', $bestMath);

        // Not dağılımı (groupBy)
        $byGrade = $students->asEnumerable()
            ->groupBy(fn($s) => $s['math'] >= 80 ? 'A' : ($s['math'] >= 70 ? 'B' : 'C'))
            ->toArray();
        $this->assertCount(3, $byGrade);
    }

    // ---- Senaryo 3: Event log işleme -------------------------------------

    /** @requires extension intl */
    public function testEventLogProcessing(): void
    {
        // Event'ler (LinkedList: zaman sıralı)
        $events = new LinkedList([
            ['type' => 'login', 'user' => 'alice', 'ts' => 100],
            ['type' => 'view', 'user' => 'alice', 'ts' => 200],
            ['type' => 'purchase', 'user' => 'alice', 'ts' => 300],
            ['type' => 'login', 'user' => 'bob', 'ts' => 150],
            ['type' => 'view', 'user' => 'bob', 'ts' => 250],
            ['type' => 'logout', 'user' => 'alice', 'ts' => 400],
            ['type' => 'purchase', 'user' => 'bob', 'ts' => 350],
        ]);

        // Kullanıcı bazında grupla
        $byUser = $events->asEnumerable()
            ->groupBy(fn($e) => $e['user'])
            ->toArray();
        $this->assertCount(2, $byUser);

        // Alice'in event sayısı
        $aliceEvents = null;
        foreach ($byUser as $g) {
            if ($g->getKey() === 'alice') $aliceEvents = $g;
        }
        $this->assertSame(4, $aliceEvents->count());

        // Purchase event'leri
        $purchases = $events->asEnumerable()
            ->where(fn($e) => $e['type'] === 'purchase')
            ->toArray();
        $this->assertCount(2, $purchases);

        // Zaman sıralı (ts artan)
        $sorted = $events->asEnumerable()
            ->orderBy(fn($e) => $e['ts'], null)
            ->select(fn($e) => $e['type'])
            ->toArray();
        $this->assertSame(['login', 'login', 'view', 'view', 'purchase', 'purchase', 'logout'], $sorted);
    }

    // ---- Senaryo 4: Komut yığını (undo/redo) -----------------------------

    public function testUndoRedoStack(): void
    {
        $undoStack = new Stack();
        $redoStack = new Stack();
        $document = 'başlangıç';

        // İşlemler
        $undoStack->push(['action' => 'append', 'text' => ' dünya']);
        $document .= ' dünya';

        $undoStack->push(['action' => 'append', 'text' => '!']);
        $document .= '!';

        // Undo
        $last = $undoStack->pop();
        $document = substr($document, 0, -strlen($last['text']));
        $redoStack->push($last);

        $this->assertSame('başlangıç dünya', $document);
        $this->assertSame(1, $undoStack->count());
        $this->assertSame(1, $redoStack->count());

        // Redo
        $redo = $redoStack->pop();
        $document .= $redo['text'];
        $undoStack->push($redo);

        $this->assertSame('başlangıç dünya!', $document);
        $this->assertSame(2, $undoStack->count());
        $this->assertSame(0, $redoStack->count());
    }

    // ---- Senaryo 5: FIFO iş kuyruğu + öncelik ----------------------------

    public function testJobQueueWithPriority(): void
    {
        $queue = new Queue();
        $queue->enqueue(['job' => 'email', 'priority' => 2]);
        $queue->enqueue(['job' => 'report', 'priority' => 1]);
        $queue->enqueue(['job' => 'backup', 'priority' => 3]);

        // FIFO: ilk eklenen ilk işlenir
        $first = $queue->dequeue();
        $this->assertSame('email', $first['job']);

        // Kalanlar
        $remaining = $queue->asEnumerable()
            ->select(fn($j) => $j['job'])
            ->toArray();
        $this->assertSame(['report', 'backup'], $remaining);
    }

    // ---- Senaryo 6: Benzersiz IP takibi ----------------------------------

    public function testUniqueIpTracking(): void
    {
        $ips = new HashSet();
        $ips->add('192.168.1.1');
        $ips->add('192.168.1.2');
        $ips->add('192.168.1.1'); // tekrar
        $ips->add('10.0.0.1');
        $ips->add('10.0.0.1');   // tekrar

        $this->assertSame(3, $ips->count());
        $this->assertTrue($ips->contains('192.168.1.1'));
        $this->assertTrue($ips->contains('10.0.0.1'));
        $this->assertFalse($ips->contains('172.16.0.1'));

        // 192.168.* alt ağı
        $subnet192 = $ips->asEnumerable()
            ->where(fn($ip) => str_starts_with($ip, '192.168.'))
            ->toArray();
        $this->assertCount(2, $subnet192);
    }

    // ---- Senaryo 7: Pipeline: filtre -> dönüştür -> grupla -> sırala -----

    public function testComplexPipeline(): void
    {
        $data = [
            ['product' => 'Laptop', 'category' => 'Elektronik', 'price' => 15000, 'qty' => 3],
            ['product' => 'Kalem', 'category' => 'Kırtasiye', 'price' => 10, 'qty' => 100],
            ['product' => 'Masa', 'category' => 'Mobilya', 'price' => 5000, 'qty' => 2],
            ['product' => 'Fare', 'category' => 'Elektronik', 'price' => 300, 'qty' => 50],
            ['product' => 'Defter', 'category' => 'Kırtasiye', 'price' => 25, 'qty' => 200],
            ['product' => 'Sandalye', 'category' => 'Mobilya', 'price' => 3000, 'qty' => 4],
        ];

        // Kategori bazında toplam ciro, ciro'ya göre azalan
        $grouped = Enumerable::wrap($data)
            ->select(fn($r) => ['category' => $r['category'], 'revenue' => $r['price'] * $r['qty']])
            ->groupBy(fn($r) => $r['category'])
            ->toArray();

        $result = [];
        foreach ($grouped as $group) {
            $result[] = [
                'category' => $group->getKey(),
                'total' => $group->asEnumerable()->select(fn($r) => $r['revenue'])->sum(),
            ];
        }
        // Ciro'ya göre azalan
        usort($result, fn($a, $b) => $b['total'] <=> $a['total']);

        // Elektronik: 15000*3 + 300*50 = 45000 + 15000 = 60000
        // Mobilya: 5000*2 + 3000*4 = 10000 + 12000 = 22000
        // Kırtasiye: 10*100 + 25*200 = 1000 + 5000 = 6000
        $this->assertSame(60000, $result[0]['total']);
        $this->assertSame('Elektronik', $result[0]['category']);
        $this->assertSame(22000, $result[1]['total']);
        $this->assertSame(6000, $result[2]['total']);
    }

    // ---- Senaryo 8: Dictionary + HashSet + Enumerable birleşik -----------

    /** @requires extension intl */
    public function testDictionaryHashSetEnumerableCombo(): void
    {
        // Kelime frekansı
        $text = 'elma armut elma kiraz armut elma kiraz kiraz';
        $words = explode(' ', $text);

        // Frekans (Dictionary)
        $freq = new Dictionary();
        foreach ($words as $w) {
            if ($freq->containsKey($w)) {
                $freq[$w] = $freq[$w] + 1;
            } else {
                $freq->addKeyValue($w, 1);
            }
        }
        $this->assertSame(3, $freq->count());
        $this->assertSame(3, $freq['elma']);
        $this->assertSame(3, $freq['kiraz']);
        $this->assertSame(2, $freq['armut']);

        // En yüksek frekans
        $maxCount = $freq->asEnumerable()->max();
        $this->assertSame(3, $maxCount);

        // Benzersiz kelimeler (HashSet)
        $unique = new HashSet($words);
        $this->assertSame(3, $unique->count());

        // Kelime uzunluklarına göre grupla
        $byLength = $unique->asEnumerable()
            ->groupBy(fn($w) => strlen($w))
            ->toArray();
        $this->assertCount(2, $byLength); // 3 (elma, armut, kiraz) ve 5 (armut=5? hayır 5)
        // elma=4, armut=5, kiraz=5
        $this->assertCount(1, $byLength[0]); // 4 harfli: elma
        $this->assertCount(2, $byLength[1]); // 5 harfli: armut, kiraz
    }

    // ---- Senaryo 10: Stack + Queue + LinkedList birlikte -----------------

    public function testStackQueueLinkedListTogether(): void
    {
        // LinkedList: görev listesi
        $tasks = new LinkedList(['task-A', 'task-B', 'task-C']);

        // Stack: tampon (son 2 görev)
        $buffer = new Stack();
        foreach ($tasks->asEnumerable()->takeLast(2) as $t) {
            $buffer->push($t);
        }
        $this->assertSame(2, $buffer->count());
        $this->assertSame('task-C', $buffer->peek());

        // Queue: işleme sırası
        $processingQueue = new Queue();
        foreach ($tasks->asEnumerable()->where(fn($t) => $t !== 'task-B') as $t) {
            $processingQueue->enqueue($t);
        }
        $this->assertSame(2, $processingQueue->count());
        $this->assertSame('task-A', $processingQueue->peek());
    }

    // ---- Senaryo 11: toDictionary + toGroupedDictionary ------------------

    public function testDictionaryConversions(): void
    {
        $data = [
            ['id' => 1, 'name' => 'Ali', 'dept' => 'IT'],
            ['id' => 2, 'name' => 'Ayşe', 'dept' => 'IT'],
            ['id' => 3, 'name' => 'Mehmet', 'dept' => 'HR'],
        ];

        // id -> name (toDictionary)
        $byId = Enumerable::wrap($data)
            ->toDictionary(fn($r) => $r['id'], fn($r) => $r['name']);
        $this->assertSame('Ali', $byId[1]);
        $this->assertSame('Ayşe', $byId[2]);

        // dept -> [names] (toGroupedDictionary)
        $byDept = Enumerable::wrap($data)
            ->toGroupedDictionary(fn($r) => $r['dept'], fn($r) => $r['name']);
        $this->assertSame(2, $byDept->count());
        $this->assertSame(2, $byDept['IT']->count());
        $this->assertSame(1, $byDept['HR']->count());
    }

    // ---- Senaryo 12: sequenceEqual + distinct + union --------------------

    public function testSetOperationsPipeline(): void
    {
        $a = [1, 2, 3, 4, 5];
        $b = [4, 5, 6, 7, 8];

        // Kesişim
        $intersection = Enumerable::wrap($a)->intersect($b)->toArray();
        $this->assertEqualsCanonicalizing([4, 5], $intersection);

        // Fark
        $difference = Enumerable::wrap($a)->except($b)->toArray();
        $this->assertEqualsCanonicalizing([1, 2, 3], $difference);

        // Birleşim
        $union = Enumerable::wrap($a)->union($b)->toArray();
        $this->assertEqualsCanonicalizing([1, 2, 3, 4, 5, 6, 7, 8], $union);

        // sequenceEqual
        $this->assertTrue(Enumerable::wrap($a)->sequenceEqual([1, 2, 3, 4, 5]));
        $this->assertFalse(Enumerable::wrap($a)->sequenceEqual([5, 4, 3, 2, 1]));
    }
}
