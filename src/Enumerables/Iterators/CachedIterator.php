<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Exceptions\ArgumentOutOfRangeException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Generator;
use Traversable;

/**
 * Akisi tamponlayip yeniden-tuketilebilir hale getiren motor (cache::cache()).
 *
 * F.27-G6c-3b-6: kopya model (DECISIONS 2.29 G6c-3b-6). ESKI model bir
 * `OuterIterator` sarmalayicisiydi ve Enumerable tarafinda closure + `$shared`
 * memoize numarasiyla kuruluyordu. Yeni model bir ZINCIR DUGUMUDUR
 * (EnumerableChainInterface): child'i dogrudan tasir, `getIterator()` her
 * tuketimde tamponu akitir; paylasilan ornek artik `$iterable` alaninin
 * kendisidir (madde 4.12 kazanimi, closure/memoize numarasi KALKTI).
 *
 * DEPOLAMA BICIMI: `$cached` bir `list<array{0:key,1:value}>`. Anahtarlar
 * ayri tutulur cunku PHP dizisi object/double gibi anahtarlari int|string'e
 * zorlardı; kayit cifti olarak tasindiginda anahtar tipi AYNEN korunur.
 *
 * CACHE DURUMU KURALI (KULLANICI UYARISI, kalici ilke):
 * Cache tembel doldurulur. Metodlar IKI sinifa ayrilir:
 *
 *  1) SON-URETICILER (count/entryAt/rangeIterator/reversedCopy):
 *     cache yoksa InvalidOperationException. Cagiran acikca sonuc istiyor;
 *     "yapamiyorum" demek, sessizca tamponlamaktan iyidir (cagiran cache'i
 *     kendisi yonetir).
 *
 *  2) KISAYOL/SORGULAR (findCount/reversed):
 *     cache yoksa NOTR cevap (null). Kisa yol kurali: kisa yol ya dogru
 *     sonucu uretir ya notr kalir; ASLA exception atmaz. Bu yuzden bu motor
 *     ReversedCopyInterface UYGULAMAZ — arayuz "ters akisi tamponsuz
 *     verebilirim" demek olurdu, oysa cevap cache durumuna baglidir.
 *     Bunun yerine reversed() cache'e bakip gerekirse null doner.
 *
 * F.23 D-b PARITESI (madde 62): ESKI model `foreach` yerine acik rewind +
 * while kullaniyordu; tuketilmis generator kaynakta hata latent kalmasin
 * diye. Yeni model child `iterable` oldugu icin (dizi/IteratorAggregate/
 * Iterator) `foreach` dogal tek kapidir ve ayni vakada AYNEN Throwable
 * firlatir ("Cannot traverse an already closed generator") — kilit
 * IteratorUnitTest::testCachedIteratorReCacheWithConsumedGeneratorThrows
 * Throwable sozlesmesini korur (mesaj kaymasi changelog'da).
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<TKey, TValue>
 */
class CachedIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /**
     * Tamponlanmis kayitlar; null ise cache HENUZ olusmadi.
     *
     * @var list<array{0: TKey, 1: TValue}>|null
     */
    protected ?array $cached = null;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue> $iterator
     * @param bool                   $executeIterator true ise hemen tamponla
     */
    public function __construct(iterable $iterator, bool $executeIterator = false)
    {
        $this->setChildIterator($iterator);
        if ($executeIterator) {
            $this->createCachedIterator();
        }
    }

    #endregion ctor

    #region utils

    /**
     * Child'i tamponlar (idempotent degildir: her cagri bastan doldurur).
     */
    protected function createCachedIterator(): void
    {
        $this->cached = [];
        foreach ($this->childIterable as $k => $v) {
            $this->cached[] = [$k, $v];
        }
    }

    /**
     * Cache'i zorunlu kilar; yoksa InvalidOperationException.
     *
     * Son-ureten metodlarin ilk satiridir. Ayrilmasinin sebebi: PHP'de
     * govdesi `yield` iceren bir metodun basindaki kontroller ILK rewind'a
     * kadar CALISMAZ. Kontrol burada (normal metod) yapilir, uretim ayri
     * generator'da; boylece hata aninda ve dogru baglamda firlatilir.
     *
     * @throws InvalidOperationException cache olusmadiysa
     */
    protected function requireCache(): void
    {
        if ($this->cached === null) {
            throw new InvalidOperationException(
                'CachedIterator is not populated yet; call reCache() or construct with executeIterator: true.'
            );
        }
    }

    #endregion utils

    #region methods

    /**
     * Tamponu bosaltir; motor tekrar doldurulabilir hale gelir.
     */
    public function clearCache(): void
    {
        $this->cached = null;
    }

    /**
     * Cache dolmus mu?
     */
    public function isCached(): bool
    {
        return $this->cached !== null;
    }

    /**
     * Cache'i bastan doldurur.
     */
    public function reCache(): void
    {
        $this->createCachedIterator();
    }

    /**
     * Tamponlanmis oge sayisi.
     *
     * @throws InvalidOperationException cache olusmadiysa
     */
    public function count(): int
    {
        $this->requireCache();

        return count($this->cached);
    }

    /**
     * Tamponun ters sirada gorunumu (O(1) kurulum, anahtarlar korunur).
     *
     * @return Traversable<TKey, TValue> govde reversedGenerator'i dondurur,
     *         onun tipi Generator<TKey, TValue>.
     *
     * @throws InvalidOperationException cache olusmadiysa
     */
    public function reversedCopy(): Traversable
    {
        // Kontrol BURADA: reversedCopy govdesi yield icerseydi bu satir
        // ilk rewind'a kadar calismaz, hata cok gec firlatilirardi.
        $this->requireCache();

        return $this->reversedGenerator();
    }

    /**
     * Tamponun [$startIndex, startIndex+$count) araligini verir.
     *
     * Negatif $startIndex sondan sayar (-1 son eleman). Aralik disindaki
     * baslangic bos akis uretir (exception degil): bu bir dilim sorgusudur,
     * bos dilim gecerli bir sonuctur.
     *
     * @return Traversable<TKey, TValue> govde rangeGenerator'i dondurur,
     *         onun tipi Generator<TKey, TValue>.
     *
     * @throws InvalidOperationException cache olusmadiysa
     */
    public function rangeIterator(int $startIndex, int $count = PHP_INT_MAX): Traversable
    {
        $this->requireCache();

        return $this->rangeGenerator($startIndex, $count);
    }

    /**
     * @return array{0: TKey, 1: TValue}
     *
     * @throws InvalidOperationException cache olusmadiysa
     * @throws ArgumentOutOfRangeException indeks aralik disindaysa
     */
    public function entryAt(int $index): array
    {
        $this->requireCache();

        $cnt = count($this->cached);
        if ($index < 0) {
            $index += $cnt;
        }
        if ($index < 0 || $index >= $cnt) {
            throw new ArgumentOutOfRangeException(
                sprintf('Invalid index: %d', $index),
                argumentName: 'index'
            );
        }

        return $this->cached[$index];
    }

    #endregion methods

    #region EnumerableChain

    /**
     * Sayim kisa yolu: cache doluysa tam sayi, degilse null (notr).
     *
     * @return int|null
     */
    #[\Override]
    public function findCount(): ?int
    {
        return $this->cached === null ? null : count($this->cached);
    }

    /**
     * Ters akis kisa yolu: cache doluysa tamponsuz ters gorunum.
     *
     * Cache yoksa null doner — tuketici ReverseIterator ile tamponlar, yani
     * sonuc yine DOGRU, sadece yavas. ReversedCopyInterface yerine bu override
     * kullanilir cunku cevabimiz cache durumuna baglidir.
     *
     * @return iterable<array-key, mixed>|null
     *         (EnumerableChainTrait/Interface ile BIREBIR ayni etiket olmali;
     *         daraltma LSP covariance ihlali uretir)
     */
    #[\Override]
    public function reversed(): ?iterable
    {
        return $this->cached === null ? null : $this->reversedGenerator();
    }

    #endregion EnumerableChain

    #region IteratorAggregate

    /**
     * @return Traversable<TKey, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        if ($this->cached === null) {
            $this->createCachedIterator();
        }

        return $this->cachedGenerator();
    }

    #endregion IteratorAggregate

    #region generators

    /**
     * Tamponu anahtar/deger cifti olarak akitir.
     *
     * KRITIK: `foreach ($this->cached as $k => $v)` YANLISTI — $cached bir
     * list oldugundan $k sayac, $v ise [anahtar, deger] cifti olurdu ve akis
     * [[k,v],...] seklinde yuvalanmis veri uretirirdi. Destructuring sarti
     * anahtarin gercek degerini verir.
     *
     * @return Generator<TKey, TValue>
     */
    private function cachedGenerator(): Generator
    {
        foreach ((array) $this->cached as [$k, $v]) {
            yield $k => $v;
        }
    }

    /**
     * @return Generator<TKey, TValue>
     */
    private function reversedGenerator(): Generator
    {
        $cached = (array) $this->cached;
        for ($i = count($cached) - 1; $i >= 0; $i--) {
            yield $cached[$i][0] => $cached[$i][1];
        }
    }

    /**
     * @return Generator<TKey, TValue>
     */
    private function rangeGenerator(int $startIndex, int $count): Generator
    {
        $cached = (array) $this->cached;
        $cnt = count($cached);

        $index = $startIndex < 0 ? $cnt + $startIndex : $startIndex;
        if ($index < 0 || $index >= $cnt) {
            return;
        }

        $limit = min($index + $count, $cnt);
        for ($i = $index; $i < $limit; $i++) {
            yield $cached[$i][0] => $cached[$i][1];
        }
    }

    #endregion generators
}
