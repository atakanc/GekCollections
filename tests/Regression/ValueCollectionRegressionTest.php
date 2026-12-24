<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\ArrayList;
use Gek\Collections\Comparer;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\EqualityComparer;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\HashSet;
use Gek\Collections\LinkedList;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\OrderedSet;
use Gek\Collections\Queue;
use Gek\Collections\SortedDictionary;
use Gek\Collections\SortedSet;
use Gek\Collections\Stack;
use Gek\Collections\Utils\HashEngine;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

/**
 * F.20d-2b (madde 2.16 REVIZYON 22.10) — Value koleksiyon dali regresyon
 * kilitleri.
 *
 * KAPATILAN CANLI BUG (probe 22.10, workspace/f20d2_live_probe.php):
 * Value comparer koleksiyonlari duz-nesne yoluyla karsilastiriyordu.
 *  - ArrayList/Stack storage'i PROTECTED → get_object_vars bos doner →
 *    ArrayList([1,2]) ≡ ArrayList([3,4]) TRUE (her ArrayList birbirine
 *    esit sayiliyordu).
 *  - HashSet/Dictionary storage'i PUBLIC → esitlik kova-yapisini
 *    (hash bucket layout) karsilastiriyordu; icerik esitligi degil.
 *
 * MODEL (kullanici karari 22.10, TEK CUMLE): "Value gozunde koleksiyon,
 * kendi foreach sirasiyla bir PHP dizisidir." Bes madde: sinif + yapisal
 * comparer esitligi + sayi + foreach sirasiyla `===` (sozlukte (k,v) iki
 * ayakli) + Stack/Queue erisim sirasi. Kategori esitligi (HashSet≡OrderedSet)
 * YOK — S1/S2/S4 iptal.
 */
final class ValueCollectionRegressionTest extends TestCase
{
    private EqualityComparerInterface $val;
    private EqualityComparerInterface $ref;

    protected function setUp(): void
    {
        $this->val = EqualityComparer::value();
        $this->ref = EqualityComparer::reference();
    }

    #region Canli bug regresyonlari (probe 22.10)

    public function testArrayListWithProtectedStorageNoLongerAlwaysEqual(): void
    {
        // CANLI BUG: protected $innerArray get_object_vars'a gorunmuyordu →
        // butun ArrayList'ler esit sayiliyordu.
        $a = new ArrayList([1, 2]);
        $b = new ArrayList([3, 4]);
        $this->assertFalse(
            $this->val->equalsObjects($a, $b),
            'Farkli icerikli iki ArrayList esit OLAMAZ (protected storage bugi).'
        );
        $this->assertTrue($this->val->equalsObjects($a, new ArrayList([1, 2])));
    }

    public function testArrayListHashReflectsContentNotIdentity(): void
    {
        $a = new ArrayList([1, 2]);
        $b = new ArrayList([1, 2]);
        $this->assertSame(
            $this->val->getHashCodeObject($a),
            $this->val->getHashCodeObject($b),
            'Eşit içerikli ArrayList aynı hash (esitlik⇒hash eşitliği).'
        );
        $c = new ArrayList([3, 4]);
        $this->assertNotSame($this->val->getHashCodeObject($a), $this->val->getHashCodeObject($c));
    }

    public function testHashSetEqualityNotLeakingBucketLayout(): void
    {
        // CANLI BUG: public $data → esitlik kova-yapisini karsilastiriyordu.
        // Yeni semantik: foreach sirasiyla deger-esitlik (storage-karsilastirmasi
        // degil). Ayni ekleme sirasi → ayni foreach → esit.
        $h1 = new HashSet([1, 2, 3]);
        $h2 = new HashSet([1, 2, 3]);
        $this->assertTrue($this->val->equalsObjects($h1, $h2));
        $this->assertSame($this->val->getHashCodeObject($h1), $this->val->getHashCodeObject($h2));

        // Deger-esit ama farkli-kimlikli nesne iceren kume: eski storage ===
        // karsilastirmasi false derdi; deger-esitlik yolu true demeli.
        $p1 = new ArrayList([7]);
        $p2 = new ArrayList([7]);
        $s1 = new HashSet([$p1]);
        $s2 = new HashSet([$p2]);
        $this->assertTrue(
            $this->val->equalsObjects($s1, $s2),
            'Deger-esit nesne iceren kumeler esit (storage === degil, deger).'
        );
        $this->assertSame($this->val->getHashCodeObject($s1), $this->val->getHashCodeObject($s2));
    }

