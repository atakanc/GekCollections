<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\Collections;

use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\HashSet;
use Gek\Collections\LinkedList;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\OrderedSet;
use Gek\Collections\Queue;
use Gek\Collections\SortedDictionary;
use Gek\Collections\SortedSet;
use Gek\Collections\Stack;
use ReflectionClass;

use function array_keys;
use function is_array;
use function is_int;
use function is_string;
use function sort;
use function strlen;

/**
 * F.24 — Sozlesme testleri icin ortak destek (tip envanteri + dedektorler).
 *
 * @internal Yalniz tests/ icinde kullanilir; public yuzey degildir.
 *
 * Neden tek kaynak: SerializationContractTest ve JsonSerializableContractTest
 * AYNI 10 tip uzerinden ayni semsiye mantigini yurur. Tip listesi burada
 * tanimlidir; `discoverConcreteCollectionTypes()` src/ agacini tarayarak
 * listede OLMAYAN yeni bir koleksiyon sinifini KIRMIZIYA dusurur (DECISIONS
 * madde 9.12'nin asil derdi: "test olsaydi hic biriktirilmezdi" — DECISIONS
 * satir 961).
 */
final class CollectionContractSupport
{
    /**
     * Sozlesme listesi: kullanan test sayisi sabit 10 tip (F.20 ile envanter
     * kapandi; yeni tip ancak bu listeye eklenerek semsiye testin kapsamina girer).
     */
    public const CONTRACT_TYPES = [
        'ArrayList',
        'Dictionary',
        'HashSet',
        'LinkedList',
        'OrderedDictionary',
        'OrderedSet',
        'Queue',
        'SortedDictionary',
        'SortedSet',
        'Stack',
    ];

    /**
     * Payload'da serbest olan anahtarlar: v (surum, madde 3.6), d (veri),
     * c (ozel karsilastirici, madde 3.9). Baska hicbir anahtar OLAMAZ.
     */
    public const ALLOWED_PAYLOAD_KEYS = ['v', 'd', 'c'];

    /**
     * Dolu ornek uretecleri — her tipin KENDI erisim sirasiyla anlamli veri.
     *
     * @return array<string, callable(): CollectionInterface>
     */
    public static function factories(): array
    {
        return [
            'ArrayList' => static fn(): ArrayList => new ArrayList([1, 2, 'üç']),
            'Dictionary' => static function (): Dictionary {
                $d = new Dictionary();
                $d->addKeyValue('a', 1);
                $d->addKeyValue('b', 2);

                return $d;
            },
            'HashSet' => static fn(): HashSet => new HashSet([1, 2, 3]),
            'LinkedList' => static fn(): LinkedList => new LinkedList(['x', 'y', 'z']),
            'OrderedDictionary' => static function (): OrderedDictionary {
                $d = new OrderedDictionary();
                $d->addKeyValue('b', 2);
                $d->addKeyValue('a', 1);

                return $d;
            },
            'OrderedSet' => static fn(): OrderedSet => new OrderedSet(['b', 'a', 'b', 'c']),
            'Queue' => static fn(): Queue => new Queue(['ilk', 'orta', 'son']),
            'SortedDictionary' => static function (): SortedDictionary {
                $d = new SortedDictionary();
                $d->addKeyValue('b', 2);
                $d->addKeyValue('a', 1);

                return $d;
            },
            'SortedSet' => static fn(): SortedSet => new SortedSet([3, 1, 2, 1]),
            'Stack' => static function (): Stack {
                $s = new Stack();
                $s->push(1);
                $s->push(2);

                return $s;
            },
        ];
    }

