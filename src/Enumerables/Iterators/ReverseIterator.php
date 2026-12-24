<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Iterators\ReversedCopyInterface;
use Iterator;
use IteratorAggregate;
use IteratorIterator;
use Traversable;

/**
 * Bir akisi ters sirada gezdiren zincir dugumu (reverse motoru).
 *
 * F.27-G1: ESKI OuterIterator tabanli hali yerine zincir sozlesmesi
 * (EnumerableChainInterface) + IteratorAggregate. Ctor artik `iterable`
 * kabul eder (ESKI'de yalniz `Iterator`); boylece zincir dugumleri
 * (WhereIterator/SelectIterator gibi IteratorAggregate'ler) child olabilir.
 *
 * TEK-TUKETIM SEMANTIGI (ESKI'den BIREBIR korundu, F.23 D-b + probe
 * g1_probe_eski_rev): tampon dalindaki `foreach` DEGIL, acik rewind +
 * while-valid kullanilir. Iki kanitli sebep:
 *
 * 1. Bos generator: `rewind()` metodu bos (kapali) generator'da TEKRAR
 *    tekrarlanabilir; ama `foreach` kapali generator'da "Cannot traverse
 *    an already closed generator" firlatir. ESKI davranis kilidi
 *    IteratorUnitTest::testReverseIteratorEmptyGeneratorRewindable — bos
 *    kaynak 2x tuketilebilmelidir. foreach deseni bu kilidi KIRARDI
 *    (Deneme kopyasinda kiriyordu; kopya eski testlerle kosmadigi icin
 *    gorunmedi — G0 dersi).
 * 2. Dolu (tuketilmis) generator: acik rewind ayni durumda kütüphanenin
 *    tek-tuketim semantigina uygun Throwable atar
 *    (testReverseIteratorGeneratorSourceSingleConsumption) — sessiz bos
 *    akis DEGIL.
 *
 * Kopya dali (ReversedCopyInterface) desen disi KALIR: reversedCopy()
 * kaynagi hic tuketmez, her cagrida taze bagimsiz akis uretir — kaynak
 * rewind'i gerekmez (ve gereksiz yere tuketirdi).
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
class ReverseIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region ctor

    /**
     * @param iterable<array-key, mixed> $iterator Kaynak akis.
     */
    public function __construct(iterable $iterator)
    {
        $this->setChildIterator($iterator);
    }

    #endregion ctor

    #region utils

    /**
     * Child'i tamponlayip ters sirada yield eder (acik rewind deseni —
     * sinif notuna bakiniz).
     *
     * IteratorAggregate child her tuketimde getIterator() ile TAZE
     * uretir (zincir yeniden-tuketilebilir); duz Iterator/generator child
     * ise tek-tuketim semantisine tabidir.
     *
     * @return Traversable<array-key, mixed>
     */
    protected function reverseBuffered(): Traversable
    {
        $child = $this->childIterable;
        if ($child === null) {
            return;
        }
        // F.27-G6c-3b-2 (B4 genellemesi, motor govde gocu sozlesmesi G6c-3b-1): hedef
        // modelde dizi child sarmalanmadan motora ulasir. Dizi icin native
        // dilim — tampon dongusu + IteratorIterator sarmasi gerekmez;
        // preserveKeys=true anahtarlari korur (ESKI derive yolu Iterator
        // gecirdigi icin bu dal hic gerekmisti).
        if (is_array($child)) {
            yield from array_reverse($child, true);
            return;
        }
        $it = $child instanceof IteratorAggregate
            ? $child->getIterator()
            : $child;
        // getIterator()'in vaat tipi Traversable; Iterator degilse sar.
        if (!$it instanceof Iterator) {
            $it = new IteratorIterator($it);
        }
        // ACIK rewind: bos generator'da tekrarlanabilir, tuketilmis dolu
        // generator'da Throwable (sinif notu madde 1-2).
        $it->rewind();
        $temp = [];
        while ($it->valid()) {
            $temp[] = [$it->key(), $it->current()];
            $it->next();
        }
        for ($i = count($temp) - 1; $i >= 0; $i--) {
            yield $temp[$i][0] => $temp[$i][1];
        }
    }

    #endregion utils

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        $child = $this->childIterable;
        if ($child instanceof ReversedCopyInterface) {
            return $child->reversedCopy();
        }
        return $this->reverseBuffered();
    }

    #endregion IteratorAggregate

    #region chain

    /**
     * Sayi kaybetmeyen motor: child'in sayimini devralir.
     */
    #[\Override]
    public function findCount(): ?int
    {
        return $this->inheritCount();
    }

    /**
     * Cift ters = kimlik. Terslenmis bir akisin tersi, normal yonun
     * akisidir; bu yuzden kendi child'imizi (sarmalanmis kaynak) dondurur
     * ve zincirden kendimizi duseriz. Yan etki yoktur.
     */
    #[\Override]
    public function reversed(): ?iterable
    {
        return $this->childIterable;
    }

    #endregion chain
}