    #endregion Canli bug regresyonlari (probe 22.10)

    #region Kategori matrisi — farkli sinif daima false

    /**
     * 10 tipin tam kare matrisi: yalnizca ayni sinif + ayni icerik esit.
     * Kategori esitligi (S1: HashSet≡OrderedSet) İPTAL — farkli sinif false.
      * @requires extension intl
     */
    public function testCrossClassMatrixAlwaysFalse(): void
    {
        $factories = [
            'ArrayList' => static fn(): CollectionInterface => new ArrayList([1, 2, 3]),
            'LinkedList' => static fn(): CollectionInterface => new LinkedList([1, 2, 3]),
            'HashSet' => static fn(): CollectionInterface => new HashSet([1, 2, 3]),
            'OrderedSet' => static fn(): CollectionInterface => new OrderedSet([1, 2, 3]),
            'SortedSet' => static fn(): CollectionInterface => new SortedSet([1, 2, 3]),
            'Stack' => static fn(): CollectionInterface => new Stack([1, 2, 3]),
            'Queue' => static fn(): CollectionInterface => new Queue([1, 2, 3]),
            'Dictionary' => static fn(): CollectionInterface => new Dictionary([1 => 'a', 2 => 'b', 3 => 'c']),
            'OrderedDictionary' => static fn(): CollectionInterface => new OrderedDictionary([1 => 'a', 2 => 'b', 3 => 'c']),
            'SortedDictionary' => static fn(): CollectionInterface => new SortedDictionary([1 => 'a', 2 => 'b', 3 => 'c']),
        ];
        foreach ($factories as $nameA => $fa) {
            foreach ($factories as $nameB => $fb) {
                $eq = $this->val->equalsObjects($fa(), $fb());
                if ($nameA === $nameB) {
                    $this->assertTrue($eq, "Ayni sinif ($nameA) ayni icerik esit olmali.");
                } else {
                    $this->assertFalse(
                        $eq,
                        "Kategori esitligi YOK: $nameA ≠ $nameB (S1/S2/S4 iptal)."
                    );
                }
            }
        }
    }

    #endregion Kategori matrisi — farkli sinif daima false

    #region Sozlük — (k,v) iki ayakli

    public function testDictionaryKeyFootParticipates(): void
    {
        $d1 = new Dictionary(['a' => 1, 'b' => 2]);
        $d2 = new Dictionary(['x' => 1, 'y' => 2]); // ayni degerler, farkli anahtarlar
        $this->assertFalse(
            $this->val->equalsObjects($d1, $d2),
            'Ayni degerler ama farkli anahtarlar → false (anahtar ayagi).'
        );
    }

    public function testDictionaryValueFootParticipates(): void
    {
        $d1 = new Dictionary(['a' => 1, 'b' => 2]);
        $d2 = new Dictionary(['a' => 1, 'b' => 99]);
        $this->assertFalse($this->val->equalsObjects($d1, $d2));
    }

    public function testDictionaryObjectKeysCompareByValue(): void
    {
        // foreach anahtari object tasiyabilir (probe 22.10) — anahtar ayagi
        // degerle ayni ozinelemeli esitlikten gecmeli.
        $k1 = new stdClass();
        $k1->n = 1;
        $k2 = new stdClass();
        $k2->n = 1; // deger-esit, farkli kimlik
        $d1 = new Dictionary();
        $d1->addKeyValue($k1, 'V');
        $d2 = new Dictionary();
        $d2->addKeyValue($k2, 'V');
        $this->assertTrue($this->val->equalsObjects($d1, $d2));
        $this->assertSame($this->val->getHashCodeObject($d1), $this->val->getHashCodeObject($d2));
    }

