<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Regression;

use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\HashSet;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\OrderedSet;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

/**
 * F.20d-1b (madde 2.16) — tam aralik hash regresyon kilitleri.
 *
 * KALDIRILANLAR: uc hash motorundaki (HashSet / OrderedSet /
 * OrderedDictionary) `hashKey()` + `HASH_KEY_MASK` (63-bit) ve HashSet'in
 * `findItemIndex()` + `NOT_FOUND` ikilisi.
 *
 * NEDEN GUVENLI: "PHP native array negatif int anahtari mutlak degere
 * normalize eder" yorumu YANLISTI — probe (workspace/f20d_negkey_out.txt,
 * 20.10): [-1] ve [PHP_INT_MIN] AYRI slot. Eski maske yalnizca dagilim
 * hasari uretiyordu (0 = PHP_INT_MIN ayni anahtar → zincir zorlanirdi).
 *
 * NEDEN findItemIndex Gitti: donen deger HASH'ti; tam aralikta -1 gecerli
 * hash oldugu icin "bulunamadi" sentinel'i ile carisirdi. Hicbir tuketici
 * hash istemiyordu (contains bool, checkUniqueAndUnfoundElements
 * deger-benzersizligi istiyordu) → soyutlama kalkti, sentinel sorunu
 * buharlasti. OrderedSet/OrderedDictionary'de `findSlot` KALAR: orada
 * donen deger slotKey'dir ve slotKey'ler monoton sayactan gelir (>= 0),
 * -1 olamaz — NOT_FOUND sentinel'i guvenli ve testle kilitlidir.
 */
final class FullRangeHashRegressionTest extends TestCase
{
    /** Sabit hash ureten zayif comparer (negatif ya da pozitif sabit). */
    private static function constantHashComparer(int $hash): EqualityComparerInterface
    {
        return new class ($hash) implements EqualityComparerInterface {
            public function __construct(private readonly int $h)
            {
            }

            public function equalsObjects(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }

            public function getHashCodeObject(mixed $obj): int
            {
                return $this->h;
            }

            public function equals(mixed $other): bool
            {
                return $other instanceof self && $other->h === $this->h;
            }

            public function __invoke(mixed $x, mixed $y): bool
            {
                return $x === $y;
            }

            public function getHashCode(): int
            {
                return $this->h;
            }
        };
    }

    #region HashSet — tam aralik anahtarlar

    public function testHashSetNegativeHashMembersUseDistinctSlots(): void
    {
        // int hash = degerin kendisi → 0, -1, PHP_INT_MIN, PHP_INT_MAX
        // dordunun her biri AYRI slot. Eski 63-bit maske 0 ile PHP_INT_MIN'i
        // ayni anahtara kiyordu (cakisma zinciri zorunlulugu).
        $hs = new HashSet([0, -1, PHP_INT_MIN, PHP_INT_MAX]);
        $this->assertSame(4, $hs->count());
        $this->assertTrue($hs->contains(0));
        $this->assertTrue($hs->contains(-1));
        $this->assertTrue($hs->contains(PHP_INT_MIN));
        $this->assertTrue($hs->contains(PHP_INT_MAX));

        $this->assertTrue($hs->remove(PHP_INT_MIN));
        $this->assertFalse($hs->contains(PHP_INT_MIN));
        $this->assertTrue($hs->contains(-1));
        $this->assertSame(3, $hs->count());

        // Geri ekleme ayni slota doner.
        $hs->add(PHP_INT_MIN);
        $this->assertSame(4, $hs->count());
    }

