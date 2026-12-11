<?php
declare(strict_types=1);

namespace Gek\Collections\Tests\Enumerables;

use ArrayIterator;
use ArrayObject;
use Error;
use Exception;
use Gek\Collections\ArrayList;
use Gek\Collections\Contracts\CollectionInterface;
use Gek\Collections\Dictionary;
use Gek\Collections\Enumerables\Contracts\AsEnumerableInterface;
use Gek\Collections\Enumerables\Contracts\EnumerableInterface;
use Gek\Collections\Enumerables\Enumerable;
use Gek\Collections\Enumerables\Iterators\RangeIterator;
use Gek\Collections\Exceptions\NotSupportedException;
use Gek\Collections\HashSet;
use Gek\Collections\LinkedList;
use Gek\Collections\OrderedDictionary;
use Gek\Collections\OrderedSet;
use Gek\Collections\PriorityQueue;
use Gek\Collections\Queue;
use Gek\Collections\SortedDictionary;
use Gek\Collections\SortedSet;
use Gek\Collections\Stack;
use Generator;
use JsonSerializable;
use LogicException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Throwable;

/**
 * F.27-G6c-3c — Madde 4.12 yeniden-tuketim regresyon semsiye testi.
 *
 * HEDEF: Hedef modelin bel kemigi olan kurali kilitlemek —
 *   "$iterable'in KENDISI saklanir; her tuketim toIterator()/yield from
 *    ile taze uretir; rewindable zincir yapisal olarak gelir."
 *
 * Kapsam matrisi:
 *   - Kaynak tipi: dizi, Iterator (ArrayIterator), IteratorAggregate
 *     (ArrayObject), Closure-factory, ham Generator, koleksiyonlar
 *     (10 tip asEnumerable).
 *   - Islem: cift tuketim (foreach 2x), count()+foreach kalibi,
 *     ic ice tuketim (nested), iki taze getIterator() bagimsizligi.
 *   - Zincirli varyant: where/select zinciri ustunde ayni testler.
 *
 * Beklentiler g6c3c_behavior_probe.php ile OLULDU (madde 85: varsayim
 * yazma, olc):
 *   - Yeniden-uretilebilir kaynaklar (dizi/IA/Iterator/Closure-factory/
 *     koleksiyon): 2x tuketim ayni icerigi uretir.
 *   - Ham Generator KAYNAKTA ikinci tuketim: Error (yield from'un kendi
 *     kapi komsusu — "Generator passed to yield from was aborted...").
 *   - Zincir USTUNDE ham generator ikinci tuketim: Exception
 *     ("Cannot traverse an already closed generator" — motorlar foreach
 *     ile gezdigi icin farkli kapidan gelir).
 *   - Tip paritesi kilitlenir, MESAJ kilitlenmez (madde 83; G6c-3b-6'da
 *     mesaj kaymasi olculdu, tip paritesi korundu).
 *   - count() countable kaynakta akisi tuketmez; ham generator'da tuketir.
 *   - Ic ice tuketim (4.12 kalbi): 3x3=9.
 *   - Iki taze iterator bagimsiz ilerler.
 *
 * CacheContractTest yalniz cache() yuzeyini kapsiyordu; bu dosya
 * ENUMERABLE'IN GENELINI kapsar. Uc bolum daha: asEnumerable donus tipi
 * kilidi (K1-A, G6c-3c envanteri) + serilestirme muhafizlari keisif
 * kilidi (madde 3.3, F.24 discover kalibi).
  * @requires extension intl
 */
final class ReconsumeContractTest extends TestCase
{
    #region yardimcilar

    /**
     * Akisi foreach ile tuketir, [key, value] ciftleri dondurur.
     *
     * @return list<array{0: mixed, 1: mixed}>
     */
    private static function drain(EnumerableInterface $e): array
    {
        $o = [];
        foreach ($e as $k => $v) {
            $o[] = [$k, $v];
        }
        return $o;
    }

    /**
     * Throw beklenen vaka: exception SINIFINI dondurur (mesaj degil —
     * madde 83: mesaj kayabilir, tip paritesi onemli).
     */
    private static function catchType(callable $fn): string
    {
        try {
            $fn();
            return '<THROW-BEKLENDI-OLUSMADI>';
        } catch (Throwable $e) {
            return $e::class;
        }
    }