    /**
     * Bos ornek uretecleri — bos koleksiyon her sozlesmenin kirilma noktasi.
     *
     * @return array<string, callable(): CollectionInterface>
     */
    public static function emptyFactories(): array
    {
        return [
            'ArrayList' => static fn(): ArrayList => new ArrayList(),
            'Dictionary' => static fn(): Dictionary => new Dictionary(),
            'HashSet' => static fn(): HashSet => new HashSet(),
            'LinkedList' => static fn(): LinkedList => new LinkedList(),
            'OrderedDictionary' => static fn(): OrderedDictionary => new OrderedDictionary(),
            'OrderedSet' => static fn(): OrderedSet => new OrderedSet(),
            'Queue' => static fn(): Queue => new Queue(),
            'SortedDictionary' => static fn(): SortedDictionary => new SortedDictionary(),
            'SortedSet' => static fn(): SortedSet => new SortedSet(),
            'Stack' => static fn(): Stack => new Stack(),
        ];
    }

    /**
     * src/ kok dizinini tarar: CollectionInterface uygulayan SOMUT siniflar.
     *
     * @return list<string> kisa sinif adlari (sirali)
     */
    public static function discoverConcreteCollectionTypes(): array
    {
        $srcDir = dirname(__DIR__, 2) . '/src';
        $found = [];

        foreach (new \DirectoryIterator($srcDir) as $entry) {
            if ($entry->isDot() || $entry->getExtension() !== 'php') {
                continue;
            }

            $fqcn = 'Gek\\Collections\\' . $entry->getBasename('.php');
            if (!class_exists($fqcn)) {
                continue;
            }

            $ref = new ReflectionClass($fqcn);
            if ($ref->isAbstract() || !$ref->implementsInterface(CollectionInterface::class)) {
                continue;
            }

            $found[] = $ref->getShortName();
        }

        sort($found);

        return $found;
    }

    /**
     * DECISIONS madde 9.12 kirmizi kosullari — payload/json agacinda:
     *   1) `_` ile basan anahtar (ic property sizintisi),
     *   2) 15+ haneli sayisal anahtar (hash sizintisi, madde 3.4).
     *
     * @return list<string> bos dizi = TEMIZ; her eleman bir ihlal tarifi
     */
    public static function scanKeysForLeaks(mixed $data, string $path = '$', int $depth = 0): array
    {
        if (!is_array($data) || $depth > 16) {
            return [];
        }

        $leaks = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && isset($key[0]) && $key[0] === '_') {
                $leaks[] = "'_' ile baslayan anahtar: {$path}/{$key}";
            }

            if (is_int($key) && strlen((string) $key) >= 15) {
                $leaks[] = "15+ haneli sayisal anahtar (hash sizintisi): {$path}/{$key}";
            }

            if (is_array($value)) {
                $childPath = $path . (is_int($key) ? "[{$key}]" : "->{$key}");
                $leaks = [...$leaks, ...self::scanKeysForLeaks($value, $childPath, $depth + 1)];
            }
        }

        return $leaks;
    }

    /**
     * Madde 3.6 + 3.8 ihlali olan payload'lar (surum/veri alani bozuk).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function corruptPayloads(): array
    {
        return [
            'bos payload' => [],
            'v yok' => ['d' => []],
            'd yok' => ['v' => 1],
            'v bilinmeyen surum' => ['v' => 99, 'd' => []],
            'v dizi-degil' => ['v' => 'bir', 'd' => []],
            'd dizi-degil' => ['v' => 1, 'd' => 'abc'],
        ];
    }

    /**
     * dataProvider: "tip => factory anahtari" ciftleri.
     *
     * @return iterable<string, array{0: string}>
     */
    public static function typeProvider(): iterable
    {
        foreach (self::CONTRACT_TYPES as $type) {
            yield $type => [$type];
        }
    }

    /**
     * Payload anahtarlarinin okunabilir listesi (hata mesajlarinda tek kaynak).
     *
     * @param array<array-key, mixed> $payload
     */
    public static function payloadKeyNames(array $payload): string
    {
        $names = [];
        foreach (array_keys($payload) as $key) {
            $names[] = is_int($key) ? "[{$key}]" : (string) $key;
        }

        return implode(', ', $names);
    }
}
