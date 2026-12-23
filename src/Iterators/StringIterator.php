<?php

declare(strict_types=1);

namespace Gek\Collections\Iterators;

use Countable;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Utils\Str;
use Iterator;

/**
 * Iterates over a string one character (code point) at a time.
 *
 * F.8 rebuild: the string is split ONCE in the constructor via
 * Str::chars() (single C-level mb_str_split call, O(n)). The old
 * implementation called mb_substr($str, $pos, 1) on every current() —
 * O(n^2) total for an n-character string.
 *
 * The input is validated up front: invalid bytes in $encoding produce a
 * clean Gek\...\InvalidArgumentException instead of U+FFFD replacement
 * characters flowing through the enumerable.
 *
 * @implements Iterator<int, string>
 */
class StringIterator implements Iterator, Countable
{
    #region fields

    /**
     * @var list<string>
     */
    protected array $chars;

    protected int $position = 0;

    #endregion fields

    #region ctor

    /**
     * @param string $strData Source string
     * @param string $encoding Encoding of $strData (default UTF-8)
     * @throws InvalidArgumentException When $strData is not valid $encoding
     */
    public function __construct(string $strData, string $encoding = 'UTF-8')
    {
        $this->chars = Str::chars($strData, $encoding);
    }

    #endregion ctor

    #region Iterator

    #[\Override]
    public function current(): string
    {
        return $this->chars[$this->position];
    }

    #[\Override]
    public function next(): void
    {
        $this->position++;
    }

    #[\Override]
    public function key(): int
    {
        return $this->position;
    }

    #[\Override]
    public function valid(): bool
    {
        return $this->position < count($this->chars);
    }

    #[\Override]
    public function rewind(): void
    {
        $this->position = 0;
    }

    #endregion Iterator

    #region Countable

    #[\Override]
    public function count(): int
    {
        return count($this->chars);
    }

    #endregion Countable

}
