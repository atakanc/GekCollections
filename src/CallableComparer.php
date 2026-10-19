<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Exceptions\NotSupportedException;

/**
 * Adapts a plain PHP callable to ComparerInterface.
 *
 * Rationale (DECISIONS 2.11): ComparerInterface has a single method
 * (compare) and maps one-to-one onto a callable, so a callable can stand in
 * for a comparer wherever ORDERING (not equality) is decided. Equality is
 * two-legged (equals + hash) and a callable carries no hash, so callables
 * are NEVER accepted on the equality side — only here, on the ordering side.
 *
 * Wrapping is automatic: a constructor that accepts
 * `ComparerInterface|callable` feeds the value through Comparer::normalize(),
 * which wraps a bare callable into this class. The collection's stored
 * property therefore always stays ComparerInterface; the union type only
 * appears in signatures.
 *
 * NOT SERIALIZABLE. A closure cannot be serialized, and the alternatives
 * (Opis closure serializers, file/line fingerprints) reintroduce the eval /
 * deploy-fragility surface DECISIONS 3.1 and 3.6 explicitly rejected. So
 * __serialize() fails fast at the type level rather than deferring the
 * problem to documentation: if you need a serializable ordering comparer,
 * write a NAMED ComparerInterface class.
 *
 * @api
 */
final class CallableComparer implements ComparerInterface
{
    /**
     * The wrapped comparison. Typed via docblock because PHP forbids
     * `callable` as a property type (it is valid only for parameters and
     * return types). The constructor's `callable` parameter type guarantees
     * the runtime value is callable.
     *
     * @var callable(mixed, mixed): int
     */
    private $comparer;

    /**
     * @param callable(mixed, mixed): int $comparer
     */
    public function __construct(callable $comparer)
    {
        $this->comparer = $comparer;
    }

    /**
     * Compares $a and $b by delegating to the wrapped callable.
     *
     * @param mixed $a
     * @param mixed $b
     * @return int Negative when $a < $b, zero when equal, positive when greater
     */
    #[\Override]
    public function compare(mixed $a, mixed $b): int
    {
        return ($this->comparer)($a, $b);
    }

    /**
     * Fluent shortcut for compare().
     *
     * @param mixed $a
     * @param mixed $b
     * @return int
     */
    #[\Override]
    public function __invoke(mixed $a, mixed $b): int
    {
        return $this->compare($a, $b);
    }

    /**
     * Always throws: a comparer built from a callable cannot be serialized.
     *
     * @return never
     * @throws NotSupportedException
     */
    public function __serialize(): array
    {
        throw new NotSupportedException(
            'A comparer built from a callable cannot be serialized; '
            . 'for serializable usage write a named ComparerInterface class instead.'
        );
    }
}
