<?php

namespace Gek\Collections\Tests\Utils;

use Collator;
use Gek\Collections\Comparer;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Exceptions\NotSupportedException;
use Gek\Collections\StringEqualityComparer;
use Gek\Collections\Utils\IntlSupport;
use Gek\Collections\Utils\Str;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * F.30 — ext-intl kosullu yetenek kapisi testleri.
 *
 * Iki yonlu kilit:
 *  (1) intl'siz ortamda GARANTI edilen yuzey (ordinal comparer'lar, hash
 *      koleksiyonlari, Str dilsiz yolu) calismaya devam eder; ICU yuzeyi
 *      `Error: Class "Collator" not found` degil, `NotSupportedException`
 *      uretir.
 *  (2) intl'li ortamda F.30 refactor'u davranis degistirmedi: ordinal() bir
 *      Collator URETMEZ (lazy), culture()/invariant() ayni sonucu verir.
 *
 * Bu sinif hem intl'li hem intl'siz kosumda YESIL kalir (ICU testleri
 * ortama gore dallanir) — F.30'un "tek test seti, iki ortam" taahhudu.
 */
class IntlSupportTest extends TestCase
{

    public function testAvailableMatchesRuntime(): void
    {
        $expected = \extension_loaded('intl') && \class_exists(Collator::class);
        $this->assertSame($expected, IntlSupport::available());
    }

    #region (1) intl'siz garanti edilen yuzey

    public function testOrdinalComparerIsIntlIndependent(): void
    {
        // ordinal() ctor'dan gecer; F.30 oncesi ctor her yolda Collator
        // uretiyordu (intl'siz makinede fatal). Simdi lazy: ordinal() intl'ye
        // hic dokunmadan calismali.
        $c = Comparer::ordinal();
        $this->assertSame(-1, $c->compare('a', 'b'));
        $this->assertSame(0, $c->compare('a', 'a'));
    }

    public function testOrdinalIgnoreCaseComparerIsIntlIndependent(): void
    {
        $c = Comparer::ordinalIgnoreCase();
        $this->assertSame(0, $c->compare('A', 'a'));
        $this->assertLessThan(0, $c->compare('a', 'b'));
    }

    public function testOrdinalStringEqualityComparerIsIntlIndependent(): void
    {
        $this->assertTrue(StringEqualityComparer::ordinal()->equalsObjects('a', 'a'));
        $this->assertTrue(StringEqualityComparer::ordinalIgnoreCase()->equalsObjects('A', 'a'));
        $this->assertFalse(StringEqualityComparer::ordinal()->equalsObjects('A', 'a'));
    }

    public function testStrLanguageNeutralPathIsIntlIndependent(): void
    {
        // Dilsiz yol Transliterator istemez; intl olsun olmasin calisir.
        $this->assertSame('istanbul', Str::toLowerCase('ISTANBUL'));
        $this->assertSame('ISTANBUL', Str::toUpperCase('istanbul'));
    }

    #endregion (1) intl'siz garanti edilen yuzey

    #region (2) F.30 lazy Collator kilidi (intl'li ortamda anlamli)

    public function testOrdinalComparerDoesNotBuildCollator(): void
    {
        // F.30'un oz kaniti: ordinal() bir Collator ornegi TASIMAZ. Eski kod
        // ctor'da `new Collator(...)` uretip ardindan null'uyordu; bu kilit o
        // israfin geri gelmesini engeller.
        $c = Comparer::ordinal();
        $prop = (new ReflectionClass(Comparer::class))->getProperty('collator');
        $this->assertNull($prop->getValue($c), 'ordinal() Collator uretmemeli (lazy F.30)');
    }

    public function testNullCultureComparerDoesNotEagerlyBuildCollator(): void
    {
        // new Comparer(null) -> MODE_CULTURE ama collator null (lazy);
        // Collator yalniz string-string karsilastirmada dogar.
        $c = new Comparer(null);
        $prop = (new ReflectionClass(Comparer::class))->getProperty('collator');
        $this->assertNull($prop->getValue($c), 'ctor(null) Collator uretmemeli (lazy F.30)');
    }

    #endregion (2) F.30 lazy Collator kilidi

    #region (3) ICU yuzeyi: ortama gore exception ya da sonuc

    public function testCultureComparerGatesOnIntl(): void
    {
        if (!IntlSupport::available()) {
            $this->expectException(NotSupportedException::class);
            Comparer::culture('tr');

            return;
        }
        // intl varlikta culture() calisir; NotSupportedException BEKLENMEZ.
        $c = Comparer::culture('tr');
        $this->assertNotSame(0, $c->compare('a', 'b'));
    }

    public function testInvariantComparerGatesOnIntl(): void
    {
        if (!IntlSupport::available()) {
            $this->expectException(NotSupportedException::class);
            Comparer::invariant();

            return;
        }
        $this->assertSame(0, Comparer::invariant()->compare('a', 'a'));
    }

