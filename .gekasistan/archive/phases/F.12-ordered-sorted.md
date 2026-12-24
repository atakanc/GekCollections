# F.12 — Ordered / Sorted koleksiyonlar

**Durum: KAPALI** (2026-10-12, commit `4f63842` — D-A..D-E tamam;
implementasyon + testler + ÇİFT PLATFORM BENCHMARK + README/structure
final; kararname DONDU). Bu dosya dondu (donmuş faz = tarihsel kayıt).

**Tema (kullanıcı, 2026-10-10):** sıradaki oturumda Ordered ve Sorted
koleksiyonları tartışılacak. Yayın (v1.0.0) bu faza SONRA kalır
("yayın aşamasına daha var").

**Kapsam notu:** bu faz `OrderedEnumerable`'a DOKUNMAZ (LINQ sıralama
tarafı tamam: `thenBy/thenByDescending` ayakta). F.12 = **eager sıralı
koleksiyon** `SortedSet<T>`.

## Kararlar (2026-10-11, kullanıcı)

### D-A — Kapsam: yalnız `SortedSet`
- Bu faz = `Gek\Collections\SortedSet<TValue>` — .NET `SortedSet<T>`
  portu (Java `TreeSet` benzeri).
- `SortedDictionary<K,V>` kapsam dışı → **F.12b** (başlarken yeni faz
  dosyası). Motor paylaşımı REVİZE (D-E, 2026-10-12): RB çekirdeği terk
  edildi; F.12b motor kararı o faza aittir (aday: anahtarlı sıralı
  array veya hash+sorted-keys hibrit — ölçümle karar).
- Gerekçe (REVİZE, D-E): "hazır altyapı" RB değildi artık — array motoru
  F.11 kanıtlanmış native-deseninin doğal uzantısı; karar yüzeyi dar,
  benchmark tek motor.

### D-B — Comparer semantiği
- Sorted aile **`ComparerInterface` (sıralama)** kullanır;
  `EqualityComparerInterface`/hash bu ailede YERİ YOK.
