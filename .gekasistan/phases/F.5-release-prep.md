# F.5 — README + yayın hazırlığı (F.5a, F.5b, F.5c, F.5d)

**Durum: KAPALI (README commit `725ce14`; F.5d commit `21c3f6b`).**
Dosya DONMUŞTUR. Kalan tek parça = YAYIN (v1.0.0 tag + push + Packagist)
— bu F.12 sonrasına ertelendi (kullanıcı, 2026-10-10); tag durumu
`session_handover.md`'de izlenir.

---

## F.5a — Yayın öncesi benchmark + Queue yeniden mimarisi — KAPANDI (2026-10-01)

- **KARAR 1 (kullanıcı): `QueueInterface` .NET sadakatiyle DAR KALIYOR**
  (`extends CollectionInterface` YAPILMADI). Gerekçe: .NET'te `Queue<T>`
  bilinçli olarak `ICollection<T>` değil, `IReadOnlyCollection<T> +
  IEnumerable<T>` dir; FIFO semantiğinde serbest `add/remove` tuhaftır.
  Orta noktaya `asEnumerable()` zaten var. LSP duvarının
  `CollectionInterface::add(mixed)` ile
  `SplDoublyLinkedList::add(int,mixed)` arasında fatal olduğu minimal
  repro ile kanıtlandı (hata defteri 35).
- **KARAR 2 (kullanıcı): array tabanlı `Gek\Queue` SİLİNDİ.** Benchmark
  iki platformda kararlı: 100k dequeue'da array `array_shift` ~3.5-4.1
  sn, SPL ~2-5 ms (~700-1800× fark). Array sürümün varlık sebebi
  (collection konfor metotları) dar arayüz kararıyla birlikte
  değersizleşti.
- **KARAR 3 (kullanıcı): `QueueSpl` → `Gek\Queue` İSİM DEVRİ.**
  `src/QueueSpl.php` silindi; `src/Queue.php` artık `extends SplQueue` +
  `implements QueueInterface` (dar arayüz). Eklenenler:
  `__construct(iterable $items = [])` (kaynak KOPYASI), `enqueue()`
  (push alias), `peek()` (boşlukta `null` — eski sözleşme, hata
  defteri 38), `clear()` (sayac tabanlı döngü), `toArray()` (FIFO,
  anahtarsız; sözleşme-dışı konfor), `count()` override (hata defteri
  29 sonsuz-yineleme kesicisi; regression testi sigorta).
- **KARAR 4 (kullanıcı): `Spl\Queue` ince sarmalayıcı ailesi AYNI KALDI**
  (dokunulmadı).
