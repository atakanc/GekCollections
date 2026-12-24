<?php

declare(strict_types=1);

namespace Gek\Collections\Iterators;

use Iterator;

/**
 * An Iterator that walks a stream source (resource) byte by byte.
 *
 * Enumerable::wrap($resource) uses this class.
 *
 * @implements Iterator<int, string>
 */
/*
 * Gelistirici anlatti — StreamIterator (Türkçe).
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
 */
class StreamIterator implements Iterator
{
    #region fields

    /**
     * @var resource
     */
    protected $stream;

    /**
     * The value of the next step. null = the stream is exhausted
     * (valid() false). An empty string is NOT used for this meaning:
     * fread() never returns an empty string on a successful read; an empty
     * string is only an EOF signal.
     */
    private ?string $buffered = null;

    /** Key of the buffered value (starts at 0, increments by 1 each step). */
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
     * Returns the buffered value; carries NO side effect.
     *
     * @throws \Error when called after the stream is exhausted (the
     *         Iterator contract requires checking valid() first).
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
     * Reads the next byte and buffers it.
     */
    #[\Override]
    public function next(): void
    {
        $this->index++;
        $this->fillBuffer();
    }

    /**
     * Sequence number of the buffered value. The old version returned
     * `ftell()`, i.e. it was tied to the read position and leaked the next
     * read's position; now it is the fixed 0,1,2... sequence.
     */
    #[\Override]
    public function key(): mixed
    {
        return $this->index;
    }

    /**
     * Checks only whether a value is waiting in the buffer — does NOT read,
     * does NOT ask `feof()`.
     */
    #[\Override]
    public function valid(): bool
    {
        return $this->buffered !== null;
    }

    /**
     * Rewinds the stream and buffers the first byte.
     *
     * If the source is not seekable (pipe, stdin), PHP raises its own
     * warning; this behaviour is unchanged from the old version.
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
