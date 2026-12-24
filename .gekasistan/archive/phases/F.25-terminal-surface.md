# F.25 — Terminal dönüş yüzeyi (2.17 uygulaması) + sequenceEqual + SequenceHelper

Durum: KAPALI (10.11.2026, `36fa02b`). Alt fazlar: K1 `568a7f9` (27.10), 25-A
`6b0e745` (28.10), 25-B `6248d6c` (28.10), 25-C `36fa02b` (10.11). Kararlar
27.10 akşam DONMUŞTU; 25-C'de B1 kullanıcı kararıyla REVİZE edildi (aşağıda).

## Kapsam (kullanıcı kararı 26.10 sabit sıra — C maddesi; envanter 27.10)

- Envanter raporu: `C:\gekasistan\workspace\c-isi-envanter-2026-10-27.md`
  (Reflection + dosya taraması; to* dökümü, SequenceHelper tüketici analizi,
  sequenceEqual 4 çelişkisi, ctor/options zemini).
- Madde 2.17 kararı KESİN + REVİZYON 27.10 akşam (uygulama yüzeyi donduruldu,
  DECISIONS 2.17 altına işlendi; yedek `DECISIONS.md.bak-2026-10-27-f25-217`).

## DONMUŞ KARARLAR (27.10 akşam, kullanıcı — tartışma kapandı)

- Terminal üçlüsü YALNIZ EnumerableInterface'de (gövde Enumerable):
  - `toList(): ListInterface` — docblock ArrayList; anahtarlar DÜŞER,
    preserveKeys YOK (anahtar isteyen `select` ile KVP üretir; yol açık).
  - `toDictionary(...): DictionaryInterface` — docblock Dictionary; selector'lı
    mevcut imza yaşar; dönüş tipi somut Dictionary'den arayüze DARALIR.
  - `toCollection(CollectionType, ?array $options = null): CollectionInterface`
    — conditional return ile somut tip.
- `toArrayList`/`toHashSet` KALKAR (arayüz + gövde). CollectionType 10 tipin
  TAMAMI (ArrayList + Dictionary dahil). Gerekçe: ArrayList/Dictionary birinci
  sınıf (.NET List<T>/Dictionary<K,V> analojisi); toList/toDictionary ek
  kolaylık, toCollection alternatifsiz değil.
- `toGroupedArray`/`toGroupedDictionary` kapsam DIŞI — gruplama üreticisi;
  olduğu gibi kalır, toCollection'a taşınmaz.
- Somut yüzey: `LinkedList::toArrayList` SİLİNİR (madde 1.4 altına not);
  `DictionaryInterface::toList()` (KVP, F.21 kriter 8) KALIR.
- options: `comparer` → Sorted*, `equalityComparer` → hash tipleri; capacity
  GİRMEZ (madde 2.26); bilinmeyen/ait-olmayan anahtar → InvalidArgumentException.

## Alt fazlar

- **K1 — capacity kaldırma: KAPANDI (27.10.2026, `568a7f9`).**
- **25-A — CollectionType enum + toCollection + options fail-fast + README
  tip × opsiyon tablosu: KAPANDI (28.10.2026, `6b0e745`).** Yalnız ekleme
  uygulandı (mevcut yüzey durur); conditional return level 6'da doğrulandı
  (FlowProbes +3 muhafız; negatif kontrol: arayüz+gövde birlikte sabit tipe
  sabitlenince muhafız kırmızıya düşüyor). toDictionary arayüz daraltması
  (DictionaryInterface) bu commit'e alındı (kullanıcı kararı — 25-A/25-B
  ayrımında 25-A; tek commit'te terminal üçlüsü final şeklinde doğdu).
  Enum konumu: src/ kökü (10 tip de orada; ayrı Enums/ katmanı reddedildi).
  acceptsComparer/acceptsEqualityComparer matrisin tek kaynağı.
- **25-B — kaldırma/taşıma: KAPANDI (28.10.2026, `6248d6c`).**
  toArrayList/toHashSet (Enumerable arayüz+gövde) + LinkedList::toArrayList
  silinmesi + test göçleri (LinkedListTest→testDirectConversionParity,
  EnumerableAdvancedTest→testToList, EnumerableComparerTest→toCollection
  equalityComparer, Regression/EnumerableRegressionTest 4 hash terminali
  testi, DictionaryTest ad, FlowProbes/TypeFlowProbe) + README conversion
  bölümü + 1.4 kanıt göçü (`new ArrayList($ll)` parite kilidi) + yüzey
  kilidi (testRemovedTerminalSurfaceLocks).