    public function testOrderedDictionaryInsertionOrderMatters(): void
    {
        // OrderedDictionary = LinkedHashMap; foreach = ekleme sirasi (4.2).
        $d1 = new OrderedDictionary(['c' => 3, 'a' => 1]);
        $d2 = new OrderedDictionary(['c' => 3, 'a' => 1]);
        $d3 = new OrderedDictionary(['a' => 1, 'c' => 3]);
        $this->assertTrue($this->val->equalsObjects($d1, $d2));
        $this->assertFalse(
            $this->val->equalsObjects($d1, $d3),
            'OrderedDictionary ekleme sirasi farkli → false (foreach kaynagi).'
        );
    }

    #endregion Sozlük — (k,v) iki ayakli

    #region Stack/Queue — erisim sirasi (4.2 ucuncu kurali)

    public function testStackComparesByAccessOrder(): void
    {
        // Stack foreach = pop sirasi (tepe once). ctor([1,2,3]) → tepe 3.
        $s1 = new Stack([1, 2, 3]); // foreach: 3,2,1
        $s2 = new Stack([1, 2, 3]);
        $s3 = new Stack([3, 2, 1]); // foreach: 1,2,3
        $this->assertTrue($this->val->equalsObjects($s1, $s2));
        $this->assertFalse(
            $this->val->equalsObjects($s1, $s3),
            'Stack erisim sirasi farkli → false.'
        );
    }

    public function testQueueComparesByFifoOrder(): void
    {
        $q1 = new Queue([1, 2, 3]);
        $q2 = new Queue([1, 2, 3]);
        $q3 = new Queue([3, 2, 1]);
        $this->assertTrue($this->val->equalsObjects($q1, $q2));
        $this->assertFalse($this->val->equalsObjects($q1, $q3));
    }

    public function testStackAndQueueAreDifferentClasses(): void
    {
        // Ayni erisim sirasi bile olsa farkli sinif → false.
        $s = new Stack([1]);
        $q = new Queue([1]);
        $this->assertFalse($this->val->equalsObjects($s, $q));
    }

    #endregion Stack/Queue — erisim sirasi (4.2 ucuncu kurali)

    #region Sorted* — yapisal comparer esitligi (madde 2)

    /** @requires extension intl */
    public function testSortedSetDefaultComparersAreEqual(): void
    {
        // Comparer::invariant() singleton olmasaydi bu test kirmizi olurdu
        // (iki default SortedSet !== comparer'lara sahip olurdu).
        $s1 = new SortedSet([1, 2, 3]);
        $s2 = new SortedSet([1, 2, 3]);
        $this->assertTrue($this->val->equalsObjects($s1, $s2));
        $this->assertSame($this->val->getHashCodeObject($s1), $this->val->getHashCodeObject($s2));
    }

    /** @requires extension intl */
    public function testSortedSetDifferentComparerIsUnequal(): void
    {
        // F.35: varsayilan ordinal oldugu icin "farkli comparer" vakasi artik
        // invariant() ile kuruluyor (ordinal ile varsayilan ayni kimlik).
        $s1 = new SortedSet([1, 2, 3]);
        $s2 = new SortedSet([1, 2, 3], Comparer::invariant());
        $this->assertFalse(
            $this->val->equalsObjects($s1, $s2),
            'Farkli comparer instance → false (madde 2.2 "comparer kimliktir").'
        );
    }

    /** @requires extension intl */
    public function testSortedDictionaryDefaultComparersAreEqual(): void
    {
        $d1 = new SortedDictionary(['a' => 1]);
        $d2 = new SortedDictionary(['a' => 1]);
        $this->assertTrue($this->val->equalsObjects($d1, $d2));
    }

    /** @requires extension intl */
    public function testComparerSingletonInvariant(): void
    {
        // Kimlik kilidi: set-op hizli yolu (comparersAreEqual ===) + Value
        // madde 2 + hash cmp etiketi varsayilan karsilastiricinin singleton
        // olmasina bagli (F.20d-2b). F.35: varsayilan ordinal — iki singleton
        // de dogrulanir (ordinal yeni singleton, invariant eski haliyle).
        $this->assertSame(Comparer::ordinal(), Comparer::ordinal());
        $this->assertSame(Comparer::invariant(), Comparer::invariant());
    }

