# F.21 — Koleksiyon denetimi (tip tip inceleme)

Durum: KAPALI (26.10.2026, `fe28bc1`) — F.21 tip sirasi 10/10 tamamlandi
(ArrayList, LinkedList, Dictionary, HashSet, OrderedSet, OrderedDictionary,
SortedSet, SortedDictionary, Stack, Queue). Borc haritasi bos; tip-disi
altyapi isleri (F.21-5 + 4.12 M6 Faz A/B) kapali, M6 Faz C son dort
musterisi (Dictionary/HashSet/ArrayList/LinkedList) E isine devir. Kalan
isler kapanis-sonrasi planda: session_handover (E -> D -> A -> B -> C -> F).

## Amaç

Kütüphanedeki 10 koleksiyon tipini **tek tek**, **sekiz sabit kriterde**
denetlemek; çıkan eksikleri tip-bazlı commit'lerle kapatmak. Amaç yeni
mimari icat etmek değil, her tipin kendi sözleşmesini ve yüzeyini
olgunlaştırmak.

## Sıra kararı — kullanıcı (22.10)

Koleksiyon denetimi **madde 2.17'nin (terminal dönüş yüzeyi) ÖNÜNE**
alındı. Gerekçe: `toCollection` / `toList` / `toDictionary` yüzeyini
tasarlarken her tipin gerçek ihtiyacı (kendi `toList`'i, options
sözleşmesi, iterator davranışı) bilinmeli — terminal yüzeyi, tipler
olgunlaştıktan sonra doğru şekillenir. Sıra: **koleksiyonlar biter →
2.17'ye dönülür.**

## Sekiz kriter (kullanıcı listesi, 22.10 — her tipte sırayla)

1. **Genel çalışma performansı** — ekleme/çıkarma/arama/iterasyon
   profilleri; gerekirse kanal bazlı bench (F.20 dersi: yapı-bağımlı,
   kanal bazlı ölç).
2. **İç yapı sızıntısı** — iteratörün erişimi için `public` yapılmış
   üyeler/motor alanları (encapsulation ihlali). Aday: node/iterator
   çiftleri, motor dizisi, slot-key tabloları. Çözüm seçenekleri
   tipten tipe farklı: `@internal` etiket, `readonly`, ayrı internal
   iterator sınıfı, closure/generator. **Karar tartışılarak verilir**
   (madde 2.13 kalıbı: önce tartışma, sonra yüzey).
3. **Iterator yapısı ve performansı** — sınıf mı generator mı, COW
   maliyeti, snapshot semantiği (madde 4.10: mutasyon iterasyona
   yansımaz, exception YOK), ardışık iterasyon maliyeti.
4. **Koleksiyona özgü metotlar** — büyük ölçüde **.NET esinli** (ör.
   kapasite/trim, kopyalama, bulk ekleme/çıkarma, tip-özel sorgular).
   Yüzey ekleme kararı madde 2.13'e tabi: tip-özel sorgu arayüze GİRMEZ.
   **23.10 REVİZYONU (madde 2.20):** ArrayList özelinde .NET yüzey
   doğrultusunda genişletme KARARI verildi — "Enumerable'da var"
   gerekçesiyle ret YOK; koleksiyon üzerinden doğrudan kullanım meşru.
   Diğer tiplerde de aynı ilke izlenecek (tip sırasıyla).
5. **`toArray()` performansı ve iyileştirmeleri** — COW mu kopya mı,
   gereksiz dönüşüm var mı; madde 4.2 üçüncü kural (toArray = foreach
   sırası) ve 4.11 (sözlük = `[$k,$v]` pair listesi) İHLAL EDİLEMEZ.
6. **`serialize` doğruluğu** — madde 3.2 (her sınıfa `__serialize` /
   `__unserialize`), 3.4 (hash'ler serileştirilmez, deserialize'da
   üretilir), 3.6 (format versiyon etiketi), 3.8 (`allowed_classes`
   filtresi), 3.9 (comparer serileştirme kuralı).
7. **`JsonSerializable`** — madde 3.3 (koleksiyonlar serileştirilebilir,
   Enumerable serileştirilemez); sözlükte JSON şekli 4.11 pair semasıyla
   uyumlu olmalı. DECISIONS madde 9.8 "Dictionary JSON semantiği" açık
   maddesi burada kapanır.
8. **`toList()` eksiği** — gerekli olan tiplere eklenir; KVP sözleşmesi
   4.11'e tabi (sözlükte `toList()` KVP çıkışı meşru).

## Tip sırası (öneri — her oturumda kullanıcıya sorulur, değiştirilebilir)

1. `ArrayList` — **KAPANDI 23.10** (5 commit: F.21-1..1e; DECISIONS 2.20/2.21/2.22)
2. `LinkedList` — **KAPANDI 24.10** (`1506e69` F.21-2; DECISIONS 4.10 rev + 4.12 + 7.1)
3. `Dictionary` — **KAPANDI 24.10** (`e05eea8` F.21-3; DECISIONS 2.23 + madde 9.8 kapanışı)
4. `HashSet` — **KAPANDI 24.10** (`c0eb345` F.21-4; DECISIONS 2.24)
5. `OrderedSet` — **KAPANDI 25.10** (`15ed1a8` F.21-6a + `ecdb76b` F.21-6b; yeni DECISIONS maddesi YOK — mevcut 2.12/3.x/4.10/4.12 uygulaması)
6. `OrderedDictionary` — **KAPANDI 25.10** (`c139f8c` F.21-7a + `93888c9` F.21-7b; yeni DECISIONS maddesi YOK — mevcut 2.12/3.x/4.10/4.12 uygulaması; emsal: İKİ-TABLO COW nüansı)
7. `SortedSet` — **KAPANDI 26.10** (`eab191d` F.21-8a + `486e13a` F.21-8b; DECISIONS 2.4 UYGULANDI — ilk uygulayıcı; emsal: Comparer serileştirilebilirliği)
8. `SortedDictionary` — **KAPANDI 26.10** (`a2eb8a5` F.21-9a + `f6d0566` F.21-9b; DECISIONS 2.4 İKİNCİ UYGULAYICI; yeni madde YOK — mevcut 2.12/3.x/4.10/4.12 uygulaması; emsaller: iki-tablo COW + addRange sort-once merge + atomisite)
9. `Stack` — **KAPANDI 26.10** (`4f7e5ba` F.21-10a + `e361dd5` F.21-10b; yeni DECISIONS maddesi YOK — mevcut 3.x/4.10/4.12 uygulaması + 2.10 doğrulaması; emsaller: canlı-okuma COW tamiri, addRange spread tuzağı, remove YON kuralı D4-b)
10. `Queue` — **KAPANDI 26.10** (`08ae666` F.21-11a + `fe28bc1` F.21-11b; yeni DECISIONS maddesi YOK — mevcut 3.x/4.10/4.12/2.11 uygulaması + madde 38 REVIZYONU (GUIDELINES'a append); emsaller: payload'dan iç-temsil silme (head+ölü slot), try* ailesi, canlı-okuma COW tamiri). **F.21 TIP SIRASI 10/10 TAMAMLANDI.**

Gerekçe: native-array motoru → node motoru → hash motoru → slot-key
motoru → comparer motoru → erişim-sırası tipleri. Aynı motoru paylaşan
tipler komşu gidince bulgular tekrarlanmaz.

## İş akışı (tip başına)

1. **Keşif:** tipin src dosyası + iterator'ı + testleri okunur; sekiz
   kriterde bulgu listesi çıkarılır (önce KOD DEĞİŞTİRMEZ).
2. **Tartışma + karar:** kullanıcı ile bulgu bazlı karar (özellikle
   kriter 2 ve 4 — yüzey kararları).
3. **Uygulama:** tip başına tek commit (gerekirse ikiye bölünür); yeşil
   kapı şart.
4. **Kayıt:** bulgular + kararlar bu dosyaya işlenir (faz AÇIK olduğu
   sürece); commit'ler changelog'a.

## Kapı

Her commit öncesi üçlü kapı: `composer analyse` + `flow:check` +
`phpunit` (`--working-dir` şart). Güncel referans: analyse 0 + flow
22/22 + 1132 test / 157 372 assertion (`e361dd5`).

## Tip-dışı altyapı işleri (F.21 tip akışının DIŞINDA — sırayı bölmez)

- **F.21-5 — Enumerable STATELESS (madde 2.3) — KAPANDI 24.10**
  (`d5c2fdd`; DECISIONS 2.3 UYGULANDI + 2.25 kapanışı). Tip denetimi
  değil, altyapı işi: 4.12 M6 fabrika modelinin ön koşulu olarak
  bilerek tip sırası 5/10 öncesine alındı. Kapanış kararları
  (max/min ctor devri YOK, asEnumerable mirası KALKTI) DECISIONS 2.25.

- **4.12 M6 Faz A — Enumerable fabrika modeli — KAPANDI 25.10**
  (`6a31299`; DECISIONS 4.12 UYGULAMA NOTU). `_iterable`
  sabitlemesi kalktı; `factoryOf()` + `_countFn`; 4.12 bloker
  kırıldı. **Faz B KAPANDI 25.10** (ölçüm, commit YOK — hız paritesi: en
  kötü gürültü-üstü sapma +%1,4; dispatch zincir başına doğrulandı; kanıt
  `workspace/m6_fazB_final.json`, detay changelog 25.10 madde 2). Kalan:
  Faz C (koleksiyon `getIterator()` generator havali — tip oturumlarında).

## Bu fazla birleşebilecek açık işler

- DECISIONS madde 9.12: `JsonSerializableContractTest` +
  `SerializationContractTest` (kriter 6-7 ile doğal birleşme — tüm
  koleksiyonları döngüyle geçen sözleşme testi).
- DECISIONS madde 9.8: Dictionary JSON semantiği (kriter 7).
- ~~DECISIONS madde 2.4~~ — KAPANDI 26.10: SortedSet ayağı (`eab191d`,
  ilk uygulayıcı) + SortedDictionary ayağı (`a2eb8a5`, ikinci
  uygulayıcı). Her iki tip de `getEqualityComparer()` taşıyor.
- ~~DECISIONS madde 7.1~~ — KAPANDI 24.10 (`1506e69`). Kalan borç: Grouping.php'deki
  aynı debug_backtrace anti-pattern'i AYRI İŞ (kullanıcı kararı 24.10: F.21
  tip-odaklı akışı bozulmasın).
- SequenceHelper public yüzeyi + `Enumerable::sequenceEqual` ayrımı
  (ayrı tartışma; koleksiyon denetimi bittiğinde 2.17 ile birlikte).
- **ReadOnly koleksiyonlar** (AsReadOnly benzeri salt-okunur sarmalayıcı
  tipler) — F.21 yeni tip yasağı dışında, ayrı değerlendirme (kullanıcı
  notu 23.10).

## Bu fazda YAPILMAYACAKLAR

- 2.17 terminal yüzeyine dokunmak (to* metotlarının akıbeti 2.17'nin işi;
  burada yalnızca **eksik `toList`** eklenir).
- Yeni tip eklemek (Heap/PriorityQueue v1.1 adayı, madde 1.9).
- SPL'ye geri dönmek (madde 1.6 + 2.19).
- KAPALI faz dosyalarını düzenlemek.

---

# TİP KAYITLARI

## 1) ArrayList — KAPANDI 23.10 (`e244c86` F.21-1 + `82b32a7` F.21-1c + `8cbd669` F.21-1d + `f648d54` F.21-1e)

### Uygulanan bulgular (kullanıcı onayı 23.10, commit `e244c86`)

- **B-11/12/13 — serileştirme sözleşmesi (kriter 6).** Üç DECISIONS
  ihlali kapandı:
  - Madde 3.1: `implements Serializable` + `serialize()`/`unserialize()`
    metotları SİLİNDİ (deprecated + filtresiz unserialize taşıyıcılığı).
  - Madde 3.6: `__serialize` artık `['v' => 1, 'd' => ...]` yazıyor
    (`SERIALIZATION_VERSION` sabiti). **BİLİNÇLİ KIRILMA:** `v` etiketi
    olmayan eski payload'lar okunmaz — sessiz bozuk okuma yerine
    `InvalidArgumentException`.
  - Madde 3.8: `__unserialize` payload doğrulaması (eksik `v`/`d`,
    `d` array değil, tanınmayan sürüm → `InvalidArgumentException`).
    Önceki hal: ham `Undefined array key` uyarısı + sarmalanmamış
    `TypeError` sızıntısı (probe ile kanıtlanmıştı).
  - Yüklenende `array_values` — dış payload list invariant'ını bozamaz.
