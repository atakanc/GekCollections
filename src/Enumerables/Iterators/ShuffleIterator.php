<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Akisi rastgele sirada yayar (tamponlar, karistirir) - Enumerable::shuffle
 * motoru (F.27-G3 yeni yuzey).
 *
 * DURUM TASIMAZ: tampon getIterator() govdesinde kurulur, her cagrida
 * tazeleNIR; ayni ornek iki kez okunabilir.
 *
 * KISA YOL: findCount() sayimi korur (karistirma sayiyi degistirmez).
 * reversed() override YOKTUR (varsayilan null) -- karistirilmis bir akisin
 * tersi "karistirilmis akisin tersi"dir, child'i ters cevirmek farkli bir
 * rastgelelik uretir; kisa yol kurali ihlal edilirdi.
 *
 * NOT: shuffle() PHP'nin varsayilan PRNG'sini kullanir; dogrusal
 * (kriptografik olmayan) karistirmadir. Anahtarlar degerlerle BIRLIKTE
 * tasinarak korunur (pair tamponu; anahtar degerden ayrilmaz).
 *
 * @implements EnumerableChainInterface<array-key, mixed>
 */
final class ShuffleIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region ctor

    /**
     * @param iterable<array-key, mixed> $iterator karistirilacak kaynak.
     */
    public function __construct(iterable $iterator)
    {
        $this->setChildIterator($iterator);
    }

    #endregion ctor

    #region chain

    #[\Override]
    public function findCount(): ?int
    {
        return $this->inheritCount();
    }

    #endregion chain

    #region IteratorAggregate

    #[\Override]
    public function getIterator(): Traversable
    {
        $buffer = [];
        foreach ($this->childIterable as $k => $v) {
            $buffer[] = [$k, $v];
        }

        if ($buffer !== []) {
            shuffle($buffer);
            foreach ($buffer as $item) {
                yield $item[0] => $item[1];
            }
        }
    }

    #endregion IteratorAggregate
}
