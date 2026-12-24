<?php

declare(strict_types=1);

namespace Gek\Collections\Utils;

use DateTime;
use Gek\Collections\Exceptions\InvalidArgumentException;
use Gek\Collections\Exceptions\InvalidOperationException;
use Transliterator;

/**
 * String utilities: case conversion, search, encoding detection/conversion,
 * and case-folding equality for string values.
 *
 * F.8 (2026-10-03) rebuild: the old utility surface (formatting, base64,
 * unicode escaping with `eval`) was removed; what remains is exactly what
 * the library core (Comparer, StringIterator, OfTypeIterator, hash/equality
 * layer) needs for multibyte, multilingual strings.
 *
 * Encoding policy:
 * - The library core operates on UTF-8. `toUtf8()` / `detectEncoding()`
 *   normalize unknown-provenance data (BOM, ISO-8859-9, windows-1254).
 * - Methods take an explicit `?string $encoding`; null means "use the
 *   platform default" (UTF-8 on all supported PHP 8.2 builds).
 *
 * Language/culture:
 * - Case methods take `?string $language` (BCP-47 tag: 'tr', 'de', ...).
 *   When given, a Transliterator (ext-intl) is used so that e.g. 'I' -> 'ı'
 *   under 'tr'. When null, mb_* rules apply (language-neutral folding).
 * - `caseInsensitiveEquals()` is a language-aware case-fold used for
 *   EQUALITY decisions (dictionary/set keys); see StringEqualityComparer.
 *   It is intentionally NOT an ordering rule (Collator decides ordering).
 *
 * @api
 */
class Str
{

    #region constants

    /**
     * Format parser start character.
     */
    private const FORMAT_START_CHAR = '{';

    /**
     * Format parser end character.
     */
    private const FORMAT_END_CHAR = '}';

    /**
     * Default DateTime format used by format().
     */
    private const FORMAT_DATE_TIME_FORMAT = 'Y-m-d H:i:s';

    private const CASE_UPPER = MB_CASE_UPPER;

    private const CASE_LOWER = MB_CASE_LOWER;

    private const CASE_TITLE = MB_CASE_TITLE;

    /**
     * BOM signatures, checked before any encoding candidate.
     * Order matters: 4-byte BOMs before the 2-byte ones that share a prefix
     * (UTF-32LE starts with the UTF-16LE BOM bytes).
     *
     * @var array<string, string> bom bytes => encoding name
     */
    private const BOM_SIGNATURES = [
        "\xEF\xBB\xBF" => 'UTF-8',
        "\xFF\xFE\x00\x00" => 'UTF-32LE',
        "\x00\x00\xFE\xFF" => 'UTF-32BE',
        "\xFF\xFE" => 'UTF-16LE',
        "\xFE\xFF" => 'UTF-16BE',
    ];

    /**
     * Default candidate encodings for unknown-provenance input.
     * Candidates are tried IN ORDER; the first one whose mb_check_encoding
     * passes wins. Single-byte encodings accept ANY byte sequence, so the
     * list is a priority order, not a guarantee — callers who need stricter
     * detection should pass their own candidate list.
     *
     * @var list<string>
     */
    private const DEFAULT_CANDIDATE_ENCODINGS = ['UTF-8', 'ISO-8859-9', 'windows-1254'];

    #endregion constants

    #region fields

    /**
     * Cached Transliterator instances, keyed by "<language>-<Operation>".
     *
     * @var array<string, Transliterator|null>
     */
    private static array $transliteratorCache = [];

    #endregion fields

    #region format