    /**
     * Ham (henuz tuketilmemis) tek-kullanimlik generator uretir.
     */
    private static function freshGenerator(int ...$values): Generator
    {
        foreach ($values as $v) {
            yield $v;
        }
    }

    #endregion yardimcilar

    #region 1) Kaynak-tipli cift tuketim: yeniden-uretilebilir

    public function testArraySourceDoubleConsumptionParity(): void
    {
        $e = new Enumerable([1, 2, 3]);
        self::assertSame(self::drain($e), self::drain($e));
    }

    public function testIteratorSourceDoubleConsumptionParity(): void
    {
        $e = new Enumerable(new ArrayIterator([1, 2, 3]));
        self::assertSame(self::drain($e), self::drain($e));
    }

    public function testIteratorAggregateSourceDoubleConsumptionParity(): void
    {
        $e = new Enumerable(new ArrayObject([1, 2, 3]));
        self::assertSame(self::drain($e), self::drain($e));
    }

    public function testClosureFactoryDoubleConsumptionParity(): void
    {
        $calls = 0;
        $e = new Enumerable(static function () use (&$calls): Generator {
            $calls++;
            yield 1;
            yield 2;
        });
        $a = self::drain($e);
        $b = self::drain($e);
        self::assertSame($a, $b, 'Closure-factory 2x ayni icerigi uretmeli.');
        self::assertSame(2, $calls, 'Factory her tuketimde YENIDEN cagrilir (madde 4.12).');
    }

    public function testEmptyArrayDoubleConsumption(): void
    {
        $e = new Enumerable([]);
        self::assertSame([], self::drain($e));
        self::assertSame([], self::drain($e));
    }

    #endregion 1) Kaynak-tipli cift tuketim

    #region 2) Ham Generator: tek-tuketim throw paritesi

    public function testRawGeneratorSecondConsumptionThrowsError(): void
    {
        $e = new Enumerable(self::freshGenerator(1, 2));
        self::assertSame([[0, 1], [1, 2]], self::drain($e));

        // Kaynak ham generator: ikinci tuketim yield from kapidan Error verir
        // (probe vaka 5/9 olcumu).
        self::assertSame(
            Error::class,
            self::catchType(static function () use ($e): void {
                self::drain($e);
            }),
            'Ham generator ikinci tuketimi Error atmali (tip paritesi kilidi).'
        );
    }

    public function testRawGeneratorCountThenForeachThrowsError(): void
    {
        $e = new Enumerable(self::freshGenerator(1, 2));
        // Sayim kisayolu yok (generator Countable degil) → count() tam gezer
        // ve generatoru tuketir (probe vaka 6).
        self::assertSame(2, $e->count());

        self::assertSame(
            Error::class,
            self::catchType(static function () use ($e): void {
                self::drain($e);
            }),
            'count() ile tuketilmis ham generator foreach\'i Error atmali.'
        );
    }

    public function testEmptyGeneratorSecondConsumptionThrowsError(): void
    {
        // Bos generator da kapali duruma duser — "sessiz bos" DEGIL (probe
        // vaka 9; Faz C/60 emsali: bos koleksiyon her sozlesmenin kirilma
        // noktasi).
        $e = new Enumerable(self::freshGenerator());
        self::assertSame([], self::drain($e));

        self::assertSame(
            Error::class,
            self::catchType(static function () use ($e): void {
                self::drain($e);
            }),
            'Bos generator ikinci tuketimi de Error atmali.'
        );
    }

    #endregion 2) Ham Generator throw paritesi

    #region 3) count() akisi tuketmez (countable kaynak)

    public function testCountDoesNotConsumeArraySource(): void
    {
        $e = new Enumerable([1, 2, 3]);
        self::assertSame(3, $e->count());
        self::assertSame([[0, 1], [1, 2], [2, 3]], self::drain($e));
        self::assertSame(3, $e->count());
        self::assertSame([[0, 1], [1, 2], [2, 3]], self::drain($e));
    }

    #endregion 3) count() tuketmez

    #region 4) Ic ice tuketim (4.12 kalbi)

