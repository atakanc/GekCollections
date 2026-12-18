# F.13 — OrderedSet (ekleme-sırası koruyan set)

**Durum: KAPALI / DONMUŞ** (2026-10-13 başlatıldı ve aynı gün kapandı).
Kararlar K-1..K-10 kullanıcı onaylı. Üçlü kapı YEŞİL (712 test / 116 335
assertion), benchmark çift platform valf teyidi GEÇTİ (churn 1.05× Win /
1.10× Linux < 3×), README + `project_structure.md` güncel, commit atıldı.
Bu dosya artık **DEĞİŞTİRİLMEZ**; sonraki değişiklik yeni faz dosyasıdır.

**Tema (kullanıcı, 2026-10-13):** yayın öncesi kuyruk — OrderedSet →
OrderedDictionary → YAYIN.

**PORT REFERANSI YOK (fazın kendine özgü durumu):** .NET'te `OrderedSet`
YOK. Bu faz bir port değil, **tasarım fazı**. Sadakat çıpası olarak komşu
dillerin "ekleme sırası koruyan set"leri: Java `LinkedHashSet`, Python
3.7+ `dict`/`set`, JS `Set`. Kütüphane içi çıpa: `HashSet` (API yüzeyi =
`SetInterface` tam) + F.11 "native array backing" felsefesi.

**Kapsam notu:** bu faz `OrderedEnumerable`'a DOKUNMAZ (LINQ sıralama
tarafı; K-10). F.13 = **ekleme-sırası koruyan eager set**.

**Kullanıcı girdisi:** `algoTest.php` (proje kökü, `.gitignore`'da —
kütüphane bileşeni DEĞİL, mimari tartışma/test oyuncağı) kullanıcının
elle yazdığı `SimpleOrderedDictionary`'yi içerir: hash index + ek sıra
katmanı içgüdüsü doğru; collision zinciri (sentinel + ayrı tablo + tek
öğeye düşünce hızlı yola dönüş) F.11 deseniyle birebir aynı. Kanıtlı
kusurları aşağıda (K-1 gerekçesi).

## Kararlar (2026-10-14, kullanıcı onaylı)

### K-1 — Motor: hash index + **slot native array** (Aday B)

Alanlar:
- `$_slots`   : slotKey → üye. **SIRA KAYNAĞI** (PHP native array'in
  kendi insertion-order garantisi; `unset` kalanların sırasını korur —
  probe ile kanıtlı).
- `$_index`   : hashKey → slotKey (tekil, çakışmasız hızlı yol) VEYA
  `ChainSentinel` (o hash için zincir var).
- `$_chains`  : hashKey → `list<slotKey>` (çakışma zinciri; pratikte boş).
- `$_nextSlot`: monoton slot sayacı. `$_count`, `$_version`, `$_comparer`.

Invariant: `$_index` ve `$_chains`'teki her slotKey `$_slots`'ta mevcut.

**Ölçüm (Win WAMP 8.5.11, opcache CLI kapalı, medyan):**

| Motor | bellek B/öğe (n=100k) | add | iteration | remove | churn (20k op) |
|---|---|---|---|---|---|
| `HashSet` (F.11 referans) | 105.0 | — | — | — | — |
| **B — slot** | **123.9** | **2.12** | **0.27** | **1.43** | **2.70** |
| A — node (kullanıcı deseni) | 188.3 | 4.62 | 0.49 | 2.90 | 3.86 |

(ms sütunları n=20k, medyan 3 tur.)