    /**
     * Substitutes `{n}` placeholders in $format with the given params.
     *
     * Supported values: scalars, arrays ("[array]"), objects (DateTime
     * formatted with an optional "n:FORMAT" specifier, __toString, or
     * "[ClassName]"). `{{` / `}}` produce a literal brace.
     *
     * @param string $format Template containing {0}, {1}, ... placeholders
     * @param mixed ...$params Positional values (or a single array)
     * @return string
     * @api
     */
    public static function format(string $format, ...$params): string
    {
        $res = '';
        $last_therm = '';
        $prev_char = '';
        $therm_flag = false;
        $sChar = self::FORMAT_START_CHAR;
        $eChar = self::FORMAT_END_CHAR;
        $repeatEndCharCount = 0;

        if (count($params) == 1 && is_array($params[0])) {
            $params = $params[0];
        }

        for ($i = 0; $i < strlen($format); $i++) {
            $cur_char = $format[$i];

            if ($cur_char === $sChar) {
                if ($therm_flag === true) {
                    $therm_flag = false;
                    if ($prev_char === $sChar) {
                        $res .= $sChar;
                    }
                    $last_therm = '';
                } else {
                    $therm_flag = true;
                    $last_therm .= $cur_char;
                }

            } elseif ($cur_char === $eChar) {
                if ($therm_flag === true) {
                    $last_therm .= $cur_char;
                    $num = str_replace(array($sChar, $eChar), '', $last_therm);
                    $argFormat = null;
                    if (false !== $indexOf = self::indexOf($num, ":")) {
                        $argFormat = mb_substr($num, $indexOf + 1);
                        $num = mb_substr($num, 0, $indexOf);
                    }
                    if (is_numeric($num) && $num < count($params)) {
                        $val = $params[intval($num)];
                        if (is_bool($val)) {
                            $val = $val ? 'true' : 'false';
                        } elseif (is_array($val)) {
                            $val = '[array]';
                        } elseif (is_object($val)) {
                            if ($val instanceof DateTime) {
                                if ($argFormat !== null) {
                                    $val = $val->format($argFormat);
                                } else {
                                    $val = $val->format(self::FORMAT_DATE_TIME_FORMAT);
                                }
                            } elseif (method_exists($val, '__toString')) {
                                $val = (string)$val;
                            } else {
                                $val = '[' . get_class($val) . ']';
                            }
                        }
                        $res .= $val;
                    }
                    $last_therm = '';
                    $therm_flag = false;
                } elseif ($prev_char === $eChar) {
                    if ($repeatEndCharCount == 0) {
                        $res .= $eChar;
                        $repeatEndCharCount++;
                    } else {
                        $repeatEndCharCount = 0;
                    }

                }
            } else {
                if ($therm_flag === true) {
                    $last_therm .= $cur_char;
                } else {
                    $res .= $cur_char;
                }
            }
            $prev_char = $cur_char;
        }
        return $res;
    }

    #endregion format

    #region case conversion

    /**
     * Lowercases $str.
     *
     * With $language, a culture-aware Transliterator is used (e.g. under
     * 'tr', 'I' becomes 'ı', not 'i'). Without it, mb_convert_case rules
     * (language-neutral) apply.
     *
     * @param string $str Input
     * @param string|null $encoding Encoding of $str (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag ('tr', 'de', ...) for culture-aware folding
     * @return string
     * @api
     */
    public static function toLowerCase(string $str, ?string $encoding = null, ?string $language = null): string
    {
        return self::convertCase($str, self::CASE_LOWER, $encoding, $language);
    }

    /**
     * Uppercases $str.
     *
     * With $language, a culture-aware Transliterator is used (e.g. under
     * 'tr', 'i' becomes 'İ' — the uppercase of dotted i).
     *
     * @param string $str Input
     * @param string|null $encoding Encoding of $str (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag ('tr', 'de', ...) for culture-aware folding
     * @return string
     * @api
     */
    public static function toUpperCase(string $str, ?string $encoding = null, ?string $language = null): string
    {
        return self::convertCase($str, self::CASE_UPPER, $encoding, $language);
    }

    /**
     * Title-cases $str (first letter of each word).
     *
     * @param string $str Input
     * @param string|null $encoding Encoding of $str (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag ('tr', 'de', ...) for culture-aware folding
     * @return string
     * @api
     */
    public static function toTitleCase(string $str, ?string $encoding = null, ?string $language = null): string
    {
        return self::convertCase($str, self::CASE_TITLE, $encoding, $language);
    }