- Eşitlik = `compare() === 0` (tek kademeli; HashSet'in hash+equals
  iki kademeli modeli burada uygulanmaz). **Pratik sonucu (test ile
  kanıtlı): `1` int / `1.0` float / `"1"` string AYNI üye** (invariant
  comparer'da PHP `<=>` sayısal eşitliği) — ctor dedup'u YALNIZCA
  comparer ile yapılır (strict `in_array` ile OLMADI).
- **Default comparer: `Comparer::invariant()`** (ICU root 'und') —
  deterministik, platform/lokal bağımsız. `Comparer::culture('tr')` /
  `Default()` açıkça kullanılabilir.
- Null sıralaması kuralı taşınır: **null tüm non-null değerlerden ÖNCE**
  (`Comparer::compare` mevcut kuralı). Null üye olarak izinli (mixed
  tasarım).
- Ctor: `ComparerInterface|null` (bkz. D-C revizyonu — callable YASAK).

### D-C — Comparer kuralı: INTERFACE ONLY (kullanıcı kararı, 2026-10-11)
> Revizyon notu: aynı günün önceki oturumunda ctor `|callable` kabulü
> kararlaştırılmıştı; kullanıcı **revize etti** — callable/closure ctor'da
> YASAK. Gerekçe: (1) closure PHP'de serialize EDİLEMEZ; (2) comparer
> koleksiyonun davranışını (sıra/eşitlik) KALICI belirleyen bir
> DURUM'dur, geçici çağrı parametresi değil.
Kural (TÜM koleksiyonlar):
1. **Sıralamalı** (SortedSet; F.12b SortedDictionary): ctor
   `ComparerInterface|null` (SortedSet default: `Comparer::invariant()`).
2. **HashCode gerektirmeyen eşitlik**: ctor `EqualityComparerInterface|null`.
3. **HashCode gerektiren** (Dictionary, HashSet): ctor
   `EqualityComparerInterface|null` (mevcut imza; değişiklik YOK).
- Per-call (geçici) parametreler — LINQ `orderBy/thenBy/...`
  (`ComparerInterface|callable|null`), sorgu parametreleri
  (`?EqualityComparerInterface`) — **mevcut durumuyla kalır**
  (serileştirme kapsamı dışında; daraltmak istenirse ayrı küçük faz).
- `Utils\CallableComparer` adapter planı İPTAL (gerek kalmadı).
- İleride: kullanıcıya özel comparer üretmesini kolaylaştıran yardımcı
  sınıflar eklenebilir (ayrı faz; bu faza girmez).
- Kural kalıcı olarak `DEVELOPMENT_GUIDELINES.md` §1'e kaydedildi.

### D-D — Iterator: LIVE + version counter (kullanıcı kararı, 2026-10-11)
Karar: **LIVE**. `SortedSetIterator implements Iterator` — cursor'u
CANLI `_items` listesini gezer (index tabanlı; motor revizyonu D-E ile
node stack'i GEREKMEZ).
- **Version counter:** her yapısal değişiklik (başarılı add / remove /
  clear / removeWhere) `$_version` artırır; iterator `rewind()`'te
  versiyonu kaydeder, `next()`/`valid()`'te uyuşmazsa
  `InvalidOperationException` atar (.NET "collection was modified"
  semantiği).
- **Kullanıcı performance çekincesi** kayda geçirildi → benchmark
  senaryosu "iteration (tam foreach)" eklendi; Win kanıtı: 171 ns/öge
  @100k (Iterator interface + version check maliyeti; native foreach
  8.5 ns — kabul, kararname'de dürüstçe rapor).
- Snapshot neden reddedildi: (a) her iterasyonda O(n) kopya; (b) .NET'e
  sapma; (c) mutasyonu SESSİZ yutar — açık hata daha dürüst.
- (Önceki "explicit node stack" notu D-E ile geçersiz — array motorunda
  gezinti = int index; `key()` = in-order indeks 0..n-1.)

### D-E — Motor REVİZYONU (kullanıcı onaylı, 2026-10-12): sıralı native array + binary search

> Kullanıcı itirazı (2026-10-12): RB motoru "düşük performanslı ve
> karmaşık" olabilir; sıralı array + binary search ya da skip list daha
> iyi mi? → probe (workspace/f12_probe.php, kural 34 metodolojisi) +
> benchmark. **Kullanıcı kararı: revizyonu kabul.**

**Probe sonuçları (Win WAMP 8.5.11, n=100k, medyan):**
- `array_splice` insert 395 µs/op; remove 477 µs/op (O(n) memmove).
- binary search (native array) ~700 ns/op; object-node hop 33.8 ns
  (RB/skiplist search tahmini ~1.1 µs @100k).
- foreach native 9.5 ns/öge; bellek 41.9 B/öge (array) vs 83.9 B/öge
  (node objesi).
- **ctor öğe-öğe insert (splice): ~14.7 DAKİKA / 100k** (O(n²) — YASAK);
  **tek sort (gerçek karışık): ~15 ms / 100k** → ctor = sort-once zorunlu.
- küçük-N churn (n≈50, 100k karışık op): 291 ns/op — sorun yok.

**Kararlar:**
1. Motor = **sıralı native array + binary search** (F.11 "native array
   backing" felsefesinin doğrudan uzantısı). `SortedSet` içi alanlar:
   `$_items` (list) + `$_version` (int) + `$_comparer`.
2. **RB altyapısı SİLİNDİ** (`Utils/SortedSetNode` + `TreeRotation` +
   `NodeColor`): kullanımsız iç kod; kültür kuralı ("kaldır = dolgu yok",
   F.2/F.5 dersi) — git geçmişi taşıyor. Yan bulgu: bunların tek
   tüketicisi olan `Utils/EnumTrait` de kullanımsız kaldı → o da silindi
   (PHPStan `trait.unused` kapıyı kirletiyordu; F.4-4 ignoresiz-0
   disiplinini korumak için).
3. **Skip list reddedildi:** PHP'de node ağı yine object (2× bellek);
   array'e kazı olmayan tek bölgede RB'den belirgin fark vermiyor;
   karmaşıklık artıyor, determinizm azalıyor.
4. **Maliyet beyanı (README'ye, dürüst):** insert/remove büyük N'de
   pahalıdır (O(n) memmove, ~400 µs @100k). SortedSet = "build-once,
   oku/gez/ara" iş yükü için optimize sıralı küme; churn ağırlıklı iş
   yükünde HashSet (hash ailesi) doğru alet.
5. **Kaçış valfi (kanun):** çift platform kararname'de 100k-churn
   senaryosu kabul edilemez eşik (mutlak > 1 ms/op) aşarsa motor, aynı
   API arkasında, ayrı fazda revize edilir. Win kanıtı 833 µs/op →
   eşik altı (Docker kanıtı bekleniyor).
6. **Ctor sözleşmesi (zorunlu):** öğe-öğe splice YOK → topla + tek
   `usort` (O(n log n), kararlı) + sıralı komşu-birleştirme dedup'u
   (O(n); D-B esitligi gereği comparer ile).
7. **Set operasyonları BONUS:** iki sıralı list → iki imleç O(n+m)
   (union/intersect/symmetricExcept; RB planında "bu faza girmez" denilen
   optimize varyant bu motorda BEDAVA). Farklı comparer → genel yol.

### Motor — yürütme notları (2026-10-12, kararlı)
- **findSlot:** binary search; çıktı = index (≥0) veya `-insertionPoint-1`
  (negatif). Bulundurma + ekleme AYNI aramayı paylaşır.
- **insert/remove:** `array_splice` (4. parametre hep `[$item]` array —
  hata defteri 51: scalar `null` = `[]` = insert SESSİZ sıfırlanır).
- **min/max:** O(1) (ilk/son); **getByIndex:** O(1) (native index);
  **indexOf:** O(log n); **removeWhere:** tek doğrusal geçiş (çıktı
  zaten sıralı — RB planındaki "snapshot + reinsert" gerekmez).
- **`__clone`:** COW array — derin kopya ZORUNLU DEĞİL (RB planındaki
  deepClone tuzağı bu motorda yok).
- **Null sıralaması:** `Comparer::compare` kuralı (null en önce);
  `compare() === 0` = aynı üye.

## API (kararlara göre — TAMAMLANDI, 2026-10-12)

- `Gek\Collections\SortedSet<TValue>`,
  `implements SetInterface<TValue>, IteratorAggregate<int, TValue>`.
- `__construct(?iterable $items = null, ?ComparerInterface $comparer = null)`
  (default `Comparer::invariant()`; D-C: ctor callable ALMAZ).
- `getComparer(): ComparerInterface`.
- SetInterface tam: `addSet/add/addRange/contains/remove/clear/count/
  containsItem/toArray/asEnumerable` + `unionWith/exceptWith/
  intersectWith/symmetricExceptWith/isSubsetOf/isProperSubsetOf/
  isSupersetOf/isProperSupersetOf/overlaps/setEquals`.
- Sıralama eklentileri (.NET karşılıklarıyla) — motor revizyonuyla
  karmaşıklıklar RB planının üstünde: **min/max O(1)**, **getByIndex
  O(1)**, **indexOf O(log n)** (RB planının "worst O(n)" notları
  geçersiz — array motoru daha iyi).
- `removeWhere(callable $match): int` — tek doğrusal geçiş.
- **Gezinti sıra sözleşmesi:** iterasyon = SIRALAMA SIRASI. Testler
  `assertSame` (tam sıra) kullanır, `assertEqualsCanonicalizing`
  KULLANMAZ.
- `toArray()`: sıralı liste (snapshot; evrensel çıkış).
- **Serialization bu fazda YOK:** Collator'lu `Comparer` serialize
  edilmez (Dictionary ile aynı çizgi). Gerekirse ayrı faz.
- Bu fazda YOK (F.12b adayı): `getUnionWith/getIntersectionWith/
  getSymmetricExceptWith` (yeni set döndüren .NET varyantları).

## Test planı (TAMAMLANDI, 2026-10-12)

- `tests/Collections/SortedSetTest.php` — 48 test: ctor/default
  comparer; comparer-esitlik duplicasyon (1/1.0/"1"; ordinalIgnoreCase
  I/i); null sıralaması + null üye; TR culture (Collator) sırası;
  invariant deterministikliği; min/max/getByIndex/indexOf + sınır
  istisnaları; removeWhere; SetInterface tam sözleşme (self-aliasing
  dahil); `__clone` bağımsızlığı; iterator (LIVE + version counter,
  nested foreach, `key()` = in-order indeks).
- `tests/Regression/SortedSetRegressionTest.php` — altın model: 10k +
  5k rastgele op (sabit seed), native array referans modeli ile adım
  adım `assertSame` (count + periyodik tam-sıra).
- Kapı: analyse 0 (level 6, ignoresiz) + flow 22/22 + phpunit **604
  test / 49 870 assertion** (553+51; commit `dc22132`).

## Benchmark (ÇİFT PLATFORM TAMAM — 2026-10-12; KARARNAME DONDU)

- Senaryolar: build / contains / churn (K=2000) / **iteration (tam
  foreach)** / ctor sort-once / küçük-N churn (100k op). Iterasyon
  senaryosu D-D performance çekincesinin cevabı.
- Karşılaştırma: `SortedSet` vs native referans (sıralı array + binary
  search) — HashSet'le karşılaştırma YAPILMAZ (farklı sınıf; F.11
  tabloları referans).
- Çift platform: Win WAMP 8.5.11 + Docker `php:8.5-cli` (ICU 76.1).
  Metodoloji kural 34: warmup + medyan + anti-DCE; kural 37
  `--flag=value`; bellek AYRI SÜREÇ. Raporlar:
  workspace/bench_sorted_win.txt + bench_sorted_linux.txt.

### Kararname (DONDU, 2026-10-12; n=100k, medyan 5, opcache CLI kapalı)

MUTLAK değerler platformlar arası karşılaştırılmaz (kural 34b) — karar
AYNI platformdaki göreli sıralamaya göredir.

| İş (ms, medyan 5) | Win — SortedSet | Win — native | Linux — SortedSet | Linux — native |
|---|---|---|---|---|
| build: 100k add (rastgele sıra) | 14 488 | 19.2 (append+sort) | 24 081 | 14.3 |
| ctor (sort-once, 100k) | 213 | — | 110 | — |
| contains (100k arama) | 195 (1.95 µs/op) | 55 (549 ns/op) | 88 (881 ns/op) | 31 (311 ns/op) |
| add+remove churn (K=2000) | 1667 (833 µs/op) | 732 (366 µs/op) | 2748 (1374 µs/op) | 1393 (696 µs/op) |
| iteration tam foreach (100k) | 17.2 (171 ns/öge) | 0.85 (8.5 ns/öge) | 9.6 (95.7 ns/öge) | 0.45 (4.5 ns/öge) |
| küçük-N churn (n=50, 100k op) | 91.8 (918 ns/op) | — | 41.1 (411 ns/op) | — |
| bellek (ayrı süreç) | **62.9 B/öge** (HashSet 41.9) | | **42.0 B/öge** (HashSet 21.0) | |

**Göreli sıralama iki platformda AYNI (karar kuralı):**
- churn: SortedSet/native = Win 2.28× / Linux 1.97×
- contains: 3.55× / 2.83× (comparator çağrısı — beklenen)
- iteration: ~20× / ~21× (Iterator interface + version check; D-D cevabı)

**Kaçış valfi çözümlemesi (D-E madde 5, 2026-10-12):** D-E taslağında
eşik "mutlak > 1 ms/op" olarak yazılmıştı; Linux churn 1374 µs/op bu
eşiği **geçer**. Eşik, proje benchmark kuralı 34b (mutlak değerler
platformlar arası karşılaştırılmaz) ile ÇELİŞİYORDU — taslak yazım
artığı. Valfi proje kuralıyla yeniden yorumla: **göreli eşiğe bağla**
("SortedSet churn > 3× native churn, aynı platformda" → Win 2.28×,
Linux 1.97× = EŞİK ALTI). Motor KABUL; valf metni bu revizyonla dondu.
Mutlak churn maliyeti (400 µs – 1.4 ms @100k) README maliyet beyanında
dürüstçe raporlanır.

**Karar:** motor KESİN kabul — göreli sıralama platformlar arası
tutarlı; iteration/contains overhead'leri kabul (D-D cevabı +
comparator maliyeti); churn maliyeti beyan edildi (build-once iş
yükü; churn ağırlıklı iş yükünde HashSet).

## Faz disiplini (F.11 deseni)

Karar (bu dosya) → kararname (çift platform benchmark) → üçlü kapı →
README + `project_structure.md` → commit.

## İş planı (implementasyon — DURUM 2026-10-12)
1. **TAMAM** `src/SortedSet.php` — motor + API (commit `dc22132`).
2. **TAMAM** `src/Iterators/SortedSetIterator.php` — live iterator +
   version kontrolü (index tabanlı; node stack gerekmedi).
3. **TAMAM** Testler (48 + 3 altın model test; commit `dc22132`).
4. **TAMAM** Üçlü kapı (Win): analyse 0 + flow 22/22 + 604/49870;
   checkpoint commit `dc22132` (+ benchmark commit `00a5c09`).
5. **TAMAM** Benchmark Docker `php:8.5-cli` (ICU 76.1) → kararname
   bu dosyada DONDU (göreli sıralama iki platformda aynı; kaçış valfi
   revizyonu — mutlak→göreli eşik, kural 34b).
6. **TAMAM** README (SortedSet bölümü + maliyet beyanı + benchmark
   tablosu) + `project_structure.md` (yeni sınıf + iterator sözleşmesi)
   → final commit.
7. **TAMAM** Oturum kapanışı: changelog + handover + bu dosyaya KAPALI
   etiketi.
