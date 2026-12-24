<?php

declare(strict_types=1);

namespace Gek\Collections;

use Collator;
use Gek\Collections\Contracts\EqualityComparerInterface;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Utils\HashEngine;
use Gek\Collections\Utils\IntlSupport;
use Locale;

/**
 * String-specific equality comparer with three modes.
 *
 * Mode consistency guarantee:
 *   equalsObjects(a, b) === true  ⟹  getHashCodeObject(a) === getHashCodeObject(b)
 *
 * This is the fundamental hash/equality contract required by Dictionary,
 * HashSet, and all hash-based collections.
 *
 * Modes:
 * - ordinal:          strict `===` on strings (byte-level). Hash matches
 *                     ReferenceEqualityComparer for string values.
 * - ordinalIgnoreCase: mb_strtolower fold (language-neutral). 'I' == 'i';
 *                     'ı' is distinct. Hash = hash of the lower-folded form.
 * - cultureAware:     ICU Collator at SECONDARY strength (case-insensitive,
 *                     diacritic-sensitive). Under 'tr', 'isik' == 'ISIK'.
 *                     Hash = hash of the Collator sort key (guarantees
 *                     Collator-equal strings produce identical hashes).
 *
 * Usage:
 *   new Dictionary($source, StringEqualityComparer::ordinalIgnoreCase());
 *   new HashSet($items, StringEqualityComparer::cultureAware('tr'));
 *
 * @api
 */
class StringEqualityComparer extends EqualityComparer
{

    private const MODE_ORDINAL          = 0;
    private const MODE_ORDINAL_IC       = 1;
    private const MODE_CULTURE          = 2;

    private int $mode;
    private ?string $locale;

    /** @internal */
    private ?Collator $collator;

    #region ctor

    private function __construct(int $mode, ?string $locale = null)
    {
        $this->mode   = $mode;
        $this->locale = $locale;
        $this->collator = null;

        if ($mode === self::MODE_CULTURE) {
            // culture-aware equality is ICU-backed. The constructor is
            // private and the only MODE_CULTURE entry point is cultureAware(),
            // so an eager guard here is enough — ordinal()/ordinalIgnoreCase()
            // never touch intl.
            //
            // Guard eager, Collator LAZY (ayni bolus: Comparer::__construct +
            // Comparer::collator). Eager guard "culture etiketi ICU var diye
            // bir soz vermedir" sozlesmesini korur; lazy kurulum ise
            // __unserialize'in intl'siz makinede de calismasini saglar.
            IntlSupport::requireIntl('Culture-aware string equality');
        }
    }

    #endregion ctor

    #region factory methods

    /**
     * Strict byte-level string equality (`===`).
     *
     * @return self
     * @api
     */
    public static function ordinal(): self
    {
        return new self(self::MODE_ORDINAL);
    }

    /**
     * Language-neutral case-insensitive equality (mb_strtolower fold).
     *
     * 'I' == 'i'; 'ı' is distinct from both. Suitable for ASCII/Latin-1
     * content where Turkish İ/ı rules do not apply.
     *
     * @return self
     * @api
     */
    public static function ordinalIgnoreCase(): self
    {
        return new self(self::MODE_ORDINAL_IC);
    }

    /**
     * Culture-aware (ICU) case-insensitive equality.
     *
     * Uses the ICU Collator at SECONDARY strength. Under 'tr', the Turkish
     * dotted/dotless-I rules apply: 'isik' == 'ISIK'. The hash is derived
     * from the Collator sort key, guaranteeing that Collator-equal strings
     * always produce the same hash (the hash/equality consistency contract).
     *
     * @param string|null $locale BCP-47 tag ('tr', 'de', ...); null = platform default
     * @return self
     * @api
     */
    public static function cultureAware(?string $locale = null): self
    {
        return new self(self::MODE_CULTURE, $locale);
    }

    #endregion factory methods

    #region EqualityComparerInterface

    /**
     * @param mixed $x
     * @param mixed $y
     * @return bool
     */
    #[\Override]
    public function equalsObjects(mixed $x, mixed $y): bool
    {
        if ($x === $y) {
            return true;
        }
        // Non-string values: fall back to strict comparison.
        if (!is_string($x) || !is_string($y)) {
            return false;
        }

        return match ($this->mode) {
            self::MODE_ORDINAL      => $x === $y,
            self::MODE_ORDINAL_IC   => mb_strtolower($x) === mb_strtolower($y),
            self::MODE_CULTURE      => IntlSupport::collatorCompare($this->collator(), $x, $y) === 0,
            default                 => throw new \LogicException('Unknown StringEqualityComparer mode.'),
        };
    }

    /**
     * @param mixed $obj
     * @return int
     */
    #[\Override]
    public function getHashCodeObject(mixed $obj): int
    {
        if (!is_string($obj)) {
            // Non-strings: delegate to the standard hash (consistent with
            // ReferenceEqualityComparer for non-string values —
            // identity hizli yollari dahil: int = deger, object =
            // spl_object_id). Inline kopya DEGIL: oncesi inline
            // ifadede int tip-hash XOR'u kaldi (42 -> typeHash^42) ve
            // Default'in identity yoluyla tutarsizlasti.
            return EqualityComparer::Default()->getHashCodeObject($obj);
        }

        // hash uretimi HashEngine::hashString'e baglandi —
        // ordinal modun hash'i Reference'in string hash'iyle BIREBIR ayni
        // (karsilikli delegasyon sozlesmesi). 63-bit maske KALKTI: HashEngine
        // tam aralik int donerur; maske 0 ile PHP_INT_MIN'i ayni slot'a
        // dusuruyordu (yapısal cakisma, probe Q4).
        return match ($this->mode) {
            // Raw byte hash — same as ReferenceEqualityComparer for strings.
            self::MODE_ORDINAL =>
                HashEngine::hashString($obj),

            // Hash of the lower-folded form: equal strings → equal hashes.
            self::MODE_ORDINAL_IC =>
                HashEngine::hashString(mb_strtolower($obj)),

            // Hash of the Collator sort key: Collator-equal strings produce
            // byte-identical sort keys, hence identical hashes.
            self::MODE_CULTURE =>
                HashEngine::hashString(IntlSupport::collatorSortKey($this->collator(), $obj)),
            default =>
                throw new \LogicException('Unknown StringEqualityComparer mode.'),
        };
    }

