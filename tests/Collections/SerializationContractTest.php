<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\NotSupportedException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Throwable;

use function array_keys;
use function array_unique;
use function array_values;
use function serialize;
use function sort;
use function str_contains;
use function unserialize;

/**
 * F.24 / DECISIONS madde 9.12 — Serilestirme sozlesmesi SIMSIYE testi.
 *
 * 10 koleksiyon tipini DONGUYLE gecer. Tip-bazli derin testler (DictionaryTest,
 * SortedSetTest, ...) zaten ~140 vaka tasiyor; bu dosyanin isi onlari TEKRAR
 * ETMEK degil, uc sey:
 *   1) Yeni bir koleksiyon tipi listeye eklenmeden belirirse KIRMIZI dusurur
 *      (discoverConcreteCollectionTypes kiliti) — DECISIONS satir 961'in
 *      ("test olsaydi hic biriktirilmezdi") gercek panzehiri.
 *   2) Tipler arasi tutarlik TEK yerde: payload semasi (3.6), hash/property
 *      sizintisi yok (3.4 + 9.12), varsayilan karsilastirici tasinmaz (3.9),
 *      bozuk payload reddi (3.8).
 *   3) Sozlesme degisikligi 10 dosyada degil 1 dosyada kirilir.
 *
 * Test yazim kalibi (F.24 kesif K4): round-trip dogrulamasi HEP
 * `assertSame($c->toArray(), $rt->toArray())`. `assertEquals($koleksiyon, ...)`
 * KULLANILMAZ — LinkedList'in dongusel halka grafigi PHP `==` karsilasmasinda
 * `Error: Nesting level too deep` uretir (kesif K4).
 */
final class SerializationContractTest extends TestCase
{
    /**
     * Sozlesme listesi src/ agaciyla birebir ayni olmali.
     *
     * Yeni bir CollectionInterface uygulayicisi eklenip CONTRACT_TYPES listesi
     * guncellenmezse bu test kirilir: semsiye sozlesme testinin kapsami
     * sessizce daralamaz.
     */
    public function testContractTypeListMatchesSourceTree(): void
    {
        $expected = CollectionContractSupport::CONTRACT_TYPES;
        sort($expected);

        self::assertSame(
            $expected,
            CollectionContractSupport::discoverConcreteCollectionTypes(),
            'src/ altindaki CollectionInterface uygulayicilari ile sozlesme listesi ayni degil — '
            . 'yeni tip mi eklendi? Listeyi guncelle (F.24).'
        );
    }

    /**
     * Sozlesme listesi bos degil, benzersiz ve her giri gercek bir koleksiyon.
      * @requires extension intl
     */
    public function testContractTypeListIsWellFormed(): void
    {
        $types = CollectionContractSupport::CONTRACT_TYPES;

        self::assertCount(10, $types);
        self::assertSame(array_values(array_unique($types)), $types);

        foreach (CollectionContractSupport::factories() as $name => $factory) {
            self::assertInstanceOf(
                CollectionInterface::class,
                $factory(),
                "{$name}: CollectionInterface uygulamiyor."
            );
            self::assertSame($name, (new ReflectionClass($factory()))->getShortName());
        }
    }

