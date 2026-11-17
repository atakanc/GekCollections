<?php

declare(strict_types=1);

namespace Gek\Collections\Tests\FlowProbes;

use Gek\Collections\ArrayList;
use Gek\Collections\Dictionary;
use Gek\Collections\HashSet;
use Gek\Collections\CollectionType;

/**
 * TIPIK AKISI MUHAFIZI (statik analiz probe'u — ASLA calistirilmaz).
 *
 * Bu dosya yalnizca PHPStan tarafindan analiz edilmek uzere vardir; PHPUnit
 * dosya adi `*Test.php` kalibina uymadigi icin bu sinifi TOPLAMAZ.
 *
 * Icindeki her `ghost...()` cagrisi BILEREK gecersizdir. Amaclari,
 * koleksiyon/Enumerable zincirinde tipin UCA KADAR korundugunu kanitlamaktir.
 *
 * Calisma prensibi (tools/flow-check.php):
 *   - Her beklenen hata satirinin ustune `// @flow-expect <etiket>` yazilir.
 *   - flow-check, PHPStan'i bu dosya uzerinde level 8'de calistirir.
 *   - [1] Her @flow-expect etiketi en az bir hatayla karsilanmali. Karsilanmazsa
 *         -> TIP AKISI COZMUSTUR (ghost artik hata uretmeyecek kadar 'mixed'e
 *            dustu: bir metot argsiz callable/@return'a donmus olabilir).
 *   - [2] Raporlanan HER hata bir @flow-expect ile aciklanabilmeli. Aciklanamazsa
 *         -> ASIRI DARALMA veya beklenmeyen tip kirilmasi vardir.
 *
 * Boylece tip akisini bozan herhangi bir refactor bu muhafi KIRMIZIYA cevirir.
 */
final class TypeFlowProbe
{
    public function sumFlow(): int|float|\GMP
    {
        // @flow-expect ghostSum
        return (new ArrayList([1, 2, 3]))->asEnumerable()
            ->sum(static fn($v) => $v->ghostSum());
    }

    public function whereFlow(): int
    {
        // @flow-expect ghostWhere
        return (new ArrayList([1, 2, 3]))->asEnumerable()
            ->where(static fn($v) => $v->ghostWhere() > 0)
            ->count();
    }

    /** select zinciri: TSelected akisi ikinci halkada korunuyor mu? */
    public function selectChainFlow(): int
    {
        // @flow-expect ghostSelectChain
        return (new ArrayList([1, 2, 3]))->asEnumerable()
            ->select(static fn($v) => $v + 1)
            ->where(static fn($v) => $v->ghostSelectChain() > 0)
            ->count();
    }

    public function anyFlow(): bool
    {
        // @flow-expect ghostAny
        return (new ArrayList([1, 2, 3]))->asEnumerable()
            ->any(static fn($v) => $v->ghostAny() > 0);
    }

    public function allFlow(): bool
    {
        // @flow-expect ghostAll
        return (new ArrayList([1, 2, 3]))->asEnumerable()
            ->all(static fn($v) => $v->ghostAll() > 0);
    }

    public function countCallFlow(): int
    {
        // @flow-expect ghostCountCall
        return (new ArrayList([1, 2, 3]))->asEnumerable()
            ->count(static fn($v) => $v->ghostCountCall() > 0);
    }

    /** orderBy -> thenBy zincirinde tip korunumu. */
    public function orderByChainFlow(): int
    {
        // @flow-expect ghostThenBy
        return (new ArrayList([3, 1, 2]))->asEnumerable()
            ->orderBy(static fn($v) => $v, null)
            ->thenBy(static fn($v) => $v->ghostThenBy())
            ->count();
    }

    /** Terminal toX: toArray -> int dizisi. */
    public function toArrayFlow(): void
    {
        $arr = (new ArrayList([1, 2, 3]))->asEnumerable()->toArray();
        // @flow-expect ghostToArray
        $arr[0]->ghostToArray();
    }

    /**
     * F.25-B toCollection LinkedList dali (toArrayList gocu): daralma
     * LinkedList<TValue> olmali; LinkedList'e ozel addFirst TEMIZ (hata
     * OLMAMALI), ghost YAKALANMALI. Daralma CollectionInterface'e duserse
     * addFirst tanimsiz kalir -> beklenmeyen hata -> 2. yon assert kirilir.
     * (foreach uzerinden kurulan muhafiz SAHTE YESIL verdi: CollectionInterface
     * de TValue deger verdigi icin ghost hata uretmeye devam ediyordu.)
     */
    public function toCollectionLinkedListFlow(): void
    {
        $l = (new ArrayList([1, 2, 3]))->asEnumerable()->toCollection(CollectionType::LinkedList);
        $l->addFirst(9); // LinkedList: TEMIZ (tip dogru)
        // @flow-expect ghostToCollectionLinkedList
        $l->ghostToCollectionLinkedList();
    }

