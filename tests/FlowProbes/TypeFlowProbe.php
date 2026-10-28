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
     * CONDITIONAL @return muhafizi (includeKey=false).
     *
     * `firstOrNull()` cagrisinda `$includeKey` varsayilan false; PHPStan
     * `($includeKey is true ? KVP : TValue)` kosullu donusunu `int` olarak
     * cozmeli. Eger imza `TValue|KeyValuePair|null` union'una geri duserse
     * `condMathFlow` `$v + 1` satirinda "Binary operation" hatasi patlar ve
     * akis 2. yon assert'iyle kirilir.
     */
    public function condNoKeyFlow(): void
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstOrNull();
        if ($v !== null) {
            // @flow-expect ghostCondNoKey
            $v->ghostCondNoKey();
        }
    }

    /**
     * CONDITIONAL @return muhafizi (includeKey=true).
     *
     * `$includeKey=true` iken donus saf `KeyValuePair` olmali; degerine
     * `getValue()` ile erisilir. ghost cagrisi `KeyValuePair` uzerinde
     * yakalanmali.
     */
    public function condWithKeyFlow(): int
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstOrNull(null, true);
        if ($v === null) {
            return 0;
        }
        // @flow-expect ghostCondWithKey
        $v->ghostCondWithKey();

        // `getValue()` KVP metodu — burasi hata VERMEMELI (2. yon assert
        // beklenmeyen hatayi yakalar).
        $inner = $v->getValue();

        return is_int($inner) ? $inner : 0;
    }

    /**
     * CONDITIONAL pozitif-akisa kanit: includeKey=false iken sonuc saf `int`;
     * `$v + 1` TEMIZ olmali. Union'a donersen "Binary operation ... results in
     * an error" hatasi burada patlar.
     */
    public function condMathFlow(): int
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstOrNull();

        return $v === null ? 0 : $v + 1;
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
     * OR-DEFAULT (F.4-2): includeKey=true iken donus `KeyValuePair` olmali
     * (G4 conditionali + TDefault birlikte).
     */
    public function orDefaultKeyFlow(): void
    {
        $v = (new ArrayList([1, 2, 3]))->asEnumerable()->firstOrDefault(0, null, true);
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
}
