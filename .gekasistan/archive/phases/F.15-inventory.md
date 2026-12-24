# F.15 — Envanter + silme kararı (API Freeze Listesi)

**Durum: KAPALI (2026-10-13, commit `266bce7`).** Yayın öncesi programın İLK fazı
(kullanıcı onayı 2026-10-13; program: F.15 → F.16 containsItem → F.17
Comparer→Enumerable → F.18 Serialization → F.19 JSON → F.20 Iterator →
F.21a Level keşfi → F.22 Docblock → F.23 Dokümantasyon+Samples → YAYIN).

**Tema:** Kod yazmadan ÖNCE "neye iş yapmayacağımızı" belirlemek. Silinecek
bir şeye serialization/JSON/docblock/sample yazmak = çöpe giden iş. Çıktı:
**API Freeze Listesi** — F.16'dan itibaren tüm fazlar bu listeye yazar.

**Yöntem:** Salt-okur statik tarama (workspace geçici script'leri; proje
dizinine script bırakılmadı) + runtime probe. İki turlandı: ilk tarama
yanlış negatif üretti (aşağıdaki "Tarama dersi"), ikinci tur self-test ile
doğrulandı.

---

## Tarama dersi (hata defterine aday)

İlk script'te `substr($cand, (int) strrpos($cand, '\\') + 1)` kalıbı,
`strrpos` `false` döndürdüğünde `(int) false = 0` → `substr(..., 1)` → her
adayın **ilk harfi düştü** (`BoolArray` → `oolArray`). Tüm kalıplar 0
eşleşme verdi; "her şey ölü" gibi SAHTE bir tablo çıktı. İkinci script'in
başına SELF-TEST kondu ("`Str` bulunmalı") ve kalıbın gerçekten çalıştığı
doğrulandı. **Kural: referans-araması üreten script, bilinen-pozitif bir
self-test içermeden güvenilir sayılmaz.** (Hata defteri 52'nin kardeşi:
ölü kod teşhisi de iki kez doğrulanır.)

---

## Ölçülen tablo (2026-10-13, PHP 8.5.11)

110 src dosyası / 19 348 satır. 35 `Enumerables/Iterators` + 13 `Iterators`
= 48 iterator. 17 arayüz sözleşmesi (`Contracts` 10 + `Enumerables/Contracts`
7). 6 exception. 11 Utils. 76 dosya `#[\Override]` kullanıyor (F.9 kazanımı).

En büyük 5: `Enumerable` 1772L (77 public), `HashSet` 1038L, `OrderedSet`
928L, `SortedSet` 907L, `OrderedDictionary` 860L.

---

## A. KESİN ÖLÜ KOD — kullanıcı yok (src + tests + tools = 0)

| # | Dosya | Satır | Kanıt | Not |
|---|---|---|---|---|
| A-1 | `src/BoolArray.php` | 15 | 0/0/0 | Tek `public array $innerArray`, **sıfır metot**. Yarım kalmış iş; namespace'e `Gek\Collections\BoolArray` adıyla public API olarak sızıyor. |
| A-2 | `src/Contracts/Floatable.php` | 13 | 0/0/0 | `toFloat()`. Hiçbir sınıf implement etmiyor, hiçbir imzada geçmiyor. |
| A-3 | `src/Iterators/ArrayListIterator.php` | 86 | 0/0/0 | `ArrayList::getIterator()` **`ListIterator`** kullanıyor (satır 144). Bu sınıf hiçbir yerden `new`lenmiyor. |
| A-4 | `src/Spl/Heap.php` | 43 | 0/0/0 | `abstract class Heap extends \SplHeap`. `MaxHeap extends \SplMaxHeap`, `MinHeap extends \SplMinHeap` — **ikisi de bu sınıfı türetmiyor**. Hiç kullanılmayan abstract sınıf. |
| A-5 | `src/Utils/HashHelpers.php` | 73 | src 0 / test 1 / tool 0 | `Primes` tablosu + `GetPrime`/`ExpandPrime`/`IsPrime` = F.11'de silinen `HashTable`'ın (open addressing + prime kovalar) artığı. Tek "kullanıcısı" kendi testi (`UtilsTest`, 20 vuruş) → testi varlığını meşrulaştırıyor. |

**A-5 ek bulgu (yayın hatası):** `HashHelpers::IsPrime(int|\GMP $candidate)`
imzası `ext-gmp` tipine atıf yapıyor; `composer.json` `require`'da `ext-gmp`
**YOK**. GMP'siz bir kurulumda sınıf yüklendiğinde tip çözümlemesi
sorunlu. Sınıf silinirse sorun kendiliğinden kapanır.

## B. ŞARTLI ÖLÜ — karar senin (kapsam sorusu)

