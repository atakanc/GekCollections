# F.27 — Enumerable motor göcü (Deneme kopyasindan ana repoya parca parca tasima)

Durum: KAPALI (G0..G6 + G6d borç tamam; son alt faz G6d 18.11.2026 `c004774`).
DURUM SATIRI DÜZELTMESİ (18.12.2026 doküman denetimi): faz kapanmıştı ama bu
satır AÇIK kalmıştı; handover "F.27 KAPALI" diyordu — üç katman üç farklı
durum taşıyordu. README §D istisnası gereği YALNIZ bu satır düzeltildi;
aşağıdaki gövde DONMUŞTUR (KAPALI dosyaya edit atılmaz kuralı).
Alt fazlar G0..G6 (asagida sabit sira). G0 KAPANDI (12.11,
`0eb6640`) + G1 KAPANDI (12.11, `96d1a02`) + G2a KAPANDI (12.11, `66046e1`;
kanit `changelog/2026-11-12.md`) + G2b KAPANDI (13.11, `b9a4399`; kanit
`changelog/2026-11-13.md`). G3 KAPANDI (13.11, `b25cca9`; kanit
`changelog/2026-11-13.md` G3 maddesi). G4 KAPANDI (13.11, `a6e30c7`; kanit
`changelog/2026-11-13.md` G4 maddesi). G5 ikiye BOLUNDU (kullanici karari
13.11): G5a KAPANDI (13.11, `226c3b7`; kanit `changelog/2026-11-13.md` G5a
maddesi). G5b KAPANDI (13.11, `96f23a7`; kanit `changelog/2026-11-13.md` G5b
maddesi — SecondIteratorInterface silindi). G6 siradaki (F.27'nin SON alt
fazi). B2 REVIZE (kullanici karari 13.11):
kalip G5a'da CIKTI (emptyStream paylasimi + Lookup hash kurulumu), duzeltme
+ A/B kaniti G6'da (asagida).
STRATEJI = STRANGLER/kopru, DECISIONS 2.29 + 2.29 UYGULAMA NOTU: 1b
motor-bazli montaj.
## Tetikleyici (kullanici karari 11.11.2026 aksam)

Kullanici, `C:\works\Projeler\Deneme-GekCollections` altina projenin bir
kopyasini alip Enumerable tarafini bastan yazdi. Yeni motorun sozlesme
degisiklikleri `src/Enumerables/Contracts/EnumerableInterface.php` icinde
belgelenmis durumda. Ayni arayiz arayisi ReversedCopy sorununu da (2.21
uygulama notundaki kullanici arayisi) cozuyor.

KARAR: gelistirme Deneme kopyasi UZERINDE devam ETMEZ. Kopyanin testleri ve
PHPStan/flow kurallari uygulanmadi; ana repodaki uc kapi disiplini kopyada
yok. Yol: **parca parca goc** — kopyanin motoru ana repoya, her modül kendi
commitinde, uc kapi YESIL kalarak tasinir.

## Kanit — uc A/B benchmark (11.11.2026, ayni platform, ayni PHP 8.5.11)

Arac: `C:\gekasistan\workspace\bench_enum_ab.php`, `bench_order_ab.php`,
`bench_set_group_ab.php`. Metodoloji: her iki repo AYNI namespace'i tasidigi
icin ayri surecte yuklendi; 1 warmup atildi, medyan raporlandi, her senaryo
2 tur kosuldu (tekrarlanabilirlik dogrulandi), anti-DCE sink ortak senaryolarda
iki tarafta esit.

### 1) where / select (n=100 000)

- where 50% -> toArray: ESKI 10,52 ms | YENI 4,63 ms → **2,27x**
- select x*2 -> toArray: ESKI 16,38 ms | YENI 5,72 ms → **2,86x**
- where -> select -> toArray: ESKI 15,90 ms | YENI 7,82 ms → **2,03x**
- where -> select -> where -> toArray: ESKI 21,42 ms | YENI 10,38 ms → **2,06x**
- select x3 (3 katman projeksiyon): ESKI 47,89 ms | YENI 18,76 ms → **2,55x**
- where -> count (terminal): ESKI 10,58 ms | YENI 5,02 ms → **2,11x**
- select -> count: iki tarafta 0,001 ms → esit (count devri ikinizde de calisiyor)
- Native kacis valfi: array_filter 2,84 ms | array_map 2,38 ms
  - Yorum: where'de ESKI native'in 3,7 kati yavasken YENI 1,6 katina inmis.

### 2) order / orderBy / thenBy (n=50 000, 3 alanli kayit)

- order() -> toArray: ESKI 310,1 ms | YENI 232,5 ms → **1,33x**
- orderBy(c) -> toArray: ESKI 164,9 ms | YENI 125,3 ms → **1,32x**
- orderByDesc(c) -> toArray: ESKI 166,4 ms | YENI 180,3 ms → **0,92x GERI** (B1)
- orderBy(a) (5 tekil anahtar, cok tie): ESKI 199,4 ms | YENI 128,8 ms → **1,55x**
- orderBy(a)+thenBy(b): ESKI 357,6 ms | YENI 241,9 ms → **1,48x**
- orderBy(a)+thenBy(b)+thenByDesc(c): ESKI 429,1 ms | YENI 288,3 ms → **1,49x**
- orderBy(c) kismen sirali girdi: ESKI 162,8 ms | YENI 124,4 ms → **1,31x**
- orderBy(c) -> first (terminal): ESKI 153,3 ms | YENI 120,7 ms → **1,27x**
- orderBy+thenBy -> count: iki tarafta 0,002 ms → esit (siralama yeniyor, dogru)
- where + orderBy + thenBy (karma zincir): ESKI 151,4 ms | YENI 103,7 ms → **1,46x**
- Native kacis valfi: usort 1-key 22,1 ms | 2-key 48,1 ms | 3-key 52,3 ms
- Bellek notu: order senaryolarinda YENI ~4 MB daha yuksek tepe (8-12 vs 4-6 MB).

### 3) set / group / join / cache (n=50 000)

- union (50k+50k, %50 cakisma): ESKI 37,58 ms | YENI 23,45 ms → **1,60x** (bellek 14→10 MB)
- intersect: ESKI 25,79 ms | YENI 20,42 ms → **1,26x** (bellek 10→6 MB)
- except: ESKI 28,34 ms | YENI 22,30 ms → **1,27x** (bellek 14→10 MB)
- distinct (10k benzersiz/50k): ESKI 14,34 ms | YENI 11,22 ms → **1,28x**
- distinctBy (key %1000): ESKI 16,34 ms | YENI 12,66 ms → **1,29x**
- groupBy (100 grup) -> count: ESKI 17,34 ms | YENI 13,85 ms → **1,25x**
- groupBy -> select(g->count) -> toArray: ESKI 17,45 ms | YENI 13,92 ms → **1,25x**
- join (20k x 5k): ESKI 16,13 ms | YENI 11,61 ms → **1,39x**
- groupJoin (20k x 5k) -> count: ESKI 14,57 ms | YENI 9,65 ms → **1,51x**
- concat (50k+50k): ESKI 11,73 ms | YENI 2,64 ms → **4,45x** (en buyuk kazanc)
- zip (50k, 50k): ESKI 12,36 ms | YENI 7,28 ms → **1,70x**
- cache: zincir + 2x tuketim: ESKI 19,28 ms | YENI 6,68 ms → **2,89x**
- partition: ESKI arayuzde YOK | YENI 5,61 ms (tek gecis, yeni yuzey)
- toDictionary (50k, terminal): ESKI 13,11 ms | YENI 21,14 ms → **0,62x GERI** (B2)
- Native kacis valfi: array_unique 1,48 | array_intersect 59,1 | array_diff 3,2 |
  array_merge 0,25 ms
  - Iki motor de `array_intersect`'i geciyor (PHP builtin string cast'i yuzunden agir).

### Sentez

- 2-3x bandi: where, select, cache, concat, partition → akis/uretim katmani
  iyilesmesi (generator tabani + sinif-iterator yiginin kalkmasi).
- 1,25-1,7x bandi: order/thenBy, groupBy/join, set operatörleri → motor isi
  yuku (karsilastirma/hash) baskin, goreli fark kucuk.
- Iki GERI satir (B1 orderByDesc, B2 toDictionary) YENI'nin implementasyon
  detayi; mimari dezavantaj degil. goc icinde duzeltilecek.
- Sonuc: parca parca goc performans acidan kanitli.

## Sozlesme farklari (gocun asil maliyeti — hiz degil, BURADA)

Yeni arayuzde ESKI'de OLMAYAN sozlesme degisiklikleri; test gocunun kaynagi:

1. **Tek-akis callable'lari YALNIZCA iki parametre alir: ($value, $key).**
   Ucuncu parametre (parent/akis) KALDIRILMIS. ESKI motor callable'a parent
   gecerdi; PHP fazla parametreyi yok saydigi icin benchmark'ta sorun olmadi,
   ANCAK ESKI testlerde parent'i kullanan kilit varsa kirilir. Biriktirici
   callable'lar kendi dogal imzasinda: aggregate ($acc,$value,$key),
   zip ($a,$b,$c), join ($outer,$inner), chunk keySelector ($chunk,$index).
