<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Exceptions;

use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\GekCollectionsException;
use Gek\Collections\Exceptions\GekCollectionsExceptionInterface;
use Gek\Collections\Exceptions\InvalidOperationException;
use Gek\Collections\Exceptions\NotSupportedException;
use Gek\Collections\Exceptions\InvalidArgumentException as GekInvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * F.7: istisna ailesi sozlesmesi.
 *
 * Kilitleyen davranislar:
 *  - hiyerarsi (interface + native PHP baglanti noktasi)
 *  - `catch (GekCollectionsExceptionInterface)` TEK "tumunu yakala" kapi
 *  - `getArgumentName()` homojen API: IA kolu dolarsiz isim, digerleri null
 *  - argumentName kod kaliciligi
 *
 * Hedef: PHP 8.2+
 */
final class ExceptionContractTest extends TestCase
{
    // ---- Hiyerarşi --------------------------------------------------------

    public function testInterfaceIsMarkerHierarchy(): void
    {
        $this->assertInstanceOf(GekCollectionsExceptionInterface::class, new GekCollectionsException('x'));
        $this->assertInstanceOf(GekCollectionsExceptionInterface::class, new InvalidOperationException('x'));
        $this->assertInstanceOf(GekCollectionsExceptionInterface::class, new NotSupportedException('x'));
        $this->assertInstanceOf(GekCollectionsExceptionInterface::class, new GekInvalidArgumentException('x'));
        $this->assertInstanceOf(GekCollectionsExceptionInterface::class, new ArgumentOutOfRangeException('x'));
    }

    public function testArgumentInvalidBranchIsNativeInvalidArgument(): void
    {
        // Tüketici kodu native \InvalidArgumentException yakalıyorsa da çalışmalı.
        $this->assertInstanceOf(\InvalidArgumentException::class, new GekInvalidArgumentException('x'));
        $this->assertInstanceOf(\InvalidArgumentException::class, new ArgumentOutOfRangeException('x'));
        // GekCollectionsException kolu native \InvalidArgumentException DEĞİL.
        $this->assertNotInstanceOf(\InvalidArgumentException::class, new GekCollectionsException('x'));
        $this->assertNotInstanceOf(\InvalidArgumentException::class, new InvalidOperationException('x'));
    }

    public function testArgumentOutOfRangeIsInvalidArgument(): void
    {
        $this->assertInstanceOf(GekInvalidArgumentException::class, new ArgumentOutOfRangeException('x'));
        $this->assertInstanceOf(GekCollectionsException::class, new InvalidOperationException('x'));
        $this->assertInstanceOf(GekCollectionsException::class, new NotSupportedException('x'));
    }

    // ---- Tek "tümünü yakala" kapısı --------------------------------------

    public function testCatchByInterfaceCatchesEverything(): void
    {
        $caught = 0;
        $samples = [
            new GekCollectionsException('x'),
            new InvalidOperationException('x'),
            new NotSupportedException('x'),
            new GekInvalidArgumentException('x'),
            new ArgumentOutOfRangeException('x'),
        ];
        foreach ($samples as $e) {
            try {
                throw $e;
            } catch (GekCollectionsExceptionInterface $t) {
                $caught++;
                $this->assertInstanceOf(Throwable::class, $t);
            }
        }
        $this->assertCount(5, $samples);
        $this->assertSame(5, $caught);
    }

    // ---- getArgumentName homojen API --------------------------------------

    public function testArgumentNameRoundTripOnArgumentBranch(): void
    {
        $e = new GekInvalidArgumentException('Key must not be null.', argumentName: 'key');
        $this->assertSame('key', $e->getArgumentName());
        $this->assertSame('Key must not be null.', $e->getMessage());
    }

    public function testArgumentNameNullWhenOmitted(): void
    {
        $this->assertNull((new GekInvalidArgumentException('x'))->getArgumentName());
        $this->assertNull((new ArgumentOutOfRangeException('x'))->getArgumentName());
    }

    public function testArgumentNameIsNullOnNonArgumentBranch(): void
    {
        $this->assertNull((new GekCollectionsException('x'))->getArgumentName());
        $this->assertNull((new InvalidOperationException('x'))->getArgumentName());
        $this->assertNull((new NotSupportedException('x'))->getArgumentName());
    }

    // ---- Gerçek atımlardan argumentName taşıması --------------------------

    public function testRealThrowsCarryArgumentName(): void
    {
        $d = new \Gek\Collections\Dictionary();
        try {
            $d->addKeyValue(null, 1);
            $this->fail('null key atılmalı');
        } catch (GekInvalidArgumentException $e) {
            $this->assertSame('key', $e->getArgumentName());
        }

        try {
            $d->add('not-a-kvp');
            $this->fail('KVP dışı item atılmalı');
        } catch (GekInvalidArgumentException $e) {
            $this->assertSame('item', $e->getArgumentName());
        }

        $h = new \Gek\Collections\HashTable();
        $h->addKeyValue('a', 1);
        try {
            $h->addKeyValue('a', 2);
            $this->fail('duplicate key atılmalı');
        } catch (GekInvalidArgumentException $e) {
            $this->assertSame('key', $e->getArgumentName());
        }
    }

    // ---- F.7 semantik kararları (BC-break serbest — ilk sürüm öncesi) ------

    public function testDuplicateKeyIsInvalidArgumentOnBothDictionaries(): void
    {
        // Dictionary (.NET: ArgumentException) ve HashTable artık AYNI sınıfta atar.
        $d = new \Gek\Collections\Dictionary();
        $d->addKeyValue('k', 1);
        try {
            $d->addKeyValue('k', 2);
            $this->fail('duplicate key atılmalı');
        } catch (GekInvalidArgumentException $e) {
            $this->assertSame('key', $e->getArgumentName());
        }
    }

    public function testNullKeyIsInvalidArgumentOnDictionaryPaths(): void
    {
        // addKeyValue YOLU (F.7 öncesi tryInsert InvalidOperationException atıyordu).
        $d = new \Gek\Collections\Dictionary();
        $this->expectException(GekInvalidArgumentException::class);
        $d->addKeyValue(null, 1);
    }
}
