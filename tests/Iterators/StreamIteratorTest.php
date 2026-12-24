<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Iterators;

use Error;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Iterators\StreamIterator;
use PHPUnit\Framework\TestCase;

use function fclose;
use function fopen;
use function fwrite;
use function iterator_to_array;
use function rewind as php_rewind;

/**
 * StreamIterator birim testleri.
 *
 * NEDEN VAR: bu sinifin hic testi yoktu ve iki sessiz hata birikiyordu
 * (olculdu, 23.12.2026):
 *   1) Bos akis tek bos-string elemani uretiyordu ([""] yerine []).
 *   2) current() yan-etki tasiyordu; ayni adimda iki kez cagrilirsa bir
 *      sonraki bayti tuketip atliyordu.
 * Ikisi de "yesil test, bozuk davranis" ornegi: kapilar testi olmayan bir
 * sinifi korumuyor.
 *
 * Test yazim kalibi: her vaka hem iteratoru dogrudan hem de
 * Enumerable::wrap() uzerinden kuruluyor — kullanici yuzeyi ikinci olan.
 */
final class StreamIteratorTest extends TestCase
{
    /**
     * @return resource
     */
    private static function memoryStream(string $content)
    {
        $handle = fopen('php://memory', 'r+b');
        self::assertIsResource($handle);
        fwrite($handle, $content);
        php_rewind($handle);
        return $handle;
    }

    // ---- bos akis ---------------------------------------------------------

    public function testEmptyStreamProducesNoElements(): void
    {
        $iterator = new StreamIterator(self::memoryStream(''));

        self::assertFalse($iterator->valid(), 'Bos akista rewind sonrasi valid() false olmali.');
        self::assertSame([], iterator_to_array($iterator));
    }

    public function testEmptyStreamWrappedInEnumerable(): void
    {
        $stream = self::memoryStream('');

        self::assertSame([], Enumerable::wrap($stream)->toArray());
    }

    public function testEmptyStreamCountIsZero(): void
    {
        $stream = self::memoryStream('');

        self::assertSame(0, Enumerable::wrap($stream)->count());
    }

    // ---- tek ve cok baytli icerik ----------------------------------------

    public function testSingleByteStream(): void
    {
        $iterator = new StreamIterator(self::memoryStream('a'));

        self::assertSame(['a'], iterator_to_array($iterator));
    }

    public function testMultiByteContentIsReadByteByByte(): void
    {
        // Dokumante edilmis davranis: akis 1 baytlik parcalar halinde gezilir.
        // Cok baytli UTF-8 karakteri bu yuzden parcalanir — akis uyarisi.
        $iterator = new StreamIterator(self::memoryStream('ab'));

        self::assertSame(['a', 'b'], iterator_to_array($iterator));
    }

    public function testKeysAreZeroBasedSequence(): void
    {
        $iterator = new StreamIterator(self::memoryStream('abc'));

        self::assertSame([0, 1, 2], array_keys(iterator_to_array($iterator)));
    }

    public function testCountMatchesToArrayLength(): void
    {
        // Eski hatanin kilidi: count() 4, toArray() 3 eleman uretiyordu.
        $stream = self::memoryStream('abc');

        $count    = Enumerable::wrap($stream)->count();
        $material = Enumerable::wrap(self::memoryStream('abc'))->toArray();

        self::assertSame(count($material), $count);
        self::assertSame(3, $count);
    }

    // ---- current() yan-etkisizligi (asil tuzağın kilidi) ------------------

    public function testCurrentIsSideEffectFree(): void
    {
        $iterator = new StreamIterator(self::memoryStream('ab'));
        $iterator->rewind();

        self::assertTrue($iterator->valid());
        // Ayni adimda uc kez okuma — hicbiri tuketmemeli.
        self::assertSame('a', $iterator->current());
        self::assertSame('a', $iterator->current());
        self::assertSame('a', $iterator->current());
        self::assertSame(0, $iterator->key());

        $iterator->next();
        self::assertSame('b', $iterator->current());
    }

    public function testRepeatedCurrentDoesNotSkipBytes(): void
    {
        // Eski halde bu vaka 'a'yi hic uretmeden atliyordu.
        $iterator = new StreamIterator(self::memoryStream('abc'));
        $seen     = [];

        for ($iterator->rewind(); $iterator->valid(); $iterator->next()) {
            $iterator->current();
            $iterator->current();
            $seen[] = $iterator->current();
        }

        self::assertSame(['a', 'b', 'c'], $seen);
    }

    public function testValidDoesNotConsume(): void
    {
        $iterator = new StreamIterator(self::memoryStream('ab'));
        $iterator->rewind();

        self::assertTrue($iterator->valid());
        self::assertTrue($iterator->valid());
        self::assertTrue($iterator->valid());
        self::assertSame('a', $iterator->current());
    }

    // ---- rewind / cok kez tuketim ----------------------------------------

    public function testRewindRestartsFromBeginning(): void
    {
        $iterator = new StreamIterator(self::memoryStream('abc'));

        self::assertSame(['a', 'b', 'c'], iterator_to_array($iterator));
        self::assertSame(['a', 'b', 'c'], iterator_to_array($iterator));
    }

    public function testEnumerableWrapsRewindableStreamTwice(): void
    {
        $stream = self::memoryStream('xy');
        $flow   = Enumerable::wrap($stream);

        self::assertSame(['x', 'y'], $flow->toArray());
        self::assertSame(['x', 'y'], $flow->toArray());
    }

    // ---- tukenen akista current() ----------------------------------------

    public function testCurrentAfterExhaustionThrows(): void
    {
        $iterator = new StreamIterator(self::memoryStream(''));
        $iterator->rewind();

        $this->expectException(Error::class);
        $iterator->current();
    }

    // ---- dikey: icerik korunumu ------------------------------------------

    public function testBinaryContentRoundTrips(): void
    {
        $payload = "\x00\x01\xff\xfe binary";
        $iterator = new StreamIterator(self::memoryStream($payload));

        self::assertSame($payload, implode('', iterator_to_array($iterator)));
    }

    /**
     * NUL bayti bir ELEMANDIR, bitis sinyali degil.
     *
     * Bu vaka `fread($h, 1)` yerine `fgetc()` tercih edilmesinin sebebi:
     * fread basarili okumada da bos string denebilecek kenar durumlar
     * tasirken fgetc yalnizca gercek EOF/hatada false dondurur. NUL ile
     * dolu bir akis iki eleman uretmeli, sifir degil.
     */
    public function testNullBytesAreElementsNotTerminators(): void
    {
        $iterator = new StreamIterator(self::memoryStream("\x00\x00"));
        $seen     = iterator_to_array($iterator);

        self::assertCount(2, $seen);
        self::assertSame("\x00", $seen[0]);
        self::assertSame(1, strlen($seen[0]), 'NUL baytinin uzunlugu 1 olmali (bos string degil).');
    }}