    public function testNestedIterationArraySource(): void
    {
        $e = new Enumerable([1, 2, 3]);
        $n = 0;
        foreach ($e as $a) {
            foreach ($e as $b) {
                $n++;
            }
        }
        self::assertSame(9, $n, 'Ic ice tuketim 3x3=9 uretmeli (madde 4.12).');
    }

    public function testNestedIterationChainSource(): void
    {
        $e = (new Enumerable([1, 2, 3, 4]))->where(static fn(int $v): bool => $v > 1);
        $n = 0;
        foreach ($e as $a) {
            foreach ($e as $b) {
                $n++;
            }
        }
        self::assertSame(9, $n, 'Zincir ustunde ic ice tuketim 3x3=9 (where 3 oge).');
    }

    #endregion 4) Ic ice tuketim

    #region 5) Iki taze iterator bagimsizligi

    public function testTwoFreshIteratorsAreIndependent(): void
    {
        $e = new Enumerable([10, 20, 30]);
        $i1 = $e->getIterator();
        $i2 = $e->getIterator();
        $i1->rewind();
        $i2->rewind();
        self::assertSame(10, $i1->current());
        $i1->next();
        self::assertSame(10, $i2->current(), 'i2, i1 ilerlemesinden etkilenmemeli.');
        $i2->next();
        self::assertTrue($i1->valid());
        self::assertTrue($i2->valid());
        self::assertSame(20, $i1->current());
        self::assertSame(20, $i2->current());
    }

    #endregion 5) Iki taze iterator

    #region 6) Zincir ustunde cift tuketim

    public function testChainOverArrayDoubleConsumption(): void
    {
        $e = (new Enumerable([1, 2, 3, 4]))
            ->where(static fn(int $v): bool => $v > 1)
            ->select(static fn(int $v): int => $v * 10);
        self::assertSame(self::drain($e), self::drain($e));
    }

    public function testChainOverClosureFactoryDoubleConsumption(): void
    {
        $e = (new Enumerable(static function (): Generator {
            yield 1;
            yield 2;
            yield 3;
        }))->where(static fn(int $v): bool => $v > 1);
        self::assertSame(self::drain($e), self::drain($e));
    }

    public function testChainOverRawGeneratorSecondConsumptionThrowsException(): void
    {
        $gen = self::freshGenerator(1, 2, 3);
        $e = (new Enumerable($gen))->where(static fn(int $v): bool => $v > 1);
        // WhereIterator anahtar KORUR: generator 0=>1,1=>2,2=>3 uretir,
        // eleme sonrasi 1=>2, 2=>3 kalir.
        self::assertSame([[1, 2], [2, 3]], self::drain($e));

        // Zincir ustunde farkli kapidan gelir: motorlar foreach ile gezdigi
        // icin "already closed generator" Exception'i (probe vaka 13;
        // G6c-3b-6 CachedIterator parite olcumuyle ayni kapı).
        self::assertSame(
            Exception::class,
            self::catchType(static function () use ($e): void {
                self::drain($e);
            }),
            'Zincir ustunde ham generator ikinci tuketimi Exception atmali.'
        );
    }

    #endregion 6) Zincir ustunde

    #region 7) Koleksiyon asEnumerable cift tuketim (10 tip)

    /**
     * @return iterable<string, array{0: CollectionInterface<mixed>, 1: string}>
     */
    public static function collectionProvider(): iterable
    {
        yield 'ArrayList' => [new ArrayList([1, 2, 3]), 'ArrayList'];

        yield 'Dictionary' => [(static function (): Dictionary {
            $d = new Dictionary();
            $d->addKeyValue('a', 1);
            $d->addKeyValue('b', 2);
            return $d;
        })(), 'Dictionary'];

        yield 'HashSet' => [new HashSet([1, 2, 3]), 'HashSet'];
        yield 'LinkedList' => [new LinkedList(['x', 'y', 'z']), 'LinkedList'];

        yield 'OrderedDictionary' => [(static function (): OrderedDictionary {
            $d = new OrderedDictionary();
            $d->addKeyValue('b', 2);
            $d->addKeyValue('a', 1);
            return $d;
        })(), 'OrderedDictionary'];

        yield 'OrderedSet' => [new OrderedSet(['b', 'a', 'c']), 'OrderedSet'];
        yield 'Queue' => [new Queue(['ilk', 'orta', 'son']), 'Queue'];

        yield 'SortedDictionary' => [(static function (): SortedDictionary {
            $d = new SortedDictionary();
            $d->addKeyValue('b', 2);
            $d->addKeyValue('a', 1);
            return $d;
        })(), 'SortedDictionary'];

        yield 'SortedSet' => [new SortedSet([3, 1, 2]), 'SortedSet'];

        yield 'Stack' => [(static function (): Stack {
            $s = new Stack();
            $s->push(1);
            $s->push(2);
            return $s;
        })(), 'Stack'];
    }

