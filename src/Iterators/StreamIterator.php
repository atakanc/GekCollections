<?php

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
    public function current(): mixed
    {
        return fread($this->stream, 1);
    }

    public function next(): void
    {
        return;
    }

    /**
     * @return int|false
     */
    public function key(): mixed
    {
        return ftell($this->stream);
    }

    public function valid(): bool
    {
        return !feof($this->stream);
    }

    public function rewind(): void
    {
        rewind($this->stream);
    }

    #endregion Iterator

}