# F.12b — SortedDictionary (sıralı anahtarlı sözlük)

**Durum: KAPALI** (2026-10-13'te kapandı; 2026-10-12'de açıldı, F.12 D-A'da
"F.12b" olarak ertelenmişti). Üçlü kapı YEŞİL (653 test / 75 491 assertion);
çift platform kaçış valfi teyidi GEÇTI (churn 2.19× Win / 1.98× Linux < 3×
eşik). Kanit: `changelog/2026-10-13.md`.

**Tema (kullanıcı, 2026-10-12):** `SortedDictionary<TKey,TValue>` — .NET
`SortedDictionary<K,V>` portu. Motoru `SortedSet` ile AYNI (F.12 D-E:
sıralı native array + binary search). Yayın (v1.0.0) bu fazdan SONRA;
"yayına hazırız" denmeden tag taşıma YOK (kullanıcı kararı).

**Kapsam notu:** bu faz yalnızca `SortedDictionary`. Sıradaki konular
(yayın öncesi kuyruk): `OrderedSet`, `OrderedDictionary` (F.12'de
ertelenen "Ordered" ailesi — ekleme-sırası koruyan; motor: hash +
insertion-order list; BURAYA GİRMEZ).

---

## Kararlar (2026-10-12, kullanıcı onaylı)

### K-1 — Motor: iki paralel array (Struct-of-Arrays)
- Alanlar: `_keys` (`list<TKey>`, comparer sırasıyla dizili) + `_values`
  (`list<TValue>`, `_keys` ile indeks-hizalı) + `_version` (int) +
  `_comparer` (`ComparerInterface`).
- **Invariant (değişmez):** `_keys` daima sıralı; `count(_keys) ===
  count(_values)`; her `i` için `_keys[i] ↔ _values[i]` aynı girdi.
- **Tek-nokta mutasyon:** tüm yazımlar `insertAt` / `removeAt` /
  `buildFromIterable` üzerinden (dışarıdan doğrudan `_keys`/`_values`
  yazımı YOK) → hiza invariant'ı tek noktadan korunur.
- **Binary search yalnızca `_keys` üzerinde** (`findSlot`, SortedSet'ten
  birebir miras): `compare()` çağrıları sadece anahtarlara; değerler
  aramada okunmaz.
- **Avantajlar (kullanıcıya açıklanan, onaylı):** (1) object/öğe = 0
  (list<KeyValuePair> yerine düz native array; F.12 bellek kanıtı: array
  41.9 B/öge vs object-node 83.9 B/öge); (2) native assoc array motor
  OLAMAZ — varlık sebebi object/float/resource anahtar + comparer (PHP
  array anahtarı yalnız int|string); (3) contiguous `_keys` cache-dostu;
  (4) `__clone` boş (COW); (5) SortedSet motorunun zihinsel uzantısı.
- **Dürüst maliyet:** insert/remove'da İKİ `array_splice` = 2× memmove;
  F.12'de zaten O(n) memmove'a domine → karmaşıklık sınıfı değişmez
  (O(n) kalır). Benchmark'ta ölçülüp raporlanacak.
- **İki-katman (hash index + sorted keys) REDDEDİLDİ:** lookup'u O(1)'e
  çekerdi ama bellek ~2× + üçüncü senkron yüzeyi; .NET `SortedDictionary`
  zaten O(log n) lookup sunar (sadakate uygun). İki-katman motoru asıl
  `OrderedDictionary`'nin doğal adayı (o faza saklı).

### K-2 — Comparer (D-C kuralı, sabit — teyit)
- ctor `ComparerInterface|null`, default `Comparer::invariant()` (ICU root
  'und'; deterministik). Closure/callable ctor'da YASAK (D-C).
- Eşitlik = `compare() === 0` (D-B; tek kademeli). Pratik: `1` int /
  `1.0` float / `"1"` string AYNI anahtar (invariant `<=>` sayısal
  eşitliği) → ctor dedup YALNIZCA comparer ile.

