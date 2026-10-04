<?php

namespace Gek\Collections\Tests\Utils;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\DefaultEqualityComparer;
use Gek\Collections\Dictionary;
use Gek\Collections\EqualityComparer;
use Gek\Collections\HashSet;
use Gek\Collections\StringEqualityComparer;
use Gek\Collections\Utils\KeyValuePair;
use PHPUnit\Framework\TestCase;

/**
 * Comparer ve EqualityComparer testleri.
 */
class ComparerTest extends TestCase
{
    // ---- Comparer --------------------------------------------------------

    public function testComparerIsSingleton(): void
    {
        $this->assertSame(Comparer::Default(), Comparer::Default());
    }

    public function testComparerImplementsInterface(): void
    {
        $this->assertInstanceOf(ComparerInterface::class, Comparer::Default());
    }

    public function testCompareIntegers(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare(1, 1));
        $this->assertSame(-1, $c->compare(1, 2));
        $this->assertSame(1, $c->compare(2, 1));
    }

    public function testCompareFloats(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare(1.5, 1.5));
        $this->assertSame(-1, $c->compare(1.5, 2.5));
        $this->assertSame(1, $c->compare(2.5, 1.5));
    }

    public function testCompareStrings(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare('abc', 'abc'));
        $this->assertSame(-1, $c->compare('abc', 'def'));
        $this->assertSame(1, $c->compare('def', 'abc'));
    }

    public function testCompareNull(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare(null, null));
        $this->assertSame(-1, $c->compare(null, 1));
        $this->assertSame(1, $c->compare(1, null));
    }

    public function testCompareMixedTypes(): void
    {
        $c = Comparer::Default();
        // int vs float
        $this->assertSame(0, $c->compare(1, 1.0));
        $this->assertSame(-1, $c->compare(1, 2.0));
    }

    public function testComparerInvoke(): void
    {
        $c = Comparer::Default();
        $this->assertSame(-1, $c(1, 2));
        $this->assertSame(1, $c(2, 1));
        $this->assertSame(0, $c(1, 1));
    }

    public function testCompareComparableInterface(): void
    {
        $a = new class implements ComparableInterface {
            public function compareTo(mixed $other): int
            {
                return $this->value <=> $other->value;
            }
            public int $value = 10;
        };

        $b = new class implements ComparableInterface {
            public function compareTo(mixed $other): int
            {
                return $this->value <=> $other->value;
            }
            public int $value = 20;
        };

        $c = Comparer::Default();
        $this->assertSame(-1, $c->compare($a, $b));
        $this->assertSame(1, $c->compare($b, $a));
    }

    // ---- Comparer: F.8 fabrikalari -----------------------------------------

    public function testComparerOrdinal(): void
    {
        $c = Comparer::ordinal();
        // Byte karsilastirma: buyuk harf (ASCII 65-90) kucuk harften (97-122) KUCUK
        $this->assertLessThan(0, $c->compare('ABC', 'abc'));
        $this->assertSame(0, $c->compare('abc', 'abc'));
        $this->assertNotSame(0, $c->compare('ABC', 'abc'));
        // Sayilar normal
        $this->assertSame(-1, $c->compare(1, 2));
        $this->assertSame(0, $c->compare(1, 1.0));
        // null hala ilk siralanir
        $this->assertSame(-1, $c->compare(null, 'a'));
    }

    public function testComparerOrdinalIgnoreCase(): void
    {
        $c = Comparer::ordinalIgnoreCase();
        $this->assertSame(0, $c->compare('ABC', 'abc'));
        $this->assertLessThan(0, $c->compare('apple', 'banana'));
        // Sayilar ordinal yolunda
        $this->assertSame(1, $c->compare(2, 1));
        // Dil-notr: I == i (platform Unicode fold)
        $this->assertSame(0, $c->compare('I', 'i'));
    }

    public function testComparerCultureTurkishSortOrder(): void
    {
        $c = Comparer::culture('tr');
        // TR alfabe sirasi: c < c+cedilla, g < g+breve, s < s+cedilla
        $this->assertLessThan(0, $c->compare('cal', 'cel'));
        $this->assertLessThan(0, $c->compare('cel', 'ceş'));
        $this->assertLessThan(0, $c->compare('gel', 'gol'));
        $this->assertLessThan(0, $c->compare('gol', 'göl'));
        $this->assertLessThan(0, $c->compare('sol', 'söl'));
        // ı (dotless) i (dotted) ONCE gelir (TR kurali) — EN'de tam tersi
        $this->assertLessThan(0, $c->compare('ıtır', 'iş'));
        $en = Comparer::culture('en');
        $this->assertLessThan(0, $en->compare('iş', 'ıtır'));
        // c < d gibi normal siralama korunur
        $this->assertLessThan(0, $c->compare('cafe', 'dag'));
    }

    public function testComparerCultureMixedTypesFallBackToOrdinal(): void
    {
        $c = Comparer::culture('tr');
        // String/string -> Collator
        $this->assertLessThan(0, $c->compare('a', 'b'));
        // int/int -> ordinal (Collator string disi tiplere dokunmaz)
        $this->assertSame(-1, $c->compare(1, 2));
        $this->assertSame(0, $c->compare(1, 1.0));
        // null -> ilk
        $this->assertSame(-1, $c->compare(null, 'a'));
    }

    public function testComparerInvariant(): void
    {
        $c = Comparer::invariant();
        $this->assertNotSame(0, $c->compare('a', 'b'));
        $this->assertSame(0, $c->compare('a', 'a'));
    }

    public function testComparerConstructorBackCompat(): void
    {
        // new Comparer('tr') henuz culture('tr') ile esdeger
        $a = new Comparer('tr');
        $b = Comparer::culture('tr');
        $this->assertSame($a->compare('cal', 'ceş'), $b->compare('cal', 'ceş'));
        $this->assertLessThan(0, $a->compare('cal', 'ceş'));
    }

    // ---- EqualityComparer ------------------------------------------------

    public function testEqualityComparerIsSingleton(): void
    {
        $this->assertSame(EqualityComparer::Default(), EqualityComparer::Default());
    }

    public function testDefaultEqualityComparerEqualsObjects(): void
    {
        $ec = EqualityComparer::Default();

        $this->assertTrue($ec->equalsObjects(1, 1));
        $this->assertFalse($ec->equalsObjects(1, 2));
        $this->assertTrue($ec->equalsObjects('a', 'a'));
        $this->assertFalse($ec->equalsObjects('a', 'b'));
        $this->assertTrue($ec->equalsObjects(1.5, 1.5));
        $this->assertFalse($ec->equalsObjects(1.5, 2.5));
        $this->assertTrue($ec->equalsObjects(true, true));
        $this->assertFalse($ec->equalsObjects(true, false));
        $this->assertTrue($ec->equalsObjects(null, null));
    }

    public function testDefaultEqualityComparerStrict(): void
    {
        $ec = EqualityComparer::Default();
        // === kullanılır: 1 !== '1'
        $this->assertFalse($ec->equalsObjects(1, '1'));
        $this->assertFalse($ec->equalsObjects(1, true));
    }

    public function testEqualityComparerInvoke(): void
    {
        $ec = EqualityComparer::Default();
        $this->assertTrue($ec(1, 1));
        $this->assertFalse($ec(1, 2));
    }

    public function testGetHashCodeObjectConsistency(): void
    {
        $ec = EqualityComparer::Default();

        // Aynı değer aynı hash'i üretmeli
        $this->assertSame($ec->getHashCodeObject(42), $ec->getHashCodeObject(42));
        $this->assertSame($ec->getHashCodeObject('hello'), $ec->getHashCodeObject('hello'));
        $this->assertSame($ec->getHashCodeObject(3.14), $ec->getHashCodeObject(3.14));
        $this->assertSame($ec->getHashCodeObject(true), $ec->getHashCodeObject(true));
        $this->assertSame($ec->getHashCodeObject(null), $ec->getHashCodeObject(null));
    }

    public function testGetHashCodeObjectDifferentValues(): void
    {
        $ec = EqualityComparer::Default();

        // Farklı değerler genellikle farklı hash üretir (garanti değil ama pratikte)
        $this->assertNotSame($ec->getHashCodeObject(1), $ec->getHashCodeObject(2));
        $this->assertNotSame($ec->getHashCodeObject('a'), $ec->getHashCodeObject('b'));
    }

    public function testGetHashCodeObjectReturnsInt(): void
    {
        $ec = EqualityComparer::Default();
        $this->assertIsInt($ec->getHashCodeObject(42));
        $this->assertIsInt($ec->getHashCodeObject('test'));
        $this->assertIsInt($ec->getHashCodeObject(3.14));
        $this->assertIsInt($ec->getHashCodeObject(true));
        $this->assertIsInt($ec->getHashCodeObject(null));
        $this->assertIsInt($ec->getHashCodeObject([1, 2, 3]));
    }

    public function testEqualsMethod(): void
    {
        $ec = EqualityComparer::Default();
        $this->assertTrue($ec->equals($ec));
        $this->assertTrue($ec->equals(new DefaultEqualityComparer()));
        $this->assertFalse($ec->equals("string"));
        $this->assertFalse($ec->equals(42));
    }

    public function testGetHashCode(): void
    {
        $ec = EqualityComparer::Default();
        $this->assertIsInt($ec->getHashCode());
        // Aynı sınıf aynı hash'i üretmeli
        $this->assertSame($ec->getHashCode(), (new DefaultEqualityComparer())->getHashCode());
    }

    // ---- Custom Comparer -------------------------------------------------

    public function testCustomComparer(): void
    {
        $ci = new class implements ComparerInterface {
            public function compare(mixed $a, mixed $b): int
            {
                return strlen((string)$a) <=> strlen((string)$b);
            }
            public function __invoke(mixed $a, mixed $b): int
            {
                return $this->compare($a, $b);
            }
            public function equals(mixed $other): bool
            {
                return false;
            }
            public function getHashCode(): int
            {
                return 0;
            }
        };

        $this->assertSame(-1, $ci->compare('a', 'abc'));
        $this->assertSame(1, $ci->compare('abc', 'a'));
        $this->assertSame(0, $ci->compare('ab', 'cd'));
    }

    // ---- KeyValuePair equality -------------------------------------------

    public function testKeyValuePairEquals(): void
    {
        $a = new KeyValuePair('key', 'value');
        $b = new KeyValuePair('key', 'value');
        $c = new KeyValuePair('key', 'other');
        $d = new KeyValuePair('other', 'value');

        $this->assertTrue($a->equals($b));
        $this->assertFalse($a->equals($c));
        $this->assertFalse($a->equals($d));
        $this->assertFalse($a->equals("not-a-kvp"));
    }

    public function testKeyValuePairHashCode(): void
    {
        $a = new KeyValuePair('key', 'value');
        $b = new KeyValuePair('key', 'value');

        $this->assertSame($a->getHashCode(), $b->getHashCode());
    }

    public function testKeyValuePairGetSet(): void
    {
        $kvp = new KeyValuePair('k', 'v');
        $this->assertSame('k', $kvp->getKey());
        $this->assertSame('v', $kvp->getValue());

        $kvp->setKey('k2');
        $kvp->setValue('v2');
        $this->assertSame('k2', $kvp->getKey());
        $this->assertSame('v2', $kvp->getValue());
    }

    // ---- StringEqualityComparer (F.8) -------------------------------------

    public function testStringEqOrdinal(): void
    {
        $ec = StringEqualityComparer::ordinal();
        $this->assertTrue($ec->equalsObjects('abc', 'abc'));
        $this->assertFalse($ec->equalsObjects('abc', 'ABC'));
        // Non-string: strict
        $this->assertTrue($ec->equalsObjects(1, 1));
        $this->assertFalse($ec->equalsObjects(1, '1'));
    }

    public function testStringEqOrdinalIgnoreCase(): void
    {
        $ec = StringEqualityComparer::ordinalIgnoreCase();
        $this->assertTrue($ec->equalsObjects('Merhaba', 'merhaba'));
        $this->assertFalse($ec->equalsObjects('Merhaba', 'MERHABA '));
        // Dil-notr fold: I == i; I/ı AYRI
        $this->assertTrue($ec->equalsObjects('I', 'i'));
        $this->assertFalse($ec->equalsObjects('I', 'ı'));
        // Non-string: strict
        $this->assertFalse($ec->equalsObjects(1, '1'));
    }

    public function testStringEqCultureAwareTurkish(): void
    {
        $ec = StringEqualityComparer::cultureAware('tr');
        // .NET tr kurali (SECONDARY): I == ı, İ == i; I != i, İ != ı
        $this->assertTrue($ec->equalsObjects('I', 'ı'));
        $this->assertTrue($ec->equalsObjects('İ', 'i'));
        $this->assertFalse($ec->equalsObjects('I', 'i'));
        $this->assertFalse($ec->equalsObjects('İ', 'ı'));
        // Kelime duzeyinde: 'isik' ve 'ISIK' ESIT DEĞILDIR (I/i, ı/ı karisik)
        // AMA 'İSİK' == 'isik' (I->i, S=S, I->i, K=K) — bu turkce kuralinin
        // pratik kanitidir (buyuk-I kucuk-ı oldugundan 'ISIK'.lower() != 'isik').
        $this->assertFalse($ec->equalsObjects('isik', 'ISIK'));
        $this->assertTrue($ec->equalsObjects('isik', 'İSİK'));
        $this->assertTrue($ec->equalsObjects('ıSık', 'ISIK'));
    }

    public function testStringEqHashContract(): void
    {
        // KRITIK SOZLESME: equalsObjects(a,b) === true => hash(a) === hash(b)
        // Turkiye senaryosu (I/ı, İ/i ciftleri)
        $tr = StringEqualityComparer::cultureAware('tr');
        foreach ([['I','ı'], ['İ','i'], ['isik','İSİK'], ['ıSık','ISIK']] as [$a, $b]) {
            $this->assertTrue($tr->equalsObjects($a, $b), "equalsObjects('$a','$b') olmalı");
            $this->assertSame(
                $tr->getHashCodeObject($a),
                $tr->getHashCodeObject($b),
                "hash('$a') === hash('$b') olmali (esitlik/hash sozlesmesi)"
            );
        }
        // ordinalIgnoreCase: lower-fold esitligi => ayni hash
        $ic = StringEqualityComparer::ordinalIgnoreCase();
        $this->assertTrue($ic->equalsObjects('Merhaba', 'merhaba'));
        $this->assertSame($ic->getHashCodeObject('Merhaba'), $ic->getHashCodeObject('merhaba'));
        // ordinal: === => ayni hash (byte hash)
        $o = StringEqualityComparer::ordinal();
        $this->assertSame($o->getHashCodeObject('abc'), $o->getHashCodeObject('abc'));
    }

    public function testStringEqNonStringDelegates(): void
    {
        $ec = StringEqualityComparer::ordinalIgnoreCase();
        // Int key'ler DefaultEqualityComparer ile ayni hash'i uretmeli
        // (Dictionary karisik int+string anahtarinda tutarlilik)
        $def = EqualityComparer::Default();
        $this->assertSame($def->getHashCodeObject(42), $ec->getHashCodeObject(42));
        $this->assertTrue($ec->equalsObjects(42, 42));
        $this->assertFalse($ec->equalsObjects(42, '42'));
    }

    public function testStringEqIdentity(): void
    {
        $this->assertTrue(StringEqualityComparer::ordinal()->equals(StringEqualityComparer::ordinal()));
        $this->assertFalse(StringEqualityComparer::ordinal()->equals(StringEqualityComparer::ordinalIgnoreCase()));
        $this->assertTrue(StringEqualityComparer::cultureAware('tr')->equals(StringEqualityComparer::cultureAware('tr')));
        $this->assertFalse(StringEqualityComparer::cultureAware('tr')->equals(StringEqualityComparer::cultureAware('de')));
        $this->assertIsInt(StringEqualityComparer::ordinal()->getHashCode());
        $this->assertNotSame(
            StringEqualityComparer::ordinal()->getHashCode(),
            StringEqualityComparer::ordinalIgnoreCase()->getHashCode()
        );
    }

    public function testStringEqInDictionary(): void
    {
        // Entegrasyon: Dictionary + cultureAware('tr') comparer
        // 'ISIK' (I=buyuk-I) ve 'isik' FARKLI anahtar (I != i turkce kurali)
        // AMA 'İSİK' ve 'isik' AYNI anahtar (I->i, I->i) — overwrite
        $dict = new Dictionary(null, null, StringEqualityComparer::cultureAware('tr'));
        $dict->addKeyValue('isik', 1);
        $dict['İSİK'] = 2;               // ayni anahtar (I->i tr kurali) -> overwrite
        $dict->addKeyValue('ISIK', 3);   // FARKLI anahtar (I != i cifti) -> yeni
        $this->assertSame(2, $dict->count());
        $this->assertTrue($dict->containsKey('isik'));
        $this->assertTrue($dict->containsKey('ISIK'));
        $v = null;
        $this->assertTrue($dict->tryGetValue('isik', $v));
        $this->assertSame(2, $v);
    }

    public function testStringEqInHashSet(): void
    {
        $set = new HashSet(null, 0, StringEqualityComparer::cultureAware('tr'));
        $set->add('isik');
        $set->add('İSİK');   // ayni anahtar -> eklenmez
        $set->add('ISIK');   // FARKLI anahtar -> eklenir
        $this->assertSame(2, $set->count());
        $this->assertTrue($set->contains('isik'));
        $this->assertTrue($set->contains('ISIK'));
        // 'ısık' == 'ISIK' (I->ı tr kurali) ->iceride; 'işık' (ş) FARKLI
        $this->assertTrue($set->contains('ısık'));
        $this->assertFalse($set->contains('işık'));
    }
}
