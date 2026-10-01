<?php

namespace Gek\Collections\Exceptions;

use Throwable;

class InvalidArgumentException extends \InvalidArgumentException implements GekCollectionsExceptionInterface
{
    protected ?string $argumentName;

    public function __construct(string $message = "", int $code = 0, ?Throwable $previous = null, ?string $argumentName = null)
    {
        parent::__construct($message, $code, $previous);
        $this->argumentName = $argumentName;
    }

    public function getArgumentName(): ?string
    {
        return $this->argumentName;
    }
}
