<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Traversable;

/**
 * Bir yarginin KOSULUNU SAGLAYANLARI veya saglamayanlarini yayar (partition
 * motoru; F.27-G6c-2c, DECISIONS 2.28 K6).
 *
 * Iki MOD, TEK SINIF (WhereIterator'daki rejectMode kalibi): $matched = true
 * kosulu saglayanlari, false kosulu saglamayanlari verir. partition() iki
 * tarafi ayni paylasilan tampon (PartitionBuffer) uzerinden uretir; boylece
 * kaynak TAM OLARAK BIR KEZ gezilir.
 *
 * NEDEN AYRI MOTOR (iki where yolunun kanitsiz alternatifi degil): generator
 * gibi tek-tuketim kaynaklarda ikinci `where()` turu BOS uretir (probe
 * kaniti: `iki_where_generator_ikinci` vakasi THROW). partition tek geciste
 * ikiye ayirir; donen iki akis bagimsiz ve yeniden-tuketilebilirdir.
 *
 * KAE: anahtarlar KORUNUR (tampon [anahtar, deger] cifti tasir; duplicate ve
 * object/float anahtarlar kayipsiz).
 *
 * SAYIM: yalnizca tampon DOLUYSA kesin sayi verilir; dolmadan notr null
 * (K-O + CachedIterator disiplini — sayim icin akis gezilmez, sonuc yine
 * dogru sadece yavas).
 *
 * YON: siniflandirma yon-bagimsizdir; buna karsin reversed() kisa yolu
 * paylasilan tampon nedeniyle temkinlidir — yalnizca tampon DOLUYSA ters
 * yayim uretir, dolmadan notr null (yan-etki yasanmaz; yanlis kisa yol
 * yerine notr cevap ilkesi).
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<TKey, TValue>
 */
final class PartitionIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    /** Iki tarafi paylasilan tek-gecis tamponu. */
    private readonly PartitionBuffer $buffer;

    /** true: kosulu saglayanlar; false: saglamayanlar. */
    private readonly bool $matched;

    #endregion fields

    #region ctor

    /**
     * @param PartitionBuffer $buffer paylasilan tampon (kaynagi ve predicate'i tasir)
     * @param bool            $matched true: eslesenler tarafi, false: eslesmeyenler
     */
    public function __construct(PartitionBuffer $buffer, bool $matched)
    {
        $this->buffer  = $buffer;
        $this->matched = $matched;
        // Zincir baglantisi: child kaynaktir (yon kisayollari onu kullanir).
        $this->setChildIterator($buffer->source());
    }

    #endregion ctor

    #region iteration

    /**
     * @return Traversable<TKey, TValue>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        // Tampon burada dolar (idempotent): iki taraf hangisi once
        // erisirse kaynak o zaman ve YALNIZCA BIR KEZ gezilir.
        $rows = $this->matched ? $this->buffer->matched() : $this->buffer->unmatched();
        foreach ($rows as $key => $value) {
            yield $value[0] => $value[1];
        }
    }

    #endregion iteration

    #region chain

    /**
     * Sayim KISAYOLU: tampon dolmusla kesin sayi; dolmadan notr null.
     *
     * K-O disiplini: sayim icin akis gezilmez. Tampon henuz dolmadiysa
     * tahmin etmek yanlis kisa yol uretir (kac ogrenin kosulu sagladigi
     * bilinmiyor), bu yuzden notr cevap verilir — cagiran tam sayar, sonuc
     * dogru kalir.
     */
    #[\Override]
    public function findCount(): ?int
    {
        if (!$this->buffer->isFilled()) {
            return null;
        }

        return $this->matched
            ? $this->buffer->matchedCount()
            : $this->buffer->unmatchedCount();
    }

    /**
     * Ters akis KISAYOLU: HER ZAMAN notr null (K-O + CachedIterator disiplini).
     *
     * NEDEN KISA YOL YOK:
     * - reversedViaClone calismaz: klon ayni tamponu paylasir, govde tamponu
     *   ILERI sirayla okur; child ters baglanirsa partition eslesme mantigi
     *   atlanir, YANLIS kisa yol uretilir.
     * - Tamponu ters okumak DOLMUS olmasini gerektirir; dolmamissa kaynagi
     *   gezmek gerekir = YAN ETKI (zincir sozlesmesi: reversed() yan-etkisiz).
     *
     * Notr null doner; cagiran ReverseIterator tamponuyla DOGRU sonucu kurar
     * (CachedIterator populate-oncesi disiplininin karsiligi - tamponlu
     * motorlar tersi temkinli birakir).
     */
    #[\Override]
    public function reversed(): ?iterable
    {
        return null;
    }


    #endregion chain
}
