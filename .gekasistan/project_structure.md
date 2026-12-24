# MİMARİ HARİTA — GekCollections

> Güncelleme kuralı: yalnızca yapısal kod değişikliğinde (bkz. README §1.B).
> Tarih bazlı not ve test-istatistiği gündemi buraya girmez (handover'a).

## 1. Proje bağlamı

- Kütüphane: `gek/collections`, PHP ^8.5, zero composer paketi (F.8'den beri
  ext-mbstring HARD require; F.30 ile ext-intl KOŞULLU — culture-aware yüzey
  için zorunlu, ordinal/hash yüzeyi için opsiyonel; "zero-runtime-dependency"
  yalnız composer-paketi anlamında). .NET `System.Collections` + LINQ portu.
  Yayınlanmadı (F.12 + yayın sonrası) → **BC-break serbest** (1.0.0'a kadar).

- PHPStan 2.2, **level 6**, `phpVersion: 80500`, `treatPhpDocTypesAsCertain: false`,
  `reportUnmatchedIgnoredErrors: TRUE` (ölü ignore build'i kırar — iyi).
  **ignore YOK** (F.4-4 ile 7 bilinçli ignore tamamen tüketildi; ham tablo 0).
- **İki PHPStan config'i var:**
  - `phpstan.neon` → level 6, `paths: [src]`. Ana kapı, ignoreSIZ.
  - `phpstan-flow.neon` → level 8, `paths: [FlowProbes]`, `phpVersion: 80500`
    (18.12.2026'da 80200'den çekildi — hedeflenen PHP 8.5; iki config artık
    AYNI hedefi tarıyor. Eski 802 hedefi 8.3/8.4 ile gelen API'leri muhafızda
    "Function not found" yapıp ana kapıyla ayrışma üretiyordu. Geçiş öncesi
    muhafız 80500 hedefiyle denendi: 32/32, çözülen ghost yok, beklenmeyen
    hata yok.)
    **Ayrı dosya olmak
    ZORUNDA**: PHPStan 2.x neon'da `includes:` desteklemiyor ve ana config'e
    `tests` eklemek level 6'yı gürültüye boğar.
- `composer.json` scriptleri: `analyse`, `flow:check`, `check` (üçlü kapı),
  `test`, `coverage`, `benchmark`.
- Dokümantasyon: proje kökünde `REFACTOR-PLAN.md` YOK (2026-10-11'de
  `.gekasistan/` altına taşındı + git'ten silindi; giriş noktası
  `.gekasistan/session_handover.md`). `.gekasistan/` gitignore'dadır.
> Üçlü kapı TEK komut: `composer check` = analyse (level 6, src, ignoreSIZ)
> + flow:check (level 8, ghost sayisi probe'tan okunur) + phpunit. Tamamı yeşil OLMALI.
> Ghost sayısı BURAYA SABİT YAZILMAZ (README §1.B: istatistik structure'a girmez):
> tek kaynak `tests/FlowProbes/TypeFlowProbe.php` içindeki `@flow-expect` sayımı;
> flow-check çıktısı "Beklenen ghost sayisi: N" satırında zaten basıyor.
## 2. Geliştirme ortamı ve üçlü kapı

**Yeni oturumun ilk yapacağı şey:**

```powershell
cd C:\works\Projeler\GekCollections
composer check
```

- PHP: WAMP `C:\wamp64\bin\php\php8.5.11\php.exe` (PHP 8.5.11) — `php` ve
  `composer` PATH'te (tam yol gerekmez). Oturum başında ÖNCE `php -v` ile
  aktif sürümü doğrula.
- PSR-4 (`Gek\Collections\` → `src/`); yeni dosya/silme sonrası
  `composer dump-autoload` gerekmez.
- Proje **LOKAL GIT'TE** (`main`): ilk commit `2235d94` = yeşil baseline
  (F.1+F.2+F.3 + Adım E). GitHub yayını F.12 sonrasına (kullanıcı kararı).
- `LICENSE` (MIT) var (composer.json `"license": "MIT"` ile uyumlu).
- `composer` CLI PATH'te (2.9.7).
- Temizlik: `src\Typed\` dizini (içi boştu) silindi; projede Typed
  ailesinden hiçbir kalıntı yok.
- Linux doğrulama: `Dockerfile` (`php:8.5-cli` + intl/mbstring); kanal
  dersleri `DEVELOPMENT_GUIDELINES.md` hata defteri **50 — "Docker `php:8.5-cli`
  + intl" maddesi** + `archive/changelog/2026-10-10.md`. Numara değil başlıkla anılır:
  50/51/52 numaraları defterde ikişer kez kullanılmıştı (hata defteri 96).
- **F.12 motor notu (D-E):** SortedSet = sıralı native array + binary search
  (RB terk edildi; kanıt `archive/phases/F.12-ordered-sorted.md` + benchmark). Churn
  senaryosu 833 µs/op (Win) / 1374 µs/op (Linux) — göreli kaçış valfi
  (3× native churn) ALTINDA: 2.28× (Win) / 1.97× (Linux); hata defteri 34(b)
  (mutlak değerler platformlar arası karşılaştırılmaz).

## 3. Arayüz mimarisi (doğrulanmış, yeşil)

```
AsEnumerableInterface   → yalnizca asEnumerable() (saf isaret arayuzu)
EnumerableInterface     → Countable + 70+ LINQ, @template TValue.
                          Tum callable/@return generic (G2+G3c+G4+F.4-2).
                          Terminal zincir: toArray/toX/first/count/sum...
CollectionInterface     → Countable + AsEnumerableInterface
                        + count():int + clear():void
                        + add/addRange/contains/remove
                        + toArray():array        ← F.1 (evrensel cikis kapisi)
                        (containsItem F.16'da KALDIRILDI; karsilastirmali
                        sorgu: asEnumerable()->containsItem($v, $comparer))
ListInterface           → CollectionInterface + ArrayAccess
                        + indexOf/insert/insertRange + removeAt/removeRange/removeAll
DictionaryInterface     → CollectionInterface + ArrayAccess + @template TKey,TValue
                        + addKeyValue/tryAddKeyValue/containsKey/removeByKey
                        + getKeys/getValues/toList
                        (toArray listede KVP tasir — arayuzde sade array)
SetInterface            → CollectionInterface + addSet/unionWith/exceptWith/...
SortedSet (F.12)        → SetInterface + min/max/getByIndex/indexOf
                        + removeWhere/reverse/getComparer/getEqualityComparer
                        + iterator LIVE (D-D)
                        [KOD DENETIMI 18.12.2026: indexWhere/firstBy/lastBy
                        kodda YOK; eski satırda vaat ediliyorlardi (hata
                        defteri 21 ihlali). Gercek yuzey yukaridaki liste.]
                        Motor: SIRALI native array + binary search (D-E)
                        Ctor: ComparerInterface|callable (madde 2.11; callable
                        → CallableComparer; callable ile kurulan serileştirilemez)
SortedDictionary(F.12b) → DictionaryInterface + ArrayAccess + getComparer/
                        tryGetValue/removeByKeyAndOutValue/containsValue (Dictionary
                        paritesi) + getEqualityComparer (madde 2.4 ikinci
                        uygulayıcı, F.21-9a). K-6: min/max/getByIndex YOK (saf
                        .NET; SortededList ayri tip — ordinal API YOK, F.21-9
                        keşif). Motor: SortedSet ile AYNI (D-E); iki paralel
                        array (_keys sirali + _values hizali, K-1 SoA). Null
                        anahtar YASAK (K-7/D3). getKeys/getValues CACHE YOK
                        (K-5). Ctor: ComparerInterface|callable (madde 2.11;
                        callable → CallableComparer; callable ile kurulan
                        serileştirilemez). F.21-9a: serialize sözleşmesi
                        (v etiketi, sort-once kurulum — bozuk payload siralamayi
                        ONARIR, 3.8 dogrulama) + jsonSerialize (4.11 pair) +
                        2.12 null-temsil. addRange sort-once merge + atomisite
                        (F.21-9b).
QueueInterface (F.19-2) → CollectionInterface'ten TURER (DAR degil; eskiden
                         extends SplQueue LSP duvari nedeniyle dardi — hata
                         defteri 35, DECISIONS 1.6/1.8). Yuzey: add/addRange/
                         contains/remove/clear/count/toArray (Collection) +
                         enqueue/dequeue/peek + tryPeek/tryDequeue (F.21-11b
                         D4: bos kuyrukta dequeue/peek InvalidOperationException,
                         sessiz akis try* kapisinda — hata defteri 38 REVIZYONU)
PriorityQueueInterface (F.28) → Countable + AsEnumerableInterface + enqueue/
                        dequeue/peek/tryDequeue/tryPeek/dequeueEnqueue/
                        enqueueDequeue/enqueueRange/getComparer. CollectionInterface
                        UYGULAMAZ (PQ-K2 — .NET paritesi: orada da ICollection/
                        IEnumerable degil; add(mixed) oncelik kuyrugunda tanimsiz).
                        Motor: dizi-tabanli QUATERNARY (Arity=4) min-heap, iki
                        paralel dizi (SoA, PQ-K1); MoveUp/MoveDown insertion-sort
                        optimizasyonu (takas yok, kaydirma var); Heapify O(n).
                        SPL miras YOK (madde 1.6 temiz — .NET de SplHeap kullanmiyor).
                        Ctor: ComparerInterface|callable (madde 2.11; callable →
                        CallableComparer; callable ile kurulan serilestirilemez).
                        2.12 null-temsil PAYLOAD duzeyinde: property daima dolu
                        (hot yolda `??` dalmamasi), `c` dali yalniz ozel comparerda.
                        ERISIM SIRASI = dequeue sirasi (priority ascending, PQ-K3);
                        .NET UnorderedItems BILINCLI alinmadi. Esit oncelikler arasi
                        sıra TANIMLI DEGIL. Bos kuyruk: dequeue/peek throw, try* false
                        (PQ-K6, F.21-11b D4 kalibi). enqueueDequeue bos'ta ATMAZ
                        (.NET paritesi — bilincli asimetri). toArray O(n log n)
                        (bir kerelik kapi; sicak yol O(log n)).
OrderedSet (F.13)       → SetInterface (TAM) + getComparer/removeWhere.
                         .NET karsiligi YOK (Java LinkedHashSet); EK METOT
                         YOK (K-7: getByIndex/indexOf/getKeys reddedildi).
                         Motor: hash index + SLOT native array (K-1 Aday B);
                         _slots = sira kaynagi (PHP array insertion order),
                         _index = hash->slotKey, _chains = collision.
                         Compaction YOK (K-1 kanit: sparse ceza ~%17'de sabit).
                         Esitlik: EqualityComparerInterface (K-2, hash ailesi);
                         ctor callable YASAK (madde 2.11: esitlik iki ayaktir,
                         callable hash tasimaz). Null uye iZINLI (K-5/D-B).
                         Set operasyonlari sirasi = ilk-gorulme (K-6 sec.A).
                         F.21-6: serialize sozlesmesi (v etiketi, hash
                         haritasi payload'a girmez, 3.8 dogrulama) +
                         jsonSerialize (liste semasi) + 2.12 null-temsil
                         (_comparer protected, null = default).
OrderedSetIterator    → KALKTI (F.21-6b, madde 4.12 Faz C): getIterator()
(F.13→F.21-6b)          generator govde (uretici govde koleksiyonda); her
                         tuketim taze generator; 4.10 snapshot = govde-ici
                         foreach COW; key() = 0,1,2,... (K-4 — generator
                         sayaci, seyreklestirilmis slotKey SIZMAZ).
                         asEnumerable() = new Enumerable($this) (M6 fabrika
                         koleksiyonu sarar; sayim O(1) Countable kapisi).
OrderedDictionary    → DictionaryInterface (TAM) + ArrayAccess + Dictionary
(F.14)                 paritesi (getComparer/tryGetValue/removeByKeyAndOutValue/
                         containsValue) + removeWhere(callable(TKey,TValue)).
                         .NET: Specialized.OrderedDictionary — ORDINAL API
                         port EDILMEDI (K-8: Insert/RemoveAt/indexer; slot
                         motorunda O(n)). EK METOT YOK (F.13 K-7 emsali).
                         Motor: hash index + SLOT SoA (K-1 Aday A — olcumle:
                         Aday B pair 2,4x bellek + iteration 1,8x yavas);
                         _slotKeys = sira kaynagi, _slotValues = hizali,
                         _index = hash->slotKey, _chains = collision.
                         Compaction YOK (F.13 K-1 mirasi). Esitlik:
                         EqualityComparerInterface (K-2, === → 1/1.0/'1'/true
                         AYRI anahtar; SortedDictionary'den fark). Null
                         anahtar YASAK (K-3/D3; deger null olabilir).
                         Overwrite: konum KORUNUR (K-4; _version 4.10 ile
                         kalkti). F.21-7a: serialize sozlesmesi (3.2/3.4/
                         3.6/3.8/3.9) + jsonSerialize (4.11 pair) + 2.12
                         null-temsil + sentinel instanceof.
OrderedDictionary  → KALDIRILDI (F.21-7b, madde 4.12 Faz C): getIterator()
Iterator (F.14→F.21)   generator govde koleksiyonda; her tuketim taze
                       generator. Snapshot = govde-ici foreach COW (elle
                       array_keys snapshot KALKTI); deger tablosu COW takma
                       adi uretim aninda alinir (IKI-TABLO TUZAGI: tur ici
                       remove/clear eski goruntude devam). key() = GERCEK
                       anahtar (Dictionary paritesi). getKeys/getValues =
                       koleksiyon govdeli closure + countFn (sayim O(1));
                       asEnumerable() = new Enumerable($this).
OrderedEnumerableInterface→ @template TValue; thenBy/thenByDescending
SortedSetIterator     → KALKTI (F.21-8b, madde 4.12 Faz C): getIterator()
(F.12→F.21-8b)          generator govde koleksiyonda; her tuketim taze
                        generator; snapshot = govde-ici foreach COW;
                        asEnumerable() = new Enumerable($this); reverse()
                        closure uretici + countFn.
SortedDictionaryIter  → KALKTI (F.21-9b, madde 4.12 Faz C): getIterator()
(F.12b→F.21-9b)         generator govde koleksiyonda; her tuketim taze
                        generator. Snapshot = govde-ici foreach COW + deger
                        tablosu takma adi uretim aninda (IKI-TABLO TUZAGI:
                        tur ici remove/clear eski goruntude devam). Uretilen
                        anahtar = GERCEK anahtar (Dictionary paritesi).
                        getKeys/getValues = koleksiyon govdeli closure +
                        countFn (sayim O(1)); asEnumerable() = new
                        Enumerable($this).
DictionaryIterator    → KALKTI (F.22 E-1, madde 4.12 Faz C): getIterator()
(F.11→F.22 E-1)         generator govde koleksiyonda; iki-tablo COW takma
                        adlari govde basinda (eski sinif CANLI okuma
                        tuzağı tasirdi — 4.10 ihlali, kesif P2). OnlyKeys/
                        OnlyValues modlari getKeys/getValues closure
                        ureticilerine tasindi (+countFn); _keys/_values
                        cache + __clone KALKTI (madde 11); toArray/toList
                        tek ic ice gecis (karisik yerlesim paritesi —
                        madde 4.2, kesif P2c); asEnumerable() = new
                        Enumerable($this).
HashSetIterator       → KALKTI (F.22 E-1, madde 4.12 Faz C): getIterator()
(F.11→F.22 E-1)         generator govde koleksiyonda; public
                        createIterator() de KALKTI (govde getIterator'a
                        tasindi; sarmalayici katman eleman basi dispatch
                        ekliyordu — 2,7x). Iki-tablo COW; null uye en basta
                        (anahtar 0), hash-anahtar semantigi korundu
                        (contract degil); asEnumerable() = new
                        Enumerable($this).
```



## 3b. Motor, kapi ve yardimci katman (kod denetimi 18.12.2026)

> Bu alt bolum F.25 + F.27 + F.29 + F.30'un arayuz haritasini tasir; bolum 3
> bunlari hic anlatmiyordu (yapi haritasi 27.10'da donmustu).

```
Enumerable motori (F.27 G0..G6, madde 2.28/2.29):
  EnumerableInterface   → Countable + LINQ yuzeyi; @template TValue.
        src/Enumerables/Contracts/. Trait'lerle bolunmus yuzey:
        EnumerableTraits/ Aggregation, Composition, Conversion, Element,
        Filtering, Generation, Grouping, Joining, Keying, Ordering,
        Projection, Quantifier, Set, SideEffect, Slicing (15 trait).
  Enumerable            → somut motor; src/Enumerables/Enumerable.php.
        F.27'de parent sinif KALKTI; kopru yontemi (Strangler) G6'da yikildi
        → src/'de derive(/factoryOf(/iteratorize(/countFactoryOf( = 0.
  OrderedEnumerable     → OrderedEnumerableInterface (thenBy/thenByDescending).
  EnumerableChainInterface + Iterators/EnumerableChainTrait → zincir sozlesmesi.
  KeyConflict           → backed enum; toDictionary/toLookup cakisma politikasi
                          (madde 2.28 m3: politikalar anahtar tipli).
  TypeExpressionParser  → tip-filtreli `newTypedEnumerable`/`ofType` ifadesi.
  Iterators/            → 56 kucuk üretici sinifi (Where/Select/Join/Group/
                          Partition/Range/Repeat...). Ortak kalip: generator
                          govde + countFn (madde 4.12 Faz C).
                          RangeIterator ve Grouping AsEnumerableInterface
                          uygular (13 uygulayici sayimina dahiller).

Terminal donus yuzeyi (F.25, madde 2.17/2.26):
  CollectionType        → backed enum; 10 case: ArrayList, LinkedList, Stack,
                          Queue, HashSet, OrderedSet, SortedSet, Dictionary,
                          OrderedDictionary, SortedDictionary.
                          [ACIK SORU 18.12.2026: PriorityQueue case DEGIL —
                          toCollection(CollectionType) PQ uretemiyor. F.28
                          kapanisinda guncellenmedi.]
  toCollection()/toList()/toDictionary() → EnumerableInterface uzerinde;
                          conditional @return ile statik somut tip.

Esitlik/hashing kapisi (F.29, madde 2.16 REVIZYONU):
  ValueEqualityComparer::eq / HashEngine koleksiyon dali →
        kosul `AsEnumerableInterface && \Traversable`; imza `\Traversable`.
        count() yalniz `instanceof Countable` O(1) kisayol.
        ILKE: esitlik tipin DISA-VERDIGI sozlesmeyi gorur.
  Kilit: ASENUMERABLE ENVANTERI 13 somut uygulayici (reflection ile
        dogrulandi 18.12.2026) — ReconsumeContractTest 13 kilitli.

Kosullu yetenek kapisi (F.30):
  Utils\IntlSupport     → available() = extension_loaded('intl') +
                          class_exists(Collator). Intl'siz ortamda
                          Comparer::culture()/invariant()/Default(),
                          cultureAware(), Sorted*/PriorityQueue varsayilani
                          ve Str Transliterator yolu NotSupportedException.
  Comparer              → Collator LAZY (`collator()` tek nokta).
  composer.json         → ext-intl `suggest`'te (require DEGIL).
```

**Diger src yardimcilari (haritada adi gecmeyenler):**
`ComparisonEqualityComparer`, `StringEqualityComparer` (comparer ailesi),
`Utils\HashEngine` + `Utils\SequenceHelper` (@internal, bolum 3 EC ailesinde),
`Utils\Str` (i18n), `Utils\KeyValuePair` (immutable, madde 2.6),
`Utils\LinkedListNode`, `Utils\ChainSentinel` (hash zinciri),
`Utils\BitHelper`, `Utils\CollectionHelper`,
`Iterators\StreamIterator`, `Iterators\StringIterator`,
`Iterators\ReversedCopyInterface` (uretecilerin ters-kopya sozlesmesi).

**Generic beyanı OLMAYAN:** `Comparer`/`EqualityComparer` ailesi.
(Iterator motorları F.3'te genericleştirildi.)

**EC ailesi (F.20d-1/2b, madde 2.16):** `EqualityComparer::reference()` /
`::value()` iki hazır singleton; `Default()` → `reference()` alias.
`ReferenceEqualityComparer` (kimlik + B2 simetrik Equatable devri) ve
`ValueEqualityComparer` (özyinelemeli içerik; closure/resource daima
identity; döngüde identity; 2d-2b: koleksiyon dalı — "Value gözünde
koleksiyon = kendi foreach sırasıyla dizi"; sınıf + yapısal comparer
eşitliği + sayı + pozisyon bazlı özyineleme, sözlükte (k,v) iki ayaklı;
kategori eşitliği YOK — S1/S2/S4 iptal) — ikisi de final, base
`EqualityComparer` türevi. Ortak hash motoru: `Utils\HashEngine`
(@internal; tam aralık int hash, eşikli hibrit string hash, O(1)
Reference bütçesi, Value TAM XOR, koleksiyon dalı: sınıf + comparer
etiketi + count + rolling, `structuralComparerOf` = 2.2 dağılımının tek
okuyucusu, derinlik tavanı 3, seen-set YOK). `Utils\SequenceHelper`
(@internal, 2d-2b): iki iterable'ı erişim sırasıyla tek geçiş yürütür;
Value koleksiyon dalı + gelecekte sequenceEqual çekirdeği; public yüzey
kararı sekans-eşitliği tartışmasından sonra. `DefaultEqualityComparer`
SİLİNDİ. `HashCodeHelper` artık src'de kullanılmıyor (karar 2d-3).
Koleksiyon `hashKey()` 63-bit maskeleri KALKTI (2d-1b, `2d7ccb4`).
`Comparer::invariant()` SINGLETON (2d-2b — Sorted* varsayılanı; kimlik
kilidi: set-op hızlı yolu + Value madde 2 + hash cmp etiketi).
Sözleşme testleri: `tests/Collections/EqualityComparerContractTest.php`
+ `tests/Regression/ValueCollectionRegressionTest.php` +
`tests/Utils/SequenceHelperTest.php`.
> **F.15 silinenler (2026-10-13, `archive/phases/F.15-inventory.md`):** `BoolArray`
> (yarım iş, 0 metot — bit-tabanlı koleksiyon olarak ileride yeniden
> ele alınacak), `Iterators/ArrayListIterator` (`ArrayList` zaten
> `ListIterator` kullanıyor), `Spl/Heap` (`MaxHeap`/`MinHeap` bunu
> TÜRETMİYORDU, hiç kullanılmıyordu), `Utils/HashHelpers` (F.11'de silinen
> `HashTable`'ın prime-kova artığı; `ext-gmp` bağımlılığı da taşıyordu),
> `Utils/Flag` (`.NET [Flags]` simülasyonu — pratik bulunmadı;
> `EnumHelper::getFlag`/`getFlagCases` de kalktı).
> **F.28 eklenenler (2026-12-11, `archive/phases/F.28-priorityqueue.md`):** `PriorityQueue`
> + `Contracts/PriorityQueueInterface` — yukaridaki `Spl/Heap` silinisiyle olusan
> yetenek boslugu kapandi (DECISIONS madde 1.9 KAPANIŞ NOTU). Motor .NET
> `PriorityQueue.cs` portu; **Spl/Heap'in geri gelmesi degil** — .NET de SplHeap
> kullanmiyor, kendi heap'ini yaziyor (madde 1.6 istisnasiz korundu).
> **Korunanlar:** `Contracts/Floatable` + `Contracts/Integerable`
> (`Stringable` benzeri; F.17 Enumerable tartışmasında kararlaştırılacak),
> `Utils/Str` (i18n = kütüphanenin farklılaşan yönü; kullanıcı kararı).
> **F.26-F2 silinenler (2026-11-11, madde 2.27):** `Utils/EnumHelper`
> (sıfır tüketici; sınıf-constant-enum döneminden kalma; LINQ kapısı
> zaten `Enumerable::wrap(MyEnum::cases())` — EnumTrait planı RED).

> **F.16 silinenler (2026-10-13, `archive/phases/F.16-contains-item-removal.md`):**
> `Utils/CollectionTrait` — tek metodu `containsItem` idi; o metot
> `CollectionInterface`den kalkınca trait de öldü (10 koleksiyondan `use`).
> `ArrayList::containsItem` kendi implementasyonu da silindi.
> **Korunan:** `EnumerableInterface::containsItem` (K-1 c seçeneği —
> "Enumerable ve Collection farklı sözleşmelerdir"),
> `RangeIterator::containsItem` (O(1) aralık optimizasyonu),
> `Dictionary::containsValue`.

> `HashTable` SİLİNDİ (F.11-pre, `archive/phases/F.11-dictionary-hashset.md`):
> non-generic sadakat (F.5b) sonrası tombstone-OOM bug'ı + 3× yavaşlık
> nedeniyle tamamen kaldırıldı (class_alias bile yok).

**Typed ailesi YOK** (F.2). Kullanıcı-taraflı tip koruması: kompozisyon +
runtime guard (README'de örnek; detay `archive/phases/F.1-4-foundations.md`).
