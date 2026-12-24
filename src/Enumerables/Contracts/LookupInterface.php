<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Contracts;

use ArrayAccess;
use Countable;

/**
 * The result of `toLookup`: a dictionary holding one value stream per key.
 *
 * @template TKey The type of the keys.
 * @template TValue The type of the elements in each key's stream.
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