2. **Entry ailesi** (`firstEntry`, `lastEntry`, `singleEntry`, `elementAtEntry`,
   `maxByEntry`, `minByEntry` + `*OrDefault` varyantlari): sonucu `[$key,$value]`
   DIZISI dondurur, KeyValuePair DEGIL. `KeyValuePair` yalniz `countBy` /
   `aggregateBy` donusunde kaliyor.
3. **`KeyConflict` enum** (FirstWins | LastWins | Throw): `toArray`,
   `toDictionary`, `merge` vb. terminal ve key-cakistiran ara metodlarda.
   ESKI'de cakisma politikasi yoktu (veya farkli).
4. **`*OrDefault` kesin kurali**: yalniz "bulunamadi / bos" halinde default;
   tekli-eslesme hatasi gibi diger hata kosullari HER ZAMAN atar, default
   hatalari YUTMAZ.
5. **Yeni yuzeyler**: `reject`, `takeUntil`, `skipUntil`, `limit`, `merge`,
   `unionBy`, `intersectBy`, `exceptBy`, `leftJoin`, `rightJoin`, `fullJoin`,
   `countBy`, `aggregateBy`, `maxBy`/`minBy`/`maxSelectedValue`/`*Entry` ailesi,
   `containsKey`/`has`, `only`, `exceptKey`, `normalizeKeys`, `entries`,
   `values`, `keys`, `shuffle`, `sort`/`sortDesc`/`sortKey`/`sortKeyDesc`,
   `appendKeyed`/`prependKeyed`, `when`, `pipe`, `partition`, `cast`,
   `toCollection`, `toGroupedArray`, `toGroupedDictionary`, `toLookup`,
   `empty`/`range`/`repeat`/`infiniteSequence`.
6. **AsyncEnumerable ailesi** (AsyncIterators/, ~40 sinif) — goc KAPSAMI DISI,
   ayri faz karari (asagida).

## Alt fazlar — SABIT SIRA (kullanici onayi 11.11.2026)

Her alt faz: kod + test + README/structure guncellemesi + uc kapi YESIL +
tek commit. Kapi kirmiziysa commit YOK (degismez kural).

- **G0 — zemin hazirligi — KAPANDI (12.11; kanit `changelog/2026-11-12.md`):**
  - Kopya kapisi olculdu: PHPStan 124 hata (95 Async / 29 sync; 110'u
    missingType.generics — mekanik, goc sirasinda dosya bazinda duzelir),
    flow KIRMIZI (probe ESKI; 3 ghost cozuldu, 5 imza kirilmasi probe
    bayatligi), phpunit YESIL (1215 test; 82 eksik = F.24 semsiye +
    ToCollectionTest kopyada hic yok).
  - KRITIK: kopya F.25-C/F.26 ONCESI taban (EnumHelper duruyor,
    compareKeys + SecondIteratorInterface yok; Enumerable disi 18 src
    dosyasi gercek farkli). GOC SINIRI: yalniz `src/Enumerables/`
    ailesi; koleksiyon tipleri + SequenceHelper + Contracts ANA repoda
    kalir. Kopyanin test yesili adaptasyon kaniti DEGIL (kopya eski
    tiplerle test edildi).
  - `tools/bench-enum-ab.php` kalicalastirildi (--suit=flow|order|set|all;
    B1/B2 senaryo adlarinda etiketli; her iki repoda smoke kosuldu).
  - parent taramasi: testlerde `$parent` 0 eslesme; 3-param closure 1 adet
    (ArrayListTest:703, koleksiyon seviyesi). Test gocü hacmi ~0; asil
    maliyet sozlesme maddelerinde (Entry/*OrDefault/KeyConflict).
- **G1 — cekirdek — KAPANDI (12.11, `96d1a02`; STRATEJI: STRANGLER/KOPRU,
  DECISIONS 2.29 + 2.29 UYGULAMA NOTU 1b; kanit `changelog/2026-11-12.md`):**
  YENI cekirdek motor gelir: `Enumerable` (248 satir iskelet) +
  `EnumerableChainInterface` + `EnumerableChainTrait` + `GeneratorIterator`
  + `WhereIterator` + `SelectIterator` + YENI `ReverseIterator` (iterable
  ctor) + `KeyConflict` enum. Henüz gocmemis operatorler ESKI
  `derive`/`_factory`/iterator altyapisiyla YENI `Enumerable` icinde
  yasamaya devam eder (KOPRU); her sonraki faz bir ESKI aileyi YENISIyle
  degistirir; G6'da kopru kodu TAMAMEN silinir. Boylece API hic eksik
  kalmaz, test hic kirilmaz, her fazda uc kapi YESIL kalir.
  ETUT BULGUSU (neden kopru): kopyanin Enumerable'i 15 senkron trait ile
  geliyor; trait'ler cekirdek olmadan ayri calismaz ve FilteringTrait
  where/reject ile birlikte ofType/cast/distinct'i de getirir → faz
  sinirlari trait sinirlarina oturmuyor; "yalniz where/select" mimari
  olarak imkansiz.
  G1 sabit isleri (etüt §6): (1) `Enumerable`'a `JsonSerializable` ekle
  (madde 3.3 — YENI'de yok, ESKI sozlesmesi); (2) `ReversedCopyInterface`
  donus tipi Iterator→Traversable LSP dogrulama; (3) E-1/E-2 count devrini
  YENI `findCount()` zincirinde `tryGetNonEnumeratedCount` (10 kilit) ile
  pozitif kontrol; (4) `asEnumerable()` (10 koleksiyon) + `Enumerable::wrap`
  (182) degismeden gecmeli (regresyon kilidi); (5) IteratorUnitTest (80) +
  ConcatIteratorTest (11) dogrudan ESKI iterator ctor'lari G1'de ESKI kalir
  (YENI Where/Select/Generator'dan bagimsiz). firstOrNull ailesi (15) +
  includeKey (8) → G6 sozlesme gocune birakildi.
  G1 KAPANIŞ NOTU (montaj, kullanici onayi 12.11, 1b varyanti): ESKI
  `Enumerable` sinifi (fabrika modeli) KALDI; YENI zincir MOTORLARI dosya
  olarak geldi ve yalniz where/select/reverse govdeleri baglandi (`derive` ici
  `new self` + `Iterator` sozlesmesi korundu, adaptor `iteratorize()`).
  `select` imzasi tek seciciye daraldi (2.28; 2-param olcumu 0). `singleOrNull`
  ESKI 3-argimanli predicate semantigini korumak icin dogrudan donguye
  cevrildi. Kopya ReverseIterator'daki `foreach` tuzağı (bos generator 2x'te
  THROW) ESKI acik-rewind+tampon deseniyle duzeltildi — ESKI test kilitleri
  davranis kaynagidir (dersler changelog'da). A/B flow suiti PARITE (±%2):
  kopru fazinda beklenen; gercek kazanc G6 kapanis kaniti. Kapilar: analyse 0
  + flow 25/25 + phpunit 1329/158449 (+32 zincir kilidi, dusus yok).
- **G2 — dilimleme + yanim etki — BOLUNDU (kullanici karari 12.11: G2a
  swap-only / G2b yeni yuzey + imza gocu):**
  - **G2a — swap-only — KAPANDI (12.11, `66046e1`; kanit
    `changelog/2026-11-12.md`):** take/takeLast/takeWhile/skip/skipLast/
    skipWhile/limit/chunk/defaultIfEmpty motorlari YENI zincir sozlesmesine
    gecirildi (9 dosya; LimitIterator SPL kacak → kendi motoru). Sayim
    kurallari ESKI deriveCount tablolariyla parite kilidi. KOK-NEDEN: ESKI
    SkipWhileIterator predicate'e degeri gondermiyordu; ESKI kilit bozuk
    davranisi yesile kilitlemisti → kilit tersine cevrildi + pozitif kontrol
    (DECISIONS 2.28 m1). B4 KAPISI: takeLast seekable hizli yolu geri
    eklendi (ESKI Countable+Seekable seek kisa yolu; A/B: 6,17→0,80 ms,
    ESKI parite; zincir kaynaklarinda YENI ustun 14,75→9,71 ms). Bench flow
    suitine 5 G2 senaryosu eklendi; gerileme YOK. Kapilar: analyse 0 +
    flow 25/25 + phpunit 1345/158517 (+16 kilit).
  - **G2b — yeni yuzey + imza gocu — KAPANDI (13.11, `b9a4399`; kanit
    `changelog/2026-11-13.md`):** takeUntil/skipUntil
    (TakeWhile/SkipWhile negasyon sarmalayicisi) + peek (tembel, non-terminal)
    + each (terminal) + appendKeyed/prependKeyed (KeyedInjectIterator) +
    append/prepend imza daralmasi (ESKI `$key` parametresi → appendKeyed'e
    tasindi) + chunk imza genislemesi (`$keySelector`; kopya ChunkIterator
    preserveKeys/keySelector alanlari — ESKI parca-ici-key-duser paritesi
    korunacak sekilde). PeekIterator G2b'de geldi.
    **Duzeltme (kullanici karari 13.11):** WhenIterator G2b'den
    CIKARILDI — tuketicisi when()/pipe() G6 listesindedir; tuketicisiz
    dosya tasimak kanitsiz yuzey yasagiyla (2.20/2.24/2.26/2.27)
    celisir; WhenIterator G6'da when() ile gelir.
- **G3 — siralamа — KAPANDI (13.11, `b25cca9`; kanit
  `changelog/2026-11-13.md`):** OrderedIterator YENI model (IteratorAggregate
  + generator + usort; kopyanin v1 tasarimi + normalize-insa-ani iyilesmesi;
  v2/OrderedIterator2 RED — selector O(n log n) + durum tasiyor, kopyada
  ornek olarak kaldi). KOPYA ENVANTER SURPRIZI: kopyada IterableSorter ve
  SortIterator OLU (referanslar yalniz yorum; sort* = order* alias'i) —
  ana repoda da SILDINELDI; sort* ailesi order* ALIAS'i (kullanici karari
  13.11; ESKI SortIterator'un asort/ksort + array_reverse-tie-bozma +
  iterator_to_array-dup-dusurme kusurlari kokten gitti). Varsayilan comparer
  Comparer::invariant() (culture-aware Default() birakildi — deterministik
  sira, 2.16 emsali; BC-break). shuffle() + ShuffleIterator yeni yuzey.
  **B1 + B3 KAPANDI** (asagidaki borc maddelerine bak). ReversedCopy
  arayisi: siralama motoru reversed kisayolu YON-BAĞIMLILIK nedeniyle
  override ETMEDI (sirali akisin tersi != ters child'i siralamak); 2.21
  uygulama notu arayisi G3'te KAPANDI — ReversedCopyInterface tuketicileri
  (ArrayList/LinkedList/RangeIterator/RepeatIterator/KvpArrayIterator)
  G1'den beri ReverseIterator tarafindan zaten kullaniliyor; siralama
  motoru bilincli olarak kisayol vermiyor (dogru karar, kanit: faz ici
  etut + OrderedIterator findCount/reversed kilitleri).
- **G4 — kume + birlesme — KAPANDI (13.11; kanit `changelog/2026-11-13.md`
  G4 maddesi):** distinct/distinctBy/union/unionBy/intersect/intersectBy/
  except/exceptBy/merge/concat/concatAll/zip + KeyFilter/MergeKeyMap.
  Kullanici onayli 8 karar + etut duzeltmeleri: intersectBy ESKI pariteydi
  (dokunulmadi); unionBy ikinci akisa selector UYGULAR (motor kodu referans,
  SetTrait docblock genellemesi yanlisti); except tekillikte parite (fark
  sanildi, probe A4/X1 ile olculdu). Sayim koprusu: `deriveWithCount` +
  `sumCount`/`minCount` (concat toplam, zip min, merge COUNT_NONE — karar 7).
  F1/F3 latent bug kapandi (bos generator ikinci akis). SecondIteratorInterface
  G5b kapanisinda silinecek (G4 sonrasi tuketici = yalniz Join/GroupJoin;
  sifir kaniti changelog'da). Bench set
  suiti: concat 2,47x, zip 1,57x, union 1,39x; gerileme YOK.
- **G5 — gruplama + join — BOLUNDU (kullanici karari 13.11: G5a gruplama /
  G5b join; gerekce: SecondIteratorInterface silimi yalniz join bitince
  anlamli, iki ayri yesil kapi = kucuk geri-alma yuzeyi):**
  - **G5a — gruplama — KAPANDI (13.11, `226c3b7`; kanit
    `changelog/2026-11-13.md` G5a maddesi):** GroupedIterator zincir dugumu
    (durum tasimaz; her tuketimde taze Lookup) + Grouping (final + ArrayAccess
    tip sikilastirmasi; ZENGIN API korundu — kopyanin dar modeline inilmedi)
    + Lookup (final + emptyStream paylasimi KC; applyResultSelector olu →
    silindi; CreateForJoin KB → G5b) + groupBy govde gocu + countBy/
    aggregateBy yeni yuzey (KA; groupBy+resultSelector kompozisyonu).
    GroupingInterface ana repoda ZATEN VARDI; @internal kaldirildi (K4).
    KE karari: resultSelector akis ANAHTARI = grup anahtari (ESKI sayac
    anahtari kusuruydu). **F.26-F1 sahte-OuterIterator yan kaydi KAPANDI.**
    **B2 kalibi CIKTI:** emptyStream paylasimi + Lookup hash kurulumu;
    duzeltme + A/B kaniti G6'ya (toDictionary terminal gocu G6 listesinde).
    Bench set: groupBy 18,3→16,4 ms (1,11x); gerileme YOK. KOPYADA COP
    (ps_after_tn/ps_after_use/ps_final.php) alinmadi (madde 68).
    Ders: worktree A/B'sinda vendor junction'i sahte OLD olcer — kopya +
    dump-autoload sart (madde 54 ailesi).
  - **G5b — join ailesi — KAPANDI (13.11, `96f23a7`; kanit
    `changelog/2026-11-13.md` G5b maddesi):** join/groupJoin zincir dugumune
    swap (her tuketimde taze Lookup, durum tasimaz; findCount null, reversed
    YOK — join YON-BAGIMLI) + leftJoin/rightJoin/fullJoin yeni motorlar
    (NULL-dolgu; fullJoin sirasi: eslesme → eslesmeyen dis → eslesmeyen ic;
    KARAR 13.11: ayni commit ailesi) + Lookup::CreateForJoin devri (KB
    beklemesi karsilandi; null-anahtar kavrama-disi .NET paritesi).
    **SecondIteratorInterface SILINDI** — tuketici sifir kaniti: getSecondIterator
    cagricisi src+tests+tools'ta YOK (Intersect*/Set'teki `$secondIterator`
    ALANI arayuzle ilgisiz; ad benzerligi tuzağı changelog dersi).
    JoinBucketIndex yalniz AsyncIterators altinda kaldı — sync bagimlilik YOK
    (etut kapandi). ESKI probe 31 vaka: 26 parite + 5 bilincli fark (3 yeni
    yuzey + 2 imza 2.28 m1). Bench: join 1,19x, groupJoin 1,16x; gerileme YOK.
    Kapilar: analyse 0 + flow 25/25 + phpunit 1483/158758 (+17 kilit).
    G5 KAPANDI (G5a+G5b); B2 kalibi G5a, duzeltme+kanit G6.