    /**
     * Uppercases the first character, leaves the rest untouched.
     *
     * @param string $str Input
     * @param string|null $encoding Encoding of $str (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag for culture-aware folding of the first char
     * @return string
     * @api
     */
    public static function ucFirst(string $str, ?string $encoding = null, ?string $language = null): string
    {
        if (empty(trim($str))) {
            return $str;
        }
        if ($encoding === null && $language == null) {
            return ucfirst($str);
        }
        $firstChar = mb_substr($str, 0, 1);
        $firstChar = self::toUpperCase($firstChar, $encoding, $language);
        $otherChars = mb_substr($str, 1);
        if ($encoding !== null) {
            $otherChars = self::convertEncoding($otherChars, $encoding);
        }
        return $firstChar . $otherChars;
    }

    /**
     * Lowercases the first character, leaves the rest untouched.
     *
     * @param string $str Input
     * @param string|null $encoding Encoding of $str (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag for culture-aware folding of the first char
     * @return string
     * @api
     */
    public static function lcFirst(string $str, ?string $encoding = null, ?string $language = null): string
    {
        if (empty(trim($str))) {
            return $str;
        }
        if ($encoding === null && $language == null) {
            return lcfirst($str);
        }
        $firstChar = mb_substr($str, 0, 1);
        $firstChar = self::toLowerCase($firstChar, $encoding, $language);
        $otherChars = mb_substr($str, 1);
        if ($encoding !== null) {
            $otherChars = self::convertEncoding($otherChars, $encoding);
        }
        return $firstChar . $otherChars;
    }

    #endregion case conversion

    #region search

    /**
     * Case-insensitive (optionally culture-aware) string equality.
     *
     * This is the fold used by equality comparers for STRING values
     * (dictionary/set keys). It is NOT an ordering rule — ordering
     * belongs to Collator (Comparer::culture()).
     *
     * - $language = null: mb_strtolower on both sides (language-neutral,
     *   platform Unicode case mapping). 'I' == 'i'; 'ı' is distinct from 'i';
     *   'İ' lowercases to 'i' + combining dot, so it stays distinct too.
     * - $language given: culture-aware (Transliterator) lower fold; on
     *   mismatch a culture-aware upper fold is tried as well (decides the
     *   German 'ß' == 'SS' case). Result under 'tr' — identical to .NET's
     *   Turkish culture-aware case-insensitive comparison:
     *     'I' == 'ı'  (both lowercase to 'ı')
     *     'İ' == 'i'  (both lowercase to 'i')
     *     'I' != 'i'  (different case pair)
     *     'İ' != 'ı'  (different case pair)
     *
     * @param string $a Left
     * @param string $b Right
     * @param string|null $language BCP-47 tag ('tr', 'de', ...); null = neutral fold
     * @return bool
     * @api
     */
    public static function caseInsensitiveEquals(string $a, string $b, ?string $language = null): bool
    {
        if ($a === $b) {
            return true;
        }
        if ($language === null) {
            return mb_strtolower($a) === mb_strtolower($b);
        }
        $lower = self::getTransliterator($language, 'Lower');
        if ($lower === null) {
            return false;
        }
        if ($lower->transliterate($a) === $lower->transliterate($b)) {
            return true;
        }
        // Uppercase path: decides cases where the lower fold differs but
        // the upper forms agree (e.g. de: 'ß' -> 'SS').
        $upper = self::getTransliterator($language, 'Upper');
        if ($upper === null) {
            return false;
        }
        return $upper->transliterate($a) === $upper->transliterate($b);
    }

    /**
     * True if $haystack starts with $needle.
     *
     * @param string $haystack Haystack
     * @param string|null $needle Needle (null = false)
     * @param bool $ignoreCaseSensitive Ignore case (culture-aware when $language given)
     * @param string|null $encoding Encoding (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag for case folding
     * @return bool
     * @api
     */
    public static function startsWith(string $haystack, ?string $needle, bool $ignoreCaseSensitive = false, ?string $encoding = null, ?string $language = null): bool
    {
        if ($needle === null) {
            return false;
        }
        $length = static::len($needle, $encoding);
        if ($length == 0) {
            return false;
        }
        $opr1 = !empty($encoding) ?
            mb_substr($haystack, 0, $length, $encoding) :
            mb_substr($haystack, 0, $length);
        return static::equals($opr1, $needle, $ignoreCaseSensitive, true, $encoding, $language);
    }

