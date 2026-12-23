<?php

declare(strict_types=1);

namespace Gek\Collections;

use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\NotSupportedException;

/**
 * Karsilastirici (ComparerInterface) -> esitlik karsilastirici
 * (EqualityComparerInterface) ADAPTERI — madde 2.4'un ilk uygulayicisi
 * (F.21-8a, SortedSet).
 *
 * SortedSet/SortedDictionary siralama temelli koleksiyonlardir: esitlik
 * olcutleri `compare() === 0` (tek kademeli). Bu adapter, koleksiyonun
 * kendi comparer'ini EqualityComparerInterface bekleyen arayuzlere
 * (Enumerable per-call esitlik parametreleri, hash-olmayan tuketimler)
 * tasir.
 *
 * NEDEN HASH ÜRETIMIYOR (madde 2.4 KESIN): compare() transitiftir ama
 * normalize edici olmak zorunda degildir; tutarli hash uretilemez. Tembel
 * hash konsa esit nesneler farkli bucket'a duser ve hash tabanli tuketici
 * (toCollection(CollectionType::HashSet)) SESSIZ veri kaybeder. Bu yuzden
 * getHashCodeObject()
 * NotSupportedException atar: adapter YALNIZ karsilastirma tabanli
 * operatörlerde gecerlidir, hash tabanlilarinda degil.
 *
 * KULLANIM KURALI (madde 2.12 getter semantigiyle uyum): adapter property'de
 * TUTULMAZ, istek üzerine üretilir (`new ComparisonEqualityComparer($c)`) —
 * state koleksiyonda kalir, Enumerable'a bir sey tasinmaz.
 *
 * SERILESTIRME: sarmalanan comparer nesne olarak tasinir (madde 3.9 —
 * CallableComparer kendi fail-fast'ini tasir; Comparer F.21-8a'dan beri
 * serilestirilebilir).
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
     * Karsilastirma esitligi: `compare($x, $y) === 0` (madde 2.4).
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
     * KESINLİKLE DESTEKLENMEZ (madde 2.4): compare() transitiftir ama
     * normalize edici degildir; tutarli hash üretilmez. Hash tabanli
     * operatörlerde bu adapter KULLANILAMAZ.
     *
     * @param mixed $obj
     * @return int
     * @throws NotSupportedException her zaman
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
     * Adapter esitligi: ayni sinif + sarmalanan comparer `===` (madde 2.16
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
     * Kimlik hash'i: sarmalanan comparer'in kimliginden (spl_object_id —
     * `equals`'in `===` olcüsüyle tutarli; madde 2.16 kalibi).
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
