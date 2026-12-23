<?php

declare(strict_types=1);

namespace Gek\Collections\Utils;

use Gek\Collections\LinkedList;

/**
 * Cift baglantili dugum listesinin dugumu.
 *
 * Madde 7.1 (F.21-2, 24.10): magic `__get`/`__set`/`__call` +
 * `debug_backtrace()` beyaz-listesi KALDIRILDI; PHP 8.4 asimetrik
 * gorunurluk (`public private(set)`) kullanilir. Okumalar gercek property
 * erisimidir (magic yok, backtrace yok); baglanti yazmalari yalnizca
 * baglanti sahibinin `@internal` kapilarindan gecer.
 *
 * .NET paritesi (`LinkedListNode<T>`): `Value` hem okunabilir hem
 * yazilabilir; `List`/`Next`/`Previous` yalnizca okunabilir.
 *
 * @template TValue
 */
final class LinkedListNode
{
    #region fields

    /**
     * Dugumun degeri (.NET `Value` — get/set).
     *
     * @var TValue
     */
    public mixed $value;

    /**
     * Dugumu tasiyan liste; bagli degilse `null` (.NET `List`, salt-okunur).
     *
     * @var LinkedList<TValue>|null
     */
    public private(set) ?LinkedList $list = null;

    /**
     * Halkadaki sonraki dugum (.NET `Next`, salt-okunur).
     *
     * @var self<TValue>|null
     */
    public private(set) ?LinkedListNode $next = null;

    /**
     * Halkadaki onceki dugum (.NET `Previous`, salt-okunur).
     *
     * @var self<TValue>|null
     */
    public private(set) ?LinkedListNode $prev = null;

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

    #region internal baglanti kapilari

    /**
     * Dugumu baglar veya yeniden baglar. YALNIZ baglanti sahibince
     * (`LinkedList`) kullanilir; disaridan cagirmak halka invariantlarini
     * kirar.
     *
     * @param self<TValue>|null       $prev
     * @param self<TValue>|null       $next
     * @param LinkedList<TValue>|null $list
     *
     * @internal
     */
    public function link(?LinkedListNode $prev, ?LinkedListNode $next, ?LinkedList $list): void
    {
        $this->prev = $prev;
        $this->next = $next;
        $this->list = $list;
    }

    /**
     * Dugumu listeden ayirir: yalniz `list` temizlenir. `value`, `next` ve
     * `prev` KORUNUR:
     * - `next`/`prev`: canli iterasyon (madde 4.10 revizyonu) silinen
     *   dugumun uzerinden yoluna devam edebilsin diye (F.21-2 S5 tamiri:
     *   eski `invalidate()` zinciri kirdigi icin tur sessizce kirpiyordi).
     * - `value`: .NET paritesi (`Remove` sonrasi `Value` durur) ve dugumun
     *   yeniden kullanılabilir kalması için (`addXxxNode`). Baglanti
     *   referansları zaten korundugundan degeri temizlemenin bellek
     *   faydasi da yoktur.
     *
     * @internal
     */
    public function detach(): void
    {
        $this->list = null;
    }

    #endregion internal baglanti kapilari
}