- **25-C — sequenceEqual: KAPANDI (10.11.2026, `36fa02b`).**
  - **B1 REVİZE (kullanıcı kararı 10.11 — envanterin "KALDIRILSIN" önerisi
    KABUL EDİLMEDİ):** anahtar ayağı kalkmadı, OPSİYONEL oldu. Gerekçe:
    PHP'de sözlük dışında da anahtarlı diziler karşılaştırılmak istenebilir.
    Final imza `sequenceEqual(iterable $second, ?EqualityComparerInterface
    $equalityComparer = null, bool $compareKeys = false): bool`. Varsayılan
    `false` = LINQ değer semantigi; `true` = pozisyon bazında anahtar da
    ölçüde (LINQ'dan bilinçli genişleme — madde 1.8 `remove` emsali).
  - **A kararı (anahtar ölçüsü):** değerlerle AYNI `$equalityComparer`
    (null → default). Value'nin (k,v) iki ayaklı kalıbıyla hizalı; ikinci bir
    ölçü politikası (`===`) reddedildi — kullanıcı özel comparer verdiğinde
    "değerler benim ölçümle, anahtarlar dil ölçüsüyle" ayrışması sürprizdi.
  - **callable reddedildi:** öneriye giren `EqualityComparerInterface|callable`
    madde 2.11 ihlali (eşitlik iki ayaklıdır, callable hash taşımaz);
    Stack::contains emsaliyle `?EqualityComparerInterface`.
  - **B2 — SequenceHelper devri (İKİ KATMAN):** `sequenceEqual` →
    `sameSequence` (politika kapısı: EC çözümü + değer [+ anahtar] + sayım
    fabrikaları) → `walk` (ham motor; ValueEqualityComparer'ın kapısız yolu).
    Ölü `sameSequence` gerçek tüketicisini kazandı. Sayım kısayolu `walk`'a
    iki opsiyonel `?\Closure $countA/$countB` olarak indi: motor
    sayılabilirlik kavramını BİLMEZ, fabrikaları çağıran taraf devreder; biri
    null ise kısayol sessizce devre dışı kalır ve sonuç yine doğru.
  - **B3:** sequenceEqual EnumerableInterface'de kaldı. **C1:** SequenceHelper
    `@internal` kaldı.
  - M6 kimlik kısa yolu (`_factory ===` closure kimliği) korundu.
  - Testler +10: pozitif/negatif anahtar çifti, A kararı ci-ölçü, değer
    uyuşmazlığı, sayım kısayolu tüketim bastırma (Countable + throw
    IteratorAggregate), yüzey kilidi (arayüz+somut 3 parametre, callable-YOK),
    sameSequence anahtar ayağı, walk kısayol (bastırma/eşit/taraf-null).
  - README: operatör tablosu `sequenceEqual(?eq, ?compareKeys)` + compareKeys
    paragraf notu.

## K1 karar kaydı (madde 2.26)

Kanıt zinciri: capacity iki ctor'da da yalnız negatiflik doğrulaması; hiçbir
alana saklanmıyor ("bilgi amaçlı" docblock); tek tüketici 8 iterator'daki
`capacity: count()` çağrısı no-op. Bucket devri temizliğinin (F.11 kapasite
kavramı, F.20 FAL/OSS, 2.20 ensureCapacity) yarım kalan son parçası.
Kararlar: ctor'lardan kalkar; 4a REVİZE; options'a girmez; test göçleri yön
değişikliği kuralıyla (tersine kilit + pozitif kontrol + TypeError);
pozisyonel çağrılar (x,0,cmp)/(x,null,cmp) → (x,cmp); yan kapanan: IAORE/IAE
istisna tutarsızlığı.

## Kapı kanıtları (alt faz bazında)

- K1: analyse 0 + flow 22/22 + phpunit 1242 test / 158 267 assertion.
  Reflection imza kilidi: HashSet `[collection, comparer]`,
  Dictionary `[enumerable, comparer]` (testCapacityParameterRemoved +
  testSurfaceLocks).
- 25-A: analyse 0 + flow 25/25 + 1284 test / 158 353 assertion.
- 25-B: analyse 0 + flow 25/25 + 1285 test / 158 360 assertion.
- 25-C: analyse 0 + flow 25/25 (dönüş `bool`, yalnız parametre eklendi — yeni
  ghost gerekmedi) + 1295 test / 158 382 assertion.

## Dondurulmuş dersler (bu fazdan)

- DECISIONS anchor: KAPI satırları `]` ile kapanabilir + dar boşluk varyansı →
  kısa benzersiz alt-dize + strpos; regex anchor güvenilmez (3 varyant boş döndü).
- Atomik transform: FAZ 1 bellekte doğrula + planla, FAZ 2 toplu yaz
  (dry-run → --apply; kısmi uygulama imkânsız).
- ASCII probe U+2014 (uzun tire) dahil tüm >127 baytları yakalar — commit
  gövdesi de tam ASCII.
- flow-check etiket benzersizliği (KALICI): yeni ghost etiketi mevcut hiçbir
  etiketin alt-dizesi OLMAMALI (array_unique + strpos sahte-yeşil üretir);
  ghost çağrı metod adı etiketle aynı olmalı (`$c->ghostX()`).
- Negatif kontrol kalıbı (KALICI): conditional return muhafızını doğrulamak
  için arayüz + gövde BİRLİKTE sabit tipe sabitlenip flow-check KOŞTURULMALI;
  yalnız arayüzü kırmak yetmez (PHPStan gövde tipini kullanır, yeşil kalır).
- Heredoc kapanışı trailing newline yer: imza satırına eklenen heredoc
  bloğunun sonuna `\n` kontrolü (blank line yanmasın).
- Flow muhafızı TEMIZ ayağı hedef tipe ÖZGÜ metot olmalı (KALICI, 25-B):
  `foreach ($c as $v) { $v->ghost(); }` kalıbı sahte-yeşil üretir — daralma
  somut tipten `CollectionInterface<T>`'e düşse bile ghost hata üretmeye
  devam eder. Doğru kalıp: tipe özgü metot TEMIZ çağrı (`$l->addFirst(9)`)
  + ghost; daralma düşünce metot tanrısız kalır ve 2. yön assert kırılır.
- **"X'i devret" kararı bağlanacak KAPIYI belirlemez (KALICI, 25-C):** faz
  dosyasındaki GEREKÇE cümlesi ("ölü sameSequence gerçek tüketici kazanır")
  hedefi tayin eder. İlk denemede sequenceEqual doğrudan `walk`'a bağlandı →
  probe sameSequence'in src'de hâlâ ölü olduğunu gösterdi (madde 52
  "kullanıcı setini tara" kalıbının uygulama-öncesi varyasyonu). Uygulama,
  gerekçe cümlesiyle çelişki denetiminden geçmeden bitmiş sayılmaz.
- **Motor sayım kavramını bilmemeli (KALICI, 25-C):** sayım kısayolu
  `walk`'a `?\Closure $countA/$countB` fabrikaları olarak verildi; sayılabilirlik
  çözümleme (Enumerable `_countFn` / `is_countable`) çağrı tarafında kaldı.
  Motor `Countable`/`tryGetNonEnumeratedCount` tanısa, motor kardeşlerinin
  (Value dalı) sayım politikasına da sahip olurdu — tek geçiş sözleşmesi
  zedelenirdi.
- **Anonim EC testte 5 metot taşır:** `EqualityComparerInterface` aynı zamanda
  `__invoke` + `EquatableInterface` (equals/getHashCode) bildirir; test
  fixture'ı bunları da uygulamalı (EnumerableComparerTest'in ci EC'si emsal).
- **edit_file CRLF tuzağı (25-B tekrarı):** w/lf dosyalarda edit_file CRLF
  yazar; `git ls-files --eol` + EOL düzeltme betiği (`$wasCrlf` kalıbının
  araç tarafı karşılığı).

## Kapanış notu

Faz, 2.17'nin terminal yüzeyini ve sequenceEqual'ın 4 çelişkisinden B1/B2'yi
kapatır (envanter §3: ÇELİŞKİ 1 anahtar ayağı → compareKeys ile opsiyonel;
ÇELİŞKİ 2 count kısayolu → walk'a devir; ÇELİŞKİ 3 SequenceHelper kullanımı →
kapı-kapı mimari; ÇELİŞKİ 4 semantik → Value modeli ayrı, sequenceEqual akış
eşitliği). setEquals küme eşitliğinin evi olarak dokunulmadı.