    /**
     * Her koleksiyonun asEnumerable() akisi cift tuketime dayanikli olmali
     * (koleksiyon IteratorAggregate; her getIterator() taze uretir — F.22
     * E-2 kalibi).
     *
     * @dataProvider collectionProvider
     */
    public function testCollectionAsEnumerableDoubleConsumption(CollectionInterface $coll, string $name): void
    {
        $e = $coll->asEnumerable();
        $first = self::drain($e);
        $second = self::drain($e);
        self::assertSame(
            $first,
            $second,
            "{$name}: asEnumerable() cift tuketim paritesi kirildi."
        );
        self::assertNotEmpty($first, "{$name}: bos akis parite kaniti olamaz.");
    }

    /**
     * Koleksiyon asEnumerable zincirli cift tuketim (select gecidi).
     *
     * @dataProvider collectionProvider
     */
    public function testCollectionAsEnumerableChainDoubleConsumption(CollectionInterface $coll, string $name): void
    {
        $e = $coll->asEnumerable()->select(static fn(mixed $v): mixed => $v);
        self::assertSame(
            self::drain($e),
            self::drain($e),
            "{$name}: zincirli asEnumerable cift tuketim paritesi kirildi."
        );
    }

    #endregion 7) Koleksiyon asEnumerable

    #region 8) asEnumerable donus tipi kilidi (G6c-3c envanteri — K1-A karari)

    /**
     * K1-A karari (kullanici onayi 17.11): asEnumerable native donus tipi
     * TUM uygulayicilarda EnumerableInterface'dir; somut sinif BILGISI
     * docblock'da yasar (@return Enumerable<TValue> — PHPStan icin).
     * Kovaryant somut daraltma YASAK (13/13 parite; arayuz sozlesme
     * kaynagi).
     *
     * Keisif deseni (F.24 discoverConcreteCollectionTypes emsali):
     * AsEnumerableInterface uygulayicilari src/ agacindan reflection ile
     * bulunur — yeni uygulayici eklenince otomatik kapsama girer.
     */
    public function testAsEnumerableNativeReturnTypeIsInterfaceEverywhere(): void
    {
        $implementors = self::discoverAsEnumerableImplementors();
        // Envanter tabani (g6c3c_envanter.php olcumu; F.28-G1'de guncellendi):
        // 11 koleksiyon (PriorityQueue eklendi) + Grouping + RangeIterator = 13.
        self::assertCount(
            13,
            $implementors,
            'AsEnumerableInterface uygulayici sayisi degisti — envanteri guncelle '
            . '(G6c-3c kilidi): ' . implode(', ', $implementors)
        );

        foreach ($implementors as $fqcn) {
            $ref = new ReflectionClass($fqcn);
            $method = $ref->getMethod('asEnumerable');
            $returnType = (string) $method->getReturnType();

            self::assertSame(
                EnumerableInterface::class,
                $returnType,
                "{$fqcn}::asEnumerable() native donus tipi EnumerableInterface olmali "
                . '(K1-A; somut sinif bilgisi docblock\'a aittir). Bulunan: ' . $returnType
            );
        }
    }

