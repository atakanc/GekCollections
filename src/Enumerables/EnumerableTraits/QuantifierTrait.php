<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Utils\SequenceHelper;

/**
 * Niceleyici (quantifier) operatorleri (trait bolunmesi).
 *
 * KOPYA NOTU: govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * containsItem/sequenceEqual callable KABUL EDER (K5,
 * revizyonu: sade esitlikte callable kullanici kolayligi; imza
 * `EqualityComparerInterface|callable|null`). sequenceEqual sayim kisayolu
 * tuketmeden false uretebilir (farkli uzunluk). tryGetNonEnumeratedCount
 * uc-kapi resolveCount()'a devreder (kernel sinifta).
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait QuantifierTrait
{
    public function all(callable $fn): bool
    {
        foreach ($this->getIterator() as $k => $v) {
            if (!$fn($v, $k)) {
                return false;
            }
        }
        return true;
    }

    public function any(?callable $fn = null): bool
    {
        if ($fn === null) {
            $it = $this->toIterator();
            $it->rewind();
            return $it->valid();
        }
        foreach ($this->getIterator() as $k => $v) {
            if ($fn($v, $k)) {
                return true;
            }
        }
        return false;
    }

    public function containsItem(mixed $value, EqualityComparerInterface|callable|null $comparer = null): bool
    {
        if ($comparer === null) {
            $comparer = EqualityComparer::Default();
        }
        foreach ($this as $i) {
            $hit = $comparer instanceof EqualityComparerInterface
                ? $comparer->equalsObjects($value, $i)
                : $comparer($value, $i);
            if ($hit) {
                return true;
            }
        }
        return false;
    }

    public function sequenceEqual(
        iterable $second,
        EqualityComparerInterface|callable|null $equalityComparer = null,
        bool $compareKeys = false
    ): bool {
        if ($this === $second) {
            return true;
        }
        if ($second instanceof self && $second->iterable === $this->iterable) {
            return true;
        }
        $tCount = 0;
        $sCount = 0;
        $tCountable = $this->tryGetNonEnumeratedCount($tCount);
        $sCountable = false;
        if ($second instanceof self) {
            $sCountable = $second->tryGetNonEnumeratedCount($sCount);
        } elseif (is_countable($second)) {
            $sCount = count($second);
            $sCountable = true;
        }
        if ($tCountable && $sCountable && $tCount !== $sCount) {
            return false;
        }
        $eq = $equalityComparer ?? EqualityComparer::Default();
        $countA = $tCountable ? static fn(): int => $tCount : null;
        $countB = $sCountable ? static fn(): int => $sCount : null;
        return SequenceHelper::sameSequence($this, $second, $eq, $compareKeys, $countA, $countB);
    }

    /**
     * Tries to determine the number of elements in a sequence without forcing
     * an enumeration.
     *
     * @param int $count When this method returns, contains the number of
     *        elements in the source, or 0 if the count cannot be determined
     *        without enumeration.
     * @return bool true if the source count can be determined without
     *        enumeration; otherwise, false.
     */
    #[\Override]
    public function tryGetNonEnumeratedCount(int &$count): bool
    {
        $c = $this->resolveCount();
        if ($c === null) {
            $count = 0;
            return false;
        }
        $count = $c;
        return true;
    }
}
