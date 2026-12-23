<?php

declare(strict_types=1);

namespace Gek\Collections\Exceptions;

use Throwable;

/**
 * Thrown when an argument is invalid: null key, duplicate key,
 * unknown type name, non-KVP item on `add()`, etc.
 *
 * Extends PHP's native `\InvalidArgumentException`, so user code that
 * already catches the native type keeps working.
 */
class InvalidArgumentException extends \InvalidArgumentException implements GekCollectionsExceptionInterface
{
    protected ?string $argumentName;

    /**
     * @param string $message
     * @param int $code
     * @param Throwable|null $previous
     * @param string|null $argumentName Name of the offending argument,
     *                                  without `$` (e.g. `'key'`).
     */
    public function __construct(string $message = "", int $code = 0, ?Throwable $previous = null, ?string $argumentName = null)
    {
        parent::__construct($message, $code, $previous);
        $this->argumentName = $argumentName;
    }

    /**
     * @return string|null
     */
    #[\Override]
    public function getArgumentName(): ?string
    {
        return $this->argumentName;
    }
}
