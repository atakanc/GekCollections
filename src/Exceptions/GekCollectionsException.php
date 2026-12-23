<?php

declare(strict_types=1);

namespace Gek\Collections\Exceptions;

use Exception;

/**
 * Base exception of GekCollections.
 *
 * Used for general library errors that are neither argument nor state
 * problems (e.g. key not found on `Dictionary` offset access, internal
 * invariants).
 */
class GekCollectionsException extends Exception implements GekCollectionsExceptionInterface
{
    /**
     * @return string|null
     */
    #[\Override]
    public function getArgumentName(): ?string
    {
        return null;
    }
}
