# F.7 — Exceptions fazı

**Durum: KAPALI (commit `b85b0a8`).** Dosya DONMUŞTUR.

## Soru (kullanıcı teşhisi, kod incelemesi)

`src/Exceptions` ailesi yayınlanacak kütüphane için zayıftı:
(a) ~70 atım noktasının neredeyse tamamı Türkçe + typo (`"mim megatif"`,
`"pffset"` ×2, `"vulunamadı"`, `"GUzunluk...$length"`), (b) aynı koşul
farklı sınıflarda atıyordu (API sözleşmesi kırılması), (c)
`GekCollectionsExceptionInterface` üyesiz marker; `getArgumentName()`
sadece 2 sınıfta, (d) `@throws` dokümantasyonu yok, (e)
`tests/Exceptions` yok, (f) README'de Exceptions bölümü yok, (g)
`ArgumentOutOfRangeException` docblock'ı kullanıcıya değil geçmişe
yazılmıştı.

## Kararlar (kullanıcı onaylı, D1-D9)

- **D1:** Tüm istisna mesajları İNGİLİZCE (F.5d standardı). Mesajlar
  sözleşme PARÇASI DEĞİL (README'de yazılı).
- **D2:** Duplicate key → `Dictionary` de `HashTable` gibi
  `GekInvalidArgumentException` (.NET `ArgumentException` sadakati;
  `DictionaryInterface` üzerinde kod tek tipe güvenir).
- **D3:** Null key → `Dictionary::tryInsert` de `GekInvalidArgumentException`
  (aynı dosyadaki `addKeyValue` yoluyla tutarlı).
- **D4:** `add()` KVP-dışı item → ikisi de `GekInvalidArgumentException`.
- **D5:** `GekCollectionsExceptionInterface`'e `getArgumentName():
  ?string` eklendi (marker → API); `GekCollectionsException` taban
  implementasyonu (null), `InvalidArgumentException` override. `catch
  (GekCollectionsExceptionInterface)` = tek "tümünü yakala" kapısı
  (testle kilitli).
- **D6:** argumentName konvansiyonu: DOLARLARI (`'offset'`); tüm
  atımlarda isim + named arg.
- **D7:** `@throws` ekleri (Stack/OrderedEnumerable/ArrayList/
  Dictionary/HashTable...).
- **D8:** `tests/Exceptions/ExceptionContractTest` (10 test):
  hiyerarşi, native `\InvalidArgumentException` bağlantı noktası,
  catch-by-interface, `getArgumentName` homojenliği, gerçek atımlardan
  isim taşıması, D2-D4 semantik kararlarının kilitlenmesi.
- **D9:** `HashTableIterator` ölü kol: `($keyv != getBuckets())` (key vs
  bütün dizisi karşılaştırma; PHP 8'da her zaman false) silindi —
  `$keyv !== null` zaten sentinel kontrolü.

## Kapsam (32 dosya, 394+/140-)

6 Exceptions sınıfı (tam PHPDoc), ArrayList, Dictionary, HashTable,
HashSet, LinkedList, Stack, FixedArrayList, CollectionHelper,
HashHelpers, HashCodeHelper, Enumerable, OrderedEnumerable, CastIterator,
ChunkIterator, Grouping, KvpArrayIterator, Lookup, RangeIterator,
RepeatIterator, ListIterator, HashTableIterator + 3 test dosyası
(Dictionary/ArrayList/ApiContract — D2-D4 + ArrayList checkIndex
`ArgumentOutOfRangeException` geçişi) + README (Exceptions bölümü:
aile diyagramı, yakalama deseni, sözleşme notları; test sayıları).

## Faz sırasında yakalanan ek sorunlar

- `ArrayList::checkIndex` `GekCollectionsException` atıyordu → index/
  offset/count hatası için doğru tip `ArgumentOutOfRangeException`
  (4 test beklentisi değişti).
- `LinkedList` node validasyonları `InvalidOperationException`'a
  `argumentName` gönderiyordu → PHPStan `argument.unknown` (constructor
  parametresi yok) — isim mesaj metnine alındı, named arg kaldırıldı.
- `Enumerable::last()` metodu, çoklu-değişiklik sırasında gövdesi
  kaybedilmişti (yalnızca throw kalıyordu) — `lastOrNull` gövdesi geri
  yazıldı; `testLast` bunu yakaladı (testlerin değeri kanıtı).

## Kanıt (üçlü kapı)

analyse 0 + flow 22/22 + phpunit **521 / 18380**.
