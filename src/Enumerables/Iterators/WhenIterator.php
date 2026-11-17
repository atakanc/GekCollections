<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Closure;
use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Traversable;

/**
 * Kosullu dallanma motoru: kosul saglanirsa $then, degilse $else akisi.
 *
 * F.27-G6c-2c yeni yuzeyi (DECISIONS 2.28 K7). when() karsiligidir.
 *
 * TEMBEL: kosul ILK tuketimde degerlendirilir, `when()` cagrisinda degil.
 * Ayni sekilde $then/$else yalnizca secilen dala cagrilir — other dal HIC
 * calismaz. Bu, dallarin yan etki tasiyabilecegi durumlarda onemlidir.
 *
 * KOSUL VE DALLAR AKISIN KENDISINI ALIR: condition ($akiz) -> bool,
 * then/else ($akiz) -> akis. Boylece kosul akis uzerinde terminal sorgu
 * yapabilir (`fn($e) => $e->any(...)`) ve dallar zincire devam edebilir.
 *
 * DAL DONUSU (ana repo tip gercegi — kopyadan BILINCLI SAPMA): kopya dal
 * donusunu `iterable` etiketliyordu; ana repoda `EnumerableInterface` yalnizca
 * `Countable`'dan turer, IteratorAggregate'den DEGIL (arayuze IteratorAggregate
 * eklemesi denenip reddedildi — hata defteri 3/4). Somut uygulayicilar
 * (Enumerable/OrderedEnumerable) IteratorAggregate uygular; motor dal sonucunu
 * `Traversable|array` olarak dogrular, degilse fail-fast atar (sessiz bozukluk
 * yerine yonlendirici hata).
 *
 * findCount/reversed override YOKTUR (varsayilan null): hangi dalin
 * secilecegi, secilen dalin sayimi ve yon durumu yalnizca kosul
 * degerlendirilince bilinir; onceden tahmin etmek yanlis kisa yol uretir.
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class WhenIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var EnumerableInterface<TValue> Kosula ve dallara verilen akis. */
    private readonly EnumerableInterface $source;

    /** @var Closure(EnumerableInterface<TValue>): bool */
    private readonly Closure $condition;

    /** @var Closure(EnumerableInterface<TValue>): (EnumerableInterface<TValue>|iterable<TKey, TValue>) */
    private readonly Closure $then;

    /** @var Closure(EnumerableInterface<TValue>): (EnumerableInterface<TValue>|iterable<TKey, TValue>)|null */
    private readonly ?Closure $else;

    #endregion fields

    #region ctor

    /**
     * EnumerableInterface TEK template tasir (@template TValue); anahtar tipi
     * akisin tipinde tasinmaz, yalnizca iterable/Traversable etiketlerinde
     * ikinci parametre olarak yazilir.
     *
     * @param EnumerableInterface<TValue>                              $source    Kosula ve dallara verilen akis.
     * @param Closure(EnumerableInterface<TValue>): bool               $condition
     * @param Closure(EnumerableInterface<TValue>): (EnumerableInterface<TValue>|iterable<TKey, TValue>) $then
     * @param Closure(EnumerableInterface<TValue>): (EnumerableInterface<TValue>|iterable<TKey, TValue>)|null $else
     */
    public function __construct(
        EnumerableInterface $source,
        Closure $condition,
        Closure $then,
        ?Closure $else = null
    ) {
        $this->source    = $source;
        $this->condition = $condition;
        $this->then      = $then;
        $this->else      = $else;
        // Child BAGLANMAZ (kopyadan bilincli sapma): EnumerableInterface ana
        // repoda statik olarak iterable degil (yukaridaki DAL DONUSU notu) ve
        // bu motor zincir sorgularina child uzerinden katki saglamiyor —
        // findCount/reversed varsayilan null, dallar tembel (secim tuketimde).
    }

    #endregion ctor

    #region iteration

    /**
     * @return Traversable<TKey, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return $this->produce();
    }

    /**
     * Uretici govde ayri metodda: `return` ile `yield` ayni govdede karismaz
     * (FlattenIterator kalibi; buradaki `return` degersizdir).
     *
     * @return Traversable<TKey, TValue>
     *
     * @throws InvalidArgumentException dal akis-donu olmayan deger uretir
     */
    private function produce(): Traversable
    {
        if (($this->condition)($this->source)) {
            yield from $this->branch(($this->then)($this->source), 'then');

            return;
        }

        if ($this->else !== null) {
            yield from $this->branch(($this->else)($this->source), 'else');
        }
    }

    /**
     * Dal sonucunu gezilebilirlige daraltir (tip dogrulama, fail-fast).
     *
     * Kabul: dizi veya Traversable — somut Enumerable/OrderedEnumerable
     * IteratorAggregate uyguladigi icin normal yol Traversable'dir. Dal
     * bunlardan degilse (EnumerableInterface'in IteratorAggregate
     * uygulamayan kendi uygulayicisi, skaler vb.) akis gezilemez: sessiz
     * bosluk yerine yonlendirici hata.
     *
     * @param (EnumerableInterface<TValue>|iterable<TKey, TValue>) $branch
     *
     * @return Traversable<TKey, TValue>|array<array-key, TValue>
     *
     * @throws InvalidArgumentException
     */
    private function branch(mixed $branch, string $which): Traversable|array
    {
        if (is_array($branch) || $branch instanceof Traversable) {
            return $branch;
        }

        throw new InvalidArgumentException(
            "when(): '{$which}' dalinin dondurdugu akis gezilebilir degil "
            . '(IteratorAggregate veya dizi olmali; somut Enumerable bunu karsilar). '
            . 'Dal bir akis zinciri dondursun, ornegin $e->where(...).'
        );
    }

    #endregion iteration
}
