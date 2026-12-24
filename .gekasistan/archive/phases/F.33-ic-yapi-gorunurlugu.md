# F.33 — İç yapı görünürlüğü (bug 13'ün kalan ayağı)

Durum: KAPALI (19.12.2026 — F.33-1..F.33-7, yedi commit; `git log --oneline`de
`F.33-` önekiyle). 6/6 sınıfta 20 public iç alan private + DECISIONS 4.5 rename.
Kural DECISIONS 4.14 oldu. Kaynak: `ERRORS.md` BÖLÜM B bug 13 (a) ayağı +
DECISIONS 2.21 / §9 F.21 kriter 2. AÇILIŞ NOTU: bu dosya kaynağı yanlışlıkla
"DECISIONS 4.1" diye anıyordu; 4.1 zorunlu arayüz setidir, iç yapı kuralı
değil — düzeltme REVİZYON olarak 4.13'e ve changelog 2026-12-19 §1'e yazıldı
(gövde donar, kapanan fazın gövdesine düzeltme yazılmaz — README §4).

## Neden faz, neden şimdi değil

18.12.2026 doküman denetiminde ölçüldü: bug 13'ün üç ayağından ikisi kapanmış,
biri canlı.

- (b) `json_encode` iç state sızdırması — KAPANDI. SortedSet `["a","b"]`,
  Dictionary `[["a",1]]` dönüyor; 4.11/4.2 sözleşmesi çalışıyor.
- (c) `_comparer` public → runtime'da kimlik değiştirme — KAPANDI, protected.
- (a) iç yapılar public — **CANLI.**

