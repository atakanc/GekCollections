<?php

declare(strict_types=1);

namespace Gek\Collections\Iterators;

use Iterator;

/**
 * Bir akış kaynağını (resource) bayt bayt gezen Iterator.
 *
 * Enumerable::wrap($resource) bu sinifi kullanir.
 *
 * ONEMLI — neden one-okuma (lookahead) tamponu var:
 * Eski hali `valid(): !feof()` + `current(): fread(...)` idi ve iki hataya
 * aciyordu (olculdu, 23.12.2026):
 *
 *  1) `feof()` "bitti mi" demez, "son okuma bittiğe mi carpti" der. Bos
 *     akista kurulurken `feof()` false'tur; bu yuzden `valid()` bir kez
 *     yanlis true der ve `current()` bos string uretir:
 *     `Enumerable::wrap(<bos>)->toArray()` -> `[""]` (beklenen `[]`).
 *  2) `current()` yan-etki tasiyordu (okuma yapiyordu). Iterator sozlesmesi
 *     `current()`i yansiz bir okuma olarak tanimlar; ayni adimda iki kez
 *     cagrilirsa ikinci karakter yenirdi: 'a' hic uretilmeden atlanirdi.
 *
 * Cozum: okuma yeri rewind()/next()'e alindi, deger bir tampona konur.
 * `valid()` yalnizca tampona bakar, `current()` tamponu GERI VERIR (tüketmez),
 * `next()` siradaki bayti okur. `current()` artik cagrildigi kadar kez
 * cagrilabilir — yan-etki yok.
 *
 * Bloklama davranisi degismedi: eski hali de ilk `current()`'te okuyordu;
 * simdi ilk okuma `rewind()`'de oluyor. Ikisi de `foreach`'in ilk adiminda
 * gerceklesir.
 *
 * @implements Iterator<int, string>
 */
class StreamIterator implements Iterator
{
    #region fields

    /**
     * @var resource
     */
    protected $stream;

    /**
     * Siradaki adimin degeri. null = akis tukendi (valid() false).
     * Bos string bu anlamda kullanilmaz: fread() bașarili okumada hic
     * bos string dondurmez, bos string yalniz EOF signalidir.
     */
    private ?string $buffered = null;

    /** Tamponlanmis degerin anahtari (0'dan baslar, her adimda 1 artar). */
    private int $index = 0;

    #endregion fields

    #region ctor

    /**
     * @param resource $stream
     */
    public function __construct($stream)
    {
        $this->stream = $stream;
    }

    #endregion ctor

    #region Iterator

    /**
     * Tamponlanmis degeri dondurur; HICBIR yan-etki tasimaz.
     *
     * @throws \Error Akis tukendiginde cagrilirsa (Iterator sozlesmesi
     *         once valid() ile kontrol edilmesini ister).
     */
    #[\Override]
    public function current(): string
    {
        if ($this->buffered === null) {
            throw new \Error('Cannot read current() of an exhausted StreamIterator; check valid() first.');
        }
        return $this->buffered;
    }

    /**
     * Siradaki bayti okur ve tampona alir.
     */
    #[\Override]
    public function next(): void
    {
        $this->index++;
        $this->fillBuffer();
    }

    /**
     * Tamponlanmis degerin sira numarasi. Eski hali `ftell()` donduruyordu,
     * yani okuma konumuna bagliydi ve bir sonraki okumanin konumunu
     * yansitiyordu; simdi sabit 0,1,2... sirasi.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->index;
    }

    /**
     * Yalnizca tamponda bekleyen bir deger olup olmadigina bakar — okuma
     * YAPMAZ, `feof()` SORMAZ.
     */
    #[\Override]
    public function valid(): bool
    {
        return $this->buffered !== null;
    }

    /**
     * Akışı başa sarar ve ilk baytı tamponlar.
     *
     * Kaynak seek edilemiyorsa (pipe, stdin) PHP kendi uyarisini verir; bu
     * davranis eski halden farkli degildir.
     */
    #[\Override]
    public function rewind(): void
    {
        rewind($this->stream);
        $this->index   = 0;
        $this->buffered = null;
        $this->fillBuffer();
    }

    #endregion Iterator

    #region internals

    /**
     * Bir bayt okuyup tampona koyar; EOF/hata durumunda tamponu null birakir.
     *
     * fgetc() iki sinyali ayirir: basarili okumada string, EOF/hatada false.
     * Tamponda `false` degil `null` kullanilir — `false` bir eleman degeri
     * olamaz, `null` ise "akis tukendi"nin tek temsilidir.
     */
    private function fillBuffer(): void
    {
        $byte = fgetc($this->stream);

        if ($byte === false) {
            $this->buffered = null;
            return;
        }

        $this->buffered = $byte;
    }

    #endregion internals
}
