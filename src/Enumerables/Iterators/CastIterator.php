<?php

declare(strict_types=1);

namespace Gek\Collections\Enumerables\Iterators;

use Gek\Collections\Enumerables\Contracts\EnumerableChainInterface;
use Gek\Collections\Enumerables\TypeExpressionParser;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Traversable;

/**
 * Her ogeyi hedef tipe zorlar (key korunur).
 *
 * goc (kopya kalibi, fabrika modeline uyarlandi). ESKI
 * OuterIterator tabanli CastIterator (intval/strval coerce semantigi +
 * callable hedef) KALKTI; sozlesme kopya modeliyle degisti (kullanici
 * karari 14.11 — secenek 2):
 *  - varsayilan STRICT: kontrol, donusum YOK;
 *  - coerce=true: PHP cast / new ile donusum;
 *  - hedef YALNIZ string (callable hedef kalkti — ozel donusumun evi select).
 *
 * IKI MOD:
 *  - strict (coerce=false): "deger zaten hedef tipe uyuyor mu?" KONTROLUDUR,
 *    donusum YAPMAZ; uyusuzlukta atar, uyanda deger OLDUGU GIBI gecer.
 *    Hedef, TypeExpressionParser'in kabul ettigi her tip ifadesi olabilir
 *    (bilesik: "int|float", "?int", "Countable&object").
 *  - coerce (coerce=true): PHP cast / new ile DONUSUM yapilir. Hedef tek bir
 *    yalin tip olmali; bilesik ifade ve donusumu tanimsiz hedefler (mixed,
 *    null, iterable, callable, resource, true, false, interface, enum)
 *    reddedilir.
 *
 * Hedef tip YALNIZCA string'dir; callable hedef desteklenmez. Gerekce: strict
 * mod bir "hedef tipe uyum kontrolu"dur ve hedef tip callable'da tanimsizdir;
 * ozel donusum ihtiyaci select ile karsilanir.
 *
 * @template TKey
 * @template TValue
 *
 * @implements EnumerableChainInterface<TKey, mixed>
 */
final class CastIterator implements EnumerableChainInterface
{
    use EnumerableChainTrait;

    #region fields

    protected string $typeName;

    protected bool $coerce;

    /**
     * strict modda uyum kontrolu (bool dondurur), coerce modda donusum
     * (donusen degeri verir). Tek alan, tek dallanma: mod ctor'da secilir.
     *
     * @var \Closure(mixed): mixed
     */
    protected \Closure $castFn;

    #endregion fields

    #region ctor

    /**
     * @param iterable<TKey, TValue> $iterator
     * @param string $type hedef tip veya tip ifadesi
     * @param bool $coerce true = donustur, false = kontrol et
     * @throws InvalidArgumentException hedef gecersizse veya coerce modda
     *         donusumu tanimsizse
     */
    public function __construct(iterable $iterator, string $type, bool $coerce = false)
    {
        $this->setChildIterator($iterator);
        $this->typeName = $type;
        $this->coerce = $coerce;

        // strict: kontrol closure'i. coerce: donusum closure'i.
        $this->castFn = $coerce
            ? $this->buildCoercion($type)
            : TypeExpressionParser::compile($type);
    }

    #endregion ctor

    #region coercion tablosu

    /**
     * coerce modu icin yalin tip donusum closure'i uretir.
     *
     * @throws InvalidArgumentException bilesik ifade veya tanimsiz hedefte
     */
    private function buildCoercion(string $type): \Closure
    {
        // Bilesik ifade bir hedef tip degil, bir KUMEDIR: "int|float"a
        // zorlanacagi belirsizdir. strict modda anlamli, coerce modda degil.
        if (str_contains($type, '|') || str_contains($type, '&')
            || str_contains($type, '(') || str_contains($type, '?')) {
            throw new InvalidArgumentException(
                sprintf(
                    'Cannot coerce to compound type expression "%s"; coercion requires a single target type.',
                    $type
                ),
                argumentName: 'type'
            );
        }

        return match (strtolower($type)) {
            'int', 'integer' => static fn (mixed $v): int => (int) $v,
            'float', 'double' => static fn (mixed $v): float => (float) $v,
            'string' => static fn (mixed $v): string => (string) $v,
            'bool', 'boolean' => static fn (mixed $v): bool => (bool) $v,
            'object' => static fn (mixed $v): object => (object) $v,
            'array' => static fn (mixed $v): array => (array) $v,
            default => $this->buildClassCoercion($type),
        };
    }

    /**
     * Sadece concrete class'a `new` ile donusum yapilabilir. interface/enum
     * uretilemez; mixed/null/iterable/callable/resource/true/false da
     * donusumu tanimsiz hedeflerdir.
     *
     * @throws InvalidArgumentException
     */
    private function buildClassCoercion(string $type): \Closure
    {
        /*
         * ONEMLI: class_exists() enum'lar icin de TRUE dondurur. Enum'dan
         * `new` ile uretilemez (constructor'i korumalidir), bu yuzden enum
         * ayrica reddedilmelidir; aksi halde hata yapi kurulurken degil, ilk
         * degerde TypeError olarak patlar.
         */
        if (!class_exists($type) || enum_exists($type)) {
            throw new InvalidArgumentException(
                sprintf('Cannot coerce values to "%s": not a coercible target type.', $type),
                argumentName: 'type'
            );
        }
        return static fn (mixed $v): object => new $type($v);
    }

    #endregion coercion tablosu

    #region iteration

    /**
     * @return Traversable<TKey, mixed>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $fn = $this->castFn;

        if (!$this->coerce) {
            // strict: kontrol et, DONUSTURME, oldugu gibi gecir.
            $type = $this->typeName;
            foreach ($this->childIterable as $k => $v) {
                if (!$fn($v)) {
                    throw new InvalidArgumentException(
                        sprintf('Cannot cast value of type "%s" to "%s".', get_debug_type($v), $type),
                        argumentName: 'source'
                    );
                }
                yield $k => $v;
            }
            return;
        }

        foreach ($this->childIterable as $k => $v) {
            yield $k => $fn($v);
        }
    }

    #endregion iteration

    #region chain

    /**
     * Cast sayimi KORUR: her girdi tam olarak bir cikar (strict modda
     * uyusuzluk zaten atar, akisi kisaltmaz).
     */
    #[\Override]
    public function findCount(): ?int
    {
        return $this->inheritCount();
    }

    /**
     * Ters akis: child'in tersini alan bir KOPYA dondurur; mevcut nesne
     * DEGISTIRMEZ. Motor yon-bagimsiz oldugu icin (her girdi bagimsiz islenir,
     * eleme siraya bagli degil) child'i ters cevmek ayni sonucu ters sirada
     * verir. Kopya deseni, ayna motoru paylasan diger zincirlerin
     * bozulmasini onler.
     */
    #[\Override]
    public function reversed(): ?iterable
    {
        return $this->reversedViaClone();
    }

    #endregion chain
}