- **G6 — terminal + bilesim:** toArray/toList/toDictionary/toHashSet/toLookup/
  toCollection/toGroupedArray/toGroupedDictionary + cache/partition/when/pipe +
  aggregation/quantifier/element ailesi (Entry varyantlari dahil) +
  `cast`/`ofType` TypeExpressionParser + **KeyingTrait kalanlari (kullanici
  onayi 13.11 — G4 etudu): withKeys/mapWithKeys/flip/entries/values/keys/
  containsKey/has/combine + WithKeys/MapWithKeys/Flip/Entries/
  OnlyValuesOrKeys/Combine iterator'lari** (normalizeKeys ESKI motoru G6'da
  YENI withKeys/values'a baglanir). **KAPANIŞ KOŞULU: G1'den beri yasayan
  STRANGLER kopru kodu (ESKI `derive`/`_factory`/`_countFn` + ESKI iterator
  ctor'lari) TAMAMEN silinir; firstOrNull ailesi + includeKey sozlesme gocu
  (15+8 kilit) burada; semsiye testler yeniden kosulur.**

  **G6 UC ALT FAZA BOLUNDU (kullanici karari 13.11 aksam — geri-alma yuzeyini
  kucultmek icin): G6a sozlesme + aggregation/quantifier/element + Entry /
  G6b KeyingTrait kalanlari + cast/ofType TypeExpressionParser +
  normalizeKeys->withKeys/values / G6c terminal to* + cache/partition/when/
  pipe + B2 + KOPRU YIKIMI + semsiye testler + saf A/B. Her alt faz tek
  commit, uc kapi YESIL.**

  **G6a KAPSAM + KARARLAR (kullanici onayi 13.11 aksam, 7 madde; ESKI probe
  baseline `workspace/g6a_eski_baseline.json` 112 vaka, HEAD `96f23a7`):**
  - **K1 OrNull ailesi SILINIR** (firstOrNull/lastOrNull/singleOrNull/
    elementAtOrNull) — belirsizlik: ogem mi null, bulunamadi mi null. Yerine
    Entry ailesi (`[$key,$value]` DIZISI, DECISIONS 2.28 m2). *OrDefault
    zaten null default kabul eder. Tuketici gocleri: ArrayList::find/findLast
    (L848/869), Grouping (G5a "zengin API" notu REVIZE — firstEntry/lastEntry),
    RangeIterator. G5a Grouping zengin-API karari K1 ile revize edildi
    (kullanici: "G5'te de kalmamasi gerekiyordu, gozumden kacamiss").
  - **K2 elementAt SIRA (int) semantigi** (LINQ ElementAt); anahtar erisimi
    `elementByKey`/`elementByKeyOrDefault` + kisaltma `get`. ESKI anahtar
    semantigi (probe EA2/EA9) bilincli kirilir.
  - **K3 max/min/average bos akista THROW** (InvalidOperationException, LINQ
    paritesi). ESKI `0`/`0.0` (probe M2/MI2/AV2) 6+ kilit tersine cevrilir +
    pozitif kontrol. `*OrDefault` default yolu.
  - **K4 aggregate deger-donusu** `($acc,$value,$key)` (kopya + .NET). ESKI
    referans-mutasyon `($acc,$value)` (probe A1 vs A2) kaldirilir; 4 test
    deger-donusune gocer. Bos+seed yok throw; bos+seed resultFn uygulanir.
  - **K5 containsItem/sequenceEqual callable KABUL EDER** (kullanici karari —
    DECISIONS 2.11 daraltmasi: callable yasagi yalniz getHashCode gerektiren
    zorunlu yerlerde; contains/sequenceEqual gibi sade esitlikte callable
    kullanici kolayligi). Imza: `EqualityComparerInterface|callable|null`.
    ESKI TypeError (probe CI5/SE8) duzelir.
  - **K6 maxBy/minBy selector ZORUNLU** (null->oge yolu kalkar; probe MB5
    ArgumentCountError olur). Ogenin kendisini kiyaslamak icin max/min.
  - **K7 yeni yuzeyler G6a'da:** maxOrDefault/minOrDefault/maxByOrDefault/
    minByOrDefault/maxSelectedValue/minSelectedValue/(max|min)SelectedValueOr
    Default/maxByEntry/minByEntry/(max|min)ByEntryOrDefault + firstEntry/
    lastEntry/singleEntry/elementAtEntry(+*OrDefault) + elementByKey(+Or
    Default)/get. Tek motor: `scanExtremum` (max/min ailesi) + Entry
    yardimcilari (findFirstEntry/findLastEntry/trySingleEntry/tryEntryAt/
    findEntryByKey).
  - **Montaj tarzi:** kopyanin AggregationTrait/QuantifierTrait/ElementTrait
    mantigi ALINIR ama ana reponun FABRIKA MODELINE (`($this->_factory)()`,
    `_countFn`, `tryGetNonEnumeratedCount`) uyarlanir (G2-G5 kalibi; kopya
    `$this->iterable`/`toIterator` bekler, ana repoda yok). `scanExtremum`
    `Comparer::normalize($comparer, Comparer::invariant())` (G3 varsayilan
    comparer karariyla hizali).
  - **K7 SONUCU (kullanici onayi 13.11 gece):** maxSelectedValue/minSelectedValue
    geldigi icin `max`/`min` SELECTOR parametresini KAYBEDER — uc ayri ad uc
    net islev (max=OGE, maxBy=kriterle OGE, maxSelectedValue=kriterin DEGERI;
    kopya docblock gerekcesi: selector overload'u "neyi kiyasladigini degistirir,
    neyin donecegini degil" ilkesine aykiri). Yeni imza:
    `max(ComparerInterface|callable|null $comparer = null)` (comparer 1.
    parametreye cikar). ESKI `max($selector)` → `maxSelectedValue($selector)`;
    ESKI `max(null, $cmp)` → `max($cmp)`. Test kilitleri: EnumerableConstruction
    max/min selector 2 + EnumerableComparer max/min(null,cmp) 2 + EquatableComparer
    max() 1 (bu sonuncu selector'suz, degismez).
  - **Kapsam DISI (G6b/G6c):** to* terminalleri, cache/partition/when/pipe,
    KeyingTrait kalanlari, cast/ofType parser, kopru yikimi.

  **G6a KAPANDI (14.11, `b24f963`; kanit `changelog/2026-11-14.md` G6a
  maddesi):** sozlesme gocuydu (motor degil). OrNull 4'lusu SILINDI → Entry
  ailesi; elementAt SIRA(int) + elementByKey/get; max/min/average bos throw;
  aggregate deger-donusu; containsItem/sequenceEqual callable (2.11 REVIZYONU);
  maxBy/minBy selector zorunlu; max/min selector KAYBETTI (max/maxBy/
  maxSelectedValue); includeKey kalkti. scanExtremum TEK motor + Entry
  yardimcilari fabrika modeline uyarlandi. Tuketiciler (ArrayList::find/
  findLast, Grouping, RangeIterator) + SequenceHelper::sameSequence callable
  dali gocu. Kapilar: analyse 0 + flow 25/25 + phpunit 1484/158752 (assertion
  -6 = OrNull coklu-blok → Entry tek-assertion, kilit kapandi). smoke 39/0.
  **G6b KAPANDI (14.11, kanit `changelog/2026-11-14.md` G6b maddesi):**
  KeyingTrait kalanlari + cast/ofType parser + normalizeKeys kompozisyonu.
  Kullanici onayli kararlar (oturum basi 14.11): has = containsKey ALIAS'i;
  normalizeKeys adi kalir, govde kompozisyon (false≡values, true≡entries —
  ESKI KeyValuePair uretimi G6a Entry karariyla [$k,$v] tuple'a gecer);
  combine en-kisa-taraf-durdurur (kopya sozlesmesi, probe CB2/CB3/CB5);
  CAST KARARI (probe 19 FARKin 13unun kaynagi): ESKI sessiz-coercion
  (cast('int')'de 'x'→0) KALDIRILDI — YENI: strict kontrol varsayilan,
  `coerce: true` bayragi donusum yapar, callable hedef KALDIRILDI (select'in
  isi), hedef tip-ifadesi grameri (TypeExpressionParser — ofType ile TEK
  kaynak). ESKI 4 cast kilidi + IteratorUnitTest cast/OfType testleri yeni
  sozlesmeye gocurdu. 6 yeni iterator (WithKeys/MapWithKeys/Flip/Entries/
  OnlyValuesOrKeys/Combine) + TypeExpressionParser src'ye; NormalizeKeysIterator
  SILINDI; OfTypeIterator parser'i TypeExpressionParser'a devretti (348→110
  satir). Kapilar: analyse 0 + flow 25/25 + phpunit 1537/158851 (+53 test).
  **G6c DONDLU BOLUNME (kullanici karari 14.11 — kopru GECICIDIR, yikilacak;

  2.29 G6c KARARI):** **G6c-1 KAPANDI** (`fc64089`): terminal to* sozlesme

  gocui — toArray/toDictionary KeyConflict (varsayilan Throw; gecersiz

  anahtar tipinde yonlendirme mesajli InvalidOperationException) + B2

  (addKeyValueWithConflict TEK-PROBE; uc sozluk tipinde insert KeyConflict

  alir; A/B tryAddKeyValue -%40, toGroupedDictionary -%42) + 2.28 m1 argc=2

  (toDictionary/toGrouped*/count/sum). Kopyanin null-anahtar "Duplicate key"

  yalani ALINMADI (D3 "Key must not be null." korundu). **G6c-2 SIRADAKI:**

  yeni yuzeyler HEPSI (toLookup/toHashSet/partition/when/pipe/reject/flatten

  + WhenIterator/PartitionIterator; kullanici karari 14.11). **G6c-3:**

  KOPRU YIKIMI / kernel swap (derive/_factory/_countFn/factoryOf/iteratorize/

  convertToIterator SILINIR; Enumerable -> iterable + toIterator +

  newEnumerable + trait govdeleri; OrderedEnumerable montaji; asEnumerable

  donus tipleri 12 uygulayici; 4.12 yeniden-tuketim regresyon kilidi;

  serilestirme muhafizlari GERI EKLENECEK — kopyada YOK). **G6c-4:** kapanis

  (semsiye testler + saf A/B + F.27 KAPANIŞ etiketi).

  **G6c SIRAMA REVİZYONU (kullanıcı kararı 15.11, B seçeneği — DECISIONS 2.29
  G6c SIRAMA REVİZYONU):** yürüyüş sırası **G6c-1 → G6c-3 (KÖPRÜ YIKIMI) → G6c-2
  (yeni yüzeyler) → G6c-4**. Gerekçe: G6c-2 önce gitseydi 7 yeni yüzey köprü
  modeline (derive/_factory) yazılıp G6c-3 kernel swap'ında ikinci kez
  çevrilecekti; sıra çevrilince her gövde bir kez yazılır ve kernel mevcut 120
  metot + 1555 testlik SABİT yüzeyle tek değişkenle doğrulanır. Yukarıdaki
  G6c-1/2/3/4 TANIMLARI geçerli, yalnız YÜRÜYÜŞ sırası değişti.

  **G6c-2 KAPSAMI KARARA BAĞLANDI (15.11, DECISIONS 2.28 G6c-2 K1-K8):**
  ALINIR — `toHashSet` (K1; F.25-B kaldırması REVİZE, probe: toCollection
  HashSet ile parite, semantik çakışma YOK), `empty` ad normalizasyonu (K2;
  `Empty()` zaten canlı — 25+ test, Lookup::$emptyStream), `infiniteSequence`
  (K3), `range(..., int $step=1)` + RangeIterator 9 aritmetik nokta (K4),
  `flatten` (K5), `partition` (K6; probe: iki-where generator'da ikinci turda
  BOŞ üretiyor — partition tek-geçis+tampon veriyor), `when`+`pipe`+`reject`
  (K7; WhenIterator kopyadan), `toLookup` (K8; Lookup::create hazır).
  ALINMAZ (madde 68 çöp) — IterableSorter, OrderedIterator2, SortIterator,
  NormalizeKeysIterator (G3/G6b'de bilinçli reddedilmiş/silinmiş).
  Kopya Enumerable.php 249 satır vs ana 2747 — G6c-3 hedef iskelet boyutu.


**G6c-3 KARARLARI + ETUT (15.11.2026, kullanici onaylari; DECISIONS 2.29
G6c-3 KARARLARI). Etut: `workspace/g6c3_etud_raporu.md`; baseline probe:
`g6c3_baseline_probe.php` (ana) + `g6c3_kopya_probe.php` (kopya), HEAD
`2f8ac0f`. Uc kritik etut bulgusu + iki probe duzeltmesi:**
1. **Motorlar ZATEN hedef modelde.** 49 zincir motorunun tamamina yakini
   EnumerableChainTrait + findCount()/reversed() + IteratorAggregate +
   generator govde ile kopyayla birebir (WhereIterator ana == kopya).
   Gercek fark YALNIZ Enumerable.php (2576) + OrderedEnumerable.php.
   Motor dosyalarina DOKUNULMAZ.
2. **Kopyanin 14 trait govdesi ALINMAZ** (madde 68 genellemesi): kopya
   G6a/G6b/G6c-1 sozlesme gocu ONCESINI tasiyor (sort() donus tipi,
   KeyConflictsiz toArray, OrNull ailesi). DOGRU YOL: ana repodaki MEVCUT
   govdeleri (sozlesme dogru + 1555 test kilidi) derive -> newEnumerable
   kalibina CEVIRMEK. Kopya yalniz HEDEF MODEL referansi.
3. **factoryOf/countFactoryOf/iteratorize/convertToIterator SILINIR** —
   yeni modelde $iterable IteratorAggregate nesnesinin KENDISINI saklar;
   toIterator() her tuketimde taze getIterator() cagirir, rewindable zincir
   dogal gelir. 6 dalli tip agaci wrap()a tasinir.

**PROBE ILE DUSELTILDI (madde 82(e), kendi iddiamiz probe edildi):**
- K1 "bilincli kirilma" DEGIL: order()->where/cache/reverse/select() ana
  repoda ZATEN Enumerable donduruyor (thenBy YOK; derive govdesi new self
  kullaniyor). Kopya modeli davranisi DEGISTIRMEZ, RESMILESTIRIR. Kirilma
  yuzeyi ~0. K1 yalniz tip seviyesine tasir + _sortSpecs/_baseFactory/
  buildFactory kalkar.
- concat(ham generator) ikinci tuketim ANA ve KOPYADA DA throw ("Cannot
  traverse an already closed generator") — DAVRANIS PARITESI. Ilk taslak
  "kopya sessiz BOS uretir" dedi, kopya probe edilince YANLIS cikti. Yeni
  modelde ikinci-kaynak ham generator throw PARITE ile korunur; ikinci
  tuketimde yeniden-uretim AYRI yuzey karari (G6c-3 kapsami degil).

**Kullanici kararlari (K1-K4):** K1 OrderedEnumerable KOPYA MODELİ
(newEnumerable override + iterable instanceof OrderedIterator). K2 thenBy
IMMUTABLE (new static; ayni-nesne-mutasyonu KALKAR; kilit tersine +
pozitif kontrol — probe: ana AYNI, kopya FARKLI). K3 Trait bolunmesi AYRI
FAZ (G6c-3d). K4 convertToIterator public static SILINIR (sifir tuketici).

**ALT-ADIM SIRASI (kullanici onayli):** G6c-3a kernel swap (derive gecici
uyumluluk katmani; tek degisken = kernel; OrderedEnumerable montaji; sayim
devri _countFn -> findCount uc-kapi: is_countable / findCount / tam
gezinti) -> G6c-3b govde gocu aile aile (5 grup: slicing+side-effect /
filtering+projection+keying / set+merge / group+join / composition+
terminal; son derive ile derive/deriveCount/deriveWithCount/sumCount/
minCount SILINIR) -> G6c-3c kapanis (4.12 yeniden-tuketim regresyon kilidi
+ serilestirme muhafiz kilidi + asEnumerable donus tipleri) -> G6c-3d
trait bolunmesi (ayri faz).

  **G6c-3a KAPANDI (15.11.2026, `9b88344`; kernel swap — tek degisken =
  kernel).** Alan `protected Closure $_factory` -> `protected iterable
  $iterable`; `_baseFactory` SILINDI. ctor zincir duzlestirme `$source->
  iterable` devralir, `Closure` -> `GeneratorIterator` (madde 4.12
  yeniden-tuketim). `toIterator()` / `newEnumerable()` /
  `newOrderedEnumerable()` geldi; `getIterator()` -> `yield from`.
  `convertToIterator` SILINDI (K4). **GECICI KATMAN (bilincli, A planI):**
  `derive`/`deriveWithCount`/`factoryOf`/`_countFn` DURUYOR — govde gocu
  G6c-3b'de aile aile `newEnumerable(new Motor(...))`'a gecince son `derive`
  ile fiziksel olarak kalkacak; sayim devri `_countFn` -> `findCount()`
  uc-kapisi (is_countable / findCount / tam gezinti) G6c-3b kapanisina
  birakildi. OrderedEnumerable kopya modeli (K1+K2): `_sortSpecs`/
  `_baseFactory`/`buildFactory` SILINDI; `thenBy` kapisi `$iterable
  instanceof OrderedIterator` + `new static` (immutable); `newEnumerable`
  override -> aradan gecen operator `thenBy` yetkisini duser; `order*`
  ailesi `newOrderedEnumerable` kapisina gecti (sayim kisayolu korunur —
  kopyadan bilincli sapma). **Probe duzeltmesi (madde 85):** K1 "bilincli
  kirilma" DEGIL — order()->where/cache/reverse/select ana repoda ZATEN
  Enumerable donduruyordu; kopya modeli RESMILESTIRIR, kirilma yuzeyi ~0.
  Yeni kilit: `OrderedEnumerableContractTest` (10 test; K1 tip-dusurme +
  K2 immutable-iki-kol-bagimsiz + sayim devri). Kapilar: analyse 0 + flow
  25/25 + phpunit 1565/158937 (+10 test). **SIRADAKI: G6c-3b govde gocu
  (5 aile; ilk: slicing + side-effect).**

  **G6c-3b-1 KAPANDI (15.11.2026, `cf66988`; Grup 1 govde gocu — slicing +
  side-effect, 16 metot; kanit `changelog/2026-11-15.md` G6c-3b-1 maddesi).**
  Kalip: `derive(fn => iteratorize(new Motor($it, ...)), KURAL)` →
  `newEnumerable(new Motor($this->iterable, ...))`; sayim devri `_countFn` →
  motor `findCount()`. IKI YAPISADIM KARAR (kullanici onayi 15.11): **K-A**
  `countFactoryOf`a `EnumerableChainInterface` dali (motorlar Countable degil;
  sayim `findCount()`tan kurulumda BIR KEZ alinir, akis gezilmez — probe:
  `countFactoryOf(TakeIterator)`=NULL; bu dalsiz govde gocu sayimi sile sile
  ilerlerdi ve 4 mevcut kili kirmiziya çevirirdi); **wrap hedef model** (fabrika
  6 dal kalkti; dizi GeneratorIteratora sarilmiyor → tip gorunurlugu + sayim
  O(1) kanali + B4 dizide `array_slice` Yol 0 olarak geri geldi, 6.12→0.02 ms).
  **K-B kabul:** negatif dilimde sayim kanali false→true (take/takeLast→0,
  skip/skipLast→tam); icerik/anahtar degismedi, 4 pozitif kilit eklendi (kilit
  SILINMEDI). KAZANIM: limit+chunk sayim kisayolu geldi (ESKI deriveda kural
  yoktu). **Probe diff (99 vaka): 22 fark, TAMAMI sayim kanali; icerik/anahtar/
  reconsume FARKI YOK** (chunk ctor-throw paritesi korundu). A/B (OLD=`9b88344`
  worktree, vendor kopya + getFileName kaniti, sink esit): takeLast %98,
  chunk→count %100, take %89, limit %63, skip %66, append %45; SET parite;
  gerileme YOK. Kapilar: analyse 0 + flow 25/25 + phpunit 1569/158971 (+4).
  **G6c-3b-2 KAPANDI (16.11, `27ffa76`; Aile 2 govde gocu — filtering +
  projection + keying, 15 metot; kanit `changelog/2026-11-15.md` G6c-3b-2
  maddesi + DECISIONS 2.29 G6c-3b-2).** K-L ofType EAGER throw (fail-fast
  iyilesme); K-M SelectManyIterator zincire tasindi (OuterIterator kalkti);
  iki bug (ReverseIterator dizi child TypeError — B4 genellemesi 2. kanit;
  OrderedEnumerable K1 ihlali reverse ile ortaya cikti). shuffle aile 2ye
  dahil, combine aile 3e tasindi. A/B: reverse %79, selectMany %66, keys %59;
  gerileme YOK. Kapilar: analyse 0 + flow 25/25 + phpunit 1569/158971.

  **G6c-3b-3 KAPANDI (16.11, `b4b6b29`; Aile 3 govde gocu — set + merge +
  combine, 13 metot; kanit `changelog/2026-11-16.md` G6c-3b-3 maddesi +
  DECISIONS 2.29 G6c-3b-3).** union/By, intersect/By, except/By, distinct/By,
  merge, concat/All, zip, combine. IKI KARAR (kullanici onayi 16.11): **K-N**
  `EnumerableChainTrait::sourceCount` (cok-kaynakli motor sayimi; is_countable
  → count, EnumerableChainInterface → findCount recursive, else null — K-A'nin
  motor-tarafi karsiligi; Concat/Zip/Combine findCountlari kullanim); **K-O**
  `MergeIterator::findCount` → null (buildMap KURULUMDA O(n) gezinti + cakisma
  Throw erken atmasi = LAZY ihlali; lazy_probe kaniti; kopru COUNT_NONE idi →
  null parite). KOPRU DARALMASI: deriveWithCount/sumCount/minCount SILINDI
  (karar 7 motor findCountuna devretti); derive/deriveCount kaliyor (kalan 9
  kullanicisi aile 4). zip → newTypedEnumerable (tip-deristiren). Ikinci kaynak
  HAM iterable (factoryOf/iteratorize kalkti; motor her tuketimde yeniden gezer).
  Baseline probe 58 vaka diff = 2 fark (ikisi de sayim kanali iyilesmesi, K-N
  beklenen). A/B (OLD=27ffa76, sink esit 6264000): concat %44, union %13, except
  %12, intersect %11, distinct %11, distinctBy %9; gerileme YOK. Kapilar: analyse
  0 + flow 25/25 + phpunit 1569/158971 (test sayisi sabit — davranis farki yok).

  **G6c-3b-4 KAPANDI (16.11, `7d2c606`; Aile 4 govde gocü — group + join, 8 metot +
  KOPRU YIKIMI; kanit `changelog/2026-11-16.md` G6c-3b-4 maddesi + DECISIONS 2.29
  G6c-3b-4).** groupBy/countBy/aggregateBy (GroupedIterator) + groupJoin/join/leftJoin/
  rightJoin/fullJoin (JoinIterator ailesi) `derive(...)` → `newTypedEnumerable(new
  Motor($this->iterable, $inner, ...))`. Ic kaynak HAM iterable (motor Lookup'u
  getIterator icinde her tuketimde yeniden kurar — parite). Motor envanteri: 6 motorun
  TAMAMI zaten zincir dugumu → K-M kalibi GEREKMEDI, motorlara dokunus yok (tek
  istisna: GroupedIterator docblock TElement karari — hedef modelde `$this->iterable`
  somut TValue tasidigi icin resultSelector sozlemesi `callable(TKey, Grouping<TKey,
  TElement>)` olarak ilk kez BAGLANDI; kopyanin `callable(mixed, Grouping)` hali KE
  karariyla celisir, alinmadi — madde 83). KARAR A (kullanici onayi): `derive`/`deriveCount`
  + COUNT_* sabitleri bu committe SILINDI (sifir kalan kullanicinin olu kodu ertelenmedi);
  factoryOf/iteratorize olu adacik (dis tuketici 0, yalniz birbirini cagirir) + `_countFn`
  CANLI → aile 5 kapanisinda silinir. Baseline probe 65 vaka diff = 0 FARK (LAZY 7 vaka
  kurulumda-gezinti-0 + K1 tip-dusurme + Lookup paylasilan bos-akis kimligi dahil). A/B
  (OLD=b4b6b29, sink esit 5011200, derive-varligi cift-kaniti): groupBy -%8.5, countBy
  -%9, aggregateBy -%8, leftJoin -%8, groupJoin -%8.7, fullJoin -%4.2, join -%3; gerileme
  YOK (union/intersect/except +%3-4 = kodu degismemis satirlarda sistem gurultusu, iki
  turda dogrulandi). Kapilar: analyse 0 + flow 25/25 + phpunit 1569/158971 (test sayisi
  sabit). **SIRADAKI: G6c-3b aile 5 + KAPANIŞ (factoryOf/iteratorize adacigi + _countFn
  fiziksel silinisi; sayim devri findCount uc-kapisi; cache() hedef model; OrderedEnumerable
  thenBy _countFn bagimiligi).**
  **G6c-3b-5 KAPANDI (16.11, `4fbb5f8`; sayim devri — aile 5in sayim bacagi;
  kanit `changelog/2026-11-16.md` G6c-3b-5 maddesi + DECISIONS 2.29 G6c-3b-5).**
  `_countFn` alani + `countFactoryOf` + ctor `countFn` parametresi SILINDI;
  ctor kopya paritesi `__construct(iterable|Closure $source)`. Sayim kanalinin
  TEK noktasi `resolveCount()` UC-KAPI (kullanici karari 16.11, sirasi
  KULLANICI TANIMI): 1. EnumerableChainInterface→findCount, 2.
  EnumerableInterface→tryGetNonEnumeratedCount, 3. is_countable→count.
  ILK-ESESEN-KAZANIR + DUR kurali (kapi eslesip uretemezse sonraki kapuya
  dusmez; K-O ruhu). Sayim KAYDEDILMEZ, her sorguda yeniden okunur (F.22
  E-1/E-2 canlilik). Turetilmis gorunum gocu kalibi: `new Enumerable(new
  GeneratorIterator($fn, $canliSayimClosure))` — GeneratorIterator::$count
  tipi `(\Closure():int)|int|null` (mutable kaynakta sabit int YANLISTIR).
  7 goc noktasi (Dict/ODict/SDict getKeys-getValues, LL::reversed,
  SS::reverse); asEnumerable'lar `new Enumerable($this)` olarak degismedi.
  OrderedEnumerable thenBy `_countFn` bagimiligi kendilginden kapandi (kapi 1
  OrderedIterator findCount→inheritCount). YENI CountChannelTest (5) +
  Fixtures/CountChannelFakeEnumerable (115 metot BadMethodCall → kanalın
  count() degil tryGet() cagirdigi kaniti). Probe diff 51 vaka: 3 fark hepsi
  beklenen (kapi 2 canli + zincir-ustunde-canli-sayim iyilesmesi). Kapilar:
  analyse 0 + flow 25/25 + phpunit 1574/158987 (+5). A/B: where→count %13
  kazanc, gerileme YOK.

  **G6c-3b-6 KAPANDI (16.11, `ec62f1c`; cache hedef model + KOPRU GOMULDU;
  kanit `changelog/2026-11-16.md` G6c-3b-6 maddesi + DECISIONS 2.29 G6c-3b-6).
  G6c-3b AILE 5 + KAPANIS TAMAMLANDI — KOPRU KODU SIFIR.** cache() hedef
  model: `newEnumerable(new CachedIterator($this->iterable, $executeIterator))`
  — closure+$shared memoize numarasi KALKTI (paylasilan ornek $iterable'in
  kendisi, madde 4.12 kazanimi). CachedIterator kopyadan TAM YUZEY tasindi
  (kullanici karari: kanitsiz yuzey elestirisi asildi; son-ureticiler
  populate-oncesi InvalidOperationException, kisayollar notr null; arayuzle
  isaretli DEGIL — cache tetiklenmesine bagli). cache(true) CAGRI ANINDA
  tamponlar: BILINCLI semantik degisim (kullanici karari; sayaclı lazy/eager
  kilitleri CacheContractTest 17 test). factoryOf + iteratorize fiziksel
  SILINDI (adacik yandi); reflection kalinti kilidi yazildi. F.23 D-b paritesi
  probe'landi: foreach deseni tuketilmis-generatorda Throwable paritesi (mesaj
  kaymasi olculdu, tip ayni). Probe diff 51 vaka: 5 fark hepsi beklenen.
  Kapilar: analyse 0 + flow 25/25 + phpunit 1591/159035 (+17). A/B: cache
  15,4→6,8 ms (%56 KAZANC). **KOPRU IZLERI CANLI SAYIM: derive 0, factoryOf
  0, iteratorize 0, _countFn 0, countFactoryOf 0 — KOPRU KODU SIFIR.**
  SIRADAKI: G6c-3c kapanis (4.12 regresyon kilidi + serilestirme muhafiz
  kontrol kilidi + asEnumerable donus tipleri 12 uygulayici), sonra G6c-3d
  trait bolunmesi, G6c-2 yeni yuzeyler, G6c-4 kapanis.

  **G6c-3c KAPANDI (17.11.2026, `c8eab14`; kapanis kilitleri — SAF TEST + tek tip
  imzasi, davranis degisikligi YOK; kanit `changelog/2026-11-17.md` G6c-3c maddesi).**
  KARAR K1-A (kullanici onayi 17.11): asEnumerable native donus tipi 12/12
  EnumerableInterface (ArrayList'teki somut Enumerable daraltmasi arayuze
  normalizasyon; docblock SOMUT kaldı — `@return Enumerable<TValue>`; formül:
  native arayüz + docblock somut, PHPStan ikisini görür). YENI
  ReconsumeContractTest (50 test / 116 assertion): 4.12 yeniden-tuketim semsiyesi
  (6 kaynak-tipi × cift tuketim + ic ice 3x3 + iki taze iterator + zincir + 10
  koleksiyon asEnumerable dataProvider); throw TIP paritesi (kaynak-ham-generator
  2x = Error yield-from kapisi; zincir-üstü 2x = Exception foreach kapisi — probe
  olcumlu, mesaj kilitli degil madde 83); serilestirme muhafiz KEISIF kilidi (F.24
  kalibi: her somut Enumerable alt sinifi NotSupportedException surdurmeli) +
  reflection kilidi (madde 3.3 kendi-bildirim); asEnumerable keisif (reflection
  implementsInterface — DOLAYLI dahil 12; regex-implements Grouping'i kacirirdi) +
  runtime taze-ornek kilidi (madde 21). Baseline probe diff 51 vaka = 0 FARK.
  A/B KOSULMADI (bilincli): uretim yolu ayni, olculecek yeni kod yolu yok. Kapilar:
  analyse 0 + flow 25/25 + phpunit 1641/159151 (+50). SIRADAKI: G6c-3d trait
  bolunmesi (ayri faz, K3), sonra G6c-2 yeni yuzeyler (ESKI probe zorunlu, ders 69),
  G6c-4 F.27 KAPANIŞ.

  **G6c-3d-1 KAPANDI (17.11.2026, `ea1f633`; trait bolunmesi ILK dilim —
  Filtering/Projection/Slicing/SideEffect, 19 metot, SAF TASIMA; kanit
  `changelog/2026-11-17.md` G6c-3d-1 maddesi).** Enumerable.php 2593 -> 2274
  satir; 4 trait `src/Enumerables/EnumerableTraits/` altinda (kopya adlar
  REFERANS, govdeler ana repodan birebir — madde 68; uretec betigi
  `workspace/g6c3d_gen.php` bloklari kaynaktan byte-birebir ceker). Kalip
  kanitlari: #[\Override] trait icinde calisir (PHP 8.5.11, negatif kontrol
  fatal); PHPStan trait govdesinde ana sinif protected alan/metot erisimini
  cozer (@phpstan-property GEREKMIYOR); generic trait icin sinif tarafinda
  `@use Trait<TValue>` ZORUNLU (missingType.generics). Kapilar: analyse 0 +
  flow 25/25 + phpunit 1641/159151 (SABIT) + php -l 180/180. Probe diff 51
  vaka = 0 FARK. A/B KOSULMADI (trait = derleme-zamani kopya; olculecek yeni
  kod yolu yok). SIRADAKI: G6c-3d-2 (Keying + Set + Ordering).
  **G6c-3d-2 KAPANDI (17.11.2026, `49fedb7`; trait bolunmesi IKINCI dilim —
  Keying/Set/Ordering, 34 metot, SAF TASIMA; kanit `changelog/2026-11-17.md`
  G6c-3d-2 maddesi).** Enumerable.php 2274 -> 1725 satir. newOrderedEnumerable
  KERNEL sinifta KALDI (G6c-3a K1+K2; kopya OrderingTrait'inden bilincli sapma);
  sort* = order* ALIAS'i (G3) korundu. Uretici `workspace/g6c3d2_gen.php` (d-1
  kalibi; region'a ekleme `#endregion` needle'i ile). Kapilar: analyse 0 + flow
  25/25 + phpunit 1641/159151 (SABIT) + php -l 183/183 + yetim attribute 0.
  Probe diff 51 vaka = 0 FARK. A/B KOSULMADI (derleme-zamani kopya). EOL dersi:
  edit_file araci ana dosyayi CRLF'e cevirdi → PHP betigiyle LF + region kalibi
  yeniden kuruldu (madde 87b genellemesi: arac duzenlemesi de EOL sayimi ister).
  SIRADAKI: G6c-3d-3 (Grouping + Joining + Aggregation + Quantifier + Element).
  **G6c-3d-2b KAPANDI (17.11.2026, `e2c6179`; average yapisik-satir + eksik
  #[\Override] onarimi, G6a kalintisi; bicim-only, davranis YOK).** blame
  b24f963e. Ders: envanter "YOK" iddiasini reflection getMethods ile dogrula
  (madde 85 bicim karsiligi). SIRADAKI: G6c-3d-3.

  **G6c-3d-3 KAPANDI (17.11.2026, `86dd004`; trait bolunmesi UCUNCU dilim —
  Grouping/Joining/Aggregation/Quantifier/Element, 58 metot, SAF TASIMA; kanit
  `changelog/2026-11-17.md` G6c-3d-3 maddesi).** Enumerable.php 1725 -> 865
  satir. ILK KEZ PROTECTED uyeler tasiindi (scanExtremum + 5 Entry yardimcisi;
  reflection declaring-class = Enumerable). Kernel sinifta KALDI. Iki kok neden
  duzeltildi: (1) uretec use-cikarma global-importta strrpos=false -> bozuk kisa
  ad (ArrayAccess kaosu) -> $pos===false kontrolu; (2) envanter yapisik satirda
  average'i gormedi (madde 85). Kapilar: analyse 0 + flow 25/25 + phpunit
  1641/159151 (SABIT) + php -l 188/188. Probe diff 51 vaka = 0 FARK. Bagimsiz
  global-import butunluk kontrolu (g6c3d3_importcheck v2) 12 trait OK. A/B
  KOSULMADI (derleme-zamani kopya). PLANLI BORC: bosta kalan iterator importlari
  d-4 kapanisinda temizlenecek. SIRADAKI: G6c-3d-4 (Conversion+Composition+
  Generation + kernel/terminal; kernel metotlari sinifta kalacak).

## Test gocü stratejisi (KESIN — handover kuralinin F.27 uygulaması)

  **G6c-3d-4 KAPANDI (17.11.2026, `7a1106a`; trait bolunmesi SON dilim —
  Conversion/Composition/Generation, 15 metot + unused-import temizligi, SAF
  TASIMA; kanit `changelog/2026-11-17.md` G6c-3d-4 maddesi).** Enumerable.php
  865 -> 421 satir. 15 trait dosyasi. Kernel sinifta KALDI (9 metot: wrap/
  toIterator/resolveCount/newEnumerable/newTypedEnumerable/newOrderedEnumerable/
  getIterator/__serialize/jsonSerialize). STATIK metotlar (Empty/range/repeat)
  trait icinde `new self` ile calisir (OrderedEnumerable override YOK, bilincli).
  74 bosta kalan import silindi. Toplam metot: 126 (trait) + 9 (kernel) = 135.
  Kapilar: analyse 0 + flow 25/25 + phpunit 1641/159151 (SABIT) + php -l 191/191.
  Probe diff 51 vaka = 0 FARK. A/B KOSULMADI (derleme-zamani kopya).
  TRAIT BOLUNMESI TAMAMLANDI. SIRADAKI: G6c-2 yeni yuzeyler (ESKI probe zorunlu,
  ders 69), G6c-4 F.27 KAPANIŞ.

  **G6c-2a KAPANDI (17.11.2026, `3754f72`; yeni yuzeyler ilk dilim — toHashSet +
  toLookup + empty ad normalizasyonu, DECISIONS 2.28 K1/K2/K8; kanit
  `changelog/2026-11-17.md` G6c-2a maddesi).** ESKI/after probe diff 34 vaka = 4
  FARK TAMAMI BEKLENTI, 0 BEKLENMEYEN. A/B PARITE (toHashSet vs
  toCollection(HashSet) 0.982). F.25-B kilidi yon cevirdi (silinmedi). Flow 25->27
  (ghostToHashSet + ghostToLookup; callable literal TElement cozmedi -> Closure(int):int
  kalibi). Kapilar: analyse 0 + flow 27/27 + phpunit 1666/159214 (+25 test) + php -l
  194/194. Lookup.php CRLF->LF onarildi (madde 87b). SIRADAKI: G6c-2b (uretim:
  infiniteSequence + range step + 9 aritmetik nokta), G6c-2c (akis: flatten/
  partition/when/pipe/reject), G6c-4 F.27 KAPANIŞ.

  **G6c-2b KAPANDI (17.11.2026, `e84d52c`; uretim ailesi — range step (K4) +
  infiniteSequence (K3) + RangeIterator CHAIN modeli (M2) + olu override silimi
  (O1) + count<0 throw (C1); kanit `changelog/2026-11-17.md` G6c-2b maddesi).**
  Mutable-index bug kapandi (ic ice 1x4 -> 4x4; paralel A=[100,101,103] -> tam);
  probe diff 62 vaka = 27 FARK TAMAMI BEKLENTI, 0 BEKLENMEYEN. A/B: foreach 2.9x /
  zincir 1.9x / cift tuketim 3.3x KAZANC, offsetGet 1.49x bilincli bedel (is_int
  korumasi). Kapilar: analyse 0 + flow 27/27 + phpunit 1694/159272 (+28 test) +
  php -l 195/195. BORC: RepeatIterator + KvpArrayIterator Iterator->CHAIN (ayni
  bug, ayri faz). SIRADAKI: G6c-2c (akis: flatten/partition/when/pipe/reject),
  G6c-4 F.27 KAPANIŞ.

  **G6c-2c KAPANDI (17.11.2026; akis yuzeyleri — flatten (K5) + partition (K6,
  PartitionIterator + @internal PartitionBuffer paylasilan tampon) + when/pipe/reject
  (K7, WhenIterator kopyadan tuketicisiyle geldi — madde 68 kapanisi); kanit
  `changelog/2026-11-17.md` G6c-2c maddesi).** reject yeni MOTOR DEGIL (WhereIterator
  rejectMode bayragi; perf paritesi 1.024 olculdu). PartitionIterator sozlesmesi:
  findCount yalniz tampon doluyken kesin, reversed HER ZAMAN notr null (ders 89 —
  child-baglantisi ile govde-kaynagi farkli; reversedViaClone genellenemez). Flow
  muhafizlari +5 (toplam 32); ghostFlatten dersi 90 (zincir-ici ghost sahte-yesil —
  ghost ayagi terminal callable). Kapilar: analyse 0 + flow 32/32 + phpunit
  1763/159382 (+69 test) + php -l 200/200. Baseline probe 19 vaka (10 YOK) -> after
  39 vaka, BEKLENMEYEN 0. G6c-2 KAPADI. SIRADAKI: G6c-4 F.27 KAPANIŞ.
  **G6c-4 KAPANDI + F.27 KAPANDI (18.11.2026, `6446073`; kapanış — kanıt
  `changelog/2026-11-18.md` G6c-4 maddesi + DECISIONS 2.29 F.27 KAPANIŞ NOTU).**
  (1) Saf A/B TÜM SÜITLER (OLD `0eb6640` = G1'in babası / F.27 öncesi taban, worktree
  + vendor KOPYA + dump-autoload; NEW `6446073`; suit=all iter=5; NATIVE referansları
  parite): FLOW 2,16–47,8× (chunk→count O(1) simgesel 12616×), ORDER 1,23–1,69× (B1
  kapandı), SET 1,26–1,76×. HIZ GERİLEMESİ YOK. Bilinçli bedel: ORDER peak bellek
  +10 MB/50k (usort tamponu). (2) Şemsiye testler (F.24) kapanış kilidi YEŞİL
  (Serialization 18/287 + JsonSerializable 8/104 + Reconsume 50/116); CONTRACT_TYPES
  kilidi kırılmadı. (3) Ölü kod KvpArrayIterator SİLİNDİ (üç-varyant sıfır-tüketici;
  3 bayat yorum düzeltildi; RepeatIterator CANLI — borç ayrı faz). (4) Doküman denetimi:
  "satır 632 mojibake" ELENDİ (madde 73 kendi örneği; PHP byte taraması temiz).
  F.27 hedef model yerleşti; köprü kodu SIFIR. KALAN BORÇLAR (F.27 DIŞI): RepeatIterator
  Iterator→CHAIN; F.26-F3 ReadOnly; AsyncEnumerable kararı.

**G6d BORÇ FAZI KAPANDI (18.11.2026, `c004774`; RepeatIterator Iterator→CHAIN + 4
canlı bug; kanıt `changelog/2026-11-18.md` G6d maddesi + DECISIONS 2.29 G6d KAPANIŞ
NOTU).** K1-K6 kararları RangeIterator (G6c-2b) paritesiyle: K1 offset guard
is_int+[0,count) (ESKI `<=0 || >count` üç yönden bozuktu), K2 count<0 ctor throw
(C1), K3 CHAIN (durum alanı silindi, taze generator, findCount(): int — mutable-index
kardes bug'u yapısal kapandı), K4 reversedCopy offsetGet'e delege ETMEZ (BUG 1:
repeat()->reverse() ESKI'de anında throw), K5 final, K6 AsEnumerableInterface
eklenmedi (kanıtsız yüzey yasak). Probe diff 28 vaka = 10 FARK TAMAMI BEKLENTİ
(BUG etiketli beyaz liste), 0 BEKLENMEYEN (ders 91). A/B hedefli: foreach 1,73× /
toArray 2,73× / where→count 2,29× KAZANC; offsetGet 1,35× bilinçli bedel. Kapılar:
analyse 0 + flow 32/32 + phpunit 1790/159435 (+27 test). F.27 BORÇ DEFTERİ KAPANDI;
kalan: F.26-F3 ReadOnly; AsyncEnumerable kapsam kararı; yayın hazırlığı.




- ESKI'deki 1297 test / 158 392 assertion **davranis kilittir**; hicbiri
  "yeni motorda boyle calisiyor" diye SİLINMEZ.
- Sozlesme yon degistirdiyse (parent parametresi, Entry ailesi, `*OrDefault`
  kurali, KeyConflict) kilit **tersine cevrilir veya yeni sozlesmeye gore
  yeniden yazilir** ve pozitif kontrol sarttir (testin gercekten yeni davranisi
  yakaladigi ayri bir assertion ile kanitlanir).
- Sozlesme semsiye testleri (`tests/Collections/` — SerializationContractTest,
  JsonSerializableContractTest, CollectionContractSupport) G6 sonunda yeniden
  kosulur; CONTRACT_TYPES keisif kilidi kirilmaz.
- Her alt faz sonunda ZORUNLU iki dogrulama (handover kurali): (1) src'de tum
  .php icin `php -l` (bozuk 0), (2) test SAYISI onceki turla karsilastirilir —
  duserse bir test dosyasi parse edilemiyordur (PHPUnit sessiz atlar).
- Döngude `expectException` YOK; koleksiyon karsilastirmasi
  `assertSame($a->toArray(), $b->toArray())`; JSON bayraklari sabit.

## Duzeltilecek borclar (benchmark'tan, goc icine gomuldu)

- **B1 — orderByDesc yavas yolu — KAPANDI (G3, `b25cca9`):** Kok TimSort'un
  azalan karsilastirmadaki gerilemesi (mikro-probe: 50k benzersiz anahtar
  azalan cmp 34,4 ms / artan cmp 26,1 ms; girdi ters-cevirme faydasiz 27 ms).
  Cozum: tum-katman-azalan yolunda artan cmp + tie-break DESC + ters-yield
  kimligi (tie kanitiyla; karisik katmanda kimlik gecersiz → eski yol).
  Sonuc: orderByDesc 160-175 → 130 ms (orderBy paritesi); cok-tie 243 → 138.
- **B2 — toDictionary cift sorgu:** YENI 21,1 ms vs ESKI 13,1 ms. Sebep
  gorunur: her ogede `tryAddKeyValue` + `KeyConflict` dallanmasi; cakisma
  olmadiginda bile "dene, olmazsa politikaya sor" deseti cift hash sorgusu
  uretiyor. Cozum yeri REVIZE (kullanici karari 13.11): kalip G5a (Lookup hash
  kurulumu), duzeltme + kanit G6 (toDictionary terminal gocu).
- **B3 — order bellek — KAPANDI (G3, `b25cca9`):** Ayri surec probe: kopya
  pair-buffer 16-22 MB; dort tampon modeli olculdu (pair 20 / SoA 14 / saf
  SPL 10 / hibrit 12 MB) — kazanan HIBRIT (entry* SplFixedArray + layerKeys
  native; sicak dongu native okur). Motor tepe ESKI 10 → 12 MB (kopyanin
  16-22'sinden iyi; +2 MB hiz kazancinin bedeli). Kalici ders: sabit
  boyutlu tamponlarda SplFixedArray once secenek (native array bucket
  yuku + 2x kapasite politikasi kaybettiriyor).
- **B4 — takeLast seekable kisa yolu — KAPANDI (G2a, `66046e1`):** G2a A/B'sinde

  ham dizide takeLast(1000) 0,85 -> 6,17 ms gerileme olculdu; sebep ESKI

  motorun Countable+Seekable child'de seek(total-n) hizli yolunun YENI

  ring-buffer modelinde kaybolmasiydi. Cozum: seek hizli yolu geri eklendi

  (0,80 ms, ESKI parite); zincir kaynaklarinda YENI ustun kaldi (where->takeLast

  14,75 -> 9,71 ms). Kalici kural: motor yeniden yazilirken ESKI'nin TIP

  TANILI (Countable/Seekable/ReversedCopy) hizli yollari sayim/reversed

  kisayollari kadar borcludur; A/B senaryosu olmadan silinmez.
## Kapsam disi (ayri karar/faz)

- **AsyncEnumerable ailesi** (~40 sinif, AsyncIterators/): goc KAPSAMI DISI.
  F.27 kapandiktan sonra ayri fazda degerlendirilir (v0.x'te async ihtiyaci
  gercek mi — 2.20/2.24/2.26 "kanitsiz yuzey tasınmaz" emsal zinciri burada da
  gecerli; sifir tuketici ise kopyadan ALINMAZ).
- **F.26-F3 ReadOnly karar belgesi:** F.27 sirasinda ARAYUZ akiyor; ReadOnly
  degerlendirmesi motor stabilize olduktan sonra daha saglikli. F.26 AÇIK
  kaliyor, F3 F.27 sonrasina birakti (kullanici onayi bekliyor — asagida).
- **Koleksiyon tipleri (ArrayList/Dictionary/...):** motor degisikligi
  `asEnumerable()`/`Enumerable::wrap` arayuzunden sizerse G1'de tespit edilir;
  tip dosyalarinda toplu degisiklik F.27 kapsami degil.

## DECISIONS.md — 2.28 + 2.29 YAZILDI (12.11.2026)

Madde 2.28 `DECISIONS.md` icine eklendi (2.27 ile 3. bolum arasi; yedek
`DECISIONS.md.bak-2026-11-12-f27`): "Enumerable motoru gocu (Deneme kopyasi)
+ sozlesme: parent kalkti, Entry ailesi, KeyConflict — KESIN". Icerik: goc
karari + benchmark kanitlari + 5 sozlesme maddesi (parent 2 parametre, Entry
ailesi dizi, KeyConflict, *OrDefault yalniz bos/bulunamadi, Async kapsam disi)
+ emsal zinciri (2.21, 4.12, 2.20) + test gocu kurali.
(Not: DECISIONS.md yazma yetkisi kullanici tarafindan verildi 12.11; eski
"yalniz okunur" kisiti kaldirildi.)

Madde 2.29 `DECISIONS.md` icine eklendi (2.28 ile 3. bolum arasi; yedek
`DECISIONS.md.bak-2026-11-12-g1`): "F.27 goc stratejisi: Strangler (kopru)
modeli — KESIN (kullanici karari 12.11)". Icerik: G1 etudu bulgusu (trait
ayrilamazligi) + A/B/C secenekleri + C kararinin gerekcesi (API eksik
kalmaz, test kirilmaz, kapı yesil) + G1 sabit isleri + emsal 2.28/4.12.

## Dondurulmus dersler

(Faz kapaninca yazilir; su an bos.)
