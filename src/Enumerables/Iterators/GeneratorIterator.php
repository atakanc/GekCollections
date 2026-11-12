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
 * sayi varsa (uretimin kendisi sayiyi biliyorsa) o devredilir.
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

    /** Ucuz sayim kisayolu: uretim sayiyi onceden biliyorsa verilir. */
    protected ?int $count;

    #endregion fields

    #region ctor

    /**
     * @param callable(): Traversable<array-key, mixed> $generator Her gezinti icin taze
     *        Traversable ureten factory.
     * @param int|null                                  $count     Biliniyorsa uzunluk.
     */
    public function __construct(callable $generator, ?int $count = null)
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
     * Uzunluk tuketim olmadan bilinemez; ctor'da verilmis sabit varsa o.
     */
    #[\Override]
    public function findCount(): ?int
    {
        return $this->count;
    }

    #endregion chain
}
