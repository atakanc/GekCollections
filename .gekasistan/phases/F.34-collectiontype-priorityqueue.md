# F.34 — CollectionType'a PriorityQueue case'i

Durum: KAPALI (19.12.2026 — KARAR: RED, `PriorityQueue` `CollectionType`'a
case OLARAK EKLENMEDİ). Kod değişmedi; kapanış doküman-only (DECISIONS 2.17
REVİZYON + 1.9 çapraz atıf). Kaynak: DECISIONS 2.17 (terminal dönüş yüzeyi) +
1.9 (PQ-K1..K8) + F.28 kapanış eksiği. 18.12'nin "EKLENECEK" kararı ölçümle
geri alındı — üç engel, ikisi `toCollection`'ın çalışan sözleşmesini bozuyor
(aşağıda §Keşif 1-3). Kullanıcı kararı 19.12.2026: callable-opsiyonlu (a)
seçeneği de değerlendirildi ve reddedildi; gerekçe §Keşif 5 son paragraf.

## Sorun

`CollectionType` backed enum 10 case taşıyor: ArrayList, LinkedList, Stack,
Queue, HashSet, OrderedSet, SortedSet, Dictionary, OrderedDictionary,
SortedDictionary. `PriorityQueue` case DEĞİL.

Sonuç: F.28 ile kütüphaneye giren bir tip, F.25'te kurulan terminal dönüş
yüzeyinin dışında. `$enum->toCollection(CollectionType::???)` ile PQ üretilemiyor
— kullanıcının geçiş yolu `new PriorityQueue($enum)`.

Bu bir tutarsızlık, bir bug değil: F.28 kapanışında 2.17 güncellenmemiş.

## Fazın asıl işi: iki teknik karar

1. **Dönüş tipi.** `toCollection()` imzası `CollectionInterface` döndürüyor.
   PQ `CollectionInterface`'i bilinçli olarak UYGULAMIYOR (PQ-K2 — .NET
   paritesi: orada da `ICollection`/`IEnumerable` değil; `add(mixed)` öncelik
   kuyruğunda tanımsız). Yani `CollectionType::PriorityQueue` eklenirse
   `toCollection`'ın dönüş sözleşmesi ya `CollectionInterface|PriorityQueue`
   olacak ya da conditional `@return` dışında bir kapı gerekecek.
2. **`$options` sözleşmesi.** 2.17'nin options anahtarları tipe göre beyan
   ediliyor. PQ için anlamlı options ne? Kapasite yok (2.26 capacity'yi
   kaldırdı), comparer ctor'da (PQ-K1) — `toCollection` comparer taşıyamıyor.
   Options'ı boş küme ilan etmek de bir karar.

## Emsal

`PriorityQueue` arayüz hiyerarşisinde `CollectionInterface` dışı olan tek tip.
Kütüphanede "CollectionInterface uygulamayan ama CollectionType'ta olan" bir
case, enum'un kendi sözleşmesini zayıflatır: enum adı "collection türü".

Üç seçenek: (a) case ekle + dönüş tipini genişlet, (b) case ekle + PQ'yu özel
dal olarak belge, (c) case EKLEME ve 2.17'ye "PQ kapsam dışı" kararını yaz.
(c) de geçerli bir yanıttır — önemli olan sessiz kalmamak.

## Kapı

Üçlü kapı + intl'siz phpunit: PQ'nun varsayılan comparer'ı ICU invariant
(F.30 yüzey haritası), yani `toCollection(PQ)` intl'siz ortamda
`NotSupportedException` üretirse bu davranış dokümante edilmeli.

## Kural

Kod yazmadan önce DECISIONS 2.17 ve 1.9 okunur; karar değişirse 2.17'ye REVİZYON
notu düşülür (madde kartı tavanı: 15 satır, fazlası bu dosyada kalır).

## Keşif (19.12.2026, reflection + çalıştırma; kod değişmedi)

Üretici: `workspace/f34_probe.php`. Faz dosyası iki teknik soru sayıyordu;
ölçüm ÜÇÜNCÜ ve en ağır sorunu ortaya çıkardı. Sıra en kritikten az
kritiğe.

### 1. Eleman tipi sözleşmesi PQ'da tutmuyor — fazın saymadığı sorun

Mevcut 10 case'ın TAMAMINDA akışın eleman tipi çıktıya birebir taşınıyor
(ölçüm 1: `['c','a','b']` → her tipte elemanlar `c,a,b`, yalnız sıra
farkı). Yani `toCollection` sözleşmesi: tipi dönüştür, ELEMANA DOKUNMA.

`PriorityQueue` ctor'u `iterable<array{0: TValue, 1: TPriority}>` bekliyor
(pair). Ölçüm 2a: düz değer akışı verildiğinde ctor
`InvalidArgumentException: PriorityQueue expects [element, priority] pairs`
fırlatıyor. Ölçüm 5: akış pair içerirse kabul ediyor, ama o zaman
`Enumerable<TValue>` → `PriorityQueue<T,P>` dönüşümünde akışın TValue'si
`array{0,1}` olmak zorunda — yani `toCollection(PQ)` çağrısı, çağıranın
akışının eleman tipini ZORLA değiştirir.

Sonuç: PQ'yu case yapmak `toCollection`'ın on case'te birden çalışan
eleman-tipi sözleşmesini istisnalı hale getirir. Bu, dönüş tipi sorunundan
(madde 2) önce gelen birincil engel.

