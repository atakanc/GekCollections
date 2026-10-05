<?php

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Utils\Str;
use Iterator;
use OuterIterator;

/**
 * @template TKey
 * @template TValue
 * @implements OuterIterator<TKey, mixed>
 *
 * Filtre turu runtime'da belirlenir: class-string/nullable type-expression
 * string (orn. "int|float", "?int", "IA&object") veya bool donduren callable.
 *
 * Type expression string'i recursive-descent parser ile closure agacina
 * derlenir (eval KULLANILMAZ):
 *   grammar: union  = intersection ('|' intersection)*
 *            intersection = primary ('&' primary)*
 *            primary  = '(' union ')' | leaf
 *   leaf'ler: skaler anahtar kelimeler (mixed, string, int/integer,
 *   float/double, bool/boolean, object, array, iterable, callable,
 *   resource, null, true, false) + class/interface/enum adlari (instanceof).
 *   Oncelik: '&' (kesim) '|' (birlesim) uzerinden BASKINDIR (PHP operator
 *   onceligiyle ayni). '?' sirasi nullable sozdusimi: "?int" = "null|int".
 *
 * Gecersiz ifadelere fatal degil, konum/tanik bilgi tasiyan
 * InvalidArgumentException atanir (orn. "int||float", "int|", "BilinmeyenTip").
 */
class OfTypeIterator implements OuterIterator
{
    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $source;

    /** @var callable(mixed): bool */
    protected $checkFn;

    /** @var list<string> */
    private array $tokens = [];

    private int $tokenPos = 0;

    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $source
     * @param string|callable $typeName
     * @throws InvalidArgumentException string ifade bos ya da gecersizse
     */
    public function __construct(Iterator $source, string|callable $typeName)
    {
        $this->source = $source;
        if (is_callable($typeName)) {
            /** @var callable(mixed): bool $typeName */
            $this->checkFn = $typeName;
            return;
        }
        $this->checkFn = $this->buildPredicate($typeName);
    }

    #endregion ctor

    #region type-expression parser

    /**
     * Type-expression string'ini token'lara ayirip closure agacina derler.
     *
     * Tek yaprakli ifadelerde (orn. "int") yaprak closure'u dogrudan
     * dondurulur; operator agaclari yalnizca bilesek ifadelerde olusturulur.
     *
     * @param string $typeName
     * @return callable(mixed): bool
     * @throws InvalidArgumentException ifade bos ya da gecersizse
     */
    private function buildPredicate(string $typeName): callable
    {
        $this->tokens = $this->parseType($typeName);
        $this->tokenPos = 0;
        if ($this->tokens === []) {
            throw new InvalidArgumentException(
                'Invalid type expression: empty string.',
                argumentName: 'typeName'
            );
        }
        $fn = $this->parseUnion();
        if ($this->tokenPos !== count($this->tokens)) {
            throw new InvalidArgumentException(
                sprintf('Invalid type expression: unexpected token "%s".', $this->tokens[$this->tokenPos]),
                argumentName: 'typeName'
            );
        }
        return $fn;
    }

    /**
     * union = intersection ('|' intersection)*  — en dis (en dusuk) oncelik.
     *
     * @return callable(mixed): bool
     */
    private function parseUnion(): callable
    {
        $left = $this->parseIntersection();
        while ($this->peek() === '|') {
            $this->advance();
            $right = $this->parseIntersection();
            $left = fn(mixed $i): bool => $left($i) || $right($i);
        }
        return $left;
    }

    /**
     * intersection = primary ('&' primary)*  — '|' uzerinden baskin oncelik.
     *
     * @return callable(mixed): bool
     */
    private function parseIntersection(): callable
    {
        $left = $this->parsePrimary();
        while ($this->peek() === '&') {
            $this->advance();
            $right = $this->parsePrimary();
            $left = fn(mixed $i): bool => $left($i) && $right($i);
        }
        return $left;
    }

    /**
     * primary = '(' union ')' | leaf
     *
     * @return callable(mixed): bool
     */
    private function parsePrimary(): callable
    {
        $token = $this->advance();
        if ($token === '|') {
            // "int||float" / "|int" seklinde operator ardinaligi.
            throw new InvalidArgumentException(
                'Invalid type expression: missing type between operators.',
                argumentName: 'typeName'
            );
        }
        if ($token === '(') {
            $fn = $this->parseUnion();
            if ($this->peek() !== ')') {
                throw new InvalidArgumentException(
                    'Invalid type expression: expected ")" after inner expression.',
                    argumentName: 'typeName'
                );
            }
            $this->advance();
            return $fn;
        }
        return $this->buildLeaf($token);
    }

