# GekCollections — Tasarım Kararları

Güncelleme: 23.12.2026 (4.9 UYGULAMA DURUMU REVİZYONU — F.32 KAPALI, `src/` 130/130
strict_types, §9.16 atfı geçersiz, dış-yüzey BC-break düzeltmesi; önceki:
19.12.2026 (4.14 iç yapı görünürlüğü + 4.13 atıf REVİZYONU + 2.17 F.34 REVİZYONU (PQ kapsam dışı) + 1.9 çapraz atıf; oturum 5: 4.13 ReadOnly RED eklendi, 2.17 PQ kararı F.34'e bağlandı, §6→ERRORS BÖLÜM B, §8 kaldırıldı, §9-§10 donduruldu, etiket sistemi KARAR/İPTAL/ÖNERİ; önceki: dokümantasyon tutarlılık denetimi: F.28-F.30 sonrasi yuzey/
dağılım düzeltmeleri + dosya tasındı; önceki: 25.10.2026 — 4.12 M6: Faz A fabrika modeli UYGULANDI `6a31299` + Faz B hiz paritesi OLULDU (ölçüm, commit yok); önceki: 24.10 F.21-4 HashSet `c0eb345` 2.24, F.21-3 Dictionary `e05eea8` 2.23, F.21-2 LinkedList `1506e69`)
Referans rehberi: `C:\gekasistan\workspace\php-collection-guide.md` (genel PHP
bilgisi; repo dışı, makineye özgü).
Bu dosya: proje kararları ve açık maddeler. Kod okumadan önce buradan devam et.

KONUM (18.12.2026): `C:\gekasistan\workspace\DECISIONS.md`'den
`C:\works\Projeler\GekCollections\.gekasistan\DECISIONS.md`'e taşındı
(bayt-birebir kopya, md5 `ab531199847bfb979e91b47fc1a1e9fc`; eski yol geçersiz).
`.gekasistan/` gitignore'dadır: dosya repoya ve dağıtıma girmez, yalnız
geliştirme makinesinde yaşar. Kök README'deki "DECISIONS madde X" atıfları
bu yüzden klonlayana bir şey ifade etmez — kullanıcıya dönük gerekçe README'de
ayrıca yazılır.

ARŞİF NOTU (18.12.2026): Maddelerde geçen `workspace/*.php` probe'larının ve
`*.bak-*` yedeklerinin büyük çoğunluğu artık mevcut değil (oturum sonlarında
silinmişler). Kanıt DEĞERİ burada yazılı sayılar ve faz dosyalarıdır; probe'un
kendisi değildir. Bir maddeyi yeniden doğrulamak için probe'u yeniden yazmak
gerekir — eski çıktıları bulunabilir varsayma.

Durum etiketleri (18.12.2026 REVİZYONU — 62 maddenin 52'si KESİN taşıyordu;
ayrıştırma gücü kalmamıştı. KESİN / UYGULANDI / KAPANDI üçlüsü tek KARAR
etiketinde birleşti; uygulama durumu zaten commit hash'i ile ölçülüyor — hash
varsa uygulanmış ve üçlü kapı yeşildir):
- KARAR: kesinleşmiş karar. Parantezde commit hash'i varsa kodda uygulanmış;
  hash yoksa uygulanmayı bekliyor (hangi fazda olduğu madde gövdesinde yazar).
- İPTAL: karar geri alındı; metin referans olarak duruyor, yerine geçen madde
  parantezde belirtilir.
- ÖNERİ: gerekçeli tavsiye, karar değil.
- AÇIK: tartışılacak. Madde başlığında değil, §9 "Açık kalanlar" listesinde
  tutulur.

YAZIM KURALI (18.12.2026, madde kartı tavanı): yeni bir madde eklerken başlık
+ gövde EN FAZLA 15 satır olur. Fazlası o kararın doğduğu `phases/F.<num>`
dosyasına yazılır, maddeye tek cümlelik özet + faz atfı kalır. Gerekçe: §2
(Karşılaştırma mimarisi) tek başına 1179 satır — dosyanın %59'u, 29 madde.
Büyümenin tek nedeni her bilginin "zaten her şeyi anlatan" bu dosyaya
yazılmak zorunda kalmasıydı. Eski maddeler bu tavandan MUAF (geriye dönük
taşıma yok); kural 18.12.2026'dan sonra yazılanlar için geçerli.

Kullanımdan kalkanlar: KESİN, UYGULANDI, KAPANDI, BUG (bug kaydı artık
`ERRORS.md` BÖLÜM B'de; §6 18.12.2026'da oraya taşındı;
KESIN/GEÇERSİZ/TARİHSEL başlık etiketi olarak hiç kullanılmamıştı).
[DÜZELTİLDİ 17.10.2026: KAPANDI ve ÖNERİ etiketleri dokümanda fiilen kullanılıyor ama listede yoktu]

---

## 1. Kapsam ve tip envanteri

### 1.1 Spl/ klasörü tamamen kaldırılıyor — KARAR (uygulandı F.19-0, `a240078`; 18.10.2026)

Sekiz sınıf: DoublyLinkedList, FixedArray, MaxHeap, MinHeap, ObjectStorage, PriorityQueue, Queue, Stack.

Gerekçe:
- CollectionInterface ve karşılaştırma arayüzlerini uygulamıyorlar; namespace'in taşıdığı sözleşme vaadini tutmuyorlar.
- Tek işlevleri asEnumerable() köprüsü; stateless kararıyla bu köprü tek satıra iniyor, sınıfı gereksiz kılıyor.
- Kullanıcı zaten Enumerable::wrap($splNesnesi) kullanabilir; kendi tipini AsEnumerableInterface ile kütüphaneye dahil edebilir.
- Gösterge: DoublyLinkedList::count() yalnızca parent::count() çağırıyor — sınıfın ne için var olduğu belli değil.

Yapılacak:
- src/ içinde kendi wrapper'larına referans taraması (özellikle ObjectStorageSet ve FixedArrayList — native \SplObjectStorage / \SplFixedArray kullandıklarını doğrula).
- tests/Spl/ ve tests/Regression/SplWrapperRegressionTest.php silinecek.
- README'ye gerekçe paragrafı: SPL sınıfları koleksiyon değildir; LINQ için Enumerable::wrap() kullanın, kendi tipiniz için AsEnumerableInterface uygulayın.

Kazanç: Stack/Queue ve FixedArray isim çakışmaları kendiliğinden çözülüyor.

### 1.2 LinkedList kalıyor — KARAR

Üç soruluk eleme testinin üçünde de native karşılıksız:
- Node API'si tam ve .NET ile birebir: getFirst, getLast, addFirst, addLast, addBefore, addAfter, addFirstNode, addLastNode, addBeforeNode, addAfterNode, find, findLast, removeNode, removeFirst, removeLast.
- ListInterface bilinçli olarak taşımıyor (Liskov doğru çözülmüş; .NET LinkedList'in IList uygulamamasıyla aynı). offsetGet/insert/removeAt/indexOf yok.
- O(1) prepend ve node-referanslı O(1) silme native array'de yapısal olarak yok.

Bağlı iş: LinkedListNode sıcak yolunun yeniden yazılması — madde 9.1.

### 1.3 Dictionary + OrderedDictionary ikisi de kalıyor — KARAR

- Dictionary = HashMap (iterasyon sırası garanti edilmez).
- OrderedDictionary = LinkedHashMap (ekleme sırası).
- Fark README'de karşılaştırma tablosuyla açıklanacak; sınıf docblock'larının ilk satırı sıra garantisini söyleyecek.
- Aynı karar HashSet / OrderedSet çifti için de geçerli sayılacak.

OrderedDictionary doğrulanan özellikleri:
- Storage: _slotKeys + _slotValues + _index (hash→slot) + _chains (çakışma zinciri). Object/float anahtar ve özel EqualityComparer destekli.
- K-8 kararı isabetli: ordinal (index) API ailesi bilinçli port edilmiyor — slot motorunda O(n).
- offsetGet(null) → null (ArrayList'teki Yol B'den farklı; dokümante edilecek, bkz. madde 10.4).

### 1.4 Doğrudan dönüş metotları meşru — KARAR (kural esnetildi)

toArrayList, toList gibi doğrudan dönüş metotları koleksiyon üzerinde kalabilir.
[NOT 18.12.2026: Eski örnek listesindeki `toSplFixedArray`, madde 2.19 ile
KALDIRILDI — örnek oradan silindi, kuralın kendisi değişmedi.]

Yeni kural: dönüşüm metotları hedef tipi üretir, sorgu yapamaz.
Eski kural ("dönüşümler yalnızca asEnumerable() zincirinde yaşar") iptal.
Gerekçe: toList() zincir kurmaktan kısa ve hızlı; iki kanıt (LinkedList.toArrayList, OrderedDictionary.toList) kuralın yanlış olduğunu gösterdi.

> [NOT 27.10.2026 — F.25/2.17 REVİZYON: kanıtlardan `LinkedList.toArrayList`
> somut yüzeyden SİLİNİYOR (terminal dönüş yüzeyi Enumerable'da toplanıyor —
> toCollection + CollectionType, F.25 25-A/B). Kanıtın RUHU yaşıyor: doğrudan
> dönüşüm meşru, kullanıcının yolu `new ArrayList($linkedList)` (ctor iterable
> alır, zincir maliyeti yok). `OrderedDictionary.toList` kanıtı duruyor —
> `DictionaryInterface::toList()` KALIYOR.]
### 1.5 Kalan tip elemesi — KARAR (altı tip de kalıyor, envanter kapandı) [GÜNCEL: envanter 11 tip — madde 1.9 F.28]

[REVİZYON 21.10.2026: Bu kapanıştan SONRA iki tip elendi — FixedArrayList ve
ObjectStorageSet (madde 2.19, F.20; probe kanıtı: FAL kaydırmada ArrayList'in
19-35× gerisinde, OSS remove/intersect'te HashSet'in 167×/21× gerisinde +
canlı == bug'ı). Envanter: 12 → 10 koleksiyon. Kalan dört tip (SortedSet,
SortedDictionary, Stack, Queue) için kapanış hâlâ geçerli.
[REVİZYON 18.12.2026: F.28 ile `PriorityQueue` eklendi → envanter 10 → 11.
Kodda `CollectionInterface` somut uygulayıcısı 10 tip; `PriorityQueue` arayüzü
bilinçli olarak UYGULAMAZ (PQ-K2), bu yüzden 10 + 1 = 11. `AsEnumerableInterface`
somut uygulayıcısı 13 (11 koleksiyon + `Grouping` + `RangeIterator`).]

Uc soruluk eleme testi calistirilarak dogrulandi (reflection + calistirma):
- SortedSet: compare()=7, equals()=0, getHashCode()=0 -> esitligin compare()==0'dan turettigi DOGRULANDI.
  binarySearch=1, array_splice=3 -> sirali dizi + ikili arama, dogru implementasyon.
- SortedDictionary: compare()=3, equals()=0, binarySearch=2, array_splice=5 -> iki paralel sirali dizi.
- FixedArrayList: $splFixedArray private storage, capacity 27 yerde -> composition deseni DOGRU.
- ObjectStorageSet: SplObjectStorage 25 yerde -> identity kume native'de yok.
- Stack: contains var ve ctor comparer'ini gercekten kullaniyor (case-insensitive test: true).
  [NOT 18.10.2026: comparer parametresi madde 2.10 ile kalkiyor; contains default esitlik kullanacak.
  Testin sonucu tipin kalmasini etkilemiyor — contains'in kendisi kalici.]
- Queue: kalıyor ama 1.6'daki hizalama sartıyla.

Sonuc: 12 koleksiyon + Enumerable + iterator'lari. Bundan sonrasi eleme degil, tutarlilik.

### 1.6 SPL ilkesi — KARAR

[UYGULANDI 18.10.2026: F.19-0/1/2 sonrası src/'de SPL'den miras alan HİÇBİR
sinif kalmadi — ObjectStorageSet ve Queue composition'a gecti, Spl/ silindi.
Ilke artik kodda fiilen gecerli; FixedArrayList zaten composition'daydi.]

Kural: SPL sinifi MIRAS ALINMAZ. SPL, private storage olarak kullanilabilir.

Bu tek cumle ilerideki her benzer tartismayi kapatir:
- Spl/ klasoru kalkti -> Gek\Collections\Spl\Stack bir PUBLIC SPL API'siydi, sozlesme tasimiyordu.
- FixedArrayList kaliyordu -> $splFixedArray PRIVATE storage, public API tamamen ListInterface.
- ObjectStorageSet composition'a geciyordu -> storage SPL kalir, miras gider.
- Queue composition'a geciyor -> extends SplQueue birakiyor.

[NOT 18.12.2026: Yukaridaki ornek listesi 18.10.2026 anlıktır. FixedArrayList ve
ObjectStorageSet F.20 ile kaldirildi (madde 2.19) — orneklerin KURALI gecerli,
tip adlari arsiv.]

Yani "SPL'ye bulasmamak" degil, "SPL'i miras almamak." Kompozisyon serbest, inheritance yasak.

### 1.7 ObjectStorageSet composition'a geciyor — KARAR (uygulandı F.19-1, `d44016f`)

[GECERSIZ OLDU 21.10.2026: Tip tamamen kaldirildi (madde 2.19, F.20).
Buradaki "id-array'e gecme, C'den yavas olur" uyarisi kismen hakli cikti:
id-array remove'da SPL'nin ~960 katindan fazla hizli (mikro-probe 21.10:
saf SPL offsetUnset 3184 ms vs id-array 3,3 ms); add/contains'de SPL onunde
idi (28-22 ns/op vs ~190 ns/op). Tip kaldirmada karar kılındı.]

[UYGULAMA NOTU 18.10.2026: "attach/detach mekanizmasi kullanilmaya devam
etmeli" ifadesi MEKANIZMA icin yazilmisti; PHP 8.5'te attach()/detach()
DEPRECATED → koda offsetSet()/offsetUnset() ile uygulandi (O(1) aynen
korundu). Ayrca: getIterator() generator veriyor (ham storage disa sizmiyor),
intersectWith iki fazli (canli iterator mutasyonu), symmetricExceptWith
kendisiyle kisayolu. +7 test.]

Mevcut: extends SplObjectStorage. Miras yoluyla gelen alti arayuzun dordu kural ihlali:
- Serializable (madde 3.1 kaldiriliyor, mirasla geri geliyordu)
- Iterator (madde 4.1 "Iterator implement edilmiyor")
- SeekableIterator (ayni kategori, gereksiz yuzey)
- ArrayAccess (identity-set'e indeks erisimi semantik olarak anlamsiz)

Hedef:
    final class ObjectStorageSet implements
        SetInterface, Countable, IteratorAggregate,
        AsEnumerableInterface, JsonSerializable
    {
        private \SplObjectStorage $storage;
    }

UYARI: Composition'a gecerken SplObjectStorage'un attach/detach + data mekanizmasi KULLANILMAYA
DEVAM ETMELI. contains icin offsetExists($obj) O(1) kalmali. Kendi spl_object_id anahtarli array'ine
gecme — ayni seyi PHP'de yeniden yazmis olursun, C implementasyonundan yavas olur.
Storage SPL kalsin, sadece miras kesilsin.

### 1.8 Queue Stack ile hizalaniyor — KARAR (uygulandı F.19-2, `0b994a5`)

[UYGULAMA NOTU 18.10.2026: Motor = protected array + head index + tembel
sikistirma (head>=64 && head*2>=n). dequeue O(1) amortize DOGRULANDI:
native \SplQueue A/B'si enqueue 1.3x / dequeue 2.1x (Win, n=100k, medyan 5)
— kullanici katmani dispatch tabani, kabul edildi. QueueInterface artik
CollectionInterface'ten turer; add/addRange/contains/remove + JsonSerializable
geldi, ArrayAccess/Iterator mirasi ve ctor comparer/getComparer kalkti
(madde 2.10'un Queue ayagi). clear() O(1). +12 test. Kalan ihlal: yok.]

Mevcut tutarsizlik (ayni dizinde iki farkli mimari):
                Stack                    Queue
storage         protected array          extends SplQueue
CollectionInt   UYGULUYOR                uygulamıyor
iterasyon       IteratorAggregate        Iterator  <-- 4.1 ihlali
JsonSerializ    var                      YOK       <-- 4.1 ihlali
ArrayAccess     yok                      VAR       <-- kuyruga indeks erisimi anlamsiz
count()         normal                   override (parent::count())

Karar: Queue kendi storage'ina geciyor (protected array + head index).
Kazanc: dort ihlal birden kapanir, dequeue O(1) kalir, ArrayAccess duser, JsonSerializable eklenir.
Bedel: ~40 satir kod.

Alternatif (Stack'i SplStack'a tasımak) REDDEDILDI: Stack CollectionInterface uyguluyor ve contains
comparer kullaniyor; SPL'e gecmek bu yuzeyi bozar.
[NOT 18.10.2026: comparer ayaği madde 2.10 ile kalkti; red gerekcesinin CollectionInterface ayağı gecerli.]

KAPANDI ALT MADDE: Stack ve Queue CollectionInterface UYGULUYOR.

Karar gerekcesi: "CollectionInterface uygulamayan koleksiyon kalmasin." Bu bir tutarllik susi degil,
somut yetenek: function process(CollectionInterface $c) yazabilen kullanici, tip secimini cagiran
tarafa birakabiliyor. Onceki "hayir" onerisi (kisitli erisim safligi) geri alindi: saffik dokumanla
korunur, kaybedilen yetenek kodla geri gelmez.

add eslemesi: Stack.push, Queue.enqueue. Ikisi de "yeni eleman koleksiyona katilir" — zorlama degil.

Queue'ya eklenecek metotlar: add, addRange, contains, remove. (count, clear, toArray, asEnumerable
zaten var; getComparer madde 2.12 ile KALKIYOR. Stack'te eksik yok; Stack'in ctor comparer parametresi
ve getComparer'i madde 2.10/2.12 ile kalkiyor.)

remove semantigi — TANIMLI KURAL:
"remove, koleksiyonun KENDI ERISIM SIRASI YONUNDE ilk esleseni bulur, onu cikarir ve kalanlarin
sirasini korur. Stack icin tepeden, Queue icin on taraftan (dequeue tarafi) arama."
Bu kural pop/dequeue ile ayni yonu kullaniyor ve ListInterface::remove ile hizali. Bir kere yazildi mi
tum kisitli tiplere genellenebilir.

Parite durumu (durust olmasi gereken nokta):
- Stack<T>.Contains ve Queue<T>.Contains .NET'te VAR ve O(n) -> contains icin parite korunuyor.
- Stack<T>.Remove ve Queue<T>.Remove .NET'te YOK -> remove, CollectionInterface'i karsilamak icin
  verilmis bir genislemedir. Dokumana yazilmazsa ".NET'te yok, neden sende var" issue'su acilir ve
  hakli olurlar (madde 10.23).

Madde 1.8 ile birlesiyor: Queue zaten kendi storage'ina geciyor. Dort ihlal + bu dort metod tek refactor.

### 1.9 Heap / PriorityQueue — KARAR (F.28, 11.12.2026, commit `6668032`) — [AÇILIŞTA "V1.1 ADAYI (bilinçli erteleme)" idi; erteleme 11.12.2026'da kalktı, v1.0 kapsamına alındı. Aşağıdaki erteleme gerekçesi ve REVİZYON notu arşivdir.]

Spl/ kaldirilirken bu yetenek FARK EDILEMEDEN kayboldu: Spl/MaxHeap, Spl/MinHeap, Spl/PriorityQueue
gitti ve yerini alan bir tip yok. Bu bir eleme karari DEGIL — sorgulanmadi, sadece dusunulmedi.

Neden gercek bir bosluk:
- SortedSet heap DEGIL. min()/max() icin ikisi de O(1) verir ama heap'in asil kullanim alani baska:
  oncelik kuyrugu, top-K, Dijkstra, event scheduling, bir akistan en buyuk K elemani O(n log K) ile
cikarmak. SortedSet bunu O(n log n) ve tum ara sonuclari bellekte tutarak yapar.
- .NET bu boslugu gec fark edip 6.0'da kapatti (PriorityQueue<TElement,TPriority>). Yani "yirmi yildir
  kimse sormadi" denen bir tip degil.

Kendi has maliyeti — 1.6 ilkesiyle celisir:
SplHeap, SplFixedArray/SplObjectStorage/SplQueue'dan farkli olarak composition'a UYGUN DEGIL.
Ozellestirme protected function compare() override'i ile yapiliyor, yani SUBCLASS ZORUNLU. Ctor'da
closure kabul etmiyor. Uc yol ve ucu de bir sey odeyor:
1. extends SplHeap -> 1.6 ilkesinin ILK ISTISNASI olur. Dokumana "tek istisna" yazilmali.
2. Kendi heap'ini PHP'de yaz -> ilke temiz kalir, ama C implementasyonundan yavas ve ~200 satir + ciddi
   test yuku.
3. Ekleme -> yetenek kaybi, kullanicilar SplHeap'i kendi kodlarinda sarmalar.

KARAR: v1.0'a eklenmiyor. Sebep: tek basina bir faz isi (implementasyon + ComparerInterface entegrasyonu
+ DecreaseKey/IncreaseKey semantigi + testler) ve v1.0'in bitmesini geciktirir.

v1.1'de kararlastrilacak tek soru: 1.6 ilkesine istisna mi taninacak (extends SplHeap), yoksa ilke mi korunacak (saf PHP heap).

**REVİZYON (11.12.2026, F.28 açıldı — kullanıcı kararı: "v1 içinde PriorityQueue olmazsa sorun yaşarız").** Yukarıdaki üç yoldan **yol 2** seçildi ve "v1.1’de kararlaştırılacak tek soru" **kendiliğinden kalktı**: .NET’in `PriorityQueue<TElement,TPriority>` kaynağı incelendi (`System.Collections.PriorityQueue.cs`) ve .NET de **SplHeap KULLANMIYOR** — depolama düz dizi, kendi quaternary min-heap implementasyonu. Yani saf PHP heap yazmak madde 1.6’ya **istisna gerektirmez**; SPL miras alma tartışması konusuz kaldı. POC’ler (workspace/poc_priority_queue.php, workspace/poc_pq_arity.php) hem doğrulamayı (15+12 test PASS) hem performansı ölçtü: native SplPriorityQueue’ya karşı 3,7–9,4x bedel (C vs userland — emsal: Queue F.19-2’de 2,1x kabul edilmişti), karşılığında "hepsini sırala"ya karşı top-K’da **16,6x kazanç** ve Spl’de olmayan yetenekler (comparer, heapify ctor, dequeue/enqueueDequeue, try* ailesi, serialize/JSON/asEnumerable, min-heap). Arity olçümle 4 olarak sabitlendi (binary her anlamlı senaryoda kaybediyor; 8/16 yalnız build-only yükte kazanıp dequeue’u zehirliyor). Kararlar + kanıtlar: `phases/F.28-priorityqueue.md` (PQ-K1..K8).

**KAPANIŞ NOTU (F.28, 11.12.2026 — commit `6668032`, faz `phases/F.28-priorityqueue.md` KAPALI).** Madde 1.9 KAPANDI: `PriorityQueue` + `PriorityQueueInterface` kütüphaneye eklendi; erteleme kalktı, v1.0 kapsamında. **Motor:** .NET `PriorityQueue<TElement,TPriority>` kaynağının birebir portu — dizi-tabanlı quaternary (Arity=4) min-heap, MoveUp/MoveDown insertion-sort optimizasyonu (takas yerine kaydırma; düğüm yolun sonunda bir kez yazılır), Heapify O(n) toplu kurulum, `dequeueEnqueue`/`enqueueDequeue` tek sift-down (top-K'nın motoru). **1.6 ilkesine istisna GEREKMEDİ** — .NET de SplHeap kullanmıyor, saf PHP heap yazıyor; SPL'ye hiç dokunulmadı. **Kararlar PQ-K1..K8** (kullanıcı onayı 11.12): SoA iki paralel dizi / `CollectionInterface` UYGULAMAZ (K2 — .NET paritesi, `add(mixed)` anlamsız) / tek dışa aktarım sırası = dequeue sırası (K3 — .NET `UnorderedItems` alınmadı; eşit öncelikler arası sıra tanımlı değil) / varsayılan min-heap, yön comparer'dan (K5) / Arity=4 ölçümle sabitlendi (K7: binary her anlamlı senaryoda kaybediyor, 8/16 yalnız build-only kazanıp dequeue'u zehirliyor) / tek kod yolu, .NET'in Default/Custom çift kopyası taşınmadı (K8). **Kanıt:** POC-1 15 doğruluk testi PASS + POC-2 4 arity × 3 doğrulama = 12 PASS; `PriorityQueueTest` 68 test / 162 140 assertion; kapılar analyse 0 + flow 32/32 + phpunit 1859 / 321 579 (+69 test). **Bedel (dürüst kayıt):** native `\SplPriorityQueue`'a karşı 3,7× (enqueue) / 6,9× (tam tahliye) / 9,4× (karışık) — C vs userland; karşılığında "hepsini sırala"ya karşı top-K'da **16,6× kazanç** ve Spl'de olmayan yetenekler (comparer, gerçek min-heap, heapify ctor, dequeue/enqueueDequeue, try* ailesi, serialize/JSON/asEnumerable, generic tip akışı). Emsal bedel: Queue F.19-2'de SplQueue'a karşı 2,1× kabul edilmişti (madde 1.8 uygulama notu). **Kalan borç (F.29):** F.28'in kardeş taraması (hata defteri 91.3) eşitlik/hashing motorunda CANLI bug buldu — kapı `instanceof CollectionInterface` tabanlı olduğu için o arayüzü taşımayan `AsEnumerable` uygulayıcıları (`Grouping`, `RangeIterator`, `PriorityQueue`) düz-nesne yoluna düşüyor ve her örnek birbirine eşit sayılıyor. PQ'nun hatası değil, kapının hatası; `Grouping`/`RangeIterator` F.28'den beri böyle. Yayın öncesinde kapatılacak: bkz. madde 9.1d + `phases/F.29-esitlik-kapisi.md`.

**ÇAPRAZ ATIF (19.12.2026, F.34):** PQ `CollectionType`'a case OLARAK
EKLENMEDİ — `toCollection` terminal yüzeyinin dışında kalıyor; ölçüm ve
gerekçe 2.17'nin REVİZYON notunda. Geçiş yolu: `new PriorityQueue($e,
$comparer)`.

[KAPANDI — eski "Sırada" listesi; tüm maddeler kapandı, temizlik 17.10.2026]
- HashSet/OrderedSet: madde 1.3.
- Stack/Queue CollectionInterface + contains/comparer: madde 1.8 + 2.2 dipnot 1.
- FixedArrayList composition: 1.5'te doğrulandı (composition doğru).
- SortedSet/SortedDictionary compare()==0 türüğü: 1.5'te doğrulandı; getEqualityComparer() adapter: madde 2.4 KESİN.

---

## 2. Karşılaştırma mimarisi

### 2.1 EquatableInterface ve ComparableInterface ikisi de kalıyor — KARAR

Ölçülen kullanım: ComparerInterface 369, EqualityComparerInterface 228, EquatableInterface 19 (ObjectStorageSet, KeyValuePair), ComparableInterface 5 (src'de implement eden yok).

Kullanıcıların kendi Comparer / EqualityComparer / callable implementasyonlarında bu iki arayüzü kontrol edip etmemesi kullanıcının sorumluluğunda.

Dokümana eklenecek cümleler:
- "Bu arayüzler PHP'nin == veya < operatörlerini etkilemez; yalnızca Gek\Collections koleksiyonlarının eşitlik/hash kararında kullanılır."
- "Özel bir eşitlik karşılaştırıcısı sağladığınızda EquatableInterface devri sizin sorumluluğunuzdadır. DefaultEqualityComparer bu devri yapar."

### 2.2 Ctor'da tek karşılaştırıcı — KARAR (dağılım 18.10.2026'da daraltıldı, madde 2.10)

Kural: bir koleksiyon, KENDİ eşitlik/sıralama semantiğini tanımlayan TEK YAPISAL karşılaştırıcıyı ctor'da alır — ve yalnızca semantiği gerçekten yapısal olan tipler alır.

Bir koleksiyon hem eşitlik hem sıralama karşılaştırıcısı almaz. İki bağımsız karşılaştırıcı birbirinin tersine davranan iki eşitlik tanımı üretir; tutarsızlık çalışma zamanında doğrulanamaz (O(n²)).

Yapısal karşılaştırıcı dağılımı (KESİN, 18.10.2026):
- Özel EqualityComparerInterface verilebilir, verilmezse default: Dictionary, HashSet, OrderedSet, OrderedDictionary
- Özel ComparerInterface (veya callable, madde 2.11) verilebilir, verilmezse default: SortedSet, SortedDictionary
- Yalnızca default, ctor karşılaştırıcı almaz: ArrayList, LinkedList, Stack, Queue
  [REVİZYON 18.12.2026: FixedArrayList ve ObjectStorageSet F.20 ile kaldırıldı
  (madde 2.19) — iki ad dağılımdan silindi.]
- Özel ComparerInterface (veya callable, madde 2.11) verilebilir, verilmezse
  default `Comparer::invariant()`: PriorityQueue (F.28, PQ-K1 — 18.12.2026'da
  dağılıma eklendi; ctor imzası `ComparerInterface|callable|null`)

Gerekçe: yapısal karşılaştırıcı koleksiyonun kimliğini belirler (hash bucket yerleşimi, sıralı dizi invariant'ı). Kalan tüm özel karşılaştırma ihtiyaçları OPERASYONELDİR ve per-call çözülür — madde 2.10.

Dipnot 1 (İPTAL 18.10.2026 — madde 2.10 ile geçersiz): Stack ve Queue ctor'undan comparer PARAMETRESİ KALKIYOR. Önceki "comparer kalmalı" kararı, bu tiplerdeki özel eşitlik ihtiyacının asEnumerable zinciri ve per-call callable metotlarla karşılanacak olması nedeniyle geri alındı. contains artık her iki tipte default eşitlik kullanır. Madde 1.8'in geri kalanı (composition, CollectionInterface, add/contains/remove, remove yön kuralı) GEÇERLİDİR.

Dipnot 2: Kural KEY semantigi icindir. Value esitligi siralama disi bir boyuttur ve per-call
EqualityComparerInterface alabilir. Ornek: SortedDictionary->containsValue($value, ?EQ).
Bu kural ihlali degil; yazilmazsa biri "kural ihlali" diye raporlar.

### 2.3 Enumerable STATELESS — KARAR (uygulandı 24.10.2026, `d5c2fdd`, F.21-5; kapanış kararları madde 2.25)

- Enumerable ctor'undan ?EqualityComparerInterface ve ?ComparerInterface parametreleri çıkıyor.
- asEnumerable() parametresiz olacak; AsEnumerableInterface ve CollectionInterface dokümanlarındaki F.17/F.18 yorumları güncellenecek.
- Özel karşılaştırma gereken yerde per-call parametre.

[UYGULANDI 24.10.2026, `d5c2fdd`, F.21-5. Koleksiyon tarafı 18.10'da bitmişti (madde 2.10: Stack/ArrayList/FixedArrayList/LinkedList/Queue ctor comparer'i + _comparer alanı + getComparer silindi; yüzey fiilen 6 yapısal tip). Bu oturumda kalan yarısı kapandı: Enumerable'in 2 alanı + ctor/wrap parametreleri + derive() devri + 25 fallback satırı silindi; asEnumerable() parametresizleşti (12 uygulayıcı). Uygulama sırası kararı: STATELESS temizlik ÖNCE, 4.12 M6 SONRA — M6 aynı derive()/_iterable yüzeyini yeniden yazacağı için state önce sökülmeliydi (iki kez yazma + fabrika kapanışında gereksiz state riski). Kullanıcı onaylı iki ek karar madde 2.25.

ADLANDIRMA: aşağıdaki kullanım kalıbındaki getEqualityComparer() kodda YOK, gerçek ad getComparer() (madde 2.12'deki ad notu aynı geçerli).

Kullanım kalıbı:
    $eq = $set->getEqualityComparer();
    $res = $set->asEnumerable()
        ->union($other, $eq)
        ->except($third, $eq)
        ->distinct($eq)
        ->toArray();

Gerekçe: açıklık, değer semantiği (iki eşit Enumerable aynı işi yapar), Enumerable'ın koleksiyon tipinden bağımsız test edilebilirliği, kullanıcının "kütüphane bozuk" dememesi.

Maliyet analizi: 19 operatör zaten per-call comparer alıyor (distinct, distinctBy, except, exceptBy, intersect, intersectBy, union, unionBy, groupBy, join, groupJoin, containsItem, orderBy, orderByDescending, max, min, toDictionary, toHashSet, sequenceEqual). Refactor değil, mevcut durumun ilanı.

withComparer() gibi fluent kısayol YOK — state'i geri sokar.

Kararın gerekçelendirilmiş kanıtı (çalıştırıldı): SortedSet(case-insensitive) + concat([APPLE]) + distinct → "APPLE" elenmedi. Stateful taşıma olsaydı elenecekti; stateless'ta kullanıcı $eq'yi açık pass edecek.

### 2.4 SortedSet / SortedDictionary için getEqualityComparer() — KARAR (uygulandı 26.10.2026: `eab191d` F.21-8a SortedSet ilk uygulayıcı + `a2eb8a5` F.21-9a SortedDictionary ikinci uygulayıcı — MADDE KAPANDI)

Türetilmiş adapter dönecek (compare()==0 esaslı). State koleksiyonda kalır, Enumerable'a bir şey taşınmaz.

Adapter'ın getHashCodeObject() metodu NotSupportedException atacak.
Gerekçe: compare() transitiftir ama normalize edici olmak zorunda değildir; tutarlı hash üretilemez. Tembel hash koyulursa eşit nesneler farklı bucket'a düşer ve toHashSet() sessiz veri kaybeder.
Kısıt arayüze yazılacak: adapter yalnızca karşılaştırma tabanlı operatörlerde geçerli, hash tabanlılarda değil.

UYGULAMA NOTU (26.10.2026, F.21-8a, kullanıcı onayı):
- Adapter sınıfı: `ComparisonEqualityComparer` (final, src kökü) — `extends EqualityComparer`, sarmalanan `ComparerInterface` private alan.
- `equalsObjects/__invoke` → `compare() === 0`; `getHashCodeObject()` → NotSupportedException (KESİN).
- Adapter `equals()` override: aynı sınıf + sarmalanan comparer `===` (madde 2.16 CMP tarafı kimlik ilkesi; taban sınıf-eşitliği farklı comparer sarmalayan iki adapteri yanlışlıkla eşit sayardı). `getHashCode()` → `spl_object_id(comparer)` (equals'in `===` ölçüsüyle tutarlı).
- SERİLEŞTİRME: `{c: ComparerInterface}` — sarılan comparer nesne olarak taşınır; payload doğrulaması instanceof.
- Adapter property'de TUTULMAZ; `getEqualityComparer()` her çağrıda taze üretir (state koleksiyonda kalır).
- SortedDictionary ayağı UYGULANDI 26.10.2026 (F.21-9a, `a2eb8a5`): aynı kalıp — `getEqualityComparer()` her çağrıda taze adapter; hash fail-fast + adapter tazeliği testli. MADDE KAPANDI (her iki tip de uygulayıcı).
- YAN ÜRÜN (kullanıcı onaylı, 26.10): `Comparer` artık serileştirilebilir (`__serialize` = mode + culture etiketi; Collator uyanışta yeniden kurulur) — kütüphanenin kendi yüzeyi 3.9'un "özel karşılaştırıcı serileştirilebilir olmalı" şartını kendisi karşılıyor. BİLİNÇLİ KIRILMA: `invariant()` singleton kimliği round-trip'te korunmaz (hızlı yol düşer, doğruluk kalmaz); default koleksiyonlar 2.12 null-temsil sayesinde bu yoldan geçmez.

### 2.5 add / contains / remove girdi tipi — KARAR (uygulandı 19.10.2026, `6a2095d`)

Kural: bu metotlar yalnızca KeyValuePair kabul eder. Ham [k,v] array reddedilir (InvalidArgumentException).

Gerekçe — ayrıştırılamaz belirsizlik:
    $dict->addKeyValue('a', [1, 2]);   // value'su [1,2] olan girdi
    $dict->contains([1, 2]);            // pair mi value mu? ZIT cevaplar.
Ham [k,v] array'i girdiye bakarak pair'den ayırt edilemez; aynı girdi aynı metodda iki zıt sonuç üretir.
KeyValuePair sınıf olduğu için ham değerden TİP SEVİYESİNDE ayrılıyor — belirsizlik kalmıyor.

UYGULAMA KARARI (19.10.2026, kullanıcı — A1 yolu):
- Arayüz imzaları (CollectionInterface / DictionaryInterface) `mixed` KALIR.
  Neden: PHP'de alt sınıf parametre tipini daraltamaz (contravariance / LSP) —
  `add(KeyValuePair $item)` arayüzde `add(mixed $item)` varken FATAL verir.
- Tip bildirimi YALNIZCA somut sınıflarda PHPStan docblock ile daraltılır:
  `@param KeyValuePair<TKey, TValue> $item`. Set ailesine (HashSet/OrderedSet/
  SortedSet/ObjectStorageSet) dokunulmadı — oralarda `mixed` doğru (eleman
  ham değerdir, pair değil).
- Runtime: üç somut sınıfta (Dictionary / OrderedDictionary / SortedDictionary)
  add/contains/remove `instanceof KeyValuePair` kontrolü + InvalidArgumentException.

SEMANTİK KARARI (19.10.2026, kullanıcı — X yolu, Java/.NET modeli):
- `contains(KeyValuePair)` = TAM ÇİFT arar (anahtar VE değer eşleşmeli).
- `remove(KeyValuePair)` = tam çift eşleşirse siler; anahtar var ama değer
  farklıysa HİÇBİR ŞEY silmez, false döner.
- Anahtar sorgusu `containsKey()` / `removeByKey()` duruyor (2.5'in "ileri
  tarihli alternatif" olarak ertelediği Java/.NET modeli burada uygulandı).
- Eşitlik kademeleri: anahtar = koleksiyonun KENDİ comparer'i (tryGetValue);
  değer = varsayilan EqualityComparer (containsValue ile tutarli, madde 2.2
  dipnot 2 — değer eşitliği key/sıralama dışı bir boyuttur).
- Eski `contains`/`remove` alias'ları (containsKey/removeByKey'e delege)
  KALDIRILDI. Test: üç alias testi KVP + tam-çift semantiğine çevrildi;
  KVP-dışı reddi + yanlis-deger-silinmez kilidi eklendi.

Eski "İmza: add(KeyValuePair $item) — mixed DEĞİL" cümlesi A1 kararıyla
güncellendi: native imza `mixed` kalır, tip gücü docblock'tadır. Gerekçe LSP
(madde 11 hata defteri 11/35: dar tip-imza = LSP ihlali = sınıf yüklenemez).

### 2.6 KeyValuePair immutable — KARAR (uygulandı 19.10.2026, `332578e`)

[UYGULAMA NOTU 19.10.2026: `setValue`→`withValue`, `setKey`→`withKey` (ikisi de
`self` döner, `new self` — PHPStan `unsafe.newStatic`). Property'ler
`protected`→`private`: protected kalsaydı alt sınıf `$this->value = ...` ile
mutate edebilir, değişmezlik dil seviyesinde geçersiz kalırdı (alt sınıf
taraması: YOK). Hash önbelleği YASAK — `_hash` alanı PHP `==`'ini zehirler
(madde 2.15 ilkesinin değer-tipi karşılığı). Tarama: `Lookup.php:109`'daki
`setKey` `KeyValuePair` değil `Grouping`'e ait — sahte pozitif, dokunulmadı.
Test: `testKeyValuePairGetSet` üçe bölündü; mutatorların YOKLUĞU reflection ile
kilitli (madde 2.10 kalıbı).]
setValue kaldırılıyor; yerine withValue(): self (yeni instance döner). Gerekirse withKey() de aynı şekilde.

En önemli nokta — bu .NET ile ÇELİŞKİ DEĞİL, .NET'i TAKLİT:
    $kvp = new KeyValuePair("a","b");
    $dict->add($kvp);
    $kvp->setValue("c");
    echo $dict["a"];   // b
.NET'te de b yazardı — KeyValuePair struct'tır, Add() değeri kopyalar. Davranış zaten aynıydı;
PHP'de class olduğu için kullanıcı sezgisel olarak "referans tipi, paylaşımlı olmalı" diyordu.
Sorun davranışta değil, SİNYALDE. Immutable yapmak sinyali veriyor.

Üç kazanç birden:
- .NET struct semantiği taklit ediliyor, davranış değişmiyor.
- Sözlük içindeki pair'lerin dışarıdan mutasyona uğraması yapısal olarak sıfırlanıyor.
  Hash'lenmiş değerin dışarıdan değişmesi hash tabanlı koleksiyonlarda klasik bozulma kaynağı — bedavaya kapanıyor.
- equals/getHashCode basitleşir: değişmeyen nesnenin hash'i sabit, önbelleğe alınabilir.

### 2.7 "ctor sihir yapmaz" ilkesi — KARAR

Kural: bir iterable alan hiçbir API, içeriğe bakarak davranışını değiştirmez.

Bu ilke konulduğunda ctor belirsizliği kaybolur: ctor her zaman $k => $v okur. Nokta.
KeyValuePair[] verilirse key'ler 0,1,2 olur ve pair'ler value olur — yani Dictionary<int, KeyValuePair>.
Bu hata değil, belgelenmiş ve TEKİL davranış.

Pair listesinden sözlük yapmak isteyen mevcut terminal operatörünü kullanır:
    Enumerable::wrap($pairs)
        ->toDictionary(fn($p) => $p->getKey(), fn($p) => $p->getValue());
Uzun ama belirsizlik taşımıyor; toDictionary zaten var, yeni API üretilmiyor.

Tutarlı uygulanırsa aynı belirsizlik üç yerde kapanır: ctor, addRange, Enumerable kaynakları.

Karşı argüman ve cevap: "kullanıcıya fazladan iki satır yazdırıyorsun" — doğru. Ama alternatif her
girişte "bu pair listesi mi sözlük mü" belirsizliği ve bu SESSİZ YANLIŞ SONUÇ üretir (madde 2.5 ile aynı
kategori, ctor'da ölçeği büyür).

### 2.8 asEnumerable() sözlükte Enumerable<TKey, TValue> üretir — KARAR

Yani PHP'nin $k => $v semantiği. Karar doğru, değiştirilmeyecek.

Gerekçe: sözlükten üretilen akışın foreach ile tüketilmesi birinci kullanım senaryosu.
    foreach ($dict->asEnumerable() as $k => $v) { ... }
kullanıcısı ne olduğunu bilmeli. KeyValuePair üretilseydi $k sıralı int, $v pair olurdu —
tanımlanan çakışma EN SIK KULLANILAN YOLDA ortaya çıkardı.

.NET'in KeyValuePair üretmesi IDictionary<K,V> : IEnumerable<KeyValuePair<K,V>> miras zorunluluğu,
tercih değil. GekCollections Dictionary'sinin IEnumerable<KeyValuePair> olmak zorunda değil.

Sonuç: bu çakışma yönetilecek bir çakışma değil, ZATEN ÇÖZÜLMÜŞ. Eksik olan tek şey dokümantasyon (madde 10.14).

### 2.9 asEnumerable() dönüş tipi: EnumerableInterface — KARAR

Dönüş tipi arayüz, somut sınıf değil (kullanıcı kararı, 17.10.2026).

Gerekçe:
- Tüm operatörler arayüzde tanımlı; otomatik tamamlama kaybı yok.
- Özel durumlar docblock zenginleştirmesiyle çözülür (generikler için @return Enumerable<TKey, TValue>).
- Arayüz dönüşü: mocklanabilirlik, implementasyon özgürlüğü, Liskov uyumu.
- Somut sınıf döndürmek çağrı yerlerini implementasyona bağlar; arayüz sözleşmeye bağlar.

### 2.10 Yapısal / operasyonel karşılaştırma ayrımı — KARAR

İki kategori vardır ve karıştırılmaz:
- YAPISAL karşılaştırıcı: koleksiyonun eşitlik/sıralama semantiğini tanımlar, ctor'da verilir, ömür boyu sabittir, serileştirmeye katılabilir. Yalnızca madde 2.2 dağılımındaki altı tip alır.
- OPERASYONEL karşılaştırma: tek bir çağrının davranışını belirler, per-call parametre ile gelir, koleksiyonda state bırakmaz, serileştirmenin konusu değildir.

Kural: operasyonel ihtiyaç için yapısal state'e izin yok. Özel sıralama/filtreleme/arama ihtiyacı olan kullanıcı iki yoldan birini kullanır:
1. asEnumerable() zinciri + koleksiyon üreten terminal metot (toStack, toQueue, toArrayList, ...):
       $stack = $stack->asEnumerable()->where(...)->orderBy(...)->toStack();
2. Koleksiyonun per-call callable alan metotları (madde 2.13).

Hiçbiri koleksiyonun davranışını kalıcı değiştirmez; bu yüzden hiçbiri serileştirme sorunu üretmez.

Kararın somut kazancı: yapısal comparer yüzeyi 10 tipten 6'ya indi (F.28 ile 7 — PriorityQueue; bkz. 2.2 dağılımı); bug 10 (ArrayList comparer kaybı) ve bug 14 (FixedArrayList comparer doğrulanamadı) taşıyıcı değişken ortadan kalktığı için ÖLDÜ. Kullanıcı yüzeyi daraldı, serileştirme problemi küçüldü.

[UYGULANDI 18.10.2026 — Faz 2, bu oturum: Stack, ArrayList, FixedArrayList,
LinkedList'den ctor `$comparer` parametresi + `$_comparer` alanı + `getComparer()`
KALDIRILDI (Queue ayağı F.19-2'de yapılmıştı). Yüzey artık fiilen 6 tip.
Ek kararlar bu uygulamada verildi:
- `Stack::contains` imzası `EqualityComparerInterface|callable|null` idi →
  `?EqualityComparerInterface` oldu. Madde 2.11'in "eşitlikte callable YASAK"
  kuralı burada ihlaldi; fark edilip düzeltildi. Karşılaştırma artık
  `$eq->equalsObjects(...)` (callable `$eq(...)` değil) — arayüzün kendisi
  çağrılıyor.
- `Stack::remove` / `LinkedList::find`/`findLast` / `ArrayList::indexOf` /
  `FixedArrayList::indexOf` doğrudan `EqualityComparer::Default()` çözer.
  F.18'in kalıcı semantiği (Q-4=B1: default comparer `EquatableInterface`'e
  saygılı) KORUNDU — EquatableComparerTest'in liste/küme ailesi testleri bunu
  hâlâ doğruluyor.
- `asEnumerable()` köprüsü bu beş tipte yalnızca per-call parametreleri iletir.
- CollectionInterface::contains dokümanı güncellendi: arayüzde per-call parametre
  YOK (Liskov), somut sınıf LSP uyumlu ekleyebilir (Stack örneği).
Test: EquatableComparerTest'te `testCtorComparerIsStoredAndExposed` TERSİNE
çevrildi → `testDefaultOnlyTypesExposeNoComparerSurface` (reflection ile beş
tipte getComparer/`_comparer`/ctor parametresinin YOKLUĞU kilitli) +
`testStructuralTypesStillExposeTheirComparer` (altı tipin getter'ı duruyor).
Kapı: 808 test / 151 269 assertion, yeşil.]

### 2.11 CallableComparer ve ctor otomatik sarmalama — KARAR

ComparerInterface tek metotludur (compare) ve mantıken callable ile birebir karşılık gelir. EqualityComparerInterface İKİ metotludur (equals + getHashCode) ve callable ile karşılık gelmez. Buradan iki kesin kural:

1. EŞİTLİK tarafında callable YASAK. EqualityComparerInterface gereken her yerde (ctor ve per-call) arayüzün kendisi zorunlu. Tek cümlelik gerekçe: eşitlik iki ayaklıdır (equals + hash); callable hash taşımaz.

> **REVİZYON 13.11.2026 (F.27-G6a, kullanıcı kararı — K5): Yasak, hash'in GERÇEKTEN gerektiği yerlerle sınırlıdır.** Eşitlik karşılaştırıcısı bir hash koleksiyonunun içine girecekse (ctor, toDictionary/toHashSet, Lookup/HashSet tabanlı operatörler) EqualityComparerInterface ZORUNLU — callable hash taşımadığı için orada zaten anlamsız. Ancak hash'in hiç kullanılmadığı, yürüyerek (lineer) karşılaştıran sade sorgulama yüzeylerinde — `containsItem`, `sequenceEqual` — `EqualityComparerInterface|callable|null` kabul edilir; callable `($a, $b): bool` imzasında lineer taramada kullanılır. Gerekçe: kullanıcı kolaylığı — bu yüzeylerde hash zaten O(n) taramanın içinde ödeniyor, iki ayaklılık yükü kullanıcıya bindirilemez. Kuralın sınırı net: **hash üretilen her yerde arayüz, yürüyerek karşılaştırmada callable serbest.**
2. SIRALAMA tarafında callable SERBEST. SortedSet/SortedDictionary ctor'ları ve per-call sıralama parametreleri ComparerInterface|callable kabul eder.

Kolaylık: Comparer::createFromCallable(callable $fn): CallableComparer. Ctor gelen callable'ı OTOMATİK sarar — kullanıcıdan çevirim istenmez, baskı yapılmaz. Böylece koleksiyon içindeki property tipi daima ComparerInterface kalır; union tipi yalnızca imzalarda görünür.

Ctor imzası: __construct(?iterable $collection = null, ?ComparerInterface|callable $comparer = null)

[UYGULANDI 21.10.2026 — `6d07f3c`: ctor entegrasyonu tamamlandı. SortedSet/
SortedDictionary ctor'ları `ComparerInterface|callable|null` kabul ediyor ve
`Comparer::normalize()` ile sarıyor (sarmalama önceliği normalize içinde;
ctor'da ekstra kontrol yok). Saklanan alan tipi `ComparerInterface`, union
yalnızca imzada. +7 test: callable→CallableComparer, invokable
ComparerInterface SARILMAZ (assertSame kimlik kilidi), serialize→
NotSupportedException (madde 3.9 tip-seviyesi kilidi, iki tipte ayrı),
isimli callable ('strcmp'). Eşitlik tarafına dokunulmadı — callable yasağı
sürüyor (madde 2.11/1). Kapı: 842 test / 151 372 assertion, analyse 0 +
flow 22/22.]

SARMALAMA ÖNCELİĞİ (kritik): __invoke içeren VE ComparerInterface uygulayan bir nesne callable DA sayılır. Kontrol sırası: önce instanceof ComparerInterface (olduğu gibi al), sonra is_callable (sar). Sırasız yazılırsa arayüzü uygulayan nesne gereksiz yere CallableComparer'a sarılır.

CallableComparer::__serialize() → NotSupportedException ("callable ile kurulan koleksiyon serileştirilemez; serileştirme gerektiren kullanım için adlandırılmış ComparerInterface sınıfı yazın"). Fail-fast dokümana bırakılmaz, tip seviyesinde verilir — madde 3.9.

### 2.12 Karşılaştırıcı getter'ları arayüzlerde YOK — KARAR

getComparer()/getEqualityComparer() yalnızca özel karşılaştırıcı kabul eden YEDİ tiptedir (madde 2.2 dağılımı): EqualityComparerInterface alan dört tip (Dictionary, HashSet, OrderedSet, OrderedDictionary) + ComparerInterface alan üç tip (SortedSet, SortedDictionary, PriorityQueue — F.28, PQ-K1). (madde 2.4 türetilmiş adapter). getComparer() yalnızca SortedSet/SortedDictionary'de. ArrayList, FixedArrayList, LinkedList, Stack, Queue, ObjectStorageSet'te HİÇBİRİ yok.

Temel arayüzlerde (CollectionInterface, ListInterface, SetInterface, QueueInterface, DictionaryInterface) YOK. Gerekçe Liskov: default-only tiplerin seçeneği yok — arayüze konan metot onlarda ya NotSupportedException ya anlamsız default dönerdi. Aynı ilke madde 1.2'de LinkedList/ListInterface için verildi.

Getter SEMANTİĞİ (KESİN): "bana ctor'da ne verildi" değil, "bu koleksiyonun eşitlik/sıralama semantiği nedir" sorusunun cevabıdır. Dönüş tipi daima non-null: kullanıcı comparer vermediyse default instance döner. Gerekçe: madde 2.3 kullanım kalıbı ($eq = $set->getEqualityComparer(); sonra per-call pass) null dönerse kırılır.

İç temsil: koleksiyon comparer'ı ?ComparerInterface olarak null tutulur (default'a ctor'da değil okuma noktasında fallback). Böylece "null = default" tek kaynak olur ve madde 3.9'un serileştirme kuralı doğal çıkar.

AÇIK alt madde: capability arayüzü (EqualityComparerAwareInterface / ComparerAwareInterface) eklenecek mi? Temel arayüzleri şişirmez, generic helper'a "comparer'ı alıp başka koleksiyon kurma" yeteneği verir. Karar bekliyor.

[NOT 24.10.2026 — F.21-4: ADLANDIRMA GERÇEĞİ. Bu maddedeki `getEqualityComparer()` adı KODDA yok; karşılaştırıcı taşıyan tiplerin tamamı `getComparer()` taşıyor (HashSet/OrderedSet/Dictionary/OrderedDictionary → EqualityComparerInterface; SortedSet/SortedDictionary → ComparerInterface) + HashEngine + ~20 test bu adı kullanıyor. Karar: KOD KALIYOR, doküman adı düzeltme notuyla eşitlendi (rename 6 tip + HashEngine + testleri yakar; ayrı iş). Maddeyi okuyan "getComparer" anlamalı; semantik aynı: dönüş daima non-null, null = default okuma noktasında çözülür.]

### 2.13 Tip-özel sorgulama metotları arayüze girmez — KARAR

Karar: per-call callable alan sorgulama/arama/sıralama metotları YALNIZCA anlamlı oldukları somut tipte tanımlanır; ListInterface veya başka bir arayüze taşınmaz.

Gerekçe: her list tipi farklı çalışır ve farklı yetenek taşır. binarySearch ArrayList'te sıralı dizi + rastgele erişim gerektirir, LinkedList'te anlamsızdır. getLastNode/addBefore LinkedList'e özgüdür, ArrayList'te karşılığı yoktur. Performans garantisi arayüz sözleşmesidir; farklı maliyet sınıflarını tek arayüze koymak garantiyi anlamsızlaştırır. .NET de aynı yolu izler: bu metotların çoğu somut List<T>'tedir, IList<T>'te yoktur.

ArrayList için planlanan aile (tip bazında ayrıca onaylanacak):
removeAll(callable), exists(callable), find(callable), findAll(callable), findIndex(callable), findLast(callable), findLastIndex(callable), trueForAll(callable), forEach(callable), binarySearch(mixed, ?ComparerInterface|callable, ?int, ?int), sort(?ComparerInterface|callable, ?int, ?int), reverse(?int, ?int), getRange(int, int):ListInterface, setRange(int, iterable), slice(int, int)

Notlar:
- "rRemoveAll" → removeAll (typo düzeltildi).
- exists/find/findAll/findIndex/findLast/findLastIndex/trueForAll/forEach ailesi birebir .NET List<T> paritesidir; parite tablosuna yazılacak.
- Dönüş tipi kuralı: eleman kümesi döndüren her metot ListInterface döner; native array'e dönüş yalnızca toArray() ailesindedir → slice(int, int): ListInterface.
- sort yalnızca sırasız tiplerde var (SortedSet/SortedDictionary'de yok — zaten sıralılar).
- Keşfedilebilirlik: metotlar arayüzde olmadığından factory'den dönen değişken üzerinde görünmez. README'ye "hangi tip hangi metodu sunar" tablosu eklenecek (madde 10.31).

### 2.14 ComparableInterface kalıyor — KARAR (19.10.2026, kullanıcı kararı)

Karar: arayüz KALIYOR. .NET paritesi DEĞİL, PHP'nin doğal karşılaştırma davranışı olduğu gibi korunacak ve dokümante edilecek (önceki oturumdaki "Madde C" tartışmasında C2 yolu seçildi: dokümante et, bırak — exception dayatma yok).

Gerekçe — PHP'de dil seviyesinde karşılaştırma kancası YOKTUR (üç bağımsız kanıt):
- `Comparable` RFC'si (wiki.php.net/rfc/comparable, 2010/2015, Adam Harvey) HİÇ oylanmadı; `Status: Under Discussion`'da kaldı. Ret gerekçesi RFC'nin kendi satırında: "It's operator overloading; something PHP has historically avoided."
- `C:\works\php-src` taraması: `zend_ce_Comparable` / `COMPARABLE` SIFIR eşleşme. Handler tablosunda (`zend_object_handlers.c:2721`) `compare` slotu doğrudan `zend_std_compare_objects`'a bağlı; interface kontrolü yok.
- `__compare` magic method'u yok (`zend_compile.c` / `zend_object_handlers.c`: sıfır).

.NET karşı-kanıtı: `IComparable`'ı tanıyan dil DEĞİL, `Comparer.Default`'tır. `IComparable<Money>` uygulayan tipte `a < b` DERLENMEZ (CS0019, .NET 10.0.402 ile kanıtlandı). `Comparer.Default.Compare`'ın 4 adımı (a dene → b'yi ters işaretle dene → düş) `src/Comparer.php` içinde zaten portlu; icat değil, kanıtlanmış semantiğin taşınması.

Sonuç: arayüz kütüphanenin KENDİ sözleşmesidir; onu tanıyan tek yer `Comparer`'dır. Kaldırmak "nesne kendini karşılaştırır" yeteneğini tamamen silmek olurdu. `EquatableInterface` ile simetrik ikiz (madde 2.1).

Dokümante edilecek PHP doğal davranışları (probe ile doğrulandı, 19.10.2026 — kaynak satırları `zend_operators.c` / `zend_object_handlers.c` / `array.c`):
- Farklı sınıflı iki nesnede `<=>` → `1` (`ZEND_UNCOMPARABLE`, `zend_operators.h:461`; `zend_object_handlers.c:2245` `zobj1->ce != zobj2->ce` dalı). Antisimetri BOZUK: `P()<=>Q()` ve `Q()<=>P()` İKİSİ de `1`. Sıralama bu durumda kararsızdır; `<`/`>`/`<=`/`>=`/`==` hepsi `false`. PHP'nin kendi davranışıdır; exception'a çevrilmez, dokümante edilir.
- Enum: `zend_enum_object_handlers.compare = zend_objects_not_comparable` (`zend_enum.c:174`) → her zaman `1`. `sort()` enum'ları pointer ile gruplar (`array.c:287-306`, "Order doesn't matter, we just need to group"), `usort(<=>)` kararsız kalır. İki FARKLI motor.
- `__toString` karşılaştırmaya NESNE-vs-SCALAR'da katılır (`zend_std_cast_object_tostring`, `zend_object_handlers.c:2585`), NESNE-vs-NESNE'de katılmaz (property kullanılır).
- Numeric string'ler sayısal karşılaştırılır (`zendi_smart_strcmp`, `zend_operators.c:3477`): `"007" <=> 7` → `0`; `PHP_INT_MAX <=> "9223372036854775808"` → `0` (long overflow double'a taşınır, veri kaybı).
- NAN: `zend_operators.c:2481` yorumu `// TODO: NAN should always be uncomparable` — PHP'nin kendi kabul ettiği eksik. `NAN <=> NAN` → `1`.
- `ComparableInterface::compareTo` yabancı tipte `0` dönerse geçişlilik çöker (a==b, b==c, a!=c → hash kümesinde sessiz veri kaybı, madde 2.4'ün korktuğu senaryo). Exception DAYATILMAZ (PHP doğallığı); dokümanda güçlü uyarı + antisimetri sorumluluğu kullanıcıda (madde 2.1'in "özel eşitlik kullanıcı sorumluluğunda" ilkesinin sıralama karşılığı).

İlgili doküman maddeleri: 10.38 (yeni), 10.39 (yeni).

### 2.15 Koleksiyon eşitlik sözleşmesi — İPTAL (20.10.2026, kullanıcı kararı; yerine 2.16)

[İPTAL NOTU 20.10.2026: "Koleksiyonlar EquatableInterface uygulayacak" kararı
kullanıcı tarafından GERİ ALINDI. Gerekçe: eşitlik devri sözleşmesi (10.40)
koşullu söz veriyordu ve yükü kullanıcıya bindiriyordu; 12 sınıfa equals/
getHashCode yayması == zehirlenmesi risk sınıfını geri getiriyordu. Tip-özel
semantika tabloları ve hash kurallı ÇOĞU yaşatıldı — ama koleksiyonlara
değil, iki hazır comparer'a (madde 2.16) taşındı. Aşağıdaki metin referans
için aynen duruyor; uygulanmayacak.]

KARAR: Koleksiyonlar `EquatableInterface` UYGULAYACAK; `DefaultEqualityComparer` DOKUNULMAYACAK (identity + Equatable delegasyonu, Q-4=B1 aynen duruyor). İçerik eşitliği EC'ye gömülmez; her koleksiyon kendi semantiğini kendi `equals()`'unda taşır.

Tip-özel semantika (KESİN):
- HashSet / OrderedSet → küme eşitliği (sıra önemsiz; kendi EQ semantiğiyle)
- ArrayList / LinkedList / FixedArrayList → ardışık eşitlik (sıra önemli)
- Dictionary / OrderedDictionary → anahtar+değer eşitliği (sözlük semantiği, sıra önemsiz)
- Stack / Queue → ERİŞİM SIRASI eşitliği (madde 4.2 sırasıyla tutarlı: Stack pop sırası, Queue FIFO)
- SortedSet / SortedDictionary → yalnızca KENDİ COMPARER'I ile kurulan koleksiyonlarla karşılaştırır; farklı comparer çifti eşit DEĞİLDİR (comparer koleksiyonun kimliğidir, madde 2.2).
- ObjectStorageSet → identity semantiği: aynı nesne kümeleri (kendi kimlik testleriyle).
- Her `equals()` ÖNCE tip + semantik uyumu kontrol eder → `HashSet([1,2])` ≠ `ArrayList([1,2])` (kullanıcı kararı: tip eşitliği aranacak).

EŞİTLİK DEVRİ (eşitlik zinciri) — KRİTİK SINIR (kullanıcının açık teyidi, 19.10.2026): Eşitlik, nesne grafinde ancak her düğümde devredilirse yayılır. Koleksiyon Equatable uygular; ama onu PROPERTY olarak taşıyan kullanıcı sınıfı Equatable DEĞİLSE, `EC->equalsObjects(objA, objB)` → `===` → referans eşitliğine düşer; içindeki koleksiyonların içerik eşitliği HİÇ sorgulanmaz. PHP `==` operatörü de Equatable'ı bilmez (madde 2.14 kanıtı). Bu bir eksiklik DEĞİL, .NET `IEquatable<T>` sözleşmesinin birebir karşılığıdır (MyClass IEquatable değilse EqualityComparer.Default referansa düşer, içindeki List<T> hiç sorulmaz). Kullanıcı kendi sınıfında değer semantiği istiyorsa `equals()` uygular ve içinde koleksiyon property'lerinin `equals()`'unu çağırır. Doküman maddesi 10.40.

HASH KURALLARI (KESİN):
- Hash İSTEK ÜZERİNE hesaplanır. HASH CACHE YASAK: PHP `==` tüm property'leri karşılaştırır; önbelleğe alınan `_hash` alanı `_version` zehirlenmesinin (madde 4.10) geri gelişi olurdu. Kural: "koleksiyonlarda `==`'i zehirleyecek mutasyonla değişen alan olmaz".
- SERIALIZE-HASH YASAK: closure `Serialization of 'Closure' is not allowed` atar (probe), resource serileşir ama anlamsız; ayrıca her hash'te serialize = kaplumbağa hızı.
- Sırasız tiplerde sıradan-bağımsız kombinasyon (eleman hash'lerinin XOR'u: {a,b} ile {b,a} aynı hash — küme semantiğiyle tutarlı); sıralı tiplerde yuvarlanan kombinasyon (FNV tarzı).
- Hash maliyeti yalnızca koleksiyon BAŞKA bir hash koleksiyonuna anahtar yapılınca ödenir — nadir senaryo, O(n) kabul.
- `spl_object_id` YENİDEN KULLANILIR (GC sonrası id döngüsü probe ile doğrulandı): "hash farklıysa nesneler farklıdır" varsayımı yapılamaz; çakışma zincirde `===` ile çözülür (mevcut tasarım zaten böyle). Doküman maddesi 10.41.

STRUCTURAL COMPARER — ERTELENDİ (Faz 4/5 adayı): `EqualityComparer::structural()` iki hazır singleton'dan ikincisi olarak tasarlandı (derin karşılaştırma; closure/resource'ta identity'ye fail-safe düşer) ama koleksiyonların kendi `equals()`'ları varken acil ihtiyaç yok. GLOBAL AYAR MEKANİZMASI REDDEDİLDİ: mutable global state madde 5.2 + 2.3 ihlali; karar per-collection verilir (ctor), madde 2.10 kalıbı.

Closure/resource sözleşmesi: daima identity (`===`), derin karşılaştırma/serialize denemesi YOK — süreç-ömrü kimlikleri. Doküman maddesi 10.42.

### 2.16 İki hazır comparer: reference() + value() — KARAR (20.10.2026, kullanıcı kararı; 2.15'in yerine)

Kural: koleksiyonlar HİÇBİR karşılaştırma arayüzü uygulamaz; `==`/`===` PHP doğalında kalır. İçerik eşitliği comparer üzerinden İSTENİR. İki hazır singleton: `EqualityComparer::reference()` (mevcut Default'un ilanı: identity + Equatable delege) ve `EqualityComparer::value()` (yeni). `Default()` → reference'a alias kalır.

Equatable EZME KURALI (her iki comparerda): x VEYA y Equatable ise kullanıcıya delege — SİMETRİK (B2). Eski B1 (tek yonlu) eşitliği asimetrik kılıyordu (probe 20.10: EqObj~plain true, tersi false) ve hash sözleşmesini kırıyordu. B2 maliyeti bench: Equatable çiftte %0.7, scalar'da %17 mutlak ama ~6 ns — kabul. Kullanıcı sozlesmesi: equals() yalnız getHashCode() ile tutarlı nesneler için true dönebilir (.NET Equals/GetHashCode sözleşmesinin aynısı).

Value semantiği (lab'da doğrulandı, 4719 kontrol YESİL): scalar `===`; düz nesne aynı sınıf + public property özyinelemeli (private/protected GÖRÜLMEZ — Value eşitliği de görmez, tutarli); dizi aynı anahtar kümesi + değer eşitliği, SIRADAN BAĞIMSIZ (PHP 8.1+ `==` ile uyumlu — probe Q2); enum case; closure/resource daima identity (Closure'un public property'si yok — yapısal yola bırakılırsa FARKLI closure'lar eşitlenir, P8h kilidi); Equatable her yönde ezer; döngüde identity'ye düş.

[REVİZYON 22.10.2026 — kullanıcı kararı: S1/S2/S4 İPTAL. "Kategori eşitliği" (HashSet≡OrderedSet) modeli geri alındı; kavram karmaşası netleşti: SEKANS eşitliği Value'nun konusu değil, ayrı bir helper tartışması. Value koleksiyon modeli (TEK CÜMLE): "Value gözünde koleksiyon, kendi foreach sırasıyla bir PHP dizisidir" — eşitlik = (1) sınıf eşitliği + (2) yapısal karşılaştırıcı eşitliği (varsa; EQ tarafı mevcut `equalityComparersAreEqual` kalıbı → `equals` = sınıf-kimliği; CMP tarafı mevcut `comparersAreEqual` kalıbı → `===`; yeni icat YOK) + (3) öğe sayısı eşitliği + (4) pozisyon bazında öğe `===`'ı (sözlükte foreach üzerinden `(k,v)` iki ayaklı — `toArray()` DEĞİL, KVP nesnesi `===`'la eşitlenemezdi) + (5) Stack/Queue erişim sırası (4.2 üçüncü kuralı). Yan sonuçlar BİLİNÇLİ: HashSet↔HashSet kova sırası farklıysa false (küme semantiğinin evi setEquals/Enumerable, Value değil); farklı comparer instance'lı Sorted* false (madde 2.2 "comparer kimliktir" ilkesinin Value yansıması). Hash: sınıf adı + comparer etiketi (EQ: sınıf adı; CMP: spl_object_id) + count + foreach sırasıyla rolling (orderSensitive) — sıra bağımsız XOR GEREKMEZ, eşitliğin kendisi sıralı. Reference comparer'a koleksiyon dalı GİRMEZ (düz nesne/identity kalır). Kanıt (probe 22.10, workspace/f20d2_live_probe.php): bugünkü durumda ArrayList([1,2]) ≡ ArrayList([3,4]) → TRUE (protected storage get_object_vars'a görünmüyor — CANLI BUG, 2d-2b regresyon kilidi olacak). Uygulama: 2d-2b; `Utils/SequenceHelper` (@internal, `sameSequence(iterable, iterable, ?EQ)`; null → `===`) + Value koleksiyon dalı + HashEngine koleksiyon dalı; public yüzey kararı sekans-eşitliği tartışmasından sonra (madde 2.13 kalıbı: önce tartışma, sonra yüzey).

[UYGULANDI 22.10.2026 — F.20d-2b (`278433e`): beş madde kodlandı
(`eqCollection` + `structuralComparerIsEqual`); dal koşulu eq ve hash'te AYNI
(`CollectionInterface && \Traversable` — CI'da iterasyon sözleşmesi YOK,
AsEnumerableInterface bilinçli olarak IteratorAggregate'ten türer;
Traversable-düşü düz nesne yolunda kalır, test kilitli). Hash etiketleri
eşitlik ölçüsünün aynası: EQ sınıf adı (instance kimliği GİREMEZ — "eşit ama
farklı hash" kırılması), CMP spl_object_id; `HashEngine::structuralComparerOf`
2.2 dağılımının TEK okuyucusu (eşitlik + hash aynı kaynaktan). ELEMANLAR
orderSensitive=false (P13 senkronu: iç içe dizi Value'da sıra-bağımsız; true
geçilse "eşit ⇒ hash eşit" kırılır). `Comparer::invariant()` SINGLETON —
kimlik kilidi üç tüketicili (comparersAreEqual === hızlı yolu, Value madde 2,
hash cmp etiketi); singleton-olmayan varsayılan iki default Sorted*'i !==
comparer ile kuruyordu (doğrulama koşusunda FAIL olarak yakalandı). Canlı bug
kapandı (ArrayList korunduğu için hep-eşitlik + HashSet kova sızıntısı, probe
f20d2_live_probe). Test: ValueCollectionRegressionTest (+23/554: 10×10 kategori
matrisi, sözlük ayakları, erişim sırası, döngü koruması, seed'li fuzz
eşitlik⇒hash, Traversable-düşü, yüzey kilitleri) + SequenceHelperTest
(+10/14). Kapı: analyse 0 + flow 22/22 + 860 test / 156 659 assertion.
Reference'a dal GİRMEDİ (test kilitli).]

HASH KURALLARI (lab HashEngine, port fazında src'ye taşınacak):
- Hash TAM aralık int döner (negatif serbest); koleksiyonlardaki hashKey() 63-bit maskeleri KALDIRILDI — 2d-1b, `2d7ccb4` (yapısal çakışma üretiyordu: 0 ile PHP_INT_MIN aynı slot — probe Q4).
- Sabit hash köşeleri: null/true/false/NaN/float-sıfır — tek sayılar, çift-çift farklı, 0 değil (P12 kilidi). NaN sabiti PHP 8.5'ın `(string) NAN` E_WARNING'ini keser.
- `-0.0`/`0.0`: `===` eşit → TEK hash (D1 kararı; `$f === 0.0` dalı ikisini de yakalar). Eski Default'ta BUG: `(string)` temsilleri '-0'/'0' → farklı hash → Dictionary'de aynı anahtar iki kez (probe 20.10, 7 ihlal).
- String: eşikli hibrit — ≤64B crc-çifti (xxh64'ten ~%10 ucuz), >64B xxh64 TAM geçiş (100KB'da crc-çiftinden 7.7x hızlı; örnekleme RED: adversarial baş/son-same'de 500'de 497 çakışma). `unpack('q')` şart — `'J'` isaretsiz → float → PHP 8.5 taşma E_WARNING.
- Dizi/nesne: Reference = O(1) bütçe (ilk K + son, seviyeye göre daralan 8,4,2,1; derinlik tavanı 3); Value = TÜM elemanların XOR'u (sıra bağımsızlık doğruluğu > hız — ilk-K örneklemesi iki eşit dizide farklı küme seçip hash'i kırıyordu, P13 kilidi).
- Hash'te seen-set YOK; derinlik tavanı + ağaç-catlanımı (kuralı): seen-set paylaşımlı DAG'da eşitlik⇒hash eşitliğini kırıyordu (aynı nesne bir kökte back-edge, başka dalda taze). Döngülü yapı tavanla sonlanır; iki ayrı döngü nesnesinin çakışması zararsız (equals false der).
- TAŞMA KURALI (PHP 8.5): `<<`/`*` işaret taşırsa sonuç float + E_WARNING. mix/finalize shift/xor-only, maske ile 63-bit sınırında; çarpma YOK. `end()/reset()` by-value dizide refcount>1 ise O(n) zend_array_dup — son giriş `array_key_last()` ile alınır (salt-okunur, ayrıştırma yapmaz; B4: 1M'de 2.1µs sabit).
- Closure/resource içeren yapılarda hash/equals HİÇ exception atmaz, serialize'e dokunulmaz (P9; eski HashCodeHelper `onlyValueHash=true` yolu closure'da serialize patlatıyordu — src'de ölü parametre, uyuyan mayın).

Structural comparer erteleme NOTU: Value büyük ölçüde bu ihtiyacı karşılıyor; `EqualityComparer::structural()` ayrıca gerekmiyor (yeniden değerlendirilir). 10.40 "eşitlik devri" maddesi yeni modele göre YENİDEN YAZILACAK: koleksiyonlar Equatable değildir; içerik eşitliği comparer ile istenir. 10.41/10.42 geçerli.

LAB: `C:\gekasistan\workspace\ec-lab\` (src/HashEngine, ReferenceComparer, ValueComparer; tests/run.php P1–P15 + seed'li fuzz 3000×300; tests/bench.php B1–B4). Kapı: 4719 OK / 0 FAIL. Port fazı (Faz 2d) DECISIONS'a işlendi, faz planında.

[UYGULANDI 21.10.2026 — F.20d-1 (motor portu), kullanıcı bölme onayı 2d-1/2d-1b/2d-2/2d-3:
- src'ye taşındı: `Utils/HashEngine.php` (lab'dan birebir; TEK uyarlama `$f !== $f` → `is_nan($f)` — PHPStan level 6 `notIdentical.alwaysFalse`, semantik aynı), `ReferenceEqualityComparer` (final), `ValueEqualityComparer` (final). `EqualityComparer::reference()` + `::value()` singleton; `Default()` → `reference()` alias.
- `DefaultEqualityComparer` SİLİNDİ (7 sözleşme ihlalinin taşıyıcısı). `StringEqualityComparer` üç modu `HashEngine::hashString`'e bağlandı (ordinal ≡ Reference string hash); kendi 63-bit maskeleri kalktı.
- Lab testleri phpunit'e port: `tests/Collections/EqualityComparerContractTest.php` (30 test, P1–P15 + seed'li fuzz) + `tests/Collections/Fixtures/` (5 dosya). Kapı: analyse 0 + flow 22/22 + 818 test / 156 045 assertion.
- 2d-1b UYGULANDI 21.10.2026 (`2d7ccb4`): `hashKey()` + `HASH_KEY_MASK` ÜÇ motordan (HashSet/OrderedSet/OrderedDictionary) silindi — hash TAM ARALIK. Önceki oturumun "?int göçü" planı GEREKMEDİ: kullanıcı sorusu ("findItemIndex'e neden ihtiyacımız var?") tüketici analizini tetikledi ve hiçbiri hash istemiyordu (contains bool, checkUnique deger-benzersizligi) → `findItemIndex` + `NOT_FOUND` İPTAL, sentinel çarpışması buharlaştı. `contains` kendi bool govdesine gecti; `checkUniqueAndUnfoundElements` gecici `HashSet` seen-set'e gecti (`intersectWithIterable` keep-set deseniyle ayni kalip).
  (a) OrderedSet/OrderedDictionary `findSlot` + `NOT_FOUND` KALDI: donen deger HASH degil SLOTKEY (monoton sayaç, daima >= 0) → -1 sentinel'i yapısal olarak güvenli. Yüzey kilidi reflection testiyle sabit.
  (b) `Lookup::internalGetHashCode`'taki `& 0x7FFF...` KALDI (bucket aritmetigi — `hash % boyut`; koleksiyon maskesiyle karıştırılmamalı). `Dictionary` zaten maskesizdi (dogrulandi).
  (c) `addIfNotPresent`'ten olu `&$location` out-param'si silindi (9/9 cagrida `$_`'e atiliyordu), `public` → `private`; OrderedSet/SortedSet imza paritesi geldi.
  (d) Kullanici layout onerisi (`array_key_exists` + state out-param `slotState`) A/B olcumunde uc profilde de %22-38 YAVAS cikti (cift probe; F.11-pre.5 tek-probe kazanimini geri yiyordu) + `add` zincir yolunda sessiz oge kaybi bug'i → RED. Tek parca alindi: `findIndexInChain` (zincir taramasi DRY) + `slotAt`.
  (e) Bayat yorum temizligi: "PHP native array negatif int anahtari mutlak degere normalize eder" uc dosyadan silindi (probe `f20d_negkey_out.txt`: [-1] ve [PHP_INT_MIN] AYRI slot — yorum yalan söylüyordu, kod dogruydu).
  Test: `tests/Regression/FullRangeHashRegressionTest.php` (+9 / 74 assertion). Kapi: analyse 0 + flow 22/22 + 827 test / 156 119 assertion.
- Kalanlar: 2d-2 TAMAM (`278433e`, REVİZYON bloğundaki modelle — S1/S2/S4 İPTAL); 2d-3 TAMAM (`a579b6d`: `HashCodeHelper` SİLİNDİ — src+benchmark+test-yorumu atması; `algoTest.php`/`playground.php` KULLANICI KAZI ALANI olarak kalıyor; StringEq delegasyon probe ile doğrulandı). F.20d KAPALI 22.10.2026.]

[REVİZYON F.29 11.12.2026 — kullanıcı kararı, commit `b6a73e1`: EŞİTLİK KAPISI `CollectionInterface` → `AsEnumerableInterface && \Traversable`.] Yayın öncesi CANLI bug (F.28 G7 kardeş taraması, hata defteri 91.3): kapı `instanceof CollectionInterface` tabanlıydı; o arayüzü taşımayan AsEnumerable uygulayıcıları (Grouping, RangeIterator, PriorityQueue) düz-nesne yoluna düşüyor, `get_object_vars` private'ları görmüyor → her örnek birbirine eşit + hash eşit. SADELEŞTİRME: CollectionInterface zaten `extends Countable, AsEnumerableInterface` → `(CI || AsEnum)` kümesi ≡ `AsEnum`; yeni kapı eskisini İÇERİR (10→13 tip, eski 10 koleksiyon davranışı birebir korunur). Kararlar: KAPI-1 (yetenek bazlı kapı), İMZA-2/Yol A (eqCollection/hashCollection imzası `\Traversable`; count() yalnız `instanceof Countable` O(1) KISAYOL — doğruluk walk'ta, sayım hız), COMPARER-3 (structuralComparerOf yalnız PQ/CMP; Queue/Stack/Grouping/Range null, madde 2.10; PQ default `invariant()` singleton probe'u ile cmp etiketi güvenli), PQ-4 (öncelik eşitliğe GİRMEZ — gerekçe "işlevsel aynı" DEĞİL [Leibniz ihlali: sonradan eklemede ayrışırlar], "öncelik GİZLİ durum, dışa-verilmemiş"; önceliği sokmak yeni kamu API'sı icadı = madde 68; .NET de Equals sunmaz), GROUPING-5 (key eşitliğe GİRER — `GroupingInterface::getKey` dışa-verilmiş kimlik; Dictionary (k,v) kalıbının kızkardeşi; hashCollection'a da key ayağı). BİRLEŞTİREN İLKE (2.16 tek cümlesini bozmaz, geneller): "Value gözünde koleksiyon, dışa verdiği sözleşmeyle bir değerdir: foreach sırası + arayüzünde bildirilen kimlik ayağı." Uygulama: ArrayList/Stack/Queue→foreach; Dictionary→(k,v); Grouping→foreach+key; PQ→foreach; Sorted*→foreach+comparer. Tarama (madde 91): kırık davranışı kilitleyen test YOKTU. Test: `AsEnumerableEqualityRegressionTest` (+21) + `ValueCollectionRegressionTest` envanter kilidi (+PQ). README "Content equality" güncellendi. Kapı: analyse 0 + flow 32/32 + 1880 test / 321 623 assertion. Faz: `phases/F.29-esitlik-kapisi.md` (KAPALI). DONDURULMUŞ DERS: kapılar YETENEK bazlı seçilmeli (Traversable/AsEnumerable), KİMLİK bazlı (CollectionInterface) değil — kimlik bazlı kapı, o arayüzü taşımayan yetenekli tipleri sessizce hariç bırakır.
### 2.17 Terminal dönüş yüzeyi: toList + toDictionary + toCollection(CollectionType) — KARAR (20.10.2026, kullanıcı kararı)

> **SIRA NOTU (22.10.2026, kullanıcı kararı):** Karar DEĞİŞMEDİ, uygulama
> ERTELENDİ. Bu maddenin uygulaması, **F.21 koleksiyon denetimi**
> (`phases/F.21-collection-audit.md`) fazından SONRA yapılacak. Gerekçe:
> `toCollection`/`toList`/`toDictionary` yüzeyi tasarlanırken her tipin
> gerçek ihtiyacı (kendi `toList`'i, options sözleşmesi, iterator
> davranışı, iç yapı sızıntıları) bilinmeli — terminal yüzeyi tipler
> olgunlaştıktan sonra doğru şekillenir. F.21'in 8. kriteri (gerekli
> tiplere `toList()` eklenmesi) bu maddenin küçük bir ön kesitidir.

Arayüzde (EnumerableInterface) yalnızca: `toList(): ListInterface` (docblock: ArrayList), `toDictionary(): DictionaryInterface` (docblock: Dictionary; selector'lı mevcut LINQ operatörü `?callable` varsayılanlarıyla tek imzada yaşar), `toCollection(CollectionType $type, ?array $options = null): CollectionInterface`. Mevcut tip-özel `toArrayList`/`toHashSet`/`toSplFixedArray` arayüzden ve somut yüzeyden KALKAR, toCollection'a devredilir (1.4 ilkesi toCollection için geçerli).

- `CollectionType` BACKED ENUM (PHP ^8.5; string değil — typo sınıfı yok, IDE keşfi, PHPStan daraltma).
  [KARAR 18.12.2026 (kullanıcı): `PriorityQueue` `CollectionType`'a EKLENECEK —
  (OK-YÖNLENDİRMESİ 19.12.2026: bu karar F.34 ölçümüyle RED ile kapandı;
  aşağıdaki REVİZYON 19.12.2026 notu son sözdür — bu cümle tek başına
  okunup uygulama yapılmaz. Eski metin append-only gereği duruyor.)
  ayrı faz F.34. Enum bugün 10 case taşıyor (ArrayList, LinkedList, Stack, Queue,
  HashSet, OrderedSet, SortedSet, Dictionary, OrderedDictionary, SortedDictionary);
  PQ case olmadığı için `toCollection()` PQ üretemiyor (F.28 kapanışında 2.17
  güncellenmemişti). F.34'ün açacağı teknik soru: PQ `CollectionInterface`
  uygulamadığı için (PQ-K2) `toCollection` dönüş tipi `CollectionInterface`
  olamaz — conditional `@return` dalı ve `?array $options` sözleşmesi PQ için
  ayrıca tanımlanmalı.]
- PHPStan conditional return type: `@return ($type is CollectionType::Stack ? Stack : ...)` — runtime sıfır maliyet, statik analizde somut tip (kullanıcı onayı 20.10).
- `?array $options` sözleşmesi: tipe göre beyan edilmiş anahtarlar (`comparer` → Sorted*; `equalityComparer` → hash tipleri); BİLİNMEYEN anahtar → InvalidArgumentException (fail-fast, sessiz yok sayma yok); kendi tipine ait olmayan bilinen anahtar → aynı exception. README'ye tip × opsiyon tablosu (10.31 uzantısı). v1'de options'sız çağrı default comparer ile kurar.

> **REVİZYON 27.10.2026 akşam (F.25, kullanıcı kararları — uygulama yüzeyi
> donduruldu; envanter `workspace/c-isi-envanter-2026-10-27.md`, faz
> `phases/F.25-terminal-surface.md`):** (1) Terminal üçlüsü YALNIZ
> EnumerableInterface'de tanımlı, gövde Enumerable: `toList(): ListInterface`
> (docblock: ArrayList — anahtarlar DÜŞER, preserveKeys YOK; anahtar isteyen
> `select` ile KVP üretip toList'ler — yol tıkalı değil),
> `toDictionary(...): DictionaryInterface` (docblock: Dictionary; selector'lı
> mevcut imza yaşar, dönüş tipi somut Dictionary'den arayüze daralır),
> `toCollection(CollectionType, ?array $options = null): CollectionInterface`
> (conditional return ile somut tip). (2) `toArrayList`/`toHashSet` KALKAR
> (arayüz + gövde); `CollectionType` 10 tipin TAMAMINI kapsar (ArrayList +
> Dictionary dahil). Gerekçe: ArrayList PHP'nin sıralı array'ının, Dictionary
> PHP array'ının hash modunun adayı (.NET'te List<T> ve Dictionary<K,V> birinci
> sınıf); `toList`/`toDictionary` ek kolaylık, `toCollection`'un alternatifi
> değil — her tip toCollection ile de üretilir. (3)
> `toGroupedArray`/`toGroupedDictionary` kapsam DIŞI: gruplama üreticisi, tip
> dönüşümü değil — olduğu gibi kalır, toCollection'a taşınmaz. (4) Somut
> yüzey: `LinkedList::toArrayList` SİLİNİR (madde 1.4 altına not düşüldü);
> `DictionaryInterface::toList()` (KVP listesi, F.21 kriter 8) KALIR.
> (5) capacity options'a GİRMEZ (madde 2.26). Uygulama: F.25 25-A (ekleme) +
> 25-B (kaldırma/göç).

> **UYGULAMA NOTU 28.10.2026 (F.25-A, commit `6b0e745`):** 25-A uygulandı.
> `CollectionType` string-backed enum `src/` kökünde (10 vaka;
> `acceptsComparer`/`acceptsEqualityComparer` tip × opsiyon matrisinin tek
> kaynağı). `toList()` + `toCollection()` arayüzde, gövde `Enumerable`;
> 10 dallı iç içe conditional return level 6'da doğrulandı (FlowProbes'a 3
> muhafız: `ghostToCollectionArrayList`, `ghostToCollectionStack`,
> `ghostEnumerableToList`; negatif kontrol koşuldu — conditional return
> arayüz+gövde birlikte sabit tipe sabitlenince muhafız kırmızıya düşüyor).
> `toDictionary` arayüz dönüşü `DictionaryInterface`'e daraldı; somut gövde
> covariant somut `Dictionary` döndürmeye devam eder. Kalıp dersi: yeni
> ghost etiketi mevcut hiçbir etiketin alt-dizesi OLMAMALI (flow-check
> array_unique + strpos; `ghostToList` çakışması sahte-yeşil üretti).
>

> **UYGULAMA NOTU 28.10.2026 (F.25-B, commit `6248d6c`):** Kaldirma/taşıma

> uygulandi. `toArrayList`/`toHashSet` arayüzden + gövdeden silindi;

> `LinkedList::toArrayList` somut yüzeyden silindi (1.4 alt-notundaki yol:

> `new ArrayList($linkedList)` — parite kilidi `testDirectConversionParity`).

> Test göçleri yön-değişikliği kuralıyla (kilit silinmedi, çevrildi):

> LinkedListTest, EnumerableAdvancedTest (testToList), EnumerableComparerTest,

> EnumerableRegressionTest (hash terminali 4 test → toCollection),

> DictionaryTest (ad). Yüzey kilidi: `testRemovedTerminalSurfaceLocks`

> (arayüz + gövde birlikte). Flow muhafızı `ghostToList` →

> `ghostToCollectionLinkedList` (etiket benzersizlik kuralına uydu).

> KAPI: analyse 0 + flow 25/25 + 1285 test / 158 360 assertion.

> KALICI DERS: foreach üzerinden kurulan flow muhafizi SAHTE-YEŞİL üretir —

> `foreach ($c as $v) { $v->ghost(); }` daralma `CollectionInterface<T>`'e

> düşse de çalışır (her iki tip de `TValue` verir). Muhafızın TEMIZ ayağı

> hedef tipe ÖZGÜ metot olmalı (`$l->addFirst(9)` — yalnız LinkedList'de var);

> daralma düşünce metot tanrısız kalır, 2. yön assert kırılır. Negatif kontrol

> koşuldu: arayüz+gövde docblock birlikte `CollectionInterface`'e sabitlenince

> muhafız kırmızıya düştü (exit 1).> **UYGULAMA NOTU 10.11.2026 (F.25-C, sequenceEqual — B1 REVİZE + B2):**

> Kullanıcı kararı: anahtar ayağı KALKMIYOR, OPSİYONEL oluyor (PHP'de

> sözlük dışında da anahtarlı diziler karşılaştırılmak istenebilir).

> Final imza: `sequenceEqual(iterable $second, ?EqualityComparerInterface

> $equalityComparer = null, bool $compareKeys = false): bool` — eşitlik

> tarafında callable YOK (madde 2.11; öneriye giren `|callable` reddedildi,

> Stack::contains emsali), `$comparer` → `$equalityComparer` adlandırıldı.

> Varsayılan `false` = LINQ değer semantiği; `true` = pozisyon bazında

> anahtar da ölçüde (LINQ'dan bilinçli genişleme — madde 1.8 `remove`

> emsali: "neden sende var"a peşinen cevap). **Anahtar ölçüsü (A kararı):

> değerlerle AYNI `$equalityComparer`** (null → default) — Value'nin (k,v)

> iki ayaklı kalıbıyla hizalı; ikinci bir ölçü politikası (`===`) reddedildi.

> B2: yürüyüş SequenceHelper'a devredildi; mimari iki katman —

> `sequenceEqual` → `sameSequence` (politika kapısı: EC + değer [+anahtar] +

> sayım fabrikaları) → `walk` (ham motor; ValueEqualityComparer'ın kapısız

> yolu). Sayım kısayolu `walk`'a iki opsiyonel `?\Closure $countA/$countB`

> olarak indi: motor sayılabilirlik kavramını BİLMEZ, fabrikaları çağıran

> taraf devreder; biri null ise kısayol sessizce devre dışı kalır ve sonuç

> yine doğru. İlk denemede sequenceEqual doğrudan walk'a bağlanmıştı —

> probe, `sameSequence`'in src'de hâlâ ölü olduğunu gösterdi (madde 52

> "kullanıcı setini tara"); DONMUŞ B2 kararı ("ölü sameSequence gerçek

> tüketici kazanır") kapı-kapı mimarisiyle kapandı. M6 kimlik kısa yolu

> (`_factory ===`) korundu. Kapı: analyse 0 + flow 25/25 (dönüş `bool`,

> yalnız parametre eklendi — yeni ghost gerekmedi) + 1295 test / 158 382

> assertion. KALICI DERS: "X'i devret" kararı, X'in hedef kapı üzerinden mi

> ham motora mı bağlanacağını söylemiyor; faz dosyasındaki GEREKÇE cümlesi

> ("ölü kod gerçek tüketici kazanır") bağlanacak kapıyı belirler — uygulama

> öncesi o cümleyle çelişki probe'la denetlenmeli.

> **REVİZYON 19.12.2026 (F.34, kullanıcı kararı — KARAR: PQ kapsam
> DIŞI, `toCollection` 10 case'ta kalır).** 18.12'deki "PriorityQueue
> EKLENECEK, ayrı faz F.34" notu uygulandı ve ölçüm RED ile
> sonuçlandı. Üç engel; ikisi bu maddenin sözleşmesini bozuyor
> (kanıt: `phases/F.34-collectiontype-priorityqueue.md` §Keşif +
> `workspace/f34_probe.php`):
>
> 1. **Eleman tipi.** 10 case'ın TAMAMINDA akışın eleman tipi
>    çıktıya birebir taşınıyor (ölçümde `['c','a','b']` → her tipte
>    `c,a,b`). PQ ctor'u `iterable<array{0:TValue,1:TPriority}>`
>    bekliyor; düz akışta `InvalidArgumentException`. Yani
>    `toCollection(PQ)`, çağıranın akış eleman tipini ZORLA
>    değiştirir — hiç yazılmamış ama 10/10 çalışan sözleşme
>    istisnalı hale gelir.
> 2. **Dönüş tipi BC değil.** PQ `CollectionInterface` uygulamıyor
>    (PQ-K2 bilinçli). Case eklemek arayüz imzasını
>    `CollectionInterface|PriorityQueue` yapmak zorunda; dönüş
>    tipini GENİŞLETMEK geriye dönük uyumlu değil — yayından sonra
>    `CollectionInterface $c = $e->toCollection($t)` yazan çağıran
>    PQ dalında runtime TypeError alır.
> 3. **Options.** `acceptsComparer()` yalnız Sorted* (enum docblock +
>    README tablosu öyle diyor); PQ ctor'u comparer alıyor. Dahil et
>    → "yalnız Sorted*" yalan olur. Hariç tut → `toCollection(PQ)`
>    yalnız invariant ile üretir, invariant ICU ister (F.30),
>    intl'siz makinede `NotSupportedException`.
>
> KAZANÇ KARŞILAŞTIRMASI: doğrudan ctor yolu
> `new PriorityQueue($e, Comparer::ordinal())` bugün çalışıyor VE
> comparer taşıyor — `toCollection(PQ)`'dan işlevsel olarak daha
> yetenekli. Terminal yüzey bir şey katmıyor, iki sözleşme bozuyor.
>
> KURAL: `CollectionType`, `CollectionInterface` uygulayan tiplerin
> enum'ı olmaya devam eder. PQ bir collection DEĞİLDİR (PQ-K2'nin
> doğal sonucu); enum'a case olarak girmesi o kararı değiştirmez.
> v1.1'de iki tipli terminal yüzeyi açılacaksa o günün sorusu case
> eklemek değil, `toPriorityQueue(?ComparerInterface $comparer):
> PriorityQueue<T,TPriority>` gibi AYRI bir metot — eleman tipi
> dönüşümü (T → pair) o imzada açıkça görünür olur.

### 2.18 src'de SPL storage YASAK — İPTAL (21.10.2026; yerine 2.19: tip kaldırma)

> **İPTAL NOTU (21.10.2026, kullanıcı kararı):** "donuştur" yolu terk edildi —
> iki tip de **tamamen kaldırılıyor** (madde 2.19). Aşağıdaki orijinal karar
> gerekçeleri (== dürüstlüğü, 1.7 uyarısının aşılması) 2.19'a taşındı.
> Faz 2c "SPL arınma" olarak İPTAL; yerini F.20 "tip kaldırma" aldı.

Gerekçe (probe 20.10, workspace/spl_probe.php): SplFixedArray FARKLI içerikle `==` → TRUE (internal storage property-karşılaştırmasına girmez; `<=>` de 0). FixedArrayList'in tek state'i SplFixedArray olduğundan `new FixedArrayList([1,2]) == new FixedArrayList([3,4])` BUGÜN true — 4.10 "== dürüstlüğü" ilkesinin canlı ihlali. SPL'i property taşıyan sınıfta da aynı tuzak (Holder probe'u). Düz array'de PHP tutarlı.

Karar: FixedArrayList → düz array + capacity; ObjectStorageSet → spl_object_id anahtarlı düz array + `isset` + `===` (probe: O(1) çalışıyor; array elemanları nesneyi canlı tuttuğu için set içindeyken id yeniden-kullanım çakışması yapısal olarak imkânsız). Madde 1.7'nin "id-array'e geçme, C'den yavaş olur" uyarısı DOĞRULUK karşılığı aşıldı; kapı: tools/benchmark.php A/B (ObjectStorageSet add/contains/intersect, FixedArrayList append), belirgin regresyon changelog'a dürüst beyan. Kazanım: src'de SPL storage SIFIR (1.6 ilkesi fiilen pekişir), `==` dürüstlüğü yapısal.

### 2.19 Tip kaldırma: FixedArrayList + ObjectStorageSet + toSplFixedArray — KARAR (21.10.2026, kullanıcı kararı; F.20)

Kullanıcı gerekçesi: "FixedArrayList bellek/performans katmıyordu, kaydırma performansı çok düşüktü; ObjectStorageSet'in tek avantajı SPL'nin C hızıydı — HashSet'in varsayılan eşitliği zaten spl_object_id + === ile identity çalışıyor, sadece object tutan bir HashSet iş görür."

Probe kanıtı (21.10, workspace/f20_probe.php + f20_micro.php; Win WAMP 8.5.11, n=100k, warmup+medyan 5, anti-DCE; kural 34):
- **FAL vs ArrayList (kaydırma, n=20k, 500 op):** insert(0) 613,7 ms vs 17,6 ms (**34,8× yavaş**); insert(n/2) 461,9 vs 17,4 ms (**26,6×**); removeAt(0) 304,4 vs 15,9 ms (**19,1×**). Append: 7,8 vs 4,2 ms (1,9× yavaş). FAL yalnızca bellekte önde: 16,6 B/öge vs 45,4 B/öge.
- **== dürüstlüğü (4.10):** `FixedArrayList([1,2]) == FixedArrayList([3,4])` → TRUE (canlı bug, SplFixedArray internal storage tuzağı; 2.18 probe'u doğruladı). ArrayList → false (doğru).
- **OSS vs HashSet<object> (identity):** add 5,3 vs 18,6 ms (OSS 3,5× hızlı); contains 5,8 vs 19,8 ms (3,4×). ANCAK **OSS remove 3255 ms vs 19,5 ms (167× yavaş); intersectWith 822 vs 38 ms (21×)**. Mikro-probe: yavaşlık SPL'nin KENDİSİNDE — saf SplObjectStorage offsetUnset 3184 ms (id-array unset: 3,3 ms). Neden: SplObjectStorage = hash table + ikili bağlı liste; her unset = liste koparma + bucket repoint (C olsa da O(1) başına yüksek sabit + cache-miss); remove/intersect ağırlıklı iş yükünde felç.
- **Bellek (object set, 100k):** OSS 69,3 B/öge vs HashSet 43,3 B/öge.
- **Kanal analizi:** OSS'nin üstün olduğu tek senaryo add/contains; remove/intersect'te fiyasko. HashSet<object> her senaryoda dengeli. "Sadece object tutan HashSet" iddiası kodda doğru: DefaultEqualityComparer object'te spl_object_id + === (F.11-pre + F.18).

Kararlar:
1. `FixedArrayList` SİLİNİR. Yerine: ArrayList (dense array, splice O(n) ama C-seviyesi; FAL'den 19-35× hızlı kaydırma). Kapasite yeteneği gerekmiyordu (kullanıcı: "anlamsız").
2. `ObjectStorageSet` SİLİNİR. Yerine: `HashSet<object>` (varsayılan EC identity) veya sıra garantisi gerekiyorsa `OrderedSet<object>`. Bilinçli bedel: add/contains'de ~3,4× yavaşlama (186-198 ns/op — mutlak olarak hâlâ çok hızlı); karşılığında remove 167×, intersect 21× HIZLI + bellek 1,6× küçük + 1.6 ilkesi fiilen pekişir.
3. `LinkedList::toSplFixedArray()` ve `Enumerable::toSplFixedArray()` KALKAR (2.17 to* yüzeyinin parçası; SPL tipini dışa veren son iki kapı). Kullanıcı geçişi: `->toArray()` sonra gerekirse kendi SplFixedArray'ni yapsın — kütüphane SPL tipi ÜRETMEZ.
4. `CollectionHelper::floatLeft/floatRight` silinir (tek tüketici FAL); `binarySearch`/`sentinelLinearSearch` imzalarından `SplFixedArray` union üyeleri çıkar.
5. Test göçü: ObjectStorageSetTest'in identity sözleşme testleri HashSetTest'e "object identity" bölümü olarak taşınır; kalanı silinir. FixedArrayListTest + UtilsTest float testleri silinir.
6. Etki: DECISIONS 1.5 REVİZE (envanter 12→10 koleksiyon); 1.6 pekişir (src'de SPL storage SIFIR + SPL tipi ÜRETİMİ sıfır); 1.7 geçersizleşir (tip yok); 2.18 İPTAL. CollectionInterface/README/structure docblock'larındaki iki tip ve "Madde 6 istisnası" referansları temizlenir.

### 2.20 ArrayList .NET yüzey seti + find/findLast rename — KARAR (23.10.2026, kullanıcı kararı; UYGULANDI `82b32a7`, F.21-1c)

.NET `List<T>` kaynak kodu (System.Private.CoreLib `List.cs`) satır satır
karşılaştırıldı. Karar: ArrayList kütüphanenin BİRİNCİ tipidir (en çok
kullanılacak sınıf); işleri kolaylaştıracak yüzey .NET'ten alınır,
"Enumerable'da var" gerekçesiyle reddedilmez — koleksiyon üzerinden
doğrudan kullanım meşrudur.

Alınan set (overload'lar opsiyonel parametreyle tek imzada toplandı):
`findIndex` / `findLastIndex` / `lastIndexOf` / `exists` / `trueForAll` /
`findAll` / `forEach` / `convertAll` (metot düzeyi `@template TNew`) /
`getRange` / `reverse` / `sort` / `binarySearch`.

- `sort` varsayılanı `Comparer::ordinal()` (kullanıcı kararı: deterministik
  + hızlı); culture isteyen `Comparer::culture('tr')` geçirir. Callable
  serbest (2.11). `usort` stabil (PHP 8+).
- `binarySearch` varsayılanı `ordinal` (sort ile tutarlı); motor
  `CollectionHelper::binarySearch`; bulunamayıp `~insertIndex` döner
  (.NET sözleşmesi). "Liste aramaya göre sıralı olmalı" docblock sözleşmesi.
- `getRange` sınır sözleşmesi `removeRange` ile birebir (2.10 sonrası
  .NET RemoveRange uyumu: `count<0` → count hatası, index `[0,size]`,
  taşma → count hatası, `count=0` → boş/no-op).
- `lastIndexOf` eşitlik ölçüsü `indexOf` ile aynı kaynak
  (`EqualityComparer::Default()`, Equatable'a saygılı).
- `forEach` .NET'ten BİLİNÇLİ sapma: `_version` fail-fast YOK (madde 4.10);
  PHP foreach by-value (COW) — eylemin eklediği öğe bu iterasyona yansımaz,
  canlı listede durur (probe + test kilidi).
- Alınmayanlar: `Reverse(index,count)`, `Sort(index,count,comparer)`,
  `FindIndex(int,...)` aralık overload'ları — `getRange` + tam metot
  deseni yeter; PHP overload'suzluğunda parametre şişirmesi okunurluğu
  bozardı.

REDDEDİLENLER (kullanıcı onayı 23.10):
- `Capacity` / `EnsureCapacity` / `TrimExcess` / `List(int capacity)`:
  .NET bunları sabit-uzunluklu `_items[]` + `_size` çifti için taşır; PHP
  dizi motoru kapasiteyi saklar — dışa kapasite beyanı anlamsız sözleşme
  üretir.
- `CopyTo`: PHP dizi değer-semantiktir; `toArray()` zaten kopyadır.
- `Slice`: `getRange` alias'ı — çift yüzey.
- `AsReadOnly`: ayrı salt-okunur tip gerektirir → F.21 yeni tip yasağı.
  "ReadOnly koleksiyonlar" başlığı ayrı değerlendirmeye açık (kullanıcı
  notu 23.10).

RENAME (yayın öncesi kırılma bedava): `ArrayList::firstOrNull` → `find`,
`lastOrNull` → `findLast` (.NET `Find`/`FindLast` karşılığı; alias
EKLENMEDİ — yayın öncesi tek doğru ad taşınır). Kapsam YALNIZ ArrayList:
Enumerable zincirindeki `firstOrNull`/`lastOrNull` LINQ karşılıklarıdır,
kalmaz; LinkedList'in kendi metotları kendi oturumunda değerlendirilir.
---

### 2.21 Koleksiyon iterator yüzeyi: sahte-OuterIterator YOK + model kararı — KARAR (23.10.2026, kullanıcı kararı; UYGULANDI `8cbd669`, F.21-1d)

Model kıyaslama turu kararı (kullanıcı: "birkaç model üzerinden ölçerek
karar vereceğiz"; kanıt: workspace/f21it_behavior.php + f21it_bench.php):

- **MODEL:** Koleksiyon iterator'ları sınıf-tabanlı snapshot modelinde
  kalır. Generator GEÇİŞİ REDDEDİLDİ — 5,6x hızlı ölçüldü (200k: 5,0 vs
  28,1 ms) ama `elementAt`/`elementAtOrNull` ArrayAccess ve `count()`
  Countable O(1) hızlı yollarını öldürüyor (Enumerable tüketici kanıtı).
  Koleksiyon-referanssız veri-alan model de RED — `count()` donar,
  `Enumerable::count`/`tryCountCalculate` mutasyon sonrası bayat sayı
  sızdırırdı (sessiz yanlışlık).
- **YÜZEY KURALI:** `OuterIterator`/`getInnerIterator()` yalnizca GERCEK
  iç-iterator saran sınıflarda meşrudur (CachedIterator, SelectIterator
  vb. — tryCountCalculate zinciri bunlar için var). Koleksiyon
  iterator'ları (ListIterator, LinkedListIterator) koleksiyon SARAR, iç
  iterator SARMaz; bu sınıflarda OuterIterator SAHTE SÖZLEŞMEDİR
  (getInnerIterator kendi tipinden taze nesne üretiyordu) — KALDIRILIR.
  Emsal: ListIterator `8cbd669` ile kapandı; LinkedListIterator kendi
  tip oturumunda uygulayacak.
- **getList() TİP-ÖZEL GERİ-ERİŞİM KAPISI YOK:** iterator, sarılan
  koleksiyonu dışarıya vermez (sıfır tüketici kanıtı; çağıran koleksiyonu
  zaten elinde tutar). İç yapı sızıntısı kriterinin iterator ayağı.
- **KORUNANLAR:** Countable (CANLI sayım — rewind'tan bağımsız),
  ArrayAccess (salt-okunur), SeekableIterator, ReversedCopyInterface —
  hepsinin src'de kanıtlı tüketicisi var. Rewind tazeleme semantiği 4.10
  gereği AYNEN: her yeni iterasyon taze görüntüyle başlar; tur içi
  mutasyon görünmez, tur sonrası taze tur görür.
  [NOT 23.10 gece: rewind-tazeleme cümlesi 4.10 REVİZYON ile geçersizleşti (iterasyon canlı). Bu maddenin yüzey kararları (sahte-OuterIterator YOK, geri-erişim kapısı YOK, Countable/ArrayAccess/Seekable/ReversedCopy korunur) GEÇERLİDİR.]
- Yan bulgu (B-2, faz dosyasında): indexOf scalar hızlı yolu EC B2
  Equatable devrini kırdığı için GÜVENSİZ (probe f21it_b2probe.php);
  81x kazanç güvenli değilse ALINMAZ (EC tek kaynak).
- **Generator gecisi (madde 4.12, 24.10.2026):** koleksiyon iteratorlarinin
  generator tabanina tasinmasi karari bu yuzey kurallarini gecersiz kilmaz;
  getInnerIterator silinme karari kalici, Countable/ArrayAccess/
  SeekableIterator yuzeyleri ise generator gecisinde dusulecek yuzeylerdir
  (LinkedList F.21-2'de sinif-iterator kaldi — 4.12 UYGULAMA NOTU).
  [UYGULAMA NOTU 26.10 — F.22 E-2 `5abc4eb` (kullanici karari 26.10): Generator gecisi ArrayList + LinkedList'ta UYGULANDI; iki sinif-iterator da (ListIterator, LinkedListIterator) SILINDI. Yuzey envanteri gerceklesti: Countable/ArrayAccess/SeekableIterator dustu (sayim artik koleksiyonun canli count()'u — countFn kanali; elementAt/takeLast hizli yollari fallback'e duser, davranis dogru hiz duser — olcumde gorunur kayip YOK cunku zincirler zaten fabrika modelinde). ReversedCopyInterface avantaji BILINCLI GOZARDI (kullanici: "uzerinde calisip baska cozum uretecegim") — reverse/takeLast zincirleri ReverseIterator/TakeLastIterator fallback tamponuyla dogru calisir (kilitli); arayuz ve Enumerable tarafi fallback dallari DURUYOR (Enumerable motor iterator'lari — KvpArrayIterator/RangeIterator/RepeatIterator — hâlâ uygular). Bu madde yalniz KOLEKSIYON iterator yuzeyi icin gecersizlesmistir; Enumerable ailesi kapsam disi.]

---
### 2.22 ArrayList arama/erişim kapanışı: indexOf O(n) KABUL + elementAtOrNull→index rename — KARAR (23.10.2026, kullanıcı kararları; UYGULANDI `f648d54`, F.21-1e)

İki kapanış kararı (F.21 ArrayList askı bulguları B-2 ve B-8):

- **B-2 — indexOf scalar hızlı yolu RED (O(n) kabul).** Aday: scalar girdide
  `array_search(..., true)` (ölçülen kazanç 81x: 1321→16,4 ms, contains(son)
  ×300 @100k). Probe (`f21it_b2probe.php`) GÜVENSİZLİĞİ kanıtladı: EC'nin B2
  simetrik Equatable devrini `array_search` yapamaz — listede `equals(int)`
  ezen Equatable varken EC `indexOf(7)=1` der, hızlı yol `-1` derdi (Vaka 1).
  Alan-tabanlı "listede Equatable yok" bayrağı da `==` zehri (madde 2.16:
  mutasyonla değişen alan `==`'i kırar — Vaka 2). KURAL: EC tek eşitlik
  kaynağıdır; eşitlik-motorunu baypas eden hızlı yol, kazanç ne olursa olsun
  ALINMAZ (madde 2d-1b: "bu olmasa ne olurdu?" — doğru cevap: yanlış cevap).
- **B-8 — `ArrayList::elementAtOrNull` → `index` RENAME.** Ad iki yanlıştı:
  (a) `elementAt` LINQ'de SIRA temelli operatördür, bu metot O(1) rastgele
  erişim; (b) `key: mixed` parametresi + `array_key_exists` sözlük erişimi
  reklam ediyordu — oysa ArrayList LİSTEDİR (list invariant'ı, B-10). Yeni
  imza `index(int $index, bool $includeKey = false)`: parametre `int` (liste
  indisi), sınır kontrolü indis-aritmetiği (`< 0 || >= count`), aralık dışı →
  NULL (*OrNull ailesi, madde 4.5). Yeni ad `offsetGet`/`removeAt`/`insert`
  ile aynı indisi konuşur. ALIAS YOK (yayın öncesi kırılma bedava — 2.20
  kalıbı). KAPSAM YALNIZ ArrayList: `Enumerable::elementAtOrNull` + arayüzü
  LINQ karşılığıdır, DOKUNULMADI. Null-oge testi: sınır kontrolü `isset`
  DEĞİL indis üstünden (null geçerli indekstedir; KVP ayağı "var"ı ayırt eder).

ArrayList F.21 denetimi B-2/B-8 ile KAPANDI (B-14 `toList` 2.17 yasağı
kapsamında; tip kaydına KAPANIŞ etiketi).

### 2.23 Dictionary F.21-3 kapanışı: removeAndOutValue→removeByKeyAndOutValue rename + getKeys/getValues ctor comparer MİRAS ALMAZ + __clone cache sıfırlama — KARAR (24.10.2026, kullanıcı kararları; UYGULANDI `e05eea8`, F.21-3)

Üç kapanış kararı (F.21 Dictionary denetimi K-3/K-4/K-9):

- **K-9 — `removeAndOutValue` → `removeByKeyAndOutValue` RENAME.** Eski ad `tryGetValue`/`tryAddKeyValue` `try-`önek kalıbını bozuyordu; metot `try*` DEĞİLDİR (null key ATAR, D3) — `removeByKey` ailesindendir. Yeni ad .NET `Dictionary.Remove(TKey, out TValue)` paritesini ve aile üyeliğini birlikte söyler. ALIAS YOK (2.20 kalıbı). Parametre `$outValues` → `$value` (tryGetValue ile tutarlı). KAPSAM: Dictionary + OrderedDictionary + SortedDictionary paritesi (üçü de aynı adı taşıyordu; tek tip rename).
- **K-4 — `getKeys()`/`getValues()` ctor comparer'ını MİRAS ALMAZ (Default kullanır).** Kullanıcı kararı 24.10: `asEnumerable()` S-3 gereği ctor EQ'sını miras alırken `getKeys`/`getValues` almaz; bu BİLİNÇLİ asimetri. Gerekçe: Enumerable ctor'dan comparer kaldırılacak (ayrı iş — o oturuma kadar bu davranış kilit testiyle sabit, yön değişirse test kırılır). Anahtar sorgusunun doğru evi koleksiyonun kendisi (`containsKey` ctor EQ saygılıdır). [KAPANIŞ 24.10.2026, `d5c2fdd`, madde 2.25: beklenen "ayrı iş" yapıldı — `asEnumerable()` de ctor comparer almıyor. BİLİNÇLİ ASİMETRİ ORTADAN KALKTI; iki yol da aynı davranıyor (constructor mirası yok, açık geçirme var). Kararın kendisi trivial olarak doğru kaldığı için metin korunuyor; K-4 artık "asimetri" değil "tutarlı tutum" olarak okunmalı.]
- **K-3 — `Dictionary::__clone` YALNIZ cache sıfırlar (madde 11 REVİZYONU).** Madde 11 "yalnızca LinkedList'e __clone yazılıyor" diyordu; Dictionary ikinci __clone kullanıcısı oldu — ama DERİN KOPYA değil, tuzağı kapatma. `_data`/`_chains` PHP dizi değer semantiğiyle (COW) zaten bağımsız kopyalanır; tek tehlike `_keys`/`_values` cache'idir: içindeki Enumerable/Iterator ORİJİNAL Dictionary'yi işaret eder, klon paylaşınca `getKeys()` klonu değil orijinali okur (P17 kanıtı: klon mutasyonu getKeys'te görünmüyordu). `__clone` cache'i null'lar → tembel taze kurulur. KURAL: içinde koleksiyon-referansı taşıyan tembel cache/iterator alanı barındıran her tip clone'da o alanı sıfırlamak ZORUNDADIR (LinkedList node halkası, Dictionary cache — aynı kök, farklı tedavi).

Serialize/JSON (uygulama özeti — detay faz dosyası tip kaydında): payload `["v"=>1, "d"=>pair listesi]` (+ opsiyonel "c" comparer, madde 3.9); hash'ler payload'a GOMÜLMEZ, unserialize'da yeniden üretilir (madde 3.4); `_keys`/`_values` cache'i payload'a GİRMEZ (madde 3.3); `jsonSerialize()` → `toArray()` (madde 9.8 kapanışı). BİLİNÇLİ KIRILMA: `v`-siz eski payload okunmaz.

### 2.24 HashSet F.21-4 kapanışı: toArray sıra fixi (4.2) + serialize güvenlik paketi + ensureCapacity silindi — KARAR (24.10.2026, kullanıcı kararları; UYGULANDI `c0eb345`, F.21-4)

Beş kapanış kararı (F.21 HashSet denetimi; faz dosyası TİP KAYITLARI / 4):

- **T-1 — `toArray()` tek iç içe döngü (madde 4.2 üçüncü kural tamiri).** Eski gövde iki ayrı döngüydü (`_data` tekilleri, sonra `_chains` zincirleri); `createIterator()` tek iç içe döngü — zincire taşınan öğe foreach'te kendi hash konumunda, `toArray()`da EN SONDA görünüyordu (kanıt: TwoBucket fixture [2,4,1] → foreach [2,4,1] / eski toArray [1,2,4]; `jsonSerialize` → `toArray` ile JSON da etkileniyordu). Varsayılan crc32 ile pratikte çakışma yok (200×5000 rastgele denemede ihlal 0) — ihlal özel zayıf comparer ile görünür; "HİÇBİR ZAMAN" kuralı istisnasız. A/B src'de gerçek gövde ile: tekil 200k 3,88→4,05 ms (~%4 ölçü farkı), karışık 5k farksız. `iterator_to_array` delegasyonu RED (4→27 ms). Test kilidi: karışık vaka (tekil+zincir; saf zincir/saf tekil ihlali YAKALAMIYOR — M1/M3 dersi).
- **Serialize paketi (madde 3.1/3.6/3.8/3.9; Dictionary `e05eea8` kalıbı).** `Serializable` + `serialize()/unserialize()` silindi (3.1). Payload `["v"=>1, "d"=>öğe listesi]` (+ opsiyonel `"c"` comparer NESNESİ); hash'ler unserialize'da `addIfNotPresent` ile yeniden üretilir (3.4); `v` + yapı doğrulama + InvalidArgumentException (3.8); default hiç yazılmaz → `EqualityComparer::reference()` singleton'ı round-trip'ta korunur (2.16 `===` hızlı yolu kilidi). KAPANAN GÜVENLİK AÇIĞI: eski `cmp` alanı sınıf adını STRING gömüyor ve `new $cmp()` ile inşa ediyordu — `allowed_classes => false` ile bile istenmeyen sınıfın ctor'u tetiklendi (madde 3.8 "string gömmek YASAK" fiilen ihlaldi; probe K4). Yan kapananlar: singleton kimlik ölümü, ctor parametreli comparer'ın sessiz semantik değişimi, ölü `c` (count) alanı. BİLİNÇLİ KIRILMA: `v`-siz eski payload okunmaz.
- **`ensureCapacity` SİLİNDİ** (boş gövde `return $this->_count`, sıfır tüketici — 2.20 RED emsali). **capacity ctor parametresi KALIYOR** (karar 4a: Dictionary paritesi, bilgi amaçlı; negatif ATIYOR — `ArgumentOutOfRangeException`; Dictionary aynı hatada `InvalidArgumentException` atıyor, iki kalıp ayrı: HashSet'in kendi istisna hiyerarşisi korundu, parite farkı changelog'da).
- **Madde 2.12 tam uygulandı:** ctor default comparer'ı SAKLAMIYOR (`null` = default tek kaynak); 5 sıcak yol okuma noktası + `equalityComparersAreEqual` null-güvenli. `testConstruct` bu yöne çevrildi.
- **Iterator sınıf kalır** (4.12'ye bağlı; `Countable` gerçek tüketicili — `tryCountCalculate` ilk kapısı, count 1,7 vs 10,7 ms). 2.21 yüzeyi zaten temizdi. `__clone` YOK ve GEREKMİYOR (COW bağımsızlığı kanıtlı; koleksiyon-referansı taşıyan tembel cache yok — 2.23 kuralı kapsamı dışı, test kilitli).

Dokunulmayan kayıt: `isSubsetOf` son satırı `unfoundCount >= 0` ölü koşulu .NET kaynağının birebir kopyası (parite); `checkUniqueAndUnfoundElements` içinde `new self()` (HashSet final değil — davranış doğru, F.21 kapsamı dışı); DECISIONS 2.12 adlandırma notu yukarıda. Test: HashSetTest 21→37 (+16) + 2 fixture (FixedHash, TwoBucket). Kapı: analyse 0 + flow 22/22 + 978 test / 157 004 assertion.

### 2.25 F.21-5 kapanışı: Enumerable STATELESS uygulaması — max()/min() ctor devri YOK + asEnumerable() mirası KALKTI (açık geçirme) — KARAR (24.10.2026, kullanıcı kararları; UYGULANDI `d5c2fdd`, F.21-5)

Madde 2.3'ün uygulaması. **Tip denetimi DEĞİL** — tip-dışı altyapı işi (F.21 tip sırasının 5/10'undan önce bilerek alındı). İki ek karar 2.3'ün metninde yoktu, bu oturumda verildi:

- **K-1 — `max()`/`min()` ctor CMP'sini DEVRETMEZ; varsayılan yerleşik karşılaştırmaya düşer.** Kullanıcı onayı 24.10. Gövdede `$comparer === null` yolu PHP'nin yerleşik `>` / `<` dalına iniyor; STATELESS sonrası her boş comparer bu yola düşer. Eski: `SortedSet(desc)->asEnumerable()->max()` ctor CMP ile çözüyordu. Yeni: yerleşik. Özel sıralı max isteyen `max(null, $cmp)` yazacak. Gerekçe: 2.3'ün durumsuzluk ilkesinin doğal sonucu — istisna koymak state'i geri sokardı.
- **K-2 — 6 yapısal tipin `asEnumerable()` ctor comparer MIRASI KALKTI; sözleşme AÇIK GEÇİRME.** Eski: `$hs->asEnumerable()->distinct()` ctor EQ'sıyla çalışıyordu (`$equalityComparer ?? $this->_comparer` köprüsü). Yeni: `$hs->asEnumerable()->distinct($hs->getComparer())`. 12 uygulayıcının (10 koleksiyon + Grouping + RangeIterator) imzası parametresiz. Gerekçe: 2.3'ün kanıtlı kararı — stateful taşıma, zincire sonradan giren veride (`concat`) sessiz yanlışlık üretiyordu.

**Söküm envanteri:** Enumerable'da 2 alan + ctor 2 parametre + `wrap()` 2 parametre silindi; `derive()` durum taşımıyor; 25 fallback satırı kalktı (13 EQ `$comparer ??=` + 2 EQ `$equalityComparer ??=` + 10 CMP `$comparer ??=`); `order` ailesi (6 yer) `OrderedEnumerable`'a state devri yapmıyor; `AsEnumerableInterface::asEnumerable()` parametresiz + F.17/F.18 docblock'u STATELESS sözleşmesiyle değişti.

**Uygulama öncesi kanıt (25/25 null-güvenli):** her fallback satırının nihai hedefi tek tek izlendi — hiçbiri çökme üretmiyor. EQ zinciri boşu `HashSet` ctor'a (okuma noktası fallback, madde 2.12) veya `Lookup` ctor'a (açık `EqualityComparer::Default()`) bırakıyor; `toHashSet`/`toDictionary` koleksiyon ctor'ları null kabul ediyor; `containsItem`/`sequenceEqual` gövdelerinde zaten açık varsayılan satırı var. CMP zinciri `OrderedIterator` ctor'unda `?? Comparer::Default()` ile çözülüyor; `maxBy`/`minBy` gövdesinde açık çözüm var. Bu denetim olmadan dokunmak "tip hatası yerine sessiz semantik değişim" riskiydi.

**Test göçü:** `EnumerableComparerTest` STATELESS kilitlerine YENİDEN YAZILDI — yüzey kilidi (reflection ile parametre sayıları), durum kilidi (alanların yokluğu), zincir sızma kilidi, per-call davranış kilitleri. `EquatableComparerTest` "Madde 0" bölgesi açık geçirmeye göçtü; `OrderByDefaultComparerTest` per-call'a çevrildi. 978→985 test, 157 004→157 029 assertion.

**KAPANAN BEKLENTİ:** madde 2.23 K-4'ün "bilinçli asimetri"si ortadan kalktı (K-4 altına KAPANIŞ notu düşüldü).

**4.12'ye etkisi:** M6 fabrika modelinin ön koşulu tamam — state, M6'nın yeniden yazacağı `derive()`/`_iterable` yüzeyinden söküldü. Sıra M6 uygulamasında.

**Ders (test ayırt ediciliği):** "X miras alınmıyor / sızmıyor" testi, X'in sızmamasını tek başına kanıtlamaz — aynı testte pozitif kontrol (açık geçirmeyle ÇALIŞIYOR) da olmalı. F.21-5'te üç ayrı yerde bu ayrım yapıldı.

KAPI: analyse 0 + flow 22/22 + 985 test / 157 029 assertion + `php -l` tüm src/tests/tools temiz.

### 2.26 capacity ctor parametresi KALKIYOR: Dictionary + HashSet — KARAR (27.10.2026, kullanıcı kararı; F.25-K1)

F.25 envanter tartışmasında (C işi — toCollection options sözleşmesi öncesi) kullanıcı sorusu: "capacity'yi kullanmamızı gerektirecek her şey (bucket sistemi, FixedArrayList) temizlendi; gerçek kullanım gerekçesi var mı?" Kanıt (probe 27.10, Reflection + satır dökümü): parametre iki ctor'da da yalnızca negatiflik doğrulaması yapıyor, hiçbir alana saklanmıyor, hiçbir yere aktarılmıyor — docblock itirafı: "bilgi amaçlı; büyüme C tarafında otomatik". Tek gerçek tüketici 8 Enumerable iterator'ındaki `capacity: $iterator->count()` çağrısı; ctor değeri çöpe attığı için çağrılar no-op — F.11 öncesi "kovayı önceden boyutlandır" döneminden vestijyal kod.

Kararlar:
1. Yeni imzalar: `HashSet(?iterable $collection = null, ?EqualityComparerInterface $comparer = null)`, `Dictionary(?iterable $enumerable = null, ?EqualityComparerInterface $comparer = null)` — 10 tipin 8'inin ctor deseniyle (iterable + comparer) hizalı.
2. **Karar 4a (madde 2.24) REVİZE:** "capacity KALIYOR (Dictionary paritesi)" gerekçesi geçersizleşti — parite kendi içinde yarım (8 tipte hiç yoktu) ve "var olanı sebepsiz çıkarma" muhafazakârlığı, etkisi sıfır bir parametrenin exception sözleşmesini taşıyamaz.
3. **toCollection options sözleşmesine capacity GİRMEZ** (2.17 uygulama revizyonu): etkisiz parametreyi fail-fast anahtar sözleşmesine dahil etmek "sessiz yok sayma yok" ilkesinin ruhuna aykırı.
4. Test göçleri (göç kuralı: yön değişti, kilidi tersine çevir + pozitif kontrol): DictionaryTest::testNegativeCapacityThrows → testCapacityParameterRemoved (yüzey kilidi: ctor parametre adları [enumerable, comparer] + `new Dictionary(null, $comparer)` pozitif kontrolü + `new Dictionary(null, -1)` → TypeError). HashSetTest::testSurfaceLocks'taki 4a kilidi tersine döndü (capacity parametre listesinde OLMAMALI; `new HashSet(null, -1)` → TypeError).
5. Pozisyonel çağrı göçleri: `new HashSet(items, 0, cmp)` → `new HashSet(items, cmp)`; `new Dictionary(items, null, cmp)` → `new Dictionary(items, cmp)` (src: StringEqualityComparer docblock örnekleri, Enumerable::toHashSet; tests: HashSetTest, DictionaryTest, EquatableComparerTest, ComparerTest, FullRangeHashRegressionTest, DictionaryCollisionRegressionTest; EnumerableRegressionTest tarihî yorumu güncellendi).
6. 8 iterator (Distinct/DistinctBy/Except/ExceptBy/Intersect/IntersectBy/Union/UnionBy): Countable dallanması kalktı, tek yol `new HashSet(comparer: ...)`; `use Countable` importları yalnız başka Countable tüketici yoksa silindi.
7. ArgumentOutOfRangeException docblock'undan "negative capacity" örneği çıkarıldı (sınıf diğer kullanımlarla yaşıyor); README exception ağacındaki "capacity" sözcüğü çıkarıldı.
8. Yan kapanan tutarsızlık: aynı "Capacity must not be negative" sözleşmesi Dictionary'de InvalidArgumentException, HashSet'te ArgumentOutOfRangeException atıyordu (2.24'ün "iki kalıp ayrı" notu) — parametre kalkınca çelişki kendiliğinden kapandı.

### 2.27 EnumHelper SİLİNDİ, EnumTrait planı RED — KARAR (11.11.2026, kullanıcı kararı; F.26-F2)

Kullanıcı itirafı ile kök neden netleşti: EnumHelper, PHP 8.1 öncesi "sınıf constant'ları ile simüle edilen enum" döneminden kalma bir yardımcıdır; native enum'a körlemesine adapte edilmişti. Oysa native enum zaten iterable kapıya sahip: `MyEnum::cases()` dizi + `Enumerable::wrap(cases())` ile akış ÜRETKENİN KENDİSİyle (`MyEnum` instance'ları) çalışılır. Sıfır tüketici (src+tests+tools taraması: yalnız kendi sınıf tanımı) + F.15'te silinen `#[Flag]` ailesinin "trait planlanmıştı" bahanesiyle hayatta kalan enkazı.

Tartışılan B seçeneği (EnumTrait + EnumHelper'ı birlikte yaşatma) reddedildi. Gerekçeler:
- Yapısal bağ: trait, helper'ın ince sarmalayıcısı olurdu (ör. `toInt()` → `convertToInt()`); "helper'ı silip trait'i tutmak" seçenek değil, ya ikisi ya hiç.
- Semantik gerileme: trait'in `asEnumerable()` tasarımı `name=>value` SKALER haritası üretiyordu; akışta enum instance'ı kaybolur, `where(fn(MyEnum $c) => ...)` yazılamaz. `wrap(cases())` üstün durumda.
- Taslak kusurları (yaşatma yolu tartışılırken tespit, kayıt düşüldü): `getKayValuePair` typo; `checkEnumValue` loose `in_array` (int-backed'da `"20"` true); non-backed'da "değer mi isim mi" çift anlamlılığı; `toInt()` içinde `$this instanceof IntBackedEnum` — F.4-4'te PHPStan 2.2 "class not found" nedeniyle BİLİNÇLİ kaçınılan kalıbın geri gelişi; `EnumerableInterface|iterable` gereksiz union; `@mixin UnitEnum` trait üzerinde işlevsiz.

Kararlar:
1. `src/Utils/EnumHelper.php` SİLİNDİ. EnumTrait EKLENMEDİ; alias/deprecation penceresi YOK (v0.x, BC serbest).
2. İleride gerçek kullanıcı talebi olursa EnumTrait AYRI fazda, doğru tasarlanır: `asEnumerable()` case'leri yayar (skaler harita DEĞİL), İngilizce adlandırma, strict kontroller, PHPStan-safe `toInt()` (`BackedEnum + is_int($value)` kalıbı), tam test + README. Ölü kodu meşrulaştırmak için değil, somut talep için.
3. Emsal zinciri: `ensureCapacity` (2.24), `capacity` parametresi (2.26), `ObjectStorageSet` (2.19), `#[Flag]` (F.15) — sıfır tüketici kanıtı tek başına yeter.

Kapı: analyse 0 + flow 25/25 + 1295 test / 158 382 assertion (silme öncesi baseline ile kimlik; EnumHelper testleri YOKTU, test göçü gerekmedi).

### 2.28 Enumerable motoru göcü (Deneme kopyası) + sözleşme: parent kalktı, Entry ailesi, KeyConflict — KARAR (12.11.2026, kullanıcı kararı; F.27 G0..G6)

Kullanıcı `C:\works\Projeler\Deneme-GekCollections` kopyasında Enumerable tarafını baştan yazdı. ReversedCopy arayışı (2.21 uygulama notu + 4.12 E-2 EK BULGU "kullanıcı alternatif çözüm arayışında") bu yazımda ÇÖZÜLDÜ.

KARAR: geliştirmeye kopya üzerinde DEVAM YOK (test/PHPStan/flow kapıları yok). Motor, ana repoya parça parça göç ettirilir (F.27, G0..G6 sabit sıra); her modül kendi commitinde, üçlü kapı YEŞİL kalarak.

Kanıtlar (11.11 A/B benchmark, aynı platform PHP 8.5.11, medyan 2 tur; tam tablolar `phases/F.27-enumerable-motor-gocu.md`):
- where/select: 2,03x–2,86x; cache 2,89x; concat 4,45x (n=100k).
- order/thenBy: 1,27x–1,55x (n=50k); set/group/join: 1,25x–1,70x.
- İki GERİ satır (göçe gömülü borç): B1 orderByDesc yavaş yolu (G3'te), B2 toDictionary çift-sorgu deseni (G5'te).

Sözleşme kararları (yeni `EnumerableInterface`):
1. Tek-akis callable'ları YALNIZCA İKİ parametre alır ($value, $key); üçüncü parametre `parent` KALDIRILDI. Biriktirici callable'lar doğal imzasında: aggregate ($acc,$value,$key); zip ($a,$b,$c); join ($outer,$inner); chunk keySelector ($chunk,$index).
2. Entry ailesi (`firstEntry`/`lastEntry`/`singleEntry`/`elementAtEntry`/`maxByEntry`/`minByEntry` + `*OrDefault` varyantları) sonucu `[$key,$value]` DİZİSİ döndürür, KeyValuePair DEĞİL; KeyValuePair yalnız `countBy`/`aggregateBy` dönüşünde kalır.
3. `KeyConflict` enum (FirstWins | LastWins | Throw): terminal ve key-çakıştıran ara metodlarda (`toArray`, `toDictionary`, `merge`); politikasız yüzeyde çakışma politikası YOKTUR, tekillik terminalde çözülür.
4. `*OrDefault` YALNIZCA "bulunamadı / boş" halinde default döndürür; diğer hata koşulları (örn. single'da çoklu eşleşme) HER ZAMAN atar — default hataları YUTMAZ.
5. AsyncEnumerable ailesi (~40 sınıf) göç KAPSAMI DIŞI: sıfır tüketici emsal zinciri (2.20/2.24/2.26/2.27); F.27 sonrası ayrı karar.

Emsal bağlantıları: 2.21 (iterator yüzeyi + ReversedCopy kapanışı), 4.12 (generator üretim modeli — M6 E-1/E-2 kazanımları korunuyor; count devri A/B'de doğrulandı), 2.20 (yeni tip yasağı — Async kanıt gelmedikçe alınmaz).

Göç kuralı: test kilitleri SİLİNMEZ; sözleşme yön değiştirdiyse tersine çevrilir/yeniden yazılır + pozitif kontrol (handover kuralı).

**G6a SÖZLEŞME KARARLARI (13.11.2026, kullanıcı onaylı; aggregation + quantifier + element ailesi — F.27-G6 ÜÇLÜ BÖLÜNME):**

G6 tek fazdı; geri-alma yüzeyini küçültmek için üçe bölündü: **G6a** (aggregation/quantifier/element + Entry + OrNull/includeKey sözleşme göcü), **G6b** (KeyingTrait kalanları + cast/ofType TypeExpressionParser + normalizeKeys→withKeys/values), **G6c** (terminal to* + cache/partition/when/pipe + B2 + KÖPRÜ YIKIMI + şemsiye testler + saf A/B).

Kanıt: `workspace/g6a_probe.php` → `g6a_eski_baseline.json` (112 vaka, HEAD `96f23a7`). 7 karar + 1 probe bulgusu:

- **K1 — OrNull ailesi SİLİNİYOR** (firstOrNull/lastOrNull/singleOrNull/elementAtOrNull). Yerine **Entry ailesi**: sonuç `[$key,$value]` DİZİSİ (KeyValuePair DEĞİL; 2.28 m2). Gerekçe: null belirsizliği (null hem "yok" hem "değer null"); geçerli Entry asla null olamaz. Tüketiciler Entry'ye göçer: `ArrayList::find/findLast`, `Grouping` (G5a "zengin API" first/last/OrNull → firstEntry/lastEntry REVİZE), `RangeIterator`.
- **K2 — elementAt SIRA (int) konuşur** (LINQ ElementAt); anahtar erişimi ayrı yüzey `elementByKey`/`elementByKeyOrDefault`/`get`. ESKI `elementAt(mixed $key)` anahtar konuşuyordu (probe EA2/EA9). BC-break v0.x serbesti.
- **K3 — max/min/average boş akışta THROW** (LINQ). ESKI `0`/`0.0` nötr değeri kalktı ("değer yok" ≠ "değer 0"). `*OrDefault` default yolunu korur.
- **K4 — aggregate DEĞER-DÖNÜŞÜ**: accumulator `($acc,$value,$key)` alıp yeni DEĞER döndürür (ESKI `($acc,$value)` + referans-mutasyon `&$acc` KALKTI; 2.28 m1).
- **K4b (probe bulgusu) — aggregate boş+seed .NET paritesi**: seed varsa boş akışta `resultFn(seed)` döner; seed YOKSA throw. ESKI seed olsa bile throw ediyordu (probe: `bos+seed(0)` → THROW doğrulandı). SINIR: bilinçli null-seed "seed yok" sayılır (`mixed $start = null`); null-seed gereken yerde kimlik değeri/sarmalayıcı.
- **K5 — containsItem/sequenceEqual callable EC KABUL EDER** (`EqualityComparerInterface|callable|null`; callable `($a,$b):bool`, lineer tarama). **2.11 REVİZYONU (aşağıda):** 2.11 "eşitlikte callable YASAK" kuralı YAPISAL (ctor) karşılaştırıcılar içindi; OPERASYONEL per-call eşitlikte callable serbest (tek öğe kıyası, hash gerekmez). callable hash taşımaz → yalnız tarama operatörlerinde geçerli; hash terminal/ctor'a sızmaz.
- **K6 — maxBy/minBy selector ZORUNLU** (null→öğe yolu kalktı; `max` öğenin kendisini kıyaslıyor). includeKey KALKTI → `maxByEntry`/`minByEntry`.
- **K7 — max/min/maxBy/maxSelectedValue ÜÇLÜSÜ**: `max`=öğe (selector YOK, comparer İLK parametre), `maxBy`=kriterle öğe (selector ilk, comparer ikinci), `maxSelectedValue`=kriterin DEĞERİ. **ZORUNLU SONUÇ: `max`/`min` selector parametresini KAYBEDER** — imza `max(ComparerInterface|callable|null $comparer)`. ESKI `max(fn($v)=>$v*2)` → `maxSelectedValue(...)`; `max(null,$cmp)` → `max($cmp)`.
- **\*OrDefault semantiği (2.28 m4 pekişti):** yalnız "yok/boş"ta default; çoklu-eşlesme (single) HİÇBİR varyantta yutulmaz, her zaman atar.
- **Flow muhafızı göcü (TypeFlowProbe, 8 muhafız):** `ghostCondNoKey/WithKey` (firstOrNull KVP → firstEntry `[$k,$v]` dizi, ghost `[1]` üzerinde), `ghostOrDefaultInt/Union/Key`, `ghostSingleDefault/LastDefault/ElemDefault`. includeKey conditional-return KALKTIĞI için muhafızlar Entry dizi semasına + TDefault template akışına yeniden kurulur.

**G6c SÖZLEŞME KARARLARI (14.11.2026, kullanıcı onaylı; terminal to* ailesi — F.27-G6c-1):**

Kanıt: `workspace/g6c1_probe_eski.php` → `g6c1_eski_baseline.json` (17 vaka, HEAD `b296722`).

- **K1 — `toArray(preserveKeys, KeyConflict Throw)`:** ESKI `toArray(true)` duplicate anahtarı SESSİZ yutuyordu (probe TA1/TA2, PHP native son-kazanc) — sessiz veri kaybı yasak (2.5/2.7 emsali). `LastWins` ESKI davranışın AÇIK halidir. PHP dizi anahtarı taşıyamayan tiplerde (object/float/null) yönlendirme mesajlı `InvalidOperationException` — üç politikada AYNI mesaj; ham hataya/sessiz koersiyona asla düşmez.

- **K2 — `toDictionary(keyFn, elFn, eq, KeyConflict Throw)`:** çakışma hedef koleksiyonun D2 sözleşmesiyle `InvalidArgumentException` (kopyanın `InvalidOperationException'ı bilinçli ALINMADI — sıfır kırılma, hedef tipin kilidiyle parite). Null anahtar HER politikada `InvalidArgumentException("Key must not be null.")` — D3 politikadan bağımsız (kopyanın "Duplicate key" yalan mesajı alınmadı).

- **K3 — B2 tedavisi = tek-probe politikalı ekleme:** `DictionaryInterface::addKeyValueWithConflict($key, $value, KeyConflict): bool` — üç sözlük tipinde `insert` artık `KeyConflict` alır ve `bool` döner; `tryAddKeyValue` FirstWins karşılığıdır (ESKI `containsKey`+`insert` = 2 hash DEVELİ kalktı); `offsetSet`=LastWins, `addKeyValue`=Throw (davranış paritesi). A/B (n=50k, medyan 7): tryAddKeyValue −%40, toGroupedDictionary −%42, toDictionary parite.

- **K4 — 2.28 m1 terminal uygulaması:** toDictionary/toGroupedArray/toGroupedDictionary/count(predicate)/sum(selector) callable'ları YALNIZCA `($value, $key)` alır (3. argüman `$this` KALKTI; probe TD2/TD3/TGA1/TGA2/CNT1/SUM1 argc=3 ölçümünün ters yönde kilidi). Diğer ailelerin docblock göçleri G6c-2/3'te (PHPStan 3-param çağrısını yakalar).

- **K5 — toGroupedArray/toGroupedDictionary'de çakışma politikası YOKTUR:** aynı anahtara biriktirme beklenen davranıştır. Grup motoru `tryGetValue` TEK probe + liste referansıyla biriktirir ("her öğede FirstWins-ekle" varyantı `new ArrayList` tahsisinden A/B'de −%42 yerine +%17 GERİLEME üretti — alınamaz).

- **Parite korunanlar:** object/float anahtar toDictionary/toGroupedDictionary'de taşınır (TD5/TGD2); toGroupedArray object grup-anahtarında PHP'nin kendi TypeError'ı (TGA3 — önişleme BİLİNÇLİ YOK, kopya hizası); toCollection hedef-koleksiyonun kendi kuralı (TC1).

**G6c-2 KAPSAM KARARLARI (15.11.2026, kullanıcı kararları; yeni yüzeyler + üretim ailesi — F.27-G6c-2):**

Kanıt: `workspace/g6c2_probe.php` + `g6c2_probe2.php` + `g6c2_keys2.php` (ana reponun CANLI motoru üzerinde; kopya arayüz/iterator kıyası `g6c2_state_probe.php`, `g6c2_copy_etut.php`, `g6c2_gen2.php`). Kopya arayüzü 128 metot, ana 120; fark 9 metot (7'si planda, 2'si keşif: `empty`, `infiniteSequence`).

- **K1 — `toHashSet` GERİ ALINIYOR (kullanıcı kararı; F.25-B kaldırması REVİZE).** Gerekçe: `toList`/`toDictionary` ile aynı sınıfta, sık kullanılacak terminal; .NET `HashSet<T>` karşılığı, .NET'ten gelen kullanıcı için kolaylık. İmza (kopya hizası): `toHashSet(?EqualityComparerInterface $equalityComparer = null): SetInterface`. **Semantik çakışma YOK — probe ile kanıtlı:** `toHashSet($ec)` ≡ `toCollection(CollectionType::HashSet, ['equalityComparer' => $ec])` (içerik + somut tip + options fail-fast paritesi ölçüldü). Kaldırma kararı geri alınırken `toCollection` yolu DA kalır (iki yol, tek motor). `toArrayList` GELMİYOR: `toList` zaten ArrayList üretiyor, ikinci ad gereksiz asimetri. Etki: F.25-B yüzey kilidi `testRemovedTerminalSurfaceLocks` tersine çevrilir (kilit SİLİNMEZ, yön değişir + pozitif kontrol); README "no per-type toArrayList()/toHashSet() helpers" cümlesi güncellenir; G6c-1'in yönlendirme mesajı (`Use toDictionary() or toHashSet()`) artık uydurma değil, gerçek yüzeye işaret eder.
- **K2 — `empty` YENİ YÜZEY DEĞİL, ZATEN VAR; ADI NORMALLEŞTİRİLİYOR.** Yan-teşhis düzeltmesi: ana repoda `Enumerable::Empty()` (sermaye E) arayüzde + gövdede tanımlı, `Lookup::$emptyStream` tüketicisi ve 25+ test çağrısıyla canlı. PHP metod adlarını case-insensitive çözdüğü için `Enumerable::empty()` de çağrılıyor (probe: `T::empty()` rc=0). Karar: ad **`empty()`** olarak normalize edilir (madde 4.5 camelCase; v0.x BC serbest) — 2 tanım + 4 src çağrısı + test çağrıları göçer. Kullanıcı gerekçesi kabul: `wrap([])`'den kısa ve anlaşılır; Grouping/Lookup tarafında zaten birinci sınıf tüketici.
- **K3 — `infiniteSequence` ALINIYOR (kullanıcı kararı).** Kopya sözleşmesi korunur: `infiniteSequence(?callable $generator = null)`; `$generator` bir İNDEKS-fonksiyonudur `($index): mixed`, null verilirse indeksin kendisi değer olur (0,1,2,...). Lazy; sayım BİLİNÇLİ null (üretim sayıya bağlı olmamalı); sonlandırma `take`/`takeWhile`/`where` ile — `count()`/`toArray()` sonlanmaz, docblock'da açıkça yazılır. int overflow (≈9.2e18) notu docblock'da kalır. Yeniden-tüketilebilirlik `GeneratorIterator` FACTORY deseniyle korunur (her gezinti sayacı sıfırdan).
- **K4 — `range`'e `int $step` EKLENİYOR (kullanıcı kararı).** İmza: `range(int $start, int $count, int $step = 1)`. `step` varsayılanı 1 → bugünkü davranış BİREBİR (parite kilidi). `step < 0` meşru (azalan aralık); `step === 0` → `ArgumentOutOfRangeException` (aynı değerin sonsuz tekrarı = tuzak; `repeat` zaten o işin adı). **Etki yüzeyi (RangeIterator'da 9 aritmetik nokta, hepsi step=1 varsayımı taşıyor):** `offsetGet` (start+offset → start+offset*step), `sum` (Gauss: `end = start+(count-1)*step`), `min`/`max` (konum step işaretine bağlı — step<0'da min son eleman), `containsItem` hızlı yolu (aralık testi + **modülo adımı**: `($value-$start) % $step === 0`), `average`, `reversedCopy`, `count` (değişmez), `offsetExists`, `current`. Gauss + min/max konumu 7 senaryoda (negatif step, count=0, count=1 dahil) probe ile doğrulandı. Overflow: `start+(count-1)*step` taşarsa float sızıntısı — MEVCUT kodda da var (step'siz `offsetGet`), step kötüleştirmez; docblock'a int-tavan notu düşülür.
- **K5 — `flatten` ALINIYOR.** `flatten(int $depth = PHP_INT_MAX)`; anahtarlar DÜŞER. `selectMany`'den farkı: seçici YOK, akış kendi kendini yayar (kanıtsız çift yüzey değil — farklı imza, farklı iş).
- **K6 — `partition` ALINIYOR; meşru gerekçesi ÖLÇÜLDÜ.** Kopya sözleşmesi: kaynak TEK KEZ gezilir ve tamponlanır; dönen iki akış BAĞIMSIZ ve YENİDEN-TÜKETİLEBİLİR; anahtarlar korunur. "İki `where`" yolu tek-kullanımlık generator'da ikinci turda BOŞ üretiyor (probe ile kanıtlı) — yani partition bir kolaylık değil, düzgün tek-geçis çözümüdür. İmza: `partition(callable $predicate): array{0: EnumerableInterface<TValue>, 1: EnumerableInterface<TValue>}`.
- **K7 — `when`, `pipe`, `reject` ALINIYOR** (kullanıcı "hepsi" kararı). Kopya imzaları: `when(bool|callable $condition, callable $then, ?callable $else = null)`, `pipe(callable $fn): mixed`, `reject(callable $predicate)`. `WhenIterator` kopyadan gelir (G2b'de "tüketicisiz dosya taşınmaz" diye bekletilmişti — artık tüketicisiyle gelir); `PartitionIterator` gerekirse yazılır (kopyada partition tamponlu gövde, ayrı iterator yok). KOPYADAN ALINMAYANLAR (madde 68 emsali): `IterableSorter`, `OrderedIterator2`, `SortIterator`, `NormalizeKeysIterator` — dördü de G3/G6b'de bilinçli reddedilmiş/silinmiş.
- **K8 — G6c-2 kapsamı DIŞINDA kalan:** kopyanın `empty()`'i (K2 gereği göç, yeni yüzey değil), Async ailesi (kapsam dışı), `toGroupedArray`/`toGroupedDictionary` (G6c-1'de kapandı).


---
### 2.29 F.27 göç stratejisi: Strangler (köprü) modeli — KARAR (12.11.2026, kullanıcı kararı; G1'den itibaren)

2.28'in "nasıl göç" boyutu. G1 etüdü (workspace/g1_etud_rapor.md) kritik bir
kısıtı ortaya çıkardı: kopyanın `Enumerable`'ı 15 senkron **trait** ile geliyor
ve trait'ler çekirdek (`iterable` + `newEnumerable` + `toIterator`) olmadan
tek başına çalışmaz; üstelik `FilteringTrait` `where/reject` ile birlikte
`ofType/cast/distinct/distinctBy`'yi de getirir → **faz sınırları trait
sınırlarına oturmuyor**, "yalnız where/select" getirmek mimari olarak imkânsız.

Üç seçenek tartışıldı: (A) tek seferde tüm senkron motor — üçlü kapıyı tek
committe riske atar; (B) trait-tranche + geçici `markTestSkipped` — uzun süre
eksik API, şemsiye testler (F.24) kırılır; (C) **Strangler**.

KARAR: **C — Strangler (geçici köprü).** G1'de YENİ çekirdek motor gelir
(`Enumerable` + `EnumerableChainInterface`/`EnumerableChainTrait` +
`GeneratorIterator` + `WhereIterator` + `SelectIterator` + YENİ
`ReverseIterator`(iterable ctor) + `KeyConflict`); henüz göçmemiş operatörler
ESKI `derive`/iterator altyapısıyla YENİ `Enumerable` içinde yaşamaya devam
eder (geçici köprü). Her sonraki faz (G2..G6) bir ESKI operatör ailesini
YENİSİyle değiştirir; G6'da köprü kodu tamamen silinir. Böylece API hiç eksik
kalmaz, test hiç kırılmaz, her fazda üçlü kapı YEŞİL kalır (el ilkeleri: tek
commit, yeşil kapı, kilit silinmez).

G1 sabit işleri (hangi strateji olursa olsun): `Enumerable`'a
`JsonSerializable` ekle (madde 3.3 — YENİ'de yok, ESKI sözleşmesi);
`ReversedCopyInterface` dönüş tipi `Iterator`→`Traversable` LSP doğrulaması;
E-1/E-2 count devrini YENİ `findCount()` zincirinde `tryGetNonEnumeratedCount`
(10 kilit) ile pozitif kontrol; `asEnumerable()` (10 koleksiyon) +
`Enumerable::wrap` (182) değişmeden geçmeli (regresyon kilidi);
`IteratorUnitTest` (80) + `ConcatIteratorTest` (11) doğrudan ESKI iterator
ctor'ları G1'de ESKI kalır (YENİ Where/Select/Generator'dan bağımsız).

Test göcü hacmi (G1): `parent` 0, `select` 2-param 0 → güvenli;
`firstOrNull` ailesi (15) + `includeKey` (8) G6 sözleşme göcüne ertelendi.

Emsal: 2.28 (göç kararı + sözleşme), 4.12 (M6 E-1/E-2 kazanımları korunur).

**2.29 UYGULAMA NOTU (12.11.2026, F.27-G1, commit `96d1a02`):** G1 montajı
kullanıcı onayıyla **1b varyantı** (motor-bazlı strangler) olarak uygulandı:
ESKI `Enumerable` sınıfı (fabrika modeli: `_factory`/`_countFn`/`derive`)
olduğu gibi kalır; YENİ zincir motorları (`EnumerableChainInterface`,
`EnumerableChainTrait`, `GeneratorIterator`, `WhereIterator`, chain
`SelectIterator`/`ReverseIterator`, `KeyConflict`) dosya olarak gelir ve
yalnız `where`/`select`/`reverse` gövdeleri YENİ motora bağlanır. 2.29'un
"YENİ `Enumerable` iskeleti G1'de gelir" lafzı G6'ya ertelendi; RUH
(parça parça göç, her fazda üçlü kapı YEŞİL, köprü G6'da tamamen yıkılır)
korunuyor.

 Gerekçe: ESKI `OrderedEnumerable` `_factory`'ye doğrudan bağımlı
(G3'ün OrderedIterator'ı olmadan göçü yok) ve 88 metotluk iskelet göçü tek
commitin taşıyabileceğinden büyük kırılma yüzeyi taşıyordu. `select` imzası
bu fazda tek seçiciye daraltıldı (2.28 ile hizalı; 2-param kullanım ölçümü
0). `singleOrNull` ESKI 3-argümanlı predicate semantiğini korumak için
`where` yerine doğrudan döngüye çevrildi (G6 sözleşme göçüne kadar).

**2.29 G6c KARARI (14.11.2026, kullanıcı kararı — köprünün GEÇİCİLİĞİNİN

TEYİDİ + YIKIM PLANI):** Strangler iskelesi (derive/_factory/_countFn/

factoryOf/iteratorize/convertToIterator/COUNT_*) kalıcı MİMARİ DEĞİLDİR;

hedef kopya modelidir (`Enumerable` yalnız `protected iterable $iterable` +

`toIterator()` + `newEnumerable()` + `getIterator(): yield from`; gövdeler

14 trait'te; sayım/terslik kısayolları `_countFn` closure'ında değil motor

`findCount()/reversed()` zincirinde). G6c dörde bölündü: **G6c-1** terminal

to* sözleşme göcü + B2 (KAPANDI, bu oturum); **G6c-2** yeni yüzeyler

(toLookup/toHashSet/partition/when/pipe/reject/flatten — kullanıcı: "hepsi");

**G6c-3** KÖPRÜ YIKIMI (kernel swap: Enumerable çekirdeği + trait gövdeleri

derive→newEnumerable + OrderedEnumerable yeniden montaj + koleksiyon

`asEnumerable()` dönüş tipleri + 4.12 yeniden-tüketim regresyon kilidi +

serileştirme muhafızlarının geri eklenmesi); **G6c-4** kapanış (şemsiye

testler + saf A/B). Kopya G6a/G6b sözleşme kararlarından ÖNCEDİR: trait

gövdeleri olduğu gibi ALINMAZ, G6a/G6b/G6c-1 sözleşmelerine uydurulur.


**2.29 G6c SIRAMA REVİZYONU (15.11.2026, kullanıcı kararı — B SEÇENEĞİ; yukarıdaki G6c KARARI'nın sabit sırasını REVİZE eder, metnini değiştirmez):**

G6c alt fazlarının yürüyüş sırası **G6c-1 → G6c-3 (KÖPRÜ YIKIMI) → G6c-2 (yeni yüzeyler) → G6c-4 (kapanış)** olarak düzeltildi.

Gerekçe (iki ayak):
1. **Planlı çift iş kaldırıldı.** G6c-2 önce gitseydi 7 yeni yüzey KÖPRÜ modeline (`derive`/`_factory`/`_countFn`) yazılacak, G6c-3 kernel swap'ında aynı gövdeler ikinci kez `newEnumerable` modeline çevrilecekti. Sıra çevrilince her gövde bir kez yazılır.
2. **Geri-alma yüzeyi küçüldü.** Kernel swap zaten F.27'nin en büyük adımı; mevcut 120 metot ve 1555 testlik SABİT yüzeyyle, tek değişkenle doğrulanır. Yeni yüzeyler sonraya kalınca "aynı committe iki şey değişti" belirsizliği doğmaz.

Eski gerekçe (G6c-2 önce → küçük adımlar) geçerliliğini yitirdi: yeni yüzeyleri sona almak adımı büyütmüyor, yalnızca yıkımın üstüne biniyor. Kopya ile sözleşme hizası (G6a/G6b/G6c-1 kararları) sıradan bağımsızdır — kopya hâlâ İDDİADIR (madde 83).


**2.29 G6c-3 KARARLARI (15.11.2026, kullanici onaylari; kopru yikimi etudu — F.27-G6c-3):**

Etut raporu: `workspace/g6c3_etud_raporu.md` (HEAD `2f8ac0f`). Dort karar +
bir plan revizyonu + alt-adim sirasi:

- **K1 — OrderedEnumerable: KOPYA MODELİ ALINIR.** `newEnumerable`
  override ile aradan gecan HER operator `thenBy` yetkisini dusurur (.NET
  `IOrderedEnumerable` paritesi). `_sortSpecs` / `_baseFactory` /
  `buildFactory` SILINIR; `thenBy` kapisi `$iterable instanceof
  OrderedIterator` kontroludur.
  **PROBE DÜZELTME (madde 82(e), `g6c3_baseline_probe.php`):** ilk taslakta
  "ESKI `order()->cache()->thenBy()` kalibi KIRILIR (bilincli kirilma)"
  denmisti — YANLIS. Probe olcdu: `order()->where/cache/reverse/select()`
  ana repoda ZATEN `Enumerable` donduruyor (thenBy YOK); sebep `derive`
  govdesinin `new self` kullanmasi. Kopya modeli davranisi DEGISTIRMEZ,
  RESMILESTIRIR (tip seviyesine tasir). Kirilma yuzeyi ~0.
- **K2 — thenBy IMMUTABLE: `new static` ile YENI nesne doner.** ESKI
  ayni-nesne-mutasyonu + `$this` donusu KALKAR (kopya davranisi dogru
  kabul edildi, kullanici karari). Kilit tersine cevrilir + pozitif kontrol
  (iki zincirin bagimsizligi testlenir).
- **K3 — Trait bolunmesi AYRI FAZ (G6c-3d).** Yikim (G6c-3a/b/c) ile
  bolunme ayri commitlerde dogrulanir; DECISIONS 4.7 ONERISI burada karara
  baglanir: bolunme YAPILACAK, G6c-3 kapanisindan sonra.
- **K4 — `convertToIterator` public static SILINIR.** Sifir dis tuketici
  (src+tests+tools taramasi 15.11); v0.x BC serbest; emsal 2.20/2.24/
  2.26/2.27 sifir-tuketici zinciri.
- **`factoryOf` / `countFactoryOf` / `iteratorize` / `convertToIterator`
  SILINIR.** Etut: 6 dalli tip agaci `wrap()`'a tasinir; yeni
  modelde `$iterable` IteratorAggregate nesnesinin KENDISINI sakladigi icin
  `toIterator()` her tuketimde taze `getIterator()` cagirir → rewindable
  zincir dogal gelir; kopru yardimcilari GEREK kalmadi.
  **PROBE BULGUSU (iki tarafta olcildi — `g6c3_baseline_probe.php` ana +
  `g6c3_kopya_probe.php` kopya, HEAD `2f8ac0f`):**
  `wrap([1,2])->concat($gen)` ikinci `toArray()` ANA REPODA da KOPYADA da
  THROW veriyor ("Cannot traverse an already closed generator"). Ilk
  taslakta "kopya sessiz BOS uretir (daha kotu)" denmisti — YANLIS (madde
  82(e) duzeltme izi; kopya probe edilmeden huküm verilmis). GERCEK:
  iki taraf da fail-fast throw, DAVRANIS PARITESI. factoryOf ham generator
  nesnesini taze uretemiyor (elinde factory degil tuketilmis nesne var);
  kopyanin ctor Closure-sarmalamasi yalniz kendi Closure'ina, ham
  generator-ikinci-kaynagina islemiyor. KARAR: yeni modelde ikinci kaynak
  ham generator davranisi PARITE ile korunur (fail-fast throw); ikinci
  tuketimde yeniden-uretim (tampon/factory) AYRI ve BILINCLI bir yuzey
  kararidir, G6c-3 kapsami degil. Baseline kilidi: throw davranisi
  G6c-3a`da aynen kilitlenir (sessiz degisim YASAK).
- **ALT-ADIM SIRASI (kullanici onayli):** G6c-3a kernel swap (derive
  gecici uyumluluk katmani olarak yeniden tanimlanir; tek degisken =
  kernel) -> G6c-3b govde gocu aile aile (5 grup; son `derive` ile kopru
  fiziksel olarak kalkar) -> G6c-3c kapanis (4.12 regresyon kilidi +
  serilestirme muhafizlari + `asEnumerable` donus tipleri) -> G6c-3d
  trait bolunmesi (ayri faz).

**2.29 G6c-3b-1 KARARLARI (15.11.2026, kullanici onaylari; Grup 1 govde gocu +
sayim kanali — F.27-G6c-3b-1, commit `cf66988`):**

- **K-A — `countFactoryOf`a `EnumerableChainInterface` dali (KARAR, KALICI).**
  Motorlar (`EnumerableChainInterface`) Countable DEGIL; `countFactoryOf` onlari
  `findCount()`tan tanir ve sayimi KURULUMDA BIR KEZ hesaplar (akis asla tam
  gezilmez). Gerekce (probe `g6c3b_count_probe.php`): bu dal olmadan
  `newEnumerable(new Motor(...))` kalibinda `countFactoryOf(TakeIterator)` =
  NULL doner; govde gocu sayim kisayolunu sile sile ilerler ve 4 mevcut kilit
  (`EnumerableChainTest` skip/take zincir + append/prepend +1 + peek devir,
  `EnumerableConstructionTest`) kirmiziya duserdi. TERS TUZAK (olculdu):
  `findCount()` zinciri child olarak `Enumerable` gorurse `is_countable` →
  `count()` → TAM GEZINTI yapar (1M oge, 32 ms); ctor zincir duzlestirmesi
  (`$source->iterable` devralma) motorun child`ini pratikte hic `Enumerable`
  birakmadigi icin bu yol kapanir — ama K-A dali `findCount()`u BIR KEZ
  cagirdigi icin tuzak kurulumda da calismaz.
- **`wrap` HEDEF MODEL (fabrika 6 dal KALKTI).** `wrap` artik iterator FABRIKASI
  (`factoryOf`) uretmiyor, dogrudan `$iterable` KAYNAGINI sarar: `is_iterable` →
  dogrudan; string → `StringIterator`; resource → `StreamIterator`; traversable
  olmayan nesne → taze ureten Closure; diger → `Unsupported type` (mesaj parite).
  ESKI fabrika modeli her kaynagi Closure/GeneratorIteratora cevirip
  `$iterable`daki TIP BILGISINI siliyordu: dizi → GeneratorIterator → sayim O(1)
  kanali NULL + motorlarin tip-tanili hizli yollari (B4 seekable) gorunmez.
  Yeni modelde dizi dizi, koleksiyon koleksiyon kalir. **ILKE: kernel swapin
  asil kazanci hiz degil TIP GORUNURLUGUDUR — motorlar cocugunu tanir.**
- **K-B — negatif dilim argümaninda sayim kanalinin ACILMASI KABUL.**
  `take(-1)`/`takeLast(-1)` → sayim 0 ve BILINIR (false→true); `skip(-1)`/
  `skipLast(-1)` → tam sayim (false→true). Icerik/anahtar DEGISMEZ; yalniz
  kanalda bilgi belirir. Gerekce: motor seviyesi ESKI `deriveCount`un
  muhafazakar nullundan daha iyi bilir (emsal: `testSkipIteratorFindCountParity`
  — Motor ESKI nullundan DAHA iyi bilir). Kilit SILINMEDI; 4 pozitif kilit
  eklendi (`testNegativeSliceCountsAreNowKnown`).
- **KAZANIM — limit + chunk sayim kisayolu GELDİ.** ESKI `derive`da bu
  metotlar icin kural YOKTU (COUNT_NONE) → kisayol kapaliydi; motorlar
  (`LimitIterator::findCount` aralik uzunlugu, `ChunkIterator::findCount`
  ceil(child/size)) biliyordu. `chunk(100)→count` 7.72 → 0.001 ms (O(1) sayim).
- **B4 dizi dilimi (TakeLastIterator Yol 0).** Hedef modelde dizi child
  sarmalanmadan motora ulastigi icin `SeekableIterator+Countable` onkosulu
  dizide gorunmez oluyordu (B4 gerilemesi 8x olculdu: 0.77 → 6.12 ms). Cozum:
  `is_array` dali ile `array_slice(-$count, null, true)` native dilimi — seek
  yolunun onune, 0.02 ms. **ILKE (B4 genellemesi): tip-tanili hizli yol
  motorun child TIPINE bakar; kernel swap child tipini degistirirse hizli yol
  yeni tip icin YENIDEN KURULMALIDIR, kendiliğinden gelmez.**
- **G6c-3b-1 KAPANDI (15.11.2026, `cf66988`):** 16 metot (take/takeLast/
  takeWhile/takeUntil/skip/skipLast/skipWhile/skipUntil/limit/chunk/
  defaultIfEmpty/peek/append/prepend/appendKeyed/prependKeyed). Baseline probe
  diff (99 vaka): 22 fark, TAMAMI sayim kanali; icerik/anahtar/reconsume FARKI
  YOK. A/B (OLD `9b88344` worktree, vendor kopya + getFileName kaniti, sink
  esit): gerileme YOK. Kapilar: analyse 0 + flow 25/25 + phpunit 1569/158971.

**2.29 G6c-3b-2 KARARLARI (16.11.2026, kullanici onaylari; Aile 2 govde gocu — F.27-G6c-3b-2):**

- **KAPSAM (kullanici onayi 15.11):** 15 metot — cast, ofType, reverse, where, select, selectMany, only, exceptKey, flip, entries, values, keys, withKeys, mapWithKeys, shuffle. Uc karar: (1) shuffle aile 2ye dahil (uretim/siralama motoru, 16lik granularite simetrisi); (2) combine aile 2den CIKARILIP aile 3e tasindi (sayim-koprusu isleri concat/zip ile tek committe toplanir, aile 2 saf "sayim devral veya null" kalibina iner); (3) tek commit (G6c-3b-1 ile simetrik, geri-alma aagi tek).
- **K-L — ofType gecersiz tip ifadesinde EAGER throw KABUL (A karari).** ESKI tembel atardi (ilk tuketimde); hedef modelde motor dogrudan kuruldugu icin ofType() cagrisi aninda atar. Fail-fast yonunde iyilesme; castin eager paritesiyle hizalanma (castta bu davranisi korumak icin ayri satir yazilmisti — ofType dogal olarak oraya gecti). Icerik/anahtar/sayim FARKI YOK, yalniz hata zamanlamasi. Probe diffteki TEK fark budur (bilincli).
- **K-M — SelectManyIterator zincir modeline tasindi (OuterIterator kalkti).** Motor zincir disiydi (ctor Iterator, OuterIterator); 2.21 sahte-OuterIterator kategorisine giriyordu. Tasima ile getInnerIterator yuzeyi de kalkti; ctor iterable aldigi icin govde newEnumerable(new Motor($this->iterable, ...)) kalibina uyar. Sayim notr (ESKI COUNT_NONE paritesi).
- **BUG 1 — ReverseIterator dizi childda TypeError (B4 genellemesinin 2. kaniti).** Hedef modelde dizi sarmalanmadan motora ulasiyor; motor new IteratorIterator($this->iterator) diyordu → must be of type Traversable, array given. 4 vaka (dizi, bos dizi, cift tuketim, reverse()->where()). Tedavi: dizi dali (new ArrayIterator). ILKE (B4 genellemesi, tekrar dogrulandi): tip-tanili hizli yol motorun child TIPINE bakar; kernel swap child tipini degistirirse hizli yol yeni tip icin YENIDEN KURULMALIDIR, kendiliginde gelmez.
- **BUG 2 — OrderedEnumerable K1 ihlali reverse ile ortaya cikti.** reverse() derive'dan newEnumerable'a gecince new static siralama turunu surdurmeye basladi; aradan gecen operator thenBy yetkisini dusurmuyordu (K1 = .NET IOrderedEnumerable paritesi). OrderedEnumerableContractTest kirmiziya dustu — kilit SILINMEDI, ihlal kodda duzeltildi (K1 kapisi newEnumerable overridei).
- **KAPI + A/B:** Baseline probe 88 vaka (icerik+anahtar+sayim+reconsume+eager); diff = 1 fark (K-L ofType zamanlama, bilincli). A/B (OLD=cf66988 worktree, vendor kopya + getFileName() kaniti, anti-DCE sink OLD==NEW): gerileme YOK; KAZANC reverse %79, selectMany %66, keys %59, flip %58, values %55, where %40, entries %36, only %35, select %32, ofType %29, cast %28, exceptKey %26, where-select-reverse %20, withKeys %19, shuffle %15, mapWithKeys %14; sayim kanali (reverse/values/cast -> count) O(1) parite. Kapilar: analyse 0 + flow 25/25 + phpunit 1569/158971.

**2.29 G6c-3b-3 KARARLARI (16.11.2026, kullanici onaylari; Aile 3 govde gocu — F.27-G6c-3b-3, commit `b4b6b29`):**

- **KAPSAM (kullanici onayi 16.11):** 13 metot — union/By, intersect/By, except/By, distinct/By, merge, concat/All, zip, combine. Motor envanteri: 12 motorun TAMAMI zincir uyumlu (CHAIN + generator + ctor iterable); motor dosyalarina dokunus yalniz K-N/K-O ile.
- **K-N — `EnumerableChainTrait::sourceCount` yardimcisi (K-A'nin motor-tarafi karsiligi).** Sira: is_countable → count; EnumerableChainInterface → findCount() (recursive); else null. Concat/Zip/Combine findCountlari bunu kullanir. Gerekce: bu motorlarin eski findCountu is_countable ile sinirliydi; child zincir dugumu (Countable degil) ise sayim kaybolurdu (K-A gerilemesi). Baseline probe goc ONCESI gosterdi: chain-concat-count/chain-zip-select try=false → K-N ile true. ILKE: cok-kaynakli motor sayimi daima sourceCount ile; ham is_countable zincir ustunde kor.
- **K-O — MergeIterator::findCount → null (LAZY ihlali duzeltmesi).** buildMap() tam-buffering sayimi kesin bilse de hedef modelde ctor countFactoryOf → findCount → buildMap KURULUMDA O(n) gezinti + cakismali girdide Throw un KURULUMDA atmasi demekti (lazy_probe kaniti: sayacli kaynak kurulumda gezildi; cakismali vakada ctor THROW). Kopru COUNT_NONE idi (baseline merge TAMAMI try=false) → null parite + LAZY + tuketimde-throw. ILKE (K-O, kalici): motor findCount KURULUMDA bir kez hesaplanir; tam-gezinti/throw/yan-etki ureten sayim DAVRANIS degistirir → null. Sayim kanali kazanctir, davranis borcu degil.
- **KOPRU DARALMASI:** deriveWithCount/sumCount/minCount SILINDI (son kullanicilari bu gocle kalkti; karar 7 motor findCountuna devretti). derive/deriveCount kaliyor — kalan 9 kullanicisi aile 4 (group/join). zip tip-deristiren → newTypedEnumerable (PHPStan return.type; select emsali).
- **IKINCI KAYNAK HAM ITERABLE (kalip):** factoryOf/iteratorize aile 3 govde gocunde kalkti; motorlar her tuketimde ikinci kaynagi yeniden gezdigi icin factory gereksiz. Parite probe ile olculdu: array ayni, Enumerable IteratorAggregate taze, generator ikinci tuketim throw (baseline paritesi).
- **KAPI + A/B:** Baseline probe 58 vaka; diff = 2 fark, IKISI DE sayim kanali iyilesmesi (K-N beklenen). Icerik/anahtar/reconsume/throw FARKI YOK. A/B (OLD=27ffa76 worktree, vendor kopya, getFileName + findCount donus-tipi cift-kanit, sink esit 6264000): concat %44, union %13, except %12, intersect %11, distinct %11, distinctBy %9; gerileme YOK. Kapilar: analyse 0 + flow 25/25 + phpunit 1569/158971 (test sayisi SABIT — davranis farki yok, probe diff davranis kilidi).
- **DOKUMAN BORCU (madde 82 izi):** Faz dosyasinda G6c-3b-2 KAPANDI notu onceki oturumda eksik birakilmisti (handover+changelog+DECISIONS vardi, faz yoktu); bu oturumda G6c-3b-2 kisa-notu + G6c-3b-3 notu faz dosyasina eklendi. Kalici kural: her alt faz kapanisinda UC doküman birden guncellenir (faz + changelog + DECISIONS) — handover tek basina yetmez.

---

**2.29 G6c-3b-4 KARARLARI (16.11.2026, kullanici onaylari; Aile 4 govde gocü + kopru
yikimi — F.27-G6c-3b-4, commit `7d2c606`):** (1) **KARAR A — yikim zamani:** `derive`/`deriveCount`
+ `COUNT_*` sabitleri, SON kullanicilari olan aile 4 gocunun commitinde silindi (kullanici
onayi: "olu kodu bir sonraki faza tasimanin anlami yok"); canli tarama src+tests+tools sifir
kalan kullanic dogruladi. factoryOf/iteratorize/_countFn CANLI yardimcilar (kernel sayim
kanali + OrderedEnumerable) → silinisi aile 5 kapanisina birakildi. Kalici kalip: her kopru
yaratici kendi son kullanicisiyla olur; "son kullanici" CANLI TARAMAYLA kanitlanir, faz
planinin tarihli tahminiyle degil. (2) **GroupedIterator docblock karari:** ctor
`$resultSelector` sozlemesi `callable(TKey, Grouping<TKey, TElement>)` + sinif
`@template TElement`; kopyanin `callable(mixed, Grouping)` hali ALINMADI (KE karari: akis
anahtari = grup anahtari; kopya iddiadir — madde 83). Genel ilke (madde 86 ailesi): hedef
modelde kaynak somut tip tasiyinca kopru doneminde mixed'e cozulen motor sozlemeleri yeniden
kontrol edilir — PHPStan artik baglayabilir. (3) Sayim/reversed: yeni karar GEREKMEDI — 8
metotta kopru COUNT_NONE ≡ motor findCount() null (grup sayisi/cardinal carpim ancak tam
gezintide bilinir); motor ctor'lari Lookup KURMAZ (getIterator icinde) → K-O LAZY ihlali
yapisal olarak imkansiz, probe 7 vakada kurulumda-gezinti=0 olctü.


#### 2.29 G6c-3b-5/6 KARARLARI (16.11.2026, kullanici onaylari — sayim devri + cache hedef model + kopru gomuldu)

**G6c-3b-5 — sayim kanali uc-kapi (KULLANICI TANIMI sira, commit `4fbb5f8`):**
`_countFn` alani + `countFactoryOf` fabrikasi + ctor `countFn` parametresi
KALDIRILDI; ctor kopya paritesi `__construct(iterable|Closure $source)`. Sayim
tek noktadan: `Enumerable::resolveCount()` — (1) `EnumerableChainInterface` →
`findCount()`, (2) `EnumerableInterface` → `tryGetNonEnumeratedCount()`,
(3) `is_countable` → `count()`. **ILK-ESESEN-KAZANIR + DUR:** eslesen kapi
sayim uretemezse (null/false) sonraki kapuya dusulmez, tam gezintiye iner
(K-O: "motor bilmiyor" iken is_countable'a dusmek hayali kisayoldur). Kapi 2
kullanicinin kendi `EnumerableInterface` sinifi icin vardir; kutuphane ici
Enumerable/OrderedEnumerable ctor zincir-duzlestirmesiyle kapi 2ye hic
dusmez. Sayim KAYDEDILMAZ — her sorguda yeniden okunur (F.22 E-1/E-2
canlilik sozlesmesi). Turetilmis gorunum gocu kalibi: `new Enumerable(new
GeneratorIterator($fn, $canliSayimClosure))`; `GeneratorIterator::$count` tipi
`(\Closure():int)|int|null` (mutable kaynakta sabit int snapshot YANLISTIR —
canli sayim daima closure). OrderedEnumerable `thenBy` `_countFn` bagimiligi
kendilginden kapandi (kapi 1: OrderedIterator findCount → inheritCount).

**G6c-3b-6 — cache hedef model + CachedIterator (commit `ec62f1c`):**
`cache()` = `newEnumerable(new CachedIterator($this->iterable,
$executeIterator))`; closure + `$shared` memoize numarasi KALKTI (paylasilan
ornek `$iterable`in kendisi — madde 4.12 kazanimi). `CachedIterator` kopyadan
**TAM YUZEY** tasindi (kullanici karari: kanitsiz-yuzey elestirisi asildi;
yuzeyler arayuzle isaretli DEGIL — kullanilabilirlik cache tetiklenmesine
bagli): SON-URETICILER (count/entryAt/rangeIterator/reversedCopy)
populate-oncesi `InvalidOperationException`; KISAYOLLAR (findCount/reversed)
populate-oncesi NOTR null. **BILINCLI SEMANTIK DEGISIMI:** `cache(true)`
CAGRI ANINDA tamponlar (G6c-3a arasi: ilk gezinimde); lazy/realtime iki
davranis da kullanim geregi. `factoryOf` + `iteratorize` fiziksel SILINDI —
KOPRU KODU SIFIR (derive/deriveCount G6c-3b-4, _countFn/countFactoryOf
G6c-3b-5, factoryOf/iteratorize G6c-3b-6; reflection kalinti kilidi
CacheContractTest). F.23 D-b dersi model-degisikligiyle guncellendi: child
`iterable` iken `foreach` deseni tuketilmis-generator vakasinda Throwable
paritesi veriyor (mesaj kaymasi olculdu; tip paritesi korunur).

**2.29 G6c-2c KAPANIŞ NOTU (17.11.2026; akış yüzeyleri — F.27-G6c-2 kapanışı):**

K5 flatten + K6 partition + K7 when/pipe/reject uygulandı; G6c-2 (2a toHashSet/toLookup +
2b range-step/infiniteSequence + 2c akış) KAPADI. Uygulama kararları:

- **reject yeni MOTOR DEĞİLDİR:** WhereIterator rejectMode bayrağı (kopya hizası); perf
  paritesi ölçüldü (reject/where 1,024). flatten/when motorları kopyadan geldi ama WhenIterator
  ctor sözleşmesi hedef modele uyarlandı: kopyanın `Closure(E): iterable<TKey,TValue>` tip
  ifadesi covariance kırılması üretti, `Closure(E): iterable` olarak genişletildi (kopya iddiadır
  — madde 83; runtime aynı, statik akış düzeldi).
- **partition (b) yolu: PartitionIterator + @internal PartitionBuffer** (kullanıcı kararı; kopyanın
  gövde-içi tampon hizi alınmadı). Sözleşme: kaynak TAM BİR KEZ gezilir (tembel, idempotent fill);
  iki akış bağımsız + yeniden-tüketilebilir; anahtarlar korunur. findCount yalnız tampon doluyken
  kesin, dolmadan notr null (K-O). **reversed() HER ZAMAN notr null** (ders 89: child-bağlantısı ile
  gövde-kaynağı farklı olan motorda reversedViaClone yanlış kısa yol üretir; ReverseIterator
  tamponu DOĞRU sonucu kurar).
- Flow muhafızları +5 (toplam 32); ders 90 kalıbı: zincir döndüren metotta ghost ayağı terminal
  callable içinde olmalı (mixed->ghost() hata üretmez — sahte-kırmızı).
- Kapılar: analyse 0 + flow 32/32 + phpunit 1763/159382 (+69 FlowSurfaceTest) + php -l 200/200.
  Baseline probe 19 vaka (10 YOK) → after 39 vaka, BEKLENMEYEN 0. Kanıt:
  `changelog/2026-11-17.md` G6c-2c maddesi + faz dosyası G6c-2c KAPANDI notu.
- Kalan: G6c-4 F.27 KAPANIŞ (şemsiye testler + saf A/B + doküman bakımı); BORÇ RepeatIterator +
  KvpArrayIterator Iterator→CHAIN (ayrı faz).
**2.29 F.27 KAPANIŞ NOTU (18.11.2026; G6c-4 — F.27 fazı KAPANDI):**

Göç tamamlandı: G0 (A/B aracı) → G1 (zincir motorları) → G2a/b (dilimleme) → G3 (sıralama)
→ G4 (küme+birleşme) → G5a/b (gruplama+join) → G6a/b (sözleşme göçü) → G6c-1 (terminal to*)
→ G6c-3 (köprü yıkımı a/b/c/d) → G6c-2 (yeni yüzeyler a/b/c) → G6c-4 (kapanış).

- **Hedef model yerleşti:** `Enumerable` yalnız `protected iterable $iterable` + `toIterator()`
  + `newEnumerable()` + `getIterator(): yield from`; gövdeler 15 trait'te; sayım `resolveCount()`
  üç-kapı (chain findCount → EnumerableInterface tryGet → is_countable; ilk-eşlesen-kazanır +
  DUR); köprü kodu SIFIR (derive/factoryOf/iteratorize/_countFn/countFactoryOf canlı sayım 0).
- **Saf A/B (OLD `0eb6640` = G1'in babası, F.27 öncesi taban; NEW `6446073`; suit=all, iter=5,
  vendor KOPYA + dump-autoload, NATIVE referansları parite): FLOW 2,16–47,8× (chunk→count O(1)
  simgesel 12616×), ORDER 1,23–1,69× (B1 orderByDesc borcu kapandı), SET 1,26–1,76×. HIZ
  GERİLEMESİ YOK. Bilinçli bedel: ORDER peak bellek +10 MB/50k (usort tamponu — hız-bellek takası).
- **Şemsiye testler (F.24) kapanış kilidi:** SerializationContractTest + JsonSerializableContractTest
  + ReconsumeContractTest YEŞİL; CONTRACT_TYPES otomatik-keşif kilidi kırılmadı.
- **Ölü kod KvpArrayIterator SİLİNDİ** (commit `6446073`): sıfır-tüketici üç-varyant taramayla
  kanıtlandı (5 eşleşmenin tamamı yorum + kendi tanımı); 3 bayat yorum aynı adımda düzeltildi.
  RepeatIterator SİLİNMEDİ (repeat() CANLI tüketici — Iterator→CHAIN borcu ayrı faz).
- **Doküman denetimi:** "GUIDELINES satır 632 mojibake" teşhisi ELENDİ — madde 73'ün kendi
  kasıtlı örneği (PHP byte taraması: mb_check_encoding OK, satır doğru UTF-8). Onarılacak hasar YOK.
- **Kalan borçlar (F.27 DIŞI, ayrı faz):** RepeatIterator Iterator→CHAIN; F.26-F3 ReadOnly;
  AsyncEnumerable kapsam kararı. Kanıt: `changelog/2026-11-18.md` G6c-4 maddesi.

**2.29 G6d KAPANIŞ NOTU (18.11.2026; RepeatIterator borç fazı — F.27 borç defteri kapandı):**

RepeatIterator Iterator→CHAIN göçü + probe'un ortaya çıkardığı 4 canlı bug kapatıldı
(commit `c004774`). Kararlar RangeIterator (G6c-2b) paritesiyle alındı: K1 offset guard
is_int + [0,count) (ESKI guard `<=0 || >count` üç yönden bozuktu: offsetGet(0) atıyor,
offsetGet(count) atmıyor, float/null/bool sızıyor); K2 count<0 ctor throw (C1); K3 CHAIN
(durum alanı silindi, taze generator, findCount(): int covariant — mutable-index kardes
bug'u yapısal kapandı); K4 reversedCopy offsetGet'e delege ETMEZ, doğrudan yield (BUG 1:
repeat()->reverse() ESKI'de anında throw'du); K5 final; K6 AsEnumerableInterface eklenmedi
(count($fn) delege dalı yok — kanıtsız yüzey yasak).

- ESKI probe baseline 28 vaka → after diff 10 FARK TAMAMI BEKLENTİ (bug düzeltme beyaz
  listesi, her fark BUG numarasıyla etiketli), 0 BEKLENMEYEN. Ders 91: ESKI davranış
  KİLİT DEĞİLDİR; beyaz liste olmadan probe bug'ları da kilitler.
- A/B hedefli (araca repeat senaryosu eklenmedi, workspace probe'u): foreach 1,73× /
  toArray 2,73× / where→count 2,29× KAZANÇ; offsetGet 1,35× bilinçli bedel (is_int).
- Kapılar: analyse 0 + flow 32/32 + phpunit 1790/159435 (+27 test).
- Kalan F.27 DIŞI borçlar: F.26-F3 ReadOnly; AsyncEnumerable kapsam kararı; yayın hazırlığı.

## 3. Serileştirme

### 3.1 Serializable arayüzü kaldırılıyor — KARAR

PHP 8.1'den beri deprecated, PHP 9'da kaldırılacak, php ^8.5 diyen kütüphanede savunulacak tarafı yok.
Ve filtresiz unserialize($data) çağrısının taşıyıcısı: gadget yüzeyi çalıştırılarak kanıtlandı (zararlı payload ile __destruct tetiklendi).

### 3.2 Her sınıfa __serialize / __unserialize — KARAR

### 3.3 Koleksiyonlar serileştirilebilir, Enumerable serileştirilemez — KARAR

Enumerable::__serialize() ve jsonSerialize() → NotSupportedException, mesajda "önce toArray() ile materialize et".
Gerekçe: akış bir hesaplama tarifi, veri değil (.NET IEnumerable ile aynı gerekçe).
Doğrulanan mevcut durum: serialize(Enumerable) başarılı oluyor (iç iterator state'i gidiyor), json_encode(Enumerable) sessiz {} üretiyor ve akışı tüketiyor.

### 3.4 Hash'ler serialize edilmez, deserialize'da yeniden üretilir — KARAR

__serialize yalnızca (key, value) çiftleri yazar. Bucket, _index, _chains, _nextSlot, _version yazılmaz.

Bu karar tercih değil, ZORUNLULUK: hash uzayı zaten bir kez değiştirildi (F.11-pre, kod yorumunda "Hash UZAYI DEGIYOR"). Hash saklansaydı o refactor tüm eski verileri sessiz bozuk okuturdu.
Dokümana yaz ki biri "hash'i de saklayalım, hızlı olur" diyemesin.

Doğrulanan ihlal: Dictionary'de __serialize yok, property-bazlı serialize'e düşüyor, hash'ler çıktıya sızıyor (15+ haneli anahtarlar görüldü) ve korunuyor.

### 3.5 ObjectStorageSet serileştirilebilir — KARAR (eski karar degisti)

ESKI KARAR: NotSupportedException atsin.
YENI KARAR: serialize edilebilir, kopya semantigiyla.

Neden degisti: __serialize nesnelerin KENDISINI yazar, id'leri degil. Deserialize'da id'ler yeniden
uretilir. Sonuc: kume kendi icinde TUTARLI olur (kumedeki kopya ile contains = true), orijinal nesne
ile contains = false.

Onemli ayrim — bu bir bug degildi, PHP'nin serialize semantigiyle TUTARLIYDI:
PHP serialize nesneleri DERIN KOPYALAR. Kopya yeni spl_object_id alir. Yani "su nesne bu kumede mi"
sorusunun cevabi yapisal olarak degisir — storage array'e cevrilse de degismezdi.
Sarmalama serialize'i "cozmez"; sadece __serialize'i senin yazmani saglar, ne yazacagina sen karar verirsin.

Dokumana yazilacak cumle:
"ObjectStorageSet serilestirilebilir; ancak unserialize sonrasi kume, nesnelerin KOPYALARINI icerir.
Orijinal nesne referanslariyla uyelik testi false doner — bu, PHP'nin derin kopya semantiginin dogal
sonucudur. Kimlik uzerinden uyelik, surec omru boyunca gecerlidir."

Eger gercekten DEGER semantigi isteniyorsa o tip ObjectStorageSet degil HashSet'tir (EquatableInterface'e
saygi duyan hali). Iki ayri tip, iki ayri sozlesme. Karistirmak ikisini de bozar.

Eski "ayni kural identity tabarli tiplere uygulanacak" ifadesi GECTERSIZ — identity tipleri de
kopya semantigiyla serilestirilebilir.

### 3.6 Format versiyon etiketi — KARAR

__serialize çıktısı ['v' => 1, ...].
En ucuz şimdi, en pahalı sonra konan karar. Hash uzayı yine değişecek; versiyon olmadan eski veri sessiz bozuk okunur.

### 3.7 Custom comparer'ın serileştirme akıbeti — KARAR (madde 3.9)

Doğrulanan BUG (tarihî): ArrayList özel EqualityComparer ile kurulup serialize/unserialize edilince eşitlik semantiği sessizce kayboluyordu. HashSet'te korunuyordu — iki tip farklı davranıyordu.

Kapanış biçimi iki katmanlı:
1. Yüzey daralması (madde 2.10): ArrayList, FixedArrayList, LinkedList, Stack, Queue ctor'undan comparer kalkıyor. Bu beş tipte serileştirilecek comparer YOK — bug 10 ve bug 14 ÖLDÜ.
2. Kalan altı tipte taşıma kuralı (madde 3.9).

A/B tartışması geçersizleşti: B'nin fromSerialized() API'sine gerek kalmadı, A'nın closure sorunu tip seviyende çözüldü.

### 3.8 allowed_classes filtresi — KARAR

Her durumda __unserialize içinde is_array doğrulaması ve beklenmeyen yapıda exception.
Karşılaştırıcı nesnesi payload'da DOĞRUDAN nesne olarak bulunur (ayrı serialize edilmiş string olarak DEĞİL) — böylece çağıran tarafın allowed_classes filtresi ona da uygulanır. Karşılaştırıcıyı ayrıca serialize edip string gömmek allowed_classes'ı baypas eder ve kendi elimizle gadget yüzeyi açar; YASAK.

### 3.9 Karşılaştırıcı serileştirme kuralı — KARAR (18.10.2026)

Kural: default karşılaştırıcı serileştirilmez (null yazılır), özel karşılaştırıcı nesne olarak taşınır.

Uygulama:
- __serialize: karşılaştırıcı null ise (yani default kullanılıyorsa) payload'a hiçbir şey yazılmaz. Özel karşılaştırıcı verilmişse nesnenin KENDISI payload'a gömülür (madde 3.8 — ayrı serialize YASAK).
- __unserialize: karşılaştırıcı alanı yoksa/null gelirse default kullanılır. Nesne geldiyse aynen kullanılır; hash tabanlı tiplerde hash'ler o karşılaştırıcıyla yeniden üretilir (madde 3.4 zaten bunu zorunlu kılıyor — tutarlılık bedavaya gelir).
- İç temsil: koleksiyon property'si ?ComparerInterface, default = null (madde 2.12). "null = default" tek kaynak olduğu için serileştirme kuralı ekstra kod gerektirmez.

Closure/callable durumu:
- CallableComparer::__serialize() → NotSupportedException (madde 2.11). Fail-fast tip seviyesinde; dokümana bırakılmaz.
- Kullanıcının kendi adlandırılmış comparer sınıfı closure içeriyorsa PHP kendi doğal hatasını atar ("Serialization of 'Closure' is not allowed") ve bu mesaj hangi sınıfı içerdiğini de söyler. Bunu önceden tespit etmenin güvenli yolu YOK — bkz. "neden yakalayamayız" aşağıda.

Neden "PHP hatasını yakalayıp açıklayıcı mesaj verelim" planı uygulanamaz (teknik gerekçe — biri tekrar önermesin):
1. __serialize, döndürdüğü diziden SONRA PHP tarafından dolaşılır; closure'a o aşamada ulaşılır. __serialize içinde try/catch ile bu hata yakalanamaz.
2. Kaçış yolu olarak comparer'ı __serialize içinde ayrı serialize() edip string gömmek denenebilir; bu allowed_classes filtresini baypas eder (dışarıdan düz string görünür) ve __unserialize'da kendi unserialize()'ımızla açtığımızda çağıranın beyaz listesi etkisiz kalır. Yani güvenlik karşılığında satın alınacak hiçbir şey yok — reddedildi.

Serileştirilebilirlik şartı (dokümana zorunlu cümleler — madde 10.28, 10.29, 10.30):
- Özel karşılaştırıcı sınıflar serileştirilebilir olmalıdır; closure veya serileştirilemeyen kaynak (bağlantı, dosya tutamaçı) içerirlerse koleksiyon serileştirilemez.
- Karşılaştırıcı sınıflar ADLANDIRILMIŞ olmalıdır. Anonim sınıflar serileştirilebilir ama unserialize'da geri yüklenemez: sınıf adı class@anonymous/dosya:satır'dır ve tanım aynı yerde tekrar yüklenmediği sürece "class not found" verilir. Opis bu sorunu FFI/reflection sihirleriyle çözüyor; biz çözmeyeceğiz.

Kapanan risk değerlendirmesi: gadget yüzeyi, Serializable'ın kalkmasıyla (madde 3.1) standart PHP __serialize/unserialize seviyesine iner; allowed_classes çağıranın elindedir (madde 3.8). Opis/serializable-closure tarzı bir bağımlılık KARARLA REDDEDİLDİ: eval yüzeyi (madde 3.1'in kaldırma gerekçesiyle aynı kategori, hatta daha ağır), deploy'dan sonra bozulan dosya/satır kırılganlığı (madde 3.6'nın versiyon etiketi gerekçesiyle doğrudan çelişki), ve sıradan koleksiyon kullanıcısına FFI/reflection zorlaması.

---

## 4. Arayüzler ve stil

### 4.11 Sözlük toArray seması: `[$key, $value]` pair listesi — KARAR (22.10.2026, kullanıcı kararı; UYGULANDI `2d0e71b`, F.20d-2a)

Kural: `Dictionary`/`OrderedDictionary`/`SortedDictionary::toArray()`
`list<array{0: TKey, 1: TValue}>` döndürür. Eski `.NET KeyValuePair<K,V>[]`
refleksi (F.1 kararı) GERİ ALINDI — `toArray()` kütüphanenin "doğal PHP türü
döndüren yegâne metot" sözleşmesini taşır; kütüphane tipi KVP bu kapidan
sızamaz. KVP'nin meşru yüzeyleri durur: `add()` girdisi (madde 2.5) +
`toList()` çıkışı (`ListInterface<KeyValuePair>`).

Neden assoc array (`$k => $v`) DEĞİL: PHP array anahtarı yalnız int|string;
object/float/resource anahtar kayıpsız taşınamaz, float→int / bool→int sessiz
cast veri kaybı olurdu. Pair listesi her anahtar tipinde deterministik ve
kayıpsız (anahtar DEĞER konumunda). Motor zaten slotları düz `[key, value]`
listesi tutuyor — yeni toArray sıfır nesne tahsisi (COW); JSON çıktısı
`[["a",1]]` (eski: `[{"key":"a","value":1}]`).

BREAKING CHANGE v0.x içinde (yayın öncesi bedava); README Versioning MAJOR
örneği + terminal tablosu + "Why pair lists" paragrafı güncellendi. Test
kilitleri: ToArrayContractTest (aile seması), üç regresyon testi (collision +
altın modeller), TypeFlowProbe ghostDictToArray artık `$pairs[0][1]` üzerinde.

### 4.1 Zorunlu arayüz seti — KARAR

ArrayAccess (gereken yerde), IteratorAggregate, Countable, JsonSerializable.
Iterator implement edilmiyor (IteratorAggregate varken gereksiz beş metod).
Serializable kaldırılıyor (madde 3.1).

JsonSerializable atlanırsa json_encode sessiz {} üretir — tüm somut koleksiyonlarda zorunlu.

Dogrulanan eksikler (bes tip): Queue, SortedSet, SortedDictionary, FixedArrayList, ObjectStorageSet.
[İLERLEME 18.10.2026: Queue (F.19-2) ve ObjectStorageSet (F.19-1) KAPANDI —
ikisi de composition fazinda JsonSerializable kazandi. Kalan uc: SortedSet,
SortedDictionary (KeyValuePair dizisi — madde 9.8 karariyla birlikte),
FixedArrayList.]
Uc farkli karar gerektiriyor, tek tip duzeltme degil:
- Queue, SortedSet, FixedArrayList -> normal jsonSerialize, JSON array
- SortedDictionary -> KeyValuePair dizisi (madde 9.8 ile birlikte kararlastirilacak)
- ObjectStorageSet -> normal jsonSerialize, kopya semantigiyla (madde 3.5 guncellendi)

Bu bes eksik, madde 9'daki JsonSerializableContractTest'in neden var olmasi gerektiginin kaniti:
test olsaydi hic biriktirilmezdi.

Miras kaynakli istisna: Queue Iterator uyguluyor (SplQueue mirasi) — madde 1.8 ile kalkacak.

### 4.2 Üç temel kural — KARAR (üçüncü kural 18.10.2026 eklendi)

- Her koleksiyon toArray() ile native array'e döner.
- Her koleksiyon asEnumerable() uygular.

ÜÇÜNCÜ KURAL (EKLENDİ 18.10.2026, kullanıcı kararı) — KESİN:
**Bir koleksiyonda `toArray()` ile `foreach` HİÇBİR ZAMAN farklı sıra üretmez.**
Çıkış kapısı sınıfın KENDİ ERİŞİM SIRASINI izler: Queue FIFO, Stack LIFO (pop
sırası), Sorted* comparer sırası, Ordered* ekleme sırası. Aynı ilke
`jsonSerialize()` için de geçerlidir — bir sınıfın JSON çıktısı ile toArray()
çıkısı arasında sıra farkı OLAMAZ.

Bu kuralın tek istisnası ŞEKİL, SIRA değil: sözlük tiplerinde `toArray()`
`list<array{0: TKey, 1: TValue}>` döndürür (F.20d-2a, madde 4.11 — eski
`list<KeyValuePair>` İPTAL), `foreach` ise `$k => $v` verir (madde 2.8 +
10.12). Üç sözlük tipinde probe ile doğrulandı: anahtar SIRASI ve değer
SIRASI iki kapıda da birebir aynı, yalnızca taşıyıcı şekil farklı.

Uygulanan değişiklik: `Stack::toArray()` depolama/push sırasından **pop
sırasına (tepe önce)** çevrildi — .NET `Stack<T>.ToArray()` ile aynı yarı
(kaynak yorumu: "in the same order Pop would return the items"). Stack
erişim sırası LIFO olduğu için çıkış kapısı da LIFO oldu. `jsonSerialize()`
de aynı sıraya çekildi (tek kaynak: `toArray()`).
KALDIRILAN: `Stack::toArray(bool $preserveKeys)` — tek anlamı "depolama
sırasını anahtarlarıyla koru"ydu; ilkeyle taşıyıcı değişken öldü. Stack'in
dışa süren indeks kavramı yok (ListInterface değil). ArrayList'teki
`preserveKeys` DURUYOR — orada gerçek anlamı var (iç dizideki seyrek
anahtarlar).
Testler: StackTest +2 (foreach/asEnumerable eşitliği kilitleri, pop dizisi
eşitliği), ToArrayContractTest semantiği güncellendi. Kapı: 807 test /
151 248 assertion, yeşil.

### 4.3 offsetSet — Yol B — KARAR

null offset append yapar; SPL ArrayObject ile aynı semantik.
Doğrulandı: SPL de null'u append yorumluyor; boş string ayrı slot (native array'in null→'' cast'i uygulanmıyor). Dokümante edilecek.

### 4.4 offsetExists — array_key_exists — KARAR

SPL'den bilinçli ayrışma. SPL isset() kullandığı için null değerli elemanı "yok" sayıyor.
README'de "neden ArrayObject üzerine inşa etmedik" cevabının parçası.

### 4.5 İsimlendirme — KARAR

- Public API camelCase (değişiklik yok).
- private/protected property'lerde _ prefix kalkıyor: $_comparer → $comparer, _data → $data.
  Maliyet: src'de 100+ nokta, IDE ile tek refactor, testler varsa sıfır risk.

### 4.6 #region kalıyor — KARAR

Erişilebilirlik aracı (IDE'de blok kapatma/açma), stil tercihi değil. Önceki "kaldır" önerisi geri alındı.

### 4.7 Trait bölünmesi — ÖNERİ (karar değil)

Enumerable.php 71 KB. Trait'ler hem gezinilebilir birim verir hem #region bağımlılığını azaltır:
FilteringOperators, ProjectionOperators, SetOperators, OrderingOperators, AggregationOperators, ConversionOperators.
PSR-12 ile çelişmez.

### 4.8 Dosya içi sıralama standardı — KARAR

use → const → static property → instance property → ctor → arayüz implementasyonları → public → protected/private → sihirli metotlar.
#region etiketlerinin içeriğini de standartlaştırır.

### 4.9 strict_types=1 — KARAR (19.10.2026, kullanıcı kararı; UYGULAMA ayrı faz)

**UYGULAMA DURUMU (REVİZYON 23.12.2026 — F.32 KAPALI, `src/` 130/130 strict):**
51 eksik dosyanın tamamına `declare(strict_types=1)` eklendi; tek commit, tek
davranış etkisi (`BitHelper::ToIntArrayLength` — `floor()` float döndürüyordu,
strict modda `:int` dönüş tipinde `TypeError`; çözüm `intdiv`, emsal kod içinde
`ChunkIterator::findCount`, kalıp hata defteri 106). Bu maddenin "§9.16" atfı
GEÇERSİZ: §9 dondurulduğu için 9.16 madde olarak hiç yazılmadı — tek kaynak bu
madde + `phases/F.32-strict-types.md`. Aşağıdaki "göçün riski davranış değil,
mevcut gevşek çağrıların TypeError vermesidir" cümlesi YETERSİZDİ: strict mod
tanımlı olan dosyanın ayarı olduğundan `declare` eklemek gevşek çağıran
KULLANICI kodunu kırar — yani dış yüzeyde BC-break. Sonuç: bu göç v1.0.0'dan
önce olmak zorundaydı. Kanıt: `phases/F.32-strict-types.md` + changelog 2026-12-23.

**UYGULAMA DURUMU (ölçüm 18.12.2026 — BAYAT, F.32 ile kapandı; sayılar o günün):**
`src/` 130 PHP dosyasının 51'inde `declare(strict_types=1)` YOK. Dağılım
rastgele değil, göç yalnızca `Enumerables/` tarafında yapılmış:
- `src/` kökü: 16/19 eksik — 10 koleksiyon sınıfının TAMAMI (ArrayList,
  Dictionary, HashSet, LinkedList, OrderedDictionary, OrderedSet, PriorityQueue,
  Queue, SortedDictionary, SortedSet, Stack) + Comparer, EqualityComparer,
  ComparisonEqualityComparer, StringEqualityComparer, CollectionType.
- `Contracts/` 12/12 eksik, `Exceptions/` 6/6 eksik, `Iterators/` 3/3 eksik,
  `Utils/` 6/9 eksik.
- `Enumerables/` 81 dosyanın yalnız 8'i eksik.
Karar 19.10'da "96 dosya, 1'inde var" noktasından buraya geldi; ilerleme tek
dizin tarafında oldu. **Geriye dönük uygulama F.32 olarak ayrı fazdır**
(§9.16) — kör ekleme YASAK (bu maddenin kendi kuralı): dosya bazında ekleme
sonrası üçlü kapı + tip hatası üreten dosyaların ayrı ele alınması gerekir.
Teknik not (bu maddenin araştırma bulgusu): `strict_types` KIYASLAMAYI
DEĞİŞTİRMEZ; etkisi argüman/dönüş tipi sıkılaştırmasıdır — bu yüzden göçün
riski davranış değil, mevcut gevşek çağrıların TypeError vermesidir.

Karar: tüm `src/` dosyaları `declare(strict_types=1)` taşıyacak. Ayrı faz/commit (Faz 2b), kör ekleme YOK — önce tarama.

Araştırma bulgusu (probe, 19.10.2026): `strict_types` KIYASLAMAYI DEĞİŞTİRMEZ. `zend_compare`'de strict-tip dalı yoktur; `<` `==` `<=>` her iki modda birebir aynı davranır (`"apple" <=> $stringable` → `0` hem strict=1 hem strict=0). strict_types YALNIZCA tipli deklârasyonları (parametre/dönüş/property) etkiler. Kritik nüans: strict mod, fonksiyonun TANIMLI olduğu dosyanın ayarıdır, çağıranın değil.

Bu yüzden 2.14'ü BEKLETMİYOR — kıyaslama semantiği strict_types'tan bağımsız.

Mevcut durum (tarama 19.10.2026): `src/` 96 dosya, yalnızca 1'inde `strict_types` var (`ChainSentinel.php`); `tests/` 33 dosya, 16'sında var. Proje fiilen coercive modda — bu ihmal, tutarsızlık.

Gerekçe (kod sağlığı, davranış değil): Bugün `is_string`/`instanceof` kilitleri sayesinde strict bir şeyi bozmaz (Stringable, `is_string` dalına giremez → fallback `<=>`'a düşer, strict-bağımsız). Ama yarın biri `mb_strtolower($a)` çağrısını `is_string` kontrolü DIŞINA taşırsa, coercive mod sessizce yutar (PHP 9'da deprecated), strict mod anında TypeError verir → bug üretimde değil testte yakalanır. Kütüphane için doğru taraf fail-fast.

UYGULAMA PROTOKOLÜ (kör ekleme YASAK):
1. Tarama: string bekleyen fonksiyonlara (`mb_*`, `strcmp`, `strcoll`, `strnatcmp`, `sprintf`, `number_format`, `substr`, `preg_*`, `Collator::*`, `Transliterator::*`) `mixed`/`stringable` geçen ve `is_string`/`instanceof`/`(string)` ile korunmayan çağrı noktaları listelenecek.
2. Riskli nokta varsa: ya `is_string` kontrolü eklenir ya `(string)` cast'i ya da o dosya geçici istisna (gerekçeli, changelog'a).
3. `declare(strict_types=1)` tüm src'ye eklenir.
4. Üçlü kapı YEŞİL olmadan commit YOK. PHPStan zaten strict tip kontrolü yaptığı için (level 6, `mixed`→`string` zaten hata) analyse'nin 0 kalması beklenir; asıl kanıt phpunit + flow.
5. `tests/` tutarlılığı ayrıca ele alınacak (16/33 → tamamı), src'den ayrı commit.

### 4.10 Iteration-during-mutation: version/fail-fast KALDIRILIYOR — KARAR (19.10.2026, kullanıcı kararı)

Eski karar: .NET'in "Collection was modified" semantiği `_version` sayacıyla taşınmıştı (OrderedSet, SortedSet, OrderedDictionary, SortedDictionary + iterator'ları). Kullanıcı kararıyla GERİ ALINDI. Gerekçe: `_version` bir instance property'si ve PHP `==` TÜM property'leri karşılaştırır → eşit içerikli iki SortedSet (`_version` 1 vs 3) `==` ile EŞİT ÇIKMIYOR; `sa <=> sb` versiyon sayısını karşılaştırıyordu ("1 < 3" — mutasyon sayısı sıralama belirliyordu). Probe ile kanıtlandı (19.10.2026). "== beklenen davranışının bozulması kabul edilemez."

Yeni semantik (PHP doğal, dokümante): **iterasyon, başladığı andaki görüntüyü (snapshot) gezer; iterasyon sırasında mutasyon tanımsız değil, iterasyona etkisizdir.** Native array probe'u: by-value foreach + add → eklenen GÖRÜLMEZ (copy-on-write snapshot); unset → silinen yine görülür. By-reference foreach → canlı (PHP'nin kendi ayağına kurşun modu; kütüphane bu modu sunmaz).

Kapsam:
- 4 koleksiyon: `_version` alanı + mutasyon sayaçları + iterator'lara version geçişi SİLİNECEK.
- 4 iterator: version karşılaştırması + InvalidOperationException SİLİNECEK.
- ArrayList SAPMASI: `getIterator()` canlı iterasyon üretiyordu (probe: foreach sırasında add → 99 GÖRÜLDÜ; PHP native'den farklı). Snapshot'a çevrilecek — snapshot bedava: `yield from` yerine iterasyon anında dizi kopyası yerine PHP'nin kendi copy-on-write'ı; `foreach ($this->innerArray as ...)` generator'ı zaten çağrı anında snapshot üretir (ayrıntı probe ile doğrulanacak: `yield from` generator'I canlı okur, düz `foreach` gövdeli generator snapshot üretir — hangisi kullanılacağına göre test kilidi yazılacak).
- Kalan ihlal listesi: SortedSet/SortedDictionary `public $_version` (bug 13) — version alanı tamamen silindiği için bug 13'ün bu ayağı KENDİLİĞİNDEN KAPANIR; kalan public property'ler (`_items`, `_comparer`, `_keys`, `_values`) Faz 6'da.

UYGULANDI (19.10.2026, Faz 2b):
- 4 koleksiyondan `_version` alanı + tüm `$this->_version++` sayaçları silindi (OrderedSet, SortedSet, OrderedDictionary, SortedDictionary). Yetim docblock'lar temizlendi.
- 4 iterator (`OrderedSetIterator`, `SortedSetIterator`, `OrderedDictionaryIterator`, `SortedDictionaryIterator`): version karşılaştırması + `InvalidOperationException` atıldı; `rewind()` artık COW görüntüyü property'ye alır (SortedSet/SortedDictionary: doğrudan atama O(1); OrderedSet/OrderedDictionary: seyrek `_slots` için `array_values` O(n) — dürüst beyan iterator docblock'unda).
- ArrayList sapması KAPANDI: `ListIterator` snapshot'a çevrildi (ilk okumada `toArray()` görüntüsü; rewind'da tazelenir). `current/valid/offsetGet/offsetExists/seek/reversedCopy` snapshot okur. `count()` canlı kaldı (diğer iterator'larla tutarlı).
- YAN BUG bulundu ve düzeltildi: `FixedArrayList::toArray()` kaynağı olarak `getIterator()` kullanıyordu → ListIterator artık snapshot'u `toArray()`'dan aldığı için SONSUZ REKÜRSİYON. `toArray()` doğrudan `splFixedArray` döngüsüne çevrildi (hem recursion bitti hem iterator sarması olmadan daha hızlı).
- Overwrite istisnası (K-4 "version artmaz") kendiliğinden anlamsızlaştı: snapshot zaten değer değişiminden etkilenmez.
- Testler: 13 "Throws" testi snapshot semantiği testleriyle değiştirildi (add/remove/clear/removeWhere görmezden gelinir + canlı koleksiyon mutasyonu taşır). ArrayList'e snapshot kilidi eklendi. README hız tablosundan 6 "throws InvalidOperationException / version bump" satırı güncellendi.
- Üçlü kapı YEŞİL: analyse 0 + flow 22/22 + phpunit 821 test / 151311 assertion, 0 deprecation.
- Test stratejisi: exception bekleyen testler snapshot davranışını kilitleyecek şekilde TERSİNE çevrilecek (madde 2.10'daki `testCtorComparerIsStoredAndExposed` kalıbı).
- Doküman maddesi 10.43.

[REVİZYON 23.10.2026 gece — kullanıcı kararı, F.21 LinkedList keşfi: İTERASYON CANLIDIR (Seçenek 3). Yukarıdaki "snapshot" semantiği yerini bu sözleşmeye bıraktı.]

Yeni sözleşme (tek cümle): Bir koleksiyon üzerinde foreach, koleksiyonun O ANKİ yapısını canlı gezer; iterasyon sırasında mutasyon tanımsız değildir, exception üretmez ve gezinmeyi bozmaz; sonsuz tur riski kullanıcının sorumluluğundadır.

Gerekçeler (probe kanıtı — workspace/f21ll_iter_probe.php + f21ll_gen_probe.php; Win native 8.5, 200k, warmup + medyan 5, anti-DCE):

- SPL'nin tamamı canlıdır: SplQueue/ArrayIterator'da tur içi push GÖRÜNÜR; SplFixedArray/ArrayObject'ta tur içi overwrite ANINDA görünür. PHP'nin kendi ruhunda canlılık var; snapshot bizim icadımızdı.

- Bench: sınıf-iterator CANLI 26,8 ms | sınıf-iterator SNAPSHOT 23,8 ms | generator CANLI 8,1 ms | generator SNAPSHOT 8,7 ms. Snapshot ALMAK sınıf protokolünde HIZLANDIRIYOR (pointer yerine düz dizi indeksleme); asıl maliyet kullanıcı-landi rewind/valid/current/next çağrıları. Snapshot'ın performans gerekçesi çöktü; node motorunda snapshot her tur başına gerçek malzemeleme demekti.

- .NET modeli (versiyon + exception) kapalı kalmaya devam eder: _version alanı == dürüstlüğünü bozar (madde 2.16 "== zehri"; orijinal red gerekçesi geçerli).

Motor bazlı sonuç:

- Dizi motorlu tipler: foreach PHP'nin kendi COW görüntüsü üzerinde koşar; mutasyon yapılmadıkça görüntü = canlı yapıdır (sıfır ek maliyet). "Tur içi mutasyon görünmez" ifadesi yalnızca mutasyon gerçekleşip kopya oluştuysa geçerlidir — PHP native array davranışının birebiridir; ayrıca elle snapshot ALINMAZ.

- Node motorlu tipler (LinkedList): gezinme canlı düğüm grafiğindedir. Unlink, gezinme bağlantılarını (next/prev) KORUR; yalnız list pointer'ı (ve değer) geçersiz kılınır — silinen düğüm üzerinden tur doğru devam eder (probe S5: tam tur [1,2,3,4,5]; eski invalidate: [1,2,3] sessiz kırpılma — en tehlikeli hata sınıfı).

- rewind tazeleme bedeli KALKTI: yeni tur taze yapıyı zaten canlı görür. (ArrayList ListIterator'ının mevcut snapshot/rewind mekanizması çalışmaya devam eder; sadeleştirme ayrı iştir, KAPALI tip kaydını yeniden açmaz.)

Kapsam: bu revizyon 4.10'un semantiğini değiştirir; 2.21'in rewind-tazeleme cümlesi geçersizleşti (yüzey kararları geçerli). İteratör ÜRETİM modeli: madde 4.12.

---

### 4.12 İteratör üretimi: generator govdesi koleksiyonda; self-Iterator RED — KARAR (23.10.2026, kullanıcı kararı; F.21 LinkedList)

Karar: Koleksiyonlar IteratorAggregate kalır; getIterator() her çağrıda taze generator üretir ve generator govdesi koleksiyon sınıfının içinde yaşar — private/protected iç yapıya serbest erişim, PHP'nin internal karşılığı. Ayrı iterator sınıfı yazma zorunluluğu kalkar; "IteratorAggregate iç yapıyı public'e zorlar" gerekçesi geçersizleşir.

Kanıt (workspace/f21ll_gen_probe.php + f21ll_iter_probe.php):

- Hız: sınıf-iterator 26,8 ms → generator 8,1 ms (3,3x; 200k node tam tur, medyan 5). SPL referansı 3,2 ms — PHP userland tavanı bu (1.6: SPL'ye dönüş yok).

- Self-Iterator (koleksiyonun kendisi Iterator) RED: gezinme state'i tek nesnede yaşadığı için aynı koleksiyonda iç içe foreach SESSİZCE bozulur (probe: 36 ≠ 198) ve eşzamanlı iki tüketim (zip deseni) çöker. PHP userland'de SPL'nin C iterator-cache'i yoktur; PHP'nin kendi ArrayIterator'ı da aynı senaryoda bozuk (36). Sessiz yanlışlık kabul edilemez.

- IteratorAggregate + generator iç içe tüketimi doğru üretir (her foreach taze generator; probe 198 OK).

Kurallar:

- Enumerable'ın kaynağı koleksiyon nesnesi kalır (generator DEĞİL): generator tek kullanımlıktır (probe S4: ikinci tüketimde "Cannot traverse an already closed generator").

- Üretici metot protected/private olabilir; dışa yalnız IteratorAggregate kapısı verilir.

- Mevcut koleksiyon iterator sınıfları kendi tip oturumlarında generator'a taşınır; sahte-OuterIterator sorunu (2.21) sınıf kalkınca kendiliğinden kapanır.

- Yüzey geçişlerinde tüketici taraması şart (2.21 kalıbı): Countable/ArrayAccess/Seekable/ReversedCopy tüketici kanıtıyla karar verilir; kanıtsız yüzey kalkar, kanıtlı korunur veya eşdeğeri kurulur.
[UYGULAMA NOTU 24.10 (F.21-2, kullanıcı onayı): LinkedList'ta sınıf-iterator'da kalındı; 2.21 yüzey temizliği uygulandı (sahte-OuterIterator silindi, Countable korundu). GENERATOR GEÇİŞİ ERTELENDİ — somut engel: `Enumerable::__construct` → `convertToIterator` IteratorAggregate dalında `getIterator()` SONUCUNU `_iterable`'a sabitler; generator tek kullanımlık olduğu için `tryCountCalculate` O(n) turuyla tüketir ve aynı zincirin sonraki tüketimi (`toArray()`) BOŞ dönerdi (bugün sınıf-iterator rewind edilebilir olduğu için `count()`+`toArray()` kalıbı çalışıyor — LinkedListTest::testEnumerableDoubleConsumption kilidi). Geçişin ön koşulu: Enumerable'da "her rewind'da taze üretici" altyapısı (convertToIterator IteratorAggregate dalının yeniden tasarımı; Countable devri + zincir etkileri — ayrı iş, tüm koleksiyonları ilgilendiriyor). Hız kazancı gerçek (26,8→8,1 ms) ama doğru sıraya girdi; ReverseIterator::rewind() bug düzeltmesi bu oturumda yapıldı (asEnumerable()->reverse() LinkedList'ta BOŞ dönüyordu).]

[ADAY ÇÖZÜM NOTU 24.10 (playground oturumu, kullanıcı isteği — KARAR DEĞİL, taslak): "her rewind'da taze üretici" altyapısı için üç model workspace'te kuruldu, doğrulandı ve ölçüldü (f21_412_wrapper.php + f21_412_verify.php 14/14 PASS + f21_412_bench.php + f21_412_m5.php + f21_412_m6_factory.php):

(M3/M4) RewindableGeneratorIterator sarmalayıcısı: rewind() factory'yi yeniden çağırır (parantezli çağrı — playground'daki `$this->createFn()` method-call tuzağı düzeltmesi). DAVRANIŞSAL OLARAK YETERLİ: nested 3×3=9, paralel iki tüketici, çift tüketim, canlı iterasyon (4.10 rev), Countable devri, rewind-öncesi tembel üretim PASS; gerçek Enumerable'e sabitlenince count()+toArray() kalıbı çalışıyor — yani 4.12 engeli sarmalayıcıyla Enumerable'a SIFIR değişiklikte kırılabilir. ANCAK HIZ RED: eleman başına çift dispatch (wrapper→generator) 200k tam turda dizi motoru 16,5→35,6 ms, node motoru 22,8→36,0 ms — sınıf-iteratörden KÖTÜ; çift tüketimde 32,7→70,1 ms; 100×500 kısa turda 4,2→8,8 ms. Generator geçişinin amacı (26,8→8,1 ms) sarmalayıcıyla ölüyor: geçiş yolu DEĞİL, en iyi ihtimalle uyumluluk köprüsü.

(M5) Aggregate-taşıyıcı: her foreach'ta PHP getIterator()'i kendisi çağırır → ham generator hızı (6,9 ms) + çift tüketim doğal; karşıt kanıt: ham generator bugünkü Enumerable'a sabitlenince "Cannot traverse an already closed generator" (blokerin canlı kanıtı). Koşul: Enumerable'ın _iterable sabitleme tasarımının değişmesi.

(M6) FABRİKA MODELİ — ASIL ADAY: .NET IEnumerable kendi başına bir enumerator FABRİKASIDIR (GetEnumerator()); eşdeğerde Enumerable fabrika (Closure():Iterator) + opsiyonel sayım fabrikası tutar, her terminal tüketimi fabrikadan taze zincir çeker. Prototip: tam tur 6,8 ms (ham generator hızı, eleman-başı dispatch YOK), çift tüketim yapısal doğru, sayım devri kuralları tryCountCalculate'ın bugünkü kurallarıyla birebir eşlenir (where sayımı geçersiz kılar — prototipte önce yanlışlıkla devraldı, kurala göre düzeltildi; select devralır; skip/take kendi kuralıyla düzeltir). Bedel: Enumerable refactorü (convertToIterator + _iterable tüketim yüzeyi) — 4.12 notundaki "ayrı iş" tam olarak budur; M6 kapsamı netleştirmiştir. Karar BEKLİYOR (kullanıcı).

[EK MÜŞTERİ KANITI 24.10 — F.21-4 HashSet (I-3): bloker HashSet'te de canlı — `getIterator()` doğrudan generator döndürse 25,45→8,08 ms (3,1x) AMA ikinci tur "already closed generator" + Countable kaybı; `count()`+`toArray()` kalıbı sınıf-iterator sayesinde çalışıyor (canlı kanıt: 200000+200000). Zincir motorlu ikinci tip olarak M6'nın kapsamı iki tipte doğrulandı; sarmalayıcı modeli HashSet'te de hız RED (aynı çift-dispatch maliyeti).

Ders (playground keşfi, aynı oturum): self-Iterator RED bir daha doğrulandı — koleksiyon-Iterator'da nested foreach 3×3=3 (9 değil), iki asEnumerable eşzamanlı 3 (9 değil); src/ArrayList (IteratorAggregate) aynı senaryolarda 9/9. Ayrıca koleksiyon-Iterator modeli Countable/ArrayAccess hızlı yollarını da öldürür (B-15 dersi).]

[UYGULAMA NOTU 25.10 — M6 FAZ A UYGULANDI `6a31299` (kullanıcı onayı 24.10 gece, faz planı A/B/C): Enumerable fabrika modeline taşındı — `_iterable` sabitlemesi KALKTI. Alanlar: `_factory` (Closure():Iterator) + `_countFn` (sayım fabrikası) + `_baseFactory`. `factoryOf()` IteratorAggregate dalında `getIterator()` SONUCUNU değil ÇAĞRISINI saklar → 4.12 bloker KIRILDI: `count()`+`toArray()` kalıbı LinkedList/HashSet/Dictionary'de yapısal doğru (kanıt 13/13, m6_fazA_proof.php). `tryCountCalculate` 60 satırlık instanceof zinciri SİLİNDİ (K-1): sayım devri artık her derive'da kural (devral/duzelt/gecersiz-kil; harita eski zincirle birebir — skip max(0,c-n), take min(n,c), defaultIfEmpty c==0?1:c, where vb. geçersiz). Eager doğrulama paritesi: chunk/cast validasyonları zincir kurulumunda atar. OrderedEnumerable: sıralama durumu OrderedIterator örneğinden SPEC LİSTESİNE taşındı (fabrikada nesne kontrolü olanaksız; thenBy throw kapısı + aynı-nesne mutasyonu birebir korundu). SortIterator (IteratorAggregate) iteratorize() ile zincire Iterator girer — sıralama her tükette taze. cache() memoize closure (paylaşılan örnek korunur). sequenceEqual kimlik kısa yolu closure kimliğine taşındı. Test kilitleri: ctor 2 parametre (kaynak + dahili countFn), tip iterable|Closure (genişleme). KAPI: analyse 0 + flow 22/22 + 985 test / 157 032 assertion. KALAN: Faz B (A/B hız ölçümü — beklenti: closure dispatch zincir başına, bugünkü hıza eşit/yakın) + Faz C (koleksiyon getIterator generator havali — 3x kazanç TİP OTURUMLARINDA devreye girer; OrderedSet'ten itibaren tipler yeni altyapıyla doğar).] [FAZ B SONUCU 25.10 — HIZ PARITESI OLULDU (commit yok, ölçüm fazı): A/B `d5c2fdd` worktree vs `6a31299`; 6 senaryo × 4 motor; iç içe 5 A/B turu, medyanların medyanı, gc kapalı, gürültü eşiği 0,05 ms. En kötü gürültü-üstü sapma +%1,4; hiçbir senaryoda >%10 yok. S4a zincir kurulumu +0,4-0,5 µs/çağrı (göreceli +%40-50, mutlak ihmal) — dispatch ZİNCİR BASINA varsayımı DOĞRULANDI; S5 aynı zincirle 100 kısa turda parite (eleman başına maliyet YOK). Metod dersi: tek-process A/B gürültülü (Dictionary 56-72 ms sürüklenme, aynı kodla -%12/+%20 yüzde salınım) — iç içe A/B turu + turlar arası medyan şart (`workspace/m6_fazB_runner.php`). Kalan: Faz C (tip oturumlarında generator havali).] [FAZ C MUSTERI NOTU 26.10 - F.22 E-1 `5cc086d`: hash motoru (Dictionary + HashSet) fabrika modeline tasindi - Dict/HS getIterator() uretici govde + iki-tablo COW; DictionaryIterator/HashSetIterator/createIterator SILINDI; getKeys/getValues closure+countFn; _keys/_values cache + __clone KALKTI; asEnumerable($this). EK BULGU: Dict karisik yerlesim sirasi (toArray/toList iki ayri dongu) foreach'a hizalandi (4.2, kesif P2c). Kalan Musteri: ArrayList+LinkedList (E-2, ListIterator/LinkedListIterator yuzey kararlari ile).]
---

[UYGULAMA NOTU 26.10 — F.22 E-2 UYGULANDI `5abc4eb` (dizi/node motoru, kullanici karari): ArrayList/LinkedList generator govdeye tasindi; ListIterator + LinkedListIterator SILINDI. LinkedList reversed() closure uretici + countFn (486e13a emsali). EK BULGU (madde 62 kardes taramasi): TakeLastIterator fallback tamponu rewind sonrasi foreach ile bos-kaynak generator'inda cokuyordu (latent bug — E-1 5cc086d'den beri bos Dict/HS takeLast ayni hata); while(valid) desenine cevrildi. A/B (n=100k medyan 5, dogru-autoload e2_base worktree): AL foreach 10,5→3,3 ms; LL foreach 20k 2,4→1,0; LL reversed 2,3→0,8; AL asEnum sum 9,4→5,4. ReversedCopy avantaji bilincli gozardi — kullanici alternatif cozum arayisinda (2.21 uygulama notuna bak).]

### 4.13 ReadOnly / immutable görünüm YÜZÜYÜ — KARAR (18.12.2026; F.26-F3 KAPANDI)

Kural: kütüphaneye `readonly` sınıf, `asReadOnly()` sarmalayıcı veya salt-okunur
görünüm API'si EKLENMİYOR. F.26-F3'ün üç seçeneği (RED / kısmi `asReadOnly()` /
v1.1) arasında **RED**. Yayın öncesi API yüzeyi genişletilmiyor: bir görünüm
tipi eklemek kolay, 1.0.0 sonrası kaldırmak sürüm kırar.

Yayından sonra (v1.1+) yeniden değerlendirilir. O günün üç sorusu
`phases/F.26-kucuk-borclar.md` §F3'te kayıtlı. Sıralama notu: önce F.33 (iç
yapı görünürlüğü, madde 4.1 + bug 13) — görünürlük sızıntısı varken readonly
görünümün anlamı yok.

[REVİZYON 19.12.2026 — F.33 keşfi: yukarıdaki `madde 4.1` atfı YANLIŞ. 4.1
"Zorunlu arayüz seti" ve gövdesinde iç yapı sözü geçmiyor; kuralın gerçek
yatağı 2.21 (iterator ayağı) + §9 F.21 kriter 2. Yazım hatası değil,
atıf hatası: kural 4.14'te tek cümle olarak yazıldı.]
### 4.14 İç yapı görünürlüğü: private — KARAR (19.12.2026; UYGULANDI F.33)

Kural: koleksiyonun iç temsili (motor durumunu taşıyan her property)
`private`dır; `public` ve `protected` iç yapı YASAK. Gerekçe: yazılabilir
public alan, sınıfın kendi sözleşmesini (sıralı invariant, benzersizlik,
slot/chain tutarlılığı) dil seviyesinde korumaz — 18.12 ölçümü:
`$s->_items=['zzz','aaa']` sonrası `contains('a')` false, `min()` 'zzz',
exception yok. Kalıp kaynağı F.28'de doğru yazılmış PriorityQueue.

`private` src'yi kırmaz: PHP'de private alan class-scope, 40 çapraz-nesne
erişiminin tamamı aynı sınıf içinde. protected bu projede işlevsiz (6
sınıfın hiçbiri türetilmiş değil, hiçbiri trait kullanmıyor). KAPSAM DIŞI:
`_comparer`/`_hasNullSlot` protected kaldı (zaten yazılamıyor + test
kilidi, 2.12); `final` sınıf kararı ayrı iş (4.13 yayından önce yasak).
Kanıt ve ölçüm: `phases/F.33-ic-yapi-gorunurlugu.md`.

## 5. Exceptionlar

### 5.1 SPL'den türet + marker interface + final + @throws — KARAR

GekCollectionsExceptionInterface tüm hatalarda; LogicException / RuntimeException dalları için ara arayüzler.

Eşlemeler:
- ArgumentOutOfRangeException → OutOfRangeException'dan
- NotSupportedException → BadMethodCallException'dan
- InvalidArgumentException → InvalidArgumentException'dan
- InvalidCastException → native TypeError (kendi sınıfı yazma)
- ObjectDisposedException → UYDURULMAYACAK (PHP GC dili, IDisposable semantiği yok)

### 5.2 Global hata hook'ları kurulmuyor — KARAR

set_error_handler, set_exception_handler, register_shutdown_function uygulama tarafına bırakılıyor. Üçü de global state mutasyonu.

---

## 6. Doğrulanan buglar → `ERRORS.md` BÖLÜM B

18.12.2026'da bu bölümden `ERRORS.md`'e taşındı (bug kaydı karar değildir; kök
neden analizi tekrarlanmasın diye duruyor). Atıf biçimi değişmedi: `bug 10`.

## 7. Performans

### 7.1 LinkedListNode sıcak yolu — KARAR (uygulandı 24.10.2026, `1506e69`, F.21-2)

[UYGULAMA NOTU 24.10: Plan uygulandı + üç karar netleşti: (1) `value` .NET-parite PUBLIC get/set (`public mixed $value` — .NET `Value` settable; listedeki düğümün değerini değiştirmek meşru ve O(1)); bağlantı alanları `public private(set)` + `@internal link()`. (2) Sınıf `final` (bağlantı invariant subclass'ta savunulamaz; alt sınıf taraması: YOK). (3) `detach()` YALNIZ `list` temizler — `value`/`next`/`prev` KORUNUR: next/prev canlı iterasyon için (4.10 revizyonu, S5 tamiri: eski invalidate turu sessiz kırpıyordu), value .NET paritesi + düğümün yeniden kullanılabilirliği için. Magic üçlü ve E_USER_ERROR silindi; `__call` zaten ölü koddu. Grouping.php'deki aynı anti-pattern AYRI İŞ (kullanıcı kararı 24.10: F.21 tip-odaklı akışı bozulmasın; borç faz dosyasında kayıtlı). Bench (n=5000, Win, medyan): addLast 12,6→2,0 ms; find tam tarama 1084→679 ms.]

Mevcut: __get / __set / __call üçü de debug_backtrace() ile InternalAccessPerms kontrolü yapıyor. [KAPSAM 18.10.2026: Aynı anti-pattern src/Enumerables/Iterators/Grouping.php satır 165/183/202'de de var (debug_backtrace ile iç erişim koruması); tedavi aynı, aynı fazda ele alınacak.] [KAPANIŞ 11.11.2026 — F.26-F1 `1b9d487`: Grouping ayağı KAPANDI. Tedavi LinkedList'tan FARKLI: magic üçlü + whitelist ÖLÜ KOD olarak silindi (asimetrik görünürlük tedavisine gerek yok — Lookup'un Grouping'e erişiminin tamamı zaten public getter/setter; magic tetikleyen doğrudan property erişimi src+tests'de SIFIR). Yan kapanan: Grouping `Iterator` uyguluyordu (madde 4.1/4.12 ihlali) → `IteratorAggregate` + `yield from` generator gövde; gezinti durumu self'te yaşadığı için çift tüketim/iç içe tur bozulması tuzağı da kalktı (test kilitli). src'de gerçek debug_backtrace çağrısı SIFIR.]
Sorun: linked list'in tüm operasyonları node property erişimi; her erişim magic metod + debug_backtrace. debug_backtrace her çağrıda tam çağrı kulesünü dizi olarak inşa eder.
Ek sorunlar:
- trace[1]['class'] kırılgan; whitelist dışı bir çağıran (sıralama yardımcısı, serializer, iterator) E_USER_ERROR ile fatal üretir.
- Docblock @property ile yasaklanan erişim reklam ediliyor; IDE autocomplete gösteriyor, çalışma zamanı fatal veriyor.
- E_USER_ERROR kütüphane için yanlış araç; exception atılmalı.

Çözüm: PHP 8.4 asimetrik görünürlük (php ^8.5 hedefleniyor):
    public private(set) mixed $value;
    public private(set) ?LinkedList $list = null;
    public private(set) ?LinkedListNode $next = null;
    public private(set) ?LinkedListNode $prev = null;

    /** Yalnızca LinkedList bağlantı güncellemesi için. @internal */
    public function link(?LinkedListNode $prev, ?LinkedListNode $next, ?LinkedList $list): void

Kazançlar: okumalar gerçek property erişimi (magic yok, backtrace yok); yazma hâlâ korumalı ve daha güçlü garanti; addLast içindeki üç ayrı magic set tek link() çağrısına iner; docblock gerçeği söyler; sınıf ~100 satır küçülür. .NET LinkedList<T>.Value/Next/Previous/List public getter semantiğine daha yakın.

link() public'liği: bugünkü __call whitelist'i de aşılamaz değil (closure/trait bağlamlarında trace[1]['class'] beklenenden farklı çıkar); bugünkü koruma gerçek değil yanılsama, karşılığında tüm sıcak yol ödeniyor. @internal + doküman, sahte duvardan iyi.

Ölçüm: tools/benchmark.php'de altyapı var. "LinkedList addLast 100k" ve "find tam tarama" senaryoları eklenecek.

---

## 8. Bağımlılıklar → `composer.json` + `project_structure.md` §1

18.12.2026: bu bölüm KALDIRILDI — içerdiği üç bilginin kaynağı zaten başka:
- `php ^8.5` + `ext-mbstring` require, `ext-intl` suggest → `composer.json`.
- Yüzey bazında intl gereksinim haritası (hangi fabrika `NotSupportedException`
  atar) → `project_structure.md` §3b + `phases/F.30` (KAPALI).
- `cuni2006/languagedetector` → `composer.json` `suggest`.

Karar olarak kalan tek cümle: **kütüphanenin composer bağımlılığı YOKTUR;
ext-mbstring hard require, ext-intl koşullu yetenektir (F.30).**

## 9. Açık kalanlar (öncelik sırasıyla)

> **KURAL (18.12.2026):** Bu bölüm BÜYÜMEZ. Yeni açık iş `session_handover.md`
> §SIRADAKİ İŞ'e yazılır; burada yalnız tarihsel kapanış kaydı durur. Gerekçe:
> iş listesi üç yerde tutuluyordu (§9, §10, handover) ve üçü farklı şey söylüyordu.
> Aşağıdaki KAPALI maddeler arşivdir — silinmedi, çünkü kapanış gerekçeleri
> başka hiçbir yerde tam olarak yok.

1. [KAPANDI] Tip elemesi — madde 1.5. Envanter kapandı. GÜNCEL SAYI (18.12.2026): 11 koleksiyon (10 CollectionInterface uygulayıcısı + PriorityQueue) + Enumerable + iterator'ları. Eski metindeki "12" F.20 öncesi anlıktır.
1b. [KAPANDI] Stack ve Queue CollectionInterface uyguluyor — madde 1.8.
1c. [KAPANDI 11.12.2026 — F.28, commit `6668032`] Heap / PriorityQueue — madde 1.9 KAPANIŞ NOTU. `PriorityQueue` v1.0 kapsamında; 1.6 istisnasına gerek kalmadı (.NET de kendi heap'ini yazıyor).
1d. [KAPANDI 11.12.2026 — F.29, commit `b6a73e1`, madde 2.16 REVİZYONU. Açılış kaydı: [AÇILDI 11.12.2026 — F.28 G7 kardeş taraması, hata defteri 91.3] **Eşitlik/hashing kapısı yetenekli tipleri kapsam dışı bırakıyor** (`phases/F.29-esitlik-kapisi.md`): `ValueEqualityComparer::eq` ve `HashEngine` koleksiyon dalı `instanceof CollectionInterface` ile giriyor; o arayüzü uygulamayan `AsEnumerableInterface` + `Traversable` uygulayıcıları (`Grouping`, `RangeIterator`, `PriorityQueue`) düz-nesne yoluna düşüyor → `get_object_vars` private alanları görmez → **her örnek birbirine eşit, hash'leri eşit**. `Grouping`/`RangeIterator` F.28'den beri böyle (PQ bug'u yaratmadı, üçüncü örneği yaptı). Kodun kendi yorumu aynı bug'u 22.10'da ArrayList için tanımlıyor (`ValueEqualityComparer` satır 125-127). **Yayın öncesinde kapatılması önerilir** — `EqualityComparer::value()` vitrin özelliği. Kanıt: `workspace/probe_g7_bug_proof.php`, `probe_g7_bug_class.php`, `probe_g7_fixscope.php`.
2. [KAPANDI] Clone stratejisi — madde 11. Derin kopya yok; yalnızca LinkedList'e __clone yazılıyor, diğer tiplerden kaldırılıyor.
3. [KAPANDI] add/contains girdi tipi — madde 2.5 KESİN (yalnızca KeyValuePair).
4. [KAPANDI] asEnumerable() sözlük semantiği — madde 2.8 KESİN ($k => $v).
5. [KAPANDI] Custom comparer serileştirme akıbeti — madde 3.9 (yüzey daralması 2.10 + taşıma kuralı 3.9). A/B tartışması geçersizleşti.
6. [KAPANDI] asEnumerable() dönüş tipi: EnumerableInterface — karar madde 2.9.
7. [KAPANDI — KARAR TERSİNE DÖNDÜ 18.10.2026] Stack/Queue'da comparer: GEREKSİZ, ctor'dan KALKIYOR. Önceki kapanış (1.8 + 2.2 dipnot 1 "comparer kalmalı") madde 2.10 ile iptal edildi: özel eşitlik ihtiyacı asEnumerable zinciri ve per-call callable metotlarla karşılanıyor, contains default eşitlik kullanıyor.
8. [KAPANDI 24.10.2026 — F.21-3, commit `e05eea8`] Dictionary JSON semantiği: KARAR = 4.11 pair listesi (`jsonSerialize()` → `toArray()` çıktısı, `[["a",1],["b",2]]`); KeyValuePair dizisi DEĞİL, iç yapı DEĞİL. Madde 4.2 üçüncü kural: json ile toArray birebir aynı sıra/şekil. Eski halde json_encode iç yapıyı sızdırıyordu ({"_data":{"<hash>":["a",1]},"_chains":[],"_count":2}).
9. [KAPANDI 12.12.2026 — F.30 oturumu, kullanıcı kararı] v1.0.0 tag’i: yanlış yerdeki eski annotate tag (`e9e2c22`, HEAD’dan 125 commit geride, F.29 canlı bug’ını içeren sürüm) SİLİNDİ (`git tag -d v1.0.0`; hedef commit `main`de duruyor, nesne kaybı yok). KARAR: tag YAYIN ANINDA, yayınlanacak HEAD’e atılacak. Kalan yayın hazırlığı (CHANGELOG/CONTRIBUTING/CI/remote/Packagist) = F.31.
10. Bitiş tanımı: "yayına hazır" cümlesinin doğrulanabilir karşılığı.
11. Str.php (29 KB) ve BitHelper kapsamı: koleksiyon kütüphanesinin parçası mı, @internal mi, ayrı paket mi. [NOT 18.10.2026: ext-intl opsiyonel kararı Str'ın çekirdek statüsünü etkilemiyor — i18n kütüphanenin farklılaşan yönü (proje yapısı kararı), intl yalnız Transliterator yolunu besliyor. @internal/ayrı paket sorusu hâlâ açık.]
12. [KAPANDI 27.10.2026 — F.24, commit `a1a620a` + `7522432`] Sözleşme testleri: JsonSerializableContractTest + SerializationContractTest KAPANDI (10 tipi döngüyle geçen şemsiye testler + otomatik keşif kilidi: yeni koleksiyon tipi CONTRACT_TYPES listesine eklenmezse test kırmızıya düşer; `_` prefix / 15+ haneli sayısal anahtar dedektörleri payload ağacı + ham serialize + JSON anahtarları üzerinde). .NET API uyum ayağı AYRI TUR (kullanıcı kararı 27.10 — F.21 kriter 4 tip tip yaptı, tekrar değil). Tamir edilen açıklar: madde 3.3 Enumerable fail-fast (json_encode sesiz {} → NotSupportedException) + madde 11 boş __clone ×4 kaldırıldı. [NOT 22.10.2026: F.21 kriter 6-7 ile birlikte ele alınacak.]
13. Stack round-trip terslenmesi — KAPANDI (18.10.2026, kullanıcı kararı: .NET PARİTESİ KORUNUYOR, ctor DEĞİŞMİYOR).
    Doğrulanan davranış (çift taraflı probe: PHP 8.5.11 + .NET 10.0.402, aynı makine):
    - ctor gelen iterable'ı enumerasyon sırasında push eder; son eleman tepeye gelir (peek([1,2,3])=3).
      .NET kaynağı (Stack.cs ctor yorumu) aynı kuralı söylüyor: "pushed onto the stack in the same order
      they are read by the enumerator".
    - Iterator tepeden iter (foreach [3,2,1]); ardışık foreach'ler aynı sırayı verir, MUTASYON YOK.
      Terslenme foreach'te DEĞİL, yalnız round-trip'te (asEnumerable çıktısını ctor'a geri verme) olur.
    - ctor([1,2,3]) == push(1);push(2);push(3) — "ctor = toplu push" eşdeğerliliği iki dilde de doğrulandı.
    - Round-trip bir PERMUTASYONDUR: iki turda identity (T²=id), veri kaybı yok.
    Kullanıcı gerekçesi: "Dizi verip ters almak LIFO'nun doğası; bu bir bug değil, dikkatsiz programcı
    tuzağı. Tecrübeli kullanıcı zincirde zaten reverse() kullanır; ctor'a gizli tersleme gömmek 'ctor ne
    yapıyor?' belirsizliği üretir."
    Eski KARAR KURALI (ctor ters doldurur) İPTAL. toStack() ileride eklenirse ctor'ın push-order
    davranışı doğal kalır: zincirin son elemanı tepeye gelir; peek istenenin tersiyse zincir açıkça
    reverse() edilir. Queue'da sorun yok: FIFO round-trip iki dilde de identity.
    Kalıcı iş: StackContractTest'e T²=identity kilidi + doküman cümlesi madde 10.36 (Faz 6 ile birlikte).
14. [KAPANDI 18.10.2026 — kullanıcı kararı: .NET gibi olsun] Stack::toArray() sırası.
    Kullanıcı gerekçesi: "Koleksiyonu foreach ile gezerken ayrı toArray'ın ürettiği ayrı sırada olmamalı."
    Uygulama ve genel ilke madde 4.2'ye taşındı (üçüncü kural). Önerilen "mevcut hal kalsın" reddedildi:
    öneri, Stack'i kütüphanenin kendi sıra ilkesinin istisnası yapacaktı.
    Kalan iş: YOK — README "Terminal / conversion contract" bölümüne tip bazlı sıra
    tablosu + Stack örneği eklendi (18.10.2026, commit b3d2381); madde 10.37 yazıldı.
15. [DÜZELTİLDİ 18.12.2026: AÇILDI DEĞİL, KAPANDI — `phases/F.21-collection-audit.md`
    "KAPALI (26.10.2026, `fe28bc1`) — tip sırası 10/10 tamamlandı" diyor; bu satır
    22.10'dan beri güncellenmemiş. Önceki etiket:] [AÇILDI 22.10.2026 — kullanıcı kararı] **F.21 koleksiyon denetimi**
    (`phases/F.21-collection-audit.md`): 10 koleksiyon tipi sekiz sabit
    kriterde tek tek denetlenecek — (1) genel performans, (2) iteratör
    erişimi için public yapılan iç yapıların sızıntısı, (3) iterator yapısı
    + performansı, (4) koleksiyona özgü metotlar (.NET esinli), (5) toArray
    performansı/iyileştirmeleri, (6) serialize doğruluğu, (7) JsonSerializable,
    (8) gerekli tiplere toList. Sıra: ArrayList → LinkedList → Dictionary →
    HashSet → OrderedSet → OrderedDictionary → SortedSet → SortedDictionary →
    Stack → Queue. **Madde 2.17 (terminal dönüş yüzeyi) bu fazdan SONRAYA
    ertelendi** (karar DEĞİŞMEDİ, uygulama ertelendi — 2.17'ye sıra notu
    düşüldü).

16. [AÇILDI 18.12.2026 — doküman denetimi] **F.32 strict_types geriye dönük
    göçü** — madde 4.9 kararı geçerli ama `src/`'de 51 dosyada eksik
    (10 koleksiyon sınıfının tamamı + Contracts + Exceptions + Iterators).
    Kör ekleme YASAK (4.9'un kendi kuralı): dosya bazında + üçlü kapı +
    TypeError üreten çağrıların ayrı ele alınması. Öncelik: koleksiyon
    sınıfları (public API yüzeyi).
---

## 10. Dokümantasyona yazılacak cümleler (birikmiş liste)

> **BU LİSTE 18.12.2026'da DONDURULDU — F.31'de yeniden yazılacak.** İki neden:
> (1) Ölçüldü: 43 maddenin 23'ünün kök `README.md`'de karşılığı yok — liste
>     izlenmiyor, kimse de saymıyor.
> (2) Hedef dosyanın rolü net değil: README kullanıcıya dönük mü, indeks mi,
>     her ikisi mi? Rol netleşmeden bu listeye madde eklemek yanlış yere yığmak.
> Yeni cümle gereksinimi doğarsa buraya DEĞİL `session_handover.md` §SIRADAKİ İŞ
> içindeki F.31 maddesine yazılır. Aşağıdakiler GEÇERLİ gereksinim kaydıdır,
> yalnızca eklenmez; F.31'de README'ye karşı diff'lenerek tüketilir.

1. Sıra semantiği karşılaştırma tablosu: hangi tip hangi sırayı garanti eder (Dictionary vs OrderedDictionary, HashSet vs OrderedSet).
2. Dictionary offsetGet(null) → null; ArrayList offsetGet(null) → append. Tip semantiği farkı.
3. EquatableInterface / ComparableInterface PHP operatörlerini etkilemez.
4. Özel comparer verildiğinde EquatableInterface devri kullanıcı sorumluluğunda.
5. SortedSet/SortedDictionary'de eşitlik compare()==0'dan türer; ayrı eşitlik karşılaştırıcısı yoktur ve olamaz.
6. Türetilmiş adapter hash tabanlı operatörlerde geçerli değildir.
7. Hash'ler serialize edilmez — hash uzayı değişebilir, bu bir tasarım kilididir.
8. [GEÇERSİZ 18.12.2026 — tip F.20 ile kaldırıldı (madde 2.19); README'YE YAZILMAZ. Tarihsel kayıt:] ObjectStorageSet serileştirilebilir; unserialize sonrası kopya semantiği (bkz. 10.19). [DÜZELTİLDİ 17.10.2026: eski hali "serileştirilemez"di, madde 3.5 kararıyla geçersiz — 10.19 ile çelişki giderildi.]
9. Enumerable serileştirilemez; önce toArray().
10. SPL sınıfları koleksiyon değildir; Enumerable::wrap() veya AsEnumerableInterface.
11. LinkedList yalnızca sık ön ekleme veya node referanslı O(1) silme içindir; rastgele erişim/tarama için ArrayList.
12. [REVİZE 22.10 — madde 4.11] Dictionary/OrderedDictionary/SortedDictionary `toArray()` `list<array{0: TKey, 1: TValue}>` döndürür — düz `[$key, $value]` ikilileri; `KeyValuePair` DEĞİL (kütüphane tipi `toArray` kapısından geçmez; KVP: `add()` girdisi + `toList()` çıkışı). Anahtarlar değer konumunda kayıpsız (object/float anahtar PHP array anahtarına sığmaz).
13. Doğrudan dönüş metotları kuralı: hedef tipi üretir, sorgu yapamaz.
14. asEnumerable() bir sözlükte $k => $v üretir; foreach ile KeyValuePair beklentisi arasındaki fark ve neden bu yönde karar verildiği (madde 2.8).
15. KeyValuePair bir değer tipidir; değiştirilemez. .NET'teki struct davranışını taklit eder (madde 2.6).
16. ctor sihir yapmaz: hiçbir iterable girişi içeriğe bakarak davranışını değiştirmez. Pair listesinden sözlük için toDictionary seçörleri (madde 2.7).
17. add/contains/remove yalnızca KeyValuePair kabul eder; ham [k,v] array reddedilir ve nedeninin örneği (madde 2.5).
18. SPL sinifi miras alinmaz, private storage olarak kullanilabilir (madde 1.6).
19. [GEÇERSİZ 18.12.2026 — 10.8 ile aynı; tip kaldırıldı, README'YE YAZILMAZ. Tarihsel kayıt:] ObjectStorageSet serilestirilebilir; unserialize sonrasi kume nesnelerin kopyalarini icerir, orijinal referanslarla uyelik false doner (madde 3.5).
20. SortedSet indexOf/getByIndex O(log n)'dir (sirali dizi + ikili arama); OrderedDictionary'de bu metodlarin olmamasi bilinclidir, slot motorunda O(n) olurdu (bug 15 — `ERRORS.md` BÖLÜM B; eski §6.15).
21. Tek ctor karsilastirici kurali KEY semantigi icindir; value esitligi siralama disi boyuttur, containsValue per-call EqualityComparer alabilir (madde 2.2 dipnot 2).
22. Stack ve Queue'da contains/remove O(n)'dir: "Bu tiplerde contains ve remove O(n)'dir. Sik uyelik testi veya rastgele silme ihtiyaciniz varsa ArrayList veya HashSet kullanin." (madde 1.8)
23. remove, bu tiplerde .NET karsiligi olmayan bir genislemedir; CollectionInterface sozlesmesini karsilamak icin saglanmistir. (madde 1.8)
24. remove yon kurali: koleksiyonun kendi erisim sirasi yonunde ilk esleseni cikarir, kalanlarin sirasi korunur. Stack tepeden, Queue dequeue tarafindan. (madde 1.8)
25. asEnumerable() EnumerableInterface döndürür; somut sınıf sözleşme değildir, arayüzdür. Operatörler arayüzde tanımlıdır, otomatik tamamlama arayüz üzerinden çalışır. (madde 2.9)
26. clone koleksiyonu ve iç yapısını bağımsız kopyalar; eleman nesneleri referans olarak taşınır, kopyalanmaz. Elemanların da kopyalanması kullanıcının sorumluluğundadır (map(fn($x) => clone $x)). (madde 11)
27. clone yalnızca LinkedList'te özel __clone içerir (node grafiği + list pointer invariant'ı); diğer tiplerde __clone YOKTUR ve PHP varsayılanı geçerlidir. (madde 11)
28. Özel karşılaştırıcı sınıflar serileştirilebilir olmalıdır; closure veya serileştirilemeyen kaynak içerirlerse koleksiyon serileştirilemez. (madde 3.9)
29. Karşılaştırıcı sınıflar ADLANDIRILMIŞ olmalıdır; anonim sınıflar serileştirilir ama unserialize'da geri yüklenemez (class@anonymous/... adı tanınmaz). (madde 3.9)
30. callable ile kurulan sıralama koleksiyonu serileştirilemez; gerekçesiyle birlikte (closure serileştirilemez, sürüm/satır kırılganlığı). Çözüm: adlandırılmış ComparerInterface sınıfı. (madde 2.11, 3.9)
31. Hangi tip hangi metodu sunar tablosu: tip-özel sorgulama metotları arayüzlerde olmadığından, keşfedilebilirlik README tablosuyla sağlanır. (madde 2.13)
32. Yapısal / operasyonel karşılaştırma ayrımı: ctor koleksiyonun kimliğini tanımlar, per-call parametre tek çağrının davranışını. Özel sıralama ihtiyacı state değil zincir/metot üretir. (madde 2.10)
33. Eşitlik tarafında callable kabul edilmez: eşitlik iki ayaklıdır (equals + hash), callable hash taşımaz. (madde 2.11)
34. Sıralama tarafında callable kabul edilir; ctor otomatik olarak CallableComparer'a sarar, kullanıcı çevirim yapmak zorunda değildir. (madde 2.11)
35. getComparer()/getEqualityComparer() yalnızca özel karşılaştırıcı kabul eden altı tiptedir, temel arayüzlerde yoktur; dönüş daima non-null'dur (verilmediyse default döner). (madde 2.12)
36. Stack round-trip (.NET paritesi): ctor gelen akışı enumerasyon sırasında push eder — son eleman tepeye gelir; iterator tepeden iter. new Stack($s->asEnumerable()->toArray()) sırayı tersler, iki turda eski haline döner; bu LIFO'nun doğasıdır, bug değildir. Farklı erişim sırası isteniyorsa zincirde açık reverse() kullanın. (madde 9.13 KAPANDI — 18.10.2026)
37. toArray sırası ilkesi: bir koleksiyonda toArray() ile foreach aynı sırayı üretir; çıkış kapısı sınıfın erişim sırasını izler (Queue FIFO, Stack LIFO/pop, Sorted* comparer, Ordered* ekleme). jsonSerialize de aynı sırayı izler. Sözlüklerde ŞEKİL farklıdır (KVP listesi vs $k=>$v) ama SIRA aynıdır. (madde 4.2 — uygulandı, 18.10.2026)
38. <=> fallback sözleşmesi: `Comparer::compare()` son çare olarak PHP'nin `<=>` operatörünü kullanır ve bu PHP'nin doğal davranışıdır — değiştirilmez. Farklı sınıflı iki nesnede `<=>` → `1` döner (PHP `ZEND_UNCOMPARABLE`); bu durumda sıralama kararsızdır. `ComparableInterface` uygulayan tipler bu tuzağa düşmez (comparer `instanceof` ile önce onları yakalar). (madde 2.14)
39. Stringable ve sort/usort motor farkı: `__toString`, nesne-vs-scalar karşılaştırmada otomatik çağrılır, nesne-vs-nesne'de çağrılmaz (property kullanılır). `sort()` ile `usort()` FARKLI motorlardır: `sort()` yerleşik `zend_compare`'i kullanır (numeric string'i sayısal anlar, enum'ları pointer ile gruplar), `usort()` senin callback'ini kullanır. `rsort()` = `sort`'un ters işaretlisi. (madde 2.14)
40. [YENİDEN YAZILDI 20.10.2026 — madde 2.16] Koleksiyonlar Equatable DEĞİLDİR; iki koleksiyonu içerikçe karşılaştırmak için `EqualityComparer::value()->equalsObjects($a, $b)` kullanın. Varsayılan eşitlik (`==`/`===` ve reference comparer) referans eşitliğidir. EquatableInterface eşitliği her zaman ezer (her iki yönde); equals() yalnız getHashCode() ile tutarlı nesneler için true dönmelidir — tutarsızlık kullanıcı hatasıdır (.NET Equals/GetHashCode sözleşmesi). (eski 2.15 metni İPTAL)
41. spl_object_id yeniden kullanılır: GC sonrası nesne kimlik numarası döngüye girer; "farklı hash → farklı nesne" varsayımı yapılamaz. Çakışma zincirde === ile çözülür. (madde 2.16)
42. Closure ve resource daima identity (===) ile karşılaştırılır; yapısal eşitlikleri tanımsızdır, serialize denemesi yapılmaz. (madde 2.16)
43. Iteration snapshot semantiği: bir koleksiyon üzerinde foreach başlattığınızda, iterasyon başladığı andaki görüntüyü gezer; iterasyon sırasında koleksiyonu değiştirmek iterasyona etki ETMEZ (PHP native array'in by-value davranışı). .NET'in "Collection was modified" exception'ı bilinçli olarak TAŞINMADI: versiyon sayacı `==` eşitliğini bozuyordu (madde 4.10). (madde 4.10)

---

## 11. Clone stratejisi — KARAR (18.10.2026)

Kural: DERİN KOPYALAMA YOK. clone koleksiyonu ve iç yapısını bağımsızlaştırır, eleman nesneleri referans olarak taşınır.

Uygulama:
- LinkedList: __clone YAZILACAK. Node grafiği klonlanır, her node'un list pointer'ı klonun kendisine bağlanır (PHP referans birliği prev/next'i korur, list'i korumaz). Maliyet O(n) — dokümana yazılacak. [UYGULANDI 24.10 `1506e69` F.21-2: PHP sığ kopya BOZUKLUKTA kanıtlandı — klonun head'i orijinalle aynı düğümleri paylaşıyordu; `clone` sonrası `$clone->addLast(99)` orijinalin halkasını da bozuyordu. `__clone` değerlerden taze halka kurar (addLast deseni — link invariant tek sahibi), eleman nesneleri referans taşır. Testler: klon bağımsızlığı + halka invariant + eleman referansı + boş clone.]
- Diğer tüm tipler: __clone YOK. PHP varsayılanı doğru semantiği bedavaya verir (array property'ler kopyalanır, nesne elemanlar referans taşır).
- OrderedDictionary'deki mevcut __clone KALDIRILACAK — slot motoru array'lerden oluşur, PHP varsayılanı yeterli; mevcut __clone düşünülmemiş yarı-pişmiş kod.
- FixedArrayList: private SplFixedArray property → PHP clone onu da klonlar → bağımsız kopya. Kod gerekmez, doğru davranış.
- ObjectStorageSet: private SplObjectStorage → PHP clone onu da klonlar, eleman referansları korunur → identity semantiği klon içinde geçerli. Kod gerekmez, doğru davranış.

.NET paritesi: .NET koleksiyonlarda ICloneable'ı bilinçli olarak tasfiye etmiştir (Framework Design Guidelines: "kötü tasarım" — Clone() derin mi sığ mı söylemez). Kopyalama yolu copy constructor'dır ve BCL'de her kopya sığdır (elemanlar referans taşır); derin kopya BCL'de hiç yoktur. PHP'nin clone semantiği .NET'in tek kabul ettiği semantiğin birebir karşılığıdır.

Doctrine karşı-örneği (bilinçli ayrışma): ArrayCollection::__clone elemanları tek tek klonlar. Gerekçesi ORM-domain'e özgüdür (UnitOfWork sızıntısı), koleksiyon teorisine genellenemez. Bizim ayrışmamız dokümana yazılacak.

Not: "__clone yok" = PHP'nin built-in clone'u çalışmaya devam eder; yalnızca özel implementasyon yoktur. clone üzerindeki tek davranış değişikliği LinkedList'tedir.
