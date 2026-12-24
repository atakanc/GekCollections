<?php

namespace Gek\Collections\Tests\Utils;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparableInterface;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\ReferenceEqualityComparer;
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

    /** @requires extension intl */
    public function testComparerIsSingleton(): void
    {
        $this->assertSame(Comparer::Default(), Comparer::Default());
    }

    /** @requires extension intl */
    public function testComparerImplementsInterface(): void
    {
        $this->assertInstanceOf(ComparerInterface::class, Comparer::Default());
    }

    /** @requires extension intl */
    public function testCompareIntegers(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare(1, 1));
        $this->assertSame(-1, $c->compare(1, 2));
        $this->assertSame(1, $c->compare(2, 1));
    }

    /** @requires extension intl */
    public function testCompareFloats(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare(1.5, 1.5));
        $this->assertSame(-1, $c->compare(1.5, 2.5));
        $this->assertSame(1, $c->compare(2.5, 1.5));
    }

    /** @requires extension intl */
    public function testCompareStrings(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare('abc', 'abc'));
        $this->assertSame(-1, $c->compare('abc', 'def'));
        $this->assertSame(1, $c->compare('def', 'abc'));
    }

    /** @requires extension intl */
    public function testCompareNull(): void
    {
        $c = Comparer::Default();
        $this->assertSame(0, $c->compare(null, null));
        $this->assertSame(-1, $c->compare(null, 1));
        $this->assertSame(1, $c->compare(1, null));
    }

    /** @requires extension intl */
    public function testCompareMixedTypes(): void
    {
        $c = Comparer::Default();
        // int vs float
        $this->assertSame(0, $c->compare(1, 1.0));
        $this->assertSame(-1, $c->compare(1, 2.0));
    }

    /** @requires extension intl */
    public function testComparerInvoke(): void
    {
        $c = Comparer::Default();
        $this->assertSame(-1, $c(1, 2));
        $this->assertSame(1, $c(2, 1));
        $this->assertSame(0, $c(1, 1));
    }

    /** @requires extension intl */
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

    /** @requires extension intl */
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

    /** @requires extension intl */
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

    /** @requires extension intl */
    public function testComparerInvariant(): void
    {
        $c = Comparer::invariant();
        $this->assertNotSame(0, $c->compare('a', 'b'));
        $this->assertSame(0, $c->compare('a', 'a'));
    }

    /** @requires extension intl */
    public function testComparerConstructorBackCompat(): void
    {
        // new Comparer('tr') henuz culture('tr') ile esdeger
        $a = new Comparer('tr');
        $b = Comparer::culture('tr');
        $this->assertSame($a->compare('cal', 'ceş'), $b->compare('cal', 'ceş'));
        $this->assertLessThan(0, $a->compare('cal', 'ceş'));
    }

    // ---- Comparer: F.8 ek — Cince + Arapca (RTL) --------------------------
    // Tum string'ler acik code point ile uretilir (ucp()) — dosya encoding'i
    // sorunu olusturmaz (F.8 dersleri: C3 83 double-encoding).

    /**
     * Hex code-point listesi -> UTF-8 string (orn: '0628 0627 0628' -> "بَاب").
     *
     * @param string $hex "0628 0627 0628" formatinda space ayirimli code points
     * @return string
     */
    private static function ucp(string $hex): string
    {
        $s = '';
        foreach (explode(' ', trim($hex)) as $cp) {
            $s .= mb_chr((int)hexdec($cp), 'UTF-8');
        }
        return $s;
    }

    /** @requires extension intl */
    public function testComparerCultureChinesePinyinOrder(): void
    {
        // zh Collator PINYIN sirasini kullanir (kanit: ai < beijing < nihao <
        // shijie < zhongguo). Byte/ordinal sirada TERSI (unicode codepoint):
        // shijie(4E16) < zhongguo(4E2D) < nihao(4F60) < beijing(5317) < ai(7231).
        $ai       = self::ucp('7231');
        $beijing  = self::ucp('5317 4EAC');
        $nihao    = self::ucp('4F60 597D');
        $shijie   = self::ucp('4E16 754C');
        $zhongguo = self::ucp('4E2D 56FD');

        $c = Comparer::culture('zh');
        $this->assertLessThan(0, $c->compare($ai, $beijing));
        $this->assertLessThan(0, $c->compare($beijing, $nihao));
        $this->assertLessThan(0, $c->compare($nihao, $shijie));
        $this->assertLessThan(0, $c->compare($shijie, $zhongguo));

        // Byte/ordinal sirada pinyin sirasi GEÇERSIZDIR (kod noktasi sirasi)
        $o = Comparer::ordinal();
        $this->assertLessThan(0, $o->compare($shijie, $zhongguo));
        $this->assertLessThan(0, $o->compare($zhongguo, $nihao));
        $this->assertLessThan(0, $o->compare($nihao, $beijing));
        $this->assertLessThan(0, $o->compare($beijing, $ai));
    }

    /** @requires extension intl */
    public function testComparerCultureArabicAlphabetOrder(): void
    {
        // ar Collator Arap harf sirasini kullanir:
        // b(0628) < j(062C) < r(0631) < s(0633) < k(06A9)
        //   bab   = 0628 0627 0628
        //   cemel = 062C 0645 0644
        //   ramag = 0631 0645 0642
        //   samak = 0633 0645 06A9
        //   kitab = 06A9 062A 0627 0628
        $bab    = self::ucp('0628 0627 0628');
        $cemel  = self::ucp('062C 0645 0644');
        $ramag  = self::ucp('0631 0645 0642');
        $samak  = self::ucp('0633 0645 06A9');
        $kitab  = self::ucp('06A9 062A 0627 0628');

        $c = Comparer::culture('ar');
        $this->assertLessThan(0, $c->compare($bab, $cemel));
        $this->assertLessThan(0, $c->compare($cemel, $ramag));
        $this->assertLessThan(0, $c->compare($ramag, $samak));
        $this->assertLessThan(0, $c->compare($samak, $kitab));

        // Tashkeel (diacritic) PRIMARY'de SIRALAMAYI ETKILER (kanit):
        // kitab+tashkeel (0650 kasra'lar) != kitab
        $kitabTashkeel = self::ucp('06A9 0650 062A 0650 0627 0628');
        $this->assertNotSame(0, $c->compare($kitab, $kitabTashkeel));
    }

    /** @requires extension intl */
    public function testComparerMixedDirectionStringsDeterministic(): void
    {
        // BIDI: LTR+RTL karisik string'ler collator tarafindan deterministik
        // karsilastirilir — RTL icin ek kod GEREKMEZ (yone bakilmaz, kod
        // noktasi sirasi karsilastirilir; yon yalnizca RENDER konusudur).
        $slam = self::ucp('0633 0644 0627 0627 0645'); // salam
        $m1 = 'hello' . $slam;
        $m2 = 'hello' . $slam . 'x';

        $this->assertLessThan(0, Comparer::culture('ar')->compare($m1, $m2));
        $this->assertLessThan(0, Comparer::culture('en')->compare($m1, $m2));

        // RTL kelime + LTR soneki: LTR parca karsilastirilir (a < x)
        $beh = self::ucp('0628');
        $this->assertGreaterThan(0, Comparer::culture('ar')->compare($beh . 'x', $beh . 'a'));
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
        $this->assertTrue($ec->equals(new ReferenceEqualityComparer()));
        $this->assertFalse($ec->equals("string"));
        $this->assertFalse($ec->equals(42));
    }

    public function testGetHashCode(): void
    {
        $ec = EqualityComparer::Default();
        $this->assertIsInt($ec->getHashCode());
        // Aynı sınıf aynı hash'i üretmeli
        $this->assertSame($ec->getHashCode(), (new ReferenceEqualityComparer())->getHashCode());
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

    /**
     * Madde 2.6 — KeyValuePair degistirilemez: `withKey`/`withValue` YENI
     * ornek uretir, orijinali degismez (.NET struct kopya-semantigi).
     * Eski `setKey`/`setValue` mutasyon metotlari KALDIRILDI ve yokluklari
     * reflection ile kilitli.
     */
    public function testKeyValuePairIsImmutable(): void
    {
        $kvp = new KeyValuePair('k', 'v');
        $this->assertSame('k', $kvp->getKey());
        $this->assertSame('v', $kvp->getValue());

        $withKey = $kvp->withKey('k2');
        $withValue = $kvp->withValue('v2');

        $this->assertNotSame($kvp, $withKey, 'withKey yeni ornek uretmeli.');
        $this->assertNotSame($kvp, $withValue, 'withValue yeni ornek uretmeli.');

        $this->assertSame('k2', $withKey->getKey());
        $this->assertSame('v', $withKey->getValue(), 'Anahtar degisimi degeri etkilememeli.');

        $this->assertSame('k', $withValue->getKey(), 'Deger degisimi anahtari etkilememeli.');
        $this->assertSame('v2', $withValue->getValue());

        // Orijinal dokunulmadi — .NET'te Add() degeri kopyaladigi icin
        // sozluk icerigi disaridan degistirilemez.
        $this->assertSame('k', $kvp->getKey());
        $this->assertSame('v', $kvp->getValue());
    }

    /**
     * Madde 2.6 kilidi: mutasyon metotlari geri gelmemeli.
     */
    public function testKeyValuePairExposesNoMutators(): void
    {
        foreach (['setKey', 'setValue'] as $mutator) {
            $this->assertFalse(
                method_exists(KeyValuePair::class, $mutator),
                "KeyValuePair::{$mutator}() kaldirildi (madde 2.6); geri eklenmemeli."
            );
        }
    }

    /**
     * Madde 2.6 kazanci: hash'lenmis degerin disaridan degismesi imkânsiz —
     * `withValue` sonrasi orijinalin hash'i sabit kalir.
     */
    public function testKeyValuePairHashCodeStableAcrossWithCalls(): void
    {
        $kvp = new KeyValuePair('key', 'value');
        $hash = $kvp->getHashCode();

        $kvp->withValue('degisti');
        $kvp->withKey('degisti');

        $this->assertSame($hash, $kvp->getHashCode());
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

    /** @requires extension intl */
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

    /** @requires extension intl */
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

    /** @requires extension intl */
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

    /** @requires extension intl */
    public function testStringEqInDictionary(): void
    {
        // Entegrasyon: Dictionary + cultureAware('tr') comparer
        // 'ISIK' (I=buyuk-I) ve 'isik' FARKLI anahtar (I != i turkce kurali)
        // AMA 'İSİK' ve 'isik' AYNI anahtar (I->i, I->i) — overwrite
        $dict = new Dictionary(null, StringEqualityComparer::cultureAware('tr'));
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

    /** @requires extension intl */
    public function testStringEqInHashSet(): void
    {
        $set = new HashSet(null, StringEqualityComparer::cultureAware('tr'));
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

    // ---- StringEqualityComparer: serilestirme sozlesmesi -------------------
    // Collator serilestirilemez bir nesnedir. Payload yalnizca mode + cozumlenmis
    // locale etiketi tasir; Collator uyanista tembel kurulur. Kalip emsali:
    // Comparer::__serialize/__unserialize.

    /** @requires extension intl */
    public function testStringEqCultureAwareRoundTrip(): void
    {
        $ec = StringEqualityComparer::cultureAware('tr');
        $rt = unserialize(serialize($ec));

        $this->assertInstanceOf(StringEqualityComparer::class, $rt);
        // Esitlik ve hash davranisi round-trip'ten etkilenmemeli.
        $this->assertTrue($rt->equalsObjects('SIK', 'sık'));
        $this->assertSame(
            $ec->getHashCodeObject('İstanbul'),
            $rt->getHashCodeObject('İstanbul')
        );
        // Kimlik sozlesmesi: ayni mode + ayni locale -> esit.
        $this->assertTrue($rt->equals($ec));
    }

    /** @requires extension intl */
    public function testStringEqCultureAwareLocaleSurvivesRoundTrip(): void
    {
        // Payload COZUMLENMIS locale tasimali: 'tr' ile yazilan payload 'de'
        // olmamali. Aksi halde hash/equality sozlesmesi makine degisince kirilir.
        $tr = unserialize(serialize(StringEqualityComparer::cultureAware('tr')));
        $de = unserialize(serialize(StringEqualityComparer::cultureAware('de')));

        $this->assertFalse($tr->equals($de));
        $this->assertTrue($tr->equals(StringEqualityComparer::cultureAware('tr')));
    }

    public function testStringEqOrdinalModesRoundTrip(): void
    {
        // Ordinal modlar Collator tasimaz; yine de round-trip calismali.
        foreach (['ordinal', 'ordinalIgnoreCase'] as $factory) {
            $ec = StringEqualityComparer::$factory();
            $rt = unserialize(serialize($ec));
            $this->assertTrue($rt->equals($ec), "{$factory}: round-trip kimligi korumadi.");
        }
    }

    /** @requires extension intl */
    public function testStringEqInsideHashSetRoundTrip(): void
    {
        // Asil kullanim senaryosu: karsilastirici koleksiyonun ICINDE.
        $set = new HashSet(['isik', 'ISIK'], StringEqualityComparer::cultureAware('tr'));
        $rt = unserialize(serialize($set));

        $this->assertSame($set->count(), $rt->count());
        $this->assertTrue($rt->contains('İSİK'));
    }

    /**
     * Madde 3.8 karsiligi: bozuk payload reddedilmeli.
     *
     * Payload stringini serialize/str_replace ile BOZMAK yerine __unserialize
     * dogrudan cagrilir: kalip emsali SerializationContractTest::
     * testCorruptPayloadIsRejected. Ustunlukleri: deterministik, makineye ozgu
     * locale uzunluguna bagli degil ve intl ISTEMEZ (ordinal() ornek nesne
     * olarak yeterli, bozuk alan payload'da veriliyor).
     *
     * @dataProvider corruptStringEqPayloadProvider
     * @param array<string, mixed> $payload
     */
    public function testStringEqCorruptPayloadRejected(array $payload): void
    {
        $ec = StringEqualityComparer::ordinal();
        $this->expectException(\Gek\Collections\Exceptions\InvalidArgumentException::class);
        $ec->__unserialize($payload);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function corruptStringEqPayloadProvider(): iterable
    {
        yield 'mode yok'          => [[]];
        yield 'mode string'      => [['m' => '2', 'c' => 'tr']];
        yield 'mode 99'          => [['m' => 99, 'c' => 'tr']];
        yield 'locale yok'       => [['m' => 2]];
        yield 'locale null'      => [['m' => 2, 'c' => null]];
        yield 'locale int'       => [['m' => 2, 'c' => 5]];
    }

    /**
     * Collator TEMBEL kurulmali: intl'li makinede yazilmis payload intl'siz
     * makinede unserialize OLABILMELI; NotSupportedException ilk karsilastirma
     * cagrisinda ortaya cikmali, unserialize'de degil. Emsal: Comparer F.30.
     *
     * Bu test @requires TASIMAZ: payload sabit string olarak veriliyor, yani
     * cultureAware() hic cagrilmadan (intl olmadan da) okunabiliyor olmali.
     */
    public function testStringEqPayloadReadableWithoutIntl(): void
    {
        // intl'li bir makinede uretilmis sabit payload.
        $payload = 'O:38:"Gek\Collections\StringEqualityComparer":2:'
                 . '{s:1:"m";i:2;s:1:"c";s:2:"tr";}';
        $ec = unserialize($payload);
        $this->assertInstanceOf(StringEqualityComparer::class, $ec);

        if (extension_loaded('intl')) {
            $this->assertTrue($ec->equalsObjects('SIK', 'sık'));
            return;
        }
        // intl yok: nesne kuruldu, hata ilk kullanimda gelmeli.
        $this->expectException(\Gek\Collections\Exceptions\NotSupportedException::class);
        $ec->equalsObjects('SIK', 'sık');
    }

    // ---- StringEqualityComparer: F.8 ek — Cince + Arapca (RTL) -----------

    /** @requires extension intl */
    public function testStringEqCultureAwareArabicTashkeel(): void
    {
        // ar SECONDARY: tashkeel (diacritic) YOK SAYILIR -> esit + ayni hash
        $kitab  = self::ucp('06A9 062A 0627 0628');
        $kitabT = self::ucp('06A9 0650 062A 0650 0627 0628'); // + kasra diacritics
        $ec = StringEqualityComparer::cultureAware('ar');
        $this->assertTrue($ec->equalsObjects($kitab, $kitabT));
        $this->assertSame($ec->getHashCodeObject($kitab), $ec->getHashCodeObject($kitabT));
    }

    /** @requires extension intl */
    public function testStringEqCultureAwareArabicHamzaDistinct(): void
    {
        // alef with hamza (0623) vs plain alef (0627): SECONDARY'de de FARKLI
        // (kanit: ICU 71.1 compare=-1) -> Dictionary'de AYRI anahtarlar
        $alefHamza = self::ucp('0623 0644 0633 0627 0645 0645 0645');
        $alefPlain = self::ucp('0627 0644 0633 0627 0645 0645 0645');
        $ec = StringEqualityComparer::cultureAware('ar');
        $this->assertFalse($ec->equalsObjects($alefHamza, $alefPlain));
        $this->assertNotSame(
            $ec->getHashCodeObject($alefHamza),
            $ec->getHashCodeObject($alefPlain)
        );
    }

    /** @requires extension intl */
    public function testStringEqInDictionaryArabic(): void
    {
        // Entegrasyon: ar comparer'li Dictionary — tashkeel farki AYNI
        // anahtar (overwrite), hamza farki AYRI anahtar (yeni giris)
        $kitab  = self::ucp('06A9 062A 0627 0628');
        $kitabT = self::ucp('06A9 0650 062A 0650 0627 0628');
        $alefHamza = self::ucp('0623 0644 0633 0627 0645 0645 0645');
        $alefPlain = self::ucp('0627 0644 0633 0627 0645 0645 0645');

        $dict = new Dictionary(null, StringEqualityComparer::cultureAware('ar'));
        $dict->addKeyValue($kitab, 1);
        $dict[$kitabT] = 2;        // tashkeel -> ayni anahtar, overwrite
        $dict->addKeyValue($alefHamza, 3);
        $dict->addKeyValue($alefPlain, 4);
        $this->assertSame(3, $dict->count());
        $v = null;
        $this->assertTrue($dict->tryGetValue($kitabT, $v));
        $this->assertSame(2, $v);
    }

    /** @requires extension intl */
    public function testStringEqCultureAwareChinese(): void
    {
        // zh: pinyin farkli -> farkli anahtar; ayni karakter dizisi -> esit
        // + hash-tutarlilik sozlesmesi (sortKey tabanli)
        $ai      = self::ucp('7231');
        $beijing = self::ucp('5317 4EAC');
        $ec = StringEqualityComparer::cultureAware('zh');
        $this->assertFalse($ec->equalsObjects($ai, $beijing));
        $this->assertTrue($ec->equalsObjects($ai, $ai));
        $this->assertSame($ec->getHashCodeObject($ai), $ec->getHashCodeObject($ai));
        // Farkli karakter -> pratikte farkli hash
        $this->assertNotSame($ec->getHashCodeObject($ai), $ec->getHashCodeObject($beijing));
    }
}
