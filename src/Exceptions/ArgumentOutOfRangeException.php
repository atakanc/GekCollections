<?php

declare(strict_types=1);

namespace Gek\Collections\Exceptions;

/**
 * Thrown when an argument is outside its allowed range: negative index,
 * offset beyond the collection bounds, size below 1.
 *
 * Extends GekInvalidArgumentException, so catching that also catches
 * range errors.
 */
class ArgumentOutOfRangeException extends InvalidArgumentException implements GekCollectionsExceptionInterface
{
}
