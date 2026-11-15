<?php
declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Generator;
use Traversable;

/**
 * Bu akisin degerlerini ikinci bir akisin degerleriyle anahtar olarak esleyen
 * motor (streaming paralel esleme, key URETIR).
 *
 * F.27-G6b goc (kopya kalibi, fabrika modeline uyarlandi).
 *
 * ESLEME: bu akisin DEGERI -> cikarinin degeri; ikinci akisin DEGERI ->
 * cikarinin ANAHTARI. Akislar paralel ilerler, EN KISA akis durdurur
 * (array_combine'in "esit uzunluk sart" kuralindan bilincli sapma; iki
 * akisin uzunlugu onceden bilinmek zorunda degildir).
 *
 * SAYIM KISAYOLU: iki kaynak da sayilabiliyorsa sonuc tam olarak
 * min(kaynak1, kaynak2)'dir. Ailenin en degerli findCount kisa yolu.
 *
 * TERS-CEVIRME KISAYOLU DESTEKLENMEZ: child'i ters cevmek yetmez, anahtar
 * kaynagi da ters cevrilmelidir; aksi halde (deger_n, anahtar_1) gibi
 * yanlis esler uretilir. Iki-akisli her motorun kurali: ikinci akisi da
 * ters ceviyorsan devret, ceviyorsan false don. (zip ve join de ayni.)
 *
 * ANAHTAR TIPi: ikinci akisin degeri anahtar olur. foreach/current-key ile
 * her tip tasinabilir; anahtari PHP dizisine cevirilen terminal'lerde
 * int|string disindaki anahtar TypeError uretir.
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<mixed, TValue>
 */
class CombineIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /**
     * Anahtar olarak kullanilacak ikinci akis.
     *
     * ETIKET `mixed` DEGIL `TKey` OLAMAZ: bu akisin DEGERLERI anahtar olarak
     * kullanilir, akisin kendi anahtarlari hic okunmaz (bkz. findCount ve
     * freshStream kullanimi). Bu yuzden anahtar tarafinda bilgi yok.
     *
     * @var iterable<array-key, mixed>
     */
    protected iterable $keySource;

    #endregion fields

    #region ctor

    /**
     * @param iterable<mixed, TValue> $iterable  Deger kaynagi.
     * @param iterable<mixed>         $keySource Anahtar kaynagi.
     */
    public function __construct(iterable $iterable, iterable $keySource)
    {
        $this->setChildIterator($iterable);
        $this->keySource = $keySource;
    }

    #endregion ctor

    #region utils

    /**
     * Herhangi bir iterable'i taze bir akisa cevirir.
     *
     * `yield from` hem array, hem Iterator, hem IteratorAggregate ile
     * calisir ve her cagrida bagimsiz (taze) bir akis verir; boylece
     * kaynaklarin yeniden-tuketim semantigiyle ugrasilmaz.
     *
     * @param iterable<mixed> $source
     * @return Generator
     */
    protected function freshStream(iterable $source): Generator
    {
        yield from $source;
    }

    #endregion utils

    #region EnumerableChain

    /**
     * @return Traversable<mixed, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $values = $this->freshStream($this->childIterable);
        $keys = $this->freshStream($this->keySource);

        $values->current();
        $keys->current();

        while ($values->valid() && $keys->valid()) {
            yield $keys->current() => $values->current();
            $values->next();
            $keys->next();
        }
    }

    /**
     * Iki kaynak da sayilabiliyorsa tam sayi: min(uzunluklar).
     *
     * @return int|null
     */
    #[\Override]
    public function findCount(): ?int
    {
        // K-N (F.27-G6c-3b-3): sourceCount — zincir dugumu sayimini de alir.
        $a = self::sourceCount($this->childIterable);
        $b = self::sourceCount($this->keySource);
        if ($a === null || $b === null) {
            return null;
        }
        return min($a, $b);
    }

    #endregion EnumerableChain
}
