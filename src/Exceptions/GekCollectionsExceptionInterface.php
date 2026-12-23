<?php

declare(strict_types=1);

namespace Gek\Collections\Exceptions;

use Throwable;

/**
 * Marker interface for every exception thrown by GekCollections.
 *
 * Catch this type to catch everything the library throws, regardless
 * of branch:
 *
 *     try {
 *         $value = $dictionary['maybe-missing'];
 *     } catch (GekCollectionsExceptionInterface $e) {
 *         // every GekCollections exception
 *     }
 *
 * Family (two branches under one interface):
 *   GekCollectionsException (extends \Exception)
 *     - InvalidOperationException
 *     - NotSupportedException
 *   InvalidArgumentException (extends \InvalidArgumentException)
 *     - ArgumentOutOfRangeException
 */
interface GekCollectionsExceptionInterface extends Throwable
{
    /**
     * Name of the argument that caused the exception, or `null`.
     *
     * Only argument-validation exceptions carry a name (and it is
     * always without the `$` prefix, e.g. `'key'`, `'offset'`);
     * non-argument exceptions return `null`.
     *
     * @return string|null
     */
    public function getArgumentName(): ?string;
}