- **B-1 — `addRange` (kriter 1).** `array_splice` → doğrudan kuyruk
  eklemesi. Bench 200×1000: 90 ms → 5,3 ms. Traversable girdide snapshot
  KORUNDU (`addRange($list)` sonsuz döngü değil, kopya ekler — test
  kilidi). Dizi girdisindeki ara `array_values` kaldı (`[] =` aynı
  sonucu üretir — test kilidi).
- **B-3 — `removeAll` (kriter 1).** İki aşamalı tarama: eşleşme yokken
  iç diziye dokunulmaz, tam kopya üretilmez. `$fn` çağrı sırası/sayısı
  birebir aynı (yan-etki kilidi: `testRemoveAllQueriesEachIndexExactlyOnce`).
- **B-9 — `removeRange` (kriter 4).** .NET `List<T>.RemoveRange` uyumu
  (kullanıcı kararı 23.10): `count=0` geçerli no-op; `index == size`
  (`count=0` ile) sınır içinde. Sıralama: `count<0` → index aralığı
  `[0,size]` → taşıma. İstisna türleri/mesajları/argumentName'leri
  (`index`/`count`) eski hâliyle korundu.

### B-7 — .NET List<T> yüzey seti (kriter 4, commit `82b32a7`, DECISIONS 2.20)

.NET kaynağı (`C:\works\dotnet` — `List.cs` 1252 satır + iç `Enumerator`)
satır satır okunup yüzey değerlendirildi. Kullanıcı ilkesi (23.10):
"ArrayList bu kütüphanenin en önemli sınıfı; işleri kolaylaştıracak her
şey uygulanacak — Enumerable'a geçmeden de yapılabilmeli."

- EKLENDİ (12): `findIndex` / `findLastIndex` / `lastIndexOf` / `exists` /
  `trueForAll` / `findAll` / `forEach` / `convertAll` (`@template TNew`) /
  `getRange` / `reverse` / `sort` / `binarySearch`. Overload'lar opsiyonel
  parametreyle tek imzada.
- `sort` varsayılanı `Comparer::ordinal()` (kullanıcı kararı); callable
  serbest (2.11); `usort` stabil (test kilitli). `binarySearch` motoru
  `CollectionHelper::binarySearch`, varsayılan ordinal (sort ile tutarlı),
  miss → `~insertIndex`. `getRange` sınır sözleşmesi `removeRange` ile
  birebir. `lastIndexOf` eşitlik ölçüsü `indexOf` ile aynı kaynak.
- `forEach` BİLİNÇLİ .NET sapması: `_version` fail-fast YOK (4.10).
  Probe: PHP foreach by-value (COW) — eylemin eklediği öğe bu iterasyona
  YANSIMAZ, canlı listede durur (docblock + iki iddialı test kilidi).
- RENAME: `firstOrNull` → `find`, `lastOrNull` → `findLast` (yalnız
  ArrayList; Enumerable zinciri ve LinkedList DOKUNULMADI; alias
  EKLENMEDİ — yayın öncesi tek doğru ad).
- RED (kullanıcı onaylı): Capacity / EnsureCapacity / TrimExcess /
  `List(capacity)` (PHP dizi motoru kapasiteyi saklar — dışa beyan
  anlamsız), `CopyTo` (değer-semantik dizi), `Slice` (getRange alias),
  `AsReadOnly` (yeni tip yasak; ReadOnly koleksiyonlar ayrı konu).
- ALINMAYAN overload'lar: `Reverse(index,count)`, `Sort(index,count,cmp)`,
  `FindIndex(int,...)` aralıkları — `getRange` + tam metot deseni yeter.

### Iterator değerlendirmesi (.NET `Enumerator` — AYRI TUR KARARI 23.10)

