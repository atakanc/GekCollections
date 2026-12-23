<?php

declare(strict_types=1);

namespace Gek\Collections;

/**
 * toCollection() icin hedef koleksiyon tipi secici.
 *
 * EnumerableInterface::toCollection() bu enum degerine karsilik gelen somut
 * koleksiyon tipini uretir (madde 2.17, F.25). Her uye bir somut tipe karsilik
 * gelir; PHPStan conditional return sayesiyle cagri noktasi somut tipi statik
 * olarak gorur (runtime maliyeti sifirdir).
 *
 * options sozlesmesi (tip x opsiyon matrisi README'de):
 * - "comparer" (ComparerInterface|callable): yalniz Sorted* tipleri (madde 2.11)
 * - "equalityComparer" (EqualityComparerInterface): yalniz hash tipleri
 * Bilinmeyen anahtar veya tipe ait olmayan anahtar -> InvalidArgumentException.
 * capacity options'a GIRMEZ (madde 2.26).
 */
enum CollectionType: string
{
    /** Sirali, indekslenebilir liste. */
    case ArrayList = 'arrayList';

    /** Dugumlu cift yonlu liste. */
    case LinkedList = 'linkedList';

    /** LIFO yigini. */
    case Stack = 'stack';

    /** FIFO kuyrugu. */
    case Queue = 'queue';

    /** Hash tabanli kume (esitlik: EqualityComparerInterface). */
    case HashSet = 'hashSet';

    /** Ekleme sirasini koruyan hash kumesi. */
    case OrderedSet = 'orderedSet';

    /** Sirali kume (sira: ComparerInterface|callable). */
    case SortedSet = 'sortedSet';

    /** Hash tabanli anahtar-deger sozlugu (esitlik: EqualityComparerInterface). */
    case Dictionary = 'dictionary';

    /** Ekleme sirasini koruyan sozluk. */
    case OrderedDictionary = 'orderedDictionary';

    /** Sirali sozluk (sira: ComparerInterface|callable). */
    case SortedDictionary = 'sortedDictionary';

    /**
     * Bu tipin kurucusu yapi-karsilastiricisi (ComparerInterface|callable)
     * aliyor mu? options["comparer"] yalniz bu tiplerde gecerlidir (madde 2.11).
     */
    public function acceptsComparer(): bool
    {
        return $this === self::SortedSet
            || $this === self::SortedDictionary;
    }

    /**
     * Bu tipin kurucusu esitlik-karsilastiricisi (EqualityComparerInterface)
     * aliyor mu? options["equalityComparer"] yalniz bu tiplerde gecerlidir
     * (hash ailesi: HashSet, Dictionary, OrderedSet, OrderedDictionary).
     */
    public function acceptsEqualityComparer(): bool
    {
        return $this === self::HashSet
            || $this === self::Dictionary
            || $this === self::OrderedSet
            || $this === self::OrderedDictionary;
    }
}
