<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\NotSupportedException;

/**
 * Karsilastirici (ComparerInterface) -> esitlik karsilastirici
 * (EqualityComparerInterface) ADAPTERI — getEqualityComparer adaptoru'un ilk uygulayicisi
 * (SortedSet).
 *
 * SortedSet/SortedDictionary are order-based collections: their equality
 * measure is `compare() === 0` (single tier). This adapter carries the
 * collection's own comparer to interfaces that expect an
 * EqualityComparerInterface (Enumerable per-call equality parameters,
 * non-hash consumers).
 *
 * WHY IT CANNOT PRODUCE HASHES AT ALL: compare() is transitive but not
 * necessarily normalizing; no consistent hash can be derived. A lazy hash
 * would drop equal objects into different buckets and a hash-based consumer
 * (toCollection(CollectionType::HashSet)) would SILENTLY lose data. That is
 * why getHashCodeObject() throws NotSupportedException: the adapter is valid
 * ONLY in comparison-based operators, not in hash-based ones.
 *
 * USAGE RULE (consistent with getter semantics): the adapter is NOT stored
 * on the property; it is produced on demand
 * (`new ComparisonEqualityComparer($c)`) — state stays on the collection,
 * nothing moves to the Enumerable.
 *
 * SERIALIZATION: the wrapped comparer travels as an object —
 * CallableComparer carries its own fail-fast; Comparer is serializable.
 *
 * @api
 */
final class ComparisonEqualityComparer extends EqualityComparer
{

    #region fields

    /**
     * Sarilan siralama karsilastiricisi (immutable servis nesnesi).
     *
     * @var ComparerInterface
     */
    private ComparerInterface $comparer;

    #endregion fields

    #region ctor

    /**
     * @param ComparerInterface $comparer Sarilan karsilastirici.
     */
    public function __construct(ComparerInterface $comparer)
    {
        $this->comparer = $comparer;
    }

    #endregion ctor

    #region access

    /**
     * Sarilan siralama karsilastiricisi.
     *
     * @return ComparerInterface
     */
    public function getComparer(): ComparerInterface
    {
        return $this->comparer;
    }

    #endregion access

    #region EqualityComparerInterface

    /**
     * Karsilastirma esitligi: `compare($x, $y) === 0`.
     *
     * @param mixed $x
     * @param mixed $y
     * @return bool
     */
    #[\Override]
    public function equalsObjects(mixed $x, mixed $y): bool
    {
        return $this->comparer->compare($x, $y) === 0;
    }

    /**
     * @param mixed $x
     * @param mixed $y
     * @return bool
     */
    #[\Override]
    public function __invoke(mixed $x, mixed $y): bool
    {
        return $this->equalsObjects($x, $y);
    }

    /**
     * NOT SUPPORTED BY DESIGN: compare() is transitive but not normalizing;
     * no consistent hash can be derived. This adapter CANNOT be used in
     * hash-based operators.
     *
     * @param mixed $obj
     * @return int
     * @throws NotSupportedException always
     */
    #[\Override]
    public function getHashCodeObject(mixed $obj): int
    {
        throw new NotSupportedException(
            'ComparisonEqualityComparer cannot produce hash codes: compare() is transitive '
            . 'but not normalizing, so a consistent hash cannot be derived. '
            . 'Use this adapter only in comparison-based operations, never in hash-based ones.'
        );
    }

    #endregion EqualityComparerInterface

    #region identity

    /**
     * Adapter esitligi: ayni sinif + sarmalanan comparer `===`
     * REVIZYON: CMP tarafi kimlik karsilastirmasi). Taban sinifin
     * sinif-esitligi hereketi YETERSIZDIR: farkli comparer'lari saran iki
     * adapter farkli esitlik semantigi tasir.
     *
     * @param mixed $other
     * @return bool
     */
    #[\Override]
    public function equals(mixed $other): bool
    {
        return $other instanceof self && $other->comparer === $this->comparer;
    }

    /**
     * Identity hash: derived from the wrapped comparer's identity
     * (spl_object_id — consistent with `equals`' `===` measure).
     *
     * @return int
     */
    #[\Override]
    public function getHashCode(): int
    {
        return spl_object_id($this->comparer) & 0x7FFFFFFF;
    }

    #endregion identity

    #region Serialization

    /**
     * @return array{c: ComparerInterface}
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __serialize(): array
    {
        return ['c' => $this->comparer];
    }

    /**
     * @param array<string, mixed> $data
     * @return void
     */
    public function __unserialize(array $data): void
    {
        if (!isset($data['c']) || !$data['c'] instanceof ComparerInterface) {
            throw new InvalidArgumentException(
                'Invalid serialized ComparisonEqualityComparer payload: "c" must be a ComparerInterface.'
            );
        }
        $this->comparer = $data['c'];
    }

    #endregion Serialization
}
