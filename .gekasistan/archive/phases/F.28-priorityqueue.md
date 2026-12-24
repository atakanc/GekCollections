# F.28 — PriorityQueue (quaternary min-heap) — madde 1.9'un kapatilmasi

Durum: KAPALI (11.12.2026, commit `6668032`; G0..G7 tamam — G6 kısmi (CONTRACT_TYPES bulgusu §5'te); G7'de bulunan eşitlik kapısı bug'u F.29'a devredildi, madde 9.1d).

## 1. Gerekçe ve kapsam

- Madde 1.9 bu yetenegi "bilincli erteleme, kayip yetenek" olarak kayda gecirmisti
  (`Spl/` kaldirilirken MaxHeap/MinHeap/PriorityQueue fark edilmeden gitmisti —
  "eleme karari DEGIL, sorgulanmadi").
- **KULLANICI KARARI 11.12.2026:** "v1 içinde PriorityQueue olmazsa sorun yasasiriz"
  → erteleme kaldirildi, F.28 acildi. Madde 1.9'un "v1.1'de kararlastrilacak tek
  soru" (1.6 istisnasi vs saf PHP) asagidaki incelemeyle KENDILIGINDEN kalkti.
- Kapsam: `src/PriorityQueue.php` + `src/Contracts/PriorityQueueInterface.php`
  + testler. Motor: .NET `PriorityQueue<TElement,TPriority>` portu.
- Kapsam DISI: `Remove` (O(n), belirsiz semantik), `EnsureCapacity`/`TrimExcess`
  (PHP'de anlamisiz), ayri `MaxPriorityQueue` sinifi (yönü comparer belirler).

## 2. Kaynak inceleme — .NET PriorityQueue.cs (kritik bulgu)

`C:\works\dotnet\src\runtime\src\libraries\System.Collections\src\System\Collections\Generic\PriorityQueue.cs`

- **.NET SplHeap KULLANMIYOR.** Depolama duz dizi:
  `private (TElement Element, TPriority Priority)[] _nodes;` — sinifta tek bir
  `Spl` tipi yok. Yani .NET, madde 1.9'un "yol 2"sini (kendi heap'ini yaz)
  secmis. **Sonuc: PHP portu madde 1.6'ya ISTISNA GEREKTIRMEZ** — SPL miras
  alma tartismasi tamamen devre disi.
- Algoritma: **d-ary (Arity=4) min-heap**, `Log2Arity = 2`.
  Ebeveyn `(i-1) >> 2`, ilk cocuk `(i << 2) + 1`.
- Kalp: `MoveUp`/`MoveDown` — swap degil **insertion-sort optimizasyonu**
  ("Instead of swapping items all the way to the root..."): uzerindeki degeri
  kaydirir, node'u yolun SONUNDA bir kez yazar. Swap basina 3 atama → 1 atama.
- `Heapify`: son cocuk-ebeveyninden geriye `MoveDown` — O(n) toplu kurulum.
  Ctor toplu veri alirsa Heapify, degilse enqueue zinciri.
- `DequeueEnqueue` (extract-then-insert) / `EnqueueDequeue` (insert-then-extract):
  en kotu durumda TEK sift-down. Top-K'nin motoru.
- `_version`: enumerator invalidation. PHP'de projenin COW takma-ad sozlesmesi
  (madde 4.10: "tur ici mutasyon bu tura YANSIMAZ, exception YOK") bu korumayi
  GEREKSIZ kirilir → port EDILMIYOR (sadelestirme).
- Default/Custom comparer cift kod yolu (`MoveUpDefaultComparer` vs
  `MoveUpCustomComparer`) .NET'te JIT icin. PHP'de karsiligi asagida K7.

## 3. KARARLAR (kullanici kararari 11.12.2026 — PQ-K1..K6; K7..K8 asagida)

- **PQ-K1 — Storage: iki paralel dizi.** `list<TValue> $elements` +
  `list<TPriority> $priorities` + `int $size`. Node basina inner-array/object
  allocation YOK; Queue'nun duz-dizi felsefesine uyumlu. (Elenen alternatifler:
  tuple-list — her node allocation, heap'te cok move; SplFixedArray — resize'da
  tam kopya; KeyValuePair object — GC baskisi.)