.NET `Enumerator` struct + `_version` fail-fast taşır. Fail-fast modeli
4.10 ile bilinçli reddedilmişti — TAKLİT EDİLMEYECEK. Yüzey zenginliği
(Countable/ArrayAccess/Seekable/OuterIterator) bizde fazla ve doğru.
B-4 (`getList()`) / B-5 (`getInnerIterator()` kendi tipi) kararları
**model kıyaslama testleriyle** verilecek (kullanıcı: "PHP'de `internal`
yok, nested sınıf yok — birkaç model üzerinden ölçerek karar vereceğiz").
Bu turda iterator kodu DEĞİŞMEDİ.
(AYRI TUR KAPANDI → aşağıdaki B-15, `8cbd669`.)

### B-15 — Iterator model kıyaslama turu + yüzey daraltması (kriter 2/3, commit `8cbd669`, F.21-1d)

Kullanıcı kararı (23.10): "PHP'de `internal` yok, nested sınıf yok — birkaç
model üzerinden ölçerek karar vereceğiz." Modeller workspace'te kuruldu
(`f21it_models.php` + `f21it_behavior.php` + `f21it_bench.php`; src'ye
dokunulmadan), src'den bağımsız kıyaslandı:

- **Adaylar:** M1 mevcut sınıf-tabanlı snapshot | M2 govde-ici generator (+
  `yield from`) | M3 koleksiyon-referanssız veri-alan iterator (ctor dizi
  alır) | M4 ctor-snapshot (rewind tazeleme yok).
- **Davranış matrisi (hepsi PASS):** 4.10 snapshot TÜM modellerde doğru —
  govde-ici generator ve `yield from` da COW snapshot üretir (foreach
  sırasında `add()` görülmüyor). KRİTİK ayrışmalar: (a) M4'ün rewind
  tazelememesi ikinci turda BAYAT veri verir → 4.10 ihlali; M1'in rewind
  tazeleme bedeli (~19 ms/200k) sözleşmenin bedelidir, kaldırılamaz.
  (b) M3'te `count()` DONAR; `Enumerable::count()`/`tryCountCalculate`
  Countable hızlı yolunu kullandığı için mutasyon sonrası BAYAT sayı
  sızardı (sessiz yanlışlık).
- **Bench (200k, en iyi 3/5 tur):** P1 ilk-okuma+tur: M1 28,1 | M2b yield-
  from 5,0 | M3 17,2 ms. P4 offsetGet 100k: M1 10,8 | M3 7,3. P5 seek 100k:
  M1 13,9 | M3 7,6. Bellek 100k iterator: M1 14,4 MB | M3 13,5 MB (fark
  yok). Generator 5,6x hızlı AMA `elementAt`/`elementAtOrNull` ArrayAccess
  ve `count()` O(1) hızlı yollarını ÖLDÜRÜYOR (Enumerable satır 504/544/584
  + Countable) — "en önemli sınıf" için kabul edilemez.
- **KARAR: mevcut model + mikro optimizasyon.** Generator/veri-alan
  geçişi REDDEDİLDİ. Uygulananlar:
  - **B-4 KAPANDI:** `getList()` silindi. Kanıt: src+tests taraması SIFIR
    tüketici; çağıran koleksiyonu zaten elinde tutar. `$list` alanı canlı
    `count()` + rewind tazeleme için protected kalır.
  - **B-5 KAPANDI:** `OuterIterator` + `getInnerIterator()` silindi. Kanıt:
    sıfır tüketici (`tryCountCalculate` zinciri ListIterator'da Countable
    hızlı yolunda takılır, OuterIterator dalına inmez) + anomali:
    `getInnerIterator()` "iç iterator" yerine kendi tipinden HER çağrıda
    taze nesne üretiyordu (sahte sözleşme).
  - **B-6 KAPANDI:** `snapshotLen` int alanı; tek senkron noktası
    `takeSnapshot()`. `valid()`/`seek()` adım başına `count()` hesaplamıyor.
    Sonuç (aynı kanal, sonrası): tam tur 28,1→20,9 ms; seek 100k 13,9→9,2;
    offsetGet 100k 10,8→8,7.
  - **B-10 KAPANDI:** `toArray()` `array_values` bıraktı — `innerArray`
    list invariant'ı (0..n-1 deliksiz) tüm mutasyon yollarınca garanti
    edilir; doğrudan dönüş COW ile O(1). `preserveKeys` LSP uyumu için
    parametrede kalır (iki dal aynı çıktı — test kilidi). Kazanç ihmal
    edilebilir (~%0,6) ama invariant beyanı B-2 için zemin.
- **KORUNANLAR (kanıtlı tüketici):** Countable (Enumerable::count +
  tryCountCalculate), ArrayAccess (elementAt/elementAtOrNull hızlı yol),
  SeekableIterator (TakeLastIterator satır 83), ReversedCopyInterface
  (ReverseIterator satır 42, TakeLastIterator satır 91). Rewind tazeleme
  semantiği AYNEN (4.10: her yeni iterasyon taze görüntü).
- **EMSAL:** `LinkedListIterator` aynı sahte-OuterIterator kalıbını taşıyor
  (`getInnerIterator()` → `$linkedList->getIterator()`); kararı kendi tip
  oturumunda (LinkedList) emsal olarak uygulanacak. Diğer iterator'larda
  OuterIterator KULLANIMI MEŞRU (CachedIterator vb. gerçekten iç iterator
  sarar; tryCountCalculate zinciri bunlar için var).
- Testler: +5 (yüzey kilitleri `method_exists`/`is_subclass_of`, seek-
  snapshotLen senkronu [sinir görüntüden, count CANLI], rewind tazeleme ×2
  tur, invariant + deger semantiği). Kapı: analyse 0 + flow 22/22 + **907
  test / 156 774 assertion**.

### Test durumu

ArrayListTest 32 → 50 → 74 → 79 → **83 test**. Kilitler: removeRange sınırları
(6), Serializable kalıcılığı, `v` etiketi, round-trip, 5 bozuk-payload,
fremden-anahtar yeniden indeksleme, addRange snapshot + non-list anahtar,
removeAll çağrı sırası + no-match, findIndex/findLastIndex/lastIndexOf
sınır + Equatable saygısı, forEach COW canlı-liste, sort stabilite +
ordinal + callable, binarySearch `~insertIndex` senaryoları, getRange
silik-kopya, F.21-1d yüzey kilitleri + seek-snapshotLen senkronu + rewind
tazeleme + toArray invariant/değer semantiği (5 yeni), F.21-1e `index`
kilitleri: aralık-dışı NULL + null-öğe isset tuzağı + canlı erişim +
alias-yok/Enumerable-korunur (4 yeni + testIndex).

### Kapanış bulguları (kullanıcı kararları 23.10, commit `f648d54`, DECISIONS 2.22)

- **B-2 KAPANDI — RED (O(n) kabul).** `indexOf` scalar hızlı yolu
  (`array_search(..., true)`) probe ile GÜVENSİZ: EC'nin B2 simetrik
  Equatable devrini `array_search` yapamaz — listede `equals(int)` ezen
  Equatable varken EC `indexOf(7)=1` der, hızlı yol `-1` derdi
  (`f21it_b2probe.php` Vaka 1). Alan-bayrağı çözümü `==` zehri (madde
  2.16, Vaka 2). 81x kazanç (1321→16,4 ms) güvenli değilse ALINMAZ; EC
  tek eşitlik kaynağı. O(n) KABUL (kullanıcı kararı).
- **B-8 KAPANDI — RENAME `elementAtOrNull` → `index`.** Yeni imza
  `index(int $index, bool $includeKey = false)`: parametre `int` (liste
  indisi), sınır kontrolü indis-aritmetiği (`<0 || >= count`), aralık
  dışı → NULL (*OrNull ailesi, madde 4.5). Eski ad iki yanlıştı:
  `elementAt` LINQ'de sıra temellidir (bu O(1) rastgele erişim);
  `key: mixed` + `array_key_exists` sözlük erişimi reklam ediyordu. Yeni
  ad `offsetGet`/`removeAt`/`insert` ile aynı indisi konuşur. ALIAS YOK
  (2.20 kalıbı). KAPSAM yalnız ArrayList — `Enumerable::elementAtOrNull`
  + arayüzü LINQ karşılığı, DOKUNULMADI (test kilidi). Null-öğe testi:
  sınır `isset` DEĞİL indis üstünden (null geçerli indekstedir).
- ~~B-4, B-5, B-6, B-10~~ → KAPANDI `8cbd669` (B-15 kıyas turu, yukarıda).
- **B-14 (kriter 8):** ArrayList'te `toList()` yok — 2.17 yüzey kararı,
  F.21 yasağı gereği DOKUNULMAYACAK.

### ArrayList DENETİMİ KAPANDI (23.10, 5 commit)

Sekiz kriterin yedisi işlendi (kriter 8 = 2.17 yasağı, B-14). Test:
ArrayListTest 32 → **83 test**. Kapı referansı: analyse 0 + flow 22/22 +
**911 test / 156 788 assertion** (`f648d54`). README complexity tablosuna
`index` O(1) kanalı eklendi. DECISIONS: 2.20 / 2.21 / 2.22 maddeleri bu
denetimin ürünleri.

## 2) LinkedList — KAPANDI 24.10 (`1506e69` F.21-2)

### .NET paritesi (doğrulama 23.10)

Kaynak yolu DÜZELTİLDİ: CoreLib DEĞİL — `src/runtime/src/libraries/System.Collections/src/System/Collections/Generic/LinkedList.cs`. Parite TAM: ctor(), ctor(iterable), Count→count(), First/Last→getFirst/getLast, AddAfter×2→addAfter/addAfterNode, AddBefore×2, AddFirst×2, AddLast×2, Clear, Contains→contains, Find→`find(mixed): ?node` (ad + semantik BİREBİR — ArrayList'in predicate `find`'ı ile fark dokümana, madde 10.31), FindLast→findLast, Remove(T)→remove, Remove(node)→removeNode, RemoveFirst/Last. YOK: CopyTo (2.20 RED emsali), IsReadOnly (N/A), ISerializable/IDeserializationCallback (kendi serialize'miz), Enumerator struct (PHP: iterator). Node: Value get/set→getValue/setValue (7.1'de set kararı), List/Next/Previous→getList/getNext/getPrev.

### Bulgular (sekiz kriter)

- [K1] P-1: 7.1 sıcak yolu duruyor — her mutasyon `debug_backtrace`'li magic erişim (bench altyapısı tools/benchmark.php'de hazır: build/insertHead/contains/removeHead). P-2: `clear()` O(n) BİLİNÇLİ (node `list` pointer temizliği — "already attached" kontrolü için; dokümana yazılacak).
- [K2] S-1: `__get/__set/__call` + `E_USER_ERROR` + `trace[1]['class']` kırılganlığı + `@property` reklamı (7.1 KESİN). S-2: `__call` ÖLÜ KOD (sınıfta protected metot yok). S-3: `invalidate()` public — dışarıdan çağrılırsa node çöker (veri kaybı vektörü). S-4: aynı anti-pattern `Grouping.php` 163/181/200 (whitelist Lookup/GroupedIterator) — AYRI İŞ (kullanıcı 24.10).
- [K3] I-1: sahte-OuterIterator DOĞRULANDI (`getInnerIterator()` taze kendi-tipi nesne üretiyor) — 4.12 generator geçişinde sınıf kalkınca kendiliğinden kapanır. I-2: CANLI iterasyon 4.10 ihlaliydi → 4.10 REVİZYON ile UYUMLU HALE GELDİ (kural değişti, kod değişmedi; probe R1: tur içi addLast 99 görünür). I-3: `next()` bitiş kontrolü `getFirst()/getLast()` çağrılarına bağlı — generator geçişinde başlangıç node referansıyla çözülür.
- [K4] N-1: `find`/`findLast` adları .NET-parite, KALIR. N-2: `firstOrNull`/`lastOrNull` (LINQ ailesi) — KARAR AÇIK. N-3: `reverse():Enumerable` / `sortKey` / `sortKeyDesc` / `any` / `forEach` — 2.20 öncesi devir; `reverse` ad çelişkisi (ArrayList `reverse():void` in-place); KARAR AÇIK. N-4: `toList` YOK — 2.17 yasağı (B-14 emsali), dokunulmayacak.
- [K5] T-1: `toArray()` = `iterator_to_array` O(n), doğru sıra (4.2 ✓). T-2: `useKeys` parametresi liste için her zaman 0..n-1 (anlamsız); ad tutarsızlığı (ArrayList'te `preserveKeys`) — minor.
- [K6] Z-1: `Serializable` + `serialize()/unserialize()` duruyor (3.1). Z-2: `v` etiketi yok (3.6). Z-3: `__unserialize` doğrulamasız — bozuk payload SESSİZ boş liste (3.8; ArrayList `e244c86` kalıbı: `v` + yapı doğrulama + `InvalidArgumentException`). Z-4: payload `["d"=>değerler]` 3.4 uyumlu ✓ (comparer yok — 2.10 ✓).
- [K7] J-1: `jsonSerialize` VAR, `toArray` ile aynı sıra (4.2 ✓) — borç haritası doğrulandı, eksik yok.
- [K8] L-1: 2.17 yasağı — dokunulmayacak.

### Kritik bulgu — C-1: `__clone` YOK ve clone BUGÜN BOZUK

Madde 11 KESİN ("LinkedList'e `__clone` yazılacak") uygulanmamış. PHP sığ kopyada klon AYNI node'ları paylaşır + node'ların `list` pointer'ı orijinalde kalır → klon üzerinde her mutasyon orijinalin halkasını bozar, sayaçlar şaşar. Test yok. Uygulama bu oturumun doğal parçası (onay bekliyor).

### İterasyon kararı (23.10 gece, kullanıcı onayı — KOD YOK, kayıt)

4.10 REVİZYON (DECISIONS'a işlendi): iterasyon CANLIDIR, versiyon/exception YOK, sorumluluk kullanıcıda (Seçenek 3 — SPL fiiliyatı + probe kanıtı). LinkedList iterator'ı generator'a geçecekti (madde 4.12; bench 26,8→8,1 ms) — 24.10'de ERTELENDİ: Enumerable `convertToIterator` `getIterator()` sonucunu `_iterable`'a sabitliyor, generator tek kullanımlık → `count()`+`toArray()` kalıbı kırılırdı (4.12 UYGULAMA NOTU); sınıf-iterator kaldı, 2.21 yüzey temizliği uygulandı. `invalidate()` next/prev KORUR (probe S5; sessiz kırpılma tamiri), yalnız `list`/`value` geçersiz kılınır. Self-Iterator RED (nested 36≠198 + zip çöküşü).

### Kararlar (24.10.2026, kullanıcı — hepsi uygulandı, commit `1506e69`)

1. 7.1: `value` .NET-parite public get/set; node `final`; Grouping AYRI iş.
2. Yüzey: `firstOrNull`/`lastOrNull`/`sortKey`/`sortKeyDesc` SİLİNDİ
   (kullanıcı: eski trait devri kısayolları; Enumerable'a geçiş yalnız
   `asEnumerable()`); `reverse()` → `reversed(): EnumerableInterface`
   (rename, alias yok); `find`/`findLast`/`any`/`forEach` kaldı.
3. Serialize: ArrayList kalıbı (`v` etiketi + payload doğrulama +
   `Serializable` sil — 3.1/3.6/3.8 kapandı; BİLİNÇLİ KIRILMA: `v`-siz
   eski payload okunmaz).
4. `__clone`: madde 11 uygulandı (O(n), node'lar + `list` pointer'ı;
   elemanlar referans — derin kopya yok). C-1 kanıtı: önceki sığ kopyada
   `$clone->addLast(99)` orijinalin halkasını bozuyordu.
5. Iterator: sınıf-iterator KALDI (4.12 ertelendi); sahte-OuterIterator
   silindi (2.21); `Countable` korundu (`tryCountCalculate` O(1) yolu);
   bitiş kontrolü başlangıç düğümü referansıyla (canlı iterasyon tamiri —
   tur içi `remove(current)` artık turu kırpamıyor, S5); `reversedCopy()`
   generator.

### Uygulama notları (F.21-2)

- `detach()` yalnız `list`/`value` temizler; next/prev KORUNUR (canlı
  iterasyon, S5 tamiri). `link()`/`detach()` `@internal` public.
- PHP 8.5 reflection dersi: `isPublic` asimetrik görünürlükte TRUE döner
  (probe f21ll_asym_probe) — yüzey kilidi `isPrivateSet()` ile.
- `ReverseIterator::rewind()` BUG düzeltmesi: `tempIterator->rewind()`
  eksikti; `asEnumerable()->reverse()` LinkedList'ta BOŞ dönüyordu (P1
  kanıtı). Düzeltme tüm ReversedCopy-dışı implementasyonları sarar;
  ListIterator'ın generator `reversedCopy()`'si bundan etkilenmez.
- Bench (tools/benchmark.php, n=5000, medyan 5, ESKİ→YENİ, git stash A/B):
  build addLast 12,56→2,01 ms (6,2x); addFirst 12,78→2,35 (5,4x);
  contains/find 1084→679 ms (1,6x); removeFirst 11,22→1,99 (5,6x).
  7.1'in backtrace maliyeti ölçülü doğrulandı.
- Test: LinkedListTest 33→61 (clone bağımsızlığı, canlı iterasyon +
  remove tamamlanma, bozuk-payload ×5, node yüzey kilitleri, reversed,
  reverse zinciri, çift tüketim); StressAndEdgeCaseTest getValue→value
  göçü. Kapı: analyse 0 + flow 22/22 + 931 test / 156 872 assertion.
- README: karmaşıklık tablosu LinkedList satırları (sortKey→reversed,
  clone O(n), iteration CANLIDIR) + LinkedList tasarım bölümü güncellendi.
- Probe dosyaları: workspace/f21ll_iter_probe.php (SPL + nested + bench),
  f21ll_gen_probe.php (S1-S5), f21ll_asym_probe.php, f21ll_real_probe.php,
  f21ll_pre_probe.php.

### LinkedList DENETİMİ KAPANDI (24.10, 1 commit)

Sekiz kriterin yedisi işlendi (kriter 8 = 2.17 yasağı — `toList`
eklenmedi, B-14 emsali). DECISIONS ürünleri: 4.10 REVİZYON (iterasyon
CANLIDIR), 4.12 (iterator üretimi — geçiş ertelemeli), 7.1 UYGULANDI.

## 3) Dictionary — KAPANDI 24.10 (`e05eea8` F.21-3)

### .NET paritesi (doğrulama 24.10)

Kaynak yolu: `System.Private.CoreLib/src/System/Collections/Generic/Dictionary.cs` (LinkedList'in tersine CoreLib DOĞRU — `System.Collections/src` altında YOK, probe ile doğrulandı). Parite TAM: ctor()/ctor(iterable)/ctor(comparer)→3 param, Keys/Values→getKeys/getValues, Comparer→getComparer, Count→count, this[key]→offsetGet/Set (null-on-get bilinçli PHP sapması), Add(K,V)→addKeyValue, Clear, ContainsKey, ContainsValue, TryGetValue, Remove(K)→removeByKey, Remove(K,out)→removeByKeyAndOutValue (rename), TryAdd→tryAddKeyValue, GetEnumerator→getIterator. YOK (2.20 RED emsali): Capacity/EnsureCapacity/TrimExcess (PHP dizi motoru), CopyTo, GetAlternateLookup (.NET 9 ref-struct — PHP'de karşılıksız), KeyCollection/ValueCollection sınıfları (bizde Enumerable).

### Bulgular (sekiz kriter) — probe kanıtları `workspace/f21_dict_probe*.php`

- [K1] PERFORMANS TEMİZ: offsetGet O(1), count O(1), add amortize O(1). crc32-çifti hash 200k'da 0 çakışma (P2). Değişiklik yok.
- [K2] S-1: `_data`/`_chains`/`_count` `public` (@internal) — 4.12 (generator gövdesi koleksiyonda) çözene kadar kaçınılmaz (ArrayList `$list` emsali). ERTELENDİ. S-2: `getKeys`/`getValues` ctor comparer'ını miras ALMIYOR (asEnumerable S-3 ile miras alıyor) — KARAR: miras almasın (kullanıcı 24.10; Enumerable ctor'dan kalkınca tekrar). Kilit testi yazıldı.
- [K3] I-1: `DictionaryIterator` `count()` metodu VAR ama `Countable` DEĞİL → `tryCountCalculate` O(1) yolu takılıyor; `getKeys()->count()` 200k'da 92,8 ms (O(n)). UYGULANDI: `implements Countable` → 0,01 ms. I-2: iterator `rewind`'da `array_keys($_data)` ile ELLE snapshot — 4.10 rev "elle snapshot alınmaz" der; SONUÇ native array ile birebir (tur içi ekleme görünmez, P4), mekanizma 4.12 temizlik adayı. ERTELENDİ.
- [K4] .NET parite TAM (yukarı). `removeAndOutValue` → `removeByKeyAndOutValue` RENAME (K-9, madde 2.23; alias yok; parametre `$outValues`→`$value`; OrderedDictionary/SortedDictionary paritesi + testler göçtü).
- [K5] `toArray()` O(n), zincir dalında pair dizileri COW ile yeniden kullanılıyor (100k → 26 ms). Çıkış şekli iç yapıdan farklı (pair listesi) → COW zaten mümkün değil. Değişiklik yok.
- [K6] KRİTİK — `__serialize`/`__unserialize` HİÇ YOK (madde 3.2). Varsayılan PHP serileştirme: (a) hash'leri payload'a GOMÜYOR (P15: bayat hash → containsKey false, veri duruyor ama erişim KIRIK = 3.4 ihlali); (b) `_keys`/`_values` cache'ini (Enumerable) payload'a alıyor (P18: 4,4x şişme + madde 3.3 "Enumerable serileştirilemez" çelişkisi); (c) `v` etiketi yok (3.6); (d) doğrulama yok (3.8) — P9: `_count=-1` kabul, scalar slot count>0/toArray=[] SESSİZ veri kaybı, sentinel+chainsYok count=2/toArray=[]. UYGULANDI: ArrayList/LinkedList kalıbı — payload `['v'=>1,'d'=>pair listesi]` (+ opsiyonel 'c' comparer, 3.9); hash'ler unserialize'da yeniden üretilir (3.4); cache payload'a GİRMEZ (3.3); v + yapı doğrulama + InvalidArgumentException (3.6/3.8). BİLİNÇLİ KIRILMA: v-siz eski payload okunmaz.
- [K7] KRİTİK — `jsonSerialize` YOK (madde 3.3/4.1). P19: `json_encode` iç yapıyı sızdırıyor (`{"_data":{"<hash>":["a",1]},"_chains":[],"_count":2}`). UYGULANDI: `jsonSerialize` → `toArray()` (4.11 pair seması). **MADDE 9.8 BURADA KAPANDI** (KeyValuePair dizisi DEĞİL, pair listesi).
- [K8] `toList()` ZATEN VAR (KVP listesi — 4.11'e uygun). 2.17 yasağı kapsamı dışı (mevcut). `DictionaryInterface::toList()` docblock `ListInterface<TValue>` diyordu → `ListInterface<KeyValuePair<TKey,TValue>>` düzeltildi (K-8, kod doğru doc yanlış).

### Kritik bulgular — C-1/C-2 (uygulandı)

- **C-1: `__clone` YOK → cache aliasing (P17).** `clone $d` → `_keys`/`_values` cache'i klon'a kopyalanır; içindeki Enumerable/Iterator ORİJİNAL Dictionary'yi işaret eder → `$klon->add(...)` sonrası `$klon->getKeys()` orijinali okur (klon mutasyonu görünmez). UYGULANDI: `__clone` yalnız cache'i null'lar (madde 11 REVİZYONU — derin kopya DEĞİL, tuzağı kapatma; DECISIONS 2.23). `_data`/`_chains` COW ile zaten bağımsız.
- **C-2: iterator Countable defili (I-1).** Yukarıda K3.

### Uygulama notları (F.21-3)

- `__unserialize` her pair'i `addKeyValue` ile yeniden ekler → hash'ler o anki comparer ile üretilir (3.4) + duplicate/null key payload'i doğal yoldan reddedilir (D2/D3).
- 3.9: default comparer payload'a hiç yazılmaz; özel comparer NESNE olarak gömülür (allowed_classes comparera da uygular). Closure comparer → PHP doğal "Serialization of 'Closure' is not allowed" (fail-fast, madde 3.9).
- Test fixture'ları: `F21DictFixedHashComparer` (sabit hash → ZİNCİR yolunu deterministik açar; default crc32 ile 200k'da çakışma BULUNAMADI, P2), `F21DictCaseInsensitiveComparer` (ctor mirası + 3.9 taşıma).
- Test: DictionaryTest 27 → 59 (+32: serialize sözleşmesi 15, JSON 5, clone 2, Countable 3, yüzey kilitleri 4, +mevcut rename). Kapı: analyse 0 + flow 22/22 + 963 test / 156952 assertion.
- Ertelenenler (4.12): iterator elle snapshot (I-2), `_data`/`_chains`/`_count` public (S-1).
- Komşu borç (Dictionary DIŞI, kayıt): `Enumerable` `__serialize`/`jsonSerialize` YOK — madde 3.3 "NotSupportedException atmalı" vaat ediyor, şu an serialize(Enumerable) başarılı + json_encode {} (madde 9.12 sözleşme testleriyle ayrı iş).