    #endregion Sorted* — yapisal comparer esitligi (madde 2)

    #region Ozineleme + dongu korumasi

    public function testNestedCollectionsCompareRecursively(): void
    {
        $x = new ArrayList([new ArrayList([1, 2]), new ArrayList([3])]);
        $y = new ArrayList([new ArrayList([1, 2]), new ArrayList([3])]);
        $z = new ArrayList([new ArrayList([1, 2]), new ArrayList([4])]);
        $this->assertTrue($this->val->equalsObjects($x, $y));
        $this->assertFalse($this->val->equalsObjects($x, $z));
        $this->assertSame($this->val->getHashCodeObject($x), $this->val->getHashCodeObject($y));
    }

    public function testSelfReferencingCollectionFallsBackToIdentity(): void
    {
        $cyc = new ArrayList();
        $cyc->add($cyc);
        $this->assertTrue($this->val->equalsObjects($cyc, $cyc));

        $cyc2 = new ArrayList();
        $cyc2->add($cyc2);
        $this->assertFalse(
            $this->val->equalsObjects($cyc, $cyc2),
            'Iki ayri dongusel yapi → identity dususu → false (sonsuz dongu yok).'
        );
        // Hash atmadan donmeli (derinlik tavani).
        $this->assertIsInt($this->val->getHashCodeObject($cyc));
    }

    public function testCollectionInsideNativeArray(): void
    {
        // hashValue/eq ozinelemesi koleksiyonu dizi icinde de tanimali.
        $w1 = ['k' => new ArrayList([1, 2])];
        $w2 = ['k' => new ArrayList([1, 2])];
        $w3 = ['k' => new ArrayList([1, 3])];
        $this->assertTrue($this->val->equalsObjects($w1, $w2));
        $this->assertFalse($this->val->equalsObjects($w1, $w3));
        $this->assertSame($this->val->getHashCodeObject($w1), $this->val->getHashCodeObject($w2));
    }

    #endregion Ozineleme + dongu korumasi

    #region Reference etkilenmedi (dal GIRMEZ)

    public function testReferenceComparerUnaffectedByCollectionBranch(): void
    {
        $a = new ArrayList([1, 2]);
        $b = new ArrayList([1, 2]);
        $this->assertFalse(
            $this->ref->equalsObjects($a, $b),
            'Reference: koleksiyon daima identity (dal GİRMEZ).'
        );
        $this->assertTrue($this->ref->equalsObjects($a, $a));
        $this->assertSame(spl_object_id($a), $this->ref->getHashCodeObject($a));
    }

    #endregion Reference etkilenmedi (dal GIRMEZ)

    #region Esitlik ⇒ hash esitligi (fuzz)

    /**
     * Tohumlu PRNG ile deterministik deger agaci uretir — ayni tohum ayni
     * agaci verir (iki ayri koleksiyon, deger-esit).
     */
    private static function seededValue(int $state, int $depth): mixed
    {
        // Kisa LCG (xorshift-64): deterministik, platform-bagimsiz.
        $state ^= $state << 13;
        $state ^= $state >> 7;
        $state ^= $state << 17;
        $pick = (($state >> 7) & 0x7FFF) % 8;
        if ($depth >= 2 || $pick < 4) {
            return ['scalar' => $state % 97, 'next' => $state];
        }
        $innerA = self::seededValue($state ^ 0x5A, $depth + 1);
        $innerB = self::seededValue($state ^ 0xA5, $depth + 1);
        return match ($pick) {
            4 => new ArrayList([$innerA, $innerB]),
            5 => new HashSet([$innerA]),
            6 => new Dictionary(['a' => $innerA, 'b' => $innerB]),
            default => new OrderedSet([$innerA, $innerB]),
        };
    }

    public function testEqualityImpliesHashEqualityFuzz(): void
    {
        $checked = 0;
        for ($i = 1; $i <= 400; $i++) {
            $a = self::seededValue($i, 0);
            $b = self::seededValue($i, 0);
            if (!$this->val->equalsObjects($a, $b)) {
                $this->fail("Fuzz #$i: ayni tohumdan uretilen iki deger esit degil (uretec hatali).");
            }
            $this->assertSame(
                $this->val->getHashCodeObject($a),
                $this->val->getHashCodeObject($b),
                "Fuzz #$i: esit deger ama farkli hash (esitlik⇒hash kirilmasi)."
            );
            $checked++;
        }
        $this->assertGreaterThan(300, $checked);
    }