| # | Dosya | Durum | Soru |
|---|---|---|---|
| B-1 | `src/Utils/EnumHelper.php` | 211L, 9 static metot, src 0 / test 0 / tool 0 | Enum yardımcıları **koleksiyon kütüphanesinin kapsamında mı**? .NET `System.Collections`'ta enum yardımcısı yok. |
| B-2 | `src/Utils/Flag.php` | `#[Flag]` attribute; tek kullanıcısı `EnumHelper::getFlag` | B-1 silinirse bu da ölür. |
| B-3 | `src/Contracts/Integerable.php` | `toInt()`; tek kullanıcısı `EnumHelper` (`int\|Integerable` union'ı) | B-1 silinerse bu da ölür. |
| B-4 | `src/Utils/Str.php` | 781L, 18 static metot; src'de 2 kullanıcı (`OfTypeIterator`, `StringIterator`); README'de "Encoding and locale" bölümüyle **belgelenmiş public API** | Kapsam kararı: i18n/encoding katmanı `gek/collections` içinde mi kalmalı, ayrı pakete mi gitmeli? (F.8'de bilinçli olarak buraya inşa edildi — silmek değil, **taşımak** tartışılır.) |

## C. SADECE TESTLERDE OLANLAR — ölü DEĞİL, kullanıcı API'si

`Spl\DoublyLinkedList`, `Spl\FixedArray`, `Spl\MaxHeap`, `Spl\MinHeap`,
`Spl\PriorityQueue`, `Spl\ObjectStorage` → src'de 0 kullanıcı, testlerde
var. Bunlar **son kullanıcıya dönük** ince sarmalayıcılar (README: "9 SPL
types"). Ölü sayılmaz. Ama `Spl\Heap` (A-4) bu ailenin dışında: o bir
abstract sınıf ve hiç türetilmiyor.

Aynı kategori: `ObjectStorageSet` (testte 31 vuruş), `FixedArrayList`
(testte 22), `StringEqualityComparer` (testte 27), `QueueInterface`
(kendi + Queue).

## D. İÇ YAPI ARAYÜZLERİ — public ama iç (freeze listesinde "internal" işaretlenecek)

`SecondIteratorInterface` (9 iterator), `ReversedCopyInterface` (7 iterator),
`GroupingInterface` (4), `LookupInterface` (1), `OrderedEnumerableInterface`
(4), `KvpArrayIterator` (6), `Lookup` (5), `Grouping` (4), `ListIterator` (3),
`StreamIterator` (1), `StringIterator` (2). Hepsi gerçek kullanıcıya sahip →
**silme yok**; ama F.22 docblock standardında `@internal` etiketiyle
işaretlenmeleri tartışılacak (PHPStan ve dokümantasyon için).

---

## E. FAZ DIŞINDA ORTAYA ÇIKAN 3 KRİTİK BULGU

### E-1 — `Serializable` arayüzü: PHP 8.1'den beri DEPRECATED (F.18'in ilk işi)

`ArrayList`, `HashSet`, `LinkedList`, `Stack` **dört sınıf** şu anda hem
`implements Serializable` hem `__serialize`/`__unserialize` uyguluyor:

```php
class ArrayList implements ListInterface, IteratorAggregate, JsonSerializable, Serializable
// ...
public function serialize(): string   { return serialize($this->__serialize()); }
public function unserialize(string $d): void { $this->__unserialize(unserialize($d)); }
public function __serialize(): array  { ... }
```

Runtime probe kanıtı (PHP 8.5.11): `serialize(new ArrayList([1,2,3]))` →
`O:25:"Gek\Collections\ArrayList":1:{s:1:"d";a:3:{...}}` — yani **`__serialize`
çalışıyor** (PHP 8.1+ önceliği), `Serializable` + `serialize()`/`unserialize()`
ölü ağırlık. PHP 9'da arayüz kaldırılacak. **F.18'de 4 sınıftan `Serializable`
+ `serialize()` + `unserialize()` silinir; sadece magic çift kalır.** Bu bir
BC break değil (sihirli metodlar zaten öncelikliydi) → PATCH.

### E-2 — JSON motor sızıntısı (F.19'un aciliyeti)

`JsonSerializable` uygulayan 4 sınıf düzgün çıkıyor (`json_encode(new
ArrayList([1,2,3]))` → `[1,2,3]`). Uygulamayanlarda **iç motor olduğu gibi
sızıyor**:

```
json_encode($dictionary)
→ {"_data":{"7545708899558997571":["a",1],"8196252226495115257":["b",2]},
   "_chains":[],"_count":2}
```

Hash anahtarları, `_chains`, `_count` — implementasyon detayı tüketiciye
gidiyor. Kapsam: `Dictionary`, `SortedDictionary`, `OrderedDictionary`,
`HashSet`, `SortedSet`, `OrderedSet`, `ObjectStorageSet`, `FixedArrayList`,
`Queue`, `Enumerable` + 48 iterator.

### E-3 — `KeyValuePair` JSON'a çıkamıyor (E-2'nin ikinci katmanı)

```
json_encode($dictionary->toArray())   →   [{},{}]
```

`KeyValuePair` ne `JsonSerializable` uyguluyor ne public property'si var →
her KVP boş `{}`. Yani F.19'da **KVP'nin JSON seması ayrıca kararlaştırılmalı**
(`{"key":...,"value":...}` mi, yoksa dictionary bağlamında `"k": v` mi). Bu,
F.1 KVP sözleşmesinin JSON yüzünü tanımlayan ilk karar olacak.

---

## Kararlar (2026-10-13, kullanıcı onaylı)

- **K-1 A grubu:** `ArrayListIterator`, `Spl/Heap`, `HashHelpers` SİLİNDİ.
  `BoolArray` SİLİNDİ — gerekçe: yarım iş; bit-tabanlı koleksiyon olarak
  koleksiyonlar yeniden değerlendirilirken (F.20 sonrası) ele alınacak.
  `Floatable` **KORUNDU** — kullanıcı tasarımı: `sum`/`min` gibi Enumerable
  işlemlerinde nesne bunu uyguluyorsa otomatik float'a çevrilecek
  (`Stringable` benzeri). Akıbeti **F.17**'de.
- **K-2** `Flag` SİLİNDİ (+ `EnumHelper::getFlag`/`getFlagCases` + `$flags`
  cache) — `.NET [Flags]` simülasyonu dikkat ve çaba gerektiriyor, .NET
  kadar pratik değil. `EnumHelper` **KORUNDU** — plan: `EnumTrait` ile
  kullanıcının kendi enum'ları `$enum::toKeyValueArray()`,
  `$enum::asEnumerable()` (LINQ) kullanacak (ayrı faz). **Test borcu:
  EnumHelper'ın şu an 0 testi var** → EnumTrait fazında testleriyle gelir.
  `Integerable` **KORUNDU** (Floatable ile aynı mantık, F.17 kararı).
- **K-3** `Str` **KALDI** — kullanıcı: "bir koleksiyon kütüphanesinin
  kullanıcının dilinde sıralama için ek kütüphane gerektirmesi saçma ve
  hayal kırıklığı nedeni." i18n = farklılaşma noktası.
- **K-4** İç arayüzlere `@internal` → **F.22**'ye ertelendi.
- **K-5** E-1 (`Serializable` kaldırma) → **F.18** kapsamına yazıldı.
- **K-6** E-2/E-3 → **F.19** kapsamına yazıldı.

## Uygulama (commit `266bce7`)

- Silinen 5 dosya + `EnumHelper` budaması + `UtilsTest`'ten 4 HashHelpers
  testi. 7 dosya değişti, **+76 / −404 satır**.
- Üçlü kapı YEŞİL: analyse 0 + flow 22/22 + phpunit **768 test /
  150 853 assertion** (önceki 772 / 150 869; −4 HashHelpers testi).

## İş planı (durum)

1. **TAMAM** Envanter taraması (110 dosya) + çapraz doğrulama + runtime probe
2. **TAMAM** Ölü kod adayları + kritik bulgular (E-1/E-2/E-3)
3. **TAMAM** Kullanıcı kararları K-1..K-6 (2026-10-13)
4. **TAMAM** Silme uygulaması + üçlü kapı YEŞİL + commit `266bce7`
5. **TAMAM** API Freeze Listesi dondu → dosya **KAPALI**

## API Freeze Listesi (DONDU — F.16'dan itibaren buraya yazılır)

**Koleksiyonlar (12):** ArrayList, FixedArrayList, LinkedList, Stack, Queue,
Dictionary, HashSet, SortedSet, SortedDictionary, OrderedSet,
OrderedDictionary, ObjectStorageSet.
**Sorgu motoru (1):** Enumerable (+ OrderedEnumerable iç tipi).
**SPL sarmalayıcı (8):** DoublyLinkedList, FixedArray, MaxHeap, MinHeap,
ObjectStorage, PriorityQueue, Queue, Stack. (`Spl\Heap` F.15'te silindi.)
**Karşılaştırıcı (4):** Comparer, EqualityComparer, DefaultEqualityComparer,
StringEqualityComparer.
**Ek tipler:** KeyValuePair, Exceptions (6), Contracts (17 arayüz — F.16'da
`containsItem` çıkacak), Iterators (48 → 47, iç yapı), Utils (EnumHelper,
BitHelper, CollectionHelper, ChainSentinel, HashCodeHelper, LinkedListNode,
Str, CollectionTrait → F.16'da ölecek).
**Aday (dondurulmadı):** EnumTrait (EnumHelper üstüne, ayrı faz);
BoolArray (bit-tabanlı koleksiyon — koleksiyon değerlendirmesinde yeniden).