    /**
     * True if $haystack ends with $needle.
     *
     * @param string $haystack Haystack
     * @param string|null $needle Needle (null = false)
     * @param bool $ignoreCaseSensitive Ignore case (culture-aware when $language given)
     * @param string|null $encoding Encoding (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag for case folding
     * @return bool
     * @api
     */
    public static function endsWith(string $haystack, ?string $needle, bool $ignoreCaseSensitive = false, ?string $encoding = null, ?string $language = null): bool
    {
        if ($needle === null) {
            return false;
        }
        $length = static::len($needle, $encoding);
        if ($length == 0) {
            return false;
        }
        $opr1 = !empty($encoding) ?
            mb_substr($haystack, -$length, null, $encoding) :
            mb_substr($haystack, -$length);
        return static::equals($opr1, $needle, $ignoreCaseSensitive, true, $encoding, $language);
    }

    /**
     * True if $haystack contains $needle.
     *
     * @param string $haystack Haystack
     * @param string|null $needle Needle (null = false)
     * @param bool $ignoreCaseSensitive Ignore case (culture-aware when $language given)
     * @param string|null $encoding Encoding (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag for case folding
     * @return bool
     * @api
     */
    public static function contains(string $haystack, ?string $needle, bool $ignoreCaseSensitive = false, ?string $encoding = null, ?string $language = null): bool
    {
        if ($needle === null) {
            return false;
        }

        if (static::len($needle, $encoding) == 0) {
            return false;
        }

        if ($ignoreCaseSensitive) {
            $haystack = static::toLowerCase($haystack, $encoding, $language);
            $needle = static::toLowerCase($needle, $encoding, $language);
        }

        $pos = mb_strpos($haystack, $needle, 0, $encoding);
        return $pos !== false;
    }

    /**
     * Number of occurrences of $needle in $haystack.
     *
     * @param string $haystack Haystack
     * @param string|null $needle Needle (null = 0)
     * @param bool $ignoreCaseSensitive Ignore case (culture-aware when $language given)
     * @param string|null $encoding Encoding (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag for case folding
     * @return int
     * @api
     */
    public static function containsCount(string $haystack, ?string $needle, bool $ignoreCaseSensitive = false, ?string $encoding = null, ?string $language = null): int
    {
        if ($needle === null) {
            return 0;
        }
        if (empty($encoding)) {
            $encoding = static::getDefaultEncoding();
        }

        if (static::len($needle, $encoding) == 0) {
            return 0;
        }

        if ($ignoreCaseSensitive) {
            $haystack = static::toLowerCase($haystack, $encoding, $language);
            $needle = static::toLowerCase($needle, $encoding, $language);
        }

        return mb_substr_count($haystack, $needle, $encoding);
    }

    /**
     * Index of the first occurrence of $needle, false when absent.
     *
     * @param string $haystack Haystack
     * @param string $needle Needle
     * @param bool $ignoreCaseSensitive Ignore case (culture-aware when $language given)
     * @param string|null $encoding Encoding (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag for case folding
     * @return false|int
     * @api
     */
    public static function indexOf(string $haystack, string $needle, bool $ignoreCaseSensitive = false, ?string $encoding = null, ?string $language = null)
    {
        if ($ignoreCaseSensitive) {
            $haystack = static::toLowerCase($haystack, $encoding, $language);
            $needle = static::toLowerCase($needle, $encoding, $language);
            return !empty($encoding) ?
                mb_stripos($haystack, $needle, 0, $encoding) :
                mb_stripos($haystack, $needle);
        }
        return !empty($encoding) ?
            mb_strpos($haystack, $needle, 0, $encoding) :
            mb_strpos($haystack, $needle);
    }