### K-3 — contains/remove semantiği (sözleşme zorunluluğu — teyit)
- `DictionaryInterface`/`CollectionInterface` gereği: `contains($x)` =
  `containsKey($x)`; `remove($x)` = `removeByKey($x)` (Dictionary ile
  aynı — anahtar odaklı). Değer aramak = `containsValue($v, ?comparer)`.

### K-4 — Iterator: LIVE + version counter + 3 mod (D-D mirası)
- `SortedDictionaryIterator implements Iterator, Countable` — cursor
  CANLI `_keys`/`_values` üzerinde index gezer (snapshot DEĞİL).
- Version counter: her yapısal değişiklik (insert ekleme / overwrite
  DIŞINDA değer yazımı / remove / clear) `_version` artırır; iterator
  `rewind()`'te kaydeder, `valid()`/`next()`'te uyuşmazsa
  `InvalidOperationException` (.NET "collection was modified").
  **Not:** overwrite (`_values[$slot]=$v`) sıra/boyut değiştirmez →
  `_version` ARTMAZ (SortedSet'te karşılığı yok; iterator güvenliği için
  kritik: mevcut öğenin değeri değişirse foreach patlamaz).
- 3 mod (DictionaryIterator deseni): `Normal` (current=value, key=gerçek
  anahtar), `OnlyKeys` (current=key, key=index), `OnlyValues`
  (current=value, key=index).
- **foreach anahtar semantiği:** `Normal` modda `key()` = GERÇEK anahtar
  (Dictionary paritesi; SortedSet'in "key=indeks" kararından bilinçli
  fark — sözlükte anlamlı anahtar var). Object/float anahtar PHP foreach
  limiti (Iterator::key() int|string bekler) — Dictionary ile AYNI
  sınırlama; object anahtar için `getKeys()`/`toArray()` (KVP) kullanılır.

### K-5 — getKeys/getValues: CACHE YOK (kullanıcı kararı)
- Her çağrıda taze `new Enumerable(new SortedDictionaryIterator(...))`.
- Gerekçe: LIVE + version counter'da cache tehlikeli (koleksiyon değişince
  eski cached Enumerable bir sonraki foreach'te exception patlatır).
  Dictionary'nin cache'i orada snapshot iterator olduğu için masumdu;
  LIVE'da değil.

