# GekCollections — Refactoring Devam Dosyası

> Bu dosya refactor'ün kaldığı yeri ve planı taşır. **Yeni oturumda önce bu
> dosyayı oku.**
>


---

## 0. Yeni oturumun ilk yapacağı şey (tek komut bloğu)

```powershell
cd C:\works\Projeler\GekCollections
& cmd /c "php vendor\bin\phpstan.phar analyse --no-progress --error-format=raw --memory-limit=1G"

& cmd /c "php tools\flow-check.php"
#  → "[YESIL] ... 16 akis dogrulandi." OLMALI  (level 8, sadece probe)
& cmd /c "php vendor\bin\phpunit --no-coverage"
#  → 495 test / 14330 assertion  OLMALI
```

PHP: `C:\wamp64\bin\php\php8.2.4\php.exe` (PHP 8.2.4). PSR-4 (`Gek\Collections\`
→ `src/`); yeni dosya/silme sonrası `composer dump-autoload` gerekmez.
Proje **LOKAL GIT'TE** (2026 oturumu): `git init -b main`, ilk commit `2235d94`
= bu dosyanın yazıldığı yeşil checkpoint (F.1+F.2+F.3 + Adım E, level 6). Geri alma
ağı artık **git commit'leri**; bu dosya yol haritası olmaya devam eder. GitHub
yayını daha sonra — şimdilik lokal yeterli. Kurallar:
- **Yeşil checkpoint commit'lenir:** üçlü kapı (analyse + flow:check + phpunit)
  yeşil olmadan commit ATILMAZ. Faz bitince commit + bu dosyaya not.
- `LICENSE` (MIT) eklendi (composer.json `"license": "MIT"` ile uyumlu).
- `composer` CLI PATH'te VAR (2.9.7) → `composer analyse`, `composer flow:check`,
  `composer check` scriptleri doğrudan çalıştırılabilir (eski `& cmd /c "php
  vendor\bin\..."` formu artık şart değil).

> **Temizlik tamam:** `src\Typed\` dizini (içi boştu) bu oturumun sonunda
> silindi. Projede Typed ailesinden hiçbir kalıntı yok.

---

## 1. Proje bağlamı

- Kütüphane: `gek/collections`, PHP ^8.2, zero-runtime-dependency.
  .NET `System.Collections` + LINQ portu. Yayınlanmadı → **BC-break serbest**.
- Testler: 495 test, ~14.300 assertion, ~38 sn. PHPUnit 10.5.
- PHPStan 2.2, **level 6** (Adim E, F.3 sonrasinda), `treatPhpDocTypesAsCertain: false`,
  `reportUnmatchedIgnoredErrors: TRUE` (ölü ignore build'i kırar — iyi).

    ZORUNDA**: PHPStan 2.x neon'da `includes:` desteklemiyor ve ana config'e
    `tests` eklemek level 6'yı gürültüye boğar.
- `composer.json` scriptleri: `analyse`, `flow:check`, `check` (üçlü kapı),
  `test`, `coverage`.

---

## 2. Yapılan refactor'ların hikâyesi

### Faz 1: Base katmanı + EnumerableTrait temizliği (A → D) — KAPANDI

1. ✅ Bug-fix'ler + `ApiContractRegressionTest` (12 test).
2. ✅ Deprecation temizliği → 0 deprecation.
3. ✅ `phpstan.neon` delimiter düzeltmeleri + `treatPhpDocTypesAsCertain: false`.
4. ✅ `BaseComparerInterface`, `BaseEqualityComparerInterface`, `BaseSetInterface`,
   `BaseQueueInterface` silindi. `QueueInterface` →
   `AsEnumerableInterface + enqueue/dequeue/peek` (CollectionInterface DEĞİL —
   `SplDoublyLinkedList::add(int,mixed)` LSP).
5. ✅ `AsEnumerableInterface extends EnumerableInterface` bağı KESİLDİ → saf
   işaret arayüzü (`asEnumerable()`).
6. ✅ **Adım A: `EnumerableTrait` TAMAMEN SİLİNDİ** (76 metot). Yerine
   `src/Utils/CollectionTrait.php`: **tek metot** `containsItem`.
7. ✅ **count sadeleştirmesi:** 19 koleksiyonda `count(?callable $fn = null)` →
   `count(): int`. SPL-modlu iki istisna: `ObjectStorageSet::count($mode)`,
   `Spl\ObjectStorage::count(int $flags)`.
8. ✅ src içi self-call'lar `asEnumerable()` üzerinden.
9. ✅ **Adım B:** ~31 test çağrısı çevrildi.
10. ✅ **Adım C: Base arayüzleri silindi.** (`BaseCollectionInterface` →
    `CollectionInterface` vb.)
11. ✅ **Adım D: ignore temizliği.** `reportUnmatchedIgnoredErrors: true`.
    Kalan ~9 canlı ignore / 6 kategori (IntBackedEnum ×2,
    `LinkedListIterator::getInnerIterator`, `Lookup::offsetGet`,
    `HashSet::StackAllocThreshold`, `SortedSetNode` ×3, `Str` strict-comparison).

### Faz 2: Tip akışı hattı (G2 → G4) — KAPANDI

12. ✅ **G2:** `EnumerableInterface` içinde 70+ metot generic callable/@return
    imzalarına taşındı (`@template TSelected/TResult/TKey/TOf...`).
13. ✅ **G3a:** `TypedList` çocuklarına `@extends` (artık G5'te silindi).
14. ✅ **G3b:** Çekirdek koleksiyonlar `@template TValue` + `@implements`.
15. ✅ **G3c (EN KRİTİK):** Somut `Enumerable` motorunun 64 metot PHPDoc'u
    arayüzle senkron. Kök neden: somuttaki argsız PHPDoc parent generic'ini
    EZİYORDU (bkz. 5.13).
16. ✅ **G3d:** 9 Spl sarmalayıcı + `OrderedEnumerable`. Spl'de `@template`
    yalnızca adlandırma (5.12).
17. ✅ **G4:** `includeKey` bayraklı 10 metotta conditional `@return`
    `($includeKey is true ? KeyValuePair<array-key,TValue> : TValue)`.
18. ✅ **Kalıcı muhafız:** `tests/FlowProbes/TypeFlowProbe.php` +
    `tools/flow-check.php` (iki yönlü assert) + `phpstan-flow.neon`.

### Faz 3: Adım F mimari kararları (F.2 + F.1) — KAPANDI (bu son oturum)

19. ✅ **F.2 — Typed ailesi TAMAMEN KALDIRILDI.** Kullanıcı kararı; gerekçeler
    koda dayanıyordu: (a) varlık nedeni PHP'de LSP duvarına çarpıyor
    (`IntegerList::add(int)` ≠ `CollectionInterface::add(mixed)` → arayüze
    bağlanamıyordu), (b) aile içi kopukluk (iki ayrı taban: `TypedList` →
    `TypedListInterface`, `TypedCollection` → neredeyse boş), (c) yayınlanmamış
    → BC-break serbest.
    - Silinen src: `src/Typed/` (6 dosya: `TypedList`, `TypedCollection`,
      `IntegerList`, `FloatList`, `NumberList`, `StringList`) +
      `src/Contracts/TypedListInterface.php`.
    - Silinen test: `tests/Typed/TypedListDeepTest.php` +
      `tests/Regression/TypedListSignatureTest.php` (dataProvider'larla birlikte
      70 çalıştırma) + `IntegrationTest` Senaryo 9 (1 çalıştırma).
    - `EnumerableInterface::toTypedList()` + `Enumerable::toTypedList()`
      (reflection tabanlı) silindi; `Typed\TypedList` import'ları temizlendi.
    - `IntegrationTest` Senaryo 9 silindi; probe'dan `ghostTyped` ve
      `ghostExtPoint` çıktı.
    - **Test sayısı 551 → 480** (silinenlerle; F.1'deki 15 yeni testle 495).
    - **YERİNE BİR ŞEY KOYMA KARARI.** Ne arayüz ne abstract decorator:
      sıfır kullanıcılı abstract taban Speculative Generics çukuruna döner
      (TypedCollection'ın düştüğü çukur). Tip korumalı koleksiyon isteyen
      kullanıcı **kompozisyon + runtime guard** yazar; arayüzü
      `add(mixed $item): void` imzasıyla **olduğu gibi** uygular (LSP'ye
      uygun — sorun sarmalamada değil, imzayı daraltmaktaydı). Örnek README
      görevine (F.5) yazılacak:
      ```php
      final class UserIdList implements CollectionInterface
      {
          /** @param ArrayList<int> $inner */
          public function __construct(private ArrayList $inner = new ArrayList()) {}
          public function add(mixed $item): void {
              if (!is_int($item)) { throw new InvalidArgumentException(); }
              $this->inner->add($item);
          }
          // ... delegasyon; arayüz imzası add(mixed) KALIR, içte guard.
      }
      ```
    - **Korunanlar:** `Contracts\Integerable` ve `Contracts\Floatable`
      Typed'ın değil `EnumHelper::getFlagCases(int|Integerable, ...)` ve
      `EnumTrait::toInt()` parçası — taramayla doğrulandı, silinmedi.
    - Boş `src\Typed\` dizini de oturum sonunda silindi (kilit serbest bıraktı).

20. ✅ **F.1 — Terminal/convert sözleşmesi.** Karar: **array tek evrensel
    çıkış kapısı.** `CollectionInterface`'e `toArray(): array` eklendi; diğer
    tüm dönüşümler `asEnumerable()->toX()` olarak kalıyor (bir koleksiyon başka
    her koleksiyona dönüşemez; sürtünme bilinçli).
    - **Anahtar semantiği kuralı (yazılı, arayüz PHPDoc'unda):**
      - Liste/kume/yigin (`ArrayList`, `FixedArrayList`, `LinkedList`,
        `Stack`, `HashSet`, `ObjectStorageSet`): `TValue` değerlerinden liste;
        kumelerde hash/SPL anahtarları Daima düşürülür.
      - Sozluk (`Dictionary`, `HashTable`): PHP array anahtarı yalnızca
        `int|string` taşır; sozluk object/float/resource anahtar da
        tutabildiği için anahtarlar KORUNAMAZ → her girdi
        `KeyValuePair<TKey, TValue>`, sıralı `int` anahtarlı dizi
        (.NET `KeyValuePair<K,V>[]` seması). Anahtara `getKey()` ile erişilir.
    - **Arayüz dönüş tipi sade `array`** (generic daraltma somut sınıflarda):
        arayüzde `array<array-key,TValue>` denendi → `Dictionary`'nin
        `KeyValuePair` dönüşü covariance ihlaline düşüyor. Somut `@return
        list<TValue>` / `list<KeyValuePair<TKey,TValue>>` doğru çalışıyor
        (probe ile doğrulandı).
    - **İmza çakışması yok:** `ArrayList/Stack/LinkedList` zaten
      `toArray(bool $preserveKeys = false)` taşıyordu — arayüz `toArray():
      array` ile **LSP-uyumlu** (implement eden opsiyonel parametre ekleyebilir).
    - **`FixedArrayList` tuzağı:** `splFixedArray->toArray()` kapasite kadar
      `null` slot döndürürdü → implementasyon `iterator_to_array(
      $this->getIterator(), false)` (yalnızca `listCount`).
    - **Queue/QueueSpl:** `QueueInterface` bilinçli dar (`CollectionInterface`
      değil), dolayısıyla `toArray` sözleşme gereği DEĞİL. Pratik konfor olarak
      eklendi; `QueueSpl`'de `iterator_to_array($this, false)` SplQueue'ı
      tüketmeden FIFO sıra verir (test edildi). `Spl\*` sarmalayıcılarına
      dokunulmadı.
    - **Sözleşme testi:** `tests/Collections/ToArrayContractTest.php`
      (15 test / 36 assertion) — liste/kume seması, `FixedArrayList` boş
      slotlarının düşmesi, `Dictionary` + object anahtar testi, `HashTable`,
      FIFO Queue sırası, arayüzün reflection kontrolü. **495 test.**
    - **Probe genişledi:** `collectionToArrayFlow` (`ghostCollToArray`,
      `ghostCollSetToArray`), `dictionaryToArrayFlow` (`ghostDictToArray`) +
      negatif `cleanDictionaryToArray`, `cleanCollectionToArray`. Muhaftız
      ghost sayısı 13 → **16**.

---

## 3. Şu anki mimari (doğrulanmış, yeşil)

```
AsEnumerableInterface   → yalnizca asEnumerable() (saf isaret arayuzu)
EnumerableInterface     → Countable + 70+ LINQ, @template TValue.
                          Tum callable/@return generic (G2+G3c).
                          Terminal zincir: toArray/toX/first/count/sum...
CollectionInterface     → Countable + AsEnumerableInterface
                        + count():int + clear():void + containsItem(mixed,?comparer)
                        + add/addRange/contains/remove
                        + toArray():array        ← F.1 (evrensel cikis kapisi)
ListInterface           → CollectionInterface + ArrayAccess
                        + indexOf/insert/insertRange + removeAt/removeRange/removeAll
DictionaryInterface     → CollectionInterface + ArrayAccess + @template TKey,TValue
                        + addKeyValue/tryAddKeyValue/containsKey/removeByKey
                        + getKeys/getValues/toList
                        (toArray listede KVP tasir — arayuzde sade array)
SetInterface            → CollectionInterface + addSet/unionWith/exceptWith/...
QueueInterface          → AsEnumerableInterface + enqueue/dequeue/peek (DAR)
OrderedEnumerableInterface→ @template TValue; thenBy/thenByDescending
CollectionTrait(Utils)  → TEK metot: containsItem (arayuz dolgu)
```

**`toArray` sahibi sınıflar:** `ArrayList` (+preserveKeys), `FixedArrayList`,
`LinkedList` (+useKeys), `Stack` (+preserveKeys), `HashSet`, `ObjectStorageSet`,
`Dictionary`, `HashTable` (KVP seması); sözleşme-dışı: `Queue`, `QueueSpl`.

**Generic beyanı olan somut sınıflar:** `Enumerable<TValue>`,
`OrderedEnumerable<TValue>`, `ArrayList`, `LinkedList`, `FixedArrayList`,
`Stack`, `Queue`, `HashSet` (+ `IteratorAggregate<int,TValue>`),
`Dictionary<TKey,TValue>`, 9 Spl sarmalayıcı (`<TValue = mixed>` — yalnızca
adlandırma, 5.12).

**Generic beyanı OLMAYAN:** `HashTable` (argsız `DictionaryInterface` +
argsız `IteratorAggregate`; F.3 kapsamında), `BoolArray`,
`Comparer`/`EqualityComparer` ailesi, `Iterators\*` +
`Enumerables\Iterators\*` (iç iterator motorları — F.3'ün kendisi).

**Typed ailesi YOK** (F.2). Kullanıcı-taraflı tip koruması: kompozisyon +
runtime guard (F.5'te README'ye örnek).

---

## 4. KALAN PLAN

### F.3 — iç iterator sınıflarının genericleştirilmesi — **KAPANDI (bu oturum)**
- `src/Iterators/` (9): StringIterator, StreamIterator, ArrayListIterator,
  HashSetIterator, StackIterator, LinkedListIterator, ListIterator,
  DictionaryIterator (`Iterator<array-key, mixed>` — 3 modlu),
  HashTableIterator (`Iterator<TKey|TValue, TKey|TValue>`).
- `src/Enumerables/Iterators/` (24): hepsi `@template TKey, TValue` +
  `@implements OuterIterator<TKey, TValue>` (değer tipi runtime
  selector/bayrağa bağlı olanlarda `mixed`: Chunk/Grouped/OfType/
  NormalizeKeys/KvpArray vb.). `Lookup<TKey,TValue>` + `Grouping<TKey,TValue>`
  + `IterableSorter` + `SortIterator` + `RangeIterator<int,int>` +
  `RepeatIterator<TValue>` + `KvpArrayIterator<TKey,TValue>`.
- `HashTable` `@template TKey,TValue` + `@implements` (tutarlılık).
- Yan dalga: `HashSet` (`$_entries` shape `{h,n,v:TValue|null}`, `iterable<TValue>`
  ×13), `Dictionary` (`$_entries` shape `{h,n,k: TKey|null, v: TValue|null}`),
  `ObjectStorageSet` (`@extends SplObjectStorage<TValue,mixed>`), `LinkedList`
  + `LinkedListNode<TValue>` (14 metot), `Stack`/`Queue`/`FixedArrayList`
  (list<TValue>), 9 Spl sarmalayıcıya `@extends`, `EnumHelper`/`EnumTrait`/
  `CollectionHelper`/`Str`/`BitHelper`/`HashCodeHelper`/`BoolArray`.
- **Sonuç: level 6 (ignore'lı) = 0 hata** → geçici ignore'sız ham
  config ile doğrulandı (geçici dosya sonraki oturumlarda kaldırıldı),
  ardından ignore'lar ana `phpstan.neon`'a taşınarak
  **Adım E uygulandı** (level 6 ana kapı).
  Ignore'lar (7): IntBackedEnum ×2, HashSet::StackAllocThreshold,
  SortedSetNode ×3, Str strict-comparison. (`LinkedListIterator::getInnerIterator`
  ve `Lookup::offsetGet` ignore'ları bu oturumda TÜKETİLDİ, kaldırıldı.)


   override'ları~~ **KAPANDI — gereksiz DEĞİL, hepsi KALDIRILAMAZ
   (2026-06-15 tarama, kanıtlı).** İki ayrı inceleme:
   a) **`asEnumerable()`:** `AsEnumerableInterface::asEnumerable()` SOYUT
   metottur (default implementasyon yok; arayüz dosyası okundu). Somut
   sınıftan (Grouping, RangeIterator, LinkedList, ObjectStorageSet, QueueSpl,
   Spl\{Stack,Queue,DoublyLinkedList,Heap,MaxHeap,MinHeap,PriorityQueue})
   kaldırılırsa sınıf arayüzü implement etmemiş sayılır → **fatal error**.
   Body'nin `new Enumerable($this)` olması "parent zaten yapar" ANLAMINA
   GELMEZ; burada parent SPL'dir ve `asEnumerable` metodu YOKTUR.
   `Spl\FixedArray`/`Spl\ObjectStorage` zaten @var bridge içeriyordu (5.27).
   **Plan ifadesi "gereksiz"di; gerçek: gereklidir.**
   b) **Yan bulgu — 7 `Spl\*`'de tıpatıp `count() { return parent::count(); }`
   override'ı:** ilk bakışta gereksiz göründü; silme denemesi
   `SplWrapperRegressionTest::testAllSplWrappersOverrideCount`'u KIRDI.
   Bu override'lar ESKI EnumerableTrait mimarisindeki sonsuz-özyineleme
   döngüsüne (count → asEnumerable → Countable fast-path → count) karşı
   konan **bilinçli sigaralardır** ve regression test tarafından sözleşme
   olarak ZORUNLU tutuluyor. **KALDIRILDI-GERİ ALINDI (git checkout);**
   dokunulmaz. Ders: SPL wrapper'da parent ile birebir aynı gövdeli
   override, gereksiz değil — kaybolma kontratı olabilir (test dokümanı).
2. `OrDefault` ailesi (`elementAt/first/last/singleOrDefault`) conditional'a
   taşınmadı: dönüşe `$defaultValue` karışıyor → `TValue|TDefault` union'lu
   conditional gerekir, ayrı faz.
   **ÇALIŞIYOR (bu oturum) — önceki durum:** 4 metot (elementAtOrDefault,
   firstOrDefault, lastOrDefault, singleOrDefault) arayüzde VE somutta
   `@return mixed|KeyValuePair` (sade union) taşıyordu; Grouping'in kendi
   firstOrDefault/lastOrDefault'i de aynı union'da. `firstOrDefault`'nin
   native imzası arayüz+somut+Grouping üçünde de `bool $includeKey = null`
   (8.4'te deprecation; null zaten kabul ediliyordu). Geri alma: commit
   `80240e5` (F.4-4 son hali) üzerinden `git checkout`.


### F.5 — README + yayın
1. README yok. İçerik: kurulum, `asEnumerable()` felsefesi, LINQ tablosu,
   **terminal/convert sözleşmesi** (F.1: `toArray` tek evrensel kapı, diğerleri
   zincirde), **kendi tip korumalı koleksiyonunu yazmak** (F.2 sonrası:
   kompozisyon + guard örneği, §2.19'daki kod parçası), Spl sınırlaması
   dürüst uyarısı (5.12).
2. `composer.json` yayın alanları, LICENSE.



---

## 5. Kritik teknik notlar (hata defteri — aynı taşlara çarpma)

1. **SPL Iterator tuzağı:** `SplQueue/SplStack/SplObjectStorage/SplHeap` =
   `Iterator` (IteratorAggregate DEĞİL). `SplDoublyLinkedList::add(int,mixed)`
   → koleksiyon `add(mixed)` LSP uyumsuz. Queue arayüzü bilinçli DAR.
2. **`AsEnumerableInterface`'i IteratorAggregate yapma** — 8 SPL wrapper patlar.
3. `Enumerable::convertToIterator(mixed): Iterator` public static.
4. `EnumerableInterface`'e `extends IteratorAggregate` denendi → patladı.
5. PowerShell: `php -r "..."`, `Select-String` pipeline format-string
   (`"$($_.Path):$($_.LineNumber)"` parse hatası), `echo === x ===` kaçış
   sorunları çıkarıyor; işleri `C:\gekasistan\workspace\*.php` scriptleri veya
   `& cmd /c "findstr /s /n /c:\"metin\" src\*.php"` ile yap.
6. **BULK METİN DÖNÜŞÜMÜNDE `preg_replace` replacement string KULLANMA —
   `preg_replace_callback` KULLAN.** (`$` öneki `$list` → `$$list` felaketi.)
7. `failOnRisky/failOnWarning` phpunit.xml'de AÇIK — warning/deprecation
   üretme. `assert()` PHPStan'de hata üretiyor; if/throw tercih et.
8. `assertNotInstanceOf(EnumerableInterface::class, $coll)` testleri KASTEN.
9. `ObjectStorageSet::count($mode)` ve `Spl\ObjectStorage::count(int $flags)`
   SPL-modlu imzalardır; callable YOK.
10. `containsItem` imzası `mixed $value, ?EqualityComparerInterface $comparer
    = null` — Typed alt sınıflar darsatamazdı (contravariance). (Typed gitti;
    kural hâlâ geçerli.)
11. ~~`TypedList`'i `ListInterface` yapma.~~ (Sınıf yok; ama **ders sabit**:
    dar tip-imza = LSP ihlali = sınıf hiç yüklenemez.)
12. **Spl'de `@template` yalnızca isimlendirme.** SPL PHPStan'e generic tipi
    vermiyor; `@template TValue = mixed` çalışma zamanında tip taşımaz.
13. **Somut override'daki argsız PHPDoc parent generic'İ EZİYOR.** PHPStan
    override'un kendi `@param`/`@return`'unu öncelikli sayar. Yeni metot
    eklerken arayüz ve somut **aynı generic imzayı** taşımalı.
14. **PHPStan'de generic callable tipte parantez zorunlu:**
    `(callable(TValue): int|float)|null`; parantezsiz `(callable)|float|null`
    diye ayrışıyor.
15. **`@template` default'ları sıralı olmak zorunda** (default'ludan sonra
    default'suz gelemez). `zip`'te `TThird` ve `TResult`'ın ikisi de default'lu
    olmalıydı.
16. **PHPStan 2.x CLI:** `-o`/`--output` yok; `--error-format=json` stdout'a
    yazar. `neon` `includes:` desteklemiyor → ayrı config dosyası.
17. **Generic sayısını SPL belirleyen yerlerde abartma:** `SplFixedArray` TEK
    template alır.
18. **`TValue|KeyValuePair` union'unu PHPStan `Iterable`'a daraltabiliyor** →
    `asIterable` hataları. Conditional `@return` bunu keser (G4).
19. Probe dosyaları level 8'de kasıtlı hata üretir; **`src` dışında** ve **ayrı
    config**'te. Ana config'e `tests` ekleme — level 6 patlar.
20. probe/etiket parse'ında CRLF tuzağı: `/\r?$/` kullan; docblock içindeki
    kelimeleri etiket sanma (satır sonu odaklı regex).
21. **SOMUT SINIFA OLMAYAN METODU `@method` İLE VAAT ETME.** G4'te
    `TypedCollection` `@method add/addRange/remove` taşıyordu ama `__call` ve
    delegate yoktu → çağrılsa fatal error. PHPDoc, runtime davranışı yaratmaz.
    (Sınıf silindi; kural kalıcı.)
22. **Arayüzde generic `@return`, covariance tuzağı.** `CollectionInterface`'e
    `@return array<array-key,TValue>` konursa `Dictionary`'nin
    `KeyValuePair[]` dönüşü uyumsuz sayılıyor. Çözüm: arayüzde sade `array`,
    generics'i somut sınıf PHPDoc'u taşır (flow-probe ile kanıtlandı).
23. **Dosyası silinen sınıfın dizini boş kalabilir.** Boş dizin PSR-4'ü
    kırmez. Windows'ta IDE/indexer kilidi `rmdir`'i engeller (WinError 32) —
    boşsa sorun değil, IDE kapanınca silinir.
24. **Editör/script ile büyük blok silerken arama bloğunun tamamı dosyada
    birebir olmalı.** F.1'de `Dictionary::toList` silinirken eksik arama bloğu
    dosyayı parse-hatalı bıraktı. Ders: **her dosya değişikliğinden sonra
    `php -l <dosya>`** (artık refleks olacak).
25. **`SplFixedArray::toArray()` kapasite kadar `null` slot döndürür.**
    Sabit-liste terminallerinde `iterator_to_array(getIterator(), false)`
    kullan (`FixedArrayList::toArray` örneği).
26. **Script replacement string'inde `\n` yazarsan LİTERAL `\n` basılır**
    (PHP double-quoted string içinde `\n` newline'dır, ama edit tool /
    JSON'dan giden blok bazen tek-quoted gibi davranır). Multi-line docblock
    injection'ında en güvenli yol: `edit_file` ile blok ekle, script sadece
    tek satır swap yapsın. (Bu oturumda 3 dosya parse-hatalı kaldı, 5.24
    refleksi `php -l` kurtardı.)
27. **Spl wrapper'da `@extends SplX<TValue>` + iç `new Enumerable($this)`**
    → `Enumerable<TValue>` akıyor; ama `SplFixedArray` `TValue|null` taşır
    (boş slot null) → covariance hatası. Çıkış: `@extends SplFixedArray<TValue|null>`
    + `asEnumerable()` içinde `/** @var Enumerable<TValue> $e */` bridge
    (bkz. `Spl\FixedArray`, `Spl\ObjectStorage` deseni).
28. **`self<TValue> $param` PHP imzasında GEÇERSİZ** (parse error).
    Native parametre tipinde generic kullanılamaz → docblock `@param
    self<TValue> $x` + native `self $x`. (HashSet::equalityComparersAreEqual.)
29. **"Tıpatıp parent override'ı gereksizdir" genellemesi SPL wrapper'da
    GEÇERSİZ.** (a) `AsEnumerableInterface` soyut metot → somut sınıfın
    `asEnumerable()` override'ı SİLİNİRSE sınıf fatal (arayüz implement
    edilmedi). (b) 7 `Spl\*`'deki `count() { return parent::count(); }`
    silinince regression test kırıldı: bu override'lar eski EnumerableTrait
    sonsuz-döngüsüne karşı bilinçli sigara + test sözleşmesi. Kural: SPL
    wrapper'ında parent ile aynı gövdeli override'ları silmeden ÖNCE test
    dokümanını (regression) ve arayüzün soyut/default durumunu kontrol et.
30. **PHPStan 2.2 (bu phar) `instanceof IntBackedEnum` + `->value`'ı
    "Class IntBackedEnum not found" ile BOZAR** (F.4-4'te minimal repro ile
    kanıtlandı: `UnitEnum` param + daralma, `mixed` param, FQCN — üçünde de
    aynı hata). Eşdeğer ve daha açık kalıp: `instanceof BackedEnum &&
    is_int($x->value)`. `IntBackedEnum`'a `use` bile yazma.
31. **Ham (ignore'sız) tablo ile "kaç gerçek hata var" say:** ignore
    listesini tasfiye etmeden önce geçici bir ignore'sız config ile (workspace
    altında!) ham tabloyu çıkar; ignore'ların hepsinin HÂLÂ canlı hataya
    karşılık geldiğini teyit et. F.4-4'te bu sayım 7 ignore → 12 ham hata
    veriyordu: 7'si ignore'lı hata, 5'i IntBackedEnum varyantı — yani ignore
    "gürültü maskesi" değil, gerçekten hatanın üstünü örtebiliyordu.

---

## 6. İletişim / çalışma kararı (kullanıcı tercihi — asla unutma)

- **Türkçe iletişim.**
- `asEnumerable()->where(...)` açık geçişi resmî API; `toArray()` tek
  yapısal terminal (F.1).
- Fazlar halinde ilerle; **her faz sonunda `analyse (0 hata) + flow:check
  (YEŞİL) + phpunit` kanıtı gösterilmeden "bitti" denmez.**
- Kör regex ile toplu dönüşüm YAPILMAZ: önce **dry-run raporu**, tip kanıtı
  (reflection), sonra `--apply`. Replacement hep callback.
- Script'lere **benzersiz-string + çakışma sayacı** koy.
- **Gereksiz dosya KALDIRILMAZ.** Kök dizin yalnız yaşayan dosyaları taşır;
  görevini bitiren referans/kanıt dosyası (örn. `_l6.neon`) aynı adımda
  silinir, ona yapılan referanslar (config yorumu, plan notu) aynı adımda
  güncellenir. Geçici çalışma scriptleri her zaman `C:\gekasistan\workspace`
  altında kalır, asla proje dizinine girmez.
- **Git artık var (lokal, main):** geri alma ağı commit'ler. Riskli adımda
  önce bu dosyaya "önceki durum" notu düş, faz bitince üçlü kapı YEŞİL ise commit.
  Kötü gitmiş iş: `git status` + `git diff` ile gör, gerekirse `git checkout -- <dosya>`.
- Yeni metot/generik eklerken **tip akışını probe ile doğrula**; "PHPStan
  yeşil" tek başına hiçbir şey kanıtlamaz (5.13).
- **Somut karar örnekleri:** kullanıcı "kaldır" dedi mi yerine dolgu koyma;
  boş soyutlama çukuruna (TypedCollection) düşme — dokümantasyon + kompozisyon
  öner (F.2/F.5).
- **Dosya işlemlerinde (silme/taşıma) arama bloklarını tam ve birebir ver;
  her sonrası `php -l`.**

---



---

## 8. Oturum kapanış notları (son kapanış: F.4-1 + F.4-4 — git baseline oturumu)

### 8.1 Bu oturumda ne yapıldı (tek cümle)
**Git kuruldu (lokal, main) + F.4-1 kapatıldı (gereksiz override YOK, kanıtlı)
+ F.4-4 kapatıldı (7 ignore TAMAMEN tüketildi, level 6 artık ignoreSIZ 0 hata)
+ `_l6.neon`/gereksiz dosyalar temizlendi + LICENSE (MIT) eklendi.**
Üçlü kapı YEŞİL (495/14330).

### 8.1a Bu oturumda değişen dosyalar
- **Yeni:** `LICENSE` (MIT), lokal git (`main`, 4 commit: baseline,
  plan-güncelleme, _l6.neon temizliği, F.4-4).
- **Silinen:** `_l6.neon` (proje kökü).
- **F.4-4 (ignore tüketimi):** `src/HashSet.php` (StackAllocThreshold const
  silindi), `src/Utils/EnumHelper.php` (IntBackedEnum → BackedEnum+is_int),
  `src/Utils/EnumTrait.php` (aynı), `src/Utils/SortedSetNode.php` (getCount
  silindi, assert XOR → bool, @var self|null), `src/Utils/Str.php`
  (fixSpaces dead null-check), `phpstan.neon` (ignoreErrors bloğu KALKTI).
- **F.4-1 (denenen GERİ ALINDI):** 7 `Spl\*` dosyasında `count()` override
  deneme → `git checkout --` ile geri alındı (regression testi sözleşme).
- **REFACTOR-PLAN.md:** F.4-1/F.4-4 kapanış notları, yeni hata-defteri
  maddeleri 29 (SPL override tuzağı), kompozisyon kuralı, bölüm 7 güncel.
- **Test/Probe:** dokunulmadı (495 test / 14330 assertion, 16 ghost YEŞİL).

### 8.1b Önceki kapanış (F.3 — iç iterator generics)
F.3 tamamlandı + Adım E uygulandı: 33 iterator + `HashTable` + çekirdek
koleksiyonlar genericleştirildi; level 6 ana kapı oldu (7 bilinçli ignore;
F.4-4 ile bu ignore'lar da tükendi). Detay: git commit geçmişi
(`2235d94` baseline) + bu dosyanın 4. F.3 maddesi.

### 8.2 Yeni oturumda ilk okunacaklar sırası
1. Bu dosyanın tamamı (özellikle Bölüm 5: 21–25 yeni taşlar).
2. Bölüm 0'daki üç doğrulama komutu → yeşil mi (olmalı).
3. Bölüm 4 "F.3" — KAPANDI (bu dosyanın üst notu güncel); sıradaki iş F.4/F.5.
4. `CollectionInterface::toArray()` PHPDoc'u — anahtar semantiği kuralı orada.

### 8.3 Bu oturumda değişen dosyalar
- **Genericleştirilen (33 iterator):** `src/Iterators/` 9 dosya (String/Stream/
  ArrayList/HashSet/Stack/LinkedList/List/Dictionary/HashTableIterator) +
  `src/Enumerables/Iterators/` 24 dosya (Cached, Cast, DefaultIfEmpty, Distinct,
  DistinctBy, Except, ExceptBy, Intersect, IntersectBy, Union, UnionBy, Chunk,
  OfType, Select, SelectMany, Skip, SkipLast, SkipWhile, Take, TakeLast,
  TakeWhile, Reverse, Repeat, KvpArray, Range, NormalizeKeys, Ordered, Grouping,
  Grouped, Zip, Join, GroupJoin, Lookup, IterableSorter, Sort).
- **Çekirdek koleksiyonlar:** `HashTable` (@template TKey,TValue + 13 metot/property),
  `HashSet` (`$_entries` shape `{h,n,v:TValue|null}` + 20 PHPDoc), `Dictionary`
  (`$_entries` shape `{h,n,k,v}` + 7 metot), `ObjectStorageSet` (@extends + 16),
  `LinkedList` (14 metot + `$head`), `LinkedListNode<TValue>` (6 grup),
  `Stack`/`Queue`/`FixedArrayList` (list<TValue>), `ArrayList`/`BoolArray`.
- **Spl sarmalayıcılar (9):** `@extends SplX<...>` eklendi. **NOT:**
  `src/Spl/DoublyLinkedList.php` bir regex kazasında BOŞALTILDI ve `write_file`
  ile yeniden yazıldı (davranış aynı).
- **Utils:** CollectionHelper, EnumHelper, EnumTrait, Str::toArray, BitHelper,
  HashCodeHelper. **Enumerable/Interface:** `wrap()` @template WValue,
  `concatAll` iterable<TValue>, `tryCountCalculate`.
- **Config:** `phpstan.neon` — level 5 → **6** (Adım E), 2 tüketilen ignore
  KALDIRILDI, 7 bilinçli ignore korundu. Kanıt config'i `_l6_test.neon`
  görevini tamamladı, **silindi**.
- **Test/Probe:** bu oturumda dokunulmadı (495 test / 14330 assertion,
  16 ghost YEŞİL korunuyor).

### 8.4 Probe akışlarının tam listesi (16 ghost) — DEĞİŞMEDİ
(Bu oturumda probe'a dokunulmadı; 16/16 YEŞİL korundu.)
`ghostSum`, `ghostWhere`, `ghostSelectChain`, `ghostAny`, `ghostAll`,
`ghostCountCall`, `ghostThenBy`, `ghostToArray`, `ghostToList`,
`ghostDictVal`, `ghostTerminal`, `ghostCondNoKey`, `ghostCondWithKey`,
**`ghostCollToArray`** (ArrayList::toArray), **`ghostCollSetToArray`**
(HashSet::toArray), **`ghostDictToArray`** (Dictionary::toArray → KVP::getKey).
Negatif kontroller (hata ÜRETMEMELİ): `cleanChain`, `cleanDict`,
**`cleanDictionaryToArray`** (KVP->getValue() int akışı),
**`cleanCollectionToArray`** (ArrayList+HashSet aritmetiği),
`condMathFlow`.
(Çıkarılan: `ghostTyped`, `ghostExtPoint` — Typed ailesiyle birlikte.)

### 8.5 Geçici dosyalar
`C:\gekasistan\workspace\` altında BU oturumun scriptleri: `f4_scan_asen.php`
(12-aday dry-run), `f4_parent_check2.php` (parent zincir analizi),
`f4_scope_check.php` (kullanıcı+tarama), `f4_ignore_sources.php` (7 ignore
kaynağı), `f4_intenum_repro*.php` + `f4_intenum*.neon` (PHPStan 2.2
IntBackedEnum bug'ı reproduksiyonu), `f4_raw_l6.neon` (ham level-6 kanıt
config'i), `f4_lint*.php` (php -l), `f4_phpunit*.txt` (çıkışlar).
Önceki oturumlar: `hashset_generic.php`, `objstorage_generic.php`,
`linkedlist_node_generic.php`, `ddll_fix.php`, `lint_all.php`,
`l6_raw/l6_after*.txt`. Proje dizinine script BIRAKILMADI.
(Git baseline oturumunda kök dizin temizlendi: `_l6.neon` silindi.)

### 8.6 Bekleyen temizlik
- Proje kökü TEMİZ: yalnız yaşayan dosyalar (F.5'te README eklenecek).
- `src/Spl/DoublyLinkedList.php` daha önce bir regex kazasında boşalmıştı,
  `write_file` ile yeniden yazılmış; `php -l` + phpstan + phpunit ile
  doğrulanmış (bu oturumda F.4-1 denemesi de bu dosyaya değdi ve
  `git checkout` ile geri alındı).
