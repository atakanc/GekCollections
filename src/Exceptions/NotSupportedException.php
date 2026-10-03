<?php

namespace Gek\Collections\Exceptions;

/**
 * Thrown when the collection does not support a particular operation,
 * typically ArrayAccess setters/unsetters on read-only views (Lookup,
 * Grouping, RangeIterator, RepeatIterator, ListIterator).
 */
class NotSupportedException extends GekCollectionsException
{
}
