<?php

declare(strict_types=1);

namespace Gek\Collections\Utils;

use Gek\Collections\Contracts\EqualityComparerInterface;

/**
 * Koleksiyonlarin `containsItem` sorgusunu tek noktadan karsilayan genisletme.
 *
 * GEREKCE: `CollectionInterface::containsItem(mixed, ?EqualityComparerInterface)`
 * tum koleksiyonlar icin baglayici bir **sorgu** sozlesmesidir (zincirleme
 * degil). Cekirdek koleksiyonlarin cogu bu metodu kendi yazmaz; yalnizca
 * `asEnumerable()` uzerinden karsiler. Buradaki tek metotluk trait, arayuz
 * sozlesmesini tek noktadan doldurur.
 *
 * ZINCIRLEME LINQ (where/select/orderBy/sum/count(callable)...) burada DEGIL;
 * onlar yalnizca `Enumerable` terminal tipinde yasir ve koleksiyonlara
 * `$coll->asEnumerable()->where(...)` ile erisilir.
 *
 * Kullanan sinif `asEnumerable(): EnumerableInterface` saglamalidir
 * (AsEnumerableInterface veya CollectionInterface uzerinden garanti).
 */
trait CollectionTrait
{
    /**
     * Belirtilen EqualityComparer ile koleksiyonda degerin varligini arar.
     *
     * @param mixed $value
     * @param EqualityComparerInterface|null $comparer
     * @return bool
     */
    public function containsItem(mixed $value, ?EqualityComparerInterface $comparer = null): bool
    {
        return $this->asEnumerable()->containsItem($value, $comparer);
    }
}