Karar var (DECISIONS 4.1: "iç yapı sızıntısı" F.21 kriter 2'nin konusu), kod
uygulanmamış. Kendi başına küçük bir iş değil: görünürlük daralması, o
property'lere dayanan testleri ve iç tüketicileri kırar.

## Ölçülen hasar (18.12.2026, PHP 8.5.11)

```
$s = new SortedSet(['c','a','b']);
$s->_items = ['zzz','aaa'];
$s->contains('a')   // false
$s->contains('zzz') // true
$s->min()           // 'zzz'
```

Sıralı invariant sessizce bozuluyor; exception yok, uyarı yok. Bu, kütüphanenin
kendi sıra sözleşmesini (DECISIONS 4.2) dil seviyesinde korumadığı tek nokta.

## Etkilenen yüzey (reflection ile sayıldı, 18.12.2026)

- `SortedSet`: `_items`
- `SortedDictionary`: `_keys`, `_values`
- `Dictionary`: `_data`, `_chains`, `_count`
- `HashSet`: `_data`, `_chains`, `_count`
- `OrderedSet`: `_slots`, `_index`, `_chains`, `_nextSlot`, `_count`
- `OrderedDictionary`: `_slotKeys`, `_slotValues`, `_index`, `_chains`,
  `_nextSlot`, `_count`

Karşı örnek: `PriorityQueue` — `elements`, `priorities`, `size`, `comparer`
dördü de private. F.28'de yazılırken doğru yapılmış; bu faz için kalıp kaynağı.
`ArrayList`/`LinkedList`/`Stack`/`Queue` protected taşıyor (public yok).

## Fazın açacağı karar soruları

1. **protected mı private mı?** `_comparer` protected (alt sınıf senaryosu yok,
   `final` sınıflar) — madde 2.12 null-temsil deseni protected varsayıyor
   olabilir; kontrol edilmeli.
2. **`_count` ne olacak?** Sayım için motor durumu tek kaynak; public `_count`
   hem invariant kırar hem `count()` ile ayrışabilir.
3. **Test göçü.** Mevcut testler bu property'lere doğrudan yazıyor olabilir —
   kör daraltma kırmızı kapı üretir. Önce `grep` ile test tarafı sayılmalı,
   sonra hangi testin neden yazdığı belirlenmeli (motor birim testi mi, yoksa
   yanlışlıkla iç yapıya yaslanan davranış testi mi).
4. **PHPDoc.** Private yapılınca PHPStan `unused` / `writeOnly` üretebilir;
   madde 52'nin dersi (trait.unused kullanıcı kesildiğinde ortaya çıkar).

## Keşif (19.12.2026, reflection + grep + PHP 8.5.11 ölçümü)

Faz açıldı; kod değiştirilmedi. Üretici: `workspace/f33_probe.php` (görünürlük
envanteri + miras + trait + reflection izleri), `workspace/f33_asym_probe.php`
(asimetrik görünürlük davranışı).

### 1. Envanter doğrulandı — 20 public iç alan, 6 sınıfta

SortedSet 1 (`_items`), SortedDictionary 2 (`_keys`, `_values`), Dictionary 3
(`_data`, `_chains`, `_count`), HashSet 3 (`_data`, `_chains`, `_count`),
OrderedSet 5 (`_slots`, `_index`, `_chains`, `_nextSlot`, `_count`),
OrderedDictionary 6 (`_slotKeys`, `_slotValues`, `_index`, `_chains`,
`_nextSlot`, `_count`). Faz dosyasındaki 18.12 envanteri birebir doğru.

Ayrıca protected: `_comparer` (6 sınıfta) + HashSet'ta `_hasNullSlot`.
PriorityQueue'da public YOK (4 alan private) — kalıp kaynağı teyit edildi.
ArrayList/LinkedList/Stack/Queue'da public YOK (protected).

### 2. Miras ve trait: iki değişmez çıktı

- Bu 6 sınıftan HİÇBİRİ başka bir Gek sınıfının ebeveyni değil (runtime
  `get_parent_class` taraması) ve src+tests'de `extends <bu 6'dan biri>`
  eşi YOK. Yani `protected` ile `private` arasındaki tek fark, OLAMAYACAK bir
  alt sınıfa kapı açmamak.
- Bu 6 sınıftan hiçbiri trait KULLANMIYOR. Trait kaynaklı alan erişimi riski
  sıfır (madde 52'nin `trait.unused` endişesi bu faz için konusuz).
- Altı sınıf da `final` DEĞİL. Karşılaştırma: LinkedList F.21'de `final`
  yapılmıştı ve gerekçesi tam olarak bu — "bağlantı invariant'ı subclass'ta
  savunulamaz" (DECISIONS 7.1). `final` kararı bu fazın kapsamı DIŞINDA,
  ayrı karar olarak soruldu.

### 3. src'deki çapraz-nesne erişimi: 40 yer, tamama aynı sınıf içinde

`constructFrom(self $other)` (HashSet/OrderedSet/OrderedDictionary),
`equalityComparersAreEqual(self, self)`, `comparersAreEqual(self, self)`,
`intersectWithIterable` içindeki `$keepSet->_count` / `$seen->_comparer`,
`unionWith`/`exceptWith`/`intersectWith`/`symmetricExceptWith` içindeki
`$other->_items`, `isSubsetOf` ailesindeki `$other->_count`.

SONUÇ: hiçbiri FARKLI sınıf değil. PHP'de `private` alan, aynı sınıfın başka
örneğinden serbestçe okunur/yazılır — yani `private`a daraltma bu 40 erişimin
HIÇBİRİNİ kırmaz. Bu, "private motoru bozar" endişesini ölçüyle iptal eder.

### 4. tests'deki dış erişim: TEK dosya, 17 yer, hepsi OKUMA

`tests/Regression/DictionaryCollisionRegressionTest.php` — `$d->_data`,
`$d->_chains` okuyor (bucket sayısı, ChainSentinel varlığı, settleChain'in
hızlı yola dönüşü). Bu testin iç yapıya bakması KAZA DEĞİL: gerçek hash 100k'da
0 çakışma ürettiği için çakışma katmanının dışa-davranışı tek başına
gözlemlenemiyor; test zayıf-hash enjeksiyonuyla motorun iç temsilini
doğruluyor. Yani "yanlışlıkla iç yapıya yaslanan davranış testi" değil,
meşru motor birim testi.

YAZMA testi YOK (hiçbir test `$d->_data = ...` yapmıyor). Bug 13'ün
`$s->_items=['zzz','aaa']` hasarı bir testte değil, 18.12 denetiminde
elle ölçülmüştü.

Reflection kullanan 5 test dosyası `_comparer` okuyor
(`new ReflectionProperty(X::class, '_comparer')->getValue($x)`):
SortedSetTest, OrderedSetTest, SortedDictionaryTest, OrderedDictionaryTest,
CountChannelTest. Reflection görünürlükten bağımsız — bu testler daraltmadan
ETKİLENMEZ.

### 5. Ölçülen üç tedavi adayı (PHP 8.5.11, f33_asym_probe.php)

- `private`: dışarıdan okuma Error, dışarıdan yazma Error. Motor korunuyor.
  Aynı sınıfın başka örneğinden erişim serbest.
- `protected`: dışarıdan okuma/yazma Error. Alt sınıfa açık.
- `public private(set)`: okuma SERBEST, doğrudan yazma Error
  (`Cannot modify private(set) property ... from global scope`), ve kritik
  olanı — DOLAYLI yazma da Error (`Cannot indirectly modify ... from global
  scope`, yani `$a->items[0]='HACK'` de kesiliyor). Sınıf içi yazma serbest.

Yani asimetrik görünürlük yazma saldırısını tam kesiyor; ama iç temsili
keşfedilebilir kılmaya devam ediyor (`_items` public yüzeyde duruyor, `_`
öneki "özel" taklidi yapıyor). DECISIONS 4.1 "iç yapı sızıntısı" diyor —
sızıntının ikinci ayağı (ifşa) bu seçenekte kalıyor.

### 6. Kapı maliyeti tahmini

`private` daraltması: src'de 0 kırılma (madde 3), tests'de 1 dosyada 17 okuma
kırılır → reflection'a taşınır. `public private(set)`: 0 kırılma.
PHPStan `unused private property` üretmez (alanların tamamı okunuyor) ama
level 6 + ignore'suz koşu kanıtı her sınıfta ayrıca görülecek.

## Kural

Kör görünürlük daraltması YASAK (DEVELOPMENT_GUIDELINES §1). Sıra: önce test
tarafı taraması + dry-run raporu, sonra tip bazında daraltma, her adımda üçlü
kapı. Bir sınıf = bir commit.

## Kapı

Üçlü kapı + intl'siz phpunit (yüzey intl kapısına dokunmuyor ama Sorted*
varsayılanı invariant comparer; intl'siz koşuda `NotSupportedException`
üretmeyen bir yol olmalı — F.30 yüzey haritasına bakılacak).
