<?php

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\Contracts\SetInterface;
use Gek\Collections\ObjectStorageSet;
use PHPUnit\Framework\TestCase;

/**
 * ObjectStorageSet: SetInterface + SplObjectStorage tabanlı.
 */
class ObjectStorageSetTest extends TestCase
{
    private function makeObj(int $id): \stdClass
    {
        $o = new \stdClass();
        $o->id = $id;
        return $o;
    }

    public function testConstructEmpty(): void
    {
        $set = new ObjectStorageSet();
        $this->assertInstanceOf(SetInterface::class, $set);
        $this->assertSame(0, $set->count());
    }

    public function testAddSet(): void
    {
        $set = new ObjectStorageSet();
        $obj = $this->makeObj(1);

        $this->assertTrue($set->addSet($obj));
        $this->assertFalse($set->addSet($obj)); // aynı referans
        $this->assertSame(1, $set->count());
    }

    public function testAddRange(): void
    {
        $set = new ObjectStorageSet();
        $objs = [$this->makeObj(1), $this->makeObj(2), $this->makeObj(3)];
        $set->addRange($objs);
        $this->assertSame(3, $set->count());
    }

    public function testRemove(): void
    {
        $set = new ObjectStorageSet();
        $obj = $this->makeObj(1);
        $set->addSet($obj);

        $this->assertTrue($set->remove($obj));
        $this->assertFalse($set->remove($obj));
        $this->assertSame(0, $set->count());
    }

    public function testClear(): void
    {
        $set = new ObjectStorageSet();
        $set->addRange([$this->makeObj(1), $this->makeObj(2)]);
        $set->clear();
        $this->assertSame(0, $set->count());
    }

    public function testUnionWith(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $b = $this->makeObj(2);
        $set->addSet($a);

        $other = new ObjectStorageSet();
        $other->addSet($b);
        $other->addSet($this->makeObj(3));

        $set->unionWith($other);
        $this->assertSame(3, $set->count());
    }

    public function testIntersectWith(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $b = $this->makeObj(2);
        $set->addSet($a);
        $set->addSet($b);

        $other = new ObjectStorageSet();
        $other->addSet($b);
        $other->addSet($this->makeObj(3));

        $set->intersectWith($other);
        $this->assertSame(1, $set->count());
        $this->assertTrue($set->contains($b));
    }

    public function testExceptWith(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $b = $this->makeObj(2);
        $set->addSet($a);
        $set->addSet($b);

        $other = new ObjectStorageSet();
        $other->addSet($a);

        $set->exceptWith($other);
        $this->assertSame(1, $set->count());
        $this->assertTrue($set->contains($b));
    }

    public function testSymmetricExceptWith(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $b = $this->makeObj(2);
        $set->addSet($a);
        $set->addSet($b);

        $other = new ObjectStorageSet();
        $other->addSet($a);
        $other->addSet($this->makeObj(3));

        $set->symmetricExceptWith($other);
        // a her ikisinde de var -> çıkar; b sadece set'te -> kalır; 3 sadece other'da -> eklenir
        $this->assertSame(2, $set->count());
        $this->assertTrue($set->contains($b));
        $this->assertFalse($set->contains($a));
    }

    public function testIsSubsetOf(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $set->addSet($a);

        $superset = new ObjectStorageSet();
        $superset->addSet($a);
        $superset->addSet($this->makeObj(2));

        $this->assertTrue($set->isSubsetOf($superset));
        $this->assertFalse($superset->isSubsetOf($set));
    }

    public function testIsProperSubsetOf(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $set->addSet($a);

        $superset = new ObjectStorageSet();
        $superset->addSet($a);
        $superset->addSet($this->makeObj(2));

        $this->assertTrue($set->isProperSubsetOf($superset));
        $this->assertFalse($superset->isProperSubsetOf($set));
    }

    public function testIsSupersetOf(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $b = $this->makeObj(2);
        $set->addSet($a);
        $set->addSet($b);

        $subset = new ObjectStorageSet();
        $subset->addSet($a);

        $this->assertTrue($set->isSupersetOf($subset));
        $this->assertFalse($subset->isSupersetOf($set));
    }

    public function testOverlaps(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $set->addSet($a);

        $other = new ObjectStorageSet();
        $other->addSet($a);
        $other->addSet($this->makeObj(2));

        $this->assertTrue($set->overlaps($other));
        $this->assertTrue($other->overlaps($set));
    }

    public function testOverlapsNoCommon(): void
    {
        $set = new ObjectStorageSet();
        $set->addSet($this->makeObj(1));

        $other = new ObjectStorageSet();
        $other->addSet($this->makeObj(2));

        $this->assertFalse($set->overlaps($other));
    }

