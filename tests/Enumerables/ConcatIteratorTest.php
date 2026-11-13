<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use ArrayIterator;
use Gek\Collections\Enumerables\Iterators\ConcatIterator;
use Gek\Collections\OrderedSet;
use PHPUnit\Framework\TestCase;

/**
 * F.21-6b / F.27-G4 — ConcatIterator (SPL AppendIterator yerine geicer, madde 60).
 *
 * Temel varlik nedeni: SPL AppendIterator, append ettigi BOŞ generator'i
 * rewind aninda tuketip kapatir ve "Cannot traverse an already closed
 * generator" ile patlar (PHP bug #60961, 8.5.11'de duruyor — probe
 * f21_os_appenditerator.php V1/V4). Faz C ile koleksiyon uretecileri
 * generator govdeye gectigi icin "bos koleksiyon = bos generator" demek;
 * zincirler bos kaynakla kirilamaz.
 *
 * F.27-G4 (karar 1): motor YENI zincir modeline gecti (IteratorAggregate +
 * generator, EnumerableChainTrait). Sozlesme gocui: anahtarlar VARSAYILAN
 * OLARAK DUSER (0,1,2... reindex; ESKI AppendIterator paritesi olan
 * anahtar-koruma birakildi — anahtarli birlesme isteyen merge kullanir).
 * Anahtar koruma yalnizca preserveKeys=true ile; o dalda cakisan anahtarlari
 * PHP dizi semantigiyle son yazan kazanir.
 */
final class ConcatIteratorTest extends TestCase
{
    private function gen(array $items): \Generator
    {
        foreach ($items as $v) {
            yield $v;
        }
    }

    private function keysGen(array $items): \Generator
    {
        foreach ($items as $k => $v) {
            yield $k => $v;
        }
    }

    public function testEmptyGeneratorFirstDoesNotThrow(): void
    {
        // Bug #60961'in tam karsiligi: AppendIterator'da fatal olurdu.
        // Yeni motor tek gecisli foreach — kapali/empty generator dogru atlanir.
        $it = new ConcatIterator([$this->gen([]), new ArrayIterator([1, 2])]);
        $this->assertSame([1, 2], iterator_to_array($it, false));
    }

    public function testAllChildrenEmpty(): void
    {
        $it = new ConcatIterator([$this->gen([]), new ArrayIterator([]), $this->gen([])]);
        $this->assertSame([], iterator_to_array($it, false));
    }

    public function testEmptyChildrenInEveryPosition(): void
    {
        $cases = [
            'bos-ortada'  => [$this->gen([1]), $this->gen([]), $this->gen([2])],
            'basta'       => [$this->gen([]), $this->gen([1]), $this->gen([2])],
            'sonda'       => [$this->gen([1]), $this->gen([2]), $this->gen([])],
            'aralikli'    => [$this->gen([]), $this->gen([1]), $this->gen([]), $this->gen([2]), $this->gen([])],
        ];
        foreach ($cases as $name => $children) {
            $it = new ConcatIterator($children);
            $this->assertSame([1, 2], iterator_to_array($it, false), $name);
        }
    }

    public function testConsecutiveRoundsReturnSameResult(): void
    {
        // DURUM TASIMAZ: her getIterator() cagrisi kaynaklari bastan sarar.
        // Rewind edilebilir (ArrayIterator) child'larla iki tur esit; generator
        // child'lar kaynak siniri geregi ikinci tur bos kalir (UnionIterator
        // K3 kilidiyle ayni kalip).
        $it = new ConcatIterator([new ArrayIterator([1, 2]), new ArrayIterator([3])]);
        $this->assertSame([1, 2, 3], iterator_to_array($it, false));
        $this->assertSame([1, 2, 3], iterator_to_array($it, false), 'rewind edilebilir child ile ikinci tur');
    }

    public function testKeysAreDroppedByDefault(): void
    {
        // F.27-G4 karar 1 (ESKI kilit tersine cevrildi): varsayilan akis
        // 0,1,2... yeniden indekslenir; ESKI AppendIterator paritesi olan
        // anahtar-koruma KALKTI.
        $it = new ConcatIterator([
            $this->keysGen(['a' => 1, 'b' => 2]),
            $this->keysGen(['c' => 3]),
        ]);
        $this->assertSame([0 => 1, 1 => 2, 2 => 3], iterator_to_array($it));
    }

