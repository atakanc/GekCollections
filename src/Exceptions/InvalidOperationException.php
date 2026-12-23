<?php

declare(strict_types=1);

namespace Gek\Collections\Exceptions;

/**
 * Thrown when an operation is not valid in the current state:
 * pop/peek on an empty Stack/LinkedList, `thenBy` before `orderBy`,
 * duplicate key on insertion, etc.
 */
class InvalidOperationException extends GekCollectionsException
{
}