    public function testSetEquals(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $b = $this->makeObj(2);
        $set->addSet($a);
        $set->addSet($b);

        $other = new ObjectStorageSet();
        $other->addSet($a);
        $other->addSet($b);

        $this->assertTrue($set->setEquals($other));
    }

    public function testSetEqualsDifferent(): void
    {
        $set = new ObjectStorageSet();
        $set->addSet($this->makeObj(1));

        $other = new ObjectStorageSet();
        $other->addSet($this->makeObj(2));

        $this->assertFalse($set->setEquals($other));
    }

    public function testTryGetValue(): void
    {
        $set = new ObjectStorageSet();
        $obj = $this->makeObj(42);
        $set->addSet($obj);

        $this->assertTrue($set->tryGetValue($obj, $actual));
        $this->assertSame($obj, $actual);

        $missing = $this->makeObj(99);
        $this->assertFalse($set->tryGetValue($missing, $actual));
        $this->assertNull($actual);
    }

    public function testAsEnumerable(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $b = $this->makeObj(2);
        $set->addSet($a);
        $set->addSet($b);

        $en = $set->asEnumerable();
        $this->assertSame(2, $en->count());
    }

    // ---- F.19-1: composition sozlesmeleri (DECISIONS 1.7 / 4.1) ----

    public function testCompositionSurface(): void
    {
        $set = new ObjectStorageSet();

        // Mirasla gelen yuzeyler KALKTI (DECISIONS 1.7)
        $this->assertNotInstanceOf(\SplObjectStorage::class, $set);
        $this->assertNotInstanceOf(\Iterator::class, $set);
        $this->assertNotInstanceOf(\ArrayAccess::class, $set);
        $this->assertNotInstanceOf(\Serializable::class, $set);

        // Zorunlu set (DECISIONS 4.1)
        $this->assertInstanceOf(\Countable::class, $set);
        $this->assertInstanceOf(\IteratorAggregate::class, $set);
        $this->assertInstanceOf(\JsonSerializable::class, $set);
        $this->assertInstanceOf(SetInterface::class, $set);
    }

    public function testGetIteratorDoesNotExposeStorage(): void
    {
        $set = new ObjectStorageSet();
        $set->addSet($this->makeObj(1));

        // Disa SPL nesnesi degil, salt-okunur akis verilmeli:
        // iterator uzerinden attach/detach yapilamaz.
        $it = $set->getIterator();
        $this->assertNotInstanceOf(\SplObjectStorage::class, $it);
    }

    public function testJsonSerialize(): void
    {
        $a = $this->makeObj(1);
        $b = $this->makeObj(2);
        $set = new ObjectStorageSet([$a, $b]);

        $data = $set->jsonSerialize();
        $this->assertIsArray($data);
        $this->assertCount(2, $data);
        $this->assertEqualsCanonicalizing([$a, $b], $data);

        // json_encode sessiz {} URETMEMELI (DECISIONS 4.1 gerekcesi)
        $json = json_encode($set);
        $this->assertIsString($json);
        $this->assertNotSame('{}', $json);
        $this->assertNotSame('[]', $json);
    }

    public function testCountSignatureIsPlainInt(): void
    {
        // Eski: count($mode = COUNT_NORMAL) — SPL modlu imza.
        // Yeni: CollectionInterface::count(): int (parametresiz).
        $m = new \ReflectionMethod(ObjectStorageSet::class, 'count');
        $this->assertSame(0, $m->getNumberOfParameters());
        $this->assertSame('int', (string) $m->getReturnType());
    }

    public function testNonObjectValuesIgnored(): void
    {
        $set = new ObjectStorageSet();
        $set->add('not-an-object');
        $set->add(42);
        $set->add(null);
        $set->addRange(['a', new \stdClass(), 7]);

        $this->assertSame(1, $set->count());
        $this->assertFalse($set->contains('a'));
        $this->assertFalse($set->addSet('also-not-object'));
    }

    public function testSymmetricExceptWithSelfClears(): void
    {
        $set = new ObjectStorageSet();
        $set->addRange([$this->makeObj(1), $this->makeObj(2)]);

        $set->symmetricExceptWith($set);
        $this->assertSame(0, $set->count());
    }

    public function testIntersectWithSelfKeepsAll(): void
    {
        $set = new ObjectStorageSet();
        $a = $this->makeObj(1);
        $b = $this->makeObj(2);
        $set->addRange([$a, $b]);

        $set->intersectWith($set);
        $this->assertSame(2, $set->count());
        $this->assertTrue($set->contains($a));
    }
}