    /**
     * Runtime paritesi: her uygulayici gercekten somut Enumerable uretir
     * (arayuz bildirimi + somut uretim ayni anda dogrulanir — madde 21:
     * PHPDoc davranis yaratmaz, runtime ayri kanit ister) ve her cagri
     * TAZE ornek dondurur (durum paylasimi yok).
     *
     * @dataProvider asEnumerableProvider
     */
    public function testAsEnumerableProducesFreshConcreteEnumerable(AsEnumerableInterface $source, string $name): void
    {
        $first = $source->asEnumerable();
        $second = $source->asEnumerable();

        self::assertInstanceOf(Enumerable::class, $first, "{$name}: somut Enumerable uretmeli.");
        self::assertInstanceOf(
            EnumerableInterface::class,
            $first,
            "{$name}: arayuz sozlesmesi kirildi."
        );
        self::assertNotSame(
            $first,
            $second,
            "{$name}: her cagri TAZE ornek uretmeli (durum paylasimi yok)."
        );
    }

    /**
     * @return iterable<string, array{0: AsEnumerableInterface, 1: string}>
     */
    public static function asEnumerableProvider(): iterable
    {
        /** @var array<string, callable(): AsEnumerableInterface> $factories */
        $factories = [
            'ArrayList' => static fn(): ArrayList => new ArrayList([1, 2]),
            'Dictionary' => static function (): Dictionary {
                $d = new Dictionary();
                $d->addKeyValue('a', 1);
                return $d;
            },
            'HashSet' => static fn(): HashSet => new HashSet([1, 2]),
            'LinkedList' => static fn(): LinkedList => new LinkedList(['x', 'y']),
            'OrderedDictionary' => static function (): OrderedDictionary {
                $d = new OrderedDictionary();
                $d->addKeyValue('a', 1);
                return $d;
            },
            'OrderedSet' => static fn(): OrderedSet => new OrderedSet(['a', 'b']),
            'PriorityQueue' => static fn(): PriorityQueue => new PriorityQueue([['a', 2], ['b', 1]]),
            'Queue' => static fn(): Queue => new Queue(['a', 'b']),
            'SortedDictionary' => static function (): SortedDictionary {
                $d = new SortedDictionary();
                $d->addKeyValue('a', 1);
                return $d;
            },
            'SortedSet' => static fn(): SortedSet => new SortedSet([1, 2]),
            'Stack' => static function (): Stack {
                $s = new Stack();
                $s->push(1);
                $s->push(2);
                return $s;
            },
            'Grouping' => static function (): AsEnumerableInterface {
                // Grouping public ctor almaz — gercek ornek groupBy
                // motorundan alinir (ilk grup).
                $e = (new ArrayList([1, 2, 3]))->asEnumerable()
                    ->groupBy(static fn(int $v): int => $v % 2);
                foreach ($e as $g) {
                    return $g;
                }
                throw new LogicException('Grouping uretilemedi (groupBy bos dondu).');
            },
            'RangeIterator' => static fn(): RangeIterator => new RangeIterator(1, 5),
        ];

        foreach ($factories as $name => $factory) {
            yield $name => [$factory(), $name];
        }
    }

    #endregion 8) asEnumerable donus tipi kilidi

    #region 9) Serilestirme muhafizlari keisif kilidi (madde 3.3)

    /**
     * Enumerable sinifinin kendisi muhafizlari KENDI bildirimiyle tasir
     * (F.24 kalibi: "sinifin kendi bildirimi olmali, miras yetmez").
     */
    public function testEnumerableDeclaresSerializationGuards(): void
    {
        $ref = new ReflectionClass(Enumerable::class);

        self::assertTrue(
            $ref->hasMethod('__serialize'),
            'Enumerable::__serialize() tanimli olmali (madde 3.3).'
        );
        self::assertTrue(
            $ref->hasMethod('jsonSerialize'),
            'Enumerable::jsonSerialize() tanimli olmali (madde 3.3).'
        );
        self::assertTrue(
            $ref->implementsInterface(JsonSerializable::class),
            'Enumerable JsonSerializable uygulamali (madde 3.3).'
        );
        self::assertSame(
            Enumerable::class,
            $ref->getMethod('__serialize')->getDeclaringClass()->getName(),
            '__serialize Enumerable\'in KENDI bildirimi olmali.'
        );
        self::assertSame(
            Enumerable::class,
            $ref->getMethod('jsonSerialize')->getDeclaringClass()->getName(),
            'jsonSerialize Enumerable\'in KENDI bildirimi olmali.'
        );
    }