    /**
     * Madde 3.2: her sinif __serialize / __unserialize uygular (kendi sinifinda).
      * @requires extension intl
     */
    public function testMagicSerializationMethodsAreOwnDeclarations(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $ref = new ReflectionClass($factory());

            foreach (['__serialize', '__unserialize'] as $method) {
                self::assertTrue(
                    $ref->hasMethod($method),
                    "{$name}: {$method}() tanimli degil (madde 3.2)."
                );
                self::assertTrue(
                    $ref->getMethod($method)->isPublic(),
                    "{$name}: {$method}() public olmali."
                );
                self::assertSame(
                    $ref->getName(),
                    $ref->getMethod($method)->getDeclaringClass()->getName(),
                    "{$name}: {$method}() sinifin KENDI bildirimi olmali (miras yetmez)."
                );
            }
        }
    }

    /**
     * Madde 3.1: eski `Serializable` arayuzu hicbir tipte geri gelmemeli.
      * @requires extension intl
     */
    public function testLegacySerializableInterfaceIsAbsent(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $interfaces = class_implements($factory()) ?: [];

            self::assertArrayNotHasKey(
                'Serializable',
                $interfaces,
                "{$name}: deprecated Serializable arayuzu var (madde 3.1)."
            );
        }
    }

    /**
     * Madde 3.6 + 3.9: payload yalnizca v / d anahtarlarindan olusur (ozel
     * karsilastirici yoksa 'c' HIC olmamali).
      * @requires extension intl
     */
    public function testPayloadSchemaIsVersionAndDataOnly(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $payload = $factory()->__serialize();
            $keys = array_keys($payload);
            sort($keys);

            self::assertSame(
                ['d', 'v'],
                $keys,
                "{$name}: varsayilan karsilastiriciyla payload yalnizca v + d tasir (3.6/3.9), "
                . 'bulunan: ' . CollectionContractSupport::payloadKeyNames($payload)
            );
            self::assertSame(1, $payload['v'], "{$name}: surum etiketi 1 olmali (madde 3.6).");
            self::assertIsArray($payload['d'], "{$name}: 'd' veri alani dizi olmali.");
        }
    }

    /**
     * Madde 3.4 + DECISIONS 9.12: payload AGACINDA ic property adi (`_...`) veya
     * 15+ haneli sayisal anahtar (hash) bulunamaz.
      * @requires extension intl
     */
    public function testPayloadTreeHasNoInternalLeaks(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            self::assertSame(
                [],
                CollectionContractSupport::scanKeysForLeaks($factory()->__serialize()),
                "{$name}: payload agacinda ic yapi sizintisi."
            );
        }
    }

    /**
     * Ayni dedektorler HAM serialize metninde: alt cizgili property adi ve
     * 15+ haneli tamsayi anahtari serialize akisina giremez (madde 3.4/3.6).
      * @requires extension intl
     */
    public function testSerializedStringHasNoInternalLeaks(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $raw = serialize($factory());

            self::assertTrue(
                str_contains($raw, 's:1:"v";') && str_contains($raw, 's:1:"d";'),
                "{$name}: serialize metninde v/d etiketleri gorunmuyor (madde 3.6)."
            );
            self::assertDoesNotMatchRegularExpression(
                '/s:\d+:"_[A-Za-z_]";/',
                $raw,
                "{$name}: serialize metninde alt cizgiyle baslayan property adi var (ic yapi sizintisi)."
            );
            self::assertDoesNotMatchRegularExpression(
                '/i:\d{15,};/',
                $raw,
                "{$name}: serialize metninde 15+ haneli tamsayi var (hash sizintisi, madde 3.4)."
            );
        }
    }

    /**
     * Madde 3.9: varsayilan karsilastirici payload'a HIC yazilmaz ('c' yok).
      * @requires extension intl
     */
    public function testDefaultComparerIsNotSerialized(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            self::assertArrayNotHasKey(
                'c',
                $factory()->__serialize(),
                "{$name}: varsayilan karsilastirici payload'a yazilmis (madde 3.9)."
            );
        }
    }

    /**
     * Round-trip: unserialize(serialize($c)) ayni icerigi ayni sirada uretir.
     * K4 kalibi — koleksiyonlar arasi `==` DEGIL, toArray kiyasi.
      * @requires extension intl
     */
    public function testRoundTripPreservesToArrayOutput(): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $original = $factory();
            $roundTripped = unserialize(serialize($original));

            self::assertInstanceOf($original::class, $roundTripped, "{$name}: tip korunmadi.");
            self::assertSame(
                $original->toArray(),
                $roundTripped->toArray(),
                "{$name}: round-trip toArray cikisini degistirdi."
            );
            self::assertSame($original->count(), $roundTripped->count(), "{$name}: sayim degisti.");
        }
    }

    /**
     * Bos koleksiyon round-tripi — her sozlesmenin kirilma noktasi.
      * @requires extension intl
     */
    public function testRoundTripOfEmptyCollections(): void
    {
        foreach (CollectionContractSupport::emptyFactories() as $name => $factory) {
            $original = $factory();
            $roundTripped = unserialize(serialize($original));

            self::assertSame([], $roundTripped->toArray(), "{$name}: bos koleksiyon bos donmedi.");
            self::assertSame(0, $roundTripped->count(), "{$name}: bos koleksiyon sayimi sifir degil.");
        }
    }

    /**
     * Madde 3.8 + 3.6: bozuk payload'larda __unserialize InvalidArgumentException
     * atar. Her tip TEK TEK dogrulanir — expectException yerine acik catch,
     * cunku expectException ilk firlatmada testi bitirir ve 10 tipin yalnizca
     * ilki kosardi (madde 61'in semsiye-test karsiligi).
     *
     * @dataProvider corruptPayloadProvider
      * @requires extension intl
     */
    public function testCorruptPayloadIsRejected(string $payloadName, array $payload): void
    {
        foreach (CollectionContractSupport::factories() as $name => $factory) {
            $collection = $factory();

            try {
                $collection->__unserialize($payload);
                self::fail("{$name}: bozuk payload ('{$payloadName}') reddedilmedi (madde 3.8).");
            } catch (InvalidArgumentException $exception) {
                // Iki mesaj ailesi gecerli: "Invalid serialized ..." (alan
                // hatasi) ve "Unsupported serialized ... format version ..."
                // (bilinmeyen surum) — ikisi de 'serialized' ortaktir.
                self::assertStringContainsString(
                    'serialized',
                    $exception->getMessage(),
                    "{$name}: reddedildi ama mesaj sozlesmeye uymuyor ('{$payloadName}')."
                );
            } catch (Throwable $exception) {
                self::fail(
                    "{$name}: bozuk payload ('{$payloadName}') beklenmeyen tip firlatti: "
                    . $exception::class . ' - ' . $exception->getMessage()
                );
            }
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function corruptPayloadProvider(): iterable
    {
        foreach (CollectionContractSupport::corruptPayloads() as $payloadName => $payload) {
            yield $payloadName => [$payloadName, $payload];
        }
    }

    /**
     * Madde 3.3: Enumerable serilestirilemez — kaza eseri degil, fail-fast.
     *
     * Kesif K5: tamir oncesinde __serialize YOKTU; hata PHP'nin kendi
     * "Serialization of 'Closure' is not allowed" mesajindan geliyordu —
     * kullanicinin ne yapacagini soylemiyordu.
     */
    public function testEnumerableSerializationThrowsNotSupportedException(): void
    {
        $enumerable = (new ArrayList([1, 2, 3]))->asEnumerable();

        self::assertInstanceOf(Enumerable::class, $enumerable);

        $this->expectException(NotSupportedException::class);
        $this->expectExceptionMessageMatches('/toArray/');

        serialize($enumerable);
    }

    /**
     * Madde 3.3: zincirli Enumerable de ayni sekilde reddedilir (closure
     * zincirinin varligi mesaji degistirmez).
     */
    public function testChainedEnumerableSerializationThrowsNotSupportedException(): void
    {
        $chained = (new ArrayList([1, 2, 3]))
            ->asEnumerable()
            ->where(static fn(int $value): bool => $value > 1);

        $this->expectException(NotSupportedException::class);

        serialize($chained);
    }
}
