# GekCollections — Refactoring Devam Dosyası

> Bu dosya refactor'ün kaldığı yeri ve planı taşır. **Yeni oturumda önce bu
> dosyayı oku.**
>
> Son güncelleme: **F.5b TAMAM (HashTable mixed sabitleme + exception düzeltmesi)
> + F.5a TAMAM (Queue yeniden mimarisi: SPL tabanlı tek `Queue`).**
> Ana kapı `phpstan.neon` **level 6, ignoreSIZ, 0 hata**.
> Yeşil checkpoint: `phpstan (level 6, src) = 0 hata`,
> `flow-check = 22/22 YEŞİL`, `phpunit = 491 test / 14322 assertion`.
>
> **SIRADAKİ OTURUM — ÖNCELİKLİ KONU BAŞLIKLARI:**
> 1. Versiyonlama (semver stratejisi, tag, ilk sürüm numarası).
> 2. Benchmark genişletme (mevcut queue+stack → dictionary/list/contains senaryoları).
> 3. Koleksiyonların ve metodların **BigO notasyon gösterimi** (README'ye girecek tablo).
> 4. **HashCode üretimi ve performansı** (EqualityComparer::getHashCodeObject analizi;
>    int/string/object/float davranışı; çarpışma profili).
> 5. **Native array dictionary eklenmeli mi?** (PHP array'inin O(1) hash
>    performansına karşı Dictionary/HashTable'ın üstünlüğü: object/float anahtar,
>    comparer, containsValue, KVP toArray. Karar: gerekirse ayrı bir sınıf mı,
>    yoksa mevcut ikisi yeterli mi?)
>
> Sonrasında: **F.5 — README + yayınlama.**

---

## 0. Yeni oturumun ilk yapacağı şey (tek komut bloğu)

```powershell
cd C:\works\Projeler\GekCollections
composer analyse
#  → [OK] No errors OLMALI  (level 6, src, ignoreSIZ)
composer flow:check
#  → "[YESIL] ... 22 akis dogrulandi." OLMALI  (level 8, sadece probe)
composer test
#  → 491 test / 14322 assertion  OLMALI
```

PHP: `C:\wamp64\bin\php\php8.2.4\php.exe` (PHP 8.2.4). PSR-4 (`Gek\Collections\`
→ `src/`); yeni dosya/silme sonrası `composer dump-autoload` gerekmez.
Proje **LOKAL GIT'TE** (`main`): ilk commit `2235d94` = yeşil baseline
(F.1+F.2+F.3 + Adım E). GitHub yayını daha sonra — şimdilik lokal yeterli.
Kurallar:
- **Yeşil checkpoint commit'lenir:** üçlü kapı (analyse + flow:check + phpunit)
  yeşil olmadan commit ATILMAZ. Faz bitince commit + bu dosyaya not.
- `LICENSE` (MIT) var (composer.json `"license": "MIT"` ile uyumlu).
- `composer` CLI PATH'te VAR (2.9.7) → `composer analyse`, `composer
  flow:check`, `composer check` scriptleri doğrudan çalışır.

> **Temizlik tamam:** `src\Typed\` dizini (içi boştu) silindi. Projede Typed
> ailesinden hiçbir kalıntı yok.

---

## 1. Proje bağlamı

- Kütüphane: `gek/collections`, PHP ^8.2, zero-runtime-dependency.
  .NET `System.Collections` + LINQ portu. Yayınlanmadı → **BC-break serbest**.
- Testler: 491 test, ~14.322 assertion, ~40 sn. PHPUnit 10.5.
- PHPStan 2.2, **level 6**, `treatPhpDocTypesAsCertain: false`,
  `reportUnmatchedIgnoredErrors: TRUE` (ölü ignore build'i kırar — iyi).
  **ignore YOK** (F.4-4 ile 7 bilinçli ignore tamamen tüketildi; ham tablo 0).
- **İki PHPStan config'i var:**
  - `phpstan.neon` → level 6, `paths: [src]`. Ana kapı, ignoreSIZ.
  - `phpstan-flow.neon` → level 8, `paths: [FlowProbes]`. **Ayrı dosya olmak
    ZORUNDA**: PHPStan 2.x neon'da `includes:` desteklemiyor ve ana config'e
    `tests` eklemek level 6'yı gürültüye boğar.
- `composer.json` scriptleri: `analyse`, `flow:check`, `check` (üçlü kapı),
  `test`, `coverage`, `benchmark`.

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
10. ✅ **Adım C: Base arayüzleri silindi.**
11. ✅ **Adım D: ignore temizliği.** `reportUnmatchedIgnoredErrors: true`.

### Faz 2: Tip akışı hattı (G2 → G4) — KAPANDI

12. ✅ **G2:** `EnumerableInterface` içinde 70+ metot generic callable/@return
    imzalarına taşındı (`@template TSelected/TResult/TKey/TOf...`).
13. ✅ **G3a:** `TypedList` çocuklarına `@extends` (artık G5'te silindi).
14. ✅ **G3b:** Çekirdek koleksiyonlar `@template TValue` + `@implements`.
15. ✅ **G3c (EN KRİTİK):** Somut `Enumerable` motorunun 64 metot PHPDoc'u
    arayüzle senkron (5.13).
16. ✅ **G3d:** 9 Spl sarmalayıcı + `OrderedEnumerable`. Spl'de `@template`
    yalnızca adlandırma (5.12).
17. ✅ **G4:** `includeKey` bayraklı 10 metotta conditional `@return`.
18. ✅ **Kalıcı muhafız:** `tests/FlowProbes/TypeFlowProbe.php` +
    `tools/flow-check.php` (iki yönlü assert) + `phpstan-flow.neon`.

### Faz 3: Adım F mimari kararları (F.2 + F.1) — KAPANDI

19. ✅ **F.2 — Typed ailesi TAMAMEN KALDIRILDI.** LSP duvarı (dar tip-imza
    = sınıf yüklenemez) + aile içi kopukluk + yayınlanmamış → BC-break serbest.
    **YERİNE BİR ŞEY KOYMA KARARI:** tip korumalı koleksiyon isteyen kullanıcı
    **kompozisyon + runtime guard** yazar; arayüzü `add(mixed $item): void`
    imzasıyla olduğu gibi uygular (LSP'ye uygun). Örnek:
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
    (Bu örneği F.5'te README'ye yazılacak.)
    - **Korunanlar:** `Contracts\Integerable`/`Floatable` (EnumHelper/EnumTrait
      parçası — Typed'ın değil).
20. ✅ **F.1 — Terminal/convert sözleşmesi.** Karar: **array tek evrensel
    çıkış kapısı.** `CollectionInterface::toArray(): array`; diğer dönüşümler
    `asEnumerable()->toX()` zincirinde.
    - **Anahtar semantiği kuralı:** liste/kume/yığında `TValue` listesi,
      anahtarlar düşülür; sözlüklerde (object/float anahtar taşınabildiği
      için) her girdi `KeyValuePair<TKey,TValue>`.
    - Arayüzde dönüş tipi SADE `array` (covariance tuzağı 5.22); somut sınıfta
      `list<TValue>` / `list<KeyValuePair<TKey,TValue>>`.
    - Sözleşme testi: `tests/Collections/ToArrayContractTest.php` (15 test).

### Faz 4: F.4 küçük temizlik — KAPANDI (2026-06-15)

21. ✅ **F.4-1 — "gereksiz" `asEnumerable()` override taraması: silecek YOK
    (kanıtlı).** 12 aday (Grouping, RangeIterator, LinkedList, ObjectStorageSet,
    QueueSpl + 7 `Spl\*`) + parent-zincir analizi + arayüz okuması:
    `AsEnumerableInterface::asEnumerable()` SOYUT metot; somut sınıftan
    silinirse **fatal** (arayüz implement edilmedi). Plan ifadesi yanlıştı.
    Yan bulgu: 7 `Spl\*`'deki `count() { return parent::count(); }` silinince
    `SplWrapperRegressionTest::testAllSplWrappersOverrideCount` KIRDI →
    bilinçli sigara + test sözleşmesi; `git checkout` ile geri alındı (5.29).
22. ✅ **F.4-2 — `OrDefault` ailesi conditional'a taşındı** (commit `35c4a99`):
    `elementAt/first/last/singleOrDefault` + Grouping'in `first/lastOrDefault`
    → `@template TDefault` +
    `@return ($includeKey is true ? KeyValuePair<array-key, TValue|TDefault>
    : TValue|TDefault)`. `firstOrDefault` includeKey `bool|null` → `bool`
    (8.4 deprecation). Probe 16 → 22 ghost (6 yeni OrDefault + negatif
    `cleanOrDefault`).
23. ✅ **F.4-4 — 7 PHPStan ignore TAMAMEN TÜKETİLDİ** (commit `68f4f36`):
    `phpstan.neon` ignoreSIZ, ham level-6 tablosu 0 hata.
    - IntBackedEnum ×2: PHPStan 2.2 bug'ı (5.30) → `instanceof BackedEnum &&
      is_int($value)` (EnumHelper::convertToInt, EnumTrait::toInt).
    - HashSet::StackAllocThreshold (kullanımsız private const) → silindi.
    - SortedSetNode::getCount (kullanımsız) → silindi; `assert(XOR)` → bool;
      `@var self` → `self|null`.
    - Str::fixSpaces dead `!== null` kolu → kaldırıldı.
24. ⬜ **F.4-3 — `aggregate` bilinçli argsız `callable` KALIR** (referans
    mutasyon semantiği; gerekçe arayüz + somut PHPDoc'ta).

---

## 3. Şu anki mimari (doğrulanmış, yeşil)

```
AsEnumerableInterface   → yalnizca asEnumerable() (saf isaret arayuzu)
EnumerableInterface     → Countable + 70+ LINQ, @template TValue.
                          Tum callable/@return generic (G2+G3c+G4+F.4-2).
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
`Dictionary`, `HashTable` (KVP seması); sözleşme-dışı: `Queue` (SPL tabanlı; pratik konfor, F.5a).

**Generic beyanı olan somut sınıflar:** `Enumerable<TValue>`,
`OrderedEnumerable<TValue>`, `ArrayList`, `LinkedList`, `FixedArrayList`,
`Stack`, `Queue` (F.5a'dan beri SPL tabanlı; array sürüm silindi),
`HashSet` (+ `IteratorAggregate<int,TValue>`),
`Dictionary<TKey,TValue>`, 9 Spl sarmalayıcı (`<TValue = mixed>` — yalnızca
adlandırma, 5.12).

**Generic beyanı OLMAYAN:** `BoolArray`, `HashTable` (F.5b: .NET `Hashtable`
non-generic sadakat; `mixed`), `Comparer`/`EqualityComparer` ailesi.
(Iterator motorları F.3'te genericleştirildi.)

**Typed ailesi YOK** (F.2). Kullanıcı-taraflı tip koruması: kompozisyon +
runtime guard (F.5'te README'ye örnek).

---

## 4. KALAN PLAN

### F.5c — README öncesi öncelikli 5 konu — AÇIK (sıradaki oturum)

Kullanıcının belirlediği öncelikler; F.5 (README) BAŞLAMADAN önce ele alınacak.

1. **Versiyonlama.** İlk sürüm numarası + semver stratejisi + tag politikası.
   Girdi: kütüphane yayınlanmadı → BC-break serbest (F.2'den beri).
   `composer.json`'da henüz `"version"` alanı YOK (Packagist'te tag yönetir;
   ancak ilk karar: `1.0.0` mu, yoksa API'ye büyük değişiklik geleceği
   düşünüldüğü için `0.x` ile mi başlanmalı?). GitHub tag ↔ Packagist ilişki.
2. **Benchmark genişletme.** Mevcut suite `tools/benchmark.php` = queue + stack
   (F.5a). Eksik: `Dictionary`/`HashTable` lookup+insert+remove, `ArrayList`
   add/insert/remove, `HashSet` add/contains/remove, `contains` (comparer'lı)
   senaryoları. Her yeni senaryo aynı metodoloji (5.34): warmup + medyan +
   anti-DCE; Windows + Docker(Linux) çift platform.
   Not: `Dictionary` chaining + free-list, `HashTable` open addressing —
   benchmark hangi iş yükünde üstün, hangi iş yükünde değil? (insert-only,
   lookup-only, delete-heavy, collision-heavy).
3. **BigO notasyon gösterimi (README'ye girecek).** Koleksiyon × metot
   matrisi. Bilinenler (kod okumasından):
   - `Dictionary`: insert O(1) amortized (chaining + collision threshold 100
     tetikli resize), lookup O(1) amortized, remove O(1) amortized (free list),
     iteration O(n), containsValue **O(n)**, resize O(n).
   - `HashTable`: insert/lookup O(1) amortized (open addressing, load 0.72×),
     remove O(1) (tombstone), iteration O(bucketCount) — dolu giriş sayısından
     BAĞIMSIZ (boş kovalar da taranır!), containsValue **O(bucketCount)**,
     expand/rehash O(bucketCount).
   - `Queue` (SPL): enqueue/dequeue/peek O(1); `clear()` **O(n)** (n dequeue);
     `toArray` **O(n)**. (Eski array `Queue` dequeue O(n) idi — F.5a gerekçesi.)
   - `Stack` (array): push/pop/peek O(1); `remove` **O(n)** (linear search +
     reindex).
   - `ArrayList`: add O(1) amortized; insert/removeAt O(n); remove O(n).
   - `HashSet`/`ObjectStorageSet`: add/contains O(1) amortized (HashSet
     chaining benzeri), set operasyonları O(n+m) sınıfında.
   - LINQ zincirler (Enumerable): çoğu lazy O(k); terminal O(n);
     `orderBy` O(n log n); `distinct` O(n) amortized (hash tablosu).
   - **Görev:** bu listeyi kod teyidiyle tam tabloya çevir + README'ye
     "Performance / Complexity" bölümü olarak yaz.
4. **HashCode üretimi ve performansı.** `EqualityComparer::getHashCodeObject`
   davranışı int/string/float/object/bool/array/enum için ne yapıyor, çarpışma
   profili nasıl. `Dictionary` `& 0x7FFFFFFFFFFFFFFF` maskesi, `HashTable`
   double-hashing'de `HashPrime=101`. Görev: (a) mevcut hash fonksiyonlarını
   oku + belgele, (b) gerekirse benchmark ekle (string hash, object hash),
   (c) README'ye "eşitlik ve hash" bölümü (custom comparer ne zaman gerekli,
   `getHashCodeObject` tutarlılık kuralı: eşit nesneler eşit hash vermeli).
   Bağlantı: `HashCodeHelper`, `HashHelpers::Primes` tablosu.
5. **Native array dictionary eklenmeli mi?** Karar sorusu.
   - Artı (eklenirse): PHP native array = en hızlı lookup (C hash,
     int/string anahtar), sıfır PHP-side overhead.
   - Eksi: object/float anahtar tutamaz (mevcut Dictionary/HashTable tutar),
     custom comparer YOK, `containsValue` yok, `toArray` KVP seması farklı.
   - Olası tasarım: `FastDictionary`/`NativeDictionary` gibi `DictionaryInterface`
     uygulayan, içi PHP array + int|string guard'ı olan sınıf; `addKeyValue`
     anahtar tipine guard (5.10 kontravaryans kuralına dikkat: arayüz `mixed`).
   - Karar vermeden ÖNCE: benchmark senaryosu 2'de (Dictionary/HashTable
     ölçülürken) native array lookup'ı da ölç → karar veriye dayansın.

### F.5 — README + yayın (F.5c'den SONRA)
1. README yok. İçerik: kurulum, `asEnumerable()` felsefesi, LINQ tablosu,
   **terminal/convert sözleşmesi** (F.1: `toArray` tek evrensel kapı,
   diğerleri zincirde), **kendi tip korumalı koleksiyonunu yazmak**
   (F.2 sonrası kompozisyon + guard örneği, §2.21'deki kod), Spl
   sınırlaması dürüst uyarısı (5.12), `OrDefault`/`OrNull`/conditional
   `includeKey` tip akışı örneği (F.4-2 sonrası).
2. `composer.json` yayın alanları (nearly done: name/description/license/
   keywords/authors var) + LICENSE (var).

### F.5a — Yayın öncesi benchmark + Queue yeniden mimarisi — KAPANDI (2026-10-01)

- **KARAR 1 (kullanıcı): `QueueInterface` .NET sadakatiyle DAR KALIYOR**
  (`extends CollectionInterface` YAPILMADI). Gerekçe: .NET'te `Queue<T>`
  bilinçli olarak `ICollection<T>` değil, `IReadOnlyCollection<T> +
  IEnumerable<T>` dir; FIFO semantiğinde serbest `add/remove` tuhaftır.
  Orta noktaya `asEnumerable()` zaten var. LSP duvarının
  `CollectionInterface::add(mixed)` ile
  `SplDoublyLinkedList::add(int,mixed)` arasında fatal olduğu minimal repro
  ile kanıtlandı (5.35).
- **KARAR 2 (kullanıcı): array tabanlı `Gek\Queue` SİLİNDİ.** Benchmark iki
  platformda kararlı: 100k dequeue'da array `array_shift` ~3.5-4.1 sn,
  SPL ~2-5 ms (~700-1800× fark). Array sürümün varlık sebebi (collection
  konfor metotları) dar arayüz kararıyla birlikte değersizleşti.
- **KARAR 3 (kullanıcı): `QueueSpl` → `Gek\Queue` İSİM DEVRİ.**
  `src/QueueSpl.php` silindi; `src/Queue.php` artık `extends SplQueue` +
  `implements QueueInterface` (dar arayüz). Eklenenler:
  `__construct(iterable $items = [])` (kaynak KOPYASI), `enqueue()`
  (push alias), `peek()` (boşlukta `null` — eski sözleşme, 5.38),
  `clear()` (sayac tabanlı döngü), `toArray()` (FIFO, anahtarsız;
  sözleşme-dışı konfor), `count()` override (5.29 sonsuz-yineleme
  kesicisi; regression testi sigorta).
- **KARAR 4 (kullanıcı): `Spl\Queue` ince sarmalayıcı ailesi AYNI KALDI**
  (dokunulmadı).
- **Test dönüşümleri:** `QueueTest` dar arayüze göre daraltıldı
  (13→9 test; `add/addRange/contains/remove` testleri SIFIRLANDI),
  `SplWrapperRegressionTest` + `ToArrayContractTest` → `Queue` referansları
  (QueueSpl testleri `Queue`'e birleştirildi; toArray tüketmeme assert'i
  eklendi). Stress/integration testleri dokunulmadı (yalnızca
  enqueue/dequeue/peek/count/iterator kullanıyor).
- **Yeni kalıcı dosyalar:** `Dockerfile` (`php:8.2.4-cli`, native WAMP PHP
  8.2.4 ile BİREBİR aynı patch; image'da composer YOK → benchmark inline
  PSR-4 fallback ile çalışır), `.dockerignore`, `tools/benchmark.php`
  (queue+stack; 1 warmup + N tur; medyan; anti-DCE; `--scenario/--n/
  --iterations/--report`), `composer.json` `benchmark` scripti,
  `.gitignore` `/bench/`. Ölçüm metodolojisi kuralları: 5.34.
- **ÖLÇÜM SONUÇLARI (n=100000, 7 tur + 1 warmup, opcache_cli kapalı):**
  - Windows (WINNT): eski array Queue pop = 3478.6 ms; QueueSpl pop = 4.9 ms
    (~710×); SPL push ~4.8 ms, array push ~6.4 ms.
  - Linux (Docker/WSL2): eski array Queue pop = 4095.9 ms; QueueSpl pop =
    2.3 ms (~1780×); SPL push ~2.4 ms, array push ~2.7 ms.
  - Stack: array pop 8.9 ms (Win) / 4.1 ms (Linux) vs Spl\Stack 4.9 / 2.4 ms.
  - **Sıralama İKİ platformda AYNI:** push tarafında SPL ~%10-30 üstün; pop
    tarafında array Queue 2-3 büyüklük sırala arkada. Platform
    (Windows/WSL2/VM) mutlak rakamları değiştirir, sıralamayı değiştirmez.
- **Uygulama sonrası doğrulama (yeni `Queue`, n=100000, 7 tur):**
  - Windows: pop 5.2 ms / push 6.5 ms (eski array: 3478 ms pop).
  - Linux (Docker): pop 2.4 ms / push 3.0 ms (eski array: 4096 ms pop).
  - `Spl\Queue` ince wrapper ile fark ~%0-25 (enqueue/dispatch); her iki
    platformda aynı hız sınıfında.
- **Raporlar:** `bench/bench-WINNT-php-8-2-4-*.txt` (gitignore; çalışma
  makinesinde) + Linux çıktısı oturum transkriptinde (ro mount).

### F.5b — HashTable mixed sabitlemesi + exception düzeltmesi — KAPANDI (2026-10-01)

- **KARAR (kullanıcı): `HashTable` NON-GENERIC sadakat.** .NET'te `Hashtable`
  non-generic (değerler `object`). PHPStan generic beyanları
  (`@template TKey/TValue`) KALDIRILDI; tüm akışlar `mixed` ile sabitlendi:
  - `HashTable`: `@implements DictionaryInterface<mixed,mixed>` +
    `IteratorAggregate<mixed,mixed>`; `_buckets`, ctor param, `getBuckets`,
    `getKeys/getValues`, `toList`, `asEnumerable`, `addRange`, `getIterator`.
  - `HashTableIterator`: `@template` KALDIRILDI → `Iterator<mixed,mixed>`.
  - Gerekçe: generic tip akışı isteniyorsa `Dictionary<TKey,TValue>`
    (generic; .NET `Dictionary<TKey,TValue>`) kullanılır. **Not:** `HashTable`
    generic iken level-6'da 8 hataya neden oluyordu (phantom `Gek\
    Collections\TKey` class.notFound + `Enumerable` ctor arg mismatch);
    `mixed` ile 0. `Dictionary` generic KALDI (onun .NET karşılığı generic).
- **Exception düzeltmesi:** `HashTable::insert()` çift-anahtar yolunda
  `\http\Exception\InvalidArgumentException` atıyordu — `http` uzantısı
  olmayan ortamda **FATAL** ("Class not found"), `InvalidArgumentException`
  DEĞİL. Reprodüksiyon: `$t->addKeyValue('a',1); $t->addKeyValue('a',2)` →
  `Error: Class "http\Exception\InvalidArgumentException" not found`.
  Düzeltme: `Gek\Collections\Exceptions\InvalidArgumentException` (aynı
  dosyada importlu) + typo `"kry"` → `"key"`.
  Regresyon: `HashTableTest::testAddDuplicateKeyThrowsGekInvalidArgument`.
- **Karşılaştırma özeti (Dictionary vs HashTable):** aynı
  `DictionaryInterface`; farklı motor. `Dictionary` = .NET `Dictionary`
  (chaining + free list + ekleme-sırası gezinti + `offsetGet` yoksa
  istisna, zengin API: tryGetValue/removeAndOutValue/containsValue(?comparer)).
  `HashTable` = .NET `Hashtable` (open addressing + çift hashing +
  tombstone sentinel + **fiziksel kova tersi** gezinti + `offsetGet` yoksa
  `null`). Varsayılan `Dictionary`; `HashTable` sıralaması önemli olmayan /
  .NET `Hashtable` sadakati istenen yerde.
- **Kanit (üçlü kapı):** analyse 0 hata + flow 22/22 + phpunit 491/14322.

### Donan/ertelenen
- **Adım E (level 6 ana kapı):** UYGULANDI + F.4-4 ile ignore'lar da sıfırlandı.
  Baseline YOK.

---

## 5. Kritik teknik notlar (hata defteri — aynı taşlara çarpma)

1. **SPL Iterator tuzağı:** `SplQueue/SplStack/SplObjectStorage/SplHeap` =
   `Iterator` (IteratorAggregate DEĞİL). `SplDoublyLinkedList::add(int,mixed)`
   → koleksiyon `add(mixed)` LSP uyumsuz. Queue arayüzü bilinçli DAR.
2. **`AsEnumerableInterface`'i IteratorAggregate yapma** — 8 SPL wrapper patlar.
3. `Enumerable::convertToIterator(mixed): Iterator` public static.
4. `EnumerableInterface`'e `extends IteratorAggregate` denendi → patladı.
5. PowerShell: `php -r "..."`, `Select-String` pipeline format-string parse
   hataları, `echo === x ===` kaçış sorunları; işleri workspace `*.php`
   scriptleri veya `& cmd /c "findstr /s /n /c:\"metin\" ..."` ile yap.
6. **BULK METİN DÖNÜŞÜMÜNDE `preg_replace` replacement string KULLANMA —
   `preg_replace_callback` KULLAN.** (`$` öneki `$list` → `$$list` felaketi.)
7. `failOnRisky/failOnWarning` phpunit.xml'de AÇIK — warning/deprecation
   üretme. `assert()` PHPStan'de hata üretiyor; if/throw tercih et.
8. `assertNotInstanceOf(EnumerableInterface::class, $coll)` testleri KASTEN.
9. `ObjectStorageSet::count($mode)` ve `Spl\ObjectStorage::count(int $flags)`
   SPL-modlu imzalardır; callable YOK.
10. `containsItem` imzası `mixed $value, ?EqualityComparerInterface $comparer
    = null` (contravariance kuralı; Typed gitti, kural hâlâ geçerli).
11. **Dar tip-imza = LSP ihlali = sınıf hiç yüklenemez** (Typed'ın mezar taşı).
12. **Spl'de `@template` yalnızca isimlendirme.** SPL PHPStan'e generic tipi
    vermiyor; `@template TValue = mixed` çalışma zamanında tip taşımaz.
13. **Somut override'daki argsız PHPDoc parent generic'İ EZİYOR.** Yeni metot
    eklerken arayüz ve somut **aynı generic imzayı** taşımalı.
14. **PHPStan'de generic callable tipte parantez zorunlu:**
    `(callable(TValue): int|float)|null`.
15. **`@template` default'ları sıralı olmak zorunda.**
16. **PHPStan 2.x CLI:** `-o`/`--output` yok; `--error-format=json` stdout'a.
    `neon` `includes:` desteklemiyor → ayrı config dosyası.
17. **Generic sayısını SPL belirleyen yerlerde abartma** (`SplFixedArray` TEK).
18. **`TValue|KeyValuePair` union'u PHPStan `Iterable`'a daraltabiliyor** →
    conditional `@return` bunu keser (G4).
19. Probe dosyaları level 8'de kasıtlı hata üretir; `src` dışında + ayrı config.
20. probe/etiket parse'ında CRLF tuzağı: `/\r?$/`; docblock kelimelerini
    etiket sanma (satır sonu odaklı regex).
21. **SOMUT SINIFA OLMAYAN METODU `@method` İLE VAAT ETME.** PHPDoc runtime
    davranış yaratmaz.
22. **Arayüzde generic `@return`, covariance tuzağı.** Çözüm: arayüzde sade
    `array`, generics'i somut sınıf PHPDoc'u taşır.
23. Boş dizin PSR-4'ü kırmaz; Windows'ta IDE kilidi `rmdir`'i engeller (boşsa
    sorun değil).
24. **Her dosya değişikliğinden sonra `php -l <dosya>`.**
25. **`SplFixedArray::toArray()` kapasite kadar `null` slot döndürür** →
    `iterator_to_array(getIterator(), false)` kullan.
26. Script replacement'ta `\n` literal basılabilir; multi-line injection'da
    `edit_file` ile blok ekle.
27. **Spl wrapper'da `@extends SplX<TValue>` + `new Enumerable($this)`** →
    `SplFixedArray` `TValue|null` taşır → `@extends SplFixedArray<TValue|null>`
    + `/** @var Enumerable<TValue> $e */` bridge (bkz. `Spl\FixedArray`,
    `Spl\ObjectStorage`).
28. **`self<TValue> $param` native imzada GEÇERSİZ** → docblock `@param
    self<TValue> $x` + native `self $x`.
29. **"Tıpatıp parent override'ı gereksizdir" genellemesi SPL wrapper'da
    GEÇERSİZ.** (a) `AsEnumerableInterface` soyut metot → somut sınıfın
    `asEnumerable()` override'ı silinirse **fatal**. (b) 7 `Spl\*`'deki
    `count() { return parent::count(); }` silinince regression test kırıldı:
    eski sonsuz-döngüsüne karşı bilinçli sigara + test sözleşmesi. Silmeden
    ÖNCE test dokümanını (regression) ve arayüzün soyut/default durumunu
    kontrol et.
30. **PHPStan 2.2 (bu phar) `instanceof IntBackedEnum` + `->value`'ı BOZAR**
    ("Class IntBackedEnum not found"; minimal repro ile kanıtlı — UnitEnum
    param, mixed param, FQCN hepsinde). Eşdeğer kalıp: `instanceof BackedEnum
    && is_int($x->value)`. `IntBackedEnum`'a `use` bile yazma.
31. **Ham (ignore'sız) tablo ile say:** ignore tasfiye etmeden önce geçici
    ignore'sız config ile (workspace altında) ham tabloyu çıkar; ignore'ların
    canlı hataya karşılık geldiğini teyit et.
32. **Windows terminal'de docker PATH'te OLAMAZ** (yeni kurulum + session
    çalışmadaki yollar). `set "PATH=...;%PATH%"` bile çalışmadı (parse);
    güvenli yol: workspace `.bat` shim'i (`set PATH` + `cd /d` + `docker %*`).
33. **PHP parse tuzaqları (benchmark yazımında yinelenen):**
    (a) closure'da `static function (...): void use ($x)` — `use` dönüş tipi
    SONRASINDA gelir: `static function (...) use ($x): void`.
    (b) PHP 8.2 native parametre tipinde `list<float>` GEÇERSİZ — docblock
    `@param array<int,float>` + native `array`.
    (c) arrow function'da `static fn(): void => $obj->method()` YASAK (void
    fonksiyon değer döndürür) — Spl metotlarının void iadesi için closure
    kullan: `static function (object $q, int $i): void { ... }`.
34. **KALICI BENCHMARK METODOLOJİSİ (karar kuralları):**
    (a) 1 warmup turu atılır (sınıf yükleme işleme girmesin); N ölçülen tur;
    medyan raporlanır (tek tur karar verdirmez).
    (b) MUTLAK rakamlar platformlar arası KARŞILAŞTIRILMAZ (Windows/WSL2/VM
    farklı); karar AYNI platformdaki göreli sıralamaya göre verilir.
    (c) `opcache.enable_cli` rapor başında yazılır; ölçülen iş saf çalışma
    zamanı operasyonu olarak tasarlanır.
    (d) anti-DCE: pop sonuçları $sink'e toplanır + en sonda yazılır;
    döngüler DCE ile silinemez.
    (e) peek gibi O(1) konfor metotları her 1024'te bir ölçülür (gürültünün
    görünebilirliğine katkısı yok denecek kadar az; karar push/pop tarafından
    verilir).
    (f) Docker'da `--report` ro mount'a dosya YAZAMAZ (Read-only file system);
    stdout kanıttır, rapor dosyası ancak rw mount ile.
    (g) `docker build` ilk çekim ~1-2 dk (base image); sonrakileri cache'ten.
35. **LSP duvarının kanıtı (5.29'a eşleşme):** `extends SplQueue` +
    `add(mixed $item): void` = **FATAL** (`must be compatible with
    SplDoublyLinkedList::add(int $index, mixed $value)`). Bu duvar yalnızca
    `CollectionInterface`'e türediğinde ortaya çıkar; dar `QueueInterface`
    (enqueue/dequeue/peek) üzerinde SplQueue extend ETMEKTE SORUN YOK.
36. **Stack (array) pop = `array_pop` = O(1)!** Stack'te array vs SPL farkı
    queue'daki gibi DEĞİL (pop son elemandan; shift yok). Fark yalnızca
    sabit oranda (Windows'ta ~%35, Linux'ta ~%40 SPL üstünlük) — muhtemelen
    SPL'in internal C yapısı + opcache'li method dispatch. Stack kararında
    (3. soru) bu oran yeterli.
37. **`getopt` long-options:** `getopt('', ['scenario::', 'n::', 'report'])`
    — `report` flag (suzsuz), `scenario::`/`n::`/`iterations::` değerli.
    `--n=100000` formatında çekilir; `--n 100000` DESTEKLENMEZ (kullanıcı
    dokümantasyonunda `--flag=value` formatında yaz).
38. **Bos `SplQueue`'da `bottom()` VE `dequeue()` RuntimeException atar**
    ("Can't peek at an empty datastructure" / "Can't shift from an empty
    datastructure"). `Queue::peek()` bu yuzden `count()===0` guard'inda
    `null` dondurur (eski dizi tabanli sozlesme korunur; test:
    testPeekEmptyReturnsNull). `dequeue()`'a guard EKLENMEDi (arayuz
    sozlesmesi bozulmasin; .NET `Queue<T>.Dequeue()` de boslukta atar).
39. **SPL `SplDoublyLinkedList` foreach ile NODE degil DEGER verir:**
    `foreach ($q as $v)` → `$v = data` (node'ya degil); `$node->data`
    okumasi warning uyarir. Iceriden node-tabanli `unlink` (remove-by-value)
    yazilacaksa `rewind()` + `current()` (node objesi) + `next()` ile
    manuel gezinti gerekli. F.5a'da bu ihtiyac DOGDU AMA KULLANILMADI:
    dar `QueueInterface` (F.5a KARAR 1) remove metodu gerektirmez.

---

## 6. İletişim / çalışma kararı (kullanıcı tercihi — asla unutma)

- **Türkçe iletişim.**
- `asEnumerable()->where(...)` açık geçişi resmî API; `toArray()` tek
  yapısal terminal (F.1).
- Fazlar halinde ilerle; **her faz sonunda `analyse (0 hata) + flow:check
  (YEŞİL) + phpunit` kanıtı gösterilmeden "bitti" denmez.**
- Kör regex ile toplu dönüşüm YAPILMAZ: önce **dry-run raporu**, tip kanıtı,
  sonra uygulama. Replacement hep callback.
- Script'lere **benzersiz-string + çakışma sayacı** koy.
- **Gereksiz dosya KALDIRILMAZ.** Kök dizin yalnız yaşayan dosyaları taşır;
  görevini bitiren referans dosyası aynı adımda silinir, referanslar aynı
  adımda güncellenir. Geçici script'ler her zaman `C:\gekasistan\workspace`
  altında kalır.
- **Git (lokal, main):** geri alma ağı commit'ler. Faz bitince üçlü kapı
  YEŞİL ise commit. Kötü iş: `git diff` + `git checkout -- <dosya>`.
- Yeni metot/generik eklerken **tip akışını probe ile doğrula**; "PHPStan
  yeşil" tek başına hiçbir şey kanıtlamaz (5.13).
- **Somut karar örnekleri:** kullanıcı "kaldır" dedi mi yerine dolgu koyma;
  boş soyutlama çukuruna düşme — dokümantasyon + kompozisyon öner (F.2/F.5).
- **Dosya işlemlerinde arama bloklarını tam ve birebir ver; her sonrası
  `php -l`.**

---

## 7. Tahmini kalan iş

F.4'ün tamamı kapandı (F.4-1: silecek yok; F.4-2: OrDefault conditional;
F.4-4: ignore SIFIR; F.4-3: bilinçli kalır). F.5a kapandı (benchmark altyapısı
+ Queue yeniden mimarisi: SPL tabanlı tek `Queue`, array sürüm gitti). F.5b
kapandı (HashTable non-generic/mixed + `\http\Exception` fatal düzeltmesi).
**Sırada: F.5c — README öncesi 5 öncelikli konu** (versiyonlama, benchmark
genişletme, BigO tablosu, hashcode analizi, native array dictionary kararı).
Sonra F.5 (README + yayınlama). Kütüphane kod tarafında yeşil ve kararlı.

---

## 8. Oturum kapanış notları (son kapanış: F.4 tamamı)

### 8.1 Bu oturumda ne yapıldı (tek cümle)
**Git kuruldu (lokal, main) + F.4-1 kapatıldı (gereksiz override YOK, kanıtlı)
+ F.4-4 kapatıldı (7 ignore TAMAMEN tüketildi, level 6 ignoreSIZ 0 hata)
+ F.4-2 kapatıldı (OrDefault conditional + TDefault; probe 22)
+ `_l6.neon`/gereksiz dosyalar temizlendi + LICENSE (MIT) eklendi.**
Üçlü kapı YEŞİL (495/14330, flow 22/22).

### 8.2 Commit serisi (main)
- `2235d94` Baseline checkpoint (F.1+F.2+F.3 + Adım E, level 6).
- `3ef6103` REFACTOR-PLAN git baseline + composer PATH güncellemesi; LICENSE.
- `fb18f1d` Temizlik: `_l6.neon` silindi; "gereksiz dosya kaldırılmaz" kuralı.
- `68f4f36` F.4-4: 7 ignore tüketildi; level 6 ignoresiz 0 hata.
- `80240e5` REFACTOR-PLAN: F.4-1 + F.4-4 kapanış notları, hata defteri 29-31.
- `35c4a99` F.4-2: OrDefault ailesi conditional + TDefault; probe 22 akış.

### 8.3 Probe akışlarının tam listesi (22 ghost)
`ghostSum`, `ghostWhere`, `ghostSelectChain`, `ghostAny`, `ghostAll`,
`ghostCountCall`, `ghostThenBy`, `ghostToArray`, `ghostToList`,
`ghostDictVal`, `ghostTerminal`, `ghostCondNoKey`, `ghostCondWithKey`,
`ghostCollToArray` (ArrayList::toArray), `ghostCollSetToArray`
(HashSet::toArray), `ghostDictToArray` (Dictionary::toArray → KVP::getKey),
**F.4-2:** `ghostOrDefaultInt` (int+int default → saf int),
`ghostOrDefaultUnion` (int+string → `int|string`), `ghostOrDefaultKey`
(includeKey=true → KVP), `ghostSingleDefault`, `ghostLastDefault`,
`ghostElemDefault`.
Negatif kontroller (hata ÜRETMEMELİ): `cleanChain`, `cleanDict`,
`cleanDictionaryToArray`, `cleanCollectionToArray`, `condMathFlow`,
`cleanOrDefault` (same-type default, includeKey=false → saf int + aritmetik).

### 8.4 Geçici dosyalar
`C:\gekasistan\workspace\` altında: `f4_scan_asen.php`, `f4_parent_check2.php`,
`f4_scope_check.php`, `f4_ignore_sources.php`, `f4_intenum_repro*.php` +
`f4_intenum*.neon`, `f4_raw_l6.neon`, `f4_lint*.php`, `f42_lint.php`,
`f4*_phpunit*.txt`. Proje dizinine script BIRAKILMADI.
- F.5a: `bench_docker.bat` (docker PATH shim'i; görevi bitince silinir —
  proje tarafındaki kalıcı yapı `Dockerfile` + `tools/benchmark.php`'dir).

### 8.5 Bekleyen temizlik
- Proje kökü TEMİZ: yalnız yaşayan dosyalar (F.5'te README eklenecek).
- Bu dosya üzerinde F.4-2 oturumunda bir düzenleme kazası oldu (çoklu edit
  kısmi uygulama → baş + orta bölümler bozuldu); git'ten restore + bu
  versiyonla yeniden yazıldı. Ders: **büyük çoklu edit'lerden sonra dosyayı
  BAŞTAN OKU ve `git diff --stat` ile kontrol et.**

---

## 9. Oturum kapanış notu — 2026-10-01 (F.5a + F.5b oturumu)

### 9.1 Bu oturumda ne yapıldı
F.5a (benchmark altyapısı + Queue yeniden mimarisi: array `Gek\Queue` silindi,
`QueueSpl`→`Gek\Queue` isim devri, `QueueInterface` .NET sadakatiyle DAR kaldı)
+ F.5b (`HashTable` non-generic/mixed sabitleme + `\http\Exception`
fatal istisna düzeltmesi + regresyon testi). Üçlü kapı YEŞİL
(491/14322, flow 22/22, analyse 0).

### 9.2 Bu oturumun commit'leri (main)
- `3a1eb1a` F.5a (ölçüm): kalıcı benchmark suite (Dockerfile + tools/benchmark.php
  + composer benchmark + .gitignore /bench/).
- `bd710e1` F.5a (uygulama): Queue yeniden mimarisi — array Gek\Queue silindi,
  QueueSpl→Gek\Queue isim devri.
- `67f20d6` F.5b: HashTable mixed sabitlemesi + exception tipi düzeltmesi.

### 9.3 Sıradaki oturum — F.5c öncelikli 5 konu (bkz. §4 F.5c)
1. Versiyonlama, 2. Benchmark genişletme, 3. BigO tablosu,
4. HashCode analizi, 5. Native array dictionary kararı. Sonra F.5 (README).
