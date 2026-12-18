# F.16 — `CollectionInterface::containsItem` kaldırıldı

**Durum: KAPALI (2026-10-13, commit `142d894`).** Yayın öncesi programın 2. fazı.
İlk **BC break** fazı — 1.0.0 öncesi yapılabilecek bir kırma, zamanında alındı.

## Kararlar (kullanıcı onaylı, 2026-10-13)

- **K-1 (c seçeneği):** `containsItem` yalnızca `CollectionInterface`'den kalkar.
  `EnumerableInterface::containsItem` **AYRICALIDIR ve korunur.** Gerekçe:
  *"Enumerable ve Collection ayrı şeyler."*
- **K-2:** `CollectionTrait` tamamen ölür (tek metodu `containsItem` idi).
- **K-3:** `ObjectStorageSet` ve `ArrayList`'in kendi implementasyonları kalkar;
  tüm kullanımlar `contains`'e çevrilir. İşi yapan kısım `contains`'te zaten var.

## Uygulama

| Değişiklik | Dosya |
|---|---|
| Arayüzden imza kaldırıldı + gerekçe yorumu eklendi | `Contracts/CollectionInterface.php` |
| Dosya **SİLİNDİ** | `src/Utils/CollectionTrait.php` (38 satır) |
| `use CollectionTrait;` + import kaldırıldı | Dictionary, FixedArrayList, HashSet, LinkedList, ObjectStorageSet, OrderedDictionary, OrderedSet, SortedDictionary, SortedSet, Stack (10 dosya) |
| Kendi `containsItem` bloğu silindi | `src/ArrayList.php` (22 satır) |
| 4 iç çağrı `contains()` | `src/ObjectStorageSet.php` (`isProperSupersetOf`, `isSupersetOf`, `overlaps`, `remove`) |
| 3 `containsItem` çağrısı `contains()` | `tools/benchmark.php` |
| Testler güncellendi | HashSetTest, OrderedSetTest, SortedSetTest, OrderedDictionaryTest, SortedDictionaryTest, ArrayListTest |
| Sözleşme bloğu + 3 performans tablosu | `README.md` |

**Toplam:** 21 dosya, +46 / −153 satır.

## Korunanlar (bilinçli)

- `EnumerableInterface::containsItem` + `Enumerable::containsItem` — LINQ sorgusu.
- `RangeIterator::containsItem` — O(1) aralık optimizasyonu (`start <= v < start+count`),
  comparer verilmezse aritmetik, verilirse `asEnumerable()`'a delege.
- `Dictionary::containsValue($value, ?comparer)` — değer aramanın koleksiyondaki
  meşru karşılığı; `contains` = `containsKey` (anahtar odaklı) sözleşmesi bozulmadı.

## Test stratejisi

- `ArrayListTest::testContainsItemWithComparer` →
  `testEnumerableContainsItemWithComparer` olarak **yeniden yazıldı**; artık
  önerilen yolu ölçüyor: `$list->asEnumerable()->containsItem($v, $ci)`.
  Anonim `EqualityComparerInterface` korundu (case-insensitive str).
- Setlerde (`OrderedSet`, `SortedSet`) `containsItem` ≡ `contains` olduğundan
  `testContainsItemViaTrait` blokları silindi (mevcut `contains` testleri kapsıyor).
- Dictionary'lerde değer aramanın karşılığı `containsValue`; o zaten
  `testContainsValue` ile test ediliyor → `testContainsItemViaTrait` silindi.

## Kapı

```
analyse 0 (level 6, ignoresiz) + flow 22/22
phpunit: 764 test / 150 845 assertion, 0 deprecation
```
(önceki 768 / 150 853 — fark: silinen 4 `containsItem` testi)

## Kalıcı karar

> Koleksiyonlar **tek anlamlı** bir `contains` taşır ve bu, koleksiyonun kendi
> karşılaştırma semantiğini kullanır. Özel/geçici karşılaştırmalı sorgunun evi
> `Enumerable`'dır: `$coll->asEnumerable()->containsItem($v, $comparer)`.

Bu karar `DEVELOPMENT_GUIDELINES.md` hata defteri **madde 10**'un yerine geçer;
madde 55 olarak düzeltme maddesi eklendi (append-only kuralı).
