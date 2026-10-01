<?php

namespace Gek\Collections;

use Collator;
use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Contracts\ComparableInterface;
use Locale;


class Comparer implements ComparerInterface
{

    protected ?Collator $collator = null;

    public function __construct( ?string $culture = null )
    {
        if($culture === null){
            $culture = Locale::getDefault();
        }
        $this->collator = new Collator($culture);
    }


    public function compare(mixed $a, mixed $b): int
    {
        if ($a === $b){
            return 0;
        }
        if ($a === null) {
            return -1;
        }
        if ($b === null){
            return 1;
        }

        if($this->collator !== null){
            if(is_string($a) && is_string($b)){
                return $this->collator->compare($a,$b);
            }
        }

        if($a instanceof ComparableInterface){
            return $a->compareTo($b);
        }

        if($b instanceof ComparableInterface){
            return -$b->compareTo($a);
        }

        // Eski halde `($a < $b) ? -1 : 1` kullaniliyordu; bu da 1 vs 1.0
        // gibi sayisal esitlikleri yakalayamiyordu (=== strict, < false).
        // <=> operatoru int/float/string karisik karsilastirmayi dogru yapar.
        return $a <=> $b;
    }

    public function __invoke(mixed $a, mixed $b): int
    {
        return $this->compare($a,$b);
    }

    /**
     * @return self
     */
    public static function Default():self{
        static $def = null;
        if($def === null){
            $def = new self();
        }
        return $def;
    }
}