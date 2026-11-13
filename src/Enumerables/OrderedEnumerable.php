<?php

namespace Gek\Collections\Enumerables;

use Gek\Collections\Contracts\ComparerInterface;
use Gek\Collections\Enumerables\Contracts\OrderedEnumerableInterface;
use Gek\Collections\Enumerables\Iterators\OrderedIterator;
use Gek\Collections\Exceptions\InvalidOperationException;

/**
 * Coklu-kritere (thenBy/thenByDescending) destekli siralanabilir akis.
 *
 * MADDE 4.12 / M6 (fabrika modeli): siralama durumu artik bir
 * OrderedIterator ORNEGinde tasinmaz; bir SIRALAMA SPEC LISTESI
 * (`[keySelector, comparer, descending]` uculleri) tasinir. Zincir, her
 * terminal tuketiminde bu spec listesinden TAZE OrderedIterator zinciri
 * kurar.
 *
 * Neden spec listesi: fabrika modelinde uretim tembel oldugundan
 * "bu bir OrderedIterator mi?" nesne kontrolu artik olanaksiz; thenBy'in
 * zincir denetimi (eski `instanceof OrderedIterator`) spec listesinin
 * bosluguna bakarak ayni kapiyi verir. Eski `thenBy`'in `_iterable`
 * uzerindeki yeniden-atama mutasyonu da aynen korunur (ayni nesne doner).
 *
 * F.27-G3: buildFactory artik YENI OrderedIterator'i (IteratorAggregate +
 * generator, usort tabanli) kurar ve `iteratorize` ile Iterator'a soyerek
 * zincire verir. ESKI OuterIterator/quickSort motoru KALKTI; API ve
 * spec-listesi modeli degismedi (Strangler kopru adimi, DECISIONS 2.29).
 *
 * @template TValue
 *
 * @extends Enumerable<TValue>
 * @implements OrderedEnumerableInterface<TValue>
 */
class OrderedEnumerable extends Enumerable implements OrderedEnumerableInterface
{

    #region fields

    /**
     * Siralama spec listesi: her eleman `[keySelector, comparer, descending]`.
     * Ilk spec `order*` ailesinden, sonrakiler `thenBy*` zincirinden gelir.
     *
     * @var list<array{0: ?callable, 1: ComparerInterface|callable|null, 2: bool}>
     */
    protected array $_sortSpecs = [];

    #endregion fields

    #region ctor

    /**
     * @param iterable<array-key, TValue>|\Closure():\Iterator<array-key, TValue> $source
     *        Kaynak (parent ctor ile ayni).
     * @param list<array{0: ?callable, 1: ComparerInterface|callable|null, 2: bool}> $sortSpecs
     *        Siralama spec listesi; bos ise `thenBy` ATIYOR (eski
     *        `instanceof OrderedIterator` kapisinin karsiligi).
     * @param \Closure():int|null $countFn Sayim fabrikasi (devralinir).
     */
    public function __construct(
        iterable|\Closure $source,
        array $sortSpecs = [],
        ?\Closure $countFn = null
    ) {
        parent::__construct($source, $countFn);
        $this->_sortSpecs = $sortSpecs;
        // Taban fabrika sarmalama ONCESI haliyle saklanir; thenBy her
        // adimda tabandan bastan kurar (cift sarmalama olmaz).
        $this->_baseFactory = $this->_factory;
        if ($sortSpecs !== []) {
            $this->_factory = $this->buildFactory($this->_baseFactory, $sortSpecs);
        }
    }

    #endregion ctor

    #region utils

    /**
     * Spec listesinden taze OrderedIterator zinciri kuran fabrika uretir.
     *
     * Eski `OrderedIterator::createOrderedIterator` semantigi birebir
     * korunur: zincirdeki her halka AYNI kaynagi kullanir ve `parent`
     * baglantisi uzerinden cok-kriterli siralama kurulur.
     *
     * @param \Closure():\Iterator $base
     * @param list<array{0: ?callable, 1: ComparerInterface|callable|null, 2: bool}> $specs
     * @return \Closure():\Iterator
     */
    private function buildFactory(\Closure $base, array $specs): \Closure
    {
        return static function () use ($base, $specs): \Iterator {
            /** @var \Iterator $it */
            $it = $base();
            $ordered = null;
            foreach ($specs as [$keySelector, $comparer, $descending]) {
                $ordered = $ordered === null
                    ? new OrderedIterator($it, $keySelector, $comparer, $descending)
                    : $ordered->createOrderedIterator($keySelector, $comparer, $descending);
            }
            // F.27-G3: YENI OrderedIterator IteratorAggregate'dir (ESKI
            // OuterIterator/Iterator degildi); zincir Iterator istediginden
            // iteratorize ile soyulur. getIterator() govdesi generator oldugu
            // icin her tuketimde taze siralama kurulur (durum tasinmaz).
            return $ordered === null ? $it : self::iteratorize($ordered);
        };
    }

    #endregion utils

    #region OrderedEnumerableInterface

    /**
     * Belirli bir karşılaştırıcıyı kullanarak bir sıradaki öğelerin artan düzende sıralanmasını gerçekleştirir.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|callable|null          $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function thenBy(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        if ($this->_sortSpecs === []) {
            throw new InvalidOperationException('thenBy can only be used after an orderBy operation.');
        }
        $this->_sortSpecs[] = [$selectorFn, $comparer, false];
        $this->_factory = $this->buildFactory($this->baseFactory(), $this->_sortSpecs);
        return $this;
    }

    /**
     * Belirli bir karşılaştırıcıyı kullanarak sıradaki öğelerin sırasını azalan düzende gerçekleştirir.
     *
     * @param (callable(TValue, mixed): mixed) $selectorFn
     * @param ComparerInterface|callable|null          $comparer
     * @return OrderedEnumerableInterface<TValue>
     */
    #[\Override]
    public function thenByDescending(callable $selectorFn, callable|ComparerInterface|null $comparer = null): OrderedEnumerableInterface
    {
        if ($this->_sortSpecs === []) {
            throw new InvalidOperationException('thenByDescending can only be used after an orderBy operation.');
        }
        $this->_sortSpecs[] = [$selectorFn, $comparer, true];
        $this->_factory = $this->buildFactory($this->baseFactory(), $this->_sortSpecs);
        return $this;
    }

    #endregion OrderedEnumerableInterface

    #region internals

    /**
     * Siralama sarmalayicisi SOYULMUS taban fabrikayi dondurur.
     *
     * `thenBy` zinciri her adimda taban fabrikadan bastan kurar; boylece
     * tekrar tekrar sarmalama (OrderedIterator ic ice OrderedIterator)
     * olusmaz — eski `createOrderedIterator` zincirinin karsiligidir.
     *
     * @return \Closure():\Iterator
     */
    private function baseFactory(): \Closure
    {
        return $this->_baseFactory ?? $this->_factory;
    }

    #endregion internals
}
