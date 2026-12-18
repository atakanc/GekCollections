# F.23 — Sorted-motor retrofit turu (D işi)

Durum: KAPALI (27.10.2026 — D-b `f006f8c` + D-a `1f466a5`. Bundan sonraki
düzeltme/bulgu bu dosyada DEĞİL, günün changelog'unda kaydedilir — README
§1/D kuralı.)

## Amaç

Kapanış sonrası sabit sıranın (26.10 kararı: E → D → A → B → C → F) D ayağı.
İki madde, iki commit:

- **D-b — UnionIterator/UnionByIterator rewind-sonrası-foreach tamiri**
  (E-2 P10 kardes tarama borcu; TakeLast `while (valid)` kalibi).
  Kullanici onayi 27.10: taramada bulunan ReverseIterator + CachedIterator
  kardes desenleri de bu tura dahil.
- **D-a — SortedSet `addRange` O(m·n) → sort-once merge** (9b `f6d0566`
  kalibi; atomisite kilidi emsali). Kapsam sorusu: `unionWith` genel yolu
  da ayni O(m·n) donguyu tasiyor — kullanici karari.

## D-b kesif (27.10 — probe `workspace/f23_d_probe.php` P1–P21 +
`f23_d_probe2.php` Q1–Q9 + `f23_d_probe3.php` R1–R7)

- [K1] KRİTİK — zincirde boş kaynak + union/unionBy ÇÖKÜYOR (P1–P6, Q1–Q5):
  bos Dictionary/HashSet/ArrayList/LinkedList -> asEnumerable ->
  union/unionBy -> toArray => "Cannot traverse an already closed generator".
  Neden: UnionIterator/UnionByIterator `rewind()` kaynagi rewind eder (bos
  generator'i KAPATIR), ardindan `createUnionIterator()` govdesindeki
  `foreach` IKINCI rewind dener. TakeLast'in E-2'de kapanan latent bug'inin
  birebir kardesi (madde 62 ucuncu dogrulama). Latent baslangic: E-1
  `5cc086d` (Dict/HS generator) — union testleri bos-kaynak vaka
  uretmedigi icin gorunmedi.
- [K2] `second` tarafi da ayni: dolu -> union(bos generator) patlar (P9, Q5).
- [K3] Motor ornegi 2x rewind (zincir disi dogrudan kullanim): ArrayIterator
  kaynakta GECERLI ve calisiyor (R6/R7 — korunacak davranis); generator
  kaynakta "Cannot rewind a generator that was already run" (Q8) —
  tek-tuketim semantigi, kütüphanenin genel kurali (Stack
  testGeneratorSingleConsumption emsali), degismez; test kilidine baglanir.
- [K4] ReverseIterator: rewind kaynagi rewind ETMIYOR — ilk tuketim saglam
  (P10–P12 OK); motor ornegi generator kaynakla 2x rewind'de foreach'in
  gizli rewind'i patlar (R1/R2). Duzenleme: desen simetrisi (rewind'te
  kaynak rewind + govde while-valid).
- [K5] CachedIterator: ayni desen; `reCache()`/`clearCache()`+rewind generator
  kaynakla patliyor (R4/R5), ArrayIterator kaynakla calisiyor. Duzenleme:
  createCachedIterator'a acik rewind + while-valid — davranis esdeger,
  desen teklesir.
- [K6] Temiz kardesler (dokunulmadi): SkipLastIterator (elle while-valid),
  selectMany (govde rewind etmez, zincir her tuketimde taze uretir),
  takeLast (E-2'de kapandi), Intersect/Except/Distinct (govde while-valid
  veya rewind-sonrasi-foreach deseni YOK).

## D-b kararları (kullanıcı onayı 27.10 — tek mesaj)

- D1: UnionIterator + UnionByIterator `createUnionIterator()` — `foreach`
  → `while (valid)` deseni (TakeLast `5abc4eb` kalibi; rewind'i tekrar
  denemez). `rewind()`'teki kaynak rewind'leri KALIR (rewind edilebilir
  kaynakla 2x tuketim korunur; K3).
