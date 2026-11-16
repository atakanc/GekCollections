<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Bir generator FACTORY'sini akis kaynagi olarak sarar.
 *
 * FACTORY DESENININ SEBEBI: PHP generator'i TEK KULLANIMLIKTIR. Nesne olarak
 * saklansaydi ikinci gezinti "Cannot traverse an already closed generator"
 * firlatirdi. Buraya saklanan bir generator DEGIL, her gezintide YENI
 * generator ureten bir callable'dir; getIterator() her cagrida onu cagirdigi
 * icin akis yeniden-tuketilebilir olur.
 *
 * findCount NULL: uzunluk ancak tuketimde bilinir; ctor'a verilmis sabit
 * sayi veya CANLI sayim closure'i varsa (uretimin/kaynagin sayiyi bilmesi)
 * o devredilir (F.27-G6c-3b-5: koleksiyon turetilmis gorunumleri sayimini
 * closure ile tasir — mutable koleksiyonda sabit int YANLISTIR, closure her
 * sorguda guncel sayiyi verir).
 *
 * reversed() override EDILMEZ (varsayilan null): kaynak tek kullanimlik bir
 * uretektir, ters akis icin tamponlama gerekir ve tamponlama bu motorun
 * amacina (sonsuz/tembel akis) aykiridir. Tuketici ReverseIterator ile
 * tamponlayarak dogru ama yavas yola duser.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class GeneratorIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** @var callable(): Traversable<array-key, mixed> */
    protected $generator;

    /** Ucuz sayim kisayolu: uretim sayiyi onceden biliyorsa sabit int,
     *  kaynak CANLI sayilabiliyorsa (mutable koleksiyon) closure. */
    protected \Closure|int|null $count;

    #endregion fields

    #region ctor

    /**
     * @param callable(): Traversable<array-key, mixed> $generator Her gezinti icin taze
     *        Traversable ureten factory.
     * @param (\Closure():int)|int|null                 $count     Biliniyorsa uzunluk:
     *        sabit int (uretim sabit biliyorsa) veya CANLI sayim closure'i
     *        (kaynak mutable ise; her findCount() cagrisinda yeniden okunur).
     */
    public function __construct(callable $generator, \Closure|int|null $count = null)
    {
        $this->generator = $generator;
        $this->count = $count;
    }

    #endregion ctor

    #region IteratorAggregate

    /**
     * Factory'yi cagirip TAZE bir generator dondurur.
     *
     * Govdede `yield` YOKTUR: `return ($this->generator)()` ile dogrudan
     * donulur. Govde `yield` icerseydi bu `return` degeri disariya yield
     * etmez, yalnizca getReturn()'u ayarlar ve sessiz bos akis uretilirdi
     * (bkz. Enumerable::getIterator sinif notu).
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        return ($this->generator)();
    }

    #endregion IteratorAggregate

    #region chain

    /**
     * Uzunluk tuketim olmadan bilinemez; ctor'da verilmis sabit veya CANLI
     * sayim closure'i varsa o devredilir (closure her sorguda yeniden
     * okunur — mutable kaynagin guncel boyutu).
     */
    #[\Override]
    public function findCount(): ?int
    {
        if ($this->count instanceof \Closure) {
            return ($this->count)();
        }
        return $this->count;
    }

    #endregion chain
}