### Dictionary DENETİMİ KAPANDI (24.10, 1 commit)

Sekiz kriterin sekizi işlendi (kriter 8 zaten mevcuttu). DECISIONS ürünü: 2.23 + madde 9.8 kapanışı.

---

## 4) HashSet — KAPANDI 24.10 (`c0eb345` F.21-4)

### .NET paritesi (doğrulama 24.10)

Kaynak yolu: `System.Private.CoreLib/src/System/Collections/Generic/HashSet.cs` (Dictionary gibi CoreLib DOĞRU). Parite TAM: Add→add, TryGetValue→tryGetValue, UnionWith/IntersectWith/ExceptWith/SymmetricExceptWith, IsSubsetOf/IsProperSubsetOf/IsSupersetOf/IsProperSupersetOf, Overlaps, SetEquals, RemoveWhere→removeWhere, Clear, Contains, Remove, Count→count, Comparer→getComparer. SİLİNDİ: EnsureCapacity (2.20 RED: boş gövde `return $this->_count`, sıfır tüketici). capacity ctor parametresi KALIYOR (karar 4a: Dictionary paritesi, bilgi amaçlı; negatif ATIYOR — `ArgumentOutOfRangeException`, Dictionary'nin `InvalidArgumentException`'ından farklı: HashSet kalıbı korundu, parite sorunu changelog'a yazıldı). YOK (2.20 RED emsali): TrimExcess, CopyTo, GetAlternateLookup (.NET 9 ref-struct), CreateSetComparer (madde 2.16 Value koleksiyon dalı karşılıyor). `isSubsetOf` son satırındaki `unfoundCount >= 0` ölü koşulu .NET kaynağının BİREBİR kopyası (`return uniqueCount == Count && unfoundCount >= 0;`) — silinmez, parite.

### Bulgular (sekiz kriter) — probe kanıtları `workspace/f21_hs_probe*.php` + A/B `f21_hs_ab2.php`

- [K1] PERFORMANS TEMİZ: add 200k 31,8 ms; contains VAR 32,7 / YOK 28,4 ms; foreach tam tur 28,7 ms; toArray 4,0 ms; remove 100k 45,8 ms; `asEnumerable()->count()` 0,00 ms (Countable O(1) yolu hem koleksiyonda hem iterator'da). Zincir stresi (300 öğe tek kova) 1,6 ms. Değişiklik yok.
- [K2] S-1: `_data`/`_chains`/`_count` `public` (@internal) — dışarıdan `_count=999` → count():999; `_data=[]` → count():3 + toArray():[] (SESSİZ kayıp). 4.12 çözene kadar ERTELENDİ (Dictionary S-1 emsali). S-2: `createIterator()` public — tek dış tüketicisi HashSetIterator; 4.12 ile protected'a iner (4.12'ye bağlı). S-3: `ensureCapacity()` public boş gövde → SİLİNDİ (2.20 RED). S-4: capacity ctor → KALIYOR (4a).
- [K3] I-1: `HashSetIterator` sınıf-tabanlı; `Countable` VAR ve gerçek tüketicisi kanıtlı (`tryCountCalculate` ilk kapısı; count 1,7 ms vs Countable'sız 10,7 ms) → KALIYOR. I-2: 2.21 yüzeyi zaten temiz (OuterIterator/getInnerIterator YOK). I-3: 4.12 blokeri burada da canlı — `getIterator()` doğrudan generator döndürse 25,45→8,08 ms (3,1x) AMA ikinci tur "already closed generator" + Countable kaybı; `count()`+`toArray()` kalıbı sınıf-iterator sayesinde çalışıyor. HashSet, zincir motoruyla M6 kararının ikinci birinci elden müşterisi (DECISIONS 4.12 ADAY ÇÖZÜM NOTU'na işlendi).
- [K4] .NET parite TAM (yukarı).
- [K5] KRİTİK T-1 (madde 4.2 üçüncü kural ihlali): `toArray()` İKİ AYRI döngü (`_data` tekilleri, sonra `_chains` zincirleri), `createIterator()` tek iç içe döngü — zincire taşınan öğe foreach'te kendi hash konumunda, toArray'da EN SONDA. Kanıt: TwoBucket fixture, [2,4,1] → foreach [2,4,1] / eski toArray [1,2,4]; `jsonSerialize` → `toArray` delegasyonuyla ihlal JSON'a da yansıyor. Tetik: tekil+zincir karışımı (varsayılan crc32 ile pratikte çakışma yok — 200×5000 rastgele denemede ihlal 0; özel zayıf comparer ile görünür). UYGULANDI: tek iç içe döngü (elle; `iterator_to_array` 4→27 ms RED). A/B src'de gerçek gövde ile: tekil 200k 3,88→4,05 ms (~%4, ölçü farkı), karışık 5k 0,05 ms (farksız). Test: 3 sıra kilidi (karışık vaka + tam zincir + null baş).
- [K6] KRİTİK — serialize 5 ihlal: Z-1 `Serializable` + `serialize()/unserialize()` duruyor (3.1); Z-2 `v` etiketi YOK (3.6); Z-3 `__unserialize` doğrulamasız (3.8 — `d` yoksa/scalarsa ham PHP Warning + sessiz boş set); Z-4 **GÜVENLİK**: `cmp` payload'a sınıf adı STRING gömülüyor + `new $cmp()` ile inşa — `allowed_classes => false` ile bile istenmeyen sınıfın ctor'u tetiklendi (K4 kanıtı; 3.8 "string gömmek YASAK" satırının fiili ihlali); Z-5 singleton kimlik ölümü (`new ReferenceEqualityComparer()` → `===` hızlı yolu kırığı); Z-6 ctor parametreli comparer SESSİZ semantik değişimi (shift=5 → round-trip → 0); Z-7 ölü `c` (count) alanı. UYGULANDI (Dictionary `e05eea8` kalıbı): payload `['v'=>1,'d'=>eleman listesi]` (+ opsiyonel `'c'` NESNE); hash'ler unserialize'da yeniden üretilir (3.4, mevcut `addIfNotPresent` döngüsü); v + yapı doğrulama + InvalidArgumentException (3.6/3.8); default hiç yazılmaz → singleton korunur (test kilitli); Z-4/Z-5/Z-6 NESNE gömme ile kapandı. BİLİNÇLİ KIRILMA: `v`-siz eski payload okunmaz.
- [K7] `jsonSerialize` VAR → `toArray()` (liste seması doğru); tek kusur T-1'i miras alması — T-1 ile kapandı.
- [K8] `toList()` YOK — 2.17 yasağı, dokunulmadı (B-14 emsali).

### Kritik bulgular — C-1 (doğrulandı, değişiklik yok)

- **C-1: `__clone` YOK ve GEREKMİYOR** (madde 11 + 2.23 kontrolü): `_data`/`_chains` COW ile zaten bağımsız (kanıt: klon mutasyonu orijinali etkilemiyor); koleksiyon-referansı taşıyan tembel cache yok → 2.23 kuralının kapsamı dışı. Test kilidi: davranış + metodun yokluğu.

### Uygulama notları (F.21-4)

- Madde 2.12: ctor default comparer'ı SAKLAMIYOR (`null` = default tek kaynak); 5 sıcak yol okuma noktası + `equalityComparersAreEqual` null-güvenli. `testConstruct` bu yöne çevrildi.
- `ensureCapacity` silindi (2.20 RED); `capacity` ctor KALIYOR (4a) — yüzey kilidi: parametre duruyor + negatif ATIYOR.
- Karşılaştırıcı adlandırma: DECISIONS 2.12 `getEqualityComparer()` diyor, kodda altı tip de `getComparer()` (+ HashEngine + ~20 test) — kod kalsın, DECISIONS 2.12'ye düzeltme notu düşüldü (rename 6 tip + HashEngine + testleri yakar; ayrı iş).
- Kayıt (dokunulmadı): `checkUniqueAndUnfoundElements` içinde `new self()` (HashSet final değil — geç static binding; davranış doğru); `symmetricExceptWithUniqueHashSet` snapshot'ı ölü maliyet (üst metod self-alias'ı kesiyor); `isSubsetOf` ölü koşulu .NET paritesi.
- Test: HashSetTest 21 → 37 (+16) + 2 fixture (`F21HashSetFixedHashComparer`, `F21HashSetTwoBucketComparer`). İhlalin görülmesi tekil+zincir karışımı + zincir kovasının hash sırasıyla ÖNDE olmasını gerektiriyor; saf zincir/saf tekilde iki sıra çakışmıyor (M1/M3 kanıtı — 1..10 vakası tek başına ihlali YAKALAMIYOR, karışık vaka eklendi). Kapı: analyse 0 + flow 22/22 + 978 test / 157 004 assertion.
- Ertelenenler (4.12): S-1 public iç yapı, S-2 createIterator public, I-3 generator geçişi.
- Bench dersi (kayıt): TwoBucket comparer her şeyi 2 kovaya sıkıştırır → zincir taraması lineer; n=200k kurulum ~10^10 işlem (iki bench asması — sonsuz döngü değil, karışık-tablo senaryosu n=5k ile kurulur). A/B script dersi: `foreach ($this->_data as $hash => $slot)` kalıbı `createIterator`'de de var — anker `public function toArray(): array` SONRASI aranmalı; snapshot + finally + shutdown geri yükleme zorunlu.

