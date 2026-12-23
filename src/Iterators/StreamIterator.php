<?php

declare(strict_types=1);

namespace Gek\Collections\Iterators;

use Iterator;

/**
 * @implements Iterator<int|false, string>
 */
class StreamIterator implements Iterator
{

    #region fields

    /**
     * @var resource
     */
    protected $stream;

    #endregion fields

   #region ctor

    /**
     * @param resource $stream
     */
    public function __construct($stream)
    {
        $this->stream = $stream;
    }

   #endregion ctor

    #region Iterator

    /**
     * @return string
     */
    #[\Override]
    public function current(): mixed
    {
        return fread($this->stream, 1);
    }

    #[\Override]
    public function next(): void
    {
        return;
    }

    /**
     * @return int|false
     */
    #[\Override]
    public function key(): mixed
    {
        return ftell($this->stream);
    }

    #[\Override]
    public function valid(): bool
    {
        return !feof($this->stream);
    }

    #[\Override]
    public function rewind(): void
    {
        rewind($this->stream);
    }

    #endregion Iterator

}