    public function testPreserveKeysTrueKeepsChildKeys(): void
    {
        // Pozitif kontrol: preserveKeys=true dali anahtar-korumayi surdurur
        // (motorun iki yolu da canli; varsayilanin yanlislikla donmemesi).
        $it = new ConcatIterator([
            $this->keysGen(['a' => 1, 'b' => 2]),
            $this->keysGen(['c' => 3]),
        ], preserveKeys: true);
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], iterator_to_array($it));
    }

    public function testCollidingKeysLastWinsOnlyInPreserveMode(): void
    {
        // Varsayilan: cakisma YOK (reindex — iki kayit da tasınır; ESKI kilit
        // ['k'=>'son'] ezilmesiydi, yon degisti).
        $it = new ConcatIterator([
            new ArrayIterator(['k' => 'ilk']),
            new ArrayIterator(['k' => 'son']),
        ]);
        $this->assertSame([0 => 'ilk', 1 => 'son'], iterator_to_array($it));

        // preserveKeys=true: PHP dizi semantigi — son yazan kazanir.
        $it2 = new ConcatIterator([
            new ArrayIterator(['k' => 'ilk']),
            new ArrayIterator(['k' => 'son']),
        ], preserveKeys: true);
        $this->assertSame(['k' => 'son'], iterator_to_array($it2));
    }

    public function testForeachProtocol(): void
    {
        // Motor artik IteratorAggregate (generator govde) — manuel
        // rewind/valid protokolunun yerini foreach aldi.
        $it = new ConcatIterator([$this->gen([1, 2]), $this->gen([]), $this->gen([3])]);
        $seen = [];
        foreach ($it as $k => $v) {
            $seen[] = $k . '=' . $v;
        }
        // Varsayilan reindex: tum akis tek sayaclar 0,1,2 (ESKI: child basi
        // sifirlanan ['0=1','1=2','0=3']).
        $this->assertSame(['0=1', '1=2', '2=3'], $seen);
    }

    public function testNestedConcatIterator(): void
    {
        $inner = new ConcatIterator([$this->gen([]), $this->gen([2])]);
        $outer = new ConcatIterator([$this->gen([1]), $inner, $this->gen([3])]);
        $this->assertSame([1, 2, 3], iterator_to_array($outer, false));
    }

    public function testNoArguments(): void
    {
        $it = new ConcatIterator([]);
        $this->assertSame([], iterator_to_array($it, false));
    }

    public function testTraversableChildTypes(): void
    {
        // Child'lar her iterable'i kabul eder (Iterator | IteratorAggregate |
        // dizi) — fabrika modeli zaten Iterator uretir ama motor ayrica
        // IteratorAggregate'yi de gezer.
        $it = new ConcatIterator([
            new ArrayIterator([1, 2]),
            $this->gen([3]),
        ]);
        $this->assertSame([1, 2, 3], iterator_to_array($it, false));
    }

    public function testFindCountSumShortcut(): void
    {
        // Karar 7 paritesi: tum kaynaklar sayilabilirse TOPLAM, biri
        // sayilamiyorsa null (notr cevap).
        $allCountable = new ConcatIterator([new ArrayIterator([1, 2]), new ArrayIterator([3])]);
        $this->assertSame(3, $allCountable->findCount());

        $withGenerator = new ConcatIterator([new ArrayIterator([1]), $this->gen([2])]);
        $this->assertNull($withGenerator->findCount());
    }

    public function testEmptyOrderedSetGeneratorChainEndToEnd(): void
    {
        // Uctan uca: bos koleksiyonun generator govdesi zincirin BASINDA
        // (Faz C + bug #60961 karsilastigi gercek senaryo).
        $e = (new OrderedSet())->asEnumerable();
        $this->assertSame([1, 2], $e->concat([1, 2])->toArray());
        $this->assertSame([9], $e->append(9)->toArray());
        $this->assertSame([0], $e->prepend(0)->toArray());
        $this->assertSame([1, 2, 3], $e->concatAll([1], [2, 3])->toArray());
        $this->assertSame([], $e->concat([])->toArray());
    }
}
