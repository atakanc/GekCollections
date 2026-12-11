<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\ArrayList;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\NotSupportedException;
use JsonSerializable;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function json_decode;
use function json_encode;

/**
 * F.24 / DECISIONS madde 9.12 — JsonSerializable sozlesmesi SIMSIYE testi.
 *
 * Gecmiste bes tip JsonSerializable'i ATLAMISTI ve json_encode sesiz `{}`
 * uretiyordu (DECISIONS satir 951-962: "test olsaydi hic biriktirilmezdi").
 * Bu dosya ayni sinif hatanin tekrarini 10 tip uzerinde tek noktadan engeller:
 *   1) JsonSerializable arayuzu + jsonSerialize() sinifin kendi bildirimi (4.1).
 *   2) jsonSerialize() === toArray() (madde 4.2 ucuncu kural: JSON ile toArray
 *      arasinda sira/sekil farki OLAMAZ).
 *   3) json_encode(ciktilarinda ic yapi sizintisi yok (9.12 kirmizi kosullari).
 *   4) Bos koleksiyon `[]` uretir — sesiz `{}` DEGIL (4.1 gerekcesi).
 *   5) Enumerable jsonlasamaz (madde 3.3): sesiz `{}` yerine NotSupportedException.
 *
 * Kullanimda KALAN NOT (kesif K7): json kiyaslarinda bayraklar sabittir
 * (JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION). Farkli bayrak,
 * UTF-8 icerikte `u00fc` vs `u00fc` gibi SAHTE fark uretir (probe1'de
 * ArrayList'te yanlis alarmin kok nedeni).
 */
final class JsonSerializableContractTest extends TestCase
{
    /** Karsilastirmalarda kullanilan sabit JSON bayraklari (kesif K7 dersi). */
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * Madde 4.1: her somut koleksiyon JsonSerializable uygular ve
     * jsonSerialize() sinifin KENDI bildirimidir (mirasla devralma yok).
      * @requires extension intl
     */
    public function testEveryCollectionImplementsJsonSerializable(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $collection = $factory();
            $ref = new ReflectionClass($collection);

            self::assertInstanceOf(
                JsonSerializable::class,
                $collection,
                "{$name}: JsonSerializable uygulamıyor — json_encode sesiz {} uretirir (madde 4.1)."
            );
            self::assertTrue($ref->hasMethod('jsonSerialize'), "{$name}: jsonSerialize() yok.");
            self::assertSame(
                $ref->getName(),
                $ref->getMethod('jsonSerialize')->getDeclaringClass()->getName(),
                "{$name}: jsonSerialize() sinifin KENDI bildirimi olmali."
            );
        }
    }

    /**
     * Madde 4.2 ucuncu kural: jsonSerialize() ciktisi toArray() ile SIMAYNI.
     * (Semsinin en guclu iddiasidir; sozluklerdeki sekil istisnasi 4.11
     * geregi zaten toArray semasidir — o yuzden iki kapi ayni diziyi dondurur.)
      * @requires extension intl
     */
    public function testJsonSerializeIsIdenticalToToArray(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $collection = $factory();

            self::assertSame(
                $collection->toArray(),
                $collection->jsonSerialize(),
                "{$name}: jsonSerialize() ile toArray() ayni dizi degil (madde 4.2)."
            );
        }
    }

    /**
     * json_encode(koleksiyon) === json_encode(toArray(koleksiyon)) — sabit
     * bayraklarla (kesif K7).
      * @requires extension intl
     */
    public function testJsonEncodingMatchesArrayEncoding(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $collection = $factory();

            self::assertSame(
                json_encode($collection->toArray(), self::JSON_FLAGS),
                json_encode($collection, self::JSON_FLAGS),
                "{$name}: JSON ciktilari birebir ayni degil (madde 4.2)."
            );
        }
    }

    /**
     * DECISIONS 9.12 kirmizi kosullari JSON ANAHTARLARINDA: `_` ile baslayan
     * anahtar veya 15+ haneli sayisal anahtar (hash) gorulurse kirmizi.
     *
     * Tarama json_decode ANAHTARLARI uzerinden yapilir; degerler taranmaz —
     * kullanicinin kendi verisindeki `_foo` anahtarli nesne sahte pozitif
     * uretmesin diye fixture degerleri sade tutulur (factories sade veri).
      * @requires extension intl
     */
    public function testJsonOutputHasNoInternalStructureKeys(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $decoded = json_decode(json_encode($factory(), self::JSON_FLAGS), true);

            self::assertIsArray($decoded, "{$name}: JSON cozulemedi (gecersiz cikti).");
            self::assertSame(
                [],
                CollectionContractSupport::scanKeysForLeaks($decoded, 'json'),
                "{$name}: JSON cikisinda ic yapi anahtari sizdi (madde 9.12)."
            );
        }
    }

    /**
     * Madde 4.1: JSON ciktilari dizi (list) olarak baslar — nesne `{` DEGIL.
     * Tum tiplerde (sozlukler dahil, 4.11 pair semasi) ust yapi listedir.
      * @requires extension intl
     */
    public function testJsonOutputIsAlwaysAListNotObject(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $json = json_encode($factory(), self::JSON_FLAGS);

            self::assertIsString($json, "{$name}: json_encode false dondurdu.");
            self::assertStringStartsWith(
                '[',
                $json,
                "{$name}: JSON nesne olarak basladi — ic yapi sizintisi suphesi (madde 4.1/4.11)."
            );
        }
    }

    /**
     * Madde 4.1: bos koleksiyon `[]` uretir; sesiz `{}` veya `null` DEGIL.
      * @requires extension intl
     */
    public function testEmptyCollectionsEncodeToEmptyArray(): void
    {
        foreach (CollectionContractSupport::emptyFactories() as $name => $factory) {
            self::assertSame(
                '[]',
                json_encode($factory(), self::JSON_FLAGS),
                "{$name}: bos koleksiyon '[]' uretmedi (madde 4.1)."
            );
        }
    }

    /**
     * Madde 3.3: Enumerable jsonlasamaz — sesiz `{}` yerine fail-fast.
     *
     * Kesif K5: tamir oncesinde `json_encode(Enumerable)` sesiz `{}` donduruyordu
     * (DECISIONS 3.3'un acik ihlali). Artim `jsonSerialize()` →
     * NotSupportedException; exception json_encode'a yayilir (probe Q1).
     */
    public function testEnumerableJsonEncodingThrowsNotSupportedException(): void
    {
        $enumerable = (new ArrayList([1, 2, 3]))->asEnumerable();

        self::assertInstanceOf(Enumerable::class, $enumerable);

        $this->expectException(NotSupportedException::class);
        $this->expectExceptionMessageMatches('/toArray/');

        json_encode($enumerable, self::JSON_FLAGS);
    }

    /**
     * Madde 3.3: dogrudan jsonSerialize() cagrisi da ayni sekilde reddedilir.
     */
    public function testEnumerableJsonSerializeMethodThrowsNotSupportedException(): void
    {
        $enumerable = (new ArrayList([1, 2, 3]))->asEnumerable();

        $this->expectException(NotSupportedException::class);

        $enumerable->jsonSerialize();
    }
}