    /**
     * KOLEKSIYON TERMINAL muhafizi (Adim F.1 — CollectionInterface::toArray).
     *
     * Koleksiyonun kendi `toArray()`'i `TValue` akisini tasimali; `TValue`
     * `mixed`'e duserse ghost artik hata uretmez ve muhafi KIRMIZI olur.
     */
    public function collectionToArrayFlow(): void
    {
        $a = (new ArrayList([1, 2, 3]))->toArray();
        // @flow-expect ghostCollToArray
        $a[0]->ghostCollToArray();

        $s = (new HashSet([1, 2, 3]))->toArray();
        // @flow-expect ghostCollSetToArray
        $s[0]->ghostCollSetToArray();
    }

    /**
     * KOLEKSIYON TERMINAL muhafizi — sozluk semasi (F.20d-2a karari).
     *
     * `Dictionary::toArray()` anahtarlari KORUYAMAZ (PHP array anahtari
     * yalnizca int|string tasir); her girdi `array{0: TKey, 1: TValue}`
     * ikilisidir. Dönüs tip `array<array-key, mixed>`'e ya da `TValue`'ye
     * duserse `$pairs[0][1]` uzerindeki ghost yakalanmaz ve muhafi KIRMIZI
     * olur. KVP semasi kaldirildi — `getKey()` artik bu kapida YOK.
     */
    public function dictionaryToArrayFlow(): void
    {
        $pairs = (new Dictionary(['a' => 1, 'b' => 2]))->toArray();
        // @flow-expect ghostDictToArray
        $pairs[0][1]->ghostDictToArray();
    }

    /**
     * NEGATIF: Dictionary::toArray() -> pair[1] (deger) int akisi;
     * `$v + 1` TEMIZ olmali (hata OLMAMALI). Dönüs tipi pair listesi
     * degilse ya da deger mixed'e duserse burada beklenmeyen hata cikar,
     * 2. yon assert muhafi kirar.
     */
    public function cleanDictionaryToArray(): int
    {
        $pairs = (new Dictionary(['a' => 1, 'b' => 2]))->toArray();

        return $pairs[0][1] + 1;
    }

    /** Dictionary deger akisi (getValues generic). */
    public function dictValuesFlow(): int
    {
        $d = new Dictionary(['a' => 1, 'b' => 2]);

        // @flow-expect ghostDictVal
        return $d->getValues()
            ->where(static fn($v) => $v->ghostDictVal() > 0)
            ->count();
    }

    /** Terminal zincir: reverse -> skip -> takeLast -> where. */
    public function terminalChainFlow(): int
    {
        // @flow-expect ghostTerminal
        return (new ArrayList([1, 2, 3, 4, 5]))
            ->asEnumerable()
            ->reverse()
            ->skip(1)
            ->takeLast(3)
            ->where(static fn($v) => $v->ghostTerminal() > 0)
            ->count();
    }

    /**
     * NEGATIF KONTROL (asiri daralma muhafizi).
     *
     * Bu zincir TAMAMEN gecerlidir; HICBIR hata uretmemelidir. Eger biri bir
     * predikata asiri dar tip verirse bu satirlardan biri beklenmeyen hata
     * verir ve flow-check'in 2. yon assert'i ile muhafi kirilir.
     */
    public function cleanChain(): int
    {
        return (new ArrayList([1, 2, 3, 4]))->asEnumerable()
            ->where(static fn($v) => $v > 1)
            ->select(static fn($v) => $v + 1)
            ->append(99)
            ->distinct()
            ->count();
    }

    /** NEGATIF: temiz dictionary deger toplami (hata OLMAMALI). */
    public function cleanDict(): int|float|\GMP
    {
        return (new Dictionary(['a' => 1, 'b' => 2]))->getValues()->sum();
    }

    /**
     * NEGATIF: koleksiyon toArray ciktisi uzerinde aritmetik TEMIZ olmali
     * (asiri daralma ya da tip kirilmasi muhafizi; hata OLMAMALI).
     */
    public function cleanCollectionToArray(): int
    {
        $list = (new ArrayList([1, 2, 3]))->toArray();
        $set  = (new HashSet([4, 5, 6]))->toArray();

        return $list[0] + $set[0];
    }