### 2. Dönüş tipi: imza genişlemesi BC-DEĞİL

Ölçüm 3: PQ `CollectionInterface` uygulamıyor (PQ-K2 bilinçli — .NET
paritesi). Uyguladıkları: `PriorityQueueInterface`, `IteratorAggregate`,
`JsonSerializable`, `AsEnumerableInterface`, `Countable`.

`toCollection` arayüz imzası `: CollectionInterface` döndürüyor. PQ eklemek
için imza `CollectionInterface|PriorityQueue` olmak zorunda. Dönüş tipini
GENİŞLETMEK geriye dönük uyumlu DEĞİL: `CollectionInterface $c =
$e->toCollection(...)` yazan mevcut çağıran, PQ dalında runtime TypeError
alır. Yayından sonra bu bir major kırılma; yayından ÖNCE verilmesi gereken
karar tam olarak bu. (F.33 sıra ilkesiyle aynı gerekçe.)

### 3. options matrisi: "yalnız Sorted*" sözleşmesi

Ölçüm 4: `acceptsComparer()` bugün yalnız SortedSet + SortedDictionary'de
true; `CollectionType.php:14` docblock'u ve README'nin options tablosu
"comparer → yalnız Sorted* tipleri" diyor. Oysa PQ ctor'u comparer ALIYOR
(PQ-K1). Case eklenirse iki seçenek, ikisi de sözleşme değişikliği:
- PQ'yu `acceptsComparer`a dahil et → "yalnız Sorted*" cümlesi yalan olur,
  README + enum docblock + `testOptionCapabilityFlags` matrisi güncellenir.
- PQ'yu hariç tut → `toCollection(PQ)` yalnız varsayılan invariant ile
  üretebilir; F.30 yüzey haritasına göre invariant ICU ister, yani
  intl'siz makinede `toCollection(PQ)` `NotSupportedException` atar.
  Kullanıcının `new PriorityQueue($e, Comparer::ordinal())` geçiş yolu
  ise çalışmaya devam eder — terminal yüzey, doğrudan ctor'dan KÖTÜ.

### 4. Etki yüzeyi (kaç yer değişir)

- `CollectionType`: 1 case + iki matris metodu + enum docblock'u.
- `EnumerableInterface::toCollection`: imza dönüş tipi + conditional return
  11. dal + docblock options cümlesi.
- `Enumerable::toCollection` gövdesi: match dalı + options doğrulaması.
- `ToCollectionTest`: `testCollectionTypeHasExactlyTenCases` (10 → 11),
  `testOptionCapabilityFlags` matrisi, `testComparerOnNonComparerTypeThrows
  ` ve `testEqualityComparerOnNonHashTypeThrows` dataProvider'ları,
  `testToCollectionProducesExactConcreteType` matrisi, imza kilidi
  `testToCollectionSignatureLock`, `testTerminalSurfaceLocks`.
- FlowProbes: 3 toCollection muhafızı var (`ghostToCollectionArrayList
  `, `ghostToCollectionStack`, `ghostToCollectionLinkedList`); yeni dal
  için 11. etiket gerekir — etiket benzersizlik kuralı (2.17 uygulama
  notu: alt-dize olmasın).
- README options tablosu (satır 223-235) + "ten collection types" cümlesi.

### 5. Seçeneklerin yeniden değerlendirilmesi

Faz dosyasının (a)/(b)/(c) üçlüsü, keşiften sonra farklı görünüyor:
- (a) case ekle + dönüş tipini genişlet: 2. maddedeki BC sorununu kabul
  eder, 1. maddedeki eleman-tipi istisnasını da sözleşmeye yazar.
- (b) case ekle + özel dal olarak belge: (a) ile aynı imza değişikliği,
  farkı yok — "belgelemek" tipi değiştirmez.
- (c) case EKLEME + 2.17'ye kapsam-dışı kararı yaz: 1 ve 2'nin maliyetini
  sıfırlar. Kayıp: `$e->toCollection(PQ)` yok; geçiş yolu
  `new PriorityQueue($e, $comparer)` — ölçümde çalışıyor, üstelik
  comparer taşıdığı için (3)'ün ikinci şıkkından İŞLEVSEL OLARAK ÜSTÜN.

Keşfin önerisi (karar kullanıcıda): (c). Gerekçe tek cümle: PQ'yu case
yapmanın bedeli iki sözleşme bozulması (eleman tipi + BC dönüş tipi),
kazancı ise mevcut doğrudan ctor yolundan DAHA AZ yetenek (comparer
options'tan taşınamıyor ya da intl zorunlu oluyor).

Karar uygulanırsa faz KAPANIŞ İŞİ doküman-only: DECISIONS 2.17'ye REVİZYON
notu (PQ kapsam dışı + gerekçe), 1.9'a çapraz atıf, bu dosyanın Durum
satırı. Kod değişmez, kapı koşusu gerekmez (yalnız doküman).

Karar (a) uygulanırsa fazın kapısı: üçlü kapı + intl'siz phpunit +
yeni flow muhafızı + `ToCollectionTest` göçü. İlk adım olarak intl'siz
koşu ZORUNLU (madde 104 — F.33'te tam buraya çarptık: PQ'nun varsayılanı
invariant, intl'siz ortamda ctor patlıyor).