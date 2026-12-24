# F.14 — OrderedDictionary (ekleme-sırası koruyan sözlük)

**Durum: KAPALI / DONMUŞ** (2026-10-13 açıldı ve aynı gün kapandı). Üçlü kapı
YEŞİL (772 test / 150 869 assertion), benchmark çift platform valf teyidi
GEÇTİ (churn 1,07× Win / 1,11× Linux < 3× eşik), README + `project_structure.md`
güncel, commit atıldı. Bu dosya artık **DEĞİŞTİRİLMEZ**; sonraki değişiklik
yeni faz dosyasıdır. Yayın öncesi kuyruğun SON koleksiyonu
(F.13 K-9 sırası: OrderedSet → OrderedDictionary → YAYIN). Motor F.13'te
hazır; bu faz onun sözlük versiyonu + F.12b (SortedDictionary) paritesi.

**Tema (kullanıcı, 2026-10-13/14):** `OrderedDictionary<TKey,TValue>` —
ekleme-sırası koruyan anahtar-deger koleksiyonu. .NET çıpası:
`System.Collections.Specialized.OrderedDictionary` (non-generic, legacy).
Kütüphane içi çıpalar: `OrderedSet` (F.13 — AYNI motor ailesi, slot + hash
index) + `Dictionary` (API yüzeyi = `DictionaryInterface` tam + ArrayAccess
+ parite metotları) + `SortedDictionary` (F.12b — sözlük semantiği kararları
K-2..K-8 büyük ölçüde taşınabilir).

**PORT SADAKATİ NOTU:** .NET `OrderedDictionary` ordinal (index) erişimi
SUNAR (`Insert(int,…)`, `RemoveAt(int)`, index bazlı indexer). Bu fazda
**ordinal eklenti metot YOK** (K-8, kullanıcı onayı — F.13 K-7 / F.12b K-6
emsali: slot motorunda ordinal erişim O(n); `asEnumerable()->elementAt()`
/ `getKeys()` zaten var). Yani API = `DictionaryInterface` + `ArrayAccess`
+ Dictionary paritesi; .NET'in ordinal API'si BİLİNÇLİ port edilmedi.

---

## Kararlar (2026-10-14, kullanıcı onaylı)

### K-1 — Motor: hash index + SLOT SoA (Aday A) — ÖLÇÜMLE SEÇİLDİ

F.13 OrderedSet motorunun sözlük portu; tek fark: slot birimi anahtar-DEĞİL
anahtar-DEĞER çifti taşır. İki aday ölçüldü (Win WAMP 8.5.11, opcache CLI
kapalı, warmup 1 + 5 tur medyan, bellek ayrı süreç; script:
`workspace/f14_motor_ab.php`):

- **Aday A (SoA — SEÇİLDİ):** `_slotKeys[$slotKey] = key` +
  `_slotValues[$slotKey] = value` (İKİ paralel seyrek array).
- **Aday B (pair — REDDEDİLDİ):** `_slots[$slotKey] = [key, value]` (tek
  seyrek array, her slot 2-elemanlı alt array).

