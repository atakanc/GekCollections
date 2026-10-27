<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\HashSet;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class HashSetTest extends TestCase
{

    public function testConstruct(){
        $hs = new HashSet();
        $this->assertEquals(0,$hs->count());
        // F.21-4 (madde 2.12): varsayilan ctor'da SAKLANMAZ — ic temsil null
        // kalir, varsayilan okuma noktasinda cozulur ("null = default" tek
        // kaynak; madde 3.9 serilestirme kurali buradan cikar).
        $ref = new ReflectionClass($hs);
        $ecProp = $ref->getProperty("_comparer");
        $this->assertNull($ecProp->getValue($hs), 'F.21-4: varsayilan comparer ctor\'da SAKLANMAMALI (madde 2.12: null = default)');
        $this->assertSame(EqualityComparer::reference(), $hs->getComparer(), 'getComparer() varsayilani okuma noktasinda cozer');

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
        $ec = EqualityComparer::reference();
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

        $hs = new HashSet(null, $weak);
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


    // ---------------------------------------------------------------
    // F.21-4 — sirа sozlesmesi (madde 4.2), serialize sozlesmesi
    // (madde 3.1/3.6/3.8/3.9), clone, yuzey kilitleri
    // ---------------------------------------------------------------

    /**
     * T-1 kilidi (madde 4.2 ucuncu kural): tekil + zincir KARISIK tabloda
     * toArray() ile foreach AYNI sirayi uretmelidir. Eski iki-dongu govde
     * zincire tasinan ogeyi toArray'da EN SONA koyuyordu (probe M3:
     * foreach 1,1001,2 / toArray 2,1,1001).
     */
    public function testToArrayMatchesIteratorOrderWithMixedBuckets(): void
    {
        $hs = new HashSet(null, comparer: new F21HashSetTwoBucketComparer());
        for ($i = 1; $i <= 10; $i++) {
            $hs->add($i);
        }
        $this->assertSame(
            iterator_to_array($hs, false),
            $hs->toArray(),
            'toArray() sirasi foreach ile birebir ayni olmali (ciftler zincir, tekiller tekil)'
        );
        $this->assertSame(
            $hs->toArray(),
            json_decode(json_encode($hs), true),
            'jsonSerialize ciktisi toArray ile birebir ayni olmali (madde 4.2)'
        );

        // TEKIL + ZINCIR karisik vaka — ihlalin GERCEK kosulu (M1/M3 kaniti):
        // 1..10 iki kovayi da zincir yaptigi icin iki-dongu yanlislikla dogru
        // siraliyordu; karisik tablo (hash1 zincir [2,4], hash2 tekil [1])
        // eski govdede [1,2,4] uretiyordu, foreach [2,4,1].
        $mix = new HashSet(null, comparer: new F21HashSetTwoBucketComparer());
        $mix->add(2);
        $mix->add(4);
        $mix->add(1);
        $this->assertSame(
            iterator_to_array($mix, false),
            $mix->toArray(),
            'tekil+zincir karisik tabloda toArray foreach ile birebir ayni olmali'
        );
        $this->assertSame([2, 4, 1], $mix->toArray(), 'beklenen sira: zincir kovasi (hash 1) once');
    }

    /**
     * T-1 kilidi (sabit hash): BUTUN ogeler tek zincirde — sira yine ayni.
     */
    public function testToArrayMatchesIteratorOrderWithFullChain(): void
    {
        $hs = new HashSet(null, comparer: new F21HashSetFixedHashComparer());
        $a = new \stdClass();
        $b = new \stdClass();
        $c = new \stdClass();
        $hs->add($a);
        $hs->add($b);
        $hs->add($c);
        $this->assertSame([$a, $b, $c], $hs->toArray());
        $this->assertSame($hs->toArray(), iterator_to_array($hs, false));
    }

    /**
     * T-1 kilidi: null uye iki kapida da en bastadir.
     */
    public function testToArrayNullMemberFirstInBothGates(): void
    {
        $hs = new HashSet(null, comparer: new F21HashSetTwoBucketComparer());
        $hs->add(2);
        $hs->add(null);
        $hs->add(4);
        $ta = $hs->toArray();
        $fe = iterator_to_array($hs, false);
        $this->assertSame($ta, $fe);
        $this->assertNull($ta[0]);
        $this->assertNull($fe[0]);
    }

    /**
     * Kriter 6 (madde 3.6 + 3.9): payload `v` + `d` tasir; default comparer
     * payload'a HIC yazilmaz; `_count`/hash gibi ic alanlar GIRMEZ.
     */
    public function testSerializePayloadShape(): void
    {
        $hs = new HashSet([1, 2, 3]);
        $payload = $hs->__serialize();
        $this->assertSame(['v', 'd'], array_keys($payload));
        $this->assertSame(1, $payload['v']);
        $this->assertEqualsCanonicalizing([1, 2, 3], $payload['d']);
    }

    /**
     * Kriter 6 (madde 3.9): ozel comparer nesnenin KENDISI olarak gomulur
     * (sinif adi string DEGIL — madde 3.8 allowed_classes sozlesmesi).
     */
    public function testSerializeEmbedsCustomComparerAsObject(): void
    {
        $cmp = new F21HashSetFixedHashComparer();
        $hs = new HashSet([1], comparer: $cmp);
        $payload = $hs->__serialize();
        $this->assertArrayHasKey('c', $payload);
        $this->assertSame($cmp, $payload['c'], 'comparer ayni nesne olmali (new $cmp() uretimi YASAK)');
    }

    /**
     * Kriter 6 (madde 3.4): round-trip hash'leri yeniden uretir — zincirli
     * tabloda contains/count/toArray saglam kalmali.
     */
    public function testSerializeRoundTripRebuildsChains(): void
    {
        // Sabit hash fixture'i ile butun ogeler TEK zincirde. Scalar degerler
        // kullaniyoruz: PHP serialize nesneleri DERIN kopyalar, dolayisiyla
        // object uyelerde contains() kimlik farkindan false donerdi (madde
        // 3.5'in kopya semantigi — bug degil, PHP'nin dogal sonucu).
        $hs = new HashSet(null, comparer: new F21HashSetFixedHashComparer());
        $hs->add('a');
        $hs->add('b');
        $hs->add('c');
        $rt = unserialize(serialize($hs));
        $this->assertSame(3, $rt->count(), 'zincir sayaci unserialize\'da yeniden kurulmali');
        $this->assertTrue($rt->contains('a'));
        $this->assertTrue($rt->contains('b'));
        $this->assertTrue($rt->contains('c'));
        $this->assertSame($hs->toArray(), $rt->toArray());
        $this->assertTrue($rt->remove('b'));
        $this->assertSame(2, $rt->count());
    }

    /**
     * Kriter 6: null uye round-trip'i (addIfNotPresent bayragi dogru kurar).
     */
    public function testSerializeRoundTripWithNullMember(): void
    {
        $hs = new HashSet([1, null, 'a']);
        $rt = unserialize(serialize($hs));
        $this->assertSame(3, $rt->count());
        $this->assertTrue($rt->contains(null));
        $this->assertSame($hs->toArray(), $rt->toArray());
    }

    /**
     * Kriter 6 (madde 2.16 + 2d-2b): default round-trip singleton KIMLIGINI
     * korumali — `new ReferenceEqualityComparer()` uretimi `===` hizli yolunu
     * kirdigi icin regresyon kilidi.
     */
    public function testSerializeRoundTripPreservesDefaultSingleton(): void
    {
        $rt = unserialize(serialize(new HashSet([1, 2])));
        $this->assertSame(EqualityComparer::reference(), $rt->getComparer());
    }

    /**
     * Kriter 6 (madde 3.9): ctor parametreli ozel comparer NESNE olarak
     * tasinir — eski `new $cmp()` kalibi parametreleri sessizce varsayilana
     * dusuruyordu (F.21-4 K3 kaniti).
     */
    public function testSerializeRoundTripPreservesComparerInstance(): void
    {
        $cmp = new F21HashSetTwoBucketComparer();
        $hs = new HashSet([2, 4, 6], comparer: $cmp);
        $rt = unserialize(serialize($hs));
        // PHP serialize nesneleri DERIN kopyalar — ayni instance beklenemez
        // (madde 3.5 kopya semantigi). Sozlesme: ayni SINIF + parametreler
        // korunur (eski `new $cmp()` kalibi parametreleri sifirliyordu).
        $this->assertInstanceOf(F21HashSetTwoBucketComparer::class, $rt->getComparer());
        $this->assertSame($hs->toArray(), $rt->toArray());
        // DAVRANIS kaniti: kopya comparer da ayni hash/eq semantigiyle calisir.
        $this->assertTrue($rt->contains(2));
        $rt->add(8);
        $this->assertTrue($rt->contains(8));
    }

    /**
     * Kriter 6 (madde 3.8): bozuk payload reddi — bes senaryo, hepsi
     * InvalidArgumentException; ham PHP Warning + sessiz bos set YASAK.
     */
    public function testUnserializeRejectsMalformedPayloads(): void
    {
        $cases = [
            'v yok'          => ['d' => [1]],
            'd yok'          => ['v' => 1],
            'd scalar'       => ['v' => 1, 'd' => 'kotu'],
            'v bilinmeyen'   => ['v' => 99, 'd' => [1]],
            'c scalar'       => ['v' => 1, 'd' => [], 'c' => 42],
            'c sinif adi'    => ['v' => 1, 'd' => [], 'c' => 'ArrayObject'],
            'bos dizi'       => [],
        ];
        foreach ($cases as $ad => $payload) {
            try {
                $o = new HashSet();
                $o->__unserialize($payload);
                $this->fail("'$ad' payload'i reddedilmeliydi");
            } catch (\Gek\Collections\Exceptions\InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    /**
     * Kriter 6 (madde 3.8 guvenlik): 'c' alanindaki SINIF ADI STRING'i artik
     * hicbir sinif insa etmez — eski `new $cmp()` gadget yolu kapali.
     */
    public function testUnserializeNeverInstantiatesComparerByName(): void
    {
        $payload = ['v' => 1, 'd' => [], 'c' => 'ArrayObject'];
        $this->expectException(\Gek\Collections\Exceptions\InvalidArgumentException::class);
        (new HashSet())->__unserialize($payload);
    }

    /**
     * Kriter 6 (madde 3.9): 'c' null gelirse default'a duser (Dictionary
     * e05eea8 kalibiyla ayni sozlesme).
     */
    public function testUnserializeAcceptsNullComparerMeaningDefault(): void
    {
        $o = new HashSet();
        $o->__unserialize(['v' => 1, 'd' => [1, 2], 'c' => null]);
        $this->assertSame(2, $o->count());
        $this->assertSame(EqualityComparer::reference(), $o->getComparer());
    }

    /**
     * Kriter 6 (madde 11 + 2.23 kontrolu): clone bagimsiz — _data/_chains COW
     * ile zaten ayri; koleksiyon-referansi tasiyan tembel cache yok, bu yuzden
     * __clone GEREKMIYOR (kilit: davranis + metodun yoklugu).
     */
    public function testCloneIndependenceWithoutMagicClone(): void
    {
        $hs = new HashSet([1, 2, 3]);
        $clone = clone $hs;
        $clone->add(99);
        $this->assertFalse($hs->contains(99), 'klon mutasyonu orijinali etkilememeli');
        $this->assertSame(3, $hs->count());
        $this->assertFalse(method_exists(HashSet::class, '__clone'), 'HashSet __clone TASIMIYOR (madde 11)');
    }

    /**
     * Yuzey kilitleri (madde 3.1 + 2.20 RED + 2.21 + F.22 E-1): Serializable,
     * serialize()/unserialize(), ensureCapacity, HashSetIterator ve
     * createIterator() YOK; capacity ctor parametresi YOK (F.25-K1); getIterator()
     * uretici govde (Countable DEGIL — sayim O(1) kanali Enumerable countFn).
     */
    public function testSurfaceLocks(): void
    {
        $this->assertFalse(is_subclass_of(HashSet::class, Serializable::class), 'Serializable birakilmali (madde 3.1)');
        $this->assertFalse(method_exists(HashSet::class, 'serialize'), 'serialize() metodu kalkmali (madde 3.1)');
        $this->assertFalse(method_exists(HashSet::class, 'unserialize'), 'unserialize() metodu kalkmali (madde 3.1)');
        $this->assertFalse(method_exists(HashSet::class, 'ensureCapacity'), 'ensureCapacity kalkmali (2.20 RED emsali)');
        $params = [];
        foreach ((new ReflectionMethod(HashSet::class, '__construct'))->getParameters() as $p) {
            $params[] = $p->getName();
        }
        // F.25-K1 (madde 2.26): capacity ctor'dan KALKTI — karar 4a REVIZE (parametre
        // F.11'den beri etkisizdi). Yuzey kilidi tersine dondu: liste [collection,
        // comparer] + POZITIF kontrol (comparer 2. sirada) + negatif int TypeError.
        $this->assertSame(['collection', 'comparer'], $params, 'capacity ctor parametresi kalkmali (F.25-K1, madde 2.26)');
        $cmpLock = EqualityComparer::reference();
        $this->assertSame($cmpLock, (new HashSet(null, $cmpLock))->getComparer(), 'pozitif kontrol: comparer 2. parametre');
        // F.22 E-1 yuzey kilitleri: HashSetIterator + createIterator KALKTI;
        // getIterator() uretici govde (Countable degil — sayim O(1) kanali
        // artik Enumerable countFn'i). NOT: expectException artik EN SONDA —
        // eski siralamada exception testi altindaki kilit satirlari HIC
        // KOSMUYORDU (metot exception ile biter; 26.10 test dersi).
        $this->assertFalse(
            class_exists('Gek\\Collections\\Iterators\\HashSetIterator'),
            'HashSetIterator sinifi kaldirilmali (F.22 E-1 Faz C)'
        );
        $this->assertFalse(
            method_exists(HashSet::class, 'createIterator'),
            'createIterator() KALKTI — govde getIterator() (F.22 E-1)'
        );
        $it = (new HashSet([1, 2, 3]))->getIterator();
        $this->assertInstanceOf(\Generator::class, $it, 'getIterator uretici govde (Faz C)');
        $this->assertNotInstanceOf(\Countable::class, $it);
        $this->assertSame(3, (new HashSet([1, 2, 3]))->asEnumerable()->count(), 'sayim O(1) countFn kanali');
        $this->expectException(\TypeError::class);
        new HashSet(null, -1);
    }

    /**
     * Madde 2.12 kilidi: ozel comparer ctor'da saklanir, default saklanmaz;
     * iki default-set equalityComparersAreEqual'da esit sayilmali (copy-ctor
     * yolu null-null karsilastirmasinda kirilmasin — F.21-4 regresyonu).
     */
    public function testCopyConstructorWithDefaultComparers(): void
    {
        $src = new HashSet([1, 2, 3]);
        $copy = new HashSet($src);
        $this->assertSame([1, 2, 3], $copy->toArray());
        $this->assertSame(3, $copy->count());
        // kopya COW yolundan gelmeli: ayni icerik, bagimsiz mutasyon
        $copy->add(4);
        $this->assertSame(3, $src->count());
    }

    #region F.22 E-1: Faz C — snapshot + zincir + yuzey kilitleri

    public function testSnapshotDuringRemove(): void
    {
        // Madde 4.10: tur ici remove gezintiye gorunmez (Stack I-2 emsali).
        $hs = new HashSet([1, 2, 3, 4]);
        $seen = [];
        foreach ($hs as $v) {
            $seen[] = $v;
            if ($v === 1) {
                $hs->remove(2);
            }
        }
        $this->assertSame([1, 2, 3, 4], $seen);
    }

    public function testSnapshotDuringClear(): void
    {
        $hs = new HashSet([1, 2, 3]);
        $seen = [];
        foreach ($hs as $v) {
            $seen[] = $v;
            $hs->clear();
        }
        $this->assertSame([1, 2, 3], $seen);
    }

    public function testChainWalkAndSnapshot(): void
    {
        // Sabit-hash comparer: tek bucket'ta zincir (F21DictFixedHash emsali).
        $hs = new HashSet(null, new F22HashSetFixedHashComparer());
        $hs->add('x');
        $hs->add('y');
        $hs->add('z');
        $seen = [];
        foreach ($hs as $v) {
            $seen[] = $v;
            if ($v === 'x') {
                $hs->remove('y');
            }
        }
        $this->assertSame(['x', 'y', 'z'], $seen, 'snapshot: silme gezintiye gorunmez');
        $this->assertSame(['x', 'z'], $hs->toArray(), 'motor gercekten guncellendi');
    }

    public function testNullMemberFirstAndHashKeys(): void
    {
        // Anahtar semantigi (K7): null uye en basta (anahtar 0), digerleri
        // hash kodu anahtariyla (contract DEGIL — README belgeli).
        $hs = new HashSet([null, 7]);
        $ec = EqualityComparer::reference();
        $pairs = [];
        foreach ($hs as $k => $v) {
            $pairs[] = [$k, $v];
        }
        $this->assertCount(2, $pairs);
        $this->assertSame(0, $pairs[0][0]);
        $this->assertNull($pairs[0][1]);
        $this->assertSame($ec->getHashCodeObject(7), $pairs[1][0]);
        $this->assertSame(7, $pairs[1][1]);
    }

    public function testAsEnumerableDoubleConsumption(): void
    {
        // M6 kusuru kilidi: getIterator() SONUCU sabitleme kalkti.
        $hs = new HashSet([1, 2, 3]);
        $en = $hs->asEnumerable();
        $this->assertSame([1, 2, 3], $en->toArray());
        $this->assertSame([1, 2, 3], $en->toArray());
    }

    public function testEnumerableCountIsLive(): void
    {
        // Sayim CANLI: countFn koleksiyonun guncel count()'sunu okur.
        $hs = new HashSet([1, 2, 3]);
        $en = $hs->asEnumerable();
        $this->assertSame(3, $en->count());
        $hs->add(4);
        $this->assertSame(4, $en->count());
    }

    #endregion
}