    /**
     * Keisif kilidi (F.24 discoverConcreteCollectionTypes emsali):
     * src/Enumerables altindaki HER somut Enumerable alt sinifi
     * serialize/json_encode reddini SURDURMELI — yeni alt sinif otomatik
     * kapsama girer; muhafiz override edilip sessizlestirilirse kirmizi.
     */
    public function testAllEnumerableSubclassesRejectSerialization(): void
    {
        $subclasses = self::discoverEnumerableSubclasses();
        self::assertNotEmpty($subclasses, 'En az OrderedEnumerable bulunmali.');

        foreach ($subclasses as $fqcn) {
            $instance = self::instantiateForSerializationTest($fqcn);
            if ($instance === null) {
                continue; // cozulemez ctor — atla (keisif yine de sayar)
            }

            self::assertSame(
                NotSupportedException::class,
                self::catchType(static function () use ($instance): void {
                    serialize($instance);
                }),
                "{$fqcn}: serialize() NotSupportedException atmali (madde 3.3)."
            );
            self::assertSame(
                NotSupportedException::class,
                self::catchType(static function () use ($instance): void {
                    json_encode($instance);
                }),
                "{$fqcn}: json_encode() NotSupportedException atmali (madde 3.3)."
            );
        }
    }

    /**
     * src/Enumerables/ altinda `extends Enumerable` olan somut siniflari
     * dosya-taramasiyla bulur (F.24 keisif kalibi).
     *
     * @return list<class-string>
     */
    private static function discoverEnumerableSubclasses(): array
    {
        $dir = dirname(__DIR__, 2) . '/src/Enumerables';
        $found = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            if (!preg_match('/^class\s+(\w+)\s+extends\s+Enumerable\b/m', $content, $m)) {
                continue;
            }
            preg_match('/^namespace\s+([^;]+);/m', $content, $ns);
            if (!isset($ns[1])) {
                continue;
            }
            $fqcn = trim($ns[1]) . '\\' . $m[1];
            if (class_exists($fqcn) && !(new ReflectionClass($fqcn))->isAbstract()) {
                $found[] = $fqcn;
            }
        }

        sort($found);

        return $found;
    }

    /**
     * src/ agacinda AsEnumerableInterface uygulayicilarini bulur
     * (reflection ile — arayuzu DOLAYLI devralanlar da dahil; F.24
     * discover kalibinin arayuz-uygulayici varyanti).
     *
     * @return list<class-string>
     */
    private static function discoverAsEnumerableImplementors(): array
    {
        $srcDir = dirname(__DIR__, 2) . '/src';
        $found = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($srcDir, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($srcDir) + 1));
            $fqcn = 'Gek\\Collections\\' . str_replace('/', '\\', substr($rel, 0, -4));
            if (!class_exists($fqcn)) {
                continue;
            }
            $ref = new ReflectionClass($fqcn);
            if ($ref->isAbstract() || $ref->isInterface()) {
                continue;
            }
            if ($ref->implementsInterface(AsEnumerableInterface::class)) {
                $found[] = $fqcn;
            }
        }

        sort($found);

        return $found;
    }

    /**
     * Test ornegi olusturur; ctor parametreleri cozulemezse null (atla).
     */
    private static function instantiateForSerializationTest(string $fqcn): ?object
    {
        try {
            $ref = new ReflectionClass($fqcn);
            $ctor = $ref->getConstructor();
            if ($ctor === null) {
                return $ref->newInstance();
            }
            $args = [];
            foreach ($ctor->getParameters() as $p) {
                if ($p->isOptional()) {
                    break;
                }
                $type = $p->getType();
                $typeName = $type === null ? '' : (string) $type;
                if (str_contains($typeName, 'iterable') || str_contains($typeName, 'Closure')) {
                    $args[] = [1, 2, 3];
                } elseif ($type !== null && $type->allowsNull()) {
                    $args[] = null;
                } else {
                    return null;
                }
            }
            return $ref->newInstanceArgs($args);
        } catch (Throwable) {
            return null;
        }
    }

    #endregion 9) Serilestirme muhafizlari
}
