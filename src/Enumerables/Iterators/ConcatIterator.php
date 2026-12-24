<?php

declare(strict_types=1);
namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;


/**
 * Cok kaynakli zincirleme iterator — SPL `AppendIterator` yerine geicer
 * (PHP bug #60961).
     * SPL AppendIterator consumes the EMPTY generator it appends at rewind
     * SPL AppendIterator consumes the EMPTY generator it appends at rewind
 * kapatir ve sonrasinda "Cannot traverse an already closed generator" ile
 * PATLAR (probe f21_os_appenditerator.php, PHP 8.5.11: AppendIterator +
 * `yield from []` → rewind'da fatal). Faz C ile koleksiyon uretecileri
 * generator govdeye gectigi icin bos koleksiyon = bos generator demek;
 * `concat`/`append`/`prepend`/`concatAll` zincirleri bos baslayan kaynakla
 * her turlu kiriliridi.
 *
 * Bu sarmalayici ayni semantigi guvenli sirayla kurar:
 *   - child YALNIZCA bir kez rewind edilir (her fabrika tuketiminde child
     *   - after rewind, valid() is queried first (a closed generator's
     *   - after rewind, valid() is queried first (a closed generator's
 *     false dondurur, exception DEGIL), gecerli degilse bir sonraki child'a
 *     gecilir; kapali child'a bir daha dokunulmaz.
 *
 * Anahtar semantigi AppendIterator ile birebirdir: her child kendi
 * anahtarlariyla gelir (carpisan anahtarlar ezilir — son yazan kazanir).
 *
 * @template TKey
 * @template TValue
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class ConcatIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;
    /** @var list<iterable<TKey, TValue>> */
    private array $iterators;

    private bool $preserveKeys;


    /**
     * @param array<iterable<TKey, TValue>> $iterators
     */
    public function __construct(array $iterators,bool $preserveKeys = false)
    {
        $this->iterators = $iterators;
        $this->preserveKeys = $preserveKeys;
        $this->setChildIterator($iterators[0] ?? null);
    }


    public function findCount(): ?int
    {
        // K-N: sourceCount — child zincir dugumu ise
        // findCount() ile sayim devralinir (is_countable yetmezdi).
        $count = 0;
        foreach ($this->iterators as $iterator) {
            $c = self::sourceCount($iterator);
            if ($c === null) {
                return null;
            }
            $count += $c;
        }
        return $count;
    }

    

    public function getIterator(): Traversable
    {
        if ($this->preserveKeys){
            foreach ($this->iterators as $iterator) {
                foreach ($iterator as $k => $v) {
                    yield $k => $v;
                }
            }
        }else{
            foreach ($this->iterators as $iterator) {
                foreach ($iterator as $itemv) {
                    yield $itemv;
                }
            }
        }
    }

}


