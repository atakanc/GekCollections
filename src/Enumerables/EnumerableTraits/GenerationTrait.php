<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use EmptyIterator;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Iterators\GeneratorIterator;
use Gek\Collections\Enumerables\Iterators\RangeIterator;
use Gek\Collections\Enumerables\Iterators\RepeatIterator;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;

/**
 * Static generation factories (trait split).
 *
 * @template TValue The type of the elements flowing through the stream
 *                  (declared by the using class).
 */
/*
 * Gelistirici anlatti — GenerationTrait (Türkçe).
 *
 * KOPYA NOTU: govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * STATIK + `new self`: PHP'de trait govdesindeki `self`, trait'i KULLANAN
 * sinifa (Enumerable) baglanir → davranis tasima oncesiyle birebir (etut:
 * g6c3d4_etud.php; OrderedEnumerable bu statikleri override ETMEZ, miras alir).
 * Empty adi G6c-2a'da (K2) camelCase `empty()` olarak normalize edildi.
 */
trait GenerationTrait
{
    /**
     * Produces an empty stream (static factory).
     *
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public static function empty(): EnumerableInterface
    {
        return new self(new EmptyIterator());
    }

    /**
     * Produces a sequence of integers (static factory): $count elements
     * starting from $start, stepping by $step.
     *
     * Keys are POSITIONS (0..count-1), values are start + position*step.
     * Generated lazily; large ranges are not buffered. step=1 default is the
     * exact counterpart of the old behaviour (parity lock); step<0 produces
     * a descending range.
     *
     * OVERFLOW: when start + position*step exceeds PHP_INT_MAX the result
     * overflows to float (PHP int→float coercion + E_WARNING). Practically
     * unreachable.
     *
     * @param int $start The value of the first integer in the sequence.
     * @param int $count The number of sequential integers to generate.
     * @param int $step  The step (default 1). Cannot be 0.
     * @return EnumerableInterface<int> An enumerable containing a sequence of integers
     * @throws ArgumentOutOfRangeException when count is less than 0 or step is 0
     */
    #[\Override]
    public static function range(int $start, int $count, int $step = 1): EnumerableInterface
    {
        // RangeIterator artik CHAIN modeli: IteratorAggregate
        // + findCount; sozlesmeye uygun Enumerable sarmayicisi dondurulur.
        return new self(new RangeIterator($start, $count, $step));
    }

    /**
     * Creates a sequence that contains a repeated element.
     *
     * @param mixed $item The value to repeat.
     * @param int $count The number of times the value is repeated.
     * @return EnumerableInterface<mixed> An enumerable containing the repeated element
     * @throws ArgumentOutOfRangeException when count is less than 0
     */
    #[\Override]
    public static function repeat(mixed $item, int $count): EnumerableInterface
    {
        return new self(new RepeatIterator($item, $count));
    }

    /**
     * Produces an infinite stream (static factory; lazy).
     *
     * $generator is an INDEX-FUNCTION: it takes ($index) and returns the
     * VALUE for that index. When not given, the index itself is the value
     * (0,1,2,...).
     *
     *   Enumerable::infiniteSequence(fn(int $i) => $i ** 2)->take(4)  -> [0,1,4,9]
     *
     * TERMINATION: the stream is infinite; it must be trimmed with
     * early-exit operators such as take/takeWhile/where. Full-consumption
     * operators like count()/toArray() do not terminate — this is a
     * docblock contract, the engine does not enforce it.
     *
     * Counting is deliberately null: not because it is infinite, but because
     * production must not depend on a count. tryGetNonEnumeratedCount
     * returns false.
     *
     * RE-CONSUMABILITY: GeneratorIterator FACTORY pattern — every traversal
     * produces a fresh generator that restarts the counter from zero.
     *
     * LIMIT: $index is a PHP int; indexes exceeding ~9.2e18 overflow to
     * float. Practically unreachable.
     *
     * @param (callable(int): mixed)|null $generator takes ($index), returns the value.
     * @return EnumerableInterface<mixed>
     */
    #[\Override]
    public static function infiniteSequence(?callable $generator = null): EnumerableInterface
    {
        if ($generator === null) {
            // Varsayilan: indeksin kendisi.
            $generator = static function (int $index): int {
                return $index;
            };
        }

        return new self(new GeneratorIterator(
            static function () use ($generator): \Generator {
                $index = 0;
                while (true) {
                    yield $generator($index);
                    $index++;
                }
            }
        ));
    }
}
