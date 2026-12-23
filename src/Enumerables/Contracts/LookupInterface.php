<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Contracts;

use ArrayAccess;
use Countable;

/**
 * `toLookup` sonucu: bir anahtara karsilık bir deger akisi tutan sozluk.
 *
 * @template TKey Anahtar turu.
 * @template TValue Her anahtarin karsiligindaki ogelerin turu.
 *
 * @extends ArrayAccess<TKey, TValue>
 */
interface LookupInterface extends Countable, ArrayAccess
{
    /**
     * Anahtarin lookup'ta var olup olmadigini kontrol eder.
     *
     * @param TKey $key
     * @return bool
     */
    public function contains(mixed $key): bool;

}