Alanlar (A):
- `_slotKeys`   : slotKey → anahtar. **SIRA KAYNAĞI** (PHP native array'in
  kendi insertion-order garantisi; `unset` kalanların sırasını korur — F.13
  probe). `_slotValues` ile AYNI slotKey kümesini taşır (hiza invariant'ı).
- `_slotValues` : slotKey → değer (`_slotKeys` ile indeks-hizalı).
- `_index`      : hashKey → slotKey (tekil hızlı yol) VEYA `ChainSentinel`.
- `_chains`     : hashKey → `list<slotKey>` (çakışma zinciri; pratikte boş).
- `_nextSlot`   : monoton slot sayacı (HİÇ reset edilmez — F.13 K-1).
- `_count`, `_version`, `_comparer`.

Invariant: `_slotKeys` ve `_slotValues` aynı slotKey kümesine sahip;
`_index`/`_chains`'teki her slotKey `_slotKeys`'te mevcut.

**Ölçüm (n=100k, medyan):**

| Metrik (ms) | A int | B int | native int | A str8 | B str8 | native str8 |
|---|---|---|---|---|---|---|
| build | 17,3 | 19,3 | 7,0 | 42,7 | 45,2 | 21,2 |
| contains | 14,5 | 15,4 | 4,0 | 40,3 | 40,9 | 14,6 |
| remove | 35,5 | 36,2 | 12,5 | 86,7 | 92,9 | 40,0 |
| overwrite | 2,5 | 3,5 | 2,3 | 2,5 | 3,3 | 2,9 |
| churn (20k) | 7,0 | 7,2 | 2,5 | 16,6 | 17,5 | 7,5 |
| iteration | 2,41 | 4,27 | 1,61 | 2,41 | 2,37 | 1,82 |

Bellek (B/öğe): A int **126,0** / str8 **187,2** — B int 300,1 / str8 361,2
— native int 41,9 / str8 102,9.

**Aday B reddi — ölçüm + yapısal neden:**
1. Bellek: B, A'nın ~2,4 katı (int 300 vs 126). Her slot için ayrı 2-elemanlı
   alt array tahsisi (ek zval + array başlığı) → F.11/F.12/F.12b "object/öğe
   = 0, native array backing" felsefesinin ruhuna aykırı.
2. Iteration: int'te B 4,27 vs A 2,41 (nested alt-array deref maliyeti).
3. Overwrite: B 3,5 vs A 2,5 (değer yazımı nested array'e gider).
4. Hızda B'nin tek "avantajı" yok; her workload'da A ya başabaş ya önde.
5. F.12b K-1 SoA kararıyla mimari tutarlılık (iki paralel array deseni).

**Aday A avantajları:** object/öğe = 0; `__clone` boş (COW — iki paralel
array + int sayaçlar + immutable comparer); native assoc array motor OLAMAZ
(varlık sebebi object/float anahtar + hash ailesi eşitliği; PHP array anahtarı
yalnız int|string); contiguous slotKey dizisi cache-dostu.

**Dürüst maliyet:** hash index + 2 slot tablosu = bellek HashSet'in ~3 katı
(ölçümde native int 41,9 → A int 126,0 ≈ 3,0×). Kaçınılmaz: sıra + anahtar +
değer üç bilgi. OrderedSet (2 tablo) 83,9 B/öğe idi; OrderedDictionary (3
tablo) 126,0 — tutarlı.

**Compaction YOK** (F.13 K-1 mirası): boşalan slot numaraları geri alınmaz;
cezası +17%'de sabitleniyor, iteration hızı değişmiyor.

### K-2 — Eşitlik: `EqualityComparerInterface` (hash ailesi), ctor callable YASAK

OrderedDictionary bir **hash** koleksiyonudur → ctor `EqualityComparerInterface|null`,
default `EqualityComparer::Default()` (OrderedSet/HashSet ile aynı).
`ComparerInterface` (sıralama) bu sınıfta YERİ YOK. D-C kuralına tam uyum.

**Sonuç (SortedDictionary'den BİLİNÇLİ fark):** anahtar eşitliği
`equalsObjects` → `===`. Yani `1` int / `1.0` float / `"1"` string / `true`
**AYRI anahtarlar** (SortedDictionary'de comparer eşitliği nedeniyle AYNI
anahtardı — orada invariant `<=>` sayısal eşitliği). Dictionary ile PARİTE
(Dictionary de hash ailesi, `===`). Test ile kilitli.

### K-3 — Null anahtar: D3 Dictionary'den TAŞINIR (kullanıcı onaylı)

OrderedDictionary bir SÖZLÜKTÜR → anahtar null OLAMAZ (OrderedSet'in "null
üye izinli" K-5'inden bilinçli sapma; Dictionary/SortedDictionary D3'ü).
- `addKeyValue(null,·)` / `removeByKey(null)` / `removeAndOutValue(null,·)`
  → `InvalidArgumentException` (argumentName 'key').
- `containsKey(null)` → `false`; `offsetGet(null)` → `null`;
  `offsetExists(null)` → `false`; `tryAddKeyValue(null,·)` → `false`;
  `tryGetValue(null,·)` → `false` (atmaz).
- ctor'da null anahtar → `InvalidArgumentException` (D3).
- DEĞER null OLABİLİR (yalnız anahtar kısıtlı).

### K-4 — Overwrite: konum KORUNUR, `_version` ARTMAZ (kullanıcı onaylı)

Mevcut anahtara değer yazımı (`offsetSet` mevcut / `addKeyValue` mevcut) →
`_slotValues[$slot] = $value` YERİNDE; slot anahtarı DEĞİŞMEZ → ekleme
sırası BOZULMAZ (sona TAŞINMAZ). `_version` ARTMAZ (F.12b K-4 — iterator
güvenliği: mevcut anahtarın değeri değişirse foreach patlamaz). Java
`LinkedHashMap` (access-order kapalı) / Python `dict` / .NET
`OrderedDictionary[key]=` davranışı. Test ile kilitli.

### K-5 — Iterator: LIVE + version counter + 3 mod (D-D mirası, F.12b K-4)

`OrderedDictionaryIterator implements Iterator, Countable`.
- 3 mod (DictionaryIterator/SortedDictionaryIterator deseni): `Normal`
  (current=value, key=GERÇEK anahtar), `OnlyKeys` (current=key, key=index),
  `OnlyValues` (current=value, key=index).
- Version counter: her YAPISAL değişiklik (başarılı yeni ekleme / remove /
  clear / removeWhere) `_version` artırır; `rewind()`'te kaydedilir,
  `valid()`/`next()`'te uyuşmazlık → `InvalidOperationException`. Overwrite
  version ARTIRMAZ (K-4).
- **Motor farkı (F.13 K-3 mirası):** `_slotKeys` SEYREK (gaps) → index
  gezinti yapılamaz; `rewind()`'te `array_keys($slotKeys)` ANLIK GÖRÜNTÜSÜ
  (O(n), C-tarafı) + int cursor. Versiyon kontrolü bayatlamayı imkânsız
  kıldığı için görüntü güvenlidir.
- **foreach anahtar semantiği:** `Normal` modda `key()` = GERÇEK anahtar
  (Dictionary/SortedDictionary paritesi). Object/float anahtar → PHP foreach
  limiti (Iterator::key() int|string bekler; hata defteri 51: kırılma
  noktası array'e dönüş, KVP seması zorunlu). Object anahtar için
  `getKeys()`/`toArray()` (KVP) kullanılır.

### K-6 — getKeys/getValues: CACHE YOK (F.12b K-5 mirası)

Her çağrıda taze `new Enumerable(new OrderedDictionaryIterator(...))`.
Gerekçe: LIVE + version counter'da cache tehlikeli (koleksiyon değişince
eski cached Enumerable bir sonraki foreach'te exception patlatır).

### K-7 — Ctor: duplicate anahtar → ATAR (D2, Dictionary/SortedDictionary paritesi)

Sıralama YOK (ekleme sırası korunur; sort-once F.12b'ye özgü, burada gerekmez).
Ctor = `unionWith`-benzeri ekleme döngüsü; mevcut anahtara ikinci kez eklemek
→ `InvalidArgumentException` (D2; Dictionary `addRange`→`addKeyValue`
duplicate'te attığı için parite). `addKeyValue` mevcut anahtarda da ATAR
(kullanıcı API'si); overwrite yalnız `offsetSet` ile (Dictionary paritesi —
`addKeyValue` = "ekle", `offsetSet` = "set/overwrite").

### K-8 — EKLENTİ METOT YOK (kullanıcı onaylı — F.13 K-7 / F.12b K-6 emsali)

Yalnız `DictionaryInterface` tam + `ArrayAccess` + Dictionary paritesi
(`getComparer`/`tryGetValue`/`removeAndOutValue`/`containsValue`) +
`removeWhere(callable): int` + `__clone`.
- `getByIndex`/`setByIndex`/`removeAt(int ordinal)`/`indexOf`/`insertAt`
  **YOK** (slot motorunda ordinal→slotKey O(n); .NET OrderedDictionary'nin
  ordinal API'si BİLİNÇLİ port edilmedi — K-8 port notu). İhtiyaç:
  `asEnumerable()->elementAt()`, `getKeys()`.
- `removeWhere(callable $match): int` VAR (OrderedSet K-7 ile parite —
  değer/anahtar predicate ile toplu silme; tek geçiş, kalanların sırası korunur).

### K-9 — Serialization YOK (borcun toplu fazı bekleniyor)

`HashSet`'te var, `SortedSet`/`SortedDictionary`/`OrderedSet`'te yok.
Tutarlılık için bu fazda YOK; ayrı fazda topluca (F.13 K-8 kararı).

### K-10 — toArray() = list<KeyValuePair>, EKLEME SIRASI

F.1 KVP seması (anahtarlar PHP array anahtarı olarak korunamaz — object/float
anahtar). Testler `assertSame` (tam sıra); `assertEqualsCanonicalizing` YASAK.

---

## API (K-1..K-10)

- `Gek\Collections\OrderedDictionary<TKey,TValue>`,
  `implements DictionaryInterface<TKey,TValue>, IteratorAggregate<TKey,TValue>`.
- `__construct(?iterable $items = null, ?EqualityComparerInterface $comparer = null)`
  (default `EqualityComparer::Default()`; D-C: ctor callable ALMAZ; `self` +
  aynı comparer → COW hızlı yol, sıra birebir korunur; duplicate anahtar → ATAR).
- `getComparer(): EqualityComparerInterface`.
- DictionaryInterface tam: `addKeyValue/tryAddKeyValue/containsKey/
  removeByKey/getKeys/getValues/toList` + CollectionInterface
  (`count/clear/containsItem/add/addRange/contains/remove/toArray/
  asEnumerable`) + ArrayAccess (`offsetExists/Get/Set/Unset`).
- Dictionary paritesi: `tryGetValue(&value)` / `removeAndOutValue(&out)` /
  `containsValue(?comparer)`.
- `removeWhere(callable $match): int` — predicate `(TKey $key, TValue $value): bool`
  (anahtar+değer alır; OrderedSet'ten farkı burada çift var).
- `__clone(): void` (boş — COW iki paralel array + int sayaçlar + immutable comparer).
- **Gezinti sıra sözleşmesi:** iterasyon = EKLEME SIRASI. Testler `assertSame`.
- `toArray()`: `list<KeyValuePair>` (ekleme sırası; snapshot).
- Bu fazda YOK: serialization (K-9), ordinal ailesi (K-8), `getUnionWith` vb.

## Motor — yürütme notları

- **hashKey:** OrderedSet/HashSet ile aynı negatif-hash maskesi
  (`0x7FFFFFFFFFFFFFFF`); anahtar null OLAMAZ (K-3) → hashOf(null) yolu yok.
- **insert (yeni):** O(1) ortalama. Collision → `ChainSentinel` + `_chains`;
  zincir tek öğeye düşünce `settleChain` hızlı yola geri düşürür (F.11/F.13).
- **insert (mevcut anahtar):** overwrite — `_slotValues[$slot]=$value`, sıra
  ve version DEĞİŞMEZ (K-4).
- **remove:** O(1) ortalama; `_slotKeys` + `_slotValues`'ten AYNI slotKey
  unset (hiza invariant'ı); zincir yerinde silme + settleChain.
- **rebuildLookup:** filtre sonrası (`removeWhere`) `_index` + `_chains`
  sıfırdan O(n); `_slotKeys`/`_slotValues` slotKey'leri KORUNUR → sıra bozulmaz.
- **`_nextSlot` reset EDİLMEZ** (clear dahil) — monoton (F.13 K-1).
- **constructFrom (self + aynı comparer):** 5 property COW atama (slotKeys,
  slotValues, index, chains, count, nextSlot).

## Test planı

- `tests/Collections/OrderedDictionaryTest.php`: ctor (boş/array/self-COW/
  duplicate-throw/null-key-throw); addKeyValue (yeni / duplicate-throw);
  tryAddKeyValue (yeni true / mevcut false / null false); offsetSet (yeni
  ekleme / overwrite → K-4 sıra KORUNUR + version artmaz); offsetGet (yoksa
  null); containsKey/contains; removeByKey/remove; getKeys/getValues (CACHE
  YOK — taze + ekleme sırası); toArray KVP ekleme sırası; toList;
  containsValue; tryGetValue; removeAndOutValue; iterator (LIVE + version
  exception, Normal mod key=gerçek anahtar, OnlyKeys/OnlyValues modları,
  nested foreach, overwrite sırasında foreach BOZULMAZ); removeWhere (anahtar
  + değer predicate); `__clone` bağımsızlığı; K-2 eşitlik semantiği
  (`1`/`1.0`/`'1'`/`true` AYRI anahtar — SortedDictionary'den fark); null
  anahtar sözleşmesi (K-3 atan/atmayan ayrımı); getComparer.
- `tests/Regression/OrderedDictionaryRegressionTest.php`: altın model — native
  array referansı (insertion-order + strict anahtar eşitliği); 10k int + 5k
  karışık + 5k ZAYIF-HASH op (sabit seed); her adımda count + periyodik tam
  sıra `assertSame` (KVP listesi).

## Benchmark planı

`tools/benchmark.php --scenario=ordereddict`: build / contains / churn
(K=2000) / iteration / overwrite / ctor. Karşılaştırma: `Dictionary` (hash,
sırasız) + `OrderedSet` (aynı motor ailesi, tek slot tablosu) + native referans
(assoc array). Çift platform (Win + Docker `php:8.5-cli`), kural 34/34b/37.
Kaçış valfi: **göreli** eşik (34b) — churn > 3× native churn (aynı platformda).
(K-1 ön-ölçümü: churn Win int 2,8× / str 2,2× — eşik altı; gerçek sınıfla teyit.)

## Faz disiplini (F.12b/F.13 deseni)

Karar (bu dosya) → implementasyon → üçlü kapı → benchmark (çift platform) →
README + `project_structure.md` → commit → changelog + handover + KAPALI.

## İş planı (durum)

1. **TAMAM** `src/OrderedDictionary.php` + `src/Iterators/OrderedDictionaryIterator.php`
2. **TAMAM** Testler — unit 56 + regresyon 4 (altın model 10k+5k+5k op)
3. **TAMAM** Üçlü kapı (`composer check`) — analyse 0 + flow 22/22 + phpunit
   772 test / 150 869 assertion (YEŞİL)
4. **TAMAM** Benchmark `--scenario=ordereddict` (Win + Docker) — churn
   1,07×/1,11× < 3× eşik; bellek 125,8/63,0 B/öğe (Dictionary'den ucuz)
5. **TAMAM** README + `project_structure.md` + changelog + handover → KAPALI