**Aday A (dairesel node listesi) reddi — ölçüm + iki yapısal neden:**
1. Bellek +%79 (HashSet'e göre; B yalnız +%18).
2. **`__clone` sığ kopyada node nesnelerini PAYLAŞTIRIR** (kanıtlı: clone
   sonrası yazma orijinali bozdu) → O(n) deep clone zorunlu. B'de COW
   array → `__clone` boş.
3. `appendNode` sınıfı hata yüzeyi: kullanıcının `algoTest.php`'sinde
   `head->prev` güncellenmediği için 1000 eklemeli sette iterator **2**
   öğe döndürüyordu (kanıtlı). B'de bağlantı idaresi YOK → o hata sınıfı
   imkânsız.
4. Node'un tek üstünlüğü "ortadan O(1) silme" — B'de de silme O(1)
   (`unset($_slots[$k])`), avantaj kalmıyor.

**Compaction YOK (ölçülü karar):** `unset` ile boşlanan slot numaraları
`$_nextSlot`'u sonsuz büyütür; cezası ölçüldü — 100k dolu öğede slot
sayacı 100k → 10M çıkarken bellek 11.81 → 13.81 MB'ta **sabitleniyor**
(+%17), iteration hızı değişmiyor. Ne sayaç eşiği ne boş-slot listesi.

**Kullanıcı `algoTest.php`'sinden devralınmayanlar (kanıtlı kusurlar):**
`equalsObjects` sabit `===` + ctor `?callable $hashFn` (D-C ihlali),
`__clone` yokluğu, `offsetSet(null,…)` ham `Exception`.

### K-2 — Eşitlik: `EqualityComparerInterface` (hash ailesi), ctor'da callable YASAK

OrderedSet bir **hash** koleksiyonudur → ctor `EqualityComparerInterface|null`,
default `EqualityComparer::Default()` (HashSet ile aynı). `ComparerInterface`
(sıralama) bu sınıfta YERİ YOK. D-C kuralına tam uyum (Guidelines §1).

**Sonuç (SortedSet'ten BİLİNÇLİ fark):** eşitlik = `equalsObjects` →
`DefaultEqualityComparer`'da `===`. Yani `1` int / `1.0` float / `"1"`
string / `true` **AYRI üyeler** (SortedSet'te comparer eşitliği nedeniyle
AYNI üyeydi). Test ile kilitli.

Test amaçlı zayıf-hash enjeksiyonu: ctor DEĞİL, testte `EqualityComparer`
türevi anonim sınıf (kural 34 probe disiplini; ctor'a sızmaz).

### K-3 — Iterator: LIVE + version counter (D-D mirası)

`OrderedSetIterator implements Iterator, Countable`. Her yapısal
değişiklik (başarılı add / remove / clear / removeWhere / set operasyonu)
`$_version` artırır; `rewind()` versiyonu kaydeder, `next()`/`valid()`
uyuşmazlıkta `InvalidOperationException`.

**Motor farkı nedeniyle kaçınılmaz ek (dürüst beyan):** `$_slots`
SEYREK (gaps) — index tabanlı gezinti yapılamaz. PHP internal array
pointer'ı iki bağımsız iterator'i (nested foreach) KIRARDI; generator
yaklaşımı (HashSet deseni) mutasyonu sessiz yutuyor (D-D reddetti).
Karar: `rewind()`'te `array_keys()` **anahtar anlık görüntüsü** (O(n),
C-tarafı) + int cursor. Versiyon kontrolü bayatlamayı imkânsız kıldığı
için anlık görüntü güvenlidir; maliyet benchmark'ta ölçülüp README'de
raporlanır.

### K-4 — `foreach`'te `key()` = 0,1,2,… indis (Seçenek A)

Set'te anlamlı anahtar yok; `HashSet` "anahtar = hash kodu, sözleşme
DEĞİL" der, `SortedSet` `key()` = in-order indis verir. Tutarlılık.

### K-5 — Null üye izinli

`HashSet` null üyeyi hash 0 ile işliyor; aynı kural. (OrderedDictionary'de
anahtar null YASAK olacak — F.12b K-7 orada kalır.)

### K-6 — Set operasyonlarında sıra = **ilk görülme sırası** (Seçenek A)

- `unionWith`: mevcut üyeler KONUMLARINI KORUR, yenileri `other`
  sırasıyla SONA eklenir.
- `intersectWith`: **bu** kümenin sırası korunur; `other`'den yeni üye
  GİRMEZ.
- `symmetricExceptWith`: ortak üyeler silinir, `other`'den gelen yeniler
  sona eklenir → kalanların ilk görülme sırası.
- `exceptWith`: kalanların sırası aynen korunur.

Gerekçe: en az şaşırtan, yeniden-sıralama maliyeti yok, "ekleme sırası
koruyan set" isminin doğal anlamı (Java `LinkedHashSet` + Python
`dict.fromkeys` davranışı).

### K-7 — Ek metot YOK

Yalnız `SetInterface` tam + `getComparer()` + `removeWhere(callable): int`
+ `__clone`. `getByIndex`/`indexOf`/`min`/`max`/`tryGetValue`/
`ensureCapacity` YOK (slot motorunda `getByIndex` O(n) — `asEnumerable()
->elementAt()` zaten var; .NET OrderedSet de bu metotları vermiyor).

### K-8 — Serialization YOK

`HashSet`'te var, `SortedSet`/`SortedDictionary`'de yok. Tutarlılık için
bu fazda YOK; ayrı fazda topluca (kullanıcı kararı 2026-10-14).

### K-9 — Sıra: OrderedSet önce (Set → Dictionary deseni)

F.12 → F.12b deseni. Motor aynı; OrderedDictionary = aynı motor +
`$_slots[$slotKey] = [key, value]`.

### K-10 — İsim ayrımı notu (README + project_structure)

`OrderedEnumerable` (LINQ **sıralama**; kullanıcı tarafında doğrudan
kullanım yok, iç tip) ≠ `OrderedSet` (ekleme **sırası**). Tek cümlelik
not.

## API (K-1..K-10)

- `Gek\Collections\OrderedSet<TValue> implements SetInterface<TValue>,
  IteratorAggregate<int, TValue>`
- `__construct(?iterable $items = null, ?EqualityComparerInterface $comparer = null)`
  (default `EqualityComparer::Default()`; `self` + aynı comparer → COW
  hızlı yol, sıra birebir korunur)
- `getComparer(): EqualityComparerInterface`
- `removeWhere(callable $match): int`
- `__clone(): void` (boş — COW array, int sayaçlar, immutable comparer)
- SetInterface tam: `addSet/add/addRange/contains/remove/clear/count/
  containsItem/toArray/asEnumerable` + `unionWith/exceptWith/
  intersectWith/symmetricExceptWith/isSubsetOf/isProperSubsetOf/
  isSupersetOf/isProperSupersetOf/overlaps/setEquals`
- **Gezinti sıra sözleşmesi:** iterasyon = EKLEME SIRASI. Testler
  `assertSame` (tam sıra); `assertEqualsCanonicalizing` YASAK.
- `toArray()`: `list<TValue>` (ekleme sırası; snapshot).
- Bu fazda YOK: serialization (K-8), `getByIndex`/`indexOf`/`min`/`max`
  (K-7), `getUnionWith` ailesi (.NET OrderedSet'te de yok).

## Motor — yürütme notları

- **hashKey:** `HashSet` ile aynı negatif-hash maskesi
  (`0x7FFFFFFFFFFFFFFF`); null üye → hash 0.
- **insert/remove:** O(1) ortalama. Collision → `ChainSentinel` +
  `$_chains`; zincir tek öğeye düşünce `settleChain` hızlı yola geri
  düşürür (F.11 deseni).
- **rebuildLookup:** filtre sonrası (`retain`/`removeWhere`) `$_index` +
  `$_chains` sıfırdan O(n) kurulur; `$_slots` anahtarları (slotKey)
  KORUNUR → sıra bozulmaz.
- **`$_nextSlot` reset EDİLMEZ** (clear'da da) — monoton; cezası ölçüldü
  (K-1 compaction notu).

## Test planı

- `tests/Collections/OrderedSetTest.php` — ctor/hızlı yol; K-2 eşitlik
  semantiği (`1`/`1.0`/`'1'`/`true` AYRI üye — SortedSet'ten fark); null
  üye; zayıf-hash (tüm anahtarlar tek hash) collision zinciri +
  settleChain + sıra; orta silme sonrası sıra; re-add → sona; iterator
  (LIVE + version, nested foreach, `key()` = indis); removeWhere;
  SetInterface tam sözleşme (self-aliasing dahil, K-6 sıra assertleri);
  `__clone` bağımsızlığı; asEnumerable/toArray.
- `tests/Regression/OrderedSetRegressionTest.php` — altın model: native
  array (insertion-order list + strict `in_array`) referansı; 10k int op
  + 5k string/null op + 5k ZAYIF-HASH op (sabit seed), her adımda
  `assertSame` (count + periyodik tam sıra).

## Benchmark planı

`tools/benchmark.php --scenario=orderedset`: build / contains / churn
(K=2000) / iteration (tam foreach) / ctor / küçük-N churn. Karşılaştırma
`HashSet` (aynı aile, sıra katmansız) + native referans (array +
`in_array`). Çift platform (Win + Docker `php:8.5-cli`), kural 34/34b/37.
Kaçış valfi: **göreli** eşik (34b) — churn > 3× native churn (aynı
platformda).

## Faz disiplini (F.11/F.12 deseni)

Karar (bu dosya) → implementasyon → üçlü kapı → benchmark (çift
platform) → README + `project_structure.md` → commit → changelog +
handover + KAPALI.

## İş planı

1. `src/OrderedSet.php` + `src/Iterators/OrderedSetIterator.php`
2. Testler (unit + altın model)
3. Üçlü kapı (analyse 0 + flow 22/22 + phpunit) — yeşil olmadan commit YOK
4. Benchmark `--scenario=orderedset` (Win) + Docker teyit
5. README + `project_structure.md` (+ K-10 isim ayrımı notu)
6. Commit → changelog + handover + KAPALI etiketi