    #endregion Esitlik ⇒ hash esitligi (fuzz)

    #region Yuzey kilidi + Traversable-dusi

    public function testNonTraversableCollectionInterfaceFallsBackToPlainObject(): void
    {
        // CollectionInterface'te iterasyon sozlesmesi YOK (AsEnumerableInterface
        // bilincli olarak IteratorAggregate'ten turemez); Traversable olmayan
        // kullanici koleksiyonu koleksiyon-dalina GIRMEZ — duz nesne yoluna
        // duser ve motor COKMEMELI.
        $c1 = new class () implements CollectionInterface {
            public int $marker = 1;

            public function count(): int
            {
                return 0;
            }

            public function clear(): void
            {
            }

            public function add(mixed $item): void
            {
            }

            public function addRange(iterable $items): void
            {
            }

            public function contains(mixed $item): bool
            {
                return false;
            }

            public function remove(mixed $item): bool
            {
                return false;
            }

            public function toArray(): array
            {
                return [];
            }

            public function asEnumerable(
                ?EqualityComparerInterface $equalityComparer = null,
                ?ComparerInterface $comparer = null
            ): EnumerableInterface {
                throw new \LogicException('unused');
            }        };
        $c2 = clone $c1;
        $this->assertTrue($this->val->equalsObjects($c1, $c2));
        $this->assertIsInt($this->val->getHashCodeObject($c1));
    }

    /** @requires extension intl */
    public function testHashEngineExposesCollectionHelpers(): void
    {
        // structuralComparerOf — esitlik ve hash ayni kaynaktan okur (senkron).
        $rc = new ReflectionClass(HashEngine::class);
        $this->assertTrue($rc->hasMethod('hashCollection'));
        $this->assertTrue($rc->hasMethod('structuralComparerOf'));

        // 2.2 dagilimi: 7 tip comparer doner (F.29: +PriorityQueue), 4 tip null.
        $this->assertNotNull(HashEngine::structuralComparerOf(new Dictionary()));
        $this->assertNotNull(HashEngine::structuralComparerOf(new HashSet()));
        $this->assertNotNull(HashEngine::structuralComparerOf(new OrderedSet()));
        $this->assertNotNull(HashEngine::structuralComparerOf(new OrderedDictionary()));
        $this->assertNotNull(HashEngine::structuralComparerOf(new SortedSet()));
        $this->assertNotNull(HashEngine::structuralComparerOf(new SortedDictionary()));
        // F.29 madde 3: PriorityQueue'nin getComparer() yuzeyi VAR (K4) — CMP
        // tarafi. Queue/Stack BILINCLI olarak null (madde 2.10, yuzey yok).
        $this->assertNotNull(HashEngine::structuralComparerOf(new \Gek\Collections\PriorityQueue()));
        $this->assertNull(HashEngine::structuralComparerOf(new ArrayList()));
        $this->assertNull(HashEngine::structuralComparerOf(new LinkedList()));
        $this->assertNull(HashEngine::structuralComparerOf(new Stack()));
        $this->assertNull(HashEngine::structuralComparerOf(new Queue()));
        // F.29: Grouping/RangeIterator da null (getComparer yuzeyleri YOK).
        $this->assertNull(HashEngine::structuralComparerOf(new \Gek\Collections\Enumerables\Iterators\RangeIterator(1, 3)));
    }

    /** @requires extension intl */
    public function testStructuralComparerOfReturnsCorrectSideTypes(): void
    {
        $eq = HashEngine::structuralComparerOf(new HashSet());
        $this->assertInstanceOf(EqualityComparerInterface::class, $eq);
        $cmp = HashEngine::structuralComparerOf(new SortedSet());
        $this->assertInstanceOf(ComparerInterface::class, $cmp);
        $this->assertNotInstanceOf(EqualityComparerInterface::class, $cmp);
    }

    #endregion Yuzey kilidi + Traversable-dusi
}