- **PQ-K2 — CollectionInterface UYGULAMAZ.** Kendi dar sozlesmesi:
  `PriorityQueueInterface`. Gerekce ikili: (a) .NET'te de `PriorityQueue`
  `ICollection`/`IEnumerable` DEGIL; (b) `CollectionInterface::add(mixed $item)`
  tek arguman, PriorityQueue'da `add`'in priority'si belirsiz → LSP catismasi
  (emsal: hata defteri 35, Queue/SplDoublyLinkedList hikayesinin tersi yonu).
- **PQ-K3 — Iterasyon/toArray sirasi = DEQUEUE SIRASI (priority ascending).**
  Kullanici gerekcesi: ".NET gibi unordered PHP'de anlamsiz". Madde 4.2
  (tek disa aktarim sirasi: foreach == toArray == asEnumerable == json)
  BOZULMUYOR; PriorityQueue'nin ERISIM SIRASI priority'dir — Queue'da FIFO,
  Stack'te LIFO neyse burada da o. .NET `UnorderedItems` (heap dizilimi)
  BILINCLI OLARAK ALINMADI; madde 1.9'un "SortedSet O(n log n) yapar"
  elestirisiyle celisir gibi gorunur ama disa-aktarim bir kerelik kapidir,
  ic islem (enqueue/dequeue) O(log n) kalmaya devam eder.
- **PQ-K4 — Genislik (v1):** `enqueue` / `dequeue` / `peek` / `tryDequeue` /
  `tryPeek` / `count` / `clear` / `dequeueEnqueue` / `enqueueDequeue` /
  `enqueueRange` (heapify'li) + ctor ile toplu kurulum (heapify) +
  `asEnumerable` + `getIterator` + `__serialize`/`__unserialize` (madde 3.6
  surum etiketi + madde 3.8 payload dogrulamasi) + `jsonSerialize`.
- **PQ-K5 — Varsayilan MIN-heap** (.NET paritesi). Max-heap ayri sinif DEGIL;
  kullanicinin verdigi `ComparerInterface` yönü belirler.
- **PQ-K6 — Bos kuyruk sozlesmesi:** `dequeue`/`peek` → `InvalidOperationException`;
  sessiz akis `tryDequeue`/`tryPeek` (F.21-11b D4 kalibi — Queue/Stack ile hizali).
- **PQ-K7 — Arity = 4 (KANITLA, asagida §4.2).** .NET paritesi PHP'de olcumle
  dogrulandi; binary her anlamli senaryoda kaybediyor, 8/16 yalniz build-only
  yukte kazanip dequeue'u zehirliyor.
- **PQ-K8 — TEK kod yolu (comparer), varsayilan-hizli-yol YOK (ONERi, KARAR
  BEKLIYOR).** .NET'in Default/Custom cift kopyasi PHP'de kod tekrari = bakim
  yuku (madde 68/88 ruhu). Olculen bedel: comparer dispatch dequeue-heavy yolda
  1,38x, enqueue'da 1,09x (§4.3). Karar: v1 tek yolla baslar; faz kapanis
  benchmark'i gerektirirse ikinci yol AYRI kararla eklenir.

## 4. KANITLAR (workspace probe'lari — src'ye girmez)

Kosum ortami: Windows 11, PHP 8.5.11, AMD RYZEN AI MAX+ 395. Medyan 5 kosu
(top-K: 3). **Olcum dürüstlüğü notu:** POC-1 ile POC-2 arasinda ayni senaryoda
~%20 kosulararasi varyans olculdu (quaternary inline enqueue 24,3 / 29,5 ms);
karsilastirmalar yalniz KOSU ICi gecerlidir.

### 4.1 POC-1 — dogrulama + Spl karsilastirmasi (`workspace/poc_priority_queue.php`)

Dogrulama: 15 test PASS + top-K kume esitligi PASS (heap invariant, dequeue
ascending, heapify, 20k karisik op "her dequeue = o anki min" brute-force
karsilastirmasi, dequeue/enqueueDequeue semantigi, bos kuyruk sozlesmesi,
Karar 3B sirasi).

| senaryo | PQInline | PQCallable | SplPriorityQueue* |
|---|---|---|---|
| S1 enqueue 100k | 24,3 ms | 29,1 ms | 6,5 ms |
| S2 dequeue 100k (tam tuketim) | 200,6 ms | 314,4 ms | 29,1 ms |
| S3 karisik 200k op (%50/%50) | 130,6 ms | 199,8 ms | 13,9 ms |
| S4 heapify 100k (ctor toplu) | 18,5 ms | 20,7 ms | n/a (ozellik yok) |
| S5 top-K: 1M → en buyuk 10 | 55,2 ms | — | 32,6 ms (elle K-heap) |
| S5b ayni is `usort` ile | 915,0 ms | — | — |

\* Spl = native C MAX-heap; min-heap iade negate hack'i (PHP_INT_MIN ucunda
kirilir — kullanicinin kendi kodunda yasadigi sorun).