    /**
     * Index of the last occurrence of $needle, false when absent.
     *
     * @param string $haystack Haystack
     * @param string $needle Needle
     * @param bool $ignoreCaseSensitive Ignore case (culture-aware when $language given)
     * @param string|null $encoding Encoding (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag for case folding
     * @return false|int
     * @api
     */
    public static function lastIndexOf(string $haystack, string $needle, bool $ignoreCaseSensitive = false, ?string $encoding = null, ?string $language = null): int|false
    {
        if ($ignoreCaseSensitive) {
            $haystack = static::toLowerCase($haystack, $encoding, $language);
            $needle = static::toLowerCase($needle, $encoding, $language);
            return !empty($encoding) ?
                mb_strripos($haystack, $needle, 0, $encoding) :
                mb_strripos($haystack, $needle);
        }
        return !empty($encoding) ?
            mb_strrpos($haystack, $needle, 0, $encoding) :
            mb_strrpos($haystack, $needle);
    }

    /**
     * Number of characters (not bytes) in $str.
     *
     * @param string $str Input
     * @param string|null $encoding Encoding (null = platform default, UTF-8)
     * @return int
     * @api
     */
    public static function len(string $str, ?string $encoding = null): int
    {
        return mb_strlen($str, $encoding);
    }

    /**
     * String equality with optional culture-aware case insensitivity.
     *
     * Without $ignoreCaseSensitive this is a byte comparison (strcmp) —
     * the ordinal string equality used as the baseline of the equality
     * comparer family.
     *
     * @param mixed $str1 Left
     * @param mixed $str2 Right
     * @param bool $ignoreCaseSensitive Ignore case (culture-aware when $language given)
     * @param bool $strictMode Strict null/empty semantics
     * @param string|null $encoding Encoding (null = platform default, UTF-8)
     * @param string|null $language BCP-47 tag for case folding
     * @return bool
     * @api
     */
    public static function equals($str1, $str2, bool $ignoreCaseSensitive = false, bool $strictMode = false, ?string $encoding = null, ?string $language = null): bool
    {

        if (empty($str1) || empty($str2)) {
            if ($strictMode) {
                if ($str1 === null && $str2 === null) {
                    return true;
                }
                if ($str1 === '' && $str2 === '') {
                    return true;
                }
                return false;
            } else {
                if (empty($str1) && empty($str2)) {
                    return true;
                } else {
                    return false;
                }
            }
        }

        if ($strictMode && (false == is_string($str1) || false == is_string($str2))) {
            if (is_string($str1) || is_string($str2)) {
                return false;
            }
            /** @var mixed $str1 */
            /** @var mixed $str2 */
            return $str1 === $str2;
        }

        $opr1 = $ignoreCaseSensitive ?
            static::toLowerCase($str1, $encoding, $language) :
            $str1;
        $opr2 = $ignoreCaseSensitive ?
            static::toLowerCase($str2, $encoding, $language) :
            $str2;

        return strcmp($opr1, $opr2) === 0;
    }

    #endregion search

    #region chars

    /**
     * Splits $str into its characters (grapheme-free, code points),
     * correctly handling multibyte sequences.
     *
     * Single C-level `mb_str_split` call: O(n). Used by StringIterator
     * (Enumerable::wrap("...")) and OfTypeIterator::parseType().
     * The input is VALIDATED first: `mb_str_split` silently emits U+FFFD
     * replacement characters for invalid byte sequences, so a clean
     * exception is thrown instead of corrupt data flowing downstream.
     *
     * @param string $str Input
     * @param string $encoding Encoding of $str (default UTF-8)
     * @return list<string>
     * @throws InvalidArgumentException When $str is not valid $encoding
     * @api
     */
    public static function chars(string $str, string $encoding = 'UTF-8'): array
    {
        if (!mb_check_encoding($str, $encoding)) {
            throw new InvalidArgumentException(
                sprintf("Input is not valid '%s' encoding.", $encoding),
                argumentName: 'str'
            );
        }
        // Validation above (mb_check_encoding) guarantees mb_str_split
        // succeeds — no failure branch needed here.
        return mb_str_split($str, 1, $encoding);
    }

    #endregion chars

    #region encoding

