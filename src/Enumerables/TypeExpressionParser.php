<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables;

use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Utils\Str;

/**
 * Tip-ifadesi string'ini (orn. "int|float", "?int", "Countable&object")
 * bool donduran bir kontrol closure'ina derleyen paylasimli parser.
 *
 * F.27-G6b: kopyadan goc. SINKRON ofType/cast ayni grameri kullansin diye
 * OfTypeIterator'dan buraya tasindi; tek kaynak burada. eval KULLANILMAZ;
 * recursive-descent parser ile closure agaci kurulur.
 *
 * grammar: union        = intersection ('|' intersection)*
 *          intersection = primary ('&' primary)*
 *          primary      = '(' union ')' | leaf
 * leaf'ler: skaler anahtar kelimeler + class/interface/enum adlari (instanceof).
 * "&" (kesim) "|" (birlesim) uzerinden baskin; "?" nullable sozdusumu.
 */
final class TypeExpressionParser
{
    /**
     * Tip-ifadesini (mixed): bool kontrol closure'ina cevirir.
     *
     * @param string $typeName
     * @return \Closure(mixed): bool
     * @throws InvalidArgumentException ifade bos ya da gecersizse
     */
    public static function compile(string $typeName): \Closure
    {
        $parser = new self();
        return $parser->buildPredicate($typeName);
    }

    /** @var list<string> */
    private array $tokens = [];

    private int $tokenPos = 0;

    /**
     * @throws InvalidArgumentException
     */
    private function buildPredicate(string $typeName): \Closure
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
     * union = intersection ('|' intersection)*
     */
    private function parseUnion(): \Closure
    {
        $left = $this->parseIntersection();
        while ($this->peek() === '|') {
            $this->advance();
            $right = $this->parseIntersection();
            $left = static fn (mixed $i): bool => $left($i) || $right($i);
        }
        return $left;
    }

    /**
     * intersection = primary ('&' primary)*
     */
    private function parseIntersection(): \Closure
    {
        $left = $this->parsePrimary();
        while ($this->peek() === '&') {
            $this->advance();
            $right = $this->parsePrimary();
            $left = static fn (mixed $i): bool => $left($i) && $right($i);
        }
        return $left;
    }

    /**
     * primary = '(' union ')' | leaf
     *
     * @throws InvalidArgumentException
     */
    private function parsePrimary(): \Closure
    {
        $token = $this->advance();
        if ($token === '|') {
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
     * @throws InvalidArgumentException
     */
    private function buildLeaf(string $token): \Closure
    {
        return match (strtolower($token)) {
            'mixed' => static fn (mixed $i): bool => true,
            'string' => static fn (mixed $i): bool => is_string($i),
            'int', 'integer' => static fn (mixed $i): bool => is_int($i),
            'float', 'double' => static fn (mixed $i): bool => is_float($i),
            'bool', 'boolean' => static fn (mixed $i): bool => is_bool($i),
            'object' => static fn (mixed $i): bool => is_object($i),
            'array' => static fn (mixed $i): bool => is_array($i),
            'iterable' => static fn (mixed $i): bool => is_iterable($i),
            'callable' => static fn (mixed $i): bool => is_callable($i),
            'resource' => static fn (mixed $i): bool => is_resource($i),
            'null' => static fn (mixed $i): bool => is_null($i),
            'true' => static fn (mixed $i): bool => $i === true,
            'false' => static fn (mixed $i): bool => $i === false,
            default => $this->buildClassLeaf($token),
        };
    }

    /**
     * @throws InvalidArgumentException
     */
    private function buildClassLeaf(string $token): \Closure
    {
        if (!class_exists($token) && !interface_exists($token) && !enum_exists($token)) {
            throw new InvalidArgumentException(
                sprintf("Unknown type in type expression: '%s'.", $token),
                argumentName: 'typeName'
            );
        }
        return static fn (mixed $i): bool => $i instanceof $token;
    }

    /**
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

    private function peek(): string
    {
        return $this->tokenPos < count($this->tokens) ? $this->tokens[$this->tokenPos] : '';
    }

    /**
     * @throws InvalidArgumentException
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
}
