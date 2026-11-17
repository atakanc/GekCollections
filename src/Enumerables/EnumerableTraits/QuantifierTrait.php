<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Utils\SequenceHelper;

/**
 * Niceleyici (quantifier) operatorleri (F.27-G6c-3d-3 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * containsItem/sequenceEqual callable KABUL EDER (K5, DECISIONS 2.11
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
     * Numaralandırmayı zorlamadan bir dizideki öğelerin sayısını belirlemeye çalışır.
     *
     * @param int $count Bu yöntem geri döndüğünde, kaynaktaki öğelerin sayısını veya numaralandırma olmadan sayı belirlenemezse 0'ı içerir.
     * @return bool true kaynak sayısı numaralandırma olmadan belirlenebiliyorsa; Aksi takdirde, false.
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