Oranlar: Spl'e karsi 3,7x (S1) / 6,9x (S2) / 9,4x (S3) bedel. Top-K'da
"hepsini sirala"ya karsi **16,6x kazanc** (madde 1.9'un asil gerekcesi).
Peak bellek: 110 MB (1M int dizi dahil).

Yorum: Spl'in kazanci yalniz C'de yazili olmasi, algoritma degil. Diger
karsilastirma "Spl vs PriorityQueue" degil "PriorityQueue vs kullanicinin Spl'i
kendi kodunda sarmalamasi" (madde 1.9 yol 3): Spl'de comparer yok,
dequeue/enqueueDequeue yok, heapify ctor yok, tryPeek/tryDequeue yok,
serialize/JSON/asEnumerable yok, generic tip beyani yok, min-heap yok.
Emsal bedel: Queue F.19-2'de native SplQueue'a karsi dequeue 2,1x "kabul
edildi" kayitta (madde 1.8 uygulama notu).

### 4.2 POC-2 — ARITY kiyaslamasi (`workspace/poc_pq_arity.php`)

Her arity icin ayri dogrulama: 4x3 = 12 test PASS (invariant, dequeue
ascending + 100k tam, karisik 5k op).

Karsilastirma sayisi (100k enqueue + 100k dequeue, ayni veri):

| arity | enqueue | dequeue | toplam |
|---|---|---|---|
| binary (2) | 227.158 | 2.831.717 | 3.058.875 |
| quaternary (4) | 154.053 | 2.945.924 | 3.099.977 |
| 8-ary (8) | 129.510 | 4.084.115 | 4.213.625 |
| 16-ary (16) | 117.315 | 6.205.986 | 6.323.301 |

Teoriyle uyumlu: karsilastirma ~ `d*ln(n)/ln(d)` → d=3'te minimum, d=2 ile d=4
yaklasik esit, d>=8 kotulesir (MoveDown tum cocuklari tarar).

Inline karsilastirma (medyan ms, kalic olan **kalin**):

| senaryo | binary | quaternary | 8-ary | 16-ary |
|---|---|---|---|---|
| enqueue 100k | 34,6 | 29,5 | 24,9 | **23,6** |
| heapify 100k | 31,7 | 19,9 | 15,6 | **13,6** |
| heapify+dequeue | 334,3 | **266,6** | 285,3 | 364,0 |
| karisik 200k op | 228,9 | **171,4** | 178,9 | 197,3 |

Callable comparer (gercek kutuphane yolu) — quaternary ucunde de birinci:

| senaryo | binary | quaternary | 8-ary | 16-ary |
|---|---|---|---|---|
| enqueue 100k | 43,1 | **32,3** | 29,3 | 29,2 |
| heapify+dequeue | 427,2 | **367,1** | 427,4 | 572,2 |
| karisik 200k op | 302,6 | **232,1** | 246,7 | 303,9 |

Top-K (1M → 10): 56,4 / 56,4 / 56,4 / 57,3 ms — **arity'den bagimsiz**
(K=10 heap'i minik; sure 1M'lik lineer taramada geciyor). Yani bayrak
kullanim alani arity secimine duyarli DEGIL.

**KARAR (PQ-K7): Arity = 4.** 8/16 yalniz "kur ve hic dequeue etme" yukunde
kazaniyor, dequeue-agirlikli her senaryoda kaybediyor (16-ary heapify+dequeue'ta
binary'den kotu). Binary anlamli her senaryoda kaybediyor. .NET secimi dogru.

### 4.3 Karsilastirma dispatch maliyeti (K8 girdisi)

Quaternary, callable / inline orani: enqueue 1,09x | heapify+dequeue 1,38x |
karisik 1,35x. Yani .NET'in "default comparer hizli yolu"nun PHP karsiligi
gercek ama ikinci sinif; kod kopyasi bedeliyle tartisilir (PQ-K8).

## 5. Sira (G-adimlari)

- **G0** — Faz karari + POC kanitlari (BU DOSYA, 11.12.2026). KAPANDI.
- **G1 — KAPANDI 11.12** — `PriorityQueueInterface` + `PriorityQueue` govde
  (motor: MoveUp/MoveDown/Heapify portu; PQ-K1 storage; PQ-K5 min; PQ-K6 bos
  sozlesme). `src/PriorityQueue.php` + `src/Contracts/PriorityQueueInterface.php`.
- **G2 — KAPANDI 11.12** — Ctor toplu kurulum (heapify) + `enqueueRange`
  (ATOMISITE: girdi once yan listeye dogrulanir — bozuk ikilide kuyruk HIC
  degismez, F.21-9b emsali) + `dequeueEnqueue` / `enqueueDequeue`.
- **G3 — KAPANDI 11.12** — Iterasyon yuzeyi: `getIterator` (COW takma-ad,
  madde 4.10/4.12 — tur ici clear/dequeue mevcut tura YANSIMAZ, exception YOK;
  testli) + `toArray` (PQ-K3 dequeue sirasi) + `asEnumerable` + `jsonSerialize`.
- **G4 — KAPANDI 11.12** — Serilestirme: `__serialize`/`__unserialize`
  (madde 3.6 surum etiketi, 3.8 payload dogrulama — corrupt payload provider
  F.24 kalibi; ic temsil disa sizmaz: `size`/kapasite/heap-dizilimi DEGIL,
  canli (element,priority) ciftleri dequeue sirasiyla → payload deterministik;
  madde 3.9 `c` dali + `__unserialize`'da heap yeniden kurulumu).
- **G5 — KAPANDI 11.12** — Testler: `PriorityQueueTest` 68 test / 162 140
  assertion: invariant kilidi (reflection SoA denetimi) + karisik-op
  brute-force altin model (2 seed) + top-K == sort kumesi + serilestirme
  sozlesmesi + yuzey kilidi (CollectionInterface YOK, SPL miras YOK, Arity=4
  sabitleri) + madde 4.2 tek-sira + 4.10 COW + 4.12 cift-tuketim + sayim kanali.
- **G6 — KISMI 11.12** — BULGU: F.24 CONTRACT_TYPES kesfi `CollectionInterface`
  TABANLIDIR; PQ-K2 geregi PriorityQueue o arayuzu uygulamadigi icin semsiye
  kilidin kapsami DISIDIR (bilincli karar — .NET paritesi). Yeni tipin semsiye
  kaydi AsEnumerable envanter kilidinden gecti: `ReconsumeContractTest`
  12→13 + provider fabrikasi (+1 test; K1-A native-donus-tipi kilidi PQ icin
  de kosuyor). Serilestirme/JSON sozlesmesi PQ'nin kendi testinde kilitli.
  KALAN: faz kapanisinda tam envanter kontrolu (README tip tablosu).
- **G7 — KAPANDI 11.12** — README (collections tablosu, CollectionInterface istisna notu, terminal
  sıra tablosu, complexity bloğu, "Choosing the right tool", structural comparer
  6→7, exception ağacı, yeni "Priority queue design" bölümü) + changelog +
  DECISIONS 1.9 KAPANIŞ NOTU + handover. **A/B YAPILMADI** — yeni tip, OLD tarafı
  yok; POC-1 Spl karşılaştırması ve POC-2 arity ölçümü kanıt olarak §4'te (madde 83:
  ölçüm uydurulmaz). **Kardeş taraması (madde 91.3) CANLI BUG buldu → F.29**
  (eşitlik/hashing kapısı `CollectionInterface` tabanlı; Grouping/RangeIterator/
  PriorityQueue düz-nesne yoluna düşüyor).

## 6. Dondurulmus dersler

(faz kapaninca dolar)