### HashSet DENETİMİ KAPANDI (24.10, 1 commit)

Sekiz kriterin sekizi işlendi (kriter 8, 2.17 yasağı gereği dokunulmadan). DECISIONS ürünü: 2.24 + 2.12 adlandırma notu.

---

## 5) OrderedSet — KAPANDI 25.10 (`15ed1a8` F.21-6a + `ecdb76b` F.21-6b)

> Numaralandırma: iş kayıtlarda **F.21-6** (F.21-5 Enumerable STATELESS
> `d5c2fdd` tarafından kullanılmıştı). İki commit: 6a denetim borçları,
> 6b Faz C (tip sırası 5/10 → Faz C'nin İLK müşterisi).

### .NET paritesi

.NET karşılığı YOK (F.13 PORT NOTU): çıpa Java `LinkedHashSet` / Python
3.7+ dict / JS `Set`. API yüzeyi `HashSet` ile birebir (`SetInterface` tam);
TEK fark gezinti sırası = EKLEME SIRASI (sözleşme). F.13 K-7 (ek metot
YOK) YENİDEN AÇILMADI: ret gerekçesi O(n) performanstı, 2.20'nin
hedeflediği "Enumerable'da var" gerekçesi değildi (kullanıcı onayı 25.10).

### Bulgular (sekiz kriter) — probe kanıtları `workspace/f21_os_probe*.php`

- [K1] PERFORMANS TEMİZ: add/contains/remove O(1) amortize, count O(1),
  toArray `array_values` (C-tarafı). Faz C kazancı: 200k tam tur 19,96 →
  7,50 ms (2,7x). Değişiklik yok (Faz C'ye kadar).
- [K2] S-1: `_slots`/`_index`/`_chains`/`_nextSlot`/`_count` public
  (@internal) — Dictionary/HashSet S-1 emsali; Faz C üretici gövde
  koleksiyonda → ERTELENDİ (ortak borç). S-2: `_comparer` public + daima
  dolu → madde 2.12 ihlali (HashSet `c0eb345` null-temsil emsali).
  UYGULANDI: protected + null-temsil, 6 okuma noktası `?? Default()`.
- [K3] I-1: iterator `Countable` ama M6 sonrası gerçek tüketici YOK
  (`tryCountCalculate` silindi; `countFactoryOf` IteratorAggregate dalında
  koleksiyonun kendi count'unu alır). I-2: rewind'da `array_values` O(n)
  snapshot (4.10 bedeli). I-3: `asEnumerable()` = `new Enumerable(
  getIterator())` — sınıf-iteratorla çalışır, generator gövdeyle KIRILIR
  (probe A: 2. tüketim "already closed generator"); doğru desen `new
  Enumerable($this)` (probe B). I-4: sentinel tespiti `!is_object` (4 yer)
  — madde 56 kalıbı; motor yapısı gereği bugün güvenli ama `instanceof
  ChainSentinel` savunma derinliği UYGULANDI.
- [K4] .NET/Java/Python parite TAM (yukarı). K-7 kapalı kaldı.
- [K5] `toArray()` = `array_values($this->_slots)` — TEK sıra kaynağı;
  foreach = toArray = json, 4.2 üçüncü kural YAPISAL doğru (HashSet T-1
  ihlali bu motorda imkânsız). Değişiklik yok.
- [K6] KRİTİK — serialize 4 ihlal (probe kanıtlı): Z-1 `__serialize`/
  `__unserialize` HİÇ YOK (3.2) — varsayılan payload `_index`/`_chains`
  hash haritasını GÖMÜYOR (3.4); Z-2 `v` YOK (3.6); Z-3 doğrulama YOK
  (3.8): `_count=-1`→`count()=-1`, `_count=9`+3 slot→SESSİZ çelişki,
  `_slots` scalar→ham `TypeError`; Z-4 `_comparer` daima dolu → default
  `ReferenceEqualityComparer` payload'a giriyor (3.9). UYGULANDI (HashSet
  `c0eb345` kalıbı): payload `['v'=>1,'d'=>liste]` (+ opsiyonel `'c'`
  NESNE); hash'ler unserialize'da yeniden üretilir (3.4); v + yapı
  doğrulama + InvalidArgumentException (3.6/3.8); default hiç yazılmaz
  (3.9 + 2.12). BİLİNLİ KIRILMA: v-siz eski payload okunmaz.
- [K7] KRİTİK — `jsonSerialize` YOK (3.3): `json_encode` iç yapıyı
  sızdırıyor (`{"_slots":[...],"_index":{...},...}` — P-K7). UYGULANDI:
  `implements JsonSerializable` + `toArray()` delegasyonu (liste seması).
- [K8] `toList()` — 2.17 yasağı, dokunulmadı (B-14 emsali).
- Ek doğrulama (değişiklik yok): `__clone` boş + COW gerekçesi 2.23'e uygun;
  symmetricExcept dup koruması testli; `checkUniqueAndUnfoundElements`
  slotKey-benzersizliği motor avantajı doğru; null üye hash-0 güvenli.

### Uygulama notları (F.21-6a — serialize/JSON/2.12/sentinel)

- Test: OrderedSetTest 60 → 75 (+15: payload seması, round-trip sıra +
  zayıf-hash zincir + comparer gomme + singleton, 6 bozuk-payload, JSON
  sıra/size, 2.12 reflection kilidi, object+null üye tam kanalı madde 56).
- Test dersi: namespace içi testte global sınıflar `\ReflectionProperty`,
  `\stdClass` leading-backslash ister.
- Kapı: analyse 0 + flow 22/22 + 1000 test / 157 078 assertion.

### Uygulama notları (F.21-6b — Faz C: generator gövde + ConcatIterator)

- `getIterator()` generator gövde (4.12: üretici gövde koleksiyonda); her
  tüketim taze generator. 4.10 snapshot: gövde-ici foreach by-value COW
  (tur içi add/remove/clear görünmez — A/B d5-d7 parite). K-4: generator
  kendi 0..n-1 sayacını verir, seyrek slotKey SIZMAZ (test kilitli).
- `OrderedSetIterator` sınıfı SİLİNDİ (rewind `array_values` O(n) kopyası
  kalktı). `asEnumerable()` → `new Enumerable($this)`; sayım O(1) kanalı
  `countFactoryOf` Countable kapisiyla korunur (`tryGetNonEnumeratedCount`
  kilidi testli).
- **KRİTİK KEŞİF — PHP bug #60961 (hata defteri madde 60):** SPL
  `AppendIterator` append ettiği BOŞ generator'i rewind'da tüketip kapatır
  → "Cannot traverse an already closed generator" (minimal repro
  `f21_os_appenditerator.php` V1/V4, PHP 8.5.11 açık). Faz C sonrası boş
  koleksiyon = boş generator; `concat`/`append`/`prepend`/`concatAll`
  zincirleri boş kaynakla kırılıyordu (EquatableComparerTest satır 560 gerçek
  yakalama — OrderedSet testleri ZİNCİRDE yakalamıyor).
- **`ConcatIterator` eklendi** (`Enumerables/Iterators/`): child'ı bir kez
  rewind eder, önce `valid()` sorgular (kapalı generator'da valid() false
  döner); anahtar semantiği AppendIterator paritesi. `Enumerable`'da 4
  kullanım noktası göçtü; `use AppendIterator` kalktı.
- Davranış paritesi A/B (`f21_os_ab.php` + `f21_os_abcmp.php`, taban
  `6a31299` worktree): 35 vaka, **33/35 parite**; 2 FARK BİLİNCLİ M6
  düzeltmesi (aynı Enumerable ile iç içe foreach + zip kendiyle — tabanda
  sabitlenmiş iterator ikinci turda boş dönerdi). Kullanıcı denemeleri
  `f21_os_user_trials.php` 28/28 PASS (ard arda + iç içe + boş zincirler).
- Ölçüm (`tools/benchmark.php --scenario=orderedset`, n=100k Win): full
  foreach OrderedSet 29,9 ms — artık HashSet'ten (32,0) HIZLI (`array_values`
  kopyasının kalkması F.13'teki gerideliği çevirdi); add/contains/remove/
  churn HashSet ile aynı hız sınıfı. Etiket düzeltmesi: "LIVE iterator" →
  "snapshot generator" (amend).
- Test: +14 (ConcatIteratorTest 11 + OrderedSetTest 3). Kapı: analyse 0 +
  flow 22/22 + **1013 test / 157 112 assertion**.
- Emsal çıktı (sıradaki tiplere Faz C kalıbı): (1) `getIterator()` üretici
  gövde koleksiyonda; (2) `asEnumerable()` = `new Enumerable($this)`;
  (3) zincirlerde AppendIterator yerine `ConcatIterator` (boş kaynak).

### OrderedSet DENETİMİ KAPANDI (25.10, 2 commit)

Sekiz kriterin yedisi işlendi (kriter 8 = 2.17 yasağı, B-14 emsali).
DECISIONS ürünü YOK (mevcut maddelerin uygulaması: 2.12 null-temsil,
3.2/3.3/3.4/3.6/3.8/3.9 serialize+JSON, 4.10 snapshot, 4.12 Faz C).
Ertelenen: S-1 public iç yapı (Faz C sonrası ortak borç).

---

## 6) OrderedDictionary — KAPANDI 25.10 (`c139f8c` F.21-7a + `93888c9` F.21-7b)

> Numaralandırma: iş kayıtlarda **F.21-7**. İki commit: 7a denetim
> borçları (serialize/JSON/2.12/sentinel), 7b Faz C (tip sırası 6/10 →
> Faz C'nin İKİNCİ müşterisi; slot SoA motorunun sözlük versiyonu).

### .NET paritesi

F.14 PORT NOTU geçerli (çıpa Java `LinkedHashMap` / Python `dict` / JS
`Map`; .NET `Specialized.OrderedDictionary` ordinal API'si K-8 ile
BİLİNÇLİ port edilmedi). K-8 yeniden açılmadı (ret gerekçesi O(n),
2.20'nin hedeflediği "Enumerable'da var" gerekçesi değildi — OrderedSet
K-7 emsali). Dictionary paritesi tam (`removeByKeyAndOutValue` F.21-3
rename'i uygulanmıştı).

### Bulgular (sekiz kriter) — probe kanıtları `workspace/f21_od_probe.php` + `f21_od_probe2.php`

- [K1] PERFORMANS TEMİZ: motor OrderedSet ailesi (F.14 çift platform
  ölçümlü). Faz C kazancı: 200k tam tur 28,6 → 9,3 ms (3,1x); getKeys
  20,3 → 5,9 ms (3,4x). Değişiklik yok (Faz C'ye kadar).
- [K2] S-1: `_slotKeys`/`_slotValues`/`_index`/`_chains`/`_nextSlot`/
  `_count` public (@internal) — ortak borç, ERTELENDİ. S-2: `_comparer`
  public + daima dolu → madde 2.12 ihlali. UYGULANDI: protected +
  null-temsil, 8 okuma noktası `?? Default()`.
- [K3] I-1: iterator sınıfı rewind'da İKİ `array_values` O(n) ELLE
  snapshot alıyordu — 4.10 rev "elle snapshot alınmaz" ihlali (Dictionary
  I-2 emsali, Faz C'de yapısal kalktı). I-2: 3 mod (Normal/OnlyKeys/
  OnlyValues) → üç üretici: `getIterator()` + `getKeys()`/`getValues()`
  closure üreticileri; anahtar semantiği paritesi probe Q3'te doğrulandı.
  I-3: sayım kanalı — iterator Countable'ın yerini closure `countFn` aldı
  (ölçüm: O(1) 0,001 ms; countFn'siz 6 ms O(n) düşüşü kanıtlı).
  I-4: sentinel `!is_object` (4 yer) → `instanceof ChainSentinel`.
- [K4] Parite TAM; eklenti YOK (K-8 kapalı kaldı).
- [K5] `toArray()` tek sıra kaynağı (`_slotKeys` tek döngü); foreach =
  toArray = json yapısal doğru. Değişiklik yok.
- [K6] KRİTİK — serialize 4 ihlal (probe kanıtlı): Z-1 `__serialize`/
  `__unserialize` HİÇ YOK (3.2) — varsayılan payload 7 alanın TAMAMINI
  gomuyordu: `_index`/`_chains` hash haritaları (3.4) + `_nextSlot`/
  `_count` bayat değerleri + `_comparer` defaultu dâhil (3.9); Z-2 `v`
  YOK (3.6); Z-3 doğrulama YOK (3.8): `_count=-1`→`count()=-1`,
  `_count=9`+3 slot→SESSİZ çelişki, `_index=[]`→veri duruyor erişim KIRIK;
  Z-4 default `ReferenceEqualityComparer` payload'a giriyor → round-trip'te
  SİNGLETON KİMLİK ÖLÜMÜ (P5: `===` hızlı yolu kırığı). UYGULANDI
  (Dictionary `e05eea8` kalıbı): payload `['v'=>1,'d'=>pair listesi]` (+
  opsiyonel `'c'` NESNE); `__unserialize` her pair'i `addKeyValue` ile
  yeniden kurar (3.4; duplicate/null key payload'i doğal reddedilir —
  Dictionary D2/D3 kalıbı); v + yapı doğrulama (pair şekli dâhil) +
  InvalidArgumentException (3.6/3.8); default hiç yazılmaz (3.9+2.12).
  BİLİNÇLİ KIRILMA: v-siz eski payload okunmaz.
- [K7] KRİTİK — `jsonSerialize` YOK (3.3): `json_encode` iç yapıyı
  sızdırıyordu (`{"_slotKeys":[...],"_index":{"<hash>":0},...}` — P-K7).
  UYGULANDI: `implements JsonSerializable` + `toArray()` delegasyonu
  (4.11 pair seması; 4.2 json==toArray birebir).
- [K8] `toList()` ZATEN VAR (KVP listesi, 4.11 uyumlu) — 2.17 yasağı
  kapsamı dışı (Dictionary emsali), dokunulmadı.
- Ek doğrulama (değişiklik yok): `__clone` boş + COW gerekçesi 2.23'e
  uygun (K-6 gereği tembel cache YOK → koleksiyon-referansı taşıyan alan
  yok); object/float anahtar foreach paritesi sınıf↔generator korundu
  (Q1/Q2: ikisinde de foreach çalışır, `iterator_to_array`'de TypeError —
  hata defteri 51 kırılma noktası array'e dönüş); ConcatIterator (madde
  60) boş OrderedDictionary zincirinde ÇALIŞIYOR (Q6, 6b mirası).

### Uygulama notları (F.21-7a — serialize/JSON/2.12/sentinel)

- Test: OrderedDictionaryTest 55 → 74 (+19: payload seması + `v` + 7 alan
  yokluğu; round-trip sıra + zayıf-hash zincir + comparer gömme +
  singleton kimlik; 10 bozuk-payload (v yok/yanlış, d yok/scalar, c
  scalar, pair değil, kısa pair, duplicate, null key, eski varsayılan
  şema); JSON pair seması + boş + foreach-paritesi; 2.12 reflection
  kilidi; object anahtar tam kanalı zincir yolunda madde 56). Fixture:
  `F21OdWeakHashComparer` (adlandırılmış — anonim sınıf serialize
  edilemez, F.21-6a dersi).
- Bayat doküman temizliği: `insert()`/`offsetSet()` "version ARTMAZ"
  yorumları + `rebuildLookup` "versiyon artar" (`_version` 4.10 ile
  silinmişti).
- Kapı: analyse 0 + flow 22/22 + 1032 test / 157 169 assertion.

### Uygulama notları (F.21-7b — Faz C: generator gövde + closure üreticiler)

- **İKİ-TABLO TUZAGI (bu motorda ilk kez — sıradaki İKİ-TABLO tiplerine
  EMSAL: SortedDictionary SoA):** naif gövde
  `foreach ($this->_slotKeys ...) yield $key => $this->_slotValues[$slotKey];`
  değerleri CANLI okur → tur içi `removeByKey`/`clear` sonrası silinen
  slotta "undefined key" + null sızıntısı. DOĞRU desen: `$values =
  $this->_slotValues;` COW takma adı üretim anında alınır + anahtarlar
  foreach-COW'u; mutasyon yoksa sıfır kopya, mutasyon anında tek ayrışma
  (native foreach semantiğinin birebir karşılığı). A/B d9 vakası (tur
  sırasında overwrite sonrası okuma) kilidi.
- `getIterator()` generator gövde (4.12); `OrderedDictionaryIterator`
  sınıfı SİLİNDİ (iki `array_values` O(n) elle snapshot kalktı). Mod
  sabitleri (Normal/OnlyKeys/OnlyValues) sınıfıyla birlikte kalktı.
- `getKeys()`/`getValues()` = koleksiyon gövdeli closure üretici +
  `countFn` (`fn(): int => $this->_count`) — sayım O(1) kanalı; anahtar
  semantiği paritesi testli (key = generator 0..n-1 sayacı).
- `asEnumerable()` → `new Enumerable($this)`; sayım O(1) koleksiyonun
  kendi Countable kapısından (`tryGetNonEnumeratedCount` kilidi testli).
- A/B parite (`f21_od_ab.php` + `f21_od_abcmp.php`, taban `ecdb76b`
  worktree): 38 vaka, **34 parite**. 4 FARK: s3 = 7a yeni yüzeyi (tabanda
  jsonSerialize YOK — beklenen); 3 BİLİNCLİ M6 FARKI: iç içe Enumerable
  tam kartezyen (taban eski kalıp `getIterator()` SONUCU sabitliyordu);
  aynı iterator nesnesinin 2. turu kapalı generator (4.12: taze
  `getIterator()`/`asEnumerable()` şart); `count($it)` kalktı (sayım
  kanalı koleksiyon + countFn; g5/g6 parite kanıtı).
- Ölçüm (Win native, probe bench 200k medyan 5): tam tur 28,6 → 9,3 ms
  (3,1x); getKeys 20,3 → 5,9 ms (3,4x). `tools/benchmark.php
  --scenario=ordereddict` (n=100k): foreach 41,5 ms — sınıf-iterator'lü
  Dictionary'yi (56,6) geçti; churn/insert/contains eski hız sınıfı
  (valf altı). Etiket düzeltmesi: "LIVE iterator" → "snapshot generator".
- Test göçü: mod testleri → `testGetKeysValuesKeySemanticsParity`
  (davranış kilidi); iterator tipi testi → `testGetIteratorFreshGenerator
  AndEnumerableCountChannel` + `testAsEnumerableDoubleConsumption` +
  yüzey kilidi `testIteratorClassRemoved` (net +2 test).
- Kapı: analyse 0 + flow 22/22 + **1034 test / 157 176 assertion**.
- Ertelenen: S-1 public iç yapı (ortak borç).

### OrderedDictionary DENETİMİ KAPANDI (25.10, 2 commit)

Sekiz kriterin yedisi işlendi (kriter 8 zaten mevcuttu, 2.17 kapsamı
dışı). DECISIONS ürünü YOK (mevcut maddelerin uygulaması). Emsal çıktı:
**İKİ-TABLO COW nüansı** — Faz C geçişinde değeri ayrı tabloda tutan her
motorda (SortedDictionary sıradaki) COW takma adı üretim anında alınır.

### SortedSet DENETİMİ KAPANDI (26.10, 2 commit)

Sekiz kriterin sekizi işlendi (kriter 8: `toList` set ailesinde yok —
2.17 kapsamı, HashSet/OrderedSet emsali). DECISIONS ürünü: madde 2.4
UYGULANDI (`ComparisonEqualityComparer` — ilk uygulayıcı; adapter
property'de tutulmaz, `getHashCodeObject` → NotSupportedException,
adapter `equals` = sınıf + sarılan `===`). Emsal çıktı: **Comparer
serileştirilebilirliği** — kütüphanenin kendi yüzeyi 3.9 şartını kendi
karşılıyor (mode + culture etiketi; Collator uyanışta yeniden kurulur;
invariant() singleton kimliği round-trip'te bilinçli olarak korunmaz).
Faz C: `SortedSetIterator` sınıfı SİLİNDİ (tek tablo — iki-tablo COW
tuzağı yok; düz `foreach` COW gövde yeterli); `asEnumerable()` →
`new Enumerable($this)`. Yeni yüzey: `reverse()` (.NET paritesi, D8
kullanıcı onayı). Performans (Win n=100k medyan): tam tur 9,3→3,0 ms;
exceptWith same-comparer 14855→8,6 ms (iki-imlec hızlı yol);
symmetric genel yol 10100→56,8 ms, intersect genel yol 731→56,7 ms
(sort-once kalıbı — `collectSortedUnique` ortak çekirdek); toArray
doğrudan COW (liste değişmezi probe P6/P6c kanıtlı). 2.12 null-temsil
üç kardeşiyle hizalandı (protected + ctor açık-invariant() indirgemesi
kullanıcı onaylı). Kalan borç: S-1 `public $_items` (ortak borç).
SortedDictionary'ye devir: aynı motor + SoA iki-tablo (7b emsali COW
takma adı üretim anında) + madde 2.4 ikinci uygulayıcı + 3.x serialize
paketinin tamamı + `Comparer` serileştirilebilirliği ARTIK HAZIR.

---

## 8) SortedDictionary — KAPANDI 26.10 (`a2eb8a5` F.21-9a + `f6d0566` F.21-9b)

> Numaralandırma: iş kayıtlarda **F.21-9**. İki commit: 9a denetim
> borçları (2.12/serialize/JSON/2.4), 9b Faz C + addRange sort-once merge.
> Motor F.12b K-1 (sıralı native array + binary search, SoA iki-tablo);
> kalıplar: SortedSet `eab191d`/`486e13a` + OrderedDictionary `93888c9`.

### .NET paritesi (keşif 26.10 — kullanıcı kaynak listesi: Generic
SortedDictionary.cs + SortededList.cs generic/nonGeneric)

Generic `SortedDictionary<TKey,TValue>` public yüzeyi: ctor×4, `this[key]`,
Count, Comparer, Keys, Values, Add, Clear, ContainsKey, ContainsValue,
CopyTo, GetEnumerator, Remove, TryGetValue (+ `Remove(key, out)` — .NET 9).
Paritemiz TAM (`removeByKeyAndOutValue` = out-overload; `CopyTo` 2.20 RED
emsali; KeyCollection/ValueCollection sınıfları bizde Enumerable —
Dictionary emsali; iç `KeyValuePairComparer` .NET 9 KVP-sıralama çıpası —
gerek yok). **Ordinal API sorusu NETLEŞTİ (D9):** Generic
SortedDictionary'de ordinal API YOK; `SortedList` (generic ve nonGeneric)
AYRI tiplerdir (`IndexOfKey`/`GetKeyByIndex`/`RemoveAt`/Capacity orada) —
K-6 çıpası "saf .NET SortedDictionary" olarak korundu. `reverse()` .NET
SortedDictionary'de YOK (D8 RED).

### Bulgular (sekiz kriter) — probe kanıtları `workspace/f21_sd_probe.php` + `f21_sd_probe2.php`

- [K1] PERFORMANS: foreach tam tur 100k 9,98 ms → Faz C 3,32 ms (3x);
  getKeys 9,76 → 3,01 ms; **addRange 10k 8179 ms → 52,8 ms (155x, D6
  sort-once merge)**; ctor sort-once 362 ms (SortedSet ile aynı hız
  sınıfı); churn valfi 2,17x < 3x (F.12b kaçış valfi GEÇİYOR).
- [K2] S-1: `public $_keys`/`$_values` — ortak borç, ERTELENDİ
  (Dictionary/HashSet/OrderedSet emsali). S-2: `public $_comparer` +
  daima dolu → 2.12 ihlali (probe P5). UYGULANDI: protected + null-temsil
  (8a kalıbı; ctor açık-invariant() indirgemesi; okuma noktaları
  `?? Comparer::invariant()`).
- [K3] I-1: sınıf-iterator rewind'da property atama COW — 4.10 doğruydu;
  Faz C ile sınıf SİLİNDİ. **İKİ-TABLO COW tuzağı DOĞRULANDI (7b emsali,
  probe P7/P8):** naif gövde (`$this->_values[$i]` canlı okuma) tur içi
  removeByKey'de "Undefined key" + NULL SIZINTISI (b→3 kayması, c→NULL);
  clear'da da. DOĞRU: `$values = $this->_values;` takma adı ÜRETİM anında
  — test kilitli. I-2: object/float anahtar paritesi sınıf↔generator
  KORUNUYOR (P14: foreach ikisinde çalışır; iterator_to_array ikisinde
  TypeError — hata defteri 51 hizası). I-3: `asEnumerable()` =
  `getIterator()` SONUCU sabitliyordu (M6 kusuru) → `new Enumerable($this)`.
  Sayım kanalı: iterator Countable → closure `countFn` + koleksiyon
  Countable kapısı.
- [K4] Parite TAM (yukarı); eklenti YOK (K-6 kaldı — D7/D8/D9 RED).
  EK: `getEqualityComparer()` (madde 2.4 İKİNCİ UYGULAYICI, D4).
- [K5] `toArray()` tek sıra kaynağı; foreach = toArray = json yapısal
  doğru. `array_map` micro-opt ALINMADI (D10: ~%13, okunabilirlik).
- [K6] KRİTİK — serialize 4 ihlal (probe kanıtlı): Z-1 `__serialize`/
  `__unserialize` HİÇ YOK (3.2) — varsayılan payload `_comparer`
  defaultunu GÖMÜYOR (3.9, P1); Z-2 `v` YOK (3.6); Z-3 doğrulama YOK
  (3.8): P13-A hiza bozuk → KABUL + `offsetGet` null sızdırır; P13-D
  liste-değil `_keys` → KABUL (toArray'da null anahtarlar); **P13-E
  sırası bozuk `_keys` → KABUL, binary search SESSİZ YANLIŞ `false`
  (en tehlikelisi)**; typed property sayesinde scalar-tip vakaları doğal
  reddedilir (P13-B/C TypeError). UYGULANDI (SortedSet `eab191d` kalıbı):
  payload `['v'=>1,'d'=>sirali pair listesi]` (+ opsiyonel `'c'` NESNE);
  v/yapı/pair-şekli/comparer-tipi doğrulaması; kurulum **sort-once
  (`buildFromIterable`)** — E vakası YAPISAL kapanır (sırası bozuk payload
  ONARILIR); null anahtar pair doğrulama döngüsünde reddedilir (generator
  null→"" tuzağı kilidi — K-7/D3). BİLİNÇLİ KIRILMA: v-siz eski payload
  okunmaz. `serialize()` fail-fast test kilidi semantik okuması (8a):
  callable kilidi KORUNDU, default-set serialize ÇALIŞIR (pozitif test).
- [K7] KRİTİK — `jsonSerialize` YOK (3.3): P3 sızıntı kanıtı
  (`{"_keys":[...],"_values":[...],"_comparer":{}}`). UYGULANDI:
  `toArray()` delegasyonu (4.11 pair seması; 4.2 json==foreach testli).
- [K8] `toList()` ZATEN VAR (KVP listesi, 4.11) — 2.17 kapsamı dışı,
  dokunulmadı (Dictionary/OrderedDictionary emsali).
- Ek doğrulama (değişiklik yok): `__clone` boş + COW gerekçesi 2.23'e
  uygun (tembel cache YOK — P12 klon bağımsızlığı).

### Uygulama notları (F.21-9a — serialize/JSON/2.12/2.4)

- Test: SortedDictionaryTest 46 → 65 (+19: 2.12 reflection kilidi, payload
  seması + alan yoklukları, 8 bozuk-payload, sort-once onarım kilidi,
  default/ordinal/culture round-trip, invariant-payload indirgemesi, JSON
  parite+sızıntı, adapter semantiği/hash fail-fast).
- Bayat doküman temizliği (7a dersi): `insert()` "version ARTMAZ" yorumu
  (`_version` 4.10 rev ile kalkmıştı).
- Kapı: analyse 0 + flow 22/22 + 1091 test / 157 294 assertion.

### Uygulama notları (F.21-9b — Faz C + addRange sort-once merge)

- `getIterator()` generator gövde (4.12); `SortedDictionaryIterator`
  sınıfı SİLİNDİ (3 mod + Countable kalktı). İki-tablo COW: `$values =
  $this->_values;` gövde başında (7b kalıbının P7/P8 kanıtlı uygulaması).
- `getKeys()`/`getValues()` = koleksiyon gövdeli closure üretici +
  `countFn` (sayım O(1) 0,00 ms; anahtar semantiği = üretici sayacı).
- `asEnumerable()` → `new Enumerable($this)` (çift tüketim testli).
- **addRange sort-once merge (D6):** topla → TEK usort → girdi içi
  komşu-duplicate taraması → iki-sıralı-merge (çakışma = D2) → TEK
  atama. **ATOMİSİTE iyileştirmesi:** hata durumunda motor HİÇ değişmez
  (eski incremental yol yarısi eklenmiş koleksiyon bırakırdı — test
  kilidi). Emsal notu: SortedSet `addRange` aynı O(m·n) borcu taşıyor —
  retrofit 25.10 kararı gereği ayrı motor-turu (sorted motor:
  SortedSet+SortedDictionary).
- Ölçüm (Win n=100k medyan 3, `f21_9b_bench.php` + `tools/benchmark.php
  --scenario=sorteddict`): foreach 9,98 → 3,32 ms; getKeys 9,76 → 3,01;
  addRange 10k 8179 → 52,8 ms; asEnumerable sum 8,26 → 5,68. serialize
  4,2 → 12 ms / unserialize 10,4 → 409 ms: sort-once kurulum bedeli
  BİLİNÇLİ (güvenlik > performans — bozuk payload sıralamayı ONARIR).
  churn valfi 2,17x < 3x eşik. Etiket düzeltmesi (D10): "LIVE iterator"
  → "snapshot generator" (tools/benchmark.php).
- Test göçü: `testGetIteratorTypeAndCountable` → taze-generator +
  sınıf-yokluk + çift-tüketim + countFn kilitleri (7b/8b emsali); +15 test
  (iki-tablo COW remove/clear, addRange merge/hiza/atomisite/duplicate/
  null/boş/custom-comparer). SortedDictionaryTest 65 → 80.
- Kapı: analyse 0 + flow 22/22 + **1104 test / 157 314 assertion**.
- Ertelenen: S-1 public iç yapı (ortak borç).

### SortedDictionary DENETİMİ KAPANDI (26.10, 2 commit)

Sekiz kriterin sekizi işlendi (kriter 8 zaten mevcuttu, 2.17 kapsamı
dışı). DECISIONS ürünü: madde 2.4 İKİNCİ UYGULAYICI (yeni madde YOK).
Emsal çıktı: **addRange sort-once merge + atomisite** (hata durumunda
motor hiç değişmez — sıradaki sorted-motor tiplerine/retrofite emsal).

---

## 9) Stack — KAPANDI 26.10 (`4f7e5ba` F.21-10a + `e361dd5` F.21-10b)

> Numaralandırma: iş kayıtlarda **F.21-10**. İki commit: 10a denetim
> borçları (serialize paketi + addRange + remove yön), 10b Faz C.
> Motor: düz native array (dip-önce depolama); kalıplar: ArrayList
> `e244c86` (serialize) + SortedSet `486e13a` (tek-tablo Faz C).

### .NET paritesi (keşif 26.10 — kullanıcı kaynağı: Generic Stack.cs)

Parite TAM: ctor(iterable), Count, Clear, Contains (default eşitlik — .NET de `EqualityComparer<T>.Default` kullanır), Peek/TryPeek/Pop/TryPop/Push (boşta InvalidOperationException — .NET birebir), ToArray (pop sırası — kaynak yorumu "in the same order Pop would return the items"), GetEnumerator. RED (2.20 emsalleri, kullanıcı onaylı): Capacity/EnsureCapacity/TrimExcess×2/ctor(int) (PHP dizi motoru kapasiteyi saklar — ArrayList RED gerekçesi birebir), CopyTo (değer-semantik), `_version` fail-fast (4.10 KESİN). Bizde olan .NET'te olmayan: `contains` per-call comparer (LSP-uyumlu genişletme, arayüz dokümanında belgeli — KALIR), `remove` (CollectionInterface karşılığı; Queue emsali bilinçli genişletme).

### Bulgular (sekiz kriter) — probe kanıtları `workspace/f21_10_probe*.php`

- [K1] PERFORMANS: push 100k 4,2 ms; pop_all 5,4 ms; toArray 0,3 ms (array_reverse); contains O(n) doğru. Iterator sınıf-tabanlıydı: foreach 100k 12,7 ms → Faz C 3,46 ms (3,5x). Değişiklik yok (Faz C'ye kadar).
- [K2] SÜRPRİZ: `_array` zaten `protected` — kapanan 8 tipin S-1 borcu Stack'te YOK. Kalan sızıntılar Faz C'de kendiliğinden kapandı: `createIterator()` public (@internal, tek tüketici StackIterator) + `StackIterator::getStack()` (sıfır tüketici — tarama kanıtlı).
- [K3] I-2 KRİTİK (4.10 ihlali): `createIterator()` gövdesi `$this->_array`'i CANLI okuyordu — tur içi `clear()` → `[5,null,null,null,null]` + 4 "Undefined array key" (P4); clear sonrası `next()` → NULL sızıntısı (P15). Emsallerin hiçbiri bu hatayı taşımıyordu. I-3: foreach anahtarları depolama indeksi sızıntısı (`{2,1,0}` vs `toArray` `[0,1,2]`, P3/P29). I-4: `asEnumerable()` = `getIterator()` SONUCU sarması (M6 kusuru). Faz C üçünü de yapısal kapattı: takma ad ÜRETİM anında (COW) + üretici kendi 0..n-1 sayacı (K-4 emsali) + `new Enumerable($this)`.
- [K4] Parite TAM (yukarı). EK YÜZEY YOK.
- [K5] `toArray()` = `array_reverse` O(n) 0,3 ms; sıra = pop = foreach = json (4.2 ✓ testli). Değişiklik yok.
- [K6] KRİTİK — serialize 4 ihlal (borç haritasının SON `Serializable` maddesi): Z-1 `Serializable` + `serialize()/unserialize()` (3.1; PHP 8.5 deprecated uyarısı P21); Z-2 `v` YOK (3.6); Z-3 doğrulama YOK (3.8): `d` yok/scalar/null → ham TypeError sızıntısı; **anahtarlı/seyrek dizi payloadı KABUL → count doğru ama peek=NULL, foreach=[null,null], pop çelişkili (P2/P17 — sessiz yapısal bozukluk)**; Z-4 GÜVENLİK: `Stack::unserialize()` içte filtresiz `unserialize()` — gömülü nesnenin `__wakeup`'u tetiklendi (P13b; HashSet Z-4'ün kardeşi). UYGULANDI (ArrayList `e244c86` kalıbı): payload `['v'=>1,'d'=>liste]`; v/yapı doğrulaması + InvalidArgumentException; yüklenende `array_values` (liste değişmezi dış payload'la bozulamaz — D/E vakaları yapısal kapanır). Comparer yok (2.10) → payload sade, `'c'` dalı YOK. BİLİNÇLİ KIRILMA: `v`-siz eski payload okunmaz.
- [K7] `jsonSerialize` VAR ve doğru (toArray delegasyonu, LIFO, sızıntı yok) — handover'ın "doğrulanacak" maddesi keşifte KAPANDI; pozitif test kilidi mevcut.
- [K8] `toList()` — 2.17 yasağı, dokunulmadı (B-14 emsali).
- EK BULGU (keşiften çıktı, D2): `addRange` spread tuzağı — `array_push($this->_array, ...$items)` string anahtarlı girdide `ArgumentCountError` (dizi/karışık/ArrayIterator üç kanıt, P12); ArrayList/Queue aynı girdide sorunsuz. Kuyruk eklemesine geçildi (ArrayList B-1 kalıbı); Traversable girdide snapshot korundu (kendi-üren generator testi).
- EK KARAR (D4-b, kullanıcı): `remove` YON KURALI — Queue madde 1.8 hizası: erişim sırası yönünde (TEPE → dip) ilk eşleşen silinir (önceki: dip-önce tarama; F.18 Q-1 "sıra garanti edilmez" dokümanı kaldırıldı). Test kilidi: `['a,b,c,b']` → remove('b') → tepeye en yakın silinir.
- Ek doğrulama (değişiklik yok): `__clone` yok ve GEREKMİYOR (COW + tembel cache yok — HashSet C-1 emsali: davranış + yokluk kilidi); `tryPeek/tryPop` ref parametreleri boşta null (mevcut testli).

### Uygulama notları (F.21-10a — serialize + addRange + remove)

- Test: StackTest 21 → 40 (+19: Serializable yüzey yokluğu, payload seması, round-trip sıra, legacy red, 7 bozuk-payload, anahtarlı/seyrek onarım, addRange string-anahtar dizi/Traversable + snapshot, remove yön, clone COW + `__clone` yokluk).
- Kapı: analyse 0 + flow 22/22 + 1123 test / 157 350 assertion.

### Uygulama notları (F.21-10b — Faz C)

- `getIterator()` üretici gövde (4.12); `StackIterator` sınıfı + `createIterator()` SİLİNDİ (getStack() sıfır tüketici; tools/ taraması temiz — madde 58; `benchmark.php` Stack'i doğrudan kullanıyor, iterator tüketmiyor).
- Canlı-okuma tamiri: `$arr = $this->_array;` takma adı gövde başında — pop/clear/push üç vakada snapshot testli (eski hali NULL sızdırıyordu).
- Anahtar semantiği: üretici sayacı 0..n-1; `array_keys(toArray())` paritesi testli.
- `asEnumerable()` → `new Enumerable($this)`; sayım O(1) `tryGetNonEnumeratedCount` kilidi; boş Stack concat zinciri (madde 60) testli.
- Ölçüm (Win n=100k en iyi 3): foreach 12,2 → 3,46 ms; en_sum 10,9 → 5,9 ms; push/pop/toArray/serialize hız sınıfı aynı. `tools/benchmark.php --scenario=stack` çalıştırıldı (SplStack referans paritesi korundu).
- Test: StackTest 40 → 49 (+9). Kapı: analyse 0 + flow 22/22 + **1132 test / 157 372 assertion**.
- EMSAL ÇIKTI (Queue'ya devir): tek-tablo motorda bile gövde ya `foreach` by-value okumalı ya da üretim-anı takma adı almalı — `$this->` üzerinden CANLI indeks okuma YASAK (Stack I-2: "tek-tablo düz foreach yeterli" notu yanlış anlaşılmaya açıktı; mesele foreach değil, okumanın kime ait olduğu).

### Stack DENETIMI KAPANDI (26.10, 2 commit)

Sekiz kriterin yedisi işlendi (kriter 8 = 2.17 yasağı, B-14 emsali). DECISIONS ürünü YOK (mevcut maddelerin uygulaması: 3.1/3.6/3.8, 4.10, 4.12, 2.10 doğrulama). Borç haritasında tek açık madde kaldı: Queue `__serialize`/`__unserialize` (3.2).

---

## 10) Queue — KAPANDI 26.10 (`08ae666` F.21-11a + `fe28bc1` F.21-11b)

> Numaralandırma: iş kayıtlarda **F.21-11**. İki commit: 11a denetim borçları
> (serialize sözleşmesi + eşitlik kapısı + ctor null), 11b Faz C (iterator COW
> + boş-kuyruk sözleşmesi + try* ailesi). Motor: native array + head index +
> tembel compaction (F.19-2). Kalıplar: ArrayList `e244c86` (serialize) +
> Stack `e361dd5` (canlı-okuma tamiri). **F.21'in SON tip'i — 10/10.**

### .NET paritesi (keşif 26.10 — Generic Queue.cs, CoreLib: circular buffer)

Parite TAM: ctor(collection), Count, Clear, Contains (default eşitlik — .NET de `EqualityComparer<T>.Default`), Enqueue/Dequeue/Peek, ToArray (FIFO — kaynak yorumu "same order produced by successive calls to Dequeue", 4.2 ✓), GetEnumerator. KEŞİFTE AÇIK BULUNAN VE KAPATILAN: `TryPeek`/`TryDequeue` .NET'te VARDI, bizde YOKTU (Stack `tryPeek/tryPop` aile hizası da eksikti) → 11b'de eklendi. RED (2.20 emsalleri, kullanıcı onaylı): Capacity/EnsureCapacity/TrimExcess×2/ctor(int)/CopyTo; `_version` fail-fast (4.10 KESİN). Bizde olan .NET'te olmayan: `remove` (CollectionInterface karşılığı, QueueInterface dokümanında belgeli — KALIR).

### Bulgular (sekiz kriter) — probe kanıtları `workspace/f21_11_probe.php` (P1–P15)

- [K1] PERFORMANS: enqueue 100k 3,9 ms; dequeue 9,4 ms; foreach 3,3 ms; toArray 0,26 ms; count O(1). Motor F.19-2 ölçülü — değişiklik yok.
- [K2] `items`/`head` zaten `protected` (S-1 borcu YOK). Asıl sızıntı K6'da: iç temsil seması (head + ölü slot) varsayılan payload'a sızıyordu.
- [K3] CANLI OKUMA DOĞRULANDI (Stack I-2 emsali, devir notu yerini buldu): tur içi `clear()` → `[1,null,null,null,null]` + 4 uyarı; tur içi `remove()` → `[1,2,4,5,null]` + uyarı; **compaction sırasında iterator → NULL** (P12: `array_slice` head kaydırınca canlı `$this->items` okuması kaydı); tur içi `dequeue()` şans eseri doğruydu (iterator head önünde koşuyor — kırılganlık, garanti değil). Anahtar semantiği DOĞRUYDU (değer-tek `yield` → PHP 0..n-1 sayacı; Stack I-3 tuzağı yok, P2) — korundu, kilidi yazıldı.
- [K4] Yüzey açığı: `tryPeek`/`tryDequeue` yok (yukarı). Boş-kuyruk asimetrisi: `peek` null, `dequeue` atıyordu (madde 38 SPL mirası) — kütüphane İÇİNDE de tutarsızdı (Stack.peek atıyordu). D4 karariyla tek sözleşmeye indirildi.
- [K5] `toArray()` = `array_slice(items, head)` O(n) FIFO, 4.2 ✓ (foreach = toArray = json testli). Değişiklik yok.
- [K6] KRİTİK — borç haritasının SON maddesi (3.2/3.6/3.8): `__serialize`/`__unserialize` HİÇ YOKTU; PHP varsayılan payload'ı `items`'ın TAMAMINI (ölü null slotlar dâhil) + `head` sayısını gömüyordu (P3). P4: 100 canlı + 900 ölü slot payloadı tazesinden BÜYÜK. P5/P6: payload'ta `head=99` → **count()=-96 (negatif count!)**; `head=-1` → count=4 ama toArray=[3] çelişkisi; `items` anahtarlı → foreach=[null,null] sessiz bozukluk. UYGULANDI: payload `['v'=>1,'d'=>canlı FIFO listesi]` — **head sayacı ve ölü slot seması payload'dan KALKTI** (3.4 ruhu: iç temsil dışa sızmaz); v/yapı doğrulaması + InvalidArgumentException; yüklenende `array_values` + `head=0`. BİLİNÇLİ KIRILMA: varsayılan (items+head) semalı eski payload okunmaz (legacy red testi yazık payload ile kilitli). Comparer yok (2.10) → payload sade.
- [K7] `jsonSerialize` VAR ve doğru (FIFO, sızıntı yok) ✓.
- [K8] `toList()` — 2.17 yasağı, dokunulmadı (B-14 emsali).
- EK BULGU (D3, 2.11): `contains`/`remove` içinde `$eq(...)` callable çağrısı — arayüz `__invoke` bildiriyor ve varsayılanı `equalsObjects`'a devrediyor (P7), yani davranış bugün aynı; özel comparer `__invoke`'u farklı yazarsa sessiz sapma üretirdi. `equalsObjects` kapısına alındı (Stack/ArrayList/LinkedList hizası); Equatable semantiği kilidi testli (madde 2.16 devri contains/remove akışında doğrulandı).
- EK BULGU (D5): `new Queue(null)` TypeError atıyordu, `new Stack(null)` kabul ediyordu (P11) → `?iterable $items = null` (BC-güvenli genişletme).
- Ek doğrulama (değişiklik yok): `__clone` yok ve GEREKMİYOR (COW bağımsızlığı P9; tembel cache yok — C-1 emsali: davranış + yokluk kilidi); `addRange` string anahtarlı girdide sorunsuz (D2 tuzağı YOK, P10); `asEnumerable` zaten `new Enumerable($this)` ✓.

### Uygulama notları (F.21-11a — serialize + eşitlik kapısı + ctor)

- Test: QueueTest 20 → 39 (+19: payload seması FIFO canlı liste, ölü slot düşümü boyut paritesi, round-trip sıra+head kurulumu, legacy red (yazık payload), 7 bozuk-payload dataProvider, anahtarlı payload onarımı, negatif-count imkânsızlığı (payload'ta `head` anahtarı YOK), ctor null, D3 semantik kilitleri (varsayılan strict + Equatable), clone COW + `__clone` yokluk).
- Kapı: analyse 0 + flow 22/22 + 1150 test / 157 413 assertion.

### Uygulama notları (F.21-11b — iterator COW + boş-kuyruk sözleşmesi + try*)

- `getIterator()`: `$items = $this->items; $head = $this->head;` takma adları ÜRETİM anında (Stack 10b emsali; Queue zaten üretici gövdeydi — mesele hız değil doğruluk). Beş COW kilidi: tur içi dequeue/clear/remove/enqueue + compaction-sırası iterator. Anahtar paritesi kilidi (`array_keys(toArray())`).
- D4 (madde 38 REVIZYONU, kullanıcı kararı): `peek` boşta `InvalidOperationException`; `tryPeek(&\$result)`/`tryDequeue(&\$result)` eklendi (.NET paritesi + Stack ailesi hizası). `tryDequeue` sıkıştırma mantığının TEK kaynağı — `dequeue` buraya devreder (iki kopya senkron riski yok). `tryDequeueDrivesCompaction` testi bunu kilitler.
- Arayüz: `QueueInterface`'e `tryPeek`/`tryDequeue` bildirimi + `peek` `@throws` (arayüz kilidi reflection testi). `#[\Override]` iki try*'da.
- Test göçü: `testPeekEmptyReturnsNull` → `testPeekEmptyThrows`; `testClearAfterPartialDrain` sessiz kontrolü `tryPeek`'e geçti. README Queue design bloğu + istisna ağacı güncellendi.
- Test: QueueTest 39 → 49 (+10). Kapı: analyse 0 + flow 22/22 + **1160 test / 157 744 assertion**.

### Queue DENETIMI KAPANDI (26.10, 2 commit) — F.21 10/10

Sekiz kriterin yedisi işlendi (kriter 8 = 2.17 yasağı, B-14 emsali). Yeni DECISIONS maddesi YOK; tek doküman ürünü: GUIDELINES madde 38'e append-only REVIZYON (boş-kuyruk tek sözleşme). Borç haritasının TÜM maddeleri kapandı.

---

## Kriter 6 borç haritası (keşif kanıtı 23.10 — tip sırası ilerlerken
yeniden keşif yapılmasın; her tip kendi oturumunda kapatır)

- ~~`Serializable` implementeleri (madde 3.1 ihlali, silinecek): `Stack`~~ —
  TÜMÜ KAPANDI (ArrayList `e244c86`, LinkedList `1506e69`, HashSet `c0eb345`,
  Stack `4f7e5ba`).
- ~~`__serialize`/`__unserialize` HİÇ OLMAYAN tipler (madde 3.2 ihlali):~~
  TÜMÜ KAPANDI (Dictionary `e05eea8`, OrderedSet `15ed1a8`, OrderedDictionary `c139f8c`, SortedSet `eab191d`, SortedDictionary `a2eb8a5`, Queue `08ae666`).
- `jsonSerialize` olmayan tipler (madde 3.3 ihlali): TÜMÜ KAPANDI (Dictionary `e05eea8`, OrderedSet `15ed1a8`, OrderedDictionary `c139f8c`, SortedSet `eab191d`, SortedDictionary `a2eb8a5` ile; HashSet'te ZATEN VARDI — T-1 sıra kusuru `c0eb345` ile kapandı).
- Versiyon etiketi (`v`, madde 3.6): TÜMÜ KAPANDI — ArrayList + Dictionary + HashSet (`c0eb345`) + OrderedSet (`15ed1a8`) + OrderedDictionary (`c139f8c`) + SortedSet (`eab191d`) + SortedDictionary (`a2eb8a5`) + Stack (`4f7e5ba`) + Queue (`08ae666`).
- Payload doğrulama (madde 3.8): TÜMÜ KAPANDI — ArrayList + Dictionary + HashSet (`c0eb345`) + OrderedSet (`15ed1a8`) + OrderedDictionary (`c139f8c`) + SortedSet (`eab191d`) + SortedDictionary (`a2eb8a5`) + Stack (`4f7e5ba`) + Queue (`08ae666`).
- **BORÇ HARİTASI TAMAMIYLA KAPANDI (26.10 — Queue `08ae666` son tip).**
- Not: `SortedDictionary` `serialize()` fail-fast kilidi F.21-9a'da semantik okundu (8a kalıbı): callable kilidi KORUNDU, default-set serialize artık ÇALIŞIYOR (pozitif test `testSerializeDefaultSetRoundTrip`).
