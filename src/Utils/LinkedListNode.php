<?php

namespace Gek\Collections\Utils;

use Gek\Collections\LinkedList;

/**
 * @template TValue
 * @property TValue $value
 * @property LinkedList<TValue>|null $list
 * @property self<TValue>|null  $next
 * @property self<TValue>|null $prev
 */
class LinkedListNode
{

    protected const InternalAccessPerms = [LinkedList::class];

    #region fields

    /** @var TValue */
    protected mixed $value;

    /** @var LinkedList<TValue>|null */
    protected ?LinkedList $list = null;

    /** @var self<TValue>|null */
    protected ?LinkedListNode $next = null;

    /** @var self<TValue>|null */
    protected ?LinkedListNode $prev = null;



    #endregion fields

    #region ctor

    /**
     * @param TValue $value
     */
    public function __construct(mixed $value)
    {
        $this->value = $value;
    }

    #endregion ctor

    #region properties


    /**
     * @return TValue
     */
    public function getValue(): mixed
    {
        return $this->value;
    }

    /**
     * @param TValue $value
     * @return self<TValue>
     */
    public function setValue(mixed $value): LinkedListNode
    {
        $this->value = $value;
        return $this;
    }

    /**
     * @return LinkedList<TValue>|null
     */
    public function getList(): ?LinkedList
    {
        return $this->list;
    }

    /**
     * @return self<TValue>|null
     */
    public function getNext(): ?LinkedListNode
    {
        return $this->next;
    }

    /**
     * @return self<TValue>|null
     */
    public function getPrev(): ?LinkedListNode
    {
        return $this->prev;
    }

    #endregion properties

    #region methods

    public function invalidate():void{
        $this->value = null;
        $this->list = null;
        $this->prev = null;
        $this->next = null;
    }

    #endregion methods

    /**
     * is utilized for reading data from inaccessible members.
     *
     * @param string $name
     * @return mixed
     * @link https://php.net/manual/en/language.oop5.overloading.php#language.oop5.overloading.members
     */
    public function __get(string $name)
    {
        $trace = debug_backtrace();
        if(isset($trace[1]['class']) && in_array($trace[1]['class'], self::InternalAccessPerms)) {
            return $this->$name;
        }
        trigger_error('Cannot access protected property ' . __CLASS__ . '::$' . $name, E_USER_ERROR);

    }

    /**
     * run when writing data to inaccessible members.
     *
     * @param string $name
     * @param mixed $value
     * @return void
     * @link https://php.net/manual/en/language.oop5.overloading.php#language.oop5.overloading.members
     */
    public function __set(string $name, $value): void
    {
        $trace = debug_backtrace();
        if(isset($trace[1]['class']) && in_array($trace[1]['class'], self::InternalAccessPerms)) {
            $this->$name = $value;
            return;
        }
        trigger_error('Cannot access protected property ' . __CLASS__ . '::$' . $name, E_USER_ERROR);

    }

    /**
     * is triggered when invoking inaccessible methods in an object context.
     *
     * @param string $name
     * @param list<mixed> $arguments
     * @return mixed
     * @link https://php.net/manual/en/language.oop5.overloading.php#language.oop5.overloading.methods
     */
    public function __call(string $name, array $arguments)
    {
        $trace = debug_backtrace();
        if(isset($trace[1]['class']) && in_array($trace[1]['class'], self::InternalAccessPerms)) {
            return $this->$name(...$arguments);

        }
        trigger_error('Cannot access protected method ' . __CLASS__ . '::$' . $name, E_USER_ERROR);
    }


}