    /**
     * Skaler anahtar kelime ya da class/interface/enum adi yapisini dondurur.
     *
     * @param string $token orijinal buyukluk/kucukluk korunmus token
     * @return callable(mixed): bool
     * @throws InvalidArgumentException token bilinen bir tur degilse
     */
    private function buildLeaf(string $token): callable
    {
        return match (strtolower($token)) {
            'mixed' => fn(mixed $i): bool => true,
            'string' => fn(mixed $i): bool => is_string($i),
            'int', 'integer' => fn(mixed $i): bool => is_int($i),
            'float', 'double' => fn(mixed $i): bool => is_float($i),
            'bool', 'boolean' => fn(mixed $i): bool => is_bool($i),
            'object' => fn(mixed $i): bool => is_object($i),
            'array' => fn(mixed $i): bool => is_array($i),
            'iterable' => fn(mixed $i): bool => is_iterable($i),
            'callable' => fn(mixed $i): bool => is_callable($i),
            'resource' => fn(mixed $i): bool => is_resource($i),
            'null' => fn(mixed $i): bool => is_null($i),
            'true' => fn(mixed $i): bool => $i === true,
            'false' => fn(mixed $i): bool => $i === false,
            default => $this->buildClassLeaf($token),
        };
    }

    /**
     * Class/interface/enum adindan instanceof closure'u uretir.
     *
     * @param string $token orijinal buyukluk/kucukluk korunmus tur adi
     * @return callable(mixed): bool
     * @throws InvalidArgumentException ad tanimli bir tur degilse
     */
    private function buildClassLeaf(string $token): callable
    {
        if (!class_exists($token) && !interface_exists($token) && !enum_exists($token)) {
            throw new InvalidArgumentException(
                sprintf("Unknown type in type expression: '%s'.", $token),
                argumentName: 'typeName'
            );
        }
        return fn(mixed $i): bool => $i instanceof $token;
    }

    /**
     * Tokenizasyon (onceki surumun parseType'i ile birebir ayni gramer):
     * buyukluk/kucuklugu korur; "?" => "null","|"; operator/parantez token'lari
     * tek basina; diger karakterler tur-adinda toplanir.
     *
     * @param string $typeName
     * @return list<string>
     */
    private function parseType(string $typeName): array
    {
        $res = [];
        $charArr = Str::chars($typeName, 'UTF-8');
        $temp = '';
        foreach ($charArr as $c) {
            if (in_array($c, [' ', "\t", "\n", "\r"])) {
                continue;
            }
            if ($c === '?') {
                $res[] = 'null';
                $res[] = '|';
                continue;
            }
            if (in_array($c, ['|', '&', '(', ')'])) {
                if ($temp !== '') {
                    $res[] = $temp;
                    $temp = '';
                }
                $res[] = $c;
            } else {
                $temp .= $c;
            }
        }
        if ($temp !== '') {
            $res[] = $temp;
        }
        return $res;
    }

    /**
     * @return string
     */
    private function peek(): string
    {
        return $this->tokenPos < count($this->tokens) ? $this->tokens[$this->tokenPos] : '';
    }

    /**
     * @throws InvalidArgumentException token sonda bittiyse
     */
    private function advance(): string
    {
        if ($this->tokenPos >= count($this->tokens)) {
            throw new InvalidArgumentException(
                'Invalid type expression: unexpected end of input.',
                argumentName: 'typeName'
            );
        }
        return $this->tokens[$this->tokenPos++];
    }

    #endregion type-expression parser

    #region OuterIterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return mixed Can return any type.
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->source->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function next(): void
    {
        $this->source->next();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed|null TKey on success, or null on failure.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->source->key();
    }

    /**
     * Checks if current position is valid
     * @link https://php.net/manual/en/iterator.valid.php
     * @return bool The return value will be casted to boolean and then evaluated.
     * Returns true on success or false on failure.
     */
    #[\Override]
    public function valid(): bool
    {
        $checkFn = $this->checkFn;
        while ($this->source->valid()) {
            if ($checkFn($this->source->current())) {
                return true;
            }
            $this->source->next();
        }
        return false;
    }

    /**
     * Rewind the Iterator to the first element
     * @link https://php.net/manual/en/iterator.rewind.php
     * @return void Any returned value is ignored.
     */
    #[\Override]
    public function rewind(): void
    {
        $this->source->rewind();
    }

    /**
     * Returns the inner iterator for the current entry.
     * @link https://php.net/manual/en/outeriterator.getinneriterator.php
     * @return Iterator|null The inner iterator for the current entry.
     */
    #[\Override]
    public function getInnerIterator(): ?Iterator
    {
        return $this->source;
    }

    #endregion OuterIterator
}
