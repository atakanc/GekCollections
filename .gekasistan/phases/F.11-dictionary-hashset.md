# F.11 — Dictionary/HashSet motor yenilemesi (ikili katman)

**Durum: KAPALI (2026-10-11, commit `b925128`).** Dosya DONMUŞTUR —
düzeltmeler changelog'a kaydedilir.

Tarih notu: eski REFACTOR-PLAN bu fazları oturum tarihleriyle (10-07/10)
yazıyordu; aşağıdaki tarihler GIT tarihleridir (README §1.E kuralı).

İçerik: F.11-pre, pre.2, pre.3, pre.4, pre.5, pre.6 (tüm alt fazlar).
Sonuç: HashTable silindi; Dictionary + HashSet = "ikili katman" motor
(native array backing); in-place silme; çift platformda üçlü kapı yeşil
(553/19757).

---

## F.11-pre — Dictionary yeni motor ("native array backing") + HashTable SİLİNDİ — KAPANDI (2026-10-09)

- **KARAR (kullanıcı, 2026-10-06/07):**
  1. Eski iki motor (Dictionary: chaining+free list; HashTable: open
     addressing + double hashing) **aynı işi yapıyordu** → tek sınıf kalır,
     isim **`Dictionary`** (.NET alışkanlığı; `Hashtable` legacy;
     `Dictionary` algoritma-agnostik, `HashTable` motor-detayı).
  2. `HashTable` **tamamen silindi** (class_alias bile bırakılmadı — 1.0
     öncesi BC borcu yok).
  3. `Dictionary`'nin iç motoru **yeni mimari**ye geçti: "native array
     backing" — PHP native array'in kendisi asıl hashtable; sınıfın tablosu
     = `hash int → kısa zincir (native list)` haritası; öğe = **flat list
     `[key, value]`** ("k"/"v" anahtarlı dizi DEĞİL). Rehash/expand/
     load-factor/tombstone YOK (dış tablo PHP'nin C tarafı büyüme
     stratejisini kullanır; spike'siz).
- **Tetikleyici kanıt (workspace'de `pb_*` probe'ları):**
  - Eski motorlar native'e göre 15-35× gerideydi; farkın büyük kısmı
    **yapısal** (her op'ta PHP metot dispatch + hash çağrısı). Userland
    tavanı ~5-10× kabul edildi; hedef "değer önerisini koruyarak fiyatı
    düşürmek" (object/float/array key + comparer = native'in giremediği
    saha).
  - **`HashTable::removeByKey` KRİTİK BUG (silinmesi gerekçesi):** .NET
    tombstone'ı (`entry.key = null`) PHP'ye `$this->_buckets[$bn]["k"] =
    $this->_buckets;` olarak taşınmıştı; PHP array value-semantics → her
    collision-bitli kovada silme **tablonun TAM KOPYASINI** üretiyordu.
    Ölçüm: 100k int-key tablodan 1400 silme = **4.6 GB** (3.26 MB/silme);
    tam silme = OOM. `pb_ht_tombstone_probe.php`.
- **Benchmark (Windows, PHP 8.5.11, opcache_cli off, 7 tur+1 warmup, medyan,
  FAZ ISOLATION — her faz yalnızca kendi op'unu ölçer; `php playground.php
  bench`):**

  | İş (n=100k) | native | eski Dictionary | **yeni Dictionary** | oran (yeni/native) |
  |---|---|---|---|---|
  | int insert | 6.5 ms | 105.0 | **41.7** (416.7 ns/op) | 6.4× |
  | int lookup | 4.7 ms | 70.0 | **77.1** (770.7 ns/op) | 16.4× |
  | int remove | 5.1 ms | 64.7 | **43.9** (438.7 ns/op) | 8.5× |
  | str8 insert | 7.1 ms | 229.0 | **71.5** (714.6 ns/op) | 10.0× |
  | str8 lookup | 5.0 ms | 164.9 | **124.4** (1243.8 ns/op) | 25.0× |
  | object insert | — (native object key taşıyamaz) | ~226 (eski) | **60.7** (607.3 ns/op) | — |
  | object lookup | — | ~222 (eski) | **108.9** (1088.8 ns/op) | — |
  | küçük-N churn (n=50, ~100k op) | 5.1 ms | ~90 | **44.3** (443.5 ns/op) | 8.7× |
  | BELLEK 100k int-key (byte/öge) | 62.9 | 535.5 (eski) | **495.7** | 7.9× |

  - insert tarafı ~2.5-3.2× hızlandı; bellek 535→495.7 byte/öge
    (flat list düzeltmesi + free list yokluğu).
  - **Açık gözlem (mimari tartışma maddesi):** `DefaultEqualityComparer`
    (type-hash XOR + gettype çağrısı) sıcak yolda ~%30 maliyet taşıyor —
    int hızlı yolunda hash = `typeHash ^ value` (identity değil; 2 op +
    gettype + array lookup). Hafif comparer'lı playground kopyası
    insert'te 36.1 ms (yeni Dictionary 41.7 ms) → **int hızlı yolunun
    `getHashCodeObject` içinde `is_int → value` (saf identity) olarak
    yeniden yazımı** 1.1.0 adayı (hash uzayı değişir → yalnız pre-1.0
    yapılabilirdi; 1.0'da değişmez). (→ F.11-pre.2'de uygulandı.)
- **Semantik (F.7 kararları aynen korundu, değişim YOK):** null key ATAR
  (D3); duplicate ATAR (D2, argumentName 'key'); `offsetSet` = OVERWRITE;
  `offsetGet` yoksa `GekCollectionsException` ('Key not found.'), null
  offset ATAR; `removeByKey` null ATAR; `tryAddKeyValue` = null guard +
  containsKey (try/catch YOK). Null VALUE serbest.
  (→ F.11-pre.2'de `offsetGet` "yoksa null" kararıyla değişti.)
- **Gezinti:** `DictionaryIterator` 3 mod (Normal/OnlyKeys/OnlyValues);
  bucket sırasıyla İLERİ (native array'in insertion sırası); tekil
  hash'lerde eski insertion-order birebir; zincir içi sıra daima insertion
  order. Sıra sözleşme DEĞİL (içerik eşitliği sözleşmedir; F.5b deseni).
- **Kodu silinenler:** `src/HashTable.php`,
  `src/Iterators/HashTableIterator.php`, `src/Utils/DictionaryInsertionBehavior.php`,
  `src/Utils/NullRef.php`, `tests/Collections/HashTableTest.php` (19 test).
- **Kanıt (üçlü kapı, 2026-10-09):** analyse 0 hata (level 6, phpVersion
  80500'ye güncellendi — F.9'da kaçan tek satır) + flow 22/22 + **phpunit
  544 test / 18.464 assertion, 0 hata, 0 deprecation**.
- **Dokümantasyon:** README güncellendi (HashTable satırları silindi,
  benchmark tablosu yeni motorla, "honest guide" güncellendi).
- **Kalan:** ~~Linux (Docker) benchmark değerleri TBD~~ → **TAM
  (2026-10-11, F.11-pre.6):** README tablosuna işlendi (aşağıda).

## F.11-pre.2 — identity hash hızlı yolları + offsetGet "yoksa null" — KAPANDI (2026-10-09)

İki kullanıcı kararı, tek commit:

- **Karar 1 — `DefaultEqualityComparer` identity hızlı yolları:**
  `getHashCodeObject`'in başına `is_int → return $obj` ve
  `is_object → return spl_object_id($obj)` eklendi (eski yol: `gettype()` +
  tip-hash tablo bakımı + XOR + maske — sıcak yolda ~%30-50 maliyet;
  benchmark kanıtı F.11-pre bölümündeki Dictionary vs TestHashTable
  karşılaştırması). Hash uzayı DEĞİŞTİ (bilinçli, pre-1.0): int ve object
  anahtarlarda bucket indeksi artık saf identity. Doğruluk etkilenmez
  (equalsObjects `===`; çakışma zincirde çözülmeye devam ediyor).
  Yan etki 1: `HashSet`'in "sözleşme değil" iteration key'leri int/object
  öğelerde değişti (README'de belgeli). Yan etki 2 (bulundu + düzeltildi):
  `StringEqualityComparer::getHashCodeObject`'in non-string kolu inline
  kopya ifadedi (`getIntHashCode($obj,true) & mask`) — identity yolları
  eklendiğinde bu kolu 42 → `typeHash^42` üretip Default ile
  tutarsızlaştırdı (`ComparerTest::testStringEqNonStringDelegates`
  yakaladı); `EqualityComparer::Default()->getHashCodeObject($obj)`
  delegasyonuna çevrildi (tek kaynak — tekrar asla kaymaz).
  Benchmark etkisi (Windows, n=100k, medyan): int insert 41.7→**30.4**,
  int lookup 77.1→**51.0**, int remove 43.9→**30.7**, object insert
  60.7→**37.4**, object lookup 108.9→**65.1**, küçük-N churn 44.3→**31.1**
  ms. (str8 değerleri ölçüm gürültüsü içinde: 71.5→79.7 / 124.4→130.4 —
  identity yolu string'i etkileyemez; 7 tur medyanı arası varyans.)
- **Karar 2 — `Dictionary::offsetGet` "YOKSA NULL":** .NET
  `KeyNotFoundException` atma davranışı KALDIRILDI; `$d['yok']` artık
  `null` döner (PHP native array ruhu; native'ten tek fark = uyarı yok).
  Null offset de `null` (asla atmaz). Varlık ayrımı: `isset` /
  `containsKey` / `tryGetValue` (null value ile "yok" ayrımı yalnız
  bunlarda). Test: `testOffsetGetMissingThrows` →
  `testOffsetGetMissingReturnsNull` + `testOffsetGetNullValueVsMissing`
  (null-value vs missing ayrımı).
- **Kanıt (üçlü kapı):** phpunit **545 test / 18.475 assertion**, 0
  deprecation; analyse 0; flow 22/22. README güncellendi (hash tablosu +
  exception örneği).

## F.11-pre.3 — Dictionary "ikili katman" motoru (kullanıcı algoritması) — KAPANDI (2026-10-10)

**Kullanıcı algoritması:** proje kökünde `algoTest.php` (`SimpleDictionary`,
saf PHP, kütüphane bileşensiz). Çekirdek fikir: **çakışma olmayan yol SIFIR
ek katman** — `data[hash] = [key, value]` doğrudan; çakışmada ikinci
katman (`conflitData`) devreye girer. F.11-pre.2'den kalma motorumda zincir
dizisi **her zaman** vardı (`_buckets[hash] = [[k,v]]`) — her insert/
overwrite'te gereksiz iç dizi başlığı + kopya bedeli.

**Doğrulama (port öncesi):** 4 düzeltme (noktalı virgül; overwrite kolunda
eksik `return` — sessiz double-insert; indeksli for→foreach; ctor'a
`?callable $hashFn` — collision katmanına ulaşmak için zayıf hash
enjeksiyonu). `workspace/algo_diff_test.php` **farklı test**: bağımsız
referans (native array) karşısında 60k + 30k zayıf-hash rastgele operasyon
(int/str/object/float/bool/array anahtarlar) + 15 kenar vakası → **0 hata**.

**Port (kütüphane kurallarına):** D2 (addKeyValue duplicate **atar**;
offsetSet overwrite — taslaktaki tek yol ikiye bölündü), D3 (null key
`GekInvalidArgumentException`; containsKey/offsetExists(null)=false;
offsetGet(null)=null), `ChainSentinel` **static singleton** (taslaktaki
instance `ConflitPlaceHolder`'ın yerine — küçük-N churn bedeli), comparer =
`DefaultEqualityComparer` (taslaktaki `EqualHelper` port edilmedi —
EquatableInterface + resource dağıtımı + identity yolları orada).

**Karne (`workspace/algo_bench.php`, F.11-pre.2 sonrasına karşı, n=100k
medyan):**

| İş | F.11-pre.2 motoru | **ikili katman** |
|---|---|---|
| int insert | 30.4 | **26.6** |
| int lookup | 51.0 | **44.9** |
| int remove | 30.7 | **27.4** |
| str8 insert | 71.5 | **62.1** (F.11-pre.4 ile **43.3**) |
| str8 lookup | 112.8 | **112.8** (F.11-pre.4 ile **72.9**) |
| str8 remove | 69.0 | **63.1** (F.11-pre.4 ile **44.2**) |
| bellek (byte/öge) | 495.7 | **279.9** (native 62.9) |

**Test:** `tests/Regression/DictionaryCollisionRegressionTest` (YENİ, 8
test) — zayıf hash enjeksiyonu (custom comparer, kütüphanenin resmi yolu)
ile collision katmanı en sert koşulda: %100 çakışma (500 öge tek bucket,
tam insert/lookup/remove), 100 bucket × 10 öge, `settleChain` tek-öge
geri-düşümü, iterator/toArray/toList katman kapsamı. crc32-çifti normal
hash 100k'da 0 çakışma ürettiği için normal testler bu katmanı ASLA
tetikleyemezdi — bu test dosyası katmanın tek gerçek muhafızı.

**Kanıt (üçlü kapı):** phpunit 553/19.757, analyse 0, flow 22/22.
Commit `a3061e2`.

## F.11-pre.4 — string hızlı yolu + float string temsil hash — KAPANDI (2026-10-10)

- **string SICAK YOLU:** `DefaultEqualityComparer::getHashCodeObject` →
  `is_string` dalı artık **direkt** `strGetIntHashCode & mask`. Eski yol
  (`getIntHashCode(obj, true)`) strGetIntHashCode + `gettype()` +
  typeHash tablo bakımı + XOR + maske = **346.3 ns/op**'ti; yeni yol
  **114.8** (mikro-ölçüm `workspace/pb_hash_micro.php`, 200k str8).
  `gettype`/typeHash string'ler için SABIT bir XOR idi — distinctness
  etkilemez (1000 aynı önekli anahtar → 1000 farklı hash; regresyon
  testleri yeşil), çıkarılabilir.
- **float:** `HashCodeHelper::getIntHashCode` float kolu **bit-pattern
  (pack/unpack) yerine string temsil + crc-cifti** (algoritma deseniyle
  aynı yol). PHP 7.1+ float-to-string **round-trip GARANTİLİ** (kısayol
  temsil): farklı double → farklı string → farklı hash (tutarlılık
  korunur; 1000 float distinct hash regresyonu yeşil). Yan fayda: `unpack`
  + ölü `Enumerable::wrap->aggregate` kolu (64-bit'te `count()` hep 1 →
  asla çalışmazdı) silindi. `-0.0`/`0.0`: ikisi de `"0"` → aynı hash
  (=== ile eşit — deneyle kanıtlandı; eski yol da tutarlıydı ama bu yol
  daha ucuz).
- **Karne (n=100k medyan, F.11-pre.3'e karşı):** str8 insert
  62.1→**43.3**, str8 lookup 112.8→**72.9**, str8 remove 63.1→**44.2**.
  int/object: değişim yok (identity yollar aynı). Bellek değişmedi
  (279.9 byte/öge).
- **Kanıt (üçlü kapı):** phpunit 553/19.757, analyse 0, flow 22/22.
  Commit `7cc1a13`. README güncellendi (benchmark tablosu + float hash
  satırı + honest guide oranı + test sayıları).

## F.11-pre.5 — HashSet iki-katman motor + in-place silme — KAPANDI (2026-10-10, commit `98f6918`)

**Karar süreci (kullanıcı + ajan):**
1. `algoTest.php`'de kullanıcı `SimpleDictionaryV2` yazdı (tek tablo;
   çakışma slotu `ConflitData` nesnesi; static prototype + `clone` ile
   `create()`). V1 vs V2 A/B (workspace `f11_v1v2_compare.php`;
   doğruluk kapısı: 5 anahtar tipi × karışık op, bağımsız sade-liste
   referansına karşı — iki sınıf BİREBİR çıktı):
   - Sıcak yol (n=100k): EŞİT (21-40 ms aralığı, gürültü içinde).
   - Bellek: BİREBİR (int 251.7 / str8 293.6 byte/öge).
   - Çakışma insert: V1 ~%18 ÖNDE (V2 promosyon bedeli).
   - Çakışma remove: V2 ~1.75-1.9× ÖNDE (V1 `$tempArr` kopya +
     `array_values`; V2 yerinde mutasyon).
2. **Kullanıcı sorusu:** `create()`/clone yerine `new` → FARK YOK
   (prototype boş nesne; `clone` ≈ `new`). Bedel nesne oluşturmada değil,
   zincir erişimindeki property hop'larında.
3. **Kullanıcı kararı:** V1 tarafında + "remove'daki `tempArr`
   kısmını kullanmayıp ana array üzerinden işlem yaparsak remove da
   V2'den hızlı olur" + "HashSet'e v1 algoritmasını uygulayabilirsin".
4. **Uygulama + ölçüm:** V1 taslağına in-place silme (referans mutasyon)
   → remove **12.2 → 7.0 ms** (V2 7.0 ile birebir; kullanıcı haklıydı).
   Aynı düzeltme kütüphane `Dictionary`'ye de taşındı
   (`removeByKey` + `removeAndOutValue`: `$chain = &$this->_chains[$hash]`).

**HashSet portu (kütüphane):**
- Eski motor SİLİNDİ: `_buckets`/`_entries` (free list + prime resize +
  bagli kova zincirleri), `resize`/`trimExcess`/`initialize`/
  `ShrinkThreshold`/`StartOfFreeList`/`_freeList`/`_freeCount`/`_version`.
- Yeni: `_data[$hash] = TValue | ChainSentinel` + `_chains[$hash] =
  list<TValue>` + `settleChain` (Dictionary deseni birebir; öğe
  `value`). `count()` = `$_count` (free-list düzeltmesi kalktı).
- **BULUNAN BUG (test yakaladı):** `StressAndEdgeCaseTest::testLargeNumbers`
  — `crc32(strrev($s)) << 32` üstyarı → negatif hash; PHP native array
  NEGATİF int anahtarını `|value|`'ye normalize eder → `-PHP_INT_MAX`
  ve `PHP_INT_MAX` aynı slot → **PHP_INT_MAX'ın kendisiyle hash
  çakışması** (slot'ı kapıyor, değer zincirde aranmaz) → 10k
  `PHP_INT_MAX` eklemede 1 öge KAYBI (count 9999). Düzeltme: `hashKey()`
  = sign bit temizliği (`< 0 ? $hash & 0x7FFFFFFFFFFFFFFF : $hash`) —
  eski motorun `getBucketRef` kuralı; sonuç [0, PHP_INT_MAX] (native
  anahtar olarak güvenli), eşit hash → eşit anahtar (sözleşme korunur),
  normalizasyon çakışmaları zincirde çözülür. **DERS:** native array'i
  asıl tablo yapan motorlarda hash→anahtar haritası tek yönlü olmak
  zorunda.
- **Set operasyonları değer-tabanlı yeniden yazıldı** (BitHelper
  slot-mark mekanizması entries-indeksli motorun kalıntısı idi — yeni
  motorda "slot indeksi" tanımı yok):
  - `symmetricExceptWithIterable`: `addIfNotPresent` + `both[]` listesi
    (var olan → sil; eklenen → kal — .NET `SymmetricExceptWith`
    semantiği `(A∪B)\(A∩B)`).
  - `intersectWithIterable`: keep-set (aynı comparer) + tek geçiş filtre.
  - `checkUniqueAndUnfoundElements`: `findItemIndex` artık HASH
    döndürüyor (eski: entries-indeksi) → aynı hash'i paylaşan FARKLI
    değerler aynı indeksi paylaşırdı → **iki kademe**: hash +
    `equalsObjects` (zayıf-hash comparer'da tek bucket'ta 100k değer
    olurdu).
  - `intersectWithHashSetWithSameComparer`/`removeWhere`:
    `array_keys` snapshot iterasyonu (foreach sırasında `_data`
    mutate edilmez — `settleChain` yerinde unset yapabilir).
- **Kapasite kavramı kalktı** (resize/trimExcess yok); ctor `$capacity`
  bilgi amaçlı (negatif atar — sözleşme aynen). `ensureCapacity(int):
  int` bilgi amaçlı dolu sayı döndürür (BC: imza aynen).
- `constructFrom` = 3 dizi ataması (COW). `tryGetValue` doğrudan tablo
  okuması. `createIterator` = generator (hash → öğe; anahtar contract
  DEĞİL — README notu aynen geçerli). `addIfNotPresent(mixed, &int):
  bool` imzası KALDI (internal; `&location` = hash, contract değil).
- `HashSetIterator` DOKUNULMADI (createIterator'ı sarar; `tempIterator`
  `?Iterator` — `\Generator`'a uyumlu).

**Kararname (Windows, PHP 8.5.11, opcache_cli off, n=100k, med ms;
workspace `f11_set_old_new_bench.php` + `tools/benchmark.php
--scenario=set`):**

| İş | eski HashSet | **yeni HashSet** | native array |
|---|---|---|---|
| int add | 77.0 | **16.4** (bench suite: 21.0) | 5.0 |
| int contains | 35.3 | **17.6** (22.3) | 5.4 |
| int remove | 39.8 | **16.0** (21.3) | 5.0 |
| str8 add | 131.8 | **36.4** (35.6) | 6.4 |
| str8 contains | 77.5 | **35.1** (36.6) | 5.5 |
| str8 remove | 81.2 | **33.3** (36.0) | 5.7 |
| bellek int (byte/öge) | 545.3 | **41.9** | — |
| bellek str8 (byte/öge) | 545.3 | **62.9** | — |
| churn (n=50, 100k op) | 41.1 | **17.7** | — |

(Hızlanma: int 2.0-4.7×, str8 2.2-3.6×, bellek 8.7-13×.
`tools/benchmark.php` değerleri kendi workload'unda (sequential,
anti-DCE) — metodoloji DEVELOPMENT_GUIDELINES §3/34.)

**Kanıt (üçlü kapı):** analyse 0 + flow 22/22 + **553/19757**, 0 hata.

**README:** "The collections" tablosu `HashSet` Base → "Native array +
chaining"; "Measured reference"'e HashSet tablosu eklendi (Windows;
Linux değerleri F.11-pre.6'da dolduruldu).

**Geçici dosyalar (workspace, görev bitti — silinebilir):**
`f11_v1v2_compare.php`, `f11_mem_probe.php`, `f11_set_old_new_bench.php`,
`f11_set_mem_probe.php`, `f11_fix_hsold*.php`, `hs_old/`,
`algoTest.before-v2-new.php`, `f11_commit_msg.txt`, `hs_test.txt`.
Proje kökü `algoTest.php` (kullanıcı müsvetteleri) — **gitignore'a
eklendi** (commit `505f554`; motor kütüphanede, taslağın git karşılığı
yok).

## F.11-pre.6 — Linux (Docker) benchmark + üçlü kapı (F.11-pre.5 motoru) — KAPANDI (2026-10-11)

**Kanal (workspace `f11_linux_gate.sh`):** ro mount'lu `/src` + workspace
mount'lu betik. Composer image'da YOK → betik içinde `getcomposer.org`
installer ile kuruldu + `/app`'e kopyalanıp `composer install` (ro
mount'a yazılamaz — `cp -r /src /app`; `.dockerignore` vendor'ı dışarı
attığı için host vendor ASLA kullanılmaz, taze kurulur). Ders:
PowerShell `bash -lc "..."` quoting'i güvenilmez (backtick/parens yutma)
→ her zaman **betik dosyası + LF** (CRLF bash'i patlatır —
`f11_lf_fix.php` ile LF'ye çevir; hata defterinin Docker kanalı maddesi).

**Sonuç (Linux, Docker `php:8.5-cli`, ICU 76.1, opcache_cli off, n=100k,
medyan):**
- Üçlü kapı YEŞİL: analyse 0 + flow 22/22 + **553/19757** (F.11-pre.5
  motoru Linux'ta da düz).
- Dict (med ms): int insert/lookup/remove = 11.6/13.3/11.4 (native
  2.9/2.6/2.6 → oran 4.4-5.1×); str8 = 22.7/25.0/26.5 (native
  5.1/2.9/3.1 → oran 4.4-8.9×).
- Set (F.11-pre.5 motoru, med ms): int add/contains/remove = 9.4/10.8/9.7
  (native 2.9/2.6/2.5 → oran 3.3-4.3×); str8 = 24.2/25.2/22.9 (native
  5.6/3.3/3.4 → oran 4.3-7.6×).
- **Göreli sıralama iki platformda AYNI** (native ≫ HashSet ≈
  Dictionary; mutlak oranlar Linux'ta biraz daralıyor — platform farkı,
  karar değişmiyor: int/string anahtar + performans = native array).
- README: "Measured reference" tabloları TBD'den çıktı (iki tablo);
  "honest guide" oranı 4.5-14× → **3-15×** (Linux'ta dar alan).

**Kalan (F.11 ailesi):** YALNIZCA YAYIN — v1.0.0 tag + GitHub push +
Packagist (F.12 sonrasına ertelendi, kullanıcı kararı 2026-10-10).
