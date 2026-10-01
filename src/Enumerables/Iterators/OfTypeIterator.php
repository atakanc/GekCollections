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
 * Not: Filtrelenen tip runtime'da belirlenir (class-string veya callable).
 */
class OfTypeIterator implements OuterIterator
{
    #region fields

    /** @var Iterator<TKey, TValue> */
    protected Iterator $source;

    /** @var callable */
    protected $checkFn;


    #endregion fields

    #region ctor

    /**
     * @param Iterator<TKey, TValue> $source
     * @param string|callable $typeName
     */
    public function __construct(Iterator $source, string|callable $typeName)
    {
        $this->source = $source;
        $this->handleType($typeName);
    }

    #endregion ctor

    #region utils

    /**
     * @return void
     */
    protected function handleType(string|callable $typeName): void
    {
        if (is_callable($typeName)) {
            $this->checkFn = $typeName;
            return;
        }
        $tyoeArr = $this->parseType($typeName);
        $strCode = 'return function($i){' . PHP_EOL . "return ";

        foreach ($tyoeArr as $t) {
            if ($t == '|') {
                $strCode .= " || ";
            } elseif ($t == "&") {
                $strCode .= " && ";
            } elseif ($t == "(") {
                $strCode .= " ( ";
            } elseif ($t == ")") {
                $strCode .= " ) ";
            } else {
                switch ($t) {
                    case "mixed":
                        $strCode .= ' true ';
                        break;
                    case "string":
                        $strCode .= ' is_string($i) ';
                        break;
                    case "int":
                    case "integer":
                        $strCode .= ' is_int($i) ';
                        break;
                    case "float":
                    case "double":
                        $strCode .= ' is_float($i) ';
                        break;
                    case "object":
                        $strCode .= ' is_object($i) ';
                        break;
                    case "array":
                        $strCode .= ' is_array($i) ';
                        break;
                    case "iterable":
                        $strCode .= ' is_iterable($i) ';
                        break;
                    case "callable":
                        $strCode .= ' is_callable($i) ';
                        break;
                    case "resource":
                        $strCode .= ' is_resource($i) ';
                        break;
                    case "bool":
                    case "boolean":
                        $strCode .= ' is_bool($i) ';
                        break;
                    case "null":
                    case "NULL":
                        $strCode .= ' is_null($i) ';
                        break;
                    case "true":
                    case "TRUE":
                        $strCode .= ' ($i === true) ';
                        break;
                    case "false":
                    case "FALSE":
                        $strCode .= ' ($i === false) ';
                        break;
                    default:
                        if(class_exists($t) || interface_exists($t)){

                            $strCode .= ' ( $i instanceof ' . $t . ' ) ';
                        }else{
                            throw new InvalidArgumentException("bilinmeyen tür: ". $t);
                        }
                        break;

                }
            }
        }

        $strCode .= ";" . PHP_EOL . "};";
        $this->checkFn = eval($strCode);

    }

    /**
     * @return list<string>
     */
    protected function parseType(string $typeName): array
    {

        $res = [];
        $charArr = Str::toArray($typeName, "UTF-8");
        $temp = "";
        foreach ($charArr as $c) {
            if (in_array($c, [" ", "\t", "\n", "\r"])) {
                continue;
            }
            if($c === "?"){
                $res[] = "null";
                $res[] = "|";
                continue;
            }
            if (in_array($c, ["|", "&", "(", ")"])) {
                if (!empty($temp)) {
                    $res[] = $temp;
                    $temp = "";
                }
                $res[] = $c;
            } else {
                $temp .= $c;
            }
        }
        if (!empty($temp)) {
            $res[] = $temp;
        }
        return $res;
    }

    #endregion utils

    #region OuterIterator

    /**
     * Return the current element
     * @link https://php.net/manual/en/iterator.current.php
     * @return mixed Can return any type.
     */
    public function current(): mixed
    {
        return $this->source->current();
    }

    /**
     * Move forward to next element
     * @link https://php.net/manual/en/iterator.next.php
     * @return void Any returned value is ignored.
     */
    public function next(): void
    {
        $this->source->next();
    }

    /**
     * Return the key of the current element
     * @link https://php.net/manual/en/iterator.key.php
     * @return mixed|null TKey on success, or null on failure.
     */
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
    public function valid(): bool
    {
        $checkFn = $this->checkFn;
        while ($this->source->valid()){
            if($checkFn($this->source->current())){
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
    public function rewind(): void
    {
        $this->source->rewind();
    }

    /**
     * Returns the inner iterator for the current entry.
     * @link https://php.net/manual/en/outeriterator.getinneriterator.php
     * @return Iterator|null The inner iterator for the current entry.
     */
    public function getInnerIterator(): ?Iterator
    {
        return $this->source;
    }

    #endregion OuterIterator
}