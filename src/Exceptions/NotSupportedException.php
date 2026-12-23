<?php

declare(strict_types=1);

namespace Gek\Collections\Exceptions;

/**
 * Thrown when the collection does not support a particular operation,
 * typically ArrayAccess setters/unsetters on read-only views (Lookup,
 * Grouping, RangeIterator, RepeatIterator).
 */
class NotSupportedException extends GekCollectionsException
{
}