    public function testHashSetNegativeHashCollisionChainWorks(): void
    {
        // Sabit NEGATIF hash: tum uyeler tek zincirde (-7 anahtarinda).
        // Eski maske -7'yi 7 yapardi; simdi zincir negatif anahtarla
        // kuruluyor — add/contains/remove/toArray zincir yolu testli.
        $weak = self::constantHashComparer(-7);
        $hs = new HashSet(null, 0, $weak);
        $a = new stdClass();
        $b = new stdClass();
        $c = new stdClass();
        $hs->add($a);
        $hs->add($b);
        $hs->add($c);
        $this->assertSame(3, $hs->count());
        $this->assertTrue($hs->contains($b));
        $this->assertSame(3, count($hs->toArray()));

        $this->assertTrue($hs->remove($b));
        $this->assertFalse($hs->contains($b));
        $this->assertTrue($hs->contains($a));
        $this->assertTrue($hs->contains($c));
        $this->assertSame(2, $hs->count());

        // Zincir tek ogeye dusunce _data'ya geri dusmeli (settleChain) —
        // negatif anahtarla da ayni invariant.
        $this->assertTrue($hs->remove($a));
        $this->assertSame(1, $hs->count());
        $this->assertTrue($hs->contains($c));
    }

    public function testHashSetSeenSetCountsUniquenessUnderWeakHash(): void
    {
        // F.20d-1b seen-set regresyonu: checkUniqueAndUnfoundElements el
        // yapimi seenByHash (hash → deger listesi) yerine gecici HashSet
        // kullaniyor. Sabit hash'te bile deger-benzersizligi dogru
        // sayilmali (hash tek basina yetmez; ayni hash'teki FARKLI degerler
        // ayri sayilir, ayni degerin tekrari sayilmaz).
        $weak = self::constantHashComparer(5);
        $a = new stdClass();
        $b = new stdClass();
        $c = new stdClass();

        $base = new HashSet([$a, $b], 0, $weak);

        // Duz iterable → checkUniqueAndUnfoundElements yolu.
        $this->assertTrue($base->setEquals([$a, $b, $a]), 'dup elenmeli');
        $this->assertFalse($base->setEquals([$a, $c]), 'farkli deger seti esit degil');
        $this->assertTrue($base->isSubsetOf([$a, $b, $c]));
        $this->assertTrue($base->isProperSubsetOf([$a, $b, $c]));
        $this->assertFalse($base->isProperSubsetOf([$a, $b]));
        $this->assertTrue($base->isSupersetOf([$a]));
        $this->assertTrue($base->isProperSupersetOf([$a]));
        $this->assertFalse($base->isProperSupersetOf([$a, $b]));
        $this->assertTrue($base->overlaps([$c, $b]));
        $this->assertFalse($base->overlaps([$c]));
    }

    #endregion HashSet — tam aralik anahtarlar

    #region OrderedSet — tam aralik anahtarlar

    public function testOrderedSetNegativeHashMembersUseDistinctSlots(): void
    {
        $os = new OrderedSet([0, -1, PHP_INT_MIN, PHP_INT_MAX]);
        $this->assertSame(4, $os->count());
        $this->assertTrue($os->contains(0));
        $this->assertTrue($os->contains(-1));
        $this->assertTrue($os->contains(PHP_INT_MIN));
        $this->assertTrue($os->contains(PHP_INT_MAX));

        $this->assertTrue($os->remove(PHP_INT_MIN));
        $this->assertFalse($os->contains(PHP_INT_MIN));
        $this->assertSame(3, $os->count());

        // Ekleme sirasi korunuyor (slot motoru invariant'i).
        $this->assertSame([0, -1, PHP_INT_MAX], $os->toArray());
    }

    public function testOrderedSetNegativeHashCollisionChainWorks(): void
    {
        $weak = self::constantHashComparer(-7);
        $os = new OrderedSet(null, $weak);
        $a = new stdClass();
        $b = new stdClass();
        $c = new stdClass();
        $os->add($a);
        $os->add($b);
        $os->add($c);
        $this->assertSame(3, $os->count());
        $this->assertTrue($os->contains($b));

        $this->assertTrue($os->remove($b));
        $this->assertFalse($os->contains($b));
        $this->assertTrue($os->contains($a));
        $this->assertTrue($os->contains($c));
        $this->assertSame([$a, $c], $os->toArray(), 'zincirden silme sirayi bozmaz');
    }

    #endregion OrderedSet — tam aralik anahtarlar

    #region OrderedDictionary — tam aralik anahtarlar