    public function testCultureAwareStringEqGatesOnIntl(): void
    {
        if (!IntlSupport::available()) {
            $this->expectException(NotSupportedException::class);
            StringEqualityComparer::cultureAware('tr');

            return;
        }
        $ec = StringEqualityComparer::cultureAware('tr');
        $this->assertTrue($ec->equalsObjects("\u{0130}", 'i'));
    }

    public function testExplicitCultureConstructorGatesOnIntl(): void
    {
        if (!IntlSupport::available()) {
            $this->expectException(NotSupportedException::class);
            new Comparer('tr');

            return;
        }
        $this->assertNotSame(0, (new Comparer('tr'))->compare('a', 'b'));
    }

    public function testRequireIntlThrowsWhenMissing(): void
    {
        if (IntlSupport::available()) {
            $this->markTestSkipped('requireIntl() yalniz intl yoksa throw eder; bu ortamda intl var.');
        }
        try {
            IntlSupport::requireIntl('Culture-aware comparison');
            $this->fail('NotSupportedException beklenirdi.');
        } catch (NotSupportedException $e) {
            $this->assertStringContainsString('intl', $e->getMessage());
            $this->assertStringContainsString('Culture-aware comparison', $e->getMessage());
        }
    }

    #endregion (3) ICU yuzeyi

    #region (4) Str fallback: intl yoksa dilsiz fold'a duser

    public function testStrLanguagePathNeverCrashes(): void
    {
        // intl yoksa getTransliterator() null donerur ve convertCase()
        // mb_convert_case fallback'ine duser (DECISIONS 8'in istegi); intl
        // varsa Transliterator yolu kullanilir. IKI durumda da crash YOK,
        // sonuc bos olmayan string.
        $lower = Str::toLowerCase('ISTANBUL', null, 'tr');
        $this->assertNotSame('', $lower);
        $upper = Str::toUpperCase('istanbul', null, 'tr');
        $this->assertNotSame('', $upper);
    }

    public function testStrFallbackEqualsLanguageNeutralWhenNoIntl(): void
    {
        if (IntlSupport::available()) {
            $this->markTestSkipped('Bu kilit yalniz intl YOKKEN anlamli; intl varken tr-Lower I->\u{0131} yapar (farkli).');
        }
        // intl yoksa dilli yol dilsiz fold'a duser: 'ISTANBUL' -> 'istanbul'.
        $this->assertSame(
            Str::toLowerCase('ISTANBUL'),
            Str::toLowerCase('ISTANBUL', null, 'tr'),
            'intl yokken dilli yol dilsiz fallback ile ayni olmali'
        );
    }

    #endregion (4) Str fallback

    #region (5) ICU cagri siniri: Collator false dondururse net hata

    /**
     * `Collator::compare()` PHP sozlesmesinde `int|false` donebilir (ic stub
     * boyle bildirir; olculdu — imzayi bozan bir subclass Deprecated uyarisi
     * veriyor). Gercek ICU'nun false donecegini hicbir kosulda
     * uretemedigimiz icin bu dalı sahte bir Collator ile dogruluyoruz.
     *
     * Neden onemli: `false` sizarsa `compare(...) === 0` degerlendirmesi
     * sessizce "esit degil" olur ve hash/esitlik sozlesmesi exception
     * olmadan kirilir. Sinir bunu InvalidOperationException'a cevirir.
     *
     * @requires extension intl
     */
    public function testCollatorCompareRejectsFalse(): void
    {
        $fake = new FalseReturningCollator();

        $this->expectException(InvalidOperationException::class);
        $this->expectExceptionMessage('Collator::compare() returned bool');
        IntlSupport::collatorCompare($fake, 'a', 'b');
    }

    /** @requires extension intl */
    public function testCollatorSortKeyRejectsFalse(): void
    {
        $fake = new FalseReturningCollator();

        $this->expectException(InvalidOperationException::class);
        $this->expectExceptionMessage('Collator::getSortKey() returned bool');
        IntlSupport::collatorSortKey($fake, 'a');
    }

    /**
     * Sinirin KIMLIK-NOTR oldugunun kilidi: gercek Collator'a gidip gelen
     * degeri degistirmez. Sinirin sorumlulugu yalnizca tip kontrolu —
     * strength/kolasyon davranisi StringEqualityComparer'in isidir ve orada
     * kilitlidir (testStringEqSortKeyFollowsEquality).
     *
     * @requires extension intl
     */
    public function testCollatorHelpersPassThroughRealValues(): void
    {
        $real = new Collator('tr');
        $real->setStrength(Collator::SECONDARY);

        $this->assertSame(0, IntlSupport::collatorCompare($real, 'a', 'a'));
        $this->assertLessThan(0, IntlSupport::collatorCompare($real, 'a', 'b'));
        $this->assertSame(
            $real->getSortKey('istanbul'),
            IntlSupport::collatorSortKey($real, 'istanbul'),
            'sinir sort key degerini degistirmemeli'
        );
        $this->assertSame(
            $real->compare('isik', 'ISIK'),
            IntlSupport::collatorCompare($real, 'isik', 'ISIK'),
            'sinir compare sonucunu degistirmemeli'
        );
    }

    #endregion (5) ICU cagri siniri
}
