<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\EnumerableTraits;

use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Iterators\PeekIterator;

/**
 * Yan-etki (side-effect) operatorleri (trait bolunmesi).
 *
 * KOPYA NOTU: govdeler ana repodaki MEVCUT govdelerin birebir
 * tasimasidir; kopya yalniz trait siniri referansi.
 *
 * peek TEMBEL ve non-terminaldir (zincir dugumu); each TERMINALDIR.
 *
 * @template TValue Akista dolasan ogelerin turu (kullanan sinif bildirir).
 */
trait SideEffectTrait
{
    /**
     * Her oge icin yan etki calistirir; akisa dokunmaz (non-terminal).
     *
     * Yan etki TEMBEL'dir: akis tuketilene kadar
     * action hic calismaz; peek() cagrisi tek basina HICBIR sey yapmaz
     * (LINQ deferred execution). Anahtarlar ve sayim kisa yolu korunur.
     * each ile karistirmayin: each terminaldir, cagri aninda tuketir.
     * Callable 2-parametre sozlesmesi: ($value, $key) (m1).
     *
     * @param (callable(TValue, mixed): void) $action
     * @return EnumerableInterface<TValue>
     */
    #[\Override]
    public function peek(callable $action): EnumerableInterface
    {
        return $this->newEnumerable(new PeekIterator($this->iterable, $action(...)));
    }

    /**
     * Akisi tuketir, her oge icin yan etki cagrir (terminal).
     *
     * peek ile karistirmayin: peek tembel ve
     * non-terminaldir (akis tuketilene kadar action calismaz, zincir
     * devam eder); each cagri aninda akisin TAMAMINI tuketir ve HICBIR
     * sey dondurmez. Callable 2-parametre sozlesmesi: ($value, $key)
     * (m1).
     *
     * @param (callable(TValue, mixed): void) $action
     * @return void
     */
    #[\Override]
    public function each(callable $action): void
    {
        foreach ($this as $k => $v) {
            $action($v, $k);
        }
    }
}