    /**
     * @param mixed $x
     * @param mixed $y
     * @return bool
     */
    #[\Override]
    public function __invoke(mixed $x, mixed $y): bool
    {
        return $this->equalsObjects($x, $y);
    }

    #endregion EqualityComparerInterface

    #region EqualityComparer (identity)

    /**
     * Two StringEqualityComparer instances are considered equal when they
     * use the same mode and (for cultureAware) the same locale.
     *
     * @param mixed $other
     * @return bool
     */
    #[\Override]
    public function equals(mixed $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }
        if ($this->mode !== $other->mode) {
            return false;
        }
        if ($this->mode === self::MODE_CULTURE) {
            return ($this->locale ?? Locale::getDefault())
                 === ($other->locale ?? Locale::getDefault());
        }
        return true;
    }

    #region Serialization

    /**
     * The Collator is not serializable, so the payload carries only the
     * mode + (for MODE_CULTURE only) the RESOLVED locale tag; the Collator
     * is built lazily on wake (same pattern:
     * Comparer::__serialize/__unserialize).
     *
     * Gelistirici anlatti (Türkçe): Collator serileştirilemez bir nesnedir,
     * bu yüzden payload yalnızca mode + (yalnizca MODE_CULTURE icin)
     * COZUMLENMIS locale etiketi tasir; Collator uyanista tembel kurulur.
     *
     * Locale'nin COZUMLENMIS hali yazilir, null degil: null "kurulum
     * anindaki platform varsayilani" demektir. Ham null yazilsaydi, bir
     * makinede 'tr' varsayilaniyla yazilmis payload baska bir makinede 'de'
     * varsayilaniyla uyanirdi ve sort-key hash'leri sessizce farkli olurdu —
     * hash/equality sozlesmesi makine degisince kiriliradi.
     *
     * Locale yalnizca MODE_CULTURE'da yazilir: Locale::getDefault() bir ICU
     * fonksiyonudur, ordinal modlarda cagrilmamali — aksi halde intl'siz bir
     * makinede siradan bir ordinal karsilastiriciyi serilestirmek fatal verir
     *
     * @return array{m: int, c: string|null}
     * @link https://wiki.php.net/rfc/custom_object_serialization
     */
    public function __serialize(): array
    {
        return [
            'm' => $this->mode,
            'c' => $this->mode === self::MODE_CULTURE
                ? ($this->locale ?? Locale::getDefault())
                : null,
        ];
    }

    /**
     * Payload dogrulamasi: mode 0/1/2 + locale null|string; MODE_CULTURE'da
     * locale null OLAMAZ (yukaridaki COZUMLEME garantisi). Disinda
     * InvalidArgumentException. MODE_CULTURE'da Collator burada DEGIL, ilk
     * kullanimda kurulur — boylece intl'li makinede yazilmis payload intl'siz
     * makinede okunabilir; NotSupportedException siralama/esitlik cagrisinda
     * ortaya cikar, unserialize'de degil.
     *
     * @param array<string, mixed> $data
     * @return void
     */
    public function __unserialize(array $data): void
    {
        if (
            !isset($data['m'])
            || !is_int($data['m'])
            || ($data['m'] !== self::MODE_ORDINAL
                && $data['m'] !== self::MODE_ORDINAL_IC
                && $data['m'] !== self::MODE_CULTURE)
            || !array_key_exists('c', $data)
            || ($data['c'] !== null && !is_string($data['c']))
            || ($data['m'] === self::MODE_CULTURE && $data['c'] === null)
        ) {
            throw new InvalidArgumentException(
                'Invalid serialized StringEqualityComparer payload: expected ["m" => int 0..2, "c" => string|null (string when mode is culture)].'
            );
        }
        $this->mode   = $data['m'];
        $this->locale = $data['c'];
        $this->collator = null;
    }

    /**
     * The ICU Collator built lazily for MODE_CULTURE. Ordinal modes never
     * reach this method; that is what keeps ordinal paths intl-free.
     */
    /*
     * Gelistirici anlatti (Türkçe):
     * MODE_CULTURE için tembel kurulan ICU Collator'ı. Ordinal modlar bu
     * metoda hiç ulaşmaz; ordinal yolların intl'den bağımsız olmasının
     * sebebi budur.
     */
    private function collator(): Collator
    {
        if ($this->collator === null) {
            IntlSupport::requireIntl('Culture-aware string equality');
            $this->collator = new Collator($this->locale ?? Locale::getDefault());
            $this->collator->setStrength(Collator::SECONDARY);
        }
        return $this->collator;
    }

    #endregion Serialization

    /**
     * @return int
     */
    #[\Override]
    public function getHashCode(): int
    {
        $tag = match ($this->mode) {
            self::MODE_ORDINAL    => 'ordinal',
            self::MODE_ORDINAL_IC => 'ordinal-ic',
            self::MODE_CULTURE    => 'culture:' . ($this->locale ?? Locale::getDefault()),
            default               => throw new \LogicException('Unknown StringEqualityComparer mode.'),
        };
        return HashEngine::hashString('StringEqualityComparer<' . $tag . '>');
    }

    #endregion EqualityComparer
}
