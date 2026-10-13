<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\DefaultEqualityComparer;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\HashSet;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class HashSetTest extends TestCase
{

    public function testConstruct(){
        $hs = new HashSet();
        $this->assertEquals(0,$hs->count());
        $default = new DefaultEqualityComparer();
        $ref = new ReflectionClass($hs);
        $ecProp = $ref->getProperty("_comparer");
        $ec = $ecProp->getValue($hs);
        $this->assertTrue($default->equals($ec));

        $ecCls = new class implements EqualityComparerInterface{
            public function equalsObjects(mixed $x, mixed $y):bool{
                return $x == $y;
            }

            public function getHashCodeObject(mixed $obj):int{
                $s = serialize($obj);
                $res = 0;
                for ($i = 0; $i < strlen($s); $i++){
                    $res ^= ord($s[$i]);
                }
                return $res;
            }

            public function equals(mixed $other):bool{
                if(!is_object($other)){
                    return false;
                }
                return get_class($other) === self::class;
            }

            public function __invoke(mixed $x, mixed $y): bool
            {
                return $this->equalsObjects($x,$y);
            }

            /**
             * @return int
             */
            public function getHashCode(): int
            {
                return 0;
            }
        };

        $hs = new HashSet(comparer: $ecCls);
        $ref = new ReflectionClass($hs);
        $ecProp = $ref->getProperty("_comparer");
        $ec = $ecProp->getValue($hs);
        $this->assertTrue($ecCls->equals($ec));

        $arr = [0,1,2,3,4,5];
        $hs = new HashSet($arr);
        $this->assertEquals(6,$hs->count());

        $arr = [0,1,1,1,2,3,2,3,4,5];
        $hs = new HashSet($arr);
        $this->assertEquals(6,$hs->count());

    }

    public function testAdd(){
        $hs = new HashSet();
        $hs->add(1);
        $this->assertEquals(1,$hs->count());
        $this->assertTrue($hs->contains(1));
        $hs->add(1);
        $this->assertEquals(1,$hs->count());
        $hs->add(2);
        $this->assertEquals(2,$hs->count());
        $this->assertTrue($hs->contains(2));
        $this->assertFalse($hs->addSet(2));
        $this->assertEquals(2,$hs->count());
        $this->assertTrue($hs->addSet(3));
        $this->assertEquals(3,$hs->count());

        $hs->addRange([1,2,3]);
        $this->assertEquals(3,$hs->count());
        $hs->addRange([1,2,3,4]);
        $this->assertEquals(4,$hs->count());
        $hs->addRange([5,6,7]);
        $this->assertEquals(7,$hs->count());

    }

    public function testRemove(){
        $hs = new HashSet([1,2,3,4,5]);
        $this->assertTrue($hs->remove(3));
        $this->assertFalse($hs->remove(3));
        $this->assertFalse($hs->remove(6));
        $this->assertEquals(4,$hs->count());
        $this->assertFalse($hs->contains(3));

    }

    public function testIterator(){
        $hs = new HashSet();
        $cArr = [];
        for ($i = 0; $i < 15; $i++){
            $hs->add($i);
            $cArr[] = $i;
        }
        $ec = new DefaultEqualityComparer();
        $index = 0;
        foreach ($hs as $k => $v){
            $control = $cArr[$index];
            $this->assertEquals($v,$control);
            $this->assertEquals($ec->getHashCodeObject($v),$k);
            $index++;
        }

        $this->assertTrue(is_iterable($hs));
        $this->assertTrue(is_iterable($hs->getIterator()));
        $this->assertInstanceOf(\Traversable::class,$hs->getIterator());

    }

    public function testAsEnumerable(){
        $hs = new HashSet([1,2,3,4,5,6,7,8,9]);

        // KOLEKSIYON API SOZLESMESI: koleksiyon artik `EnumerableInterface`
        // degil; yalnizca AsEnumerableInterface saglar. LINQ erisimi
        // `$coll->asEnumerable()->...` ile yapilir.
        $this->assertInstanceOf(AsEnumerableInterface::class,$hs);
        $this->assertNotInstanceOf(EnumerableInterface::class,$hs);

        $enmr = $hs->asEnumerable();
        $this->assertInstanceOf(EnumerableInterface::class, $enmr);
        $this->assertInstanceOf(Enumerable::class, $enmr);

    }

    public function testExceptWith(){
        $lowNumbers  = new HashSet();
        $highNumbers  = new HashSet();

        for($i = 0; $i < 6; $i++){
            $lowNumbers->add($i);
        }

        for($i = 3; $i < 10; $i++){
            $highNumbers->add($i);
        }

        $highNumbers->exceptWith($lowNumbers);
        $this->assertEquals(
            [6,7,8,9],
            $highNumbers->asEnumerable()->toArray()
        );

        $lowNumbers  = array();
        $highNumbers  = new HashSet();

        for($i = 0; $i < 6; $i++){
            $lowNumbers[] = $i;
        }

        for($i = 3; $i < 10; $i++){
            $highNumbers->add($i);
        }

        $highNumbers->exceptWith($lowNumbers);
        $this->assertEquals(
            [6,7,8,9],
            $highNumbers->asEnumerable()->toArray()
        );
    }

    public function testIntersectWith(){
        $hs1 = new HashSet([0,1,2,3,4,5]);
        $hs2 = new HashSet([4,5,6,7]);

        $hs1->intersectWith($hs2);
        $this->assertEquals(
            [4,5],
            $hs1->asEnumerable()->toArray()
        );

        $hs1 = new HashSet([0,1,2,3,4,5,6]);
        $hs2 = [4,5,6,4,7,5,4,8,6,9];

        $hs1->intersectWith($hs2);
        $this->assertEquals(
            [4,5,6],
            $hs1->asEnumerable()->toArray()
        );

        $hs1 = new HashSet([0,1,2,3,4,5,6]);
        $hs2 = function (){
            for ($i = 3; $i < 10; $i++ ){
                yield $i;
            }
        };

        $hs1->intersectWith($hs2());
        $this->assertEquals(
            [3,4,5,6],
            $hs1->asEnumerable()->toArray()
        );
    }

    public function testIsSubsetOfSuoersetOf(){
        $lowNumbers  = new HashSet();
        $allNumbers  = new HashSet();
        $allNumbersArr = [];

        for ($i = 1; $i < 5; $i++){
            $lowNumbers->add($i);
        }
        for ($i = 0; $i < 10; $i++){
            $allNumbers->add($i);
            $allNumbersArr[] = $i;
        }

        $this->assertTrue($lowNumbers->isProperSubsetOf($allNumbers));
        $this->assertTrue($lowNumbers->isSubsetOf($allNumbers));
        $this->assertTrue($lowNumbers->isProperSubsetOf($allNumbersArr));
        $this->assertTrue($lowNumbers->isSubsetOf($allNumbersArr));
        $this->assertFalse($allNumbers->isProperSubsetOf($lowNumbers));
        $this->assertFalse($allNumbers->isSubsetOf($lowNumbers));

        $nums  = [0,1,2,2,4,3,4,5];
        $hs1 = new HashSet($nums);
        $hs2 = new HashSet($nums);

        $this->assertFalse($hs1->isProperSubsetOf($hs2));
        $this->assertTrue($hs1->isSubsetOf($hs2));
        $this->assertFalse($hs1->isProperSubsetOf($nums));
        $this->assertTrue($hs1->isSubsetOf($nums));

        $this->assertFalse($hs1->isProperSupersetOf($hs2));
        $this->assertTrue($hs1->isSupersetOf($hs2));
        $this->assertFalse($hs1->isProperSupersetOf($nums));
        $this->assertTrue($hs1->isSupersetOf($nums));

        $arr1 = [0,1,2,3,4,4,5,6,7,8,9];
        $arr2 = [3,4,5,5,6];

        $hs1 = new HashSet($arr1);
        $hs2 = new HashSet($arr2);

        $this->assertTrue($hs1->isSupersetOf($hs2));
        $this->assertTrue($hs1->isSupersetOf($arr2));
        $this->assertTrue($hs1->isProperSupersetOf($hs2));
        $this->assertTrue($hs1->isProperSupersetOf($arr2));
        $this->assertFalse($hs2->isSupersetOf($hs1));
        $this->assertFalse($hs2->isSupersetOf($arr1));
        $this->assertFalse($hs2->isProperSupersetOf($hs1));
        $this->assertFalse($hs2->isProperSupersetOf($arr1));

        $this->assertTrue($hs1->isSupersetOf($hs1));
        $this->assertFalse($hs1->isProperSupersetOf($hs1));

        $this->assertTrue($hs2->isSupersetOf($hs2));
        $this->assertFalse($hs2->isProperSupersetOf($hs2));
    }

    public function testOverlaps(){
        $lnArr = [1,2,3,4];
        $anArr = [0,1,2,3,4,5,6,7,8,9];
        $lowNumbers  = new HashSet($lnArr);
        $allNumbers  = new HashSet($anArr);

        $this->assertTrue($allNumbers->overlaps($lowNumbers));
        $this->assertTrue($allNumbers->overlaps($lnArr));

        $this->assertTrue($lowNumbers->overlaps($allNumbers));
        $this->assertTrue($lowNumbers->overlaps($anArr));

        $this->assertTrue($lowNumbers->overlaps($lowNumbers));
        $this->assertTrue($allNumbers->overlaps($allNumbers));
        $this->assertFalse($lowNumbers->overlaps([7,8,9]));
        $this->assertFalse($allNumbers->overlaps([10,12,11]));
        $a = new HashSet([10,12,11]);
        $this->assertFalse($allNumbers->overlaps($a));
        $this->assertTrue($allNumbers->overlaps([10,12,11,8]));

    }

    public function testSetEquals(){
        $lnArr = [1,2,3,4];
        $anArr = [0,1,2,3,4,5,6,7,8,9];
        $lowNumbers  = new HashSet($lnArr);
        $allNumbers  = new HashSet($anArr);

        $this->assertTrue($lowNumbers->setEquals($lowNumbers));
        $this->assertTrue($lowNumbers->setEquals($lnArr));
        $this->assertTrue($lowNumbers->setEquals([3,1,4,2]));
        $this->assertTrue($lowNumbers->setEquals([3,1,1,4,3,2]));
        $this->assertFalse($allNumbers->setEquals($lowNumbers));
        $this->assertTrue($allNumbers->setEquals($allNumbers));
        $this->assertTrue($allNumbers->setEquals($anArr));

    }

    public function testSymmetricExceptWith(){
        $lNums = [0,1,2,3,4,5];
        $hNums = [3,4,5,6,7,8,9];
        $lowNumbers = new HashSet($lNums);
        $highNumbers = new HashSet($hNums);

        $lowNumbers->symmetricExceptWith($highNumbers);
        $this->assertEqualsCanonicalizing(
            [0, 1, 2, 6, 7, 8, 9],
            $lowNumbers->asEnumerable()->toArray()
        );

        $lowNumbers->symmetricExceptWith($lowNumbers);
        $this->assertEquals(0, $lowNumbers->count());
    }

    public function testUnionWith(){
        $lNums = [0,1,2,3,4,5];
        $hNums = [3,4,5,6,7,8,9];
        $lowNumbers = new HashSet($lNums);
        $highNumbers = new HashSet($hNums);

        $lowNumbers->unionWith($highNumbers);
        $this->assertEquals(
            [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
            $lowNumbers->asEnumerable()->toArray()
        );

        $highNumbers->unionWith($hNums);
        $this->assertEquals(7, $highNumbers->count());
        $highNumbers->unionWith([7,9]);
        $this->assertEquals(7, $highNumbers->count());
        $highNumbers->unionWith([9,12,11]);
        $this->assertEquals(9, $highNumbers->count());
    }

    public function testCount(){
        $nums = [0,1,2,3,4,5,6,7,5,4,8,9,10];
        $hs = new HashSet($nums);
        $this->assertEquals(11,$hs->count());
        $this->assertEquals(11, $hs->asEnumerable()->count(fn($i) => is_int($i)));
        $this->assertEquals(5,$hs->asEnumerable()->count(fn($i) => $i % 2 ));
    }

    public function testTryGetValue(){
        $hs = new HashSet([1,2,3,4,5,6,7]);

        $this->assertTrue($hs->tryGetValue(5,$out));
        $this->assertEquals(5,$out);

        $this->assertFalse($hs->tryGetValue(9,$out));
        $this->assertNull($out);

    }

    // ---------------------------------------------------------------
    // F.17.5 — object uye + null uye regresyon testleri
    // (motor bug: sentinel tespiti is_object → instanceof ChainSentinel;
    //  null uye → ayri _hasNullSlot bayragi)
    // ---------------------------------------------------------------

    /**
     * Object uye: add/contains/remove/toArray/iterator.
     * Eski motor (is_object sentinel cakismasi) contains/remove/toArray/
     * iterator'u object uyelerde sessizce basarisiz kiliyordu.
     */
    public function testObjectMemberBasics(): void
    {
        $hs = new HashSet();
        $o1 = new \stdClass();
        $o1->n = 1;
        $o2 = new \stdClass();
        $o2->n = 2;

        $hs->add($o1);
        $this->assertSame(1, $hs->count());
        $this->assertTrue($hs->contains($o1));

        $hs->add($o2);
        $this->assertSame(2, $hs->count());
        $this->assertTrue($hs->contains($o1));
        $this->assertTrue($hs->contains($o2));

        // Ayni nesneyi tekrar ekleme → duplicate yok.
        $hs->add($o1);
        $this->assertSame(2, $hs->count());

        // toArray + iterator object uyeleri tasimali.
        $this->assertSame(2, count($hs->toArray()));
        $iterated = 0;
        foreach ($hs as $v) {
            $iterated++;
        }
        $this->assertSame(2, $iterated);

        // remove.
        $this->assertTrue($hs->remove($o1));
        $this->assertFalse($hs->remove($o1));
        $this->assertSame(1, $hs->count());
        $this->assertFalse($hs->contains($o1));
        $this->assertTrue($hs->contains($o2));
    }

    /**
     * Kimlik semantigi: iki FARKLI object, ayni icerikte olsa bile,
     * varsayilan comparer'da (===) AYRI uyedir.
     */
    public function testObjectMembersAreIdentityDistinct(): void
    {
        $a = new \stdClass();
        $a->v = 5;
        $b = new \stdClass();
        $b->v = 5;

        $hs = new HashSet();
        $hs->add($a);
        $hs->add($b);
        $this->assertSame(2, $hs->count());
        $this->assertTrue($hs->contains($a));
        $this->assertTrue($hs->contains($b));
    }

    /**
     * Object uye + ZORLAK cakisma (zayif hash): zincir yolu object uyeyle
     * de dogru calismali (sentinel + object cakismasi regresyonu).
     */
    public function testObjectMemberWithCollision(): void
    {
        $weak = new class implements EqualityComparerInterface {
            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }

            public function getHashCodeObject(mixed $obj): int
            {
                return 42;
            }

            public function equals(mixed $other): bool
            {
                return is_object($other) && get_class($other) === self::class;
            }

            public function __invoke(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }

            public function getHashCode(): int
            {
                return 0;
            }
        };

        $hs = new HashSet(null, 0, $weak);
        $p = new \stdClass();
        $q = new \stdClass();
        $r = new \stdClass();
        $hs->add($p);
        $hs->add($q);
        $hs->add($r);

        $this->assertSame(3, $hs->count());
        $this->assertTrue($hs->contains($p));
        $this->assertTrue($hs->contains($q));
        $this->assertTrue($hs->contains($r));
        $this->assertSame(3, count($hs->toArray()));
        $this->assertTrue($hs->remove($q));
        $this->assertSame(2, $hs->count());
        $this->assertFalse($hs->contains($q));
    }

    /**
     * Null uye: add/contains/duplicate/remove/toArray (OrderedSet K-5
     * paritesi — null uye iZINLI).
     */
    public function testNullMember(): void
    {
        $hs = new HashSet();
        $hs->add(null);
        $this->assertSame(1, $hs->count());
        $this->assertTrue($hs->contains(null));

        // Tekrar ekleme → duplicate yok.
        $hs->add(null);
        $this->assertSame(1, $hs->count());

        // toArray/iterator null'u tasimali.
        $arr = $hs->toArray();
        $this->assertSame([null], $arr);

        // Karisik: null + digerleri.
        $hs->add(1);
        $hs->add('a');
        $this->assertSame(3, $hs->count());
        $this->assertTrue($hs->contains(null));
        $this->assertTrue($hs->contains(1));
        $this->assertTrue($hs->contains('a'));

        $this->assertTrue($hs->remove(null));
        $this->assertFalse($hs->remove(null));
        $this->assertSame(2, $hs->count());
        $this->assertFalse($hs->contains(null));
    }

    /**
     * Set operasyonlarinda object uye (union/intersect/except/symmetric).
     */
    public function testObjectMembersInSetOperations(): void
    {
        $o1 = new \stdClass();
        $o2 = new \stdClass();
        $o3 = new \stdClass();

        $a = new HashSet([$o1, $o2]);
        $b = new HashSet([$o2, $o3]);

        $union = new HashSet([$o1, $o2]);
        $union->unionWith($b);
        $this->assertSame(3, $union->count());

        $inter = new HashSet([$o1, $o2]);
        $inter->intersectWith($b);
        $this->assertSame(1, $inter->count());
        $this->assertTrue($inter->contains($o2));

        $ex = new HashSet([$o1, $o2]);
        $ex->exceptWith($b);
        $this->assertSame(1, $ex->count());
        $this->assertTrue($ex->contains($o1));

        $sym = new HashSet([$o1, $o2]);
        $sym->symmetricExceptWith($b);
        $this->assertSame(2, $sym->count());
        $this->assertTrue($sym->contains($o1));
        $this->assertTrue($sym->contains($o3));
    }

    /**
     * removeWhere object uye + null uye.
     */
    public function testRemoveWhereObjectAndNull(): void
    {
        $o1 = new \stdClass();
        $o1->drop = true;
        $o2 = new \stdClass();
        $o2->drop = false;

        $hs = new HashSet([$o1, $o2, null, 5]);
        $removed = $hs->removeWhere(static function ($v): bool {
            if ($v === null) {
                return true;
            }
            if ($v instanceof \stdClass) {
                return $v->drop === true;
            }
            return false;
        });
        $this->assertSame(2, $removed);
        $this->assertSame(2, $hs->count());
        $this->assertFalse($hs->contains(null));
        $this->assertFalse($hs->contains($o1));
        $this->assertTrue($hs->contains($o2));
        $this->assertTrue($hs->contains(5));
    }

    /**
     * clear() null bayragini da sifirlamali.
     */
    public function testClearResetsNullSlot(): void
    {
        $hs = new HashSet();
        $hs->add(null);
        $hs->add(1);
        $hs->clear();
        $this->assertSame(0, $hs->count());
        $this->assertFalse($hs->contains(null));
        // Tekrar add(null) calismali (bayrak temizlenmis olmali).
        $hs->add(null);
        $this->assertSame(1, $hs->count());
        $this->assertTrue($hs->contains(null));
    }

    /**
     * Kopyalama (ctor self) null bayragini tasiyabilir.
     */
    public function testCopyPreservesNullSlot(): void
    {
        $src = new HashSet();
        $src->add(null);
        $src->add(1);
        $copy = new HashSet($src);
        $this->assertSame(2, $copy->count());
        $this->assertTrue($copy->contains(null));
        $this->assertTrue($copy->contains(1));
    }

}
