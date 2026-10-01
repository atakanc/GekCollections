<?php

namespace Gek\Collections\Iterators;

use Countable;
use Iterator;

/**
 * @implements Iterator<int, string>
 */
class StringIterator implements Iterator, Countable
{
    #region fields

    /**
     * @var string
     */
    protected string $strData;

    /**
     * @var string
     */
    protected string $encoding;

    /**
     * @var int
     */
    protected int $position = 0;


    protected int $lenght = 0;


    #endregion fields

    #region ctor

    /**
     * @param string $strData
     * @param string $encoding
     */
    public function __construct(string $strData, string $encoding = "UTF-8")
    {
        $this->strData = $strData;
        $this->encoding = $encoding;

        $this->lenght = mb_strlen($this->strData,$this->encoding);
    }

    #endregion ctor

    #region Iterator


    public function current(): string
    {
        return mb_substr($this->strData,$this->position,1,$this->encoding);
    }

    public function next(): void
    {
       $this->position++;
    }

    public function key(): int
    {
        return $this->position;
    }

    public function valid(): bool
    {
        return $this->position < $this->lenght;
    }

    public function rewind(): void
    {
        $this->position = 0;
    }

    #endregion Iterator

    #region Countable

    public function count(): int
    {
        return $this->lenght;
    }

    #endregion Countable

}