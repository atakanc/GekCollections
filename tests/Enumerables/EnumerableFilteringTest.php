<?php

namespace Gek\Collections\Tests\Enumerables;

use Gek\Collections\ArrayList;
use Gek\Collections\Dictionary;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\HashSet;
use Gek\Collections\LinkedList;
use PHPUnit\Framework\TestCase;

/**
 * Aşama 1 — Enumerable: filtreleme, dilimleme ve birleştirme.
 */
class EnumerableFilteringTest extends TestCase
{
    public function testWhere(): void
    {
        $this->assertSame([3, 4], Enumerable::wrap([1, 2, 3, 4])->where(fn($v) => $v > 2)->toArray());
    }

    public function testWhereReceivesKey(): void
    {
        $this->assertSame([2], Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3])->where(fn($v, $k) => $k === 'b')->toArray());
    }

    public function testDistinct(): void
    {
        $this->assertSame([1, 2, 3], Enumerable::wrap([1, 1, 2, 2, 3])->distinct()->toArray());
    }

    public function testOfTypeStringName(): void
    {
        $this->assertSame([1, 2], Enumerable::wrap([1, 'a', 2, 'b'])->ofType('int')->toArray());
    }

    public function testOfTypeCallable(): void
    {
        $this->assertSame([1], Enumerable::wrap([1, 'a', 2.5])->ofType(fn($v) => is_int($v))->toArray());
    }

    public function testSkipTake(): void
    {
        $src = [1, 2, 3, 4];
        $this->assertSame([3, 4], Enumerable::wrap($src)->skip(2)->toArray());
        $this->assertSame([1, 2], Enumerable::wrap($src)->take(2)->toArray());
    }

    /**
     * takeLast off-by-one düzeltmesinin regresyon testi.
     * Eskiden Countable kaynakta (ArrayIterator) bir fazla öğe dönerdi:
     * takeLast(2) of [1,2,3,4] -> [2,3,4].
     */
    public function testTakeLast(): void
    {
        $this->assertSame([3, 4], Enumerable::wrap([1, 2, 3, 4])->takeLast(2)->toArray());
        $this->assertSame([3], Enumerable::wrap([1, 2, 3])->takeLast(1)->toArray());
        // kaynak, istekten kısaysa tamamı döner (eskiden [] dönerdi)
        $this->assertSame([1, 2], Enumerable::wrap([1, 2])->takeLast(5)->toArray());
        // 0 veya negatif -> boş
        $this->assertSame([], Enumerable::wrap([1, 2])->takeLast(0)->toArray());
    }

    public function testSkipLast(): void
    {
        $this->assertSame([1, 2], Enumerable::wrap([1, 2, 3, 4])->skipLast(2)->toArray());
    }

    public function testTakeWhileSkipWhile(): void
    {
        $src = [1, 2, 3, 1];
        $this->assertSame([1, 2], Enumerable::wrap($src)->takeWhile(fn($v) => $v < 3)->toArray());
        // F.27-G2 HATA DUZELTMESI (DECISIONS 2.28 madde 1): ESKI SkipWhileIterator
        // predicate'e elemanin DEGERINI gondermiyordu (key + valid() gidiyordu),
        // bu yuzden skipWhile dogru calisamiyordu; eski kilit ([1]) o bozuk
        // davranisi yanlislikla yesile mis. Yeni sozlesme ($value, $key):
        // [1,2,3,1] -> v<3 ilk iki elemanda true, 3'te false -> 3'ten sonrasini
        // verir -> [3, 1]. Kural: kilit tersine cevrildi + pozitif kontrol.
        $this->assertSame([3, 1], Enumerable::wrap($src)->skipWhile(fn($v) => $v < 3)->toArray());
        // Pozitif kontrol 1: ilk ogede kosul false ise hicbir sey atlanmaz.
        $this->assertSame([1, 2, 3, 1], Enumerable::wrap($src)->skipWhile(fn($v) => $v > 5)->toArray());
        // Pozitif kontrol 2: anahtarlar korunur (toArray string key'i listeler;
        // anahtar korumasini iterator duzeyinde dogruluyoruz).
        $this->assertSame(
            ['b' => 2, 'c' => 3],
            iterator_to_array(Enumerable::wrap(['a' => 1, 'b' => 2, 'c' => 3])->skipWhile(fn($v) => $v < 2), true)
        );
    }

    public function testLimit(): void
    {
        $this->assertSame([2, 3], Enumerable::wrap([1, 2, 3, 4])->limit(1, 2)->toArray());
        $this->assertSame([2, 3, 4], Enumerable::wrap([1, 2, 3, 4])->limit(1)->toArray());
    }

    public function testExcept(): void
    {
        $this->assertSame([1, 3], Enumerable::wrap([1, 2, 3])->except([2])->toArray());
    }

    public function testIntersect(): void
    {
        $this->assertSame([2, 3], Enumerable::wrap([1, 2, 3])->intersect([2, 3, 4])->toArray());
    }

    /**
     * UnionIterator yapıcısındaki $this->iterator->append($iterator) satırı
     * Iterator'da olmayan bir metot olduğu için "Call to a member function
     * append() on ArrayIterator" hatası verirdi. Düzeltilince küme birleşimi
     * tekrarla olmadan çalışmalı.
     */
    public function testUnion(): void
    {
        $this->assertSame([1, 2, 3], Enumerable::wrap([1, 2])->union([2, 3])->toArray());
    }

    public function testUnionBy(): void
    {
        $this->assertSame([1, 2, 3], Enumerable::wrap([1, 2])->unionBy([2, 3], fn($v) => $v)->toArray());
    }

    /**
     * F.23 D-b regresyon (madde 62 kardes tarama, E-2 P10 borcu): Faz C ile
     * koleksiyon uretecleri generator olunca "bos koleksiyon = bos generator"
     * oldu; UnionIterator/UnionByIterator govdesindeki `foreach` ikinci rewind
     * denemesi bos generator'da "Cannot traverse an already closed generator"
     * firlatiyordu (kesif P1-P6, Q1-Q5). Latent baslangic: E-1 `5cc086d`.
     * Dort generator-motor tipinde zincir dogru sonucu uretmeli.
     */
    public function testUnionOnEmptyCollectionsChain(): void
    {
        $this->assertSame([9, 8], (new Dictionary())->asEnumerable()->union([9, 8])->toArray());
        $this->assertSame([9, 8], (new HashSet())->asEnumerable()->union([9, 8])->toArray());
        $this->assertSame([9, 8], (new ArrayList())->asEnumerable()->union([9, 8])->toArray());
        $this->assertSame([9, 8], (new LinkedList())->asEnumerable()->union([9, 8])->toArray());
    }

    public function testUnionByOnEmptyCollectionsChain(): void
    {
        $this->assertSame([9, 8], (new Dictionary())->asEnumerable()->unionBy([9, 8], fn($v) => $v)->toArray());
        $this->assertSame([9, 8], (new HashSet())->asEnumerable()->unionBy([9, 8], fn($v) => $v)->toArray());
        $this->assertSame([9, 8], (new ArrayList())->asEnumerable()->unionBy([9, 8], fn($v) => $v)->toArray());
        $this->assertSame([9, 8], (new LinkedList())->asEnumerable()->unionBy([9, 8], fn($v) => $v)->toArray());
    }

    public function testUnionWithEmptyGeneratorSecondSide(): void
    {
        // Kesif P9: ikinci taraf bos generator — ilk taraf saglam akmali.
        $second = (static function () { yield from []; })();
        $this->assertSame([1, 2, 3], Enumerable::wrap([1, 2, 3])->union($second)->toArray());
    }

    public function testDistinctBy(): void
    {
        $result = Enumerable::wrap([['k' => 1], ['k' => 1], ['k' => 2]])
            ->distinctBy(fn($r) => $r['k'])
            ->select(fn($r) => $r['k'])
            ->toArray();
        $this->assertSame([1, 2], $result);
    }
    public function testAppendPrependConcat(): void
    {
        $this->assertSame([1, 2, 9], Enumerable::wrap([1, 2])->append(9)->toArray());
        $this->assertSame([0, 1, 2], Enumerable::wrap([1, 2])->prepend(0)->toArray());
        $this->assertSame([1, 2, 3], Enumerable::wrap([1])->concat([2, 3])->toArray());
        $this->assertSame([1, 2, 3], Enumerable::wrap([1])->concatAll([2], [3])->toArray());
    }

    public function testReverse(): void
    {
        $this->assertSame([3, 2, 1], Enumerable::wrap([1, 2, 3])->reverse()->toArray());
    }

    /**
     * chunk($size<1) artık ArgumentOutOfRangeException fırlatmalı (validasyon
     * docblock'ta vaat edilip uygulanmamıştı).
     */
    public function testChunkValidatesSize(): void
    {
        $this->expectException(ArgumentOutOfRangeException::class);
        Enumerable::wrap([1, 2])->chunk(0);
    }

    public function testChunk(): void
    {
        $chunks = Enumerable::wrap([1, 2, 3, 4])->chunk(2);
        $this->assertSame(2, $chunks->count());
    }

    public function testDefaultIfEmpty(): void
    {
        $this->assertSame([99], Enumerable::Empty()->defaultIfEmpty(99)->toArray());
        $this->assertSame([1], Enumerable::wrap([1])->defaultIfEmpty(99)->toArray());
    }
}
