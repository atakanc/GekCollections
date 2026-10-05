<?php

namespace Gek\Collections\Utils;

use Gek\Collections\EqualityComparer;
use Gek\Collections\Contracts\EquatableInterface;

/**
 * Anahtar-deger ikilisi (LINQ `includeKey` sonuclari, dictionary ogeleri).
 *
 * @template TKey
 * @template TValue
 */
class KeyValuePair implements EquatableInterface
{

    #region field

    /**
     * @var TKey
     */
    protected mixed $key;

    /**
     * @var TValue
     */
    protected mixed $value;

    #endregion field

    #region ctor

    /**
     * @param TKey   $key
     * @param TValue $value
     */
    public function __construct(mixed $key, mixed $value)
    {
        $this->key = $key;
        $this->value = $value;
    }

    #endregion ctor

    #region properties

    /**
     * @return TKey
     */
    public function getKey(): mixed
    {
        return $this->key;
    }

    /**
     * @param TKey $key
     */
    public function setKey(mixed $key): void
    {
        $this->key = $key;
    }

    /**
     * @return TValue
     */
    public function getValue(): mixed
    {
        return $this->value;
    }

    /**
     * @param TValue $value
     */
    public function setValue(mixed $value): void
    {
        $this->value = $value;
    }

    #endregion properties

    #region EquatableInterface

    /**
     * @param mixed $other
     * @return bool
     */
    #[\Override]
    public function equals(mixed $other): bool
    {
        if($other instanceof KeyValuePair){
            $tKey = $this->getKey();
            if($tKey instanceof EquatableInterface){
                $keyEquals = $tKey->equals($other->getKey());
            }else{
                $keyEquals = $tKey == $other->getKey();
            }
            if($keyEquals){
                $tVal = $this->getValue();
                if($tVal instanceof EquatableInterface){
                    return $tVal->equals($other->getValue());
                }else{
                    return $tVal == $other->getValue();
                }
            }
        }
        return false;
    }

    /**
     * @return int
     */
    #[\Override]
    public function getHashCode(): int
    {
        $k = EqualityComparer::Default()->getHashCodeObject($this->key);
        $v = EqualityComparer::Default()->getHashCodeObject($this->value);
        return $k ^ $v;

    }

    #endregion EquatableInterface

}