    /**
     * `mb_convert_encoding()` icin tip-guvenli sinir (string girdi yuizesi).
     *
     * NEDEN VAR: fonksiyonun PHP 8.5'teki bildirim tipi `array|string|false`
     * (olculdu — ReflectionFunction). Dizi de kabul ettigi icin boyle; string
     * verildiginde `false` dondurdugunu hicbir kosulda uretemedim (olculdu:
     * bos string, gecersiz hedef/kaynak kodlamasi, null kaynak — gecersiz
     * kodlama ValueError firlatiyor, false degil). Yani bu dal pratikte olu.
     *
     * Ama cagri noktalarinda `: string` donus tipine `string|false` sizdigi
     * icin statik analiz (level 8) her `toUtf8` return satirinda hata
     * veriyordu. Seccenekler: (a) bastirma/`is_string` ile oldugu yerde
     * daraltmak — uc kopya, her yeni cagri noktasinda unutulur; (b) tek
     * noktada sarmalamak — secilen bu. `false` gercekten sizarsa sessiz
     * bos string yerine kaynagi belli bir exception alinir.
     *
     * @throws InvalidOperationException mb_convert_encoding beklenmedik tipte
     *                                    deger dondururse (pratikte olu dal)
     */
    private static function convertEncoding(string $str, string $toEncoding, ?string $fromEncoding = null): string
    {
        $result = $fromEncoding === null
            ? mb_convert_encoding($str, $toEncoding)
            : mb_convert_encoding($str, $toEncoding, $fromEncoding);

        if (!is_string($result)) {
            throw new InvalidOperationException(
                sprintf(
                    'mb_convert_encoding() returned %s instead of string (to=%s, from=%s).',
                    get_debug_type($result),
                    $toEncoding,
                    var_export($fromEncoding, true)
                )
            );
        }

        return $result;
    }

    /**
     * Converts $str to UTF-8.
     *
     * - With $fromEncoding: the input is VALIDATED against that encoding
     *   first (clean exception instead of mojibake), then converted.
     * - Without it (unknown provenance): BOM signatures are checked first,
     *   then the default candidate list (UTF-8, ISO-8859-9, windows-1254)
     *   in order; the BOM (when present) is stripped from the result.
     *
     * @param string $str Input in $fromEncoding (or unknown encoding)
     * @param string|null $fromEncoding Source encoding (null = detect)
     * @return string UTF-8
     * @throws InvalidArgumentException When $fromEncoding is given and the
     *                                  input is invalid in it, or no default
     *                                  candidate matches (detection failure).
     * @api
     */
    public static function toUtf8(string $str, ?string $fromEncoding = null): string
    {
        if ($fromEncoding !== null) {
            if (!mb_check_encoding($str, $fromEncoding)) {
                throw new InvalidArgumentException(
                    sprintf("Input is not valid '%s' encoding.", $fromEncoding),
                    argumentName: 'str'
                );
            }
            return $fromEncoding === 'UTF-8'
                ? $str
                : self::convertEncoding($str, 'UTF-8', $fromEncoding);
        }

        // Unknown provenance: BOM first (a BOM'd stream is NOT "valid
        // single-byte" data — the BOM bytes must win over candidates).
        foreach (self::BOM_SIGNATURES as $bom => $bomEncoding) {
            if (strncmp($str, $bom, strlen($bom)) === 0) {
                $stripped = substr($str, strlen($bom));
                return $bomEncoding === 'UTF-8'
                    ? $stripped
                    : self::convertEncoding($stripped, 'UTF-8', $bomEncoding);
            }
        }

        $detected = self::detectEncoding($str);
        return $detected === 'UTF-8'
            ? $str
            : self::convertEncoding($str, 'UTF-8', $detected);
    }

    /**
     * Detects the encoding of $str by trying candidate encodings IN ORDER.
     *
     * Uses `mb_check_encoding` (structural validity), NOT
     `mb_detect_encoding` (heuristic, known false positives): the first
     * candidate that structurally accepts the byte sequence wins.
     *
     * Note: single-byte encodings accept ANY byte sequence, so when both
     * UTF-8 and a single-byte candidate are listed, only genuinely
     * malformed UTF-8 falls through to the single-byte one.
     *
     * @param string $str Input
     * @param list<string>|null $candidates Ordered candidates (null = default list:
     *                                       UTF-8, ISO-8859-9, windows-1254)
     * @return string The winning encoding name
     * @throws InvalidArgumentException When no candidate matches
     * @api
     */
    public static function detectEncoding(string $str, ?array $candidates = null): string
    {
        if ($candidates === null) {
            $candidates = self::DEFAULT_CANDIDATE_ENCODINGS;
        }
        foreach ($candidates as $encoding) {
            if (mb_check_encoding($str, $encoding)) {
                return $encoding;
            }
        }
        throw new InvalidArgumentException(
            sprintf("No candidate encoding (%s) matches the input bytes.", implode(', ', $candidates)),
            argumentName: 'str'
        );
    }

    #endregion encoding

    #region static utils

    /**
     * Internal encoding used when callers pass null (platform default).
     *
     * @return string e.g. "UTF-8"
     * @api
     */
    protected static function getDefaultEncoding(): string
    {
        return mb_internal_encoding();
    }

    /**
     * Case conversion with optional culture-aware Transliterator.
     *
     * Culture path: input is normalized to UTF-8 first (Transliterator
     * requires UTF-8), converted, then converted back to $encoding.
     *
     * @param string $str Input
     * @param int $mode MB_CASE_UPPER | MB_CASE_LOWER | MB_CASE_TITLE
     * @param string|null $encoding Encoding of $str (null = platform default)
     * @param string|null $language BCP-47 tag for culture-aware folding
     * @return string
     */
    private static function convertCase(string $str, int $mode, ?string $encoding = null, ?string $language = null): string
    {
        if (empty($str)) {
            return $str;
        }
        if ($language !== null) {
            $operation = match ($mode) {
                self::CASE_LOWER => 'Lower',
                self::CASE_UPPER => 'Upper',
                self::CASE_TITLE => 'Title',
                default => throw new InvalidArgumentException('Unknown case mode.', argumentName: 'mode'),
            };
            $transliterator = self::getTransliterator($language, $operation);
            if ($transliterator !== null) {
                $work = ($encoding === null || $encoding === 'UTF-8')
                    ? $str
                    : self::convertEncoding($str, 'UTF-8', $encoding);
                // transliterate()'in bildirim tipi yok (string|false gorunur);
                // false = donusum kurali uygulanamadi, mevcut kod zaten
                // mb_convert_case fallback'ine duser. Bu dal bilincli.
                $result = $transliterator->transliterate($work);
                if (is_string($result)) {
                    if ($encoding !== null && $encoding !== 'UTF-8') {
                        $result = self::convertEncoding($result, $encoding, 'UTF-8');
                    }
                    return $result;
                }
            }
        }
        if ($encoding === null) {
            $encoding = mb_detect_encoding($str);
            $encoding = ($encoding === false) ? null : $encoding;
        }
        return mb_convert_case($str, $mode, $encoding);
    }

    /**
     * Cached Transliterator lookup (language + operation).
     *
     * @param string $language BCP-47 tag ('tr', 'de', ...)
     * @param string $operation 'Lower' | 'Upper' | 'Title'
     * @return Transliterator|null null when no rule set exists for the locale
     * @internal
     */
    private static function getTransliterator(string $language, string $operation): ?Transliterator
    {
        // F.30 (DECISIONS 8): Transliterator is ICU-backed. Without intl we
        // return null so the caller falls back to mb_convert_case — culture-
        // aware case folding degrades to the language-neutral fold instead of
        // fataling. This is the documented fallback, NOT culture-aware
        // ORDERING (which has no fallback and throws; see Comparer).
        if (!IntlSupport::available()) {
            return null;
        }

        $key = $language . '-' . $operation;
        if (!array_key_exists($key, self::$transliteratorCache)) {
            $t = Transliterator::create($language . '-' . $operation)
                ?: Transliterator::create('Any-' . $operation);
            self::$transliteratorCache[$key] = $t instanceof Transliterator ? $t : null;
        }
        return self::$transliteratorCache[$key];
    }

    #endregion static utils

}
