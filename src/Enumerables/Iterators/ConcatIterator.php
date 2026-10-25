<?php
/** @noinspection PhpDocMissingThrowsInspection */

namespace Gek\Collections\Enumerables\Iterators;

use Iterator;

/**
 * Cok kaynakli zincirleme iterator — SPL `AppendIterator` yerine geicer
 * (F.21-6b, madde 60: PHP bug #60961).
 *
 * SPL AppendIterator, append ettigi BOŞ generator'i rewind aninda tuketip
 * kapatir ve sonrasinda "Cannot traverse an already closed generator" ile
 * PATLAR (probe f21_os_appenditerator.php, PHP 8.5.11: AppendIterator +
 * `yield from []` → rewind'da fatal). Faz C ile koleksiyon uretecileri
 * generator govdeye gectigi icin bos koleksiyon = bos generator demek;
 * `concat`/`append`/`prepend`/`concatAll` zincirleri bos baslayan kaynakla
 * her turlu kiriliridi.
 *
 * Bu sarmalayici ayni semantigi guvenli sirayla kurar:
 *   - child YALNIZCA bir kez rewind edilir (her fabrika tuketiminde child
 *     zaten tazedir — Enumerable fabrika modeli garanti eder),
 *   - rewind sonrasi once valid() sorgulanır (kapali generator'da valid()
 *     false dondurur, exception DEGIL), gecerli degilse bir sonraki child'a
 *     gecilir; kapali child'a bir daha dokunulmaz.
 *
 * Anahtar semantigi AppendIterator ile birebirdir: her child kendi
 * anahtarlariyla gelir (carpisan anahtarlar ezilir — son yazan kazanir).
 *
 * @template TKey
 * @template TValue
 * @implements Iterator<TKey, TValue>
 */
final class ConcatIterator implements Iterator
{
    /** @var list<Iterator<TKey, TValue>> */
    private array $iterators;

    /** Sim ki aktif child'in indeksi. */
    private int $pos = 0;

    /**
     * Su an gezilen child; null = zincir bitti (henuz/bir daha gecerli
     * child yok).
     */
    private ?Iterator $active = null;

    /**
     * @param Iterator<TKey, TValue> ...$iterators
     */
    public function __construct(Iterator ...$iterators)
    {
        $this->iterators = $iterators;
    }

    /**
     * Rewind the Iterator to the first element.
     * @link https://www.php.net/manual/en/iterator.rewind.php
     * @return void
     */
    #[\Override]
    public function rewind(): void
    {
        $this->pos = 0;
        $this->active = null;
        $this->seekToValid();
    }

    /**
     * Checks if current position is valid.
     * @link https://www.php.net/manual/en/iterator.valid.php
     */
    #[\Override]
    public function valid(): bool
    {
        return $this->active !== null;
    }

    /**
     * Return the current element.
     * @link https://www.php.net/manual/en/iterator.current.php
     * @return TValue|null
     */
    #[\Override]
    public function current(): mixed
    {
        return $this->active?->current();
    }

    /**
     * Return the key of the current element.
     * @link https://www.php.net/manual/en/iterator.key.php
     * @return TKey|null
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->active?->key();
    }

    /**
     * Move forward to next element.
     * @link https://www.php.net/manual/en/iterator.next.php
     * @return void
     */
    #[\Override]
    public function next(): void
    {
        $it = $this->active;
        if ($it === null) {
            return;
        }
        $it->next();
        if ($it->valid()) {
            return;
        }
        $this->active = null;
        $this->pos++;
        $this->seekToValid();
    }

    /**
     * $pos'tan itibaren ilk gecerli child'i bulup aktif yapar.
     *
     * Guvenlik sozlesmesi: her child en fazla bir kez rewind edilir;
     * rewind sonrasi yalnizca valid() sorgulanir — kapali generator'da
     * valid() false dondurur (current()/next()/rewind() ise atar, onlara
     * ancak valid() true ise gecilir).
     *
     * @return void
     */
    private function seekToValid(): void
    {
        $n = count($this->iterators);
        while ($this->pos < $n) {
            $it = $this->iterators[$this->pos];
            $it->rewind();
            if ($it->valid()) {
                $this->active = $it;
                return;
            }
            $this->pos++;
        }
        $this->active = null;
    }
}
