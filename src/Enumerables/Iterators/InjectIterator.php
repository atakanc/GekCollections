<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Akisin basina veya sonuna ANAHTARSIZ tek deger ekleyen motor (streaming).
 *
 * append / prepend karsiligidir (F.27-G2b).
 *
 * KAE (anahtar) KURALI — anahtarli kardesinden ayiran nokta: anahtarlar
 * DUSER, akis 0,1,2... yeniden indekslenir. Tek degerin kendi anahtariyla
 * gelmesi (ESKI davranis: karisik string/int anahtar koleksiyonu)
 * tutarsizlik uretiyordu; tum akis tek kurala uyar. Anahtar korunumu
 * gerekiyorsa KeyedInjectIterator (appendKeyed/prependKeyed) kullanilir.
 *
 * Bellek O(1). Son-model akisin bitmesini bekledigi icin sonsuz akisin
 * SONUNA deger yayinlayamaz; bas-model sonsuz akista da calisir (ilk
 * degeri hemen yayar, sonra akisi reindex ederek devam eder).
 *
 * KISAYOLLAR:
 *  - findCount: child sayimi + 1 (child sayilamiyorsa notr null).
 *  - reversed : override YOK (varsayilan null). Motor YON-BAGIMLIDIR:
 *    basa ekleme ters akista sona ekleme olurdu; ayni program degil.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class InjectIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region ctor

    /**
     * @param iterable<array-key, mixed> $iterator Sarilan akis.
     * @param mixed                      $item     Eklenecek deger.
     * @param bool                       $atHead   true -> basa, false -> sona.
     */
    public function __construct(
        iterable $iterator,
        private readonly mixed $item,
        private readonly bool $atHead
    ) {
        $this->setChildIterator($iterator);
    }

    #endregion ctor

    #region chain

    /**
     * Sayim kisa yolu: child sayimi + 1.
     */
    #[\Override]
    public function findCount(): ?int
    {
        $cnt = $this->inheritCount();

        return $cnt === null ? null : $cnt + 1;
    }

    #endregion chain

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        return $this->produce();
    }

    #endregion IteratorAggregate

    #region generators

    /**
     * Uretici govde ayri metodda: `return` ile `yield` ayni govdede
     * karismaz (KeyedInjectIterator/FlattenIterator kalibi).
     *
     * Reindex bilincli: `yield from` KULLANILMAZ — anahtarsiz `yield`
     * PHP'nin otomatik artan tamsayi sayacini kullanir ve akisi
     * 0,1,2... yeniden indeksler (KAE kurali).
     *
     * @return Traversable<array-key, mixed>
     */
    private function produce(): Traversable
    {
        if ($this->atHead) {
            // Bas-model: eklenen deger AKISTAN ONCE gelir, bu yuzden sonsuz
            // akista da yayinlanir.
            yield $this->item;
            foreach ($this->childIterable as $v) {
                yield $v;
            }

            return;
        }

        foreach ($this->childIterable as $v) {
            yield $v;
        }
        yield $this->item;
    }

    #endregion generators
}
