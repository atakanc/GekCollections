<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Akisin basina veya sonuna TEK anahtarli eleman ekleyen motor (streaming).
 *
 * appendKeyed / prependKeyed karsiligidir (F.27-G2b).
 *
 * CAKISMA POLITIKASI YOKTUR: eklenen anahtar mevcut anahtarlardan biriyle
 * cakissa bile akis IKI kaydi da tasir. Anahtar tekilligi bir TERMINAL
 * kararidir; kullanici gerekiyorsa terminalde cozer
 * (->toDictionary(onConflict: ...)).
 *
 * NEDEN TAM-PONLAMA YOK: cakismayi tespit icin tum akisi tamponlamak,
 * duplicate'i SILEN bir yandi - PHP dizisi ayni anahtari iki kez tasiyamaz,
 * yani eklenen eleman mevcut bir anahtara denk gelirse sessizce kaybolurdu.
 * Streaming desende her kayit ayri bir `yield` adimidir ve duplicate anahtar
 * dogal olarak korunur.
 *
 * Bellek O(1). Son-model akisin bitmesini bekledigi icin sonsuz akisin
 * SONUNA ekleme yapilamaz; bas-model sonsuz akista da calisir.
 *
 * KAE: mevcut anahtarlari oldugu gibi korur, bir tane ekler.
 *
 * KISAYOLLAR:
 *  - findCount: child sayimi + 1 (child sayilamiyorsa notr null).
 *  - reversed : override YOK (varsayilan null). Motor YON-BAGIMLIDIR:
 *    basa ekleme ters akista sona ekleme olurdu; ayni program degil.
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class KeyedInjectIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region ctor

    /**
     * @param iterable<array-key, mixed> $iterator    Sarilan akis.
     * @param mixed                      $injectKey   Eklenecek anahtar.
     * @param mixed                      $injectValue Eklenecek deger.
     * @param bool                       $atHead      true -> basa, false -> sona.
     */
    public function __construct(
        iterable $iterator,
        private readonly mixed $injectKey,
        private readonly mixed $injectValue,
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
     * karismaz (FlattenIterator kalibi).
     *
     * @return Traversable<array-key, mixed>
     */
    private function produce(): Traversable
    {
        if ($this->atHead) {
            // Bas-model: enjekte edilen kayit AKISTAN ONCE gelir, bu yuzden
            // sonsuz akista da yayinlanir.
            yield $this->injectKey => $this->injectValue;
            yield from $this->childIterable;

            return;
        }

        yield from $this->childIterable;
        yield $this->injectKey => $this->injectValue;
    }

    #endregion generators
}