- **Test dönüşümleri:** `QueueTest` dar arayüze göre daraltıldı
  (13→9 test; `add/addRange/contains/remove` testleri SIFIRLANDI),
  `SplWrapperRegressionTest` + `ToArrayContractTest` → `Queue`
  referansları (QueueSpl testleri `Queue`'e birleştirildi; toArray
  tüketmeme assert'i eklendi). Stress/integration testleri
  dokunulmadı (yalnızca enqueue/dequeue/peek/count/iterator
  kullanıyor).
- **Yeni kalıcı dosyalar:** `Dockerfile` (`php:8.2.4-cli`, native WAMP
  PHP 8.2.4 ile BİREBİR aynı patch; image'da composer YOK → benchmark
  inline PSR-4 fallback ile çalışır), `.dockerignore`,
  `tools/benchmark.php` (queue+stack; 1 warmup + N tur; medyan;
  anti-DCE; `--scenario/--n/--iterations/--report`), `composer.json`
  `benchmark` scripti, `.gitignore` `/bench/`. Ölçüm metodolojisi
  kuralları: DEVELOPMENT_GUIDELINES §3/34.
- **ÖLÇÜM SONUÇLARI (n=100000, 7 tur + 1 warmup, opcache_cli kapalı):**
  - Windows (WINNT): eski array Queue pop = 3478.6 ms; QueueSpl pop =
    4.9 ms (~710×); SPL push ~4.8 ms, array push ~6.4 ms.
  - Linux (Docker/WSL2): eski array Queue pop = 4095.9 ms; QueueSpl
    pop = 2.3 ms (~1780×); SPL push ~2.4 ms, array push ~2.7 ms.
  - Stack: array pop 8.9 ms (Win) / 4.1 ms (Linux) vs Spl\Stack 4.9 /
    2.4 ms.
  - **Sıralama İKİ platformda AYNI:** push tarafında SPL ~%10-30 üstün;
    pop tarafında array Queue 2-3 büyüklük sırala arkada. Platform
    (Windows/WSL2/VM) mutlak rakamları değiştirir, sıralamayı
    değiştirmez.
- **Uygulama sonrası doğrulama (yeni `Queue`, n=100000, 7 tur):**
  - Windows: pop 5.2 ms / push 6.5 ms (eski array: 3478 ms pop).
  - Linux (Docker): pop 2.4 ms / push 3.0 ms (eski array: 4096 ms
    pop).
  - `Spl\Queue` ince wrapper ile fark ~%0-25 (enqueue/dispatch); her
    iki platformda aynı hız sınıfında.
- **Raporlar:** `bench/bench-WINNT-php-8-2-4-*.txt` (gitignore; çalışma
  makinesinde) + Linux çıktısı oturum transkriptinde (ro mount).

## F.5b — HashTable mixed sabitlemesi + exception düzeltmesi — KAPANDI (2026-10-02, git tarihi)

- **KARAR (kullanıcı): `HashTable` NON-GENERIC sadakat.** .NET'te
  `Hashtable` non-generic (değerler `object`). PHPStan generic beyanları
  (`@template TKey/TValue`) KALDIRILDI; tüm akışlar `mixed` ile
  sabitlendi:
  - `HashTable`: `@implements DictionaryInterface<mixed,mixed>` +
    `IteratorAggregate<mixed,mixed>`; `_buckets`, ctor param,
    `getBuckets`, `getKeys/getValues`, `toList`, `asEnumerable`,
    `addRange`, `getIterator`.
  - `HashTableIterator`: `@template` KALDIRILDI → `Iterator<mixed,mixed>`.
  - Gerekçe: generic tip akışı isteniyorsa `Dictionary<TKey,TValue>`
    (generic; .NET `Dictionary<TKey,TValue>`) kullanılır. **Not:**
    `HashTable` generic iken level-6'da 8 hataya neden oluyordu
    (phantom `Gek\Collections\TKey` class.notFound + `Enumerable` ctor
    arg mismatch); `mixed` ile 0. `Dictionary` generic KALDI (onun .NET
    karşılığı generic).
- **Exception düzeltmesi:** `HashTable::insert()` çift-anahtar yolunda
  `\http\Exception\InvalidArgumentException` atıyordu — `http`
  uzantısı olmayan ortamda **FATAL** ("Class not found"),
  `InvalidArgumentException` DEĞİL. Reprodüksiyon:
  `$t->addKeyValue('a',1); $t->addKeyValue('a',2)` →
  `Error: Class "http\Exception\InvalidArgumentException" not found`.
  Düzeltme: `Gek\Collections\Exceptions\InvalidArgumentException`
  (aynı dosyada importlu) + typo `"kry"` → `"key"`.
  Regresyon: `HashTableTest::testAddDuplicateKeyThrowsGekInvalidArgument`.
- **Karşılaştırma özeti (Dictionary vs HashTable):** aynı
  `DictionaryInterface`; farklı motor. `Dictionary` = .NET `Dictionary`
  (chaining + free list + ekleme-sırası gezinti + `offsetGet` yoksa
  istisna, zengin API: tryGetValue/removeAndOutValue/containsValue(?comparer)).
  `HashTable` = .NET `Hashtable` (open addressing + çift hashing +
  tombstone sentinel + **fiziksel kova tersi** gezinti + `offsetGet`
  yoksa `null`). Varsayılan `Dictionary`; `HashTable` sıralaması
  önemli olmayan / .NET `Hashtable` sadakati istenen yerde.
  (→ F.11-pre'de HashTable tamamen SİLİNDİ; detay
  `F.11-dictionary-hashset.md`.)
- **Kanıt (üçlü kapı):** analyse 0 hata + flow 22/22 + phpunit
  491/14322.

## F.5c — README öncesi öncelikli 5 konu (KAPANDI, 2026-10-02)

Kullanıcının belirlediği öncelikler; F.5 (README) BAŞLAMADAN önce ele
alındı. BEŞ KONUNUN TAMAMI KAPANDI.

### Konu 1 — Versiyonlama — KARAR (kullanıcı, 2026-10-02): ilk sürüm `1.0.0` + semver

Gerekçe: kütüphane hiç yayınlanmadı (dış tüketici yok) AMA API yüzeyi
bilinçli olarak donduruldu (F.1→F.5b kararları tamamı kullanıcı
onaylı) + sözleşme testleri var (ApiContractRegression, ToArrayContract,
FlowProbes 22 akış). `0.x` ("her şey kırılabilir") dürüst beyan DEĞİL,
çünkü API kararlı. Politikası:
- **MAJOR:** uyumsuz API değişikliği (metot imzası değişimi/silinmesi,
  arayüz/sözleşme değişimi — ör. `toArray` KVP seması).
- **MINOR:** geriye uyumlu ekleme (yeni sınıf/metot — ör. `SortedSet`;
  Red-Black altyapısı Utils'ta hazır: SortedSetNode/TreeRotation/
  NodeColor).
- **PATCH:** bug düzeltmesi, dokümantasyon, performans (davranış
  değişikliği yok).
- **Bilinçli istisna (dürüst not):** hash tabanlı iterator anahtarları
  sözleşme DEĞİLDİR — `HashSet::getIterator` anahtar olarak hash kodu
  üretir (`foreach ($set as $h => $v)`); `strGetIntHashCode` crc32'ye
  bu oturumda geçildi. Minor'da değişebilir.
- **Tag:** `v1.0.0` formatı (v önefli), ANNOTATE tag. Tag ZAMANI: F.5'te
  (README + sürüm beyanı hazır commit'e düşer) — şimdi değil.
- **`composer.json`'a `version` alanı YAZILMAZ** (Packagist git
  tag'leri türetir; elle alan yanlış sürüm gösterir). Tüketici:
  `composer require gek/collections:^1.0`.
- Bu madde F.5'te README'ye "Versioning / SemVer" bölümü olarak
  girdi.

### Konu 2 — Benchmark genişletme — KAPANDI (2026-10-02, Windows + Linux)

`tools/benchmark.php` 7 senaryoya genişletildi: `queue`, `stack`,
`dict`, `set`, `list`, `contains`, `hash`. Metodoloji kuralları
DEVELOPMENT_GUIDELINES §3/34'te; yeni kurallar:
- İki mod: `sequential` (tek turda fazlar sırayla — build → probe →
  delete) ve `independent` (her faz taze koleksiyon). Phase'lere
  `runs` callable'ı eklendi (n'ye bağımlı adım sayısı; `contains`
  senaryosunda K=10 tarama).
- **KOD TUZAĞI (bulundu, düzeltildi):** `runPhase($coll, ...)`
  değer-olarak alıyordu → PHP array (COW) workload'larında build
  fazının sonucu sonraki fazlara TAŞINMADI (native array'ler bos
  dizide ölçülüyordu; in_array n=100k'da 1ms gelmesi bunu ele verdi).
  Düzeltme: `runPhase(&$coll, ...)` referans + tüm array closure'ları
  `array &$a` parametreli (18 closure).
- **KOD TUZAĞI (Docker):** PHP CLI default `memory_limit=128M` →
  dict/set n=100k `Dictionary::resize`'de memory exhausted
  (Dictionary.php:637). Düzeltme: docker run'a `-d memory_limit=1G`.
- **Windows'ta opcache_cli kapalı; Docker'da da kapalı** (iki platform
  aynı koşullar — karar 34 gereği göreli sıralamaya göre verilir).

**Sonuçlar (medyan, n=100.000; list n=5.000; 7 tur + 1 warmup; crc32
GEÇİŞİNDEN ÖNCE alınmıştır — string hash değerleri (Dictionary str8
277.7/236.3/220.7 vb.) sonraki commit'te crc32'ye geçişle ~%35-50
düştü; güncel değerler Konu 3 matrisindeki "Benchmark verileriyle
destek" bloğundadır):**

| İş yükü (med ms) | Windows — Dictionary | Windows — HashTable | Windows — native array | Linux — Dictionary | Linux — HashTable | Linux — native array |
|---|---|---|---|---|---|---|
| int insert (n) | 98.7 | 112.2 | **5.8** | 60.2 | 64.0 | **2.9** |
| int lookup (n) | 71.9 | 58.1 | **6.1** | 34.6 | 34.5 | **2.6** |
| int remove (n) | 64.3 | 69.1 | **5.8** | 31.1 | 39.4 | **2.6** |
| str8 insert (n) | 277.7 | — | **8.0** | 196.2 | — | **5.5** |
| str8 lookup (n) | 236.3 | — | **6.8** | 150.5 | — | **2.8** |

Set (HashSet vs native, n=100k, med ms, Windows): int
add/contains/remove = 112.6/66.7/68.5 (HashSet) vs **6.2/6.6/6.3**
(native); str8 = 265.0/216.8/228.3 vs **8.5/7.6/7.6**. Linux aynı
sıralamada (~2.9-7.0 native vs 39-173 HashSet).

List (n=5.000, med ms, Windows — sequential: build → O(n) fazları dolu
listede):

| Faz | ArrayList | native array | LinkedList |
|---|---|---|---|
| build (append n) | 0.39 | 0.26 | 13.58 |
| insertHead | 84.2 | **73.8** | 13.27 |
| contains (tam tarama) | 536.6 | **8.5** | 1465.3 |
| removeHead | 81.9 | **81.4** | **11.5** |

Not: `array_unshift`/`array_splice(0,1)` C tarafında O(n) bellek
kaydırması — ArrayList'le aynı büyüklük sınıfında; PHP native
`in_array` C tarafında O(n) tarama — ArrayList `containsItem` (PHP
closure tabanlı `equalsObjects`) 60× yavaş.

Contains (n=100k dolu, K=10 tam tarama, med ms, Windows):
`Dictionary containsValue` = 111.9 (O(n) PHP taraması); `HashSet
contains` = **0.010** (O(1)); `ArrayList containsItem` = 42.8 (O(n)
PHP); `ArrayList containsItem + case-insens comparer` = 105.7 (O(n) +
closure strcmp); `in_array strict` = **0.660** (O(n) C — en hızlı
linear tarama).

Hash (n=100.000, med ms, Windows — konu 4 verisi):
`getHashCodeObject`: int **22.7**, float 36.6, object 35.0, string
str8 **125.4** (unpack("q*")+pad; ham `HashCodeHelper::getIntHashCode`
121.3 — fark yalnız `getHashCodeObject` sarfı ≈ %3). Linux: int 9.8,
float 16.6, object 17.0, str8 70.5. **Çarpışma profili (63-bit maske,
n=100k): int/str8/float/object hepsinde 100.000 farklı hash, max
zincir 1** (iki platformda da) — 31-bit maske altındaki "tek zincir"
durumu GİTTİ (regresyon testi: `HashCollisionRegressionTest`, 4 test).

**Konu 5'e giren karar verisi:** native PHP array, int ve string
anahtarlı insert/lookup/remove'da Dictionary/HashTable'ın **12-35×**
önünde (Windows göreli sıralama; Linux'ta aynı sırada, oran ~11-25×).
Dictionary/HashTable üstünlüğü yalnız: object/float anahtar, custom
comparer, `containsValue(?comparer)`, KVP `toArray` seması,
`tryGetValue`/`removeAndOutValue` API. → Konu 5 kararı (Kullanıcıya)
aşağıda.

### Konu 3 — BigO notasyon gösterimi — KAPANDI (2026-10-02, kod teyidi tamam)

**TAM MATRİS** (kod okumasından teyit edildi; F.5'te README'ye
"Performance / Complexity" bölümü olarak yazıldı):

**ArrayList** (PHP array tabanlı):

| Metot | BigO | Not |
|---|---|---|
| add | O(1) amortized | PHP array otomatik genişler |
| addRange | O(m) | array_splice tek blok |
| insert | O(n) | array_splice kaydırma |
| insertRange | O(n+m) | |
| removeAt / remove | O(n) | lineer arama + splice |
| removeRange | O(n) | splice |
| removeAll | O(n) | tek geçiş + yeniden atama |
| indexOf | O(n) | lineer + equalsObjects |
| contains / containsItem | O(n) | indexOf tabanlı |
| offsetGet / offsetSet | O(1) | |
| toArray | O(n) | |
| clear | O(1) | |

**FixedArrayList** (SplFixedArray tabanlı):

| Metot | BigO | Not |
|---|---|---|
| add | O(1) amortized | ensureCapacity (2x büyütme) |
| insert | O(n) | floatRight (bellek kaydırma) |
| insertRange | O(n+m) | |
| removeAt | O(n) | floatLeft |
| indexOf | O(n) | array_search (strict, C) |
| contains | O(n) | |
| offsetGet | O(1) | |

**LinkedList**:

| Metot | BigO | Not |
|---|---|---|
| addLast / addFirst | O(1) | |
| addAfter / addBefore | O(1) | node referanslı |
| removeFirst / removeLast / removeNode | O(1) | |
| find / contains | O(n) | lineer tarama |
| toArray | O(n) | |
| reverse | O(n) | |
| sortKey | O(n log n) | SortIterator (usort) |

**Stack** (array tabanlı):

| Metot | BigO | Not |
|---|---|---|
| push | O(1) | |
| pop | O(1) | array_pop (son eleman) |
| peek | O(1) | |
| contains | O(n) | lineer |
| remove | O(n) | lineer arama + reindex |
| toArray | O(n) | |

**Queue** (SPL tabanlı):

| Metot | BigO | Not |
|---|---|---|
| enqueue / push | O(1) | |
| dequeue | O(1) | SPL internal (F.5a: eski array O(n) idi) |
| peek | O(1) | |
| clear | O(n) | n dequeue |
| toArray | O(n) | |

**Dictionary** (çakışma zinciri + native array backing — F.11 öncesi
not: "chaining + free list" olarak yazılmıştı; F.11'de free list yok,
ikili katman):

| Metot | BigO | Not |
|---|---|---|
| addKeyValue / tryAddKeyValue | O(1) amortized | collision threshold 100 tetikli resize (F.11 sonrası: resize YOK) |
| containsKey | O(1) amortized | |
| removeByKey | O(1) amortized | (F.11 sonrası: in-place settleChain) |
| containsValue | **O(n)** | entries taraması (comparer destekli) |
| tryGetValue | O(1) amortized | |
| iteration | O(n) | ekleme sırası |
| toArray | O(n) | KVP seması |
| clear | O(n) | |

**HashTable** (open addressing + double hashing) — SİLİNDİ (F.11-pre):

| Metot | BigO | Not |
|---|---|---|
| addKeyValue | O(1) amortized | load 0.72 |
| containsKey | O(1) amortized | |
| removeByKey | O(1) amortized | tombstone (OOM bug'ı) |
| containsValue | **O(bucketCount)** | dolu girişten BAĞIMSIZ (boş kovalar da taranır) |
| iteration | **O(bucketCount)** | fiziksel kova sırası (ters) |
| expand / rehash | O(bucketCount) | |
| clear | O(bucketCount) | array_fill |
| toArray | O(bucketCount) | |

**HashSet** (chaining benzeri + free list — F.11 öncesi not; F.11
sonrası: native array + ikili katman, free list yok):

| Metot | BigO | Not |
|---|---|---|
| add / addSet | O(1) amortized | |
| contains | O(1) amortized | |
| remove | O(1) amortized | (F.11 sonrası: in-place settleChain) |
| addRange | O(m) amortized | |
| unionWith | O(m) | |
| exceptWith | O(m) | |
| intersectWith | O(m) (HashSet aynı comparer) / O(n+m) (iterable) | |
| isSubsetOf | O(n) (HashSet aynı comparer) | |
| overlaps | O(m) | |
| toArray | O(n) | |
| clear | O(n) | |

**ObjectStorageSet** (SplObjectStorage tabanlı):

| Metot | BigO | Not |
|---|---|---|
| add / contains / remove | O(1) | SPL internal |
| unionWith / exceptWith | O(m) | |
| count | O(1) | |

**Enumerable (LINQ) zincirleri** (lazy):

| Metot | BigO | Not |
|---|---|---|
| where / select / skip / take / ofType | O(k) lazy | k = üretilen eleman |
| first / last / single / any / all | O(k) | erken çıkış (ilk eşleşmede durur) |
| count | O(n) | tam tarama (Countable hızlı yolu O(1)) |
| sum / average / min / max | O(n) | |
| orderBy / orderByDescending | **O(n log n)** | SortIterator (usort/uasort) |
| distinct | O(n) amortized | HashSet tabanlı |
| groupBy | O(n) | Lookup tabanlı |
| toDictionary / toHashSet | O(n) | |
| join | O(n+m) amortized | Lookup |
| union / intersect / except | O(n+m) | |
| zip | O(k) | en kısa iterable'de durur |
| selectMany | O(k) | |
| chunk | O(k) | |
| reverse | O(n) | tam tarama (buffer) |
| cache | O(n) | bir kez tam tarama, sonra O(1) |

**Benchmark verileriyle destek (n=100k, med ms, Windows, crc32 sonrası):**
- Dictionary int: insert 102.7, lookup 72.2, remove 60.8
- Dictionary str8: insert **179.6** (önceki 277.7), lookup **131.1**
  (önceki 236.3), remove **120.5** (önceki 220.7)
- HashTable int: insert 108.9, lookup 59.4, remove 71.9
- HashSet int: add 112.6, contains 66.7, remove 68.5
- ArrayList (n=5k): append 0.39, insertHead 84.2, contains 536.6,
  removeHead 81.9
- LinkedList (n=5k): append 13.6, insertHead 13.3, contains 1465.3,
  removeHead 11.5
- native array (n=5k): append 0.26, insertHead 73.8, contains **8.5**,
  removeHead 81.4
- native array (n=100k): insert 5.8, lookup 6.0, remove 5.8 —
  Dictionary int insert'in ~18×, str8 insert'in ~23× önünde (crc32
  sonrası; crc32 önce oranlar 12-35× aralığındaydı)

### Konu 4 — HashCode üretimi ve performansı — KAPANDI (2026-10-02)

Bulgular:
- **KRİTİK BUG + DÜZELTME:** `DefaultEqualityComparer::getHashCodeObject`
  31-bit maske (`0x7FFFFFFF`) kırpıyordu (sınıfın kendi `hashMask`
  alanı kullanılmıyordu; altında 63-bit yorum satırı duruyordu). 8-16
  karakterlik aynı-önekli string/float anahtar setleri TEK hash'e
  düşüyordu → Dictionary/HashSet/Lookup zincirleri O(n) degenerdi
  (10k "user%04d" ekleme: 34.2 sn; düzeltme sonrası 11.6 ms, ~3.000×).
  Düzeltme: `& $this->hashMask` (64-bit PHP: 63-bit; 32-bit PHP: eski
  davranış korunur) + `Lookup::internalGetHashCode` 63-bit'e çevrildi.
  Commit `452ce58`. Regresyon muhafızı:
  `tests/Regression/HashCollisionRegressionTest` (4 test: str8/str16/
  float/int distinct hash + 1000-anahtarlı Dictionary lookup
  doğruluğu).
- **Hash üretimi (kod teyidi):** int → kendisi (+typeHash XOR);
  float → `unpack("q*", pack("d"))` bit deseni; string →
  `strGetIntHashCode` (8-byte padding + `unpack("q*")` blokları XOR —
  uzun stringlerde sadece LOW 8 byte etkili, fark high byte'larda);
  bool → 0/1; null → 0; array → md5(serializasyon benzeri string) →
  `strGetIntHashCode`; object → `spl_object_id` (identity;
  EquatableInterface + onlyValueHash yolunda `getHashCode()`/
  serialize-md5). Tümü `typeHash` (tip adı hash'i) XOR'lanıyor;
  `DefaultEqualityComparer` 63-bit (artık) maskeli.
  (→ Sonraki güncellemeler F.11-pre.2/4: identity hızlı yolları +
  string crc-cifti; detay `F.11-dictionary-hashset.md`.)
- **Çarpışma profili (n=100k, düzeltme sonrası, iki platform):**
  int/str8/float/object hepsinde 100.000 farklı hash, max zincir 1.
- **Performans (n=100k, med ms):** int 22.7, float 36.6, object 35.0,
  string-str8 **125.4** (Windows; Linux: 9.8/16.6/17.0/70.5). String
  hash'i dominant maliyet — `strGetIntHashCode`'deki padding+unpack
  zinciri. (README'ye "eşitlik ve hash" bölümü F.5'te yazıldı; custom
  comparer ne zaman gerekli: eşitlik semantiği `===`'den farklıysa,
  hash önbelleği gerektiren büyük setlerde vb.)
- Bağlantı: `HashCodeHelper`, `HashHelpers::Primes` tablosu.
- **ALGORİTMA DÜZELTMESİ (kullanıcı onayı, 2026-10-02, bu commit):**
  `strGetIntHashCode` string yolu `crc32($s) | (crc32(strrev($s))
  << 32)` olarak yeniden yazıldı. Eski yolun iki yapısal zayıflığı:
  (a) ≤8 kr string'de hash = HAM byte deseni (karıştırma yok; A/B
  kanıtı: avalanche **3.4 bit** vs ideal ~31.5 — benzer kalıplar
  taboda kümelenir), (b) `unpack("q*")` native-endian bağımlı
  (platform arası determinizm yok; crc32 platform-bağımsız standart
  C). A/B (n=100k str8): süre **98.9 → 11.8 ms (8.4×)**, avalanche
  **3.4 → 30.8 bit**, 100k anahtar → 100k farklı hash. Aday
  `crc32 + hash('crc32b')` (17.8 ms / 31.1 bit) uzantı bağımlılığı +
  %33 yavaşlık nedeniyle REDDEDİLDİ (zero-dependency felsefesi).
  Sonuç (dict str8, n=100k med ms): insert 277.7 → **179.6**,
  lookup 236.3 → **131.1**, remove 220.7 → **120.5** (~%35-50
  hızlanma; hash, insert maliyetinin ~%45'i). Ölü kod temizliği:
  `block()` + `rotateLeft()` (hiç çağrılmıyordu) silindi. Test
  etkisi: `HashTableTest::testIterator`'daki tam-sıra asserti KIRDI —
  .NET `Hashtable`'ta gezinti FIZIKSEL KOVA SIRASI (ters), insertion
  order GARANTİSİ YOK (F.5b zaten yazıyor); assert
  `assertEqualsCanonicalizing`'e çevrildi (sözleşme = içerik).
  Muhafız: `HashCollisionRegressionTest::testStringHashAvalancheIsHealthy`
  (ortalama bit değişimi > 10; ham-byte'a geri dönüş yakalar).

### Konu 5 — Native array dictionary eklenmeli mi? — KAPANDI, KARAR (c)

**KARAR (kullanıcı, 2026-10-02): `FastDictionary` sınıfı EKLENMEZ.**
Gerekçe: native array int/string anahtarlı her iş yükünde 12-35× hızlı
(Konu 2 verisi); bu durumda PHP array'i sarmalayan yeni sınıf
kütüphanenin varlık gerekçesini zayıflatır (özü native array'in
yapamadığını yapmak: object/float anahtar, comparer, containsValue,
KVP API). **F.5'te README "Performance" bölümüne dürüst rehber
yazıldı:** "int|string anahtar + performans önceliği = PHP native
array; object/float anahtar, custom comparer, containsValue/tryGetValue
API gerektiren senaryo = `Dictionary` (varsayılan) / `HashTable`
(.NET Hashtable sadakati, sıralama önemsiz)." (→ HashTable silindikten
sonra README güncellendi; dürüst rehber 3-15× oranıyla F.11-pre.6'da
güncellenmiştir.)

## F.5 — README (commit `725ce14`)

- README.md yazıldı (404 satır): kurulum, Versioning/SemVer,
  koleksiyon tablosu, CollectionInterface sözleşmesi + asEnumerable
  felsefesi, terminal/convert sözleşmesi (F.1), quick start, LINQ
  operatör tablosu, Performance/Complexity matrisi + ölçüm referansı
  + dürüst performans rehberi (Konu 5 kararı c), eşitlik ve hash
  (crc32 çifti + kurallar), tip-korumalı koleksiyon örneği (F.2),
  Queue tasarım gerekçesi (F.5a), SPL sınırlamaları (hata defteri
  12), development (üçlü kapı + flow probe + sözleşme testleri), MIT.
- README örnekleri **smoke-test ile kanıtlandı** (11/11; workspace
  `f5_readme_smoke.php`): quick-start zincirleri, KVP toArray,
  object key identity (aynı instance true / farklı instance false —
  README'ye açıkça yazıldı), thenBy (orderBy zorunlu 2 argüman:
  selector + comparer!), groupBy+toDictionary, firstOrDefault.
- `Gek\Collections\Enumerable` YOK — `Gek\Collections\Enumerables\Enumerable`
  (PSR-4; README use satırı buna göre).
- KALAN: `v1.0.0` annotate tag (bu commit'e) + GitHub push + Packagist
  kaydı (kullanıcı tarafı, manuel). → F.12 sonrasına ertelendi.

**ESKI F.5 PLANI (içerik listesi, tamamlandı):**
1. README yok → yazıldı. İçerik planı (F.5c çıktılarını toplar):
   Kurulum (`composer require gek/collections:^1.0`), Versioning/SemVer
   (Konu 1 kararı), `asEnumerable()` felsefesi + LINQ tablosu,
   Terminal/convert sözleşmesi (F.1: `toArray` tek evrensel kapı),
   Performance/Complexity (Konu 3 tam matrisi) + dürüst performans
   rehberi (Konu 5 kararı c), Eşitlik ve hash (Konu 4), Kendi tip
   korumalı koleksiyonunu yazmak (F.2 sonrası kompozisyon + guard
   örneği), Spl sınırlaması dürüst uyarısı, `OrDefault`/`OrNull`/
   conditional `includeKey` tip akışı örneği (F.4-2 sonrası).
2. `composer.json` yayın alanları (nearly done: name/description/
   license/keywords/authors var) + LICENSE (var). `version` alanı YOK
   (tag yönetir).
3. **Yayınlama:** GitHub repoya push + `v1.0.0` annotate tag (README +
   sürüm beyanı hazır commit'e düşer). Packagist'e kayıt (kullanıcı
   hesabı → manuel; ajan yapamaz).

## F.5d — OfTypeIterator eval temizliği — KAPANDI (commit `21c3f6b`)

- **Soru:** `OfTypeIterator::handleType` tip-adı string'ini KOD METNİNE
  çevirip `eval()`'liyordu (string → `is_*`/`instanceof` closure).
  Kütüphane için zayıflık: SAST/denetçi kırmızı bayrağı; hatalı girdide
  **fatal CompileError** (`ofType('int||float')` → `... ||  || ...`);
  her konstrüksiyonda yeniden derleme (opcache'lenemez); PHPStan kör
  noktası; Türkçe serbest-istisna mesajı.
- **Çözüm (kullanıcı onaylı):** recursive-descent parser → **closure
  kompozisyonu** (eval YOK):
  ```
  union        = intersection ('|' intersection)*   (düşük öncelik)
  intersection = primary ('&' primary)*             (baskın öncelik)
  primary      = '(' union ')' | leaf
  leaf         = skaler anahtar kelime | class/interface/enum (instanceof)
  ```
  - Gramer/tokenizer ESKİSİYLE BİREBİR (aynı `parseType`; `?` →
    `null|`; büyük/küçük harf korur; `mixed/string/int|integer/
    float|double/bool|boolean/object/array/iterable/callable/
    resource/null/true/false`).
  - Öncelik: `&` > `|` (eski eval'in PHP operatör önceliğiyle birebir).
  - Tek yapraklı ifade sarmalayıcı closure YOK (sıcak yol = eski
    sürümle aynı; bileşik ifadelerde düğüm başına 1 closure hop —
    ölçülebilir fark yaratmaz).
  - `enum_exists()` AÇIK eklendi (eski sürümde enum'lar
    `class_exists` üzerinden tutuyordu; açık beyan).
  - Hatalı girdi: temiz `Gek\...\InvalidArgumentException`
    (İngilizce, `argumentName: 'typeName'`): "Invalid type expression:
    empty string / unexpected end of input / unexpected token /
    missing type between operators / expected `)`"; "Unknown type in
    type expression: '...'".
  - `checkFn` PHPDoc: `callable` → `callable(mixed): bool`.
- **ofType PHPDoc düzeltmesi (arayüz + somut):** eski
  `@param class-string<TOf>|callable(mixed): bool` + `@return
  EnumerableInterface<TOf>` gerçeği yansıtmıyordu (type-expression
  kabul ediliyordu; runtime çözümü statik daraltma imkansız). Yeni:
  `@param string|callable(mixed): bool` + `@return
  EnumerableInterface<mixed>` + `@throws`. PHPStan notu:
  `@template TOf`'ı param'da tutmak `method.templateTypeNotInParameter`
  üretir (level 6, minimal repro ile kanıtlı — hata defteri 44);
  template tamamen kaldırıldı, `cast()` (class-string contractı
  gerçekten tutar) TCast'ini KORUR.
- **A/B kanıtı (workspace `f6_ofType_ab.php`, görev bitince silinir):**
  36 geçerli ifade × 10 öğeli fixture'da eski eval vs yeni parser
  **birebir eşdeğer** (36/36); 11 geçersiz girdide temiz istisna
  (eski sürümde bunlardan bir kısmı FATAL'dı); `Enumerable::ofType`
  zinciri doğrulandı.
- **Testler:** `IteratorUnitTest`'e 15 test eklendi (496 → 511):
  alias'lar, `mixed`, `true`/`false` literal, `?int`, `&`
  intersection, öncelik ayrımı (`int|bool&string` vs
  `(int|bool)&string`), parantezler, class/interface (instanceof), 7
  geçersiz-ifade istisnası (boş, `int||float`, `int|`, `|int`, `int&`,
  `(`, `int)`).
- **Scope DIŞI (bilinçli, kullanıcı kararı):** `src/Utils/Str.php`
  `unicodeToEscapedUnicode()` içindeki ikinci `eval` BU FAZDA
  DOKUNULMADI (F.8.1'de kapatıldı — metod SİLİNDİ). `CastIterator`'daki
  Türkçe istisna mesajı F.7'de kapatıldı (aile temizliğinin parçası).
- **Kanıt (üçlü kapı):** analyse 0 + flow 22/22 + phpunit
  **511 / 18349**.