    public function testOrderedDictionaryNegativeHashKeysWork(): void
    {
        $od = new OrderedDictionary();
        $od->addKeyValue(0, 'zero');
        $od->addKeyValue(-1, 'minus-one');
        $od->addKeyValue(PHP_INT_MIN, 'int-min');
        $od->addKeyValue(PHP_INT_MAX, 'int-max');
        $this->assertSame(4, $od->count());

        $this->assertSame('zero', $od[0]);
        $this->assertSame('minus-one', $od[-1]);
        $this->assertSame('int-min', $od[PHP_INT_MIN]);
        $this->assertSame('int-max', $od[PHP_INT_MAX]);

        $this->assertTrue($od->removeByKey(PHP_INT_MIN));
        $this->assertFalse($od->containsKey(PHP_INT_MIN));
        $this->assertTrue($od->containsKey(-1));
        $this->assertSame(3, $od->count());
    }

    public function testOrderedDictionaryNegativeHashCollisionChainWorks(): void
    {
        $weak = self::constantHashComparer(-7);
        $od = new OrderedDictionary(null, $weak);
        $k1 = new stdClass();
        $k2 = new stdClass();
        $k3 = new stdClass();
        $od->addKeyValue($k1, 'a');
        $od->addKeyValue($k2, 'b');
        $od->addKeyValue($k3, 'c');
        $this->assertSame(3, $od->count());
        $this->assertSame('b', $od[$k2]);

        $this->assertTrue($od->removeByKey($k2));
        $this->assertFalse($od->containsKey($k2));
        $this->assertSame('a', $od[$k1]);
        $this->assertSame('c', $od[$k3]);
        $this->assertSame(2, $od->count());
    }

    #endregion OrderedDictionary — tam aralik anahtarlar

    #region yuzey temizligi kilitleri (madde 2.10 kalibi: YOKLUK kilitlenir)

    public function testHashSetEngineSurfaceIsCleanedUp(): void
    {
        $ref = new ReflectionClass(HashSet::class);
        $this->assertFalse(
            $ref->hasMethod('findItemIndex'),
            'findItemIndex kaldirildi (F.20d-1b) — hash donduren araci soyutlama geri gelmemeli'
        );
        $this->assertFalse(
            $ref->hasConstant('NOT_FOUND'),
            'NOT_FOUND kaldirildi (F.20d-1b) — tam aralik hash\'te -1 gecerli hash\'tir'
        );
        $this->assertFalse(
            $ref->hasConstant('HASH_KEY_MASK'),
            'HASH_KEY_MASK kaldirildi (F.20d-1b) — hash TAM aralik doner'
        );
        $method = $ref->getMethod('addIfNotPresent');
        $this->assertSame(
            1,
            $method->getNumberOfParameters(),
            'addIfNotPresent tek parametreli — olu &$location out-param\'si geri gelmemeli'
        );
        $this->assertFalse($method->getParameters()[0]->isPassedByReference());
    }

    public function testOrderedEnginesKeepSlotKeySentinelButDropMask(): void
    {
        // OrderedSet/OrderedDictionary'de findSlot SLOTKEY dondurur
        // (monoton sayac, daima >= 0) → NOT_FOUND sentinel'i GUVENLI ve
        // KALIYOR. Maske ise iki motorda da kalkti.
        foreach ([OrderedSet::class, OrderedDictionary::class] as $class) {
            $ref = new ReflectionClass($class);
            $this->assertTrue(
                $ref->hasConstant('NOT_FOUND'),
                $class . ': NOT_FOUND kalmali (slotKey sentinel\'i -1 olamaz)'
            );
            $this->assertSame(
                -1,
                (int) $ref->getConstant('NOT_FOUND'),
                $class . ': NOT_FOUND degeri -1'
            );
            $this->assertFalse(
                $ref->hasConstant('HASH_KEY_MASK'),
                $class . ': HASH_KEY_MASK kaldirildi (F.20d-1b)'
            );
        }
    }

    #endregion yuzey temizligi kilitleri
}