    /**
     * CONDITIONAL @return muhafizi (F.27-G6a K1: Entry ailesi).
     *
     * `firstEntry()` -> array{0: array-key, 1: TValue}. DEGER ayagi ($v[1])
     * saf `int` olarak cozulmeli; int uzerinde ghost cagrisi hata uretir.
     */
    public function condNoKeyFlow(): void
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstEntry();
        // @flow-expect ghostCondNoKey
        $v[1]->ghostCondNoKey();
    }

    /**
     * CONDITIONAL @return muhafizi (F.27-G6a K1: Entry ailesi, anahtar ayagi).
     *
     * `firstEntry()` anahtar ayagi ($v[0]) `array-key`; uzerinde ghost hata
     * verir. DEGER ayagi ($v[1]) saf int -> is_int gecer (2. yon assert).
     */
    public function condWithKeyFlow(): int
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstEntry();
        // @flow-expect ghostCondWithKey
        $v[0]->ghostCondWithKey();
        $inner = $v[1];

        return is_int($inner) ? $inner : 0;
    }

    /**
     * CONDITIONAL pozitif-akis kaniti (F.27-G6a K1: Entry deger ayagi).
     *
     * `firstEntry()[1]` saf `int`; `$v[1] + 1` TEMIZ olmali.
     */
    public function condMathFlow(): int
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstEntry();

        return $v[1] + 1;
    }

    /**
     * OR-DEFAULT (F.4-2): `firstOrDefault(0)` int kaynaga int default
     * verildiginde donus `int|int = int` olmali (TDefault template'i degeri
     * tasimali; mixed olursa ghost hata uretmez ve muhafi KIRMIZI).
     */
    public function orDefaultIntFlow(): void
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstOrDefault(0);
        // @flow-expect ghostOrDefaultInt
        $v->ghostOrDefaultInt();
    }

    /**
     * OR-DEFAULT (F.4-2): farkli tipteki default (`string`) donuse
     * `TValue|TDefault = int|string` union olarak karismali. Union olursa
     * ghost hata mesajinda `int|string` gorunur; mixed'e duserse mesaj
     * degisir ve etiket eslesmez -> KIRMIZI.
     */
    public function orDefaultUnionFlow(): void
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstOrDefault('x');
        // @flow-expect ghostOrDefaultUnion
        $v->ghostOrDefaultUnion();
    }

    /**
     * OR-DEFAULT (F.27-G6a K1): includeKey kalkti; Entry-default varyanti.
     * `firstEntryOrDefault` -> array; uzerinde ghost hata verir.
     */
    public function orDefaultKeyFlow(): void
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstEntryOrDefault([0, 0]);
        // @flow-expect ghostOrDefaultKey
        $v->ghostOrDefaultKey();
    }

    /**
     * OR-DEFAULT (F.4-2): singleOrDefault + lastOrDefault + elementAtOrDefault
     * ayni TDefault template semasini tasimali.
     */
    public function orDefaultFamilyFlow(): void
    {
        $e = new \Gek\Collections\Enumerables\Enumerable([10, 20, 30]);

        $s = $e->singleOrDefault('s');
        // @flow-expect ghostSingleDefault
        $s->ghostSingleDefault();

        $l = $e->lastOrDefault('l');
        // @flow-expect ghostLastDefault
        $l->ghostLastDefault();

        $x = $e->elementAtOrDefault(99, 'x');
        // @flow-expect ghostElemDefault
        $x->ghostElemDefault();
    }

    /**
     * OR-DEFAULT NEGATIF (F.4-2): ayni tipte default + includeKey=false iken
     * sonuc saf `int` kalmali; `$v + 1` TEMIZ (hata OLMAMALI).
     */
    public function cleanOrDefault(): int
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstOrDefault(0);

        return $v + 1;
    }

    /**
     * F.25-A toCollection conditional return: somut CollectionType::ArrayList
     * cagrisi ArrayList'e daralmali. ListInterface metodu (insert) TEMIZ
     * (hata OLMAMALI); sozluk metodu (addKeyValue) GHOST uretmeli.
     * Daralma mixed'e duserse insert de ghost olur -> beklenmeyen hata -> KIRMIZI.
     */
    public function toCollectionArrayListFlow(): void
    {
        $c = (new ArrayList([1, 2, 3]))->asEnumerable()
            ->toCollection(CollectionType::ArrayList);
        $c->insert(0, 9); // ArrayList: TEMIZ (tip dogru)
        // @flow-expect ghostToCollectionArrayList
        $c->ghostToCollectionArrayList();
    }

    /**
     * F.25-A toCollection Stack dali: push TEMIZ, insert GHOST (Stack
     * ListInterface degil).
     */
    public function toCollectionStackFlow(): void
    {
        $c = (new ArrayList([1, 2, 3]))->asEnumerable()
            ->toCollection(CollectionType::Stack);
        $c->push(9); // Stack: TEMIZ (tip dogru)
        // @flow-expect ghostToCollectionStack
        $c->ghostToCollectionStack();
    }

    /**
     * F.25-A toList: ArrayList'e daralmali; insert TEMIZ, addKeyValue GHOST.
     */
    public function toListFlow(): void
    {
        $l = (new ArrayList([1, 2, 3]))->asEnumerable()->toList();
        $l->insert(0, 9); // ArrayList: TEMIZ (tip dogru)
        // @flow-expect ghostEnumerableToList
        $l->ghostEnumerableToList();
    }

    /**
     * F.27-G6c-2a toHashSet (K1-A formulu): docblock somut HashSet'e daralmali.
     * SetInterface metodu (addSet) TEMIZ; ListInterface metodu (insert) GHOST.
     * Daralma SetInterface'e duserse addSet de ghost olur -> beklenmeyen hata
     * -> KIRMIZI (F.25-A muhafiz kalibi).
     */
    public function toHashSetFlow(): void
    {
        $s = (new ArrayList(['a', 'a', 'b']))->asEnumerable()->toHashSet();
        $s->addSet('c'); // HashSet: TEMIZ (tip dogru)
        // @flow-expect ghostToHashSet
        $s->ghostToHashSet();
    }

    /**
     * F.27-G6c-2a toLookup (K8): LookupInterface'e daralma. contains TEMIZ;
     * olmayan metot GHOST.
     */
    public function toLookupFlow(): void
    {
        $l = (new ArrayList([1, 2, 3]))->asEnumerable()->toLookup(static fn($v) => $v % 2);
        $l->contains(1); // LookupInterface: TEMIZ (tip dogru)
        // @flow-expect ghostToLookup
        $l->ghostToLookup();
    }

    /**
     * F.27-G6c-2c reject (K7): whereFlow kalibi — reject zinciri TValue
     * akisini korumali (tip-koruyan operator). Daralma bozulursa ghost
     * 'mixed'e duser, mesaj kayar -> KIRMIZI.
     */
    public function rejectFlow(): int
    {
        // @flow-expect ghostReject
        return (new ArrayList([1, 2, 3]))->asEnumerable()
            ->reject(static fn($v) => $v->ghostReject() > 0)
            ->count();
    }

    /**
     * F.27-G6c-2c when (K7): dal callable'i akisin KENDISINI alir ve dal ici
     * zincir TValue akisini korumali. Kosul ayaigi da akis uzerinde terminal
     * sorgu yapabilmeli (any ici ghost ayri etiket gerektirmez — ayni mesaj
     * ailesi; ana muhafiz dal ici).
     */
    public function whenFlow(): int
    {
        return (new ArrayList([1, 2, 3]))->asEnumerable()
            ->when(
                static fn($e) => $e->any(),
                // @flow-expect ghostWhen
                static fn($e) => $e->where(static fn($v) => $v->ghostWhen() > 0)
            )
            ->count();
    }

    /**
     * F.27-G6c-2c pipe (K7): @template TResult degeri tasimali. Closure lazy
     * akis dondururse TResult = EnumerableInterface<int] olmali: count()
     * TEMIZ, ghost GHOST. TResult mixed'e duserse ghost hata uretmez ->
     * KIRMIZI (etiket karsilanmaz).
     */
    public function pipeFlow(): int
    {
        $r = (new ArrayList([1, 2, 3]))->asEnumerable()
            ->pipe(static fn($e) => $e->where(static fn($v) => $v > 1));
        $r->count(); // EnumerableInterface: TEMIZ (tip dogru)
        // @flow-expect ghostPipe
        $r->ghostPipe();

        return 1;
    }

    /**
     * F.27-G6c-2c partition (K6): array{0:E,1:E} semasi + destructure tip
     * akisi. Taraf uzerinde where zinciri TEMIZ (EnumerableInterface<int]),
     * ghost GHOST. Semasi duz array'e duserse destructure 'mixed' verir ->
     * KIRMIZI.
     */
    public function partitionFlow(): int
    {
        [$t, $f] = (new ArrayList([1, 2, 3]))->asEnumerable()
            ->partition(static fn($v) => $v > 1);
        $t->where(static fn($v) => $v > 2)->count(); // TEMIZ (tip dogru)
        // @flow-expect ghostPartition
        $t->ghostPartition();

        return $f->count();
    }

    /**
     * F.27-G6c-2c flatten (K5): EnumerableInterface<mixed> dondurur; zincir
     * devam etmeli (count TEMIZ). Deger mixed oldugu icin uye erisimi ghost
     * hata verir; zincirlenebilirlik kalkarsa (return tipi bozulursa) TEMIZ
     * ayak kirilir -> beklenmeyen hata -> KIRMIZI.
     */
    public function flattenFlow(): int
    {
        $f = (new ArrayList([[1, 2], [3]]))->asEnumerable()->flatten();
        $f->count(); // EnumerableInterface: TEMIZ (zincirlenebilir; tip mixed'e
                    // duserse bu satir BEKLENMEYEN hata olur -> KIRMIZI)
        // @flow-expect ghostFlatten
        $f->ghostFlatten();

        return 1;
    }
}