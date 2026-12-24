<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Comparer;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Exceptions\InvalidOperationException;

/**
 * Kumeleme (aggregation) operatorleri (F.27-G6c-3d-3 trait bolunmesi).
 *
 * KOPYA NOTU (madde 68): govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * G6a SOZLESMELERI: aggregate deger-donusu `($acc,$value,$key)` (K4);
 * max/min/average bos akista THROW (K3, *OrDefault default yolu); maxBy/
 * minBy selector ZORUNLU (K6); max/min SELECTOR KAYBETTI — uc ayri ad uc
 * net islev: max=OGE, maxBy=kriterle OGE, maxSelectedValue=kriterin DEGERI
 * (K7). scanExtremum TEK motor (protected; Comparer::ordinal varsayilan, F.35).
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait AggregationTrait
{
    public function aggregate(callable $fn, mixed $start = null, ?callable $resultFn = null): mixed
    {
        $it = $this->toIterator();
        $it->rewind();
        if (!$it->valid()) {
            if ($start === null) {
                throw new InvalidOperationException('The iterator does not contain any elements.');
            }
            return $resultFn !== null ? $resultFn($start) : $start;
        }
        $total = $start;
        if ($total === null) {
            $total = $it->current();
            $it->next();
        }
        while ($it->valid()) {
            $total = $fn($total, $it->current(), $it->key());
            $it->next();
        }
        return $resultFn !== null ? $resultFn($total) : $total;
    }

    /**
     * Giriş dizisinin her bir öğesinde bir dönüştürme işlevi çağrılarak elde edilen  değerleri dizisinin toplamını hesaplar .
     *
     * @param (callable(TValue, mixed): (int|float|\GMP))|null $selectorFn
     * @return int|float|\GMP
     */
    #[\Override]
    public function sum(?callable $selectorFn = null): int|float|\GMP
    {
        $sum = 0;
        if ($selectorFn === null) {
            $it = $this->toIterator();
            $it->rewind();
            // Eski halde valid() kontrolu yapilmadan current() cagrilirdi;
            // EmptyIterator'da BadMethodCallException firlatirdi.
            if (!$it->valid()) {
                return 0;
            }
            $sum = $it->current() ?? 0;
            $it->next();
            while ($it->valid()) {
                $sum += $it->current();
                $it->next();
            }
            return $sum;
        }
        foreach ($this->toIterator() as $k => $v) {
            // 2.28 m1: selector YALNIZCA ($value, $key) alir.
            $sum += $selectorFn($v, $k);
        }
        return $sum;
    }

    #[\Override]
    public function average(?callable $fn = null): float
    {
        $sum = 0;
        $count = 0;
        if ($fn === null) {
            foreach ($this->getIterator() as $v) {
                if ($v !== null) { $sum += $v; $count++; }
            }
        } else {
            foreach ($this->getIterator() as $k => $v) {
                $v = $fn($v, $k);
                if ($v !== null) { $sum += $v; $count++; }
            }
        }
        if ($count === 0) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $sum / $count;
    }

    /**
     * Belirtilen dizideki kaç öğenin bir koşulu karşıladığını gösteren bir sayı döndürür.
     *
     * @param (callable(TValue, mixed): bool)|null $fn
     * @return int
     */
    #[\Override]
    public function count(?callable $fn = null): int
    {
        if ($fn !== null) {
            $count = 0;
            // 2.28 m1: predicate YALNIZCA ($value, $key) alir.
            foreach ($this->toIterator() as $k => $v) {
                if ($fn($v, $k)) {
                    $count++;
                }
            }
            return $count;
        }
        $c = $this->resolveCount();
        if ($c !== null) {
            return $c;
        }
        $count = 0;
        // Sayim her zaman TAZE iterator uzerinden yapilir; onceki bir
        // tuketimin birakabileceği konum durumu miras alinmaz.
        foreach ($this->toIterator() as $v) {
            $count++;
        }
        return $count;
    }

    public function max(ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum(null, $comparer, true);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function maxOrDefault(mixed $default, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum(null, $comparer, true);
        return $found === null ? $default : $found[1];
    }

    public function maxSelectedValue(callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[2];
    }

    public function maxSelectedValueOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        return $found === null ? $default : $found[2];
    }

    public function maxBy(callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function maxByOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        return $found === null ? $default : $found[1];
    }

    public function maxByEntry(?callable $selector = null, ComparerInterface|callable|null $comparer = null): array
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return [$found[0], $found[1]];
    }

    public function maxByEntryOrDefault(?array $defaultEntry, ?callable $selector = null, ComparerInterface|callable|null $comparer = null): ?array
    {
        $found = $this->scanExtremum($selector, $comparer, true);
        return $found === null ? $defaultEntry : [$found[0], $found[1]];
    }

    public function min(ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum(null, $comparer, false);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function minOrDefault(mixed $default, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum(null, $comparer, false);
        return $found === null ? $default : $found[1];
    }

    public function minSelectedValue(callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[2];
    }

    public function minSelectedValueOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        return $found === null ? $default : $found[2];
    }

    public function minBy(callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return $found[1];
    }

    public function minByOrDefault(mixed $default, callable $selector, ComparerInterface|callable|null $comparer = null): mixed
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        return $found === null ? $default : $found[1];
    }

    public function minByEntry(?callable $selector = null, ComparerInterface|callable|null $comparer = null): array
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        if ($found === null) {
            throw new InvalidOperationException('The sequence contains no elements.');
        }
        return [$found[0], $found[1]];
    }

    public function minByEntryOrDefault(?array $defaultEntry, ?callable $selector = null, ComparerInterface|callable|null $comparer = null): ?array
    {
        $found = $this->scanExtremum($selector, $comparer, false);
        return $found === null ? $defaultEntry : [$found[0], $found[1]];
    }

    /**
     * Ekstremum taramasinin TEK motoru.
     *
     * @param (callable(TValue, mixed): mixed)|null $selector
     * @param ComparerInterface|callable|null $comparer
     * @param bool $isMax
     * @return array{0: array-key, 1: mixed, 2: mixed}|null bos akista null
     */
    protected function scanExtremum(?callable $selector, ComparerInterface|callable|null $comparer, bool $isMax): ?array
    {
        $cmp = Comparer::normalize($comparer, Comparer::ordinal());
        $it = $this->toIterator();
        $it->rewind();
        if (!$it->valid()) {
            return null;
        }
        $bestKey = $it->key();
        $bestElement = $it->current();
        $bestValue = $selector !== null ? $selector($bestElement, $bestKey) : $bestElement;
        $it->next();
        while ($it->valid()) {
            $key = $it->key();
            $element = $it->current();
            $current = $selector !== null ? $selector($element, $key) : $element;
            $order = $cmp($current, $bestValue);
            if (($isMax && $order > 0) || (!$isMax && $order < 0)) {
                $bestKey = $key; $bestElement = $element; $bestValue = $current;
            }
            $it->next();
        }
        return [$bestKey, $bestElement, $bestValue];
    }
}
