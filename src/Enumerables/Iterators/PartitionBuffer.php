<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Closure;

/**
 * partition() icin paylasilan tek-gecis tamponu (F.27-G6c-2c, @internal).
 *
 * PartitionIterator'in iki tarafi (eslesenler / eslesmeyenler) ayni tamponu
 * paylasir. Kaynak TAM OLARAK BIR KEZ gezilir: hangi taraf once erisirse
 * tamponu o doldurur (tembel), digeri dolu bulur. Boylece generator gibi
 * tek-tuketim kaynaklari da ikiye ayrilabilir — "iki where" yolunun
 * ikinci turda BOS uretmesi (probe kaniti) burada yasanmaz.
 *
 * KAE: anahtarlar KORUNUR — her kayit [anahtar, deger] cifti olarak
 * tutulur; duplicate ve object/float anahtarlar kayipsiz tasinir (native
 * dizi anahtarina yazilmaz, madde 79: dizi litarali null/float anahtar
 * koersiyonlar).
 *
 * LAZY: kurulumda HICBIR SEY gezilmez; ilk okuma (matched/unmatched)
 * doldurur. Sayim/reversed kisayollari yalnizca tampon DOLUYSA bilgi verir
 * (K-O + CachedIterator disiplini: sayim icin akis gezilmez).
 *
 * @internal Yuzey degil; tuketicisi yalniz PartitionIterator'dir.
 */
final class PartitionBuffer
{
    /** @var list<array{0: mixed, 1: mixed}> */
    private array $matched = [];

    /** @var list<array{0: mixed, 1: mixed}> */
    private array $unmatched = [];

    private bool $filled = false;

    /**
     * @param iterable<array-key, mixed> $source
     * @param Closure(mixed, mixed): bool $predicate ($value, $key) -> bool
     */
    public function __construct(
        private readonly iterable $source,
        private readonly Closure $predicate
    ) {
    }

    /** @return iterable<array-key, mixed> */
    public function source(): iterable
    {
        return $this->source;
    }

    public function isFilled(): bool
    {
        return $this->filled;
    }

    /**
     * Kaynagi tek geciste ikiye ayirir; idempotent.
     */
    private function fill(): void
    {
        if ($this->filled) {
            return;
        }
        $predicate = $this->predicate;
        foreach ($this->source as $key => $value) {
            if ($predicate($value, $key)) {
                $this->matched[] = [$key, $value];
            } else {
                $this->unmatched[] = [$key, $value];
            }
        }
        $this->filled = true;
    }

    /** @return list<array{0: mixed, 1: mixed}> */
    public function matched(): array
    {
        $this->fill();
        return $this->matched;
    }

    /** @return list<array{0: mixed, 1: mixed}> */
    public function unmatched(): array
    {
        $this->fill();
        return $this->unmatched;
    }

    /** Sayim yalnizca tampon doluyken cagrilir (cagiran isFilled() kontrol eder). */
    public function matchedCount(): int
    {
        return count($this->matched);
    }

    /** Sayim yalnizca tampon doluyken cagrilir (cagiran isFilled() kontrol eder). */
    public function unmatchedCount(): int
    {
        return count($this->unmatched);
    }
}