- D2: ReverseIterator — `rewind()`'e kaynak rewind eklenir + tampon
  dongusu while-valid'e cevrilir (desen simetrisi; K4).
- D3: CachedIterator — `createCachedIterator()`'a acik kaynak rewind +
  while-valid (K5). reCache/clearCache semantigi: kaynak rewind
  edilebiliyorsa yeniden tamponlanir; degilse Throwable (tek-tuketim).
- D4: Test kilitleri — IteratorUnitTest'e UnionIterator/UnionByIterator
  bolumu (bos/dolu/second-bos/2x-rewind/tek-tuketim) + Reverse/Cached
  rewind kilitleri; EnumerableFilteringTest'e zincir vakalari (bos
  koleksiyon x 4 tip -> union/unionBy). expectException SONDA (madde 61).
- D5: Kapsam surunmesi yok — SortedSet addRange D-a'nin isi; bu committe
  src'de yalniz dort motor iterator'u degisir.

## D-b KAPANDI (27.10, commit `f006f8c`)

- Kapı: analyse 0 + flow 22/22 + 1204 test / 157853 assertion (1187 → 1204).
- Uygulama: UnionIterator/UnionByIterator while(valid); ReverseIterator
  tampon dalı açık rewind + while(valid) (ReversedCopy kopya dalı desen
  dışı — kaynak tüketilmez); CachedIterator createCachedIterator açık
  rewind + while(valid). F.21-2 tampon-rewind notu güncellendi.
- Test: IteratorUnitTest +14 (Union/UnionBy bölümleri, Reverse boş/tüketim,
  Cached reCache/clearCache kilitleri); EnumerableFilteringTest +3 (dört
  generator-motor tipinde boş-koleksiyon zinciri + second-bos).
- Korunan davranış kilitleri: ArrayIterator kaynakla 2x rewind (R6/R7);
  tüketilmiş generator kaynakla ikinci tüketim → Throwable (tek-tüketim,
  Stack emsali; expectException SONDA — madde 61).

## D-a kararları (kullanıcı onayı 27.10 — tek mesaj)

- D6: addRange sort-once merge (9b kalıbı): collectSortedUnique → boş
  motor/boş girdi kısayolları → mergeTwoSortedUnique → applyItems TEK
  atama. Çakışmada BU SET'in değeri yaşar (merge `a` tarafı —
  addIfNotPresent semantiğinin birebir karşılığı).
- D7 (kapsam kararı, kullanıcı onaylı): `unionWith` genel yolu (farklı
  comparer / düz dizi) DA sort-once merge'a çevrilir — aynı O(m·n) borcu
  taşıyordu. Aynı-comparer hızlı yolu dokunulmadı.
- D8: Atomisite kilidi her iki yolda (hata durumunda motor hiç değişmez).

## D-a KAPANDI (27.10, commit `1f466a5`)

- Kapı: analyse 0 + flow 22/22 + 1212 test / 157870 assertion.
- Ölçüm (Win, n=100k taban + m=10k girdi, medyan 5 — `f23_da_bench.php`):
  addRange yeni 4321 → 29,2 ms (148x); addRange karışık 1979 → 36,6 (54x);
  unionWith dizi 4216 → 29,1 (145x); unionWith farklı-comparer 5090 → 25,8
  (197x); unionWith aynı-comparer hızlı yol 13,3 → 12,5 (değişmedi — kontrol).
- Davranış iyileştirmesi (keşif T5/T10): ortada patlayan girdide motor artık
  HİÇ değişmiyor (eski yol yarısı eklenmiş küme bırakıyordu) — atomisite
  test kilidi.
- Test: SortedSetTest 89 → 97 (+8). tools/benchmark.php --scenario=sorted
  çalıştırıldı (iteration 2,9 ms; addRange fazı YOK — A işinin kapsamı).

## F.23 KAPANIŞ NOTU

- Sıra devamı (değişmez): A (README toplu yeniden ölçüm; dict/set + liste
  senaryolarına iteration fazı eklenecek) → B (9.12 sözleşme testleri) →
  C (2.17) → F (küçük borçlar).
- Kullanıcı arayışı (paralel): ReversedCopyInterface alternatifi.
