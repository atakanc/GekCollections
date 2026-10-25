<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use ArrayIterator;
use Gek\Collections\Enumerables\Iterators\ConcatIterator;
use Gek\Collections\OrderedSet;
use PHPUnit\Framework\TestCase;

/**
 * F.21-6b — ConcatIterator (SPL AppendIterator yerine geicer, madde 60).
 *
 * Temel varlik nedeni: SPL AppendIterator, append ettigi BOŞ generator'i
 * rewind aninda tuketip kapatir ve "Cannot traverse an already closed
 * generator" ile patlar (PHP bug #60961, 8.5.11'de duruyor — probe
 * f21_os_appenditerator.php V1/V4). Faz C ile koleksiyon uretecileri
 * generator govdeye gectigi icin "bos koleksiyon = bos generator" demek;
 * zincirler bos kaynakla kirilamaz.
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
        $it = new ConcatIterator($this->gen([]), new ArrayIterator([1, 2]));
        $this->assertSame([1, 2], iterator_to_array($it, false));
    }

    public function testAllChildrenEmpty(): void
    {
        $it = new ConcatIterator($this->gen([]), new ArrayIterator([]), $this->gen([]));
        $it->rewind();
        $this->assertFalse($it->valid());
        $this->assertNull($it->current());
        $this->assertNull($it->key());
        $it->next(); // gecerli degilken next no-op olmali
        $this->assertFalse($it->valid());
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
            $it = new ConcatIterator(...$children);
            $this->assertSame([1, 2], iterator_to_array($it, false), $name);
        }
    }

    public function testConsecutiveRoundsReturnSameResult(): void
    {
        // ConcatIterator TEK KULLANIMLIKTIR (child'lari rewind eder; child
        // generator ise tukendigi icin ikinci tur bos doner) — ama zincir
        // FABRIKA icinde her tuketimde yeniden kurulur (Enumerable::derive).
        // Bu test sinifin kendi sozlesmesini kilitler: ilk tur tam, ikinci
        // tur child'lara bagli (ArrayIterator child'larda rewind calisir).
        $it = new ConcatIterator(new ArrayIterator([1, 2]), new ArrayIterator([3]));
        $this->assertSame([1, 2, 3], iterator_to_array($it, false));
        $this->assertSame([1, 2, 3], iterator_to_array($it, false), 'rewind edilebilir child ile ikinci tur');
    }

    public function testKeysArePreservedPerChild(): void
    {
        // AppendIterator paritesi: her child kendi anahtarlariyla gelir.
        $it = new ConcatIterator(
            $this->keysGen(['a' => 1, 'b' => 2]),
            $this->keysGen(['c' => 3])
        );
        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3], iterator_to_array($it));
    }

    public function testCollidingKeysLastWins(): void
    {
        // AppendIterator paritesi: ayni anahtar → son yazan kazanir.
        $it = new ConcatIterator(
            new ArrayIterator(['k' => 'ilk']),
            new ArrayIterator(['k' => 'son'])
        );
        $this->assertSame(['k' => 'son'], iterator_to_array($it));
    }

    public function testManualIterationProtocol(): void
    {
        $it = new ConcatIterator($this->gen([1, 2]), $this->gen([]), $this->gen([3]));
        $seen = [];
        for ($it->rewind(); $it->valid(); $it->next()) {
            $seen[] = $it->key() . '=' . $it->current();
        }
        // AppendIterator paritesi: her child kendi anahtar sayaciyla gelir —
        // ucuncu child'in ilk (ve tek) elemaninin anahtari 0'dir.
        $this->assertSame(['0=1', '1=2', '0=3'], $seen);
    }

    public function testNestedConcatIterator(): void
    {
        $inner = new ConcatIterator($this->gen([]), $this->gen([2]));
        $outer = new ConcatIterator($this->gen([1]), $inner, $this->gen([3]));
        $this->assertSame([1, 2, 3], iterator_to_array($outer, false));
    }

    public function testNoArguments(): void
    {
        $it = new ConcatIterator();
        $it->rewind();
        $this->assertFalse($it->valid());
    }

    public function testTraversableChildTypes(): void
    {
        // AppendIterator paritesi: imza Iterator ister (IteratorAggregate
        // DEGIL — fabrika modeli onu zaten Iterator'a cevirir).
        $it = new ConcatIterator(
            new ArrayIterator([1, 2]),
            $this->gen([3])
        );
        $this->assertSame([1, 2, 3], iterator_to_array($it, false));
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