### K-6 — Sıralama eklenti metotları: EKLENMEZ (kullanıcı kararı)
- `minKey/maxKey/getByIndex/indexOf/removeWhere` **YOK** (saf .NET
  `SortedDictionary` sadakati — .NET'te bunlar yok). SortedSet'in
  sıralama eklentileri bu faza TAŞINMAZ.
- API = `DictionaryInterface` + `ArrayAccess` + Dictionary paritesi
  (`getComparer`/`tryGetValue`/`removeAndOutValue`/`containsValue`).

### K-7 — Null anahtar: D3 Dictionary'den TAŞINIR (kullanıcı onaylı)
- `SortedDictionary` bir SÖZLÜKTÜR → anahtar null OLAMAZ (SortedSet'in
  "null üye izinli" D-B davranışından bilinçli sapma; Dictionary D3'ü).
- `addKeyValue(null,·)` / `removeByKey(null)` / `removeAndOutValue(null,·)`
  → `InvalidArgumentException` (argumentName 'key').
- `containsKey(null)` → `false`; `offsetGet(null)` → `null`;
  `offsetExists(null)` → `false`; `tryAddKeyValue(null,·)` → `false`;
  `tryGetValue(null,·)` → `false` (atmaz).
- ctor'da null anahtar → `InvalidArgumentException` (D3).

### K-8 — Ctor: sort-once (F.12 D-E madde 6 mirası)
- Öğe-öğe splice YOK (O(n²) — F.12 probe: 14.7 dk/100k). Ctor = topla →
  TEK `usort` (pair'leri birlikte taşı, O(n log n)) → komşu-dedup yerine
  **komşu-duplicate → `InvalidArgumentException`** (D2; Dictionary
  `addRange`→`addKeyValue` duplicate'te attığı için parite).
- `addRange` (mevcut koleksiyona) → döngü ile tek tek `insert`
  (SortedSet.addRange deseni; incremental, O(m·log n + m·n)).

---

## API (hedef)

- `Gek\Collections\SortedDictionary<TKey,TValue>`,
  `implements DictionaryInterface<TKey,TValue>, IteratorAggregate<TKey,TValue>`.
- `__construct(?iterable $items = null, ?ComparerInterface $comparer = null)`
  (default `Comparer::invariant()`; D-C: ctor callable ALMAZ).
- `getComparer(): ComparerInterface`.
- DictionaryInterface tam: `addKeyValue/tryAddKeyValue/containsKey/
  removeByKey/getKeys/getValues/toList` + CollectionInterface
  (`count/clear/containsItem/add/addRange/contains/remove/toArray/
  asEnumerable`) + ArrayAccess (`offsetExists/Get/Set/Unset`).
- Dictionary paritesi: `tryGetValue(&value)` / `removeAndOutValue(&out)` /
  `containsValue(?comparer)`.
- **Gezinti sıra sözleşmesi:** iterasyon = SIRALAMA SIRASI (anahtar
  sırası). Testler `assertSame` (tam sıra).
- `toArray()`: sıralı `list<KeyValuePair>` (F.1 KVP seması; anahtarlar
  korunamaz — object/float anahtar).
- **Serialization bu fazda YOK** (Collator'lu `Comparer` serialize
  edilmez; Dictionary/SortedSet ile aynı çizgi).

## Test planı

- `tests/Collections/SortedDictionaryTest.php`: ctor (boş/array/sort-once/
  duplicate-throw/null-key-throw); addKeyValue (yeni/duplicate-throw);
  tryAddKeyValue (yeni true / mevcut false / null false); offsetSet
  overwrite; offsetGet yoksa-null; containsKey/contains; removeByKey/
  remove; getKeys/getValues (CACHE YOK — taze + sıralı); toArray KVP
  sıralı; toList; containsValue; tryGetValue; removeAndOutValue; iterator
  (LIVE + version counter exception, key=gerçek anahtar, OnlyKeys/
  OnlyValues modları); `__clone` bağımsızlığı; comparer eşitlik
  (1/1.0/"1" aynı anahtar); TR culture sırası; getComparer.
- `tests/Regression/SortedDictionaryRegressionTest.php`: altın model —
  native array referansı (sabit seed, 10k + 5k rastgele op); her op
  sonrası count + periyodik tam-sıra (sorted keys) `assertSame`.

## Benchmark planı (HAFİF — motor F.12'de kanıtlı)

- `tools/benchmark.php` → `--scenario=sorteddict`. Motor kararı VERİLDİ
  (K-1); burada yalnızca **kaçış valfi teyidi**: çift platform (Win +
  Docker), göreli eşik ("SortedDictionary churn > 3× native churn, aynı
  platformda" — kural 34b). Ağır kararname GEREKMEZ (F.12 motoru
  yeniden kullanılıyor).

## Faz disiplini (F.12 deseni)

Karar (bu dosya) → implementasyon → üçlü kapı → (hafif) benchmark →
README + `project_structure.md` → commit → changelog + handover + KAPALI.

## İş planı (durum)
1. **TAMAM** Faz dosyası (bu dosya).
2. **TAMAM** `src/SortedDictionary.php` — motor + API (K-1 SoA).
3. **TAMAM** `src/Iterators/SortedDictionaryIterator.php` — LIVE + version + 3 mod.
4. **TAMAM** Testler — unit 46 + regresyon 3 (altın model 10k+5k op).
5. **TAMAM** Üçlü kapı (`composer check`) — analyse 0 + flow 22/22 + phpunit
   653 test / 75 491 assertion (YEŞİL).
6. **TAMAM** Benchmark (hafif, çift platform valf teyidi) — churn 2.19×/1.98×
   < 3× eşik → motor KESİN (SortedSet ile aynı hiz sınıfı).
7. **TAMAM** README + `project_structure.md` + changelog + handover → KAPALI.
