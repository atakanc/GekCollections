# GekCollections — Refactoring Devam Dosyası

> Bu dosya refactor'ün kaldığı yeri ve planı taşır. **Yeni oturumda önce bu
> dosyayı oku.**
>
> Son güncelleme: **F.11-pre.5 KAPANDI (2026-10-10, commit `98f6918`):**
> **HashSet yeni ikili-katman motora geçti** (Dictionary deseni; kullanıcı
> kararı: "HashSet'e v1 algoritmasını uygulayabilirsin") + **in-place
> silme** Dictionary+HashSet (kullanıcı gözlemi: V1'in remove'sundaki
> `$tempArr` kopyası gereksiz; referans mutasyonu V2 kadar hızlı).
> Karar süreci: `algoTest.php`'deki `SimpleDictionary` (V1) vs
> `SimpleDictionaryV2` A/B'si — sıcak yol/bellek EŞİT, çakışma insert'te
> V1 %18 ÖNDE, V2'nin tek galibiyeti çakışma remove'ı (1.75-1.9×);
> V2'nin `create()`/clone yerine `new`'a çevrilmesi FARK YARATMADI
> (prototype boş nesne; bedel property hop'larında). Sonra V1'in remove'su
> in-place'a çekildi → **remove avantajı da kapandı** (7.0 ms, V2 ile
> birebir). **Karar: V1.** HashSet kararnamesi (n=100k med ms):
> int add 77.0→**16.4** (4.7×), str8 add 131.8→**36.4** (3.6×); bellek
> int 545.3→**41.9** byte/öge (13×). Test yakaladı: negatif hash →
> `PHP_INT_MAX`'da sıkışma (10k eklemede 1 öge kaybı) → `hashKey()`
> normalizasyonu. Set operasyonları değer-tabanlı yeniden yazıldı
> (BitHelper slot-mark kalıntısı silindi). Üçlü kapı: 553/19757 yeşil.
> Kalan: **YAYIN** (`v1.0.0` annotate tag yeni HEAD'e — mevcut tag
> `e9e2c22`'de SAKLI, geçersiz; taşıma kullanıcı onayıyla) + GitHub push +
> Packagist — **kullanıcı erteledi: önce Ordered/Sorted** (bkz. §4 F.12, §15.3). **LINUX BENCHMARK TAM (2026-10-10):** Docker 8.5.11 (ICU 76.1)
> uc-lu kapi yeşil (analyse 0 + flow 22/22 + 553/19757) + dict/set
> senaryoları okundu, README tabloları TBD'den çıktı; göreli sıralama iki
> platformda AYNI (native ≫ Dictionary/HashSet; oranlar Win 4-15×, Linux
> 3.3-8.9×).
>
> Önceki: **F.11-pre.4 KAPANDI (2026-10-07):** `Dictionary`
> motoru KULLANICI ALGORİTMASI (algoTest.php `SimpleDictionary`) ile
> yeniden yazıldı — **"ikili katman"**: `_data[$hash]=[K,V]` TEKIL slot
> (çakışmasız hızlı yol, SIFIR ek katman) + `ChainSentinel` +
> `_chains[$hash]` çakışma zinciri; silmede `settleChain` tek öğeyi
> slot'a geri düşürür. F.11-pre.2'den kalma tekil-slot motorunun her
> öğedeki zincir dizisi katmanı kalktı. str8 insert 62→43 ms, str8
> lookup 113→73 ms, str8 remove 63→44 ms; bellek 279.9 byte/öge
> (native 62.9). `DictionaryCollisionRegressionTest` (8 test, zayıf hash
> enjeksiyonu) collision katmanını %100 çakışmada kilitliyor.
> **F.11-pre.4 (aynı gün):** string hash SICAK YOLU direkt crc-cifti
> (346→115 ns/op, 3.0×) + float hash bit-pattern'den string temsil+crc
> (pack/unpack ve ölü aggregate kolu silindi; -0.0/0.0 tutarlılığı
> deneyle kanıtlı). Üçlü kapı: analyse 0 + flow 22/22 + **553/19.757**.
> Kalan: HashSet motoru (kullanıcı kararı: karşılaştırma sonrası),
> `v1.0.0` annotate tag (YENİ HEAD'e) + GitHub push + Packagist.
>
> Önceki: **F.11-pre KAPANDI (2026-10-07):** `HashTable` SİLİNDİ
> (tombstone-OOM bug'ı + 3× yavaşlık; detay §4 F.11-pre); `Dictionary`
> "native array backing" motora geçti (insert ~2.5-3× hızlandı,
> bellek 535→495.7 byte/öge; native'e uzaklık yapısal — userland
> tavanı). **F.11-pre.2 (aynı gün):** identity hash hızlı yolları
> (int→kendisi, object→spl_object_id) + offsetGet "yoksa null".
>
> Önceki: **F.9 ADIMLAR 1-5 KAPANDI (2026-10-04, commit `f64b054`):**
> PHP 8.5.11'e geçiş — composer.json `^8.5`, Dockerfile `php:8.5-cli` (+ext
> doğrulama RUN), implicit nullable düzeltmesi, **SplObjectStorage
> attach/detach/contains → offset API** (8.5 deprecation; src+tests),
> **`#[\Override]` 557 metot / 70 sınıf** (constructor trap kanıtlı: parent
> ctor YOKSA attribute FATAL → constructor'lar hariç, `__invoke` dahil),
> `setAccessible` kalıntısı temizlendi. Üçlü kapı 8.5.11: analyse 0 +
> flow 22/22 + phpunit 562/18524, **0 deprecation**. Adım 5 (array_find)
> RED (0.78× — C döngüsü bile PHP foreach+equalsObjects'ten yavaş;
> equalsObjects'in C tarafına taşınması 1.1.0 adayı). Adım 8 grapheme:
> **KARAR = KAPATILDI, emülasyon YOK** (WAMP 8.5.11 build'inde
> IntlBreakIterator::next() sonsuz döngüye giriyor — 8.2.4'teki build
> bug'ı 8.5'te de var; grapheme eklentisi yok). Adım 6 benchmark: **çift
> platform TAM** (Windows + Docker/Linux 8.5.11; göreli sıralama her iki
> platformda korundu — native ≫ Dictionary ≳ HashTable; Windows'ta
> oran 15-25×, Linux'ta ~20-25×). Docker dersleri: resmi `php:8.5-cli`
> **intl'i içermez** (libicu-dev + docker-php-ext-install zorunlu, Dockerfile'a
> işlendi); PHP 8.5'te `intl_get_icu_version()` fonksiyonu YOK →
> `INTL_ICU_DATA_VERSION` sabiti (Docker 8.5.11'de ICU 76.1). **F.9 TAMAM.
> Kalan YAYIN:** `v1.0.0` annotate tag (YENİ HEAD'e — mevcut tag e9e2c22'de
> SAKLI, geçersiz; taşıma kullanıcı onayıyla) + GitHub push + Packagist
> (kullanıcı tarafı, manuel).
>
> Önceki: **F.8 KAPANDI (2026-10-03, 8 commit 8bb3ab5→aeaad41):
> i18n/encoding temeli — composer.json ext-mbstring+ext-intl HARD require +
> suggest cuni2006/languagedetector; Str yeniden inşası (toUtf8/detectEncoding
> BOM-first, caseInsensitiveEquals .NET tr çiftleri I=ı/İ=i + de ß=SS, chars()
> O(n); eval'li unicodeToEscapedUnicode + 8 metot SİLİNDİ); Comparer fabrikaları
> + YENİ StringEqualityComparer (3 mod, hash-tutarlılık sözleşmesi);
> StringIterator O(n²)→O(n); Cince(pinyin) + Arapça(RTL/tashkeel/BIDI) testleri.
> 562 test / 18524 assertion.
> **KARAR (kullanıcı, 2026-10-03): SIRADAKİ FAZ = F.9 → PHP ^8.5 upgrade**
> (8.4'ün aktif desteği 31 Dec 2026'da bitiyor; 8.5 = 18 ay aktif + 3.5 yıl
> güvenlik; BC-break v1.0.0 öncesi tek seferde ödenir). Kullanıcı WAMP'e PHP 8.5
> kuracak → F.9 başlar (plan §4 F.9). **`asParallel`/async → 1.1.0** (v1.0.0'a
> GİRMEZ — karar + tasarım taslağı §4 F.10; PHP 8.4/8.5'te çekirdek async/thread
> YOK). Kalan yayın adımı: F.9 bitince `v1.0.0` annotate tag (YENİ HEAD'e —
> mevcut tag e9e2c22'de SAKLİ, geçersiz) + GitHub push + Packagist (kullanıcı
> tarafı, manuel).**
> temeli — composer.json ext-mbstring+ext-intl HARD require (kütüphane
> zaten kullanıyordu; beyan eksikti) + suggest cuni2006/languagedetector;
> Str yeniden inşası (toUtf8/detectEncoding BOM-first + aday listesi,
> caseInsensitiveEquals .NET tr çiftleri I=ı/İ=i + de ß=SS, chars() O(n);
> eval'li unicodeToEscapedUnicode + 8 metot SİLİNDİ); Comparer fabrikaları
> (ordinal/ordinalIgnoreCase/culture/invariant; `new Comparer('tr')` BC) +
> YENİ StringEqualityComparer (3 mod, hash-tutarlılık sözleşmesi:
> cultureAware = Collator SECONDARY sortKey hash, equals⇒hash testle
> kilitli); StringIterator O(n²)→O(n) + geçersiz byte temiz istisna.
> 555 test / 18497 assertion. Kalan: `v1.0.0` annotate tag (YENİ HEAD'e —
> mevcut tag e9e2c22'de SAKLİ, geçersiz) + GitHub push + Packagist
> (kullanıcı tarafı, manuel).**
> Ana kapı `phpstan.neon` **level 6, ignoreSIZ, 0 hata**.
> Yeşil checkpoint: `phpstan (level 6, src) = 0 hata`,
> `flow-check = 22/22 YEŞİL`, `phpunit = 562 test / 18524 assertion`.
>
> **F.5c TAMAM (2026-10-02) — 5 konunun tamamı kapandı:**
> 1. ~~Versiyonlama~~ KARAR: `1.0.0` + semver (politika §4 F.5c.1).
> 2. ~~Benchmark genişletme~~ (sonuçlar §4 F.5c.2).
> 3. ~~BigO notasyon gösterimi~~ (tam matris §4 F.5c.3).
> 4. ~~HashCode~~ (maske bug'ı + crc32 algoritma + profil; §4 F.5c.4).
> 5. ~~Native array dictionary~~ KARAR (c): sınıf EKLENMEZ.
>
> **SIRADAKİ: F.9 — PHP ^8.5 upgrade** (plan §4 F.9; kullanıcı WAMP'e 8.5 kuracak).
> Sonra: `v1.0.0` annotate tag + GitHub push + Packagist. **asParallel/async = 1.1.0** (§4 F.10).

---

## 0. Yeni oturumun ilk yapacağı şey (tek komut bloğu)

```powershell
cd C:\works\Projeler\GekCollections
composer analyse
#  → [OK] No errors OLMALI  (level 6, src, ignoreSIZ)
composer flow:check
#  → "[YESIL] ... 22 akis dogrulandi." OLMALI  (level 8, sadece probe)
composer test
#  → 562 test / 18524 assertion  OLMALI
```

PHP: WAMP `C:\wamp64\bin\php\php8.5.11\php.exe` (PHP 8.5.11) — `php` ve
`composer` PATH'te (tam yol gerekmez). F.9 adım 1-5 tamam (bkz. başlık).
Yeni oturum ÖNCE `php -v` ile aktif sürümü doğrulasın, sonra üçlü kapıyı
çalıştırsın. PSR-4 (`Gek\Collections\`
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

- Kütüphane: `gek/collections`, PHP ^8.5 (F.9 adımlar 1-5 tamam, 2026-10-04),
  zero composer paketi (F.8'den beri ext-mbstring +
  ext-intl HARD require — "zero-runtime-dependency" artık yalnız
  composer-paketi anlamında). .NET `System.Collections` + LINQ portu.
  Yayınlanmadı → **BC-break serbest**.
- Testler: 562 test, 18.524 assertion, ~30 sn. PHPUnit 10.5.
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

### F.12 — Ordered / Sorted koleksiyonlar — AÇIK (sonraki oturum; 2026-10-10 kullanıcı kararı)

**Tema (kullanıcı, 2026-10-10):** sıradaki oturumda Ordered ve Sorted koleksiyonları tartışılacak. Yayın (v1.0.0) bu faza SONRA kalır ("yayın aşamasına daha var").

**Bilinen temeller (önceki fazlardan):**
- `OrderedEnumerable` (`thenBy/thenByDescending`) zaten var — LINQ sıralama tarafı ayakta.
- **Red-Black altyapısı Utils'ta HAZIR:** `SortedSetNode` / `TreeRotation` / `NodeColor` (F.5c.1 versiyonlama notunda MINOR adayı olarak yazılmış: `SortedSet`).
- .NET karşılıkları: `IOrderedEnumerable<T>` (bizde `OrderedEnumerable`), `SortedSet<T>` (Java `TreeSet` benzeri), `SortedDictionary<K,V>`.

**Tartışılacak tasarım düğümleri (sonraki oturumda):**
1. **Kapsam:** yalnız `SortedSet` mi, `SortedDictionary` de mi?
2. **Comparer semantiği:** `ComparerInterface` (sıralama) vs `EqualityComparerInterface` (hash) ayrımı; null sıralaması (null önce — `Comparer`'daki mevcut kural) sorted'a taşınır mı?
3. **Gezinti anahtarı sözleşmesi:** SORT SIRASI sözleşme olur mu? (Hash ailelerindeki "anahtar contract değil" istisnasının tersi — sorted koleksiyonda sıra = özü, contract olmalı.)
4. **Motor:** Red-Black (hazır altyapı) — ikili katman deseni sorted'a UYGUN DEĞİL (sıra korunmalı, hash tablosu sıra vermez); farklı motor gerekiyor.
5. **Faz disiplini (F.11 deseni):** karar → kararname (çift platform benchmark) → üçlü kapı → README → commit.

### F.9 — PHP ^8.5 upgrade — TAMAM (2026-10-04; commit `f64b054` + Linux yarısı)

**YAPILAN (kanıtla):**

| Adım | Durum | Kanıt / Not |
|---|---|---|
| 0 | ✅ | WAMP PHP 8.5.11 kuruldu, PATH'te (`php -v`, `composer --version` doğrulandı). ext-mbstring+ext-intl yüklü (ICU 77.1); grapheme eklentisi YOK. |
| 1 | ✅ | `composer.json` → `"php": "^8.5"` |
| 2 | ✅ | `Dockerfile` → `php:8.5-cli` + mbstring/intl doğrulama `RUN`. Build'de 3 ders çıkarıldı (Dockerfile yorumlarında da): (a) resmi imaj **intl'i içermiyor** → `libicu-dev` + `docker-php-ext-install intl` eklendi; (b) PHP 8.5'te `intl_get_icu_version()` YOK → `INTL_ICU_DATA_VERSION`; (c) `RUN php -r '...'` tek-dış-tırnak kuralı. Doğrulama satırı build'de: `ext dogrulandi: mbstring+intl, ICU 76.1`. |
| 3 | ✅ | Implicit nullable: token tabanlı tarama (workspace `f9_scan2.php`) → **tek gerçek aday**: `HashSet::__construct(..., EqualityComparerInterface $comparer = null)` → `?EqualityComparerInterface`. (3 statik singleton yereli FP idi — `?` ön kontrolü + parametre filtresiyle elendi.) |
| 4 | ✅ | `#[\Override]` **557 metot / 70 sınıf** (callback tabanlı uygulama; önce dry-run). Kurallar: (a) parent SINIF veya implement edilen ARAYÜZ metodu; (b) `__invoke` DAHİL (interface `__invoke`'ları gerçek override — probe'la kanıtlı); (c) diğer magic HARIÇ — **CONSTRUCTOR TRAP KANITLANDI**: parent'ta ctor YOKSA `#[\Override]` compile FATAL ("no matching parent method"); (d) **TRAIT KURALI (kanıt)**: trait metodu kopyalandığı sınıf için override ise attribute TRAIT'TE gider (kullanan sınıf interface uygulayınca geçerli — probe'la kanıtlı); `CollectionTrait::containsItem` buna göre attribute aldı. Kapsam: 74 dosya, +600/−37. Lint temiz + üçlü kapı yeşil. |
| 5 | ✅ RED | `array_find` A/B (workspace `f9_arrayfind_ab.php`, n=100k, 7 tur, opcapcli off): C döngüsü + AYNI closure ile bile **0.78×** (yavaş) → `ArrayList::indexOf`'a A/B YAPILMADI. Sonuç: eşitlik semantiği (closure hop) C fonksiyonunu geçiyor; `equalsObjects`'in C tarafına (native) taşınması ancak PHP tarafında → **1.1.0 performansı adayı**, F.9 kapsamı dışı. |
| 6 | ✅ | Üçlü kapı 8.5.11'de YEŞİL: analyse 0 + flow 22/22 + **562/18524, 0 deprecation**. Benchmark **çift platform TAM** (7 senaryo; Windows `bench/bench-WINNT-php-8-5-11-f9.txt`, Linux `bench/LINUX-php-8-5-11-f9.txt` + workspace `f9_bench_win.txt`/`f9_bench_linux.txt`): göreli sıralama 8.2.4 ile AYNI her iki platformda (native ≫ Dictionary ≳ HashTable; int insert'te native ~17-20×). PHPStan 2.2 + PHPUnit 10.5.64, 8.5'te çalışır (kanıtlandı). |
| 7 | ✅ | README: Requirements `^8.5` (tested 8.5.11, Windows + Linux/Docker), "Measured reference" 8.5.11 **çift platform** tablosu, "honest guide" oranı 15-25×. |
| 8 | ✅ KARAR | **Grapheme: KAPATILDI, emülasyon YOK.** İki kapı da kapalı: (a) `grapheme` eklentisi WAMP build'inde YÜKLENMİŞ DEĞİL (`grapheme_strsplit` yok; `grapheme_strlen/strpos` intl içinde ama `strsplit` ayrı eklenti); (b) **WAMP 8.5.11 build'inde `IntlBreakIterator::next()` son boundary'de `false` DÖNMÜYOR — sonsuz döngü** (guard'lı probe: 1000 iterasyonda cap; 8.2.4'teki build bug'ı 8.5'te de mevcut). Kendi segmentasyonumuzu yazmak = ICU'nun işini yeniden yapmak → yapılmaz. `Enumerable::wrap("...")` ve `Str::chars()` sözleşmesi **code-point** olarak KALIYOR (Arapça tashkeel'de görsel grapheme ≠ codepoint — README'de not). Üretici build'inde (resmi PHP, Linux, Docker) BreakIterator islevliyse bile 8.5'te ayrı `grapheme` eklentisi gerektirir → dependency politikasına uymaz. **1.1.0'da PHP 9 non-blocking çekirdeği ile birlikte yeniden açılabilir.** |

**F.9 riskleri (gerçekleşme):** 8.5 deprecation'ları: implicit nullable
(8.4'ten beri — temiz), `__sleep/__wakeup` (biz `__serialize` → temiz),
`SplObjectStorage::attach/contains/detach` (**YENİ, 8.5'te deprecat →
offset API'ye geçildi**), `ReflectionProperty::setAccessible` (**test
kalıntısı, temizlendi**), non-canonical cast / backtick / argsız
`get_class` (taramada 0). PHPStan 2.2, 8.5 syntax'ını (`#[\Override]`)
parse etti (analyse 0 ile kanıtlı).

**KARAR (kullanıcı, 2026-10-03): `php: ^8.5`.** 8.4'de değil. Gerekçe:

1. **Destek takvimi (php.net/supported-versions.php, 2026-10-03 itibarıyla):**
   - 8.2: security desteği **31 Dec 2026'da bitiyor** (2 ay) → EOL.
   - 8.3: aktif bitti (Dec 2025); security 31 Dec 2027.
   - 8.4: **aktif destek 31 Dec 2026'da bitiyor** (2 ay) → security 31 Dec 2028.
   - **8.5: aktif destek 31 Dec 2027 (18 ay) + security 31 Dec 2029 (3.5 yıl)** →
     en uzun kuyruk. 11 aydır stabil (Kasım 2025).
2. **Maliyet aynı:** BC-break'i v1.0.0 ÖNCESİ tek seferde ödüyoruz; 8.4'e
   geçip sonra 8.5'e geçmekten daha pahalı.
3. **async roadmap (F.10) 8.5 lehine:** PHP'nin non-blocking çekirdeği
   (PHP 9) 8.5 baz üzerine kurulacak → `^8.5` = daha az migrasyon yüzeyi.
   8.5'e özgü async'le uyumlu: persistent cURL share handles (fiber/IO-bound),
   closures in constant expressions (policy attribute'ları), `Closure::getCurrent()`,
   yeni JIT (IR framework, 8.4'ten beri).

**F.9 planı (adım adım, her adımda üçlü kapı):**

| Adım | İş | Not |
|---|---|---|
| 0 | **Kullanıcı: WAMP'e PHP 8.5 kur** (WAMP control panel). Kurunca `php -v` ile doğrulanır | Kullanıcı tarafı |
| 1 | `composer.json` → `"php": "^8.5"` | Trivial |
| 2 | **Dockerfile → `php:8.5-cli`** (F.5a'nın `php:8.2.4-cli`'i artık 8.2'yi taşıyor; 8.5 CLI image'ı intl+mbstring+grapheme içeriyor — ilk build'de doğrulanacak) + `.gitignore`/benchmark rapor adları (`bench-...-php-8-5-*`) | |
| 3 | **Implicit nullable taraması + düzeltme** (PHP 8.4 deprecation: `Type $x = null` → `?Type $x = null`). ÖNCE dry-run raporu (kurallar gereği), sonra uygulama + `php -l`. Bilinen adaylar: `HashSet::__construct(..., EqualityComparerInterface $comparer = null)` gibi | Küçük |
| 4 | **`#[\Override]` geçişi** (PHP 8.3+ attribute): önce sayım/dry-run (kaç metot), sonra toplu ekleme (callback-based). En değerli adım — override-ağır kod tabanında (SPL wrapper'lar, `Enumerable` motoru, Dictionary/HashTable) imza/isim hatasını compile-time'a taşır. 5.13 + F.7 `last()` kaybı dersleri | Orta |
| 5 | (Opsiyonel) `array_find`/`array_any`/`array_first`/`array_last` (8.4+) iç döngülere A/B benchmark — kabul edilirse `ArrayList::indexOf/contains` gibi sıcak yollara | Küçük |
| 6 | **Üçlü kapı 8.5'te + TAM benchmark matrisi yeniden** (çift platform; README "Measured reference" + Konu 3 matrisi 8.2.4'e bağlı → mutlak değerler güncellenir, göreli sıralama korunmalı — metodoloji 5.34). PHPStan 2.2 + PHPUnit 10.5'in 8.5 desteği bu kapıda kanıtlanır | En pahalı |
| 7 | README: Requirements (`^8.5`), "Measured reference" PHP sürümü notu, test sayıları | |
| 8 | (Yeni) **Grapheme kararı kapanır:** 8.5'te `grapheme_str_split` ayrı `grapheme` eklentisinde (intl'siz) → istenirse `Str::graphemes()` + `StringIterator` grapheme modu TEK fonksiyonluk temiz çözüm (emülasyon katmanı gerekmez). F.8'de ertelenen grapheme sorusu bu adımda yeniden açılabilir | Karar |

**F.9 riskleri (bilinçli):**
- WAMP 8.5 kurulumu kullanıcı tarafında; kurulum bitmeden F.9.1+ başlanmaz.
- 8.5 deprecation'ları: `__sleep/__wakeup` (biz `__serialize/__unserialize` → temiz),
  `null` array key (biz guard'lı → temiz), `get_class()` argsız (biz argsız
  çağrı yapıyor muyuz — tarama 4. adımda), implicit nullable (3. adım).
- PHPStan 2.2'nin 8.5 syntax'ını (`#[\Override]` v.s.) parse edememesi
  olası → gerekirse phpstan phar yükseltmesi (composer.json constraint'ı
  `^2.2` zaten esnek).

### F.11-pre — Dictionary yeni motor ("native array backing") + HashTable SİLİNDİ — KAPANDI (2026-10-07)

- **KARAR (kullanıcı, 2026-10-06/07):**
  1. Eski iki motor (Dictionary: chaining+free list; HashTable: open addressing
     + double hashing) **aynı işi yapıyordu** → tek sınıf kalır, isim
     **`Dictionary`** (.NET alışkanlığı; `Hashtable` legacy; `Dictionary`
     algoritma-agnostik, `HashTable` motor-detayı).
  2. `HashTable` **tamamen silindi** (class_alias bile bırakılmadı — 1.0 öncesi
     BC borcu yok).
  3. `Dictionary`'nin iç motoru **yeni mimari**ye geçti: "native array
     backing" — PHP native array'in kendisi asıl hashtable; sınıfın tablosu
     = `hash int → kısa zincir (native list)` haritası; öğe = **flat list
     `[key, value]`** ("k"/"v" anahtarlı dizi DEĞİL). Rehash/expand/
     load-factor/tombstone YOK (dış tablo PHP'nin C tarafı büyüme
     stratejisini kullanır; spike'siz).
- **Tetikleyici kanıt (workspace'de `pb_*` probe'ları):**
  - Eski motorlar native'e göre 15-35× gerideydi; farkın büyük kısmı
    **yapısal** (her op'ta PHP metot dispatch + hash çağrısı). Userland
    tavanı ~5-10× kabul edildi; hedef "değer önerisini koruyarak fiyatı
    düşürmek" (object/float/array key + comparer = native'in giremediği saha).
  - **`HashTable::removeByKey` KRİTİK BUG (silinmesi gerekçesi):** .NET
    tombstone'ı (`entry.key = null`) PHP'ye `$this->_buckets[$bn]["k"] =
    $this->_buckets;` olarak taşınmıştı; PHP array value-semantics → her
    collision-bitli kovada silme **tablonun TAM KOPYASINI** üretiyordu.
    Ölçüm: 100k int-key tablodan 1400 silme = **4.6 GB** (3.26 MB/silme);
    tam silme = OOM. `pb_ht_tombstone_probe.php`.
- **Benchmark (Windows, PHP 8.5.11, opcache_cli off, 7 tur+1 warmup, medyan,
  FAZ ISOLATION — her faz yalnızca kendi op'unu ölçer; `php playground.php bench`):**

  | İş (n=100k) | native | eski Dictionary | **yeni Dictionary** | oran (yeni/native) |
  |---|---|---|---|---|
  | int insert | 6.5 ms | 105.0 | **41.7** (416.7 ns/op) | 6.4× |
  | int lookup | 4.7 ms | 70.0 | **77.1** (770.7 ns/op) | 16.4× |
  | int remove | 5.1 ms | 64.7 | **43.9** (438.7 ns/op) | 8.5× |
  | str8 insert | 7.1 ms | 229.0 | **71.5** (714.6 ns/op) | 10.0× |
  | str8 lookup | 5.0 ms | 164.9 | **124.4** (1243.8 ns/op) | 25.0× |
  | object insert | — (native object key taşıyamaz) | ~226 (eski) | **60.7** (607.3 ns/op) | — |
  | object lookup | — | ~222 (eski) | **108.9** (1088.8 ns/op) | — |
  | küçük-N churn (n=50, ~100k op) | 5.1 ms | ~90 | **44.3** (443.5 ns/op) | 8.7× |
  | BELLEK 100k int-key (byte/öge) | 62.9 | 535.5 (eski) | **495.7** | 7.9× |

  - insert tarafı ~2.5-3.2× hızlandı; bellek 535→495.7 byte/öge
    (flat list düzeltmesi + free list yokluğu).
  - **Açık gözlem (mimari tartışma maddesi):** `DefaultEqualityComparer`
    (type-hash XOR + gettype çağrısı) sıcak yolda ~%30 maliyet taşıyor —
    int hızlı yolunda hash = `typeHash ^ value` (identity değil; 2 op +
    gettype + array lookup). Hafif comparer'lı playground kopyası insert'te
    36.1 ms (yeni Dictionary 41.7 ms) → **int hızlı yolunun `getHashCodeObject`
    içinde `is_int → value` (saf identity) olarak yeniden yazımı** 1.1.0
    adayı (hash uzayı değişir → yalnız pre-1.0 yapılabilirdi; 1.0'da
    değişmez).
- **Semantik (F.7 kararları aynen korundu, değişim YOK):** null key ATAR
  (D3); duplicate ATAR (D2, argumentName 'key'); `offsetSet` = OVERWRITE;
  `offsetGet` yoksa `GekCollectionsException` ('Key not found.'), null offset
  ATAR; `removeByKey` null ATAR; `tryAddKeyValue` = null guard + containsKey
  (try/catch YOK). Null VALUE serbest.
- **Gezinti:** `DictionaryIterator` 3 mod (Normal/OnlyKeys/OnlyValues);
  bucket sırasıyla İLERİ (native array'in insertion sırası); tekil hash'lerde
  eski insertion-order birebir; zincir içi sıra daima insertion order.
  Sıra sözleşme DEĞİL (içerik eşitliği sözleşmedir; F.5b deseni).
- **Kodu silinenler:** `src/HashTable.php`, `src/Iterators/HashTableIterator.php`,
  `src/Utils/DictionaryInsertionBehavior.php`, `src/Utils/NullRef.php`,
  `tests/Collections/HashTableTest.php` (19 test).
- **Kanıt (üçlü kapı, 2026-10-07):** analyse 0 hata (level 6, phpVersion
  80500'ye güncellendi — F.9'da kaçan tek satır) + flow 22/22 + **phpunit
  544 test / 18.464 assertion, 0 hata, 0 deprecation**.
- **Dokümantasyon:** README güncellendi (HashTable satırları silindi,
  benchmark tablosu yeni motorla, "honest guide" güncellendi).
- **Kalan:** ~~Linux (Docker) benchmark değerleri TBD~~ → **TAM (2026-10-10,
  F.11-pre.6):** README tablosuna işlendi (aşağıda).

### F.11-pre.2 — identity hash hızlı yolları + offsetGet "yoksa null" — KAPANDI (2026-10-07)

İki kullanıcı kararı, tek commit:

- **Karar 1 — `DefaultEqualityComparer` identity hızlı yolları:**
  `getHashCodeObject`'in başına `is_int → return $obj` ve
  `is_object → return spl_object_id($obj)` eklendi (eski yol: `gettype()` +
  tip-hash tablo bakımı + XOR + maske — sıcak yolda ~%30-50 maliyet;
  benchmark kanıtı F.11-pre bölümündeki Dictionary vs TestHashTable
  karşılaştırması). Hash uzayı DEĞİŞTİ (bilincli, pre-1.0): int ve object
  anahtarlarda bucket indeksi artık saf identity. Doğruluk etkilenmez
  (equalsObjects `===`; çakışma zincirde çözülmeye devam ediyor).
  Yan etki 1: `HashSet`'in "sözleşme değil" iteration key'leri int/object
  öğelerde değişti (README'de belgeli). Yan etki 2 (bulundu + düzeltildi):
  `StringEqualityComparer::getHashCodeObject`'in non-string kolu inline
  kopya ifadedi (`getIntHashCode($obj,true) & mask`) — identity yolları
  eklendiğinde bu kolu 42 → `typeHash^42` üretip Default ile tutarsızlaştırdı
  (`ComparerTest::testStringEqNonStringDelegates` yakaladı);
  `EqualityComparer::Default()->getHashCodeObject($obj)` delegasyonuna
  çevrildi (tek kaynak — tekrar asla kaymaz).
  Benchmark etkisi (Windows, n=100k, medyan): int insert 41.7→**30.4**,
  int lookup 77.1→**51.0**, int remove 43.9→**30.7**, object insert 60.7→
  **37.4**, object lookup 108.9→**65.1**, küçük-N churn 44.3→**31.1** ms.
  (str8 değerleri ölçüm gürültüsü içinde: 71.5→79.7 / 124.4→130.4 —
  identity yolu string'i etkileyemez; 7 tur medyanı arası varyans.)
- **Karar 2 — `Dictionary::offsetGet` "YOKSA NULL":** .NET
  `KeyNotFoundException` atma davranışı KALDIRILDI; `$d['yok']` artık `null`
  döner (PHP native array ruhu; native'ten tek fark = uyarı yok). Null
  offset de `null` (asla atmaz). Varlık ayrımı: `isset` / `containsKey` /
  `tryGetValue` (null value ile "yok" ayrımı yalnız bunlarda). Test:
  `testOffsetGetMissingThrows` → `testOffsetGetMissingReturnsNull` +
  `testOffsetGetNullValueVsMissing` (null-value vs missing ayrımı).
- **Kanıt (üçlü kapı):** phpunit **545 test / 18.475 assertion**, 0 deprecation;
  analyse 0; flow 22/22. README güncellendi (hash tablosu + exception
  örneği).

### F.11-pre.3 — Dictionary "ikili katman" motoru (kullanıcı algoritması) — KAPANDI (2026-10-07)

**Kullanıcı algoritması:** proje kökünde `algoTest.php` (`SimpleDictionary`,
saf PHP, kütüphane bileşensiz). Çekirdek fikir: **çakışma olmayan yol SIFIR
ek katman** — `data[hash] = [key, value]` doğrudan; çakışmada ikinci
katman (`conflitData`) devreye girer. F.11-pre.2'den kalma motorumda zincir
dizisi **her zaman** vardı (`_buckets[hash] = [[k,v]]`) — her insert/
overwrite'te gereksiz iç dizi başlığı + kopya bedeli.

**Doğrulama (port öncesi):** 4 düzeltme (noktalı virgül; overwrite kolunda
eksik `return` — sessiz double-insert; indeksli for→foreach; ctor'a
`?callable $hashFn` — collision katmanına ulaşmak için zayıf hash
enjeksiyonu). `workspace/algo_diff_test.php` **farklı test**: bağımsız
referans (native array) karşısında 60k + 30k zayıf-hash rastgele operasyon
(int/str/object/float/bool/array anahtarlar) + 15 kenar vakası → **0 hata**.

**Port (kütüphane kurallarına):** D2 (addKeyValue duplicate **atar**;
offsetSet overwrite — taslaktaki tek yol ikiye bölündü), D3 (null key
`GekInvalidArgumentException`; containsKey/offsetExists(null)=false;
offsetGet(null)=null), `ChainSentinel` **static singleton** (taslaktaki
instance `ConflitPlaceHolder`'ın yerine — küçük-N churn bedeli), comparer =
`DefaultEqualityComparer` (taslaktaki `EqualHelper` port edilmedi —
EquatableInterface + resource dağıtımı + identity yolları orada).

**Karne (`workspace/algo_bench.php`, F.11-pre.2 sonrasına karşı, n=100k
medyan):**

| İş | F.11-pre.2 motoru | **ikili katman** |
|---|---|---|
| int insert | 30.4 | **26.6** |
| int lookup | 51.0 | **44.9** |
| int remove | 30.7 | **27.4** |
| str8 insert | 71.5 | **62.1** (F.11-pre.4 ile **43.3**) |
| str8 lookup | 112.8 | **112.8** (F.11-pre.4 ile **72.9**) |
| str8 remove | 69.0 | **63.1** (F.11-pre.4 ile **44.2**) |
| bellek (byte/öge) | 495.7 | **279.9** (native 62.9) |

**Test:** `tests/Regression/DictionaryCollisionRegressionTest` (YENİ, 8
test) — zayıf hash enjeksiyonu (custom comparer, kütüphanenin resmi yolu)
ile collision katmanı en sert koşulda: %100 çakışma (500 öge tek bucket,
tam insert/lookup/remove), 100 bucket × 10 öge, `settleChain` tek-öge
geri-düşümü, iterator/toArray/toList katman kapsamı. crc32-çifti normal
hash 100k'da 0 çakışma ürettiği için normal testler bu katmanı ASLA
tetikleyemezdi — bu test dosyası katmanın tek gerçek muhafızı.

**Kanıt (üçlü kapı):** phpunit 553/19.757, analyse 0, flow 22/22.
Commit `a3061e2`.

### F.11-pre.4 — string hızlı yolu + float string temsil hash — KAPANDI (2026-10-07)

- **string SICAK YOLU:** `DefaultEqualityComparer::getHashCodeObject` →
  `is_string` dalı artık **direkt** `strGetIntHashCode & mask`. Eski yol
  (`getIntHashCode(obj, true)`) strGetIntHashCode + `gettype()` + typeHash
  tablo bakımı + XOR + maske = **346.3 ns/op**'ti; yeni yol **114.8**
  (mikro-ölçüm `workspace/pb_hash_micro.php`, 200k str8). `gettype`/typeHash
  string'ler için SABIT bir XOR idi — distinctness etkilemez (1000 aynı
  önekli anahtar → 1000 farklı hash; regresyon testleri yeşil), çıkarılabilir.
- **float:** `HashCodeHelper::getIntHashCode` float kolu **bit-pattern
  (pack/unpack) yerine string temsil + crc-cifti** (algoritma deseniyle
  aynı yol). PHP 7.1+ float-to-string **round-trip GARANTİLİ** (kısayol
  temsil): farklı double → farklı string → farklı hash (tutarlılık korunur;
  1000 float distinct hash regresyonu yeşil). Yan fayda: `unpack` + ölü
  `Enumerable::wrap->aggregate` kolu (64-bit'te `count()` hep 1 → asla
  çalışmazdı) silindi. `-0.0`/`0.0`: ikisi de `"0"` → aynı hash (=== ile
  eşit — deneyle kanıtlandı; eski yol da tutarlıydı ama bu yol daha ucuz).
- **Karne (n=100k medyan, F.11-pre.3'e karşı):** str8 insert 62.1→**43.3**,
  str8 lookup 112.8→**72.9**, str8 remove 63.1→**44.2**. int/object:
  değişim yok (identity yollar aynı). Bellek değişmedi (279.9 byte/öge).
- **Kanıt (üçlü kapı):** phpunit 553/19.757, analyse 0, flow 22/22.
  Commit `7cc1a13`. README güncellendi (benchmark tablosu + float hash
  satırı + honest guide oranı + test sayıları).

**Kalan (F.11 ailesi):**
- ~~**HashSet motoru** (kullanıcı kararı bekleniyor, 2026-10-07)~~ →
  **KAPANDI (F.11-pre.5, 2026-10-10):** karar = (b) ikili katman;
  detay aşağıda.
- ~~Linux (Docker) benchmark TBD — README tablosu~~ → **KAPANDI (F.11-pre.6,
  2026-10-10)**: üçlü kapı Linux'ta yeşil + README tabloları TBD'den çıktı.

### F.11-pre.6 — Linux (Docker) benchmark + üçlü kapı (F.11-pre.5 motoru) — KAPANDI (2026-10-10)

**Kanal (workspace `f11_linux_gate.sh`):** ro mount'lu `/src` + workspace
mount'lu betik. Composer image'da YOK → betik içinde `getcomposer.org`
installer ile kuruldu + `/app`'e kopyalanıp `composer install` (ro mount'a
yazılamaz — `cp -r /src /app`; `.dockerignore` vendor'ı dışarı attığı için
host vendor ASLA kullanılmaz, taze kurulur). Ders: PowerShell `bash -lc
"..."` quoting'i güvenilmez (backtick/parens yutma) → her zaman **betik
dosyası + LF** (CRLF bash'i patlatır — `f11_lf_fix.php` ile LF'ye çevir;
hata defteri 5'in PowerShell kolu).

**Sonuç (Linux, Docker `php:8.5-cli`, ICU 76.1, opcache_cli off, n=100k,
medyan):**
- Üçlü kapı YEŞİL: analyse 0 + flow 22/22 + **553/19757** (F.11-pre.5
  motoru Linux'ta da düz).
- Dict (med ms): int insert/lookup/remove = 11.6/13.3/11.4 (native
  2.9/2.6/2.6 → oran 4.4-5.1×); str8 = 22.7/25.0/26.5 (native
  5.1/2.9/3.1 → oran 4.4-8.9×).
- Set (F.11-pre.5 motoru, med ms): int add/contains/remove = 9.4/10.8/9.7
  (native 2.9/2.6/2.5 → oran 3.3-4.3×); str8 = 24.2/25.2/22.9 (native
  5.6/3.3/3.4 → oran 4.3-7.6×).
- **Göreli sıralama iki platformda AYNI** (native ≫ HashSet ≈ Dictionary;
  mutlak oranlar Linux'ta biraz daralıyor — platform farkı, karar
  değişmiyor: int/string anahtar + performans = native array).
- README: "Measured reference" tabloları TBD'den çıktı (iki tablo);
  "honest guide" oranı 4.5-14× → **3-15×** (Linux'ta dar alan).

**Kalan:** YALNIZCA YAYIN (v1.0.0 tag + GitHub push + Packagist).

### F.11-pre.5 — HashSet iki-katman motor + in-place silme — KAPANDI (2026-10-10, commit `98f6918`)

**Karar süreci (kullanıcı + ajan):**
1. `algoTest.php`'de kullanıcı `SimpleDictionaryV2` yazdı (tek tablo;
   çakışma slotu `ConflitData` nesnesi; static prototype + `clone` ile
   `create()`). V1 vs V2 A/B (workspace `f11_v1v2_compare.php`;
   doğruluk kapısı: 5 anahtar tipi × karışık op, bağımsız sade-liste
   referansına karşı — iki sınıf BİREBİR çıktı):
   - Sıcak yol (n=100k): EŞİT (21-40 ms aralığı, gürültü içinde).
   - Bellek: BİREBİR (int 251.7 / str8 293.6 byte/öge).
   - Çakışma insert: V1 ~%18 ÖNDE (V2 promosyon bedeli).
   - Çakışma remove: V2 ~1.75-1.9× ÖNDE (V1 `$tempArr` kopya +
     `array_values`; V2 yerinde mutasyon).
2. **Kullanıcı sorusu:** `create()`/clone yerine `new` → FARK YOK
   (prototype boş nesne; `clone` ≈ `new`). Bedel nesne oluşturmada değil,
   zincir erişimindeki property hop'larda.
3. **Kullanıcı kararı:** V1 tarafında + "remove'daki `tempArr`
   kısmını kullanmayıp ana array üzerinden işlem yaparsak remove da
   V2'den hızlı olur" + "HashSet'e v1 algoritmasını uygulayabilirsin".
4. **Uygulama + ölçüm:** V1 taslağına in-place silme (referans mutasyon)
   → remove **12.2 → 7.0 ms** (V2 7.0 ile birebir; kullanıcı haklıydı).
   Aynı düzeltme kütüphane `Dictionary`'ye de taşındı
   (`removeByKey` + `removeAndOutValue`: `$chain = &$this->_chains[$hash]`).

**HashSet portu (kütüphane):**
- Eski motor SİLİNDİ: `_buckets`/`_entries` (free list + prime resize +
  bagli kova zincirleri), `resize`/`trimExcess`/`initialize`/
  `ShrinkThreshold`/`StartOfFreeList`/`_freeList`/`_freeCount`/`_version`.
- Yeni: `_data[$hash] = TValue | ChainSentinel` + `_chains[$hash] =
  list<TValue>` + `settleChain` (Dictionary deseni birebir; öğe
  `value`). `count()` = `$_count` (free-list düzeltmesi kalktı).
- **BULUNAN BUG (test yakaladı):** `StressAndEdgeCaseTest::testLargeNumbers`
  — `crc32(strrev($s)) << 32` üstyarı → negatif hash; PHP native array
  NEGATİF int anahtarını `|value|`'ye normalize eder → `-PHP_INT_MAX`
  ve `PHP_INT_MAX` aynı slot → **PHP_INT_MAX'ın kendisiyle hash çakışması**
  (slot'ı kapıyor, değer zincirde aranmaz) → 10k `PHP_INT_MAX` eklemede
  1 öge KAYBI (count 9999). Düzeltme: `hashKey()` = sign bit temizliği
  (`< 0 ? $hash & 0x7FFFFFFFFFFFFFFF : $hash`) — eski motorun
  `getBucketRef` kuralı; sonuç [0, PHP_INT_MAX] (native anahtar olarak
  güvenli), eşit hash → eşit anahtar (sözleşme korunur), normalizasyon
  çakışmaları zincirde çözülür. **DERS:** native array'i asıl tablo
  yapan motorlarda hash→anahtar haritası tek yönlü olmak zorunda.
- **Set operasyonları değer-tabanlı yeniden yazıldı** (BitHelper
  slot-mark mekanizması entries-indeksli motorun kalıntısı idi — yeni
  motorda "slot indeksi" tanımı yok):
  - `symmetricExceptWithIterable`: `addIfNotPresent` + `both[]` listesi
    (var olan → sil; eklenen → kal — .NET `SymmetricExceptWith`
    semantiği `(A∪B)\(A∩B)`).
  - `intersectWithIterable`: keep-set (aynı comparer) + tek geçiş filtre.
  - `checkUniqueAndUnfoundElements`: `findItemIndex` artık HASH
    döndürüyor (eski: entries-indeksi) → aynı hash'i paylaşan FARKLI
    değerler aynı indeksi paylaşırdı → **iki kademe**: hash +
    `equalsObjects` (zayıf-hash comparer'da tek bucket'ta 100k değer
    olurdu).
  - `intersectWithHashSetWithSameComparer`/`removeWhere`:
    `array_keys` snapshot iterasyonu (foreach sırasında `_data`
    mutate edilmez — `settleChain` yerinde unset yapabilir).
- **Kapasite kavramı kalktı** (resize/trimExcess yok); ctor `$capacity`
  bilgi amaçlı (negatif atar — sözleşme aynen). `ensureCapacity(int): int`
  bilgi amaçlı dolu sayı döndürür (BC: imza aynen).
- `constructFrom` = 3 dizi ataması (COW). `tryGetValue` doğrudan tablo
  okuması. `createIterator` = generator (hash → öğe; anahtar contract
  DEĞİL — README notu aynen geçerli). `addIfNotPresent(mixed, &int): bool`
  imzası KALDI (internal; `&location` = hash, contract değil).
- `HashSetIterator` DOKUNULMADI (createIterator'ı sarar; `tempIterator`
  `?Iterator` — `\Generator`'a uyumlu).

**Kararname (Windows, PHP 8.5.11, opcache_cli off, n=100k, med ms;
workspace `f11_set_old_new_bench.php` + `tools/benchmark.php --scenario=set`):**

| İş | eski HashSet | **yeni HashSet** | native array |
|---|---|---|---|
| int add | 77.0 | **16.4** (bench suite: 21.0) | 5.0 |
| int contains | 35.3 | **17.6** (22.3) | 5.4 |
| int remove | 39.8 | **16.0** (21.3) | 5.0 |
| str8 add | 131.8 | **36.4** (35.6) | 6.4 |
| str8 contains | 77.5 | **35.1** (36.6) | 5.5 |
| str8 remove | 81.2 | **33.3** (36.0) | 5.7 |
| bellek int (byte/öge) | 545.3 | **41.9** | — |
| bellek str8 (byte/öge) | 545.3 | **62.9** | — |
| churn (n=50, 100k op) | 41.1 | **17.7** | — |

(Hızlanma: int 2.0-4.7×, str8 2.2-3.6×, bellek 8.7-13×. `tools/benchmark.php`
değerleri kendi workload'unda (sequential, anti-DCE) — metodoloji 5.34.)

**Kanıt (üçlü kapı):** analyse 0 + flow 22/22 + **553/19757**, 0 hata.

**README:** "The collections" tablosu `HashSet` Base → "Native array +
chaining"; "Measured reference"'e HashSet tablosu eklendi (Windows;
Linux değerleri F.11-pre.6'da dolduruldu).

**Geçici dosyalar (workspace, görev bitti — silinebilir):**
`f11_v1v2_compare.php`, `f11_mem_probe.php`, `f11_set_old_new_bench.php`,
`f11_set_mem_probe.php`, `f11_fix_hsold*.php`, `hs_old/`,
`algoTest.before-v2-new.php`, `f11_commit_msg.txt`, `hs_test.txt`.
Proje kökü `algoTest.php` (kullanıcı müsvetteleri) — akıbeti yayında
karar verilecek (gitignore'a eklenebilir, `playground.php` deseni).

### F.10 — `asParallel`/async — 1.1.0 TASARIM TASLAĞI (kod YOK)

**KARAR (kullanıcı, 2026-10-03): `asParallel` v1.0.0'a GİRMEZ, 1.1.0'a kalır.**
Bu bölüm yalnızca tasarım taslağıdır; kod F.9 sonrası (1.1.0'da) yazılır.

**PHP gerçeği (dürüst fotoğraf):** PHP 8.4 **VE** 8.5'te çekirdekte
thread/parallel/async YOK. `.NET asParallel`'ın PHP karşılığı sürümle değil
stratejiyle gelir:

| Strateji | Ne sağlar | PHP'de | Windows |
|---|---|---|---|
| Fibers (8.1+) | *Concurrency* (tek çekirdek, kooperatif) — IO-bound | Çekirdek var; 8.3'te `getScheduled/getCurrent` | ✅ |
| Process pool (`pcntl_fork`) | *CPU parallel* — gerçek asParallel | PECL, Unix-only | ❌ (fork YOK) |
| Çekirdek thread/async | asParallel gerçek karşılığı | **PHP 9 roadmap'inde** | — |

**Tasarım iskeleti (1.1.0 adayı — şimdi dondurulmaz, yalnızca not):**
- `EnumerableInterface::asParallel(): ParallelEnumerableInterface`
  (aynı terminal metotları: toArray/first/count/sum/orderBy...).
- `ParallelEnumerableInterface` + `ParallelStrategy` enum:
  `Fiber` (IO-bound, her platform) / `Process` (CPU-bound, Unix-only) /
  `Auto` (platform + iş yüküne göre seç; Windows+CPU-bound → `NotSupportedException`
  ile DÜRÜST geri bildirim: "CPU-parallel requires fork (Unix) or a
  multi-process runtime; see docs").
- Sınır: paralelleştirme yalnızca **terminal** aşamasında (where/select
  zinciri lazy kalmaya devam; paralel bölüm terminal taraması).
- `.NET sadakati notu:** .NET `AsParallel` da CPU-bound iş için
  ThreadPool'ü kullanır; IO'da concurrency, CPU'da parallel. PHP'de bu
  ayrım runtime'a (fiber/fork/çekirdek) düşer — README'ye dürüst rehber
  (F.5c.5 performans rehberi deseniyle).

**F.9 ile bağlantı:** F.9'un 8.5 seçimi, 1.1.0'daki fiber scheduler +
PHP 9 non-blocking çekirdeğine en yakın zemini kurar.

### F.5c — README öncesi öncelikli 5 konu

Kullanıcının belirlediği öncelikler; F.5 (README) BAŞLAMADAN önce ele alınacak.

**Konu 2 (benchmark genişletme) — VERİ TOPLANDI (2026-10-02, Windows + Linux):**
`tools/benchmark.php` 7 senaryoya genişletildi: `queue`, `stack`, `dict`, `set`,
`list`, `contains`, `hash`. Metotoloji kuralları 5.34'te; yeni kurallar:
- İki mod: `sequential` (tek turda fazlar sırayla — build → probe → delete)
  ve `independent` (her faz taze koleksiyon). Phase'lere `runs` callable'ı
  eklendi (n'ye bağımlı adım sayısı; `contains` senaryosunda K=10 tarama).
- **KOD TUZAĞI (bulundu, düzeltildi):** `runPhase($coll, ...)` değer-olarak
  alıyordu → PHP array (COW) workload'larında build fazının sonucu sonraki
  fazlara TAŞINMADI (native array'ler bos dizide ölçülüyordu; in_array
  n=100k'da 1ms gelmesi bunu ele verdi). Düzeltme: `runPhase(&$coll, ...)`
  referans + tüm array closure'ları `array &$a` parametreli (18 closure).
- **KOD TUZAĞI (Docker):** PHP CLI default `memory_limit=128M` → dict/set
  n=100k `Dictionary::resize`'de memory exhausted (Dictionary.php:637).
  Düzeltme: docker run'a `-d memory_limit=1G`.
- **Windows'ta opcache_cli kapalı; Docker'da da kapalı** (iki platform aynı
  koşullar — karar 5.34b gereği göreli sıralamaya göre verilir).

**Sonuçlar (medyan, n=100.000; list n=5.000; 7 tur + 1 warmup; crc32
GEÇİŞİNDEN ÖNCE alınmıştır — string hash değerleri (Dictionary str8
277.7/236.3/220.7 vb.) sonraki commit'te crc32'ye geçişle ~%35-50 düştü;
güncel değerler Konu 3 matrisindeki "Benchmark verileriyle destek"
bloğundadır):**

| İş yükü (med ms) | Windows — Dictionary | Windows — HashTable | Windows — native array | Linux — Dictionary | Linux — HashTable | Linux — native array |
|---|---|---|---|---|---|---|
| int insert (n) | 98.7 | 112.2 | **5.8** | 60.2 | 64.0 | **2.9** |
| int lookup (n) | 71.9 | 58.1 | **6.1** | 34.6 | 34.5 | **2.6** |
| int remove (n) | 64.3 | 69.1 | **5.8** | 31.1 | 39.4 | **2.6** |
| str8 insert (n) | 277.7 | — | **8.0** | 196.2 | — | **5.5** |
| str8 lookup (n) | 236.3 | — | **6.8** | 150.5 | — | **2.8** |

Set (HashSet vs native, n=100k, med ms, Windows): int add/contains/remove
= 112.6/66.7/68.5 (HashSet) vs **6.2/6.6/6.3** (native); str8 =
265.0/216.8/228.3 vs **8.5/7.6/7.6**. Linux aynı sıralamada (~2.9-7.0
native vs 39-173 HashSet).

List (n=5.000, med ms, Windows — sequential: build → O(n) fazları dolu
listede):

| Faz | ArrayList | native array | LinkedList |
|---|---|---|---|
| build (append n) | 0.39 | 0.26 | 13.58 |
| insertHead | 84.2 | **73.8** | 13.27 |
| contains (tam tarama) | 536.6 | **8.5** | 1465.3 |
| removeHead | 81.9 | **81.4** | **11.5** |

Not: `array_unshift`/`array_splice(0,1)` C tarafında O(n) bellek
kaydırması — ArrayList'le aynı büyüklük sınıfında; PHP native
`in_array` C tarafında O(n) tarama — ArrayList `containsItem` (PHP
closure tabanlı `equalsObjects`) 60× yavaş.

Contains (n=100k dolu, K=10 tam tarama, med ms, Windows):
`Dictionary containsValue` = 111.9 (O(n) PHP taraması); `HashSet contains`
= **0.010** (O(1)); `ArrayList containsItem` = 42.8 (O(n) PHP);
`ArrayList containsItem + case-insens comparer` = 105.7 (O(n) + closure
strcmp); `in_array strict` = **0.660** (O(n) C — en hızlı linear tarama).

Hash (n=100.000, med ms, Windows — konu 4 verisi):
`getHashCodeObject`: int **22.7**, float 36.6, object 35.0, string str8
**125.4** (unpack("q*")+pad; ham `HashCodeHelper::getIntHashCode` 121.3 —
fark yalnız `getHashCodeObject` sarfı ≈ %3). Linux: int 9.8, float 16.6,
object 17.0, str8 70.5. **Çarpışma profili (63-bit maske, n=100k): int/
str8/float/object hepsinde 100.000 farklı hash, max zincir 1** (iki
platformda da) — 31-bit maske altındaki "tek zincir" durumu GİTTİ (regresyon
testi: `HashCollisionRegressionTest`, 4 test).

**Konu 5'e giren karar verisi:** native PHP array, int ve string anahtarlı
insert/lookup/remove'da Dictionary/HashTable'ın **12-35×** önünde (Windows
göreli sıralama; Linux'ta aynı sırada, oran ~11-25×). Dictionary/HashTable
üstünlüğü yalnız: object/float anahtar, custom comparer,
`containsValue(?comparer)`, KVP `toArray` seması, `tryGetValue`/
`removeAndOutValue` API. → Konu 5 kararı (Kullanıcıya) §4 F.5c.5'te.

2. **Versiyonlama.** KAPANDI, **KARAR (kullanıcı, 2026-10-02): ilk sürüm
   `1.0.0` + semver.** Gerekçe: kütüphane hiç yayınlanmadı (dış tüketici
   yok) AMA API yüzeyi bilinçli olarak donduruldu (F.1→F.5b kararları
   tamamı kullanıcı onaylı) + sözleşme testleri var (ApiContractRegression,
   ToArrayContract, FlowProbes 22 akış). `0.x` ("her şey kırılabilir")
   dürüst beyan DEĞİL, çünkü API kararlı. Politikası:
   - **MAJOR:** uyumsuz API değişikliği (metot imzası değişimi/silinmesi,
     arayüz/sözleşme değişimi — ör. `toArray` KVP seması).
   - **MINOR:** geriye uyumlu ekleme (yeni sınıf/metot — ör. `SortedSet`;
     Red-Black altyapısı Utils'ta hazır: SortedSetNode/TreeRotation/
     NodeColor).
   - **PATCH:** bug düzeltmesi, dokümantasyon, performans (davranış
     değişikliği yok).
   - **Bilinçli istisna (dürüst not):** hash tabanlı iterator anahtarları
     sözleşme DEĞİLDIR — `HashSet::getIterator` anahtar olarak hash kodu
     üretir (`foreach ($set as $h => $v)`); `strGetIntHashCode` crc32'ye
     bu oturumda geçildi. Minor'da değişebilir.
   - **Tag:** `v1.0.0` formatı (v önefli), ANNOTATE tag. Tag ZAMANI: F.5'te
     (README + sürüm beyanı hazır commit'e düşer) — şimdi değil.
   - **`composer.json`'a `version` alanı YAZILMAZ** (Packagist git tag'leri
     türetir; elle alan yanlış sürüm gösterir). Tüketici:
     `composer require gek/collections:^1.0`.
   - Bu madde F.5'te README'ye "Versioning / SemVer" bölümü olarak girer.
2. **Benchmark genişletme.** KAPANDI (2026-10-02) — sonuçlar yukarıdaki
   "Konu 2 ... VERİ TOPLANDI" bloğunda (dict/set/list/contains/hash senaryoları,
   Windows + Linux çift platform, 7 tur + 1 warmup, medyan).
3. **BigO notasyon gösterimi.** KAPANDI (2026-10-02, kod teyidi tamam).
   **TAM MATRİS** (kod okumasından teyit edildi; F.5'te README'ye "Performance
   / Complexity" bölümü olarak yazılacak):

   **ArrayList** (PHP array tabanlı):
   | Metot | BigO | Not |
   |---|---|---|
   | add | O(1) amortized | PHP array otomatik genişler |
   | addRange | O(m) | array_splice tek blok |
   | insert | O(n) | array_splice kaydırma |
   | insertRange | O(n+m) | |
   | removeAt / remove | O(n) | lineer arama + splice |
   | removeRange | O(n) | splice |
   | removeAll | O(n) | tek geçiş + yeniden atama |
   | indexOf | O(n) | lineer + equalsObjects |
   | contains / containsItem | O(n) | indexOf tabanlı |
   | offsetGet / offsetSet | O(1) | |
   | toArray | O(n) | |
   | clear | O(1) | |

   **FixedArrayList** (SplFixedArray tabanlı):
   | Metot | BigO | Not |
   |---|---|---|
   | add | O(1) amortized | ensureCapacity (2x büyütme) |
   | insert | O(n) | floatRight (bellek kaydırma) |
   | insertRange | O(n+m) | |
   | removeAt | O(n) | floatLeft |
   | indexOf | O(n) | array_search (strict, C) |
   | contains | O(n) | |
   | offsetGet | O(1) | |

   **LinkedList**:
   | Metot | BigO | Not |
   |---|---|---|
   | addLast / addFirst | O(1) | |
   | addAfter / addBefore | O(1) | node referanslı |
   | removeFirst / removeLast / removeNode | O(1) | |
   | find / contains | O(n) | lineer tarama |
   | toArray | O(n) | |
   | reverse | O(n) | |
   | sortKey | O(n log n) | SortIterator (usort) |

   **Stack** (array tabanlı):
   | Metot | BigO | Not |
   |---|---|---|
   | push | O(1) | |
   | pop | O(1) | array_pop (son eleman) |
   | peek | O(1) | |
   | contains | O(n) | lineer |
   | remove | O(n) | lineer arama + reindex |
   | toArray | O(n) | |

   **Queue** (SPL tabanlı):
   | Metot | BigO | Not |
   |---|---|---|
   | enqueue / push | O(1) | |
   | dequeue | O(1) | SPL internal (F.5a: eski array O(n) idi) |
   | peek | O(1) | |
   | clear | O(n) | n dequeue |
   | toArray | O(n) | |

   **Dictionary** (chaining + free list):
   | Metot | BigO | Not |
   |---|---|---|
   | addKeyValue / tryAddKeyValue | O(1) amortized | collision threshold 100 tetikli resize |
   | containsKey | O(1) amortized | |
   | removeByKey | O(1) amortized | free list |
   | containsValue | **O(n)** | entries taraması (comparer destekli) |
   | tryGetValue | O(1) amortized | |
   | iteration | O(n) | ekleme sırası |
   | resize | O(n) | |
   | toArray | O(n) | KVP seması |
   | clear | O(n) | array_fill |

   **HashTable** (open addressing + double hashing):
   | Metot | BigO | Not |
   |---|---|---|
   | addKeyValue | O(1) amortized | load 0.72 |
   | containsKey | O(1) amortized | |
   | removeByKey | O(1) amortized | tombstone |
   | containsValue | **O(bucketCount)** | dolu girişten BAĞIMSIZ (boş kovalar da taranır) |
   | iteration | **O(bucketCount)** | fiziksel kova sırası (ters) |
   | expand / rehash | O(bucketCount) | |
   | clear | O(bucketCount) | array_fill |
   | toArray | O(bucketCount) | |

   **HashSet** (chaining benzeri + free list):
   | Metot | BigO | Not |
   |---|---|---|
   | add / addSet | O(1) amortized | |
   | contains | O(1) amortized | |
   | remove | O(1) amortized | free list |
   | addRange | O(m) amortized | |
   | unionWith | O(m) | |
   | exceptWith | O(m) | |
   | intersectWith | O(m) (HashSet aynı comparer) / O(n+m) (iterable) | |
   | isSubsetOf | O(n) (HashSet aynı comparer) | |
   | overlaps | O(m) | |
   | toArray | O(n) | |
   | clear | O(n) | |

   **ObjectStorageSet** (SplObjectStorage tabanlı):
   | Metot | BigO | Not |
   |---|---|---|
   | add / contains / remove | O(1) | SPL internal |
   | unionWith / exceptWith | O(m) | |
   | count | O(1) | |

   **Enumerable (LINQ) zincirleri** (lazy):
   | Metot | BigO | Not |
   |---|---|---|
   | where / select / skip / take / ofType | O(k) lazy | k = üretilen eleman |
   | first / last / single / any / all | O(k) | erken çıkış (ilk eşleşmede durur) |
   | count | O(n) | tam tarama (Countable hızlı yolu O(1)) |
   | sum / average / min / max | O(n) | |
   | orderBy / orderByDescending | **O(n log n)** | SortIterator (usort/uasort) |
   | distinct | O(n) amortized | HashSet tabanlı |
   | groupBy | O(n) | Lookup tabanlı |
   | toDictionary / toHashSet | O(n) | |
   | join | O(n+m) amortized | Lookup |
   | union / intersect / except | O(n+m) | |
   | zip | O(k) | en kısa iterable'de durur |
   | selectMany | O(k) | |
   | chunk | O(k) | |
   | reverse | O(n) | tam tarama (buffer) |
   | cache | O(n) | bir kez tam tarama, sonra O(1) |

   **Benchmark verileriyle destek (n=100k, med ms, Windows, crc32 sonrası):**
   - Dictionary int: insert 102.7, lookup 72.2, remove 60.8
   - Dictionary str8: insert **179.6** (önceki 277.7), lookup **131.1** (önceki 236.3), remove **120.5** (önceki 220.7)
   - HashTable int: insert 108.9, lookup 59.4, remove 71.9
   - HashSet int: add 112.6, contains 66.7, remove 68.5
   - ArrayList (n=5k): append 0.39, insertHead 84.2, contains 536.6, removeHead 81.9
   - LinkedList (n=5k): append 13.6, insertHead 13.3, contains 1465.3, removeHead 11.5
   - native array (n=5k): append 0.26, insertHead 73.8, contains **8.5**, removeHead 81.4
   - native array (n=100k): insert 5.8, lookup 6.0, remove 5.8 — Dictionary int
     insert'in ~18×, str8 insert'in ~23× önünde (crc32 sonrası; crc32 önce
     oranlar 12-35× aralığındaydı)
4. **HashCode üretimi ve performansı.** KAPANDI (2026-10-02). Bulgular:
   - **KRİTİK BUG + DÜZELTME:** `DefaultEqualityComparer::getHashCodeObject`
     31-bit maske (`0x7FFFFFFF`) kırpıyordu (sınıfın kendi `hashMask`
     alanı kullanılmıyordu; altında 63-bit yorum satırı duruyordu). 8-16
     karakterlik aynı-önekli string/float anahtar setleri TEK hash'e
     düşüyordu → Dictionary/HashSet/Lookup zincirleri O(n) degenerdi
     (10k "user%04d" ekleme: 34.2 sn; düzeltme sonrası 11.6 ms, ~3.000×).
     Düzeltme: `& $this->hashMask` (64-bit PHP: 63-bit; 32-bit PHP: eski
     davranış korunur) + `Lookup::internalGetHashCode` 63-bit'e çevrildi.
     Commit `452ce58`. Regresyon muhafızı:
     `tests/Regression/HashCollisionRegressionTest` (4 test: str8/str16/
     float/int distinct hash + 1000-anahtarlı Dictionary lookup doğruluğu).
   - **Hash üretimi (kod teyidi):** int → kendisi (+typeHash XOR); float →
     `unpack("q*", pack("d"))` bit deseni; string → `strGetIntHashCode`
     (8-byte padding + `unpack("q*")` blokları XOR — uzun stringlerde
     sadece LOW 8 byte etkili, fark high byte'larda); bool → 0/1; null → 0;
     array → md5(serializasyon benzeri string) → `strGetIntHashCode`;
     object → `spl_object_id` (identity; EquatableInterface + onlyValueHash
     yolunda `getHashCode()`/serialize-md5). Tümü `typeHash` (tip adı
     hash'i) XOR'lanıyor; `DefaultEqualityComparer` 63-bit (artık) maskeli.
   - **Çarpışma profili (n=100k, düzeltme sonrası, iki platform):** int/
     str8/float/object hepsinde 100.000 farklı hash, max zincir 1.
   - **Performans (n=100k, med ms):** int 22.7, float 36.6, object 35.0,
     string-str8 **125.4** (Windows; Linux: 9.8/16.6/17.0/70.5). String
     hash'i dominant maliyet — `strGetIntHashCode`'deki padding+unpack
     zinciri. (README'ye "eşitlik ve hash" bölümü F.5'te yazılacak;
     custom comparer ne zaman gerekli: eşitlik semantiği `===`'den
     farklıysa, hash önbelleği gerektiren büyük setlerde vb.)
   Bağlantı: `HashCodeHelper`, `HashHelpers::Primes` tablosu.
   - **ALGORİTMA DÜZELTMESİ (kullanıcı onayı, 2026-10-02, bu commit):**
     `strGetIntHashCode` string yolu `crc32($s) | (crc32(strrev($s)) << 32)`
     olarak yeniden yazıldı. Eski yolun iki yapısal zayıflığı: (a) ≤8 kr
     string'de hash = HAM byte deseni (karıştırma yok; A/B kanıtı:
     avalanche **3.4 bit** vs ideal ~31.5 — benzer kalıplar taboda
     kümelenir), (b) `unpack("q*")` native-endian bağımlı (platform arası
     determinizm yok; crc32 platform-bağımsız standart C). A/B (n=100k
     str8): süre **98.9 → 11.8 ms (8.4×)**, avalanche **3.4 → 30.8 bit**,
     100k anahtar → 100k farklı hash. Aday `crc32 + hash('crc32b')`
     (17.8 ms / 31.1 bit) uzantı bağımlılığı + %33 yavaşlık nedeniyle
     REDDEDİLDİ (zero-dependency felsefesi). Sonuç (dict str8, n=100k
     med ms): insert 277.7 → **179.6**, lookup 236.3 → **131.1**, remove
     220.7 → **120.5** (~%35-50 hızlanma; hash, insert maliyetinin ~%45'i).
     Ölü kod temizliği: `block()` + `rotateLeft()` (hiç çağrılmıyordu)
     silindi. Test etkisi: `HashTableTest::testIterator`'daki tam-sıra
     asserti KIRDI — .NET `Hashtable`'ta gezinti FIZIKSEL KOVA SIRASI
     (ters), insertion order GARANTİSİ YOK (F.5b zaten yazıyor); assert
     `assertEqualsCanonicalizing`'e çevrildi (sözleşme = içerik).
     Muhafız: `HashCollisionRegressionTest::testStringHashAvalancheIsHealthy`
     (ortalama bit değişimi > 10; ham-byte'a geri dönüş yakalar).
5. **Native array dictionary eklenmeli mi?** — KAPANDI, **KARAR (c)
   (kullanıcı, 2026-10-02): `FastDictionary` sınıfı EKLENMEZ.** Gerekçe:
   native array int/string anahtarlı her iş yükünde 12-35× hızlı (Konu 2
   verisi); bu durumda PHP array'i sarmalayan yeni sınıf kütüphanenin varlık
   gerekçesini zayıflatır (özü native array'in yapamadığını yapmak:
   object/float anahtar, comparer, containsValue, KVP API). **F.5'te
   README "Performance" bölümüne dürüst rehber yazılacak:**
   "int|string anahtar + performans önceliği = PHP native array;
   object/float anahtar, custom comparer, containsValue/tryGetValue API
   gerektiren senaryo = `Dictionary` (varsayılan) / `HashTable`
   (.NET Hashtable sadakati, sıralama önemsiz)."

### F.5 — README + yayın — İLERLEME (README commit `725ce14`)
- README.md yazıldı (404 satır): kurulum, Versioning/SemVer, koleksiyon
  tablosu, CollectionInterface sözleşmesi + asEnumerable felsefesi,
  terminal/convert sözleşmesi (F.1), quick start, LINQ operatör tablosu,
  Performance/Complexity matrisi + ölçüm referansı + dürüst performans
  rehberi (Konu 5 kararı c), eşitlik ve hash (crc32 çifti + kurallar),
  tip-korumalı koleksiyon örneği (F.2), Queue tasarım gerekçesi (F.5a),
  SPL sınırlamaları (5.12), development (üçlü kapı + flow probe + sözleşme
  testleri), MIT.
- README örnekleri **smoke-test ile kanıtlandı** (11/11; workspace
  `f5_readme_smoke.php`): quick-start zincirleri, KVP toArray, object key
  identity (aynı instance true / farklı instance false — README'ye açıkça
  yazıldı), thenBy (orderBy zorunlu 2 argüman: selector + comparer!),
  groupBy+toDictionary, firstOrDefault.
- `Gek\Collections\Enumerable` YOK — `Gek\Collections\Enumerables\Enumerable`
  (PSR-4; README use satırı buna göre).
- KALAN: `v1.0.0` annotate tag (bu commit'e) + GitHub push + Packagist
  kaydı (kullanıcı tarafı, manuel).

- **Soru:** `OfTypeIterator::handleType` tip-adı string'ini KOD METNİNE
  çevirip `eval()`'liyordu (string → `is_*`/`instanceof` closure).
  Kütüphane için zayıflık: SAST/denetçi kırmızı bayrağı; hatalı girdide
  **fatal CompileError** (`ofType('int||float')` → `... ||  || ...`);
  her konstrüksiyonda yeniden derleme (opcache'lenemez); PHPStan kör
  noktası; Türkçe serbest-istisna mesajı.
- **Çözüm (kullanıcı onaylı):** recursive-descent parser → **closure
  kompozisyonu** (eval YOK):
  ```
  union        = intersection ('|' intersection)*   (düşük öncelik)
  intersection = primary ('&' primary)*             (baskın öncelik)
  primary      = '(' union ')' | leaf
  leaf         = skaler anahtar kelime | class/interface/enum (instanceof)
  ```
  - Gramer/tokenizer ESKİSİYLE BİREBİR (aynı `parseType`; `?` → `null|`;
    büyük/küçük harf korur; `mixed/string/int|integer/float|double/
    bool|boolean/object/array/iterable/callable/resource/null/true/false`).
  - Öncelik: `&` > `|` (eski eval'in PHP operatör önceliğiyle birebir).
  - Tek yapraklı ifade sarmalayıcı closure YOK (sıcak yol = eski sürümle
    aynı; bileşik ifadelerde düğüm başına 1 closure hop — ölçülebilir fark
    yaratmaz).
  - `enum_exists()` AÇIK eklendi (eski sürümde enum'lar `class_exists`
    üzerinden tutuyordu; açık beyan).
  - Hatalı girdi: temiz `Gek\...\InvalidArgumentException`
    (İngilizce, `argumentName: 'typeName'`): "Invalid type expression:
    empty string / unexpected end of input / unexpected token / missing
    type between operators / expected `)`"; "Unknown type in type
    expression: '...'".
  - `checkFn` PHPDoc: `callable` → `callable(mixed): bool`.
- **ofType PHPDoc düzeltmesi (arayüz + somut):** eski
  `@param class-string<TOf>|callable(mixed): bool` + `@return
  EnumerableInterface<TOf>` gerçeği yansıtmıyordu (type-expression kabul
  ediliyordu; runtime çözümü statik daraltma imkansız). Yeni: `@param
  string|callable(mixed): bool` + `@return EnumerableInterface<mixed>`
  + `@throws`. PHPStan notu: `@template TOf`'ı param'da tutmak
  `method.templateTypeNotInParameter` üretir (level 6, minimal repro ile
  kanıtlı — 5.44); template tamamen kaldırıldı, `cast()` (class-string
  contractı gerçekten tutar) TCast'ini KORUR.
- **A/B kanıtı (workspace `f6_ofType_ab.php`, görev bitince silinir):**
  36 geçerli ifade × 10 öğeli fixture'da eski eval vs yeni parser
  **birebir eşdeğer** (36/36); 11 geçersiz girdide temiz istisna
  (eski sürümde bunlardan bir kısmı FATAL'dı); `Enumerable::ofType`
  zinciri doğrulandı.
- **Testler:** `IteratorUnitTest`'e 15 test eklendi (496 → 511): alias'lar,
  `mixed`, `true`/`false` literal, `?int`, `&` intersection, öncelik
  ayrımı (`int|bool&string` vs `(int|bool)&string`), parantezler,
  class/interface (instanceof), 7 geçersiz-ifade istisnası (boş, `int||float`,
  `int|`, `|int`, `int&`, `(`, `int)`).
- **Scope DIŞI (bilinçli, kullanıcı kararı):** `src/Utils/Str.php`
  `unicodeToEscapedUnicode()` içindeki ikinci `eval` BU FAZDA DOKUNULMADI
  (ileride ele alınacak). `CastIterator`'daki Türkçe istisna mesajı
  ayrı temizlik adayı (scope disiplini için buraya kayıtlı).
- **Kanıt (üçlü kapı):** analyse 0 + flow 22/22 + phpunit
  **511 / 18349**.

### ESKI F.5 PLANI (içerik listesi, tamamlandı):
1. README yok. İçerik planı (F.5c çıktılarını toplar):
   - Kurulum (`composer require gek/collections:^1.0`; PHP ^8.2,
     zero-runtime-dependency).
   - **Versioning / SemVer** (Konu 1 kararı: MAJOR/MINOR/PATCH + hash
     iterator istisnası; §4 F.5c.1).
   - `asEnumerable()` felsefesi + LINQ tablosu.
   - **Terminal/convert sözleşmesi** (F.1: `toArray` tek evrensel kapı,
     diğerleri zincirde; liste vs sözlük KVP seması).
   - **Performance / Complexity** (Konu 3 tam matrisi, §4 F.5c.3) +
     **dürüst performans rehberi** (Konu 5 kararı c: int|string anahtar +
     performans = native array; object/float anahtar, comparer,
     containsValue API = Dictionary; .NET Hashtable sadakati = HashTable).
   - **Eşitlik ve hash** (Konu 4: `getHashCodeObject` davranışı
     int/string(crc32-cifti)/float/object/bool/array; custom comparer ne
     zaman gerekli; `getHashCodeObject` tutarlılık kuralı; HashSet
     iterator'ında hash anahtarı sözleşme DEĞİLDIR).
   - **Kendi tip korumalı koleksiyonunu yazmak** (F.2 sonrası kompozisyon
     + guard örneği, §2.19'daki kod).
   - Spl sınırlaması dürüst uyarısı (5.12).
   - `OrDefault`/`OrNull`/conditional `includeKey` tip akışı örneği
     (F.4-2 sonrası).
2. `composer.json` yayın alanları (nearly done: name/description/license/
   keywords/authors var) + LICENSE (var). `version` alanı YOK (tag yönetir).
3. **Yayınlama:** GitHub repoya push + `v1.0.0` annotate tag
   (README + sürüm beyanı hazır commit'e düşer). Packagist'e kayıt
   (kullanıcı hesabı → manuel; ajan yapamaz).

### F.5d — OfTypeIterator eval temizliği — KAPANDI (commit `21c3f6b`)

- **Soru:** `OfTypeIterator::handleType` tip-adı string'ini KOD METNİNE
  çevirip `eval()`'liyordu (string → `is_*`/`instanceof` closure).
  Kütüphane için zayıflık: SAST/denetçi kırmızı bayrağı; hatalı girdide
  **fatal CompileError** (`ofType('int||float')` → `... ||  || ...`);
  her konstrüksiyonda yeniden derleme (opcache'lenemez); PHPStan kör
  noktası; Türkçe serbest-istisna mesajı.
- **Çözüm (kullanıcı onaylı):** recursive-descent parser → **closure
  kompozisyonu** (eval YOK):
  ```
  union        = intersection ('|' intersection)*   (düşük öncelik)
  intersection = primary ('&' primary)*             (baskın öncelik)
  primary      = '(' union ')' | leaf
  leaf         = skaler anahtar kelime | class/interface/enum (instanceof)
  ```
  - Gramer/tokenizer ESKİSİYLE BİREBİR (aynı `parseType`; `?` → `null|`;
    büyük/küçük harf korur; `mixed/string/int|integer/float|double/
    bool|boolean/object/array/iterable/callable/resource/null/true/false`).
  - Öncelik: `&` > `|` (eski eval'in PHP operatör önceliğiyle birebir).
  - Tek yapraklı ifade sarmalayıcı closure YOK (sıcak yol = eski sürümle
    aynı; bileşik ifadelerde düğüm başına 1 closure hop — ölçülebilir fark
    yaratmaz).
  - `enum_exists()` AÇIK eklendi (eski sürümde enum'lar `class_exists`
    üzerinden tutuyordu; açık beyan).
  - Hatalı girdi: temiz `Gek\...\InvalidArgumentException`
    (İngilizce, `argumentName: 'typeName'`): "Invalid type expression:
    empty string / unexpected end of input / unexpected token / missing
    type between operators / expected `)`"; "Unknown type in type
    expression: '...'".
  - `checkFn` PHPDoc: `callable` → `callable(mixed): bool`.
- **ofType PHPDoc düzeltmesi (arayüz + somut):** eski
  `@param class-string<TOf>|callable(mixed): bool` + `@return
  EnumerableInterface<TOf>` gerçeği yansıtmıyordu (type-expression kabul
  ediliyordu; runtime çözümü statik daraltma imkansız). Yeni: `@param
  string|callable(mixed): bool` + `@return EnumerableInterface<mixed>`
  + `@throws`. PHPStan notu: `@template TOf`'ı param'da tutmak
  `method.templateTypeNotInParameter` üretir (level 6, minimal repro ile
  kanıtlı — 5.44); template tamamen kaldırıldı, `cast()` (class-string
  contractı gerçekten tutar) TCast'ini KORUR.
- **A/B kanıtı (workspace `f6_ofType_ab.php`, görev bitince silinir):**
  36 geçerli ifade × 10 öğeli fixture'da eski eval vs yeni parser
  **birebir eşdeğer** (36/36); 11 geçersiz girdide temiz istisna
  (eski sürümde bunlardan bir kısmı FATAL'dı); `Enumerable::ofType`
  zinciri doğrulandı.
- **Testler:** `IteratorUnitTest`'e 15 test eklendi (496 → 511): alias'lar,
  `mixed`, `true`/`false` literal, `?int`, `&` intersection, öncelik
  ayrımı (`int|bool&string` vs `(int|bool)&string`), parantezler,
  class/interface (instanceof), 7 geçersiz-ifade istisnası (boş, `int||float`,
  `int|`, `|int`, `int&`, `(`, `int)`).
- **Scope DIŞI (bilinçli, kullanıcı kararı):** `src/Utils/Str.php`
  `unicodeToEscapedUnicode()` içindeki ikinci `eval` BU FAZDA DOKUNULMADI
  (ileride ele alınacak). `CastIterator`'daki Türkçe istisna mesajı
   F.7'de kapatildi (aile temizliginin parçasi).
- **Kanıt (üçlü kapı):** analyse 0 + flow 22/22 + phpunit
  **511 / 18349**.
### F.8 — i18n/encoding temeli — KAPANDI (6 commit: `8bb3ab5`, `bd6a658`, `59864c7`, `830d460`, `a19fb73`, `20c23ad`)

**Kullanıcı motivasyonu (2026-10-03):** "Kendi dilimde alfabetik
sıralayamadığım bir kütüphane benim için çöptür" — multibyte + multilingual
çalışma zorunlu; sıfır-bağımlılık kuralı "doğru çalışmak" karşısında
esnetilebilir (karar: PHP uzantıları hard dependency, yeni composer paketi
YOK — dil tespiti `suggest` olarak).

**F.8.0 — Dependency beyanı (commit `8bb3ab5`):**
- `composer.json` → `"ext-mbstring": "*"`, `"ext-intl": "*"` HARD require.
  Gerekçe: kütüphane ZATEN sessizce bağlıydı (`Comparer` = `Collator` +
  `Locale`; `StringIterator`/`Str` = `mb_*`) ama beyan edilmemişti —
  intl'siz ortamda `new Comparer()` FATAL'ı.
- `suggest`: `cuni2006/languagedetector` (opsiyonel dil tespiti; .NET
  `LanguageInfo` paraleli — .NET de çekirdek dil tespiti yapmaz).
- Doğrulama: WAMP PHP 8.2.4'da intl+mbstring+ICU 71.1+Transliterator
  mevcut. Docker daemon kapalıyken çalıştırılamadı (F.5a'daki
  `php:8.2.4-cli` image'ı intl'yi içerir — risk düşük, ilk ölçümde
  doğrulanacak).

**F.8.1 — Str yeniden inşası (commit `bd6a658`):**
- Kullanım haritası (kanıtlı): src'de TEK canlı kullanım
  `OfTypeIterator::parseType` → `Str::toArray` (artık `Str::chars`).
- TUTULAN/GENİŞLETİLEN: `format` (DateTime format specifier'lı),
  `chars` (YENİ — `mb_str_split` tek O(n) çağrı + geçersiz byte'da temiz
  `InvalidArgumentException`), `toLowerCase/UpperCase/TitleCase`
  (language parametresi: `Transliterator` `tr-Lower`/`Any-Lower`; cache'li),
  `ucFirst/lcFirst`, `startsWith/endsWith/contains/containsCount/
  indexOf/lastIndexOf/len/equals` (encoding+language parametreli),
  `toUtf8` (YENİ: açık encoding → `mb_check_encoding` VALIDASYONU + convert;
  bilinmeyen kaynak → BOM-first (UTF-8/32LE/32BE/16LE/16BE) + aday listesi
  UTF-8→ISO-8859-9→windows-1254), `detectEncoding` (YENİ: sıralı aday +
  yapısal `mb_check_encoding`; HEURİSTİK `mb_detect_encoding` YOK —
  sahte-pozitif sorunu).
- SİLİLEN: `unicodeToEscapedUnicode` (eval + bozuk davranış: UTF-8
  byte'larını kod noktasıymış gibi kaçışlıyordu — F.5d'de ertelenen eval
  böyle kapatıldı), `fixSpaces`, `ensureMaximumLength`, `toArray`
  (`chars` ile ikame), eski `detectEncoding` (heuristic), `checkEncoding`,
  `convertEncoding` (`toUtf8` ile birleşti), `bc` (double base64,
  dokümansız).
- **`Str` adı KULLANICI KARARI ile korundu** (kısa; F.8.1'de "kullanıcı
  direk kullanmayacağı için anlamlı isim" tartışması → kullanıcı Str
  tercihi).
- **ICU 71.1 ÖLÇÜM BULGULARI (testlerin dayandığı gerçekler):**
  - .NET tr kuralı Collator'da 2 ÇİFT olarak korunur (SECONDARY strength):
    `I == ı`, `İ == i`; `I != i`, `İ != ı`. "Dört sembol tek sınıf"
    HEVESİ YANLIŞTI — ölçümle düzeltildi (tr-Lower: I→ı, İ→i).
  - tr'de `isik != ISIK` (I/i karışık) ama `isik == İSİK` (I→i, I→i) —
    pratik kanıt testte.
  - `mb_strtolower('İ')` = `i`+COMBINING DOT (dil-nötr fold) → 'İ'
    dil-nötrde 'i'ye EŞİT DEĞİL; 'I' → 'i' (eşit).
  - `tr-Upper('ß')` = 'SS' (Transliterator üstel yol de'de karar veriyor).
  - `mb_str_split` geçersiz byte'da U+FFFD üretir (istisna ATMAZ) →
    `chars`/`toUtf8` ön-validasyonla temiz istisnaya çevrildi.
  - `mb_convert_encoding` UTF-16LE'de byte sıralamasına duyarlı (test
    vektörleri `\x64\x00\xFC\x00...` formatında yazıldı).
- Kanıt (üçlü kapı): analyse 0 + flow 22/22 + phpunit 538/18419.

**F.8.2 — Comparer fabrikaları + StringEqualityComparer (commit `59864c7`):**
- `Comparer`: ctor `?string $culture` (BC: `new Comparer('tr')` = culture
  modu, eski davranış birebir). Yeni fabrikalar: `ordinal()` (`<=>`/strcmp,
  Collator YOK), `ordinalIgnoreCase()` (string: `mb_strtolower` fold),
  `culture(?locale)`, `invariant()` (root 'und'). Null sıralaması
  (null önce) + `ComparableInterface` + `<=>` fallback korundu.
- `StringEqualityComparer` (YENİ, `EqualityComparer` soyut sınıftan):
  - `ordinal()` → `===`; hash = byte hash (`strGetIntHashCode`).
  - `ordinalIgnoreCase()` → `mb_strtolower` fold; hash = fold edilmiş
    formun hash'i.
  - `cultureAware(?locale)` → `Collator` **SECONDARY** strength
    (case-insensitive, diacritic-sensitive — .NET culture-aware
    ignore-case eşitliği); hash = **sort key'in hash'i** (Collator-eşit
    stringler byte-aynı sort key üretir ⇒ hash eşitliği GARANTİ).
  - Non-string değerler: `HashCodeHelper::getIntHashCode` ile
    `DefaultEqualityComparer` ile AYNI hash'i üretir (karışık anahtar
    senaryosu).
  - `equals()` identity: mod + (culture'da locale) eşitliği.
  - **Hash-tutarlılık sözleşmesi testle kilitli**
    (`testStringEqHashContract` + `testStringEqInDictionary/InHashSet`):
    equals⇒hash ve gerçek Dictionary/HashSet entegrasyonu (tr: 'isik' vs
    'ISIK' FARKLI anahtar; 'isik' vs 'İSİK' AYNI anahtar — overwrite).
- Kanıt (üçlü kapı): analyse 0 + flow 22/22 + phpunit 552/18491.

**F.8.3 — StringIterator yeniden inşası (commit `830d460`):**
- Eski: her `current()` → `mb_substr($str, $pos, 1)` = **O(n²)**.
- Yeni: ctor'da tek `Str::chars()` (O(n)); geçersiz byte'da temiz
  `InvalidArgumentException` (U+FFFD sızıntısı YOK).
- `Enumerable::wrap("...")` semantiği AYNI (karakter akışı); multibyte +
  rewind testleri eklendi (555/18497).

**F.8.4 — README (commit `a19fb73`):**
- Requirements: ext-intl+ext-mbstring HARD + languagedetector suggest.
- Yeni "Encoding and locale" bölümü: toUtf8/detectEncoding, Comparer
  fabrika tablosu (.NET karşılıkları), TR/EN sıralama kanıtı (`ıtır/iş`
  çifti), StringEqualityComparer mod tablosu + hash-tutarlılık, case
  conversion + language, dil tespiti politikası (çekirdek HEURİSTİK
  YAPMAZ; .NET paraleli + suggest). Örnekler smoke-test ile doğrulandı
  (`f8_readme_verify.php`).
- Test sayıları: 521/18380 → **562/18524**.

**F.8 ek — Cince + Arapça (RTL) testleri (commit `20c23ad`):**
- **zh (Cince):** `Comparer::culture('zh')` **PINYIN** sırası kullanıyor
  (kanıt: `ai < beijing < nihao < shijie < zhongguo`); byte/ordinal'da TERSİ
  (unicode codepoint sırası). `zh-Hans` aynı sonuç.
- **ar (Arapça/RTL):**
  - Harf sırası kanıtı: `bab(ب) < cemel(ج) < ramag(ر) < samak(س) < kitab(ك)`
    (Unicode codepoint sırasıyla AYNI çıktı bu fixture'da — ayırt edici
    senaryo tashkeel).
  - **Tashkeel (diacritic):** PRIMARY'de sıralamayı ETKİLİYOR (farklı),
    **SECONDARY'de YOK SAYILIYOR** (eşit + aynı sortKey/hash) →
    `StringEqualityComparer::cultureAware('ar')`'da tashkeel farkı =
    AYNI anahtar (Dictionary entegrasyon testi: overwrite); alef-hamza
    (0623) vs alef (0627) = FARKLI anahtar (ICU'da ikincil güçte de ayrım).
  - **BIDI/RTL:** ek kod GEREKMEZ — Collator yönü umursamaz, codepoint
    sırasını karşılaştırır; yön yalnızca RENDER konusudur. LTR+RTL karışık
    string'lerde sonuç deterministik (testle kilitli: `helloسلام` <
    `helloسلامx` ar VE en'de).
  - **`chars()`/`wrap` notu:** Arapça tashkeelli kelimede `chars()`
    CODE-POINT sayısını verir (kitab+tashkeel = 6; görsel harf/grapheme
    olsaydı 4). `grapheme_strsplit` (ext-intl) ortamda YÜKLENMİŞ DEĞİL
    (ICU 71.1 bile `grapheme` fonksiyonlarını getirmiyor — PHP 8.3+
    `grapheme` eklentisi ayrı). `Enumerable::wrap("...")` sözleşmesi
    code-point; Arapça tashkeel/grapheme ihtiyacı gelirse `grapheme`
    eklentisi önerilir (ayrı karar).
- Testler: 7 yeni (555→562 test / 18524 assertion).

**Donan/ertelenen (F.8 kapsamı DIŞI, bilinçli):**
- `cuni2006/languagedetector` SARMALAYICI sınıfı yazılmadı (suggest +
  README yetiyor; kullanıcı entegrasyon kararı).
- `ComparableInterface`/`EquatableInterface` sözleşme metinleri
  (interface'lere dokunulmadı — F.8 somut katmanda tamamlandı).
- Docker'da intl doğrulaması (daemon kapalı; ilk benchmark'ta doğrulanır).

### F.7 — Exceptions fazı — KAPANDI (commit `b85b0a8`)

- **Soru (kullanıcı teşhisi, kod incelemesi):** `src/Exceptions` ailesi
  yayınlanacak kütüphane için zayıftı: (a) ~70 atım noktasının neredeyse
  tamamı Türkçe + typo (`"mim megatif"`, `"pffset"` ×2, `"vulunamadı"`,
  `"GUzunluk...$length"`), (b) aynı koşul farklı sınıflarda atıyordu
  (API sözleşmesi kırılması), (c) `GekCollectionsExceptionInterface`
  üyesiz marker; `getArgumentName()` sadece 2 sınıfta, (d) `@throws`
  dokümantasyonu yok, (e) `tests/Exceptions` yok, (f) README'de
  Exceptions bölümü yok, (g) `ArgumentOutOfRangeException` docblock'ı
  kullanıcıya değil geçmişe yazılmıştı.
- **Kararlar (kullanıcı onaylı, D1-D9):**
  - **D1:** Tüm istisna mesajları İNGİLİZCE (F.5d standardı). Mesajlar
    sözleşme PARÇASI DEĞİL (README'de yazılı).
  - **D2:** Duplicate key → `Dictionary` de `HashTable` gibi
    `GekInvalidArgumentException` (.NET `ArgumentException` sadakati;
    `DictionaryInterface` üzerinde kod tek tipe güvenir).
  - **D3:** Null key → `Dictionary::tryInsert` de `GekInvalidArgumentException`
    (aynı dosyadaki `addKeyValue` yoluyla tutarlı).
  - **D4:** `add()` KVP-dışı item → ikisi de `GekInvalidArgumentException`.
  - **D5:** `GekCollectionsExceptionInterface`'e `getArgumentName(): ?string`
    eklendi (marker → API); `GekCollectionsException` taban implementasyonu
    (null), `InvalidArgumentException` override. `catch
    (GekCollectionsExceptionInterface)` = tek "tümünü yakala" kapısı
    (testle kilitli).
  - **D6:** argumentName konvansiyonu: DOLARLARI (`'offset'`); tüm atımlarda
    isim + named arg.
  - **D7:** `@throws` ekleri (Stack/OrderedEnumerable/ArrayList/Dictionary/
    HashTable...).
  - **D8:** `tests/Exceptions/ExceptionContractTest` (10 test): hiyerarşi,
    native `\InvalidArgumentException` bağlantı noktası, catch-by-interface,
    `getArgumentName` homojenliği, gerçek atımlardan isim taşıması, D2-D4
    semantik kararlarının kilitlenmesi.
  - **D9:** `HashTableIterator` ölü kol: `($keyv != getBuckets())` (key vs
    bütün dizisi karşılaştırma; PHP 8'da her zaman false) silindi —
    `$keyv !== null` zaten sentinel kontrolü.
- **Kapsam (32 dosya, 394+/140-):** 6 Exceptions sınıfı (tam PHPDoc),
  ArrayList, Dictionary, HashTable, HashSet, LinkedList, Stack,
  FixedArrayList, CollectionHelper, HashHelpers, HashCodeHelper,
  Enumerable, OrderedEnumerable, CastIterator, ChunkIterator, Grouping,
  KvpArrayIterator, Lookup, RangeIterator, RepeatIterator, ListIterator,
  HashTableIterator + 3 test dosyası (Dictionary/ArrayList/ApiContract —
  D2-D4 + ArrayList checkIndex `ArgumentOutOfRangeException` geçişi) +
  README (Exceptions bölümü: aile diyagramı, yakalama deseni, sözleşme
  notları; test sayıları).
- **Faz sırasında yakalanan ek sorunlar:**
  - `ArrayList::checkIndex` `GekCollectionsException` atıyordu → index/
    offset/count hatası için doğru tip `ArgumentOutOfRangeException`
    (4 test beklentisi değişti).
  - `LinkedList` node validasyonları `InvalidOperationException`'a
    `argumentName` gönderiyordu → PHPStan `argument.unknown` (constructor
    parametresi yok) — isim mesaj metnine alındı, named arg kaldırıldı.
  - `Enumerable::last()` metodu, çoklu-değişiklik sırasında gövdesi
    kaybedilmişti (yalnızca throw kalıyordu) — `lastOrNull` gövdesi geri
    yazıldı; `testLast` bunu yakaladı (testlerin değeri kanıtı).
- **Kanıt (üçlü kapı):** analyse 0 + flow 22/22 + phpunit
  **521 / 18380**.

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
40. **PHP array deger tipi (COW): sequential benchmark fazlari icin
    `runPhase(&$coll, ...)` REFERANS zorunlu.** Kopya-olusturulmus dizi
    sonraki faza TASILMAZ → native array workload'lari bos dizide
    olcumlenir (in_array n=100k'da 1ms gibi IMKANSIZ deger bu tuzagin
    kanitidir). Array closure'lari da `array &$a` parametreli olmalidir
    (18 closure; `f5c_bench_ref_fix.php` ile callback-based toplu
    duzeltme, dry-run + apply).
41. **Docker'da PHP CLI `memory_limit` default 128M** — Dictionary/HashSet
    n=100k ekleme `resize`/`array_fill` ile 128M'i asar (fatal:
    "Allowed memory size ... exhausted" Dictionary.php:637). `docker run
    ... php -d memory_limit=1G tools/benchmark.php`. Windows native PHP'de
    memory_limit unlimited oldugu icin sorun orada gorunmez.
42. **PHP `>>` ARİTMETİK shift: negatif int'te sonsuz döngü.** `popcount`
    gibi `while ($x !== 0) { $c += $x & 1; $x >>= 1; }` deseninde XOR
    sonucu negatifse (`-1 >> 1 = -1`) döngü ASLA bitmez (A/B script'i
    dondu). Çözüm: popcount'tan önce `& PHP_INT_MAX` (sign bit temiz) —
    63-bit popcount yeterli (ideal 31.5). Test tarafında da aynı
    muhafız: `HashCollisionRegressionTest::popcount63`.
43. **HashTable gezinti SIRASI insertion order DEĞİLDİR (fiziksel kova
    sırası, ters).** .NET `Hashtable` sadakatidir (F.5b zaten yazıyor);
    test assert'leri `assertEqualsCanonicalizing` (içerik) KULLANMALI —
    tam-sıra `assertSame` hash fonksiyonunun kova yerleşimine KİLİTLENİR
    (strGetIntHashCode crc32'ye geçişte `HashTableTest::testIterator`
    tam bu yüzden kırıldı: `['a'=>1,'b'=>2,'c'=>3]` → `['c'=>3,'b'=>2,
    'a'=>1]`).
44. **PHPStan 2.x `method.templateTypeNotInParameter`:** `@template T`'ı
    sadece `@param class-string<T>|string|...` union'unda kullanmak level 6'da
    hatayı ATAR (minimal repro ile kanıtlı, F.5d — `interface-string<T>`/
    `enum-string<T>` eklemek de kurtarmıyor). Runtime'da çözülen tip
    ifadesi API'lerinde (ofType) template KULLANMA; `@return <mixed>` +
    açık PHPDoc notu (daraltma tüketici tarafında). `cast()` class-string
    contractını gerçekten tuttuğu için `TCast`'ini KORUR.
45. **`#[\Override]` CONSTRUCTOR TRAP (8.5, F.9 kanıtı):** parent'ta ctor
    YOKSA attribute FATAL ("no matching parent method"); parent'ın ctor'ı
    varken farklı imzayla attribute'lı kendi ctor'ı **de** FATAL (imza
    uyumu isteniyor). Kural: attribute YALNIZCA (a) parent SINIF metodu
    veya (b) implement edilen ARAYÜZ metodu varsa; constructor'lar HARIÇ.
    `__invoke` kapsam dışı KALMAZ: interface `__invoke`'u varsa gerçek
    override'tır.
46. **TRAIT METODU + `#[\Override]` (8.5, F.9 kanıtı):** trait metodu
    kopyalandığı sınıf için override ise (kullanan sınıf interface
    uyguluyor) attribute TRAIT'TE gider ve geçerlidir (probe'la kanıtlı).
    Bazı kullanıcılar için override, bazıları için değilse attribute
    EKLENMEMELİ (compile fatal). Sürpriz mekanizma: `getDeclaringClass()`
    kopyalanan metotta SINIFI döner ama `getFileName()` TRAIT dosyasını
    döner — dosya-bazlı transform ikili kontrol yapmalı (declaring === class
    VE getFileName() === dosya).
47. **PowerShell `findstr` çoklu kalıp + `(` parse PATLAR** ("Missing
    closing ')'") — `(`, PS komut satırı parse'inde sorunlu. Çözüm: tek
    kalıp + PowerShell tarafında filtreleme veya PHP token tabanlı tarama
    (F.9 taramaları böyle yapıldı; hata defteri 5'in güncel hali).
48. **IntlBreakIterator BOZUK BUILD'DE sonsuz döngü** (8.2.4 VE 8.5.11
    WAMP): `next()` son boundary'de `false` DÖNMÜYOR (int dönmeye devam
    ediyor). Her probe'da iterasyon tavanı + `set_time_limit` ZORUNLU
    (F.9 probe'su tavansız dondu; kullanıcı zorla durdurdu). Ders: ICU
    build'lerini asla "çalışır" varsayımıyla döngüye sokma.
49. **`pack("U*")` PHP'de YOK** (unknown format code) — codepoint dizisi
    → UTF-8 string için `mb_convert_encoding(pack("n*", ...), "UTF-8",
    "UCS-2BE")` (BMP içi; >0xFFFF'de surrogates gerekli).
50. **Docker `php:8.5-cli` + intl (F.9 kanıtı, 3 ders):** (a) resmi imaj
    **intl'i varsayılan olarak İÇERMEZ** (libicu bağımlılığı) — F.8
    hard-require'i için `apt-get install libicu-dev` + `docker-php-ext-install
    intl` zorunlu (ilk build'in doğrulama satırı tam da bunu yakaladı —
    istenen davranış: sessiz geçiş yok). (b) **PHP 8.5'te
    `intl_get_icu_version()` FONKSİYONU YOK** (uzantının geri kalanı
    var; hem WAMP 8.5.11 hem Docker 8.5.11 aynı) → `INTL_ICU_DATA_VERSION`
    sabiti (Docker'da ICU 76.1; WAMP'te 77.1). (c) `RUN php -r '...'`
    kalıbı TEK-dış-tırnak + iç çift-tırnak; `\"` kaçağı sh parse'ini bozup
    PHP'ye bozuk kod ulaştırıyor (ilk denemede "eksik uzantı" sahte
    alarmı da bundan geldi).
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

**F.9 TAMAM (2026-10-04):** PHP 8.5.11'e geçiş (8 adımın tamamı ✅; §4 F.9). **F.11 AİLESİ TAMAM (2026-10-10):** HashTable silindi (tombstone-OOM); Dictionary = **ikili katman** motor (kullanıcı algoritması; F.11-pre.3/4); **HashSet de ikili katmana geçti + in-place silme** (F.11-pre.5, `98f6918` — int add 77.0→16.4 ms, bellek 545.3→41.9 byte/öge); **Linux (Docker) üçlü kapı + benchmark TAM** (F.11-pre.6, `b925128`). Üçlü kapı çift platformda yeşil (553/19757, 0 deprecation). **KALAN:** (1) **Ordered/Sorted koleksiyonlar** — kullanıcı kararı (2026-10-10): SONRAKİ OTURUMUN konusu (bkz. §4 F.12; Red-Black altyapısı Utils'ta hazır — F.5c.1 notu). (2) **YAYIN** (kullanıcı: "yayın aşamasına daha var" — Ordered/Sorted'dan SONRA): `v1.0.0` annotate tag yeni HEAD'e (mevcut tag `e9e2c22`'de SAKLI, geçersiz; taşıma kullanıcı onayıyla) + GitHub push + Packagist (kullanıcı tarafı, manuel). (3) **asParallel/async → 1.1.0** (tasarım taslağı §4 F.10; equalsObjects C-tarafı taşıması da 1.1.0 adayı — F.9 adım 5 A/B'si).

**KALAN (F.11 ailesi, 2026-10-10):** (1) **HashSet motoru KAPANDI**
(F.11-pre.5, `98f6918`): ikili katman + in-place silme; karar süreci ve
kararnamesi başlık bloğunda. (2) ~~Linux (Docker) benchmark TBD → README
tablosu~~ → **KAPANDI (F.11-pre.6, 2026-10-10)**: üçlü kapı Linux'ta yeşil
+ README tabloları TBD'den çıktı.

**KALAN (yayın, ERTELENDİ — kullanıcı 2026-10-10: "yayın aşamasına
daha var"):** `v1.0.0` annotate tag — **SONRAKİ OTURUMUN bitimindeki
HEAD'e** (şu an `b925128`, F.11-pre.6; F.12 bitince o günkü HEAD); MEVCUT
`v1.0.0` tag'i `e9e2c22`'de (kullanıcı attığını söylemedi — otomatik bir
proses mi, bilinmiyor; taşımak için kullanıcı onayı beklenir: `git tag -f
-a v1.0.0 <yeni-head>`). Sonra GitHub push + Packagist (kullanıcı tarafı,
manuel).

F.4'ün tamamı kapandı (F.4-1: silecek yok; F.4-2: OrDefault conditional;
F.4-4: ignore SIFIR; F.4-3: bilinçli kalır). F.5a kapandı (benchmark altyapısı
+ Queue yeniden mimarisi: SPL tabanlı tek `Queue`, array sürüm gitti). F.5b
kapandı (HashTable non-generic/mixed + `\http\Exception` fatal düzeltmesi).
**F.5c İLERLEME (2026-10-02):** Konu 2 (benchmark genişletme) VERİ TOPLANDI
(Windows + Linux; 7 senaryo) + Konu 4 (HashCode) TAMAMEN KAPANDI (kritik
31-bit maske bug'ı bulundu + düzeltildi `452ce58`; `strGetIntHashCode`
crc32-ciftine geçildi — string hash 8.4×, avalanche 3.4→30.8; bu commit)
+ Konu 5 KARAR (c): `FastDictionary` EKLENMEZ, README'ye dürüst performans
rehberi. 496 test / 18329 assertion. **F.5c TAMAM (2026-10-02):** Konu 1
(`1.0.0` + semver), Konu 2 (benchmark verisi), Konu 3 (BigO matrisi,
§4 F.5c.3), Konu 4 (hash maske + crc32 algoritma), Konu 5 (karar c) —
BEŞ KONUNUN TAMAMI KAPANDI. F.5 README KAPANDI (commit `725ce14`, örnekler
smoke-test ile 11/11 kanıtlı). **F.5d KAPANDI (commit `21c3f6b`):**
`OfTypeIterator`'daki `eval` kaldırıldı — recursive-descent type-expression
parser + 15 yeni test (511 / 18349). **F.7 KAPANDI (commit `b85b0a8`):**
Exceptions faz — istisna ailesi (interface'e `getArgumentName()`), tüm
mesajlar İngilizce + typo temizliği, semantik kararları (duplicate key /
null key / add() KVP → `GekInvalidArgumentException`), HashTableIterator ölü
kol, `ExceptionContractTest` (10 test), README Exceptions bölümü
(521 / 18380). Kalan: **`v1.0.0` annotate tag + GitHub push + Packagist**
(yayınlama adımı; Packagist kaydı kullanıcı tarafı, manuel). Kütüphane
kod tarafında yeşil ve kararlı.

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

---

## 10. Oturum kapanış notu — 2026-10-02 (F.5c: Konu 2 + Konu 4)

### 10.1 Bu oturumda ne yapıldı
1. **Konu 4 ön-çalışmasında KRİTİK BUG bulundu:** `DefaultEqualityComparer::
   getHashCodeObject` 31-bit maske kırpıyordu → 8-16 kr string/float anahtar
   setleri TEK hash'e düşüyordu (Dictionary 10k "user%04d" ekleme = 34 sn).
   Kullanıcı onayıyla düzeltildi: `& $this->hashMask` (63-bit) + `Lookup::
   internalGetHashCode` 63-bit. `HashCollisionRegressionTest` (4 test)
   eklendi. Commit `452ce58`.
2. **Konu 2 (benchmark genişletme) TAMAMLANDI:** `tools/benchmark.php`
   queue+stack'ten 7 senaryoya genişletildi (queue, stack, dict, set, list,
   contains, hash) + iki mod (sequential/independent) + phase `runs`
   callable'ı. Windows + Linux (Docker) çift platformda tam ölçüm alındı
   (n=100k; list n=5k; 7 tur + 1 warmup; medyan). Sonuçlar §4 F.5c.2'de.
3. **Benchmark yazımında iki kod tuzağı bulundu + düzeltildi:**
   (a) `runPhase($coll,...)` değer-olarak alıyordu → PHP array (COW)
   workload'larında build sonucu taşınmadı (native array'ler BOS dizide
   ölçülüyordu; in_array n=100k'da 1ms gelmesi ele verdi). Düzeltme:
   `runPhase(&$coll,...)` + 18 array closure `array &$a` parametreli.
   (b) Docker: PHP CLI default `memory_limit=128M` → dict/set n=100k
   `Dictionary::resize`'de memory exhausted. Düzeltme: `-d memory_limit=1G`
   (benchmark.php başlık dokümantasyonuna da yazıldı).
4. Üçlü kapı YEŞİL (analyse 0, flow 22/22, phpunit 495/18327) + commit.

### 10.2 Bu oturumun commit'leri (main)
- `452ce58` F.5c konu4: hash maske düzeltmesi 31-bit → 63-bit
  + HashCollisionRegressionTest.
- `2487bee` F.5c konu2: benchmark genişletme (7 senaryo, sequential/
  independent mod, runPhase referans düzeltmesi) + REFACTOR-PLAN güncelleme
  (Konu 2/4 kapanış notları, sonuç tabloları, hata defteri 40-41).
- (bu commit) F.5c konu4 (devam) + konu 5 kararı: `strGetIntHashCode`
  crc32-ciftine geçildi (8.4× hızlı string hash, avalanche 3.4→30.8),
  `block`/`rotateLeft` ölü kod silindi, `HashTableTest::testIterator`
  içerik-esitliğine çevrildi (fiziksel kova sırası sözleşmesi, 5.43),
  avalanche muhafız testi eklendi; konu 5 kararı (c) kaydedildi.

### 10.3 Oturumun devamı — F.5c TAMAMLANDI
- Konu 1: KAPANDI (kullanıcı onayı): `1.0.0` + semver; politika §4
  F.5c.1'de; tag F.5'te (`v1.0.0`, annotate) düşecek.
- Konu 3: KAPANDI: kod teyidiyle tam BigO matrisi §4 F.5c.3'e yazıldı
  (9 koleksiyon × metot + LINQ; crc32 sonrası benchmark verileriyle destek).
- Sonraki faz: **F.5** (README — içeriği §4 F.5 planında; yayınlama;
  `v1.0.0` tag; Packagist kaydı kullanıcı tarafı).

---

## 11. Oturum kapanış notu — 2026-10-02 (F.5d: OfTypeIterator eval temizliği)

### 11.1 Bu oturumda ne yapıldı
`OfTypeIterator`'daki `eval()` KALDIRILDI (kullanıcı teşhisi + onaylı tasarım):
tip-adı string'i artık recursive-descent parser ile closure ağacına derleniyor
(union `|` / intersection `&` (baskın) / parantez / `?` nullable; skaler
anahtar kelimeler + class/interface/enum). Hatalı girdilerde fatal
CompileError yerine konum/tanık taşıyan İngilizce `Gek\...\InvalidArgumentException`.
`enum_exists()` açık eklendi; `checkFn` PHPDoc'u `callable(mixed): bool`.
`EnumerableInterface`/`Enumerable` `ofType` PHPDoc düzeltildi:
`@template TOf` KALDIRILDI (level 6 `method.templateTypeNotInParameter` —
5.44; minimal repro ile kanıtlı), `@param string|callable(mixed): bool`,
`@return EnumerableInterface<mixed>` (runtime çözümü statik daraltmaya izin
vermez; `cast()` TCast'ini korur). A/B kanıtı: 36 geçerli ifade × fixture
üzerinde eski eval vs yeni parser **birebir eşdeğer** + 11 geçersiz girdide
temiz istisna. Scope dışı (kullanıcı kararı): `Str::unicodeToEscapedUnicode`
içindeki ikinci `eval` (ileride ele alınacak) + `CastIterator`'daki Türkçe
istisna mesajı (aday; §4 F.5d notu). Üçlü kapı YEŞİL (analyse 0, flow 22/22,
phpunit **511 / 18349**).

### 11.2 Bu oturumun commit'i (main)
- `21c3f6b` F.5d: OfTypeIterator eval'siz — recursive-descent type-expression
  parser + 15 yeni test + ofType docblock düzeltmesi.

### 11.3 Sıradaki
`v1.0.0` annotate tag (`21c3f6b`'e) + GitHub push + Packagist (kullanıcı
tarafı, manuel) — bkz. §4 F.5 "KALAN".

---

## 12. Oturum kapanış notu — 2026-10-02 (F.7: Exceptions fazı)

### 12.1 Bu oturumda ne yapıldı
Kullanıcı kod incelemesi sırasında `src/Exceptions`'teki zayıflığı teşhis etti
(yayınlanacak kütüphane için: Türkçe/typolu mesajlar, tutarsız sınıflar,
üyesiz marker interface, test/docs boşluğu). Aile + tüm kullanım noktaları
tarandı (tüm `throw`'lar, test beklentileri, `use` haritası); D1-D9 kararları
onaylandı ve uygulandı. Özet: (1) 6 sınıfın hepsi kullanıcı-yönelik PHPDoc ile
yazıldı, `GekCollectionsExceptionInterface` `getArgumentName(): ?string`
kazandı (marker → API) — `catch (GekCollectionsExceptionInterface)` artık
kanıtlı tek "tümünü yakala" kapısı; (2) ~70 atım noktasının mesajları
İngilizce'ye + typo'lar temizlendi + argumentName dolarızlaştırıldı
(`'offset'`) ve isimler eklendi; (3) semantik: duplicate key / null key /
add() KVP-dışı item artık `Dictionary` VE `HashTable`'ta AYNI sınıfta
(`GekInvalidArgumentException`, .NET `ArgumentException` sadakati);
(4) `ArrayList::checkIndex` → `ArgumentOutOfRangeException` (doğru tip);
(5) `HashTableIterator`'daki ölü `$keyv != getBuckets()` kolu silindi;
(6) `tests/Exceptions/ExceptionContractTest` (10 test) + README "Exceptions"
bölümü. Faz sırasında test yakaladığı 2 kendi hatamız: `Enumerable::last()`
gövdesinin çoklu-değişiklikte kaybolması + `LinkedList`'te `InvalidOperationException`
constructor'ına geçersiz `argumentName` named arg'ı (PHPStan `argument.unknown`).
Üçlü kapı YEŞİL (analyse 0, flow 22/22, phpunit **521 / 18380**).

### 12.2 Bu oturumun commit'i (main)
- `b85b0a8` F.7: Exceptions faz — istisna ailesi, mesajlar, semantik,
  sözleşme testleri (32 dosya, 394+/140-).

### 12.3 Sıradaki
`v1.0.0` annotate tag + GitHub push + Packagist (kullanıcı
tarafı, manuel) — bkz. §4 F.5 "KALAN".

---

## 13. Oturum kapanış notu — 2026-10-03 (F.8: i18n/encoding temeli)

### 13.1 Bu oturumda ne yapıldı
Kullanıcı motivasyonu: multibyte/multilingual çalışma zorunlu
("kendi dilimde sıralayamıyorsa çöp"); sıfır-bağımlılık kuralı esnetilebilir
(doğru çalışmak öncelik). Önce Str kullanım haritası çıkarıldı (src'de TEK
canlı kullanım: OfTypeIterator) + `unicodeToEscapedUnicode`'in eval'inin
ASLİ sorununun bozuk davranış olduğu (UTF-8 byte'larını kod noktası gibi
kaçışlama) kanıtlandı. F.8 beş commit'te kapandı (detay §4 F.8):
(1) composer.json ext-mbstring+ext-intl HARD + languagedetector suggest
(`8bb3ab5`); (2) Str yeniden inşası — encoding normalizasyonu (BOM-first +
aday listesi), `caseInsensitiveEquals` (.NET tr çiftleri I=ı/İ=i; de ß=SS),
`chars()` O(n); eval'li metot + 8 metot silindi (`bd6a658`); (3) Comparer
fabrikaları + `StringEqualityComparer` (hash-tutarlılık sözleşmesi,
cultureAware = SECONDARY sortKey hash) (`59864c7`); (4) StringIterator
O(n²)→O(n) + geçersiz byte istisnası (`830d460`); (5) README "Encoding and
locale" + Requirements (`a19fb73`). ICU 71.1 ölçüm bulguları (tr çiftleri,
mb_strtolower combining-dot, mb_str_split U+FFFD sessizliği,
mb_convert_encoding UTF-16LE byte duyarlılığı) §4 F.8.1'de — aynı taşlara
çarpma kılavuzu. Üçlü kapı YEŞİL: analyse 0 + flow 22/22 + phpunit
**555 / 18497**.

### 13.2 Bu oturumun commit'leri (main)
- `8bb3ab5` F.8.0: composer.json ext beyanları + suggest.
- `bd6a658` F.8.1: Str yeniden inşası (encoding + case + chars; silinenler).
- `59864c7` F.8.2: Comparer fabrikaları + StringEqualityComparer.
- `830d460` F.8.3: StringIterator O(n) + istisna.
- `a19fb73` F.8.4: README Encoding and locale + Requirements.
- (bu commit) F.8 REFACTOR-PLAN kapanış notu.
- `20c23ad` F.8 ek: Cince(pinyin) + Arapça(RTL) testleri (7 yeni test,
  562/18524) — detay §4 F.8 ek.

### 13.3 Bekleyen / dikkat
- **`v1.0.0` tag'i `e9e2c22`'de MEVCUT** (kullanıcı attığını söylemedi —
  kaynağı belirsiz). Tag F.9 sonu'nda yeni HEAD'e taşınacak; taşıma
  kullanıcı onayıyla.
- `.gitignore`'a `/playground.php` eklendi (kullanıcının müsvette dosyası;
  commit `6f295ef`).
- Docker daemon kapalıydı — intl doğrulaması ilk benchmark'ta yapılacak
  (F.5a `php:8.2.4-cli` image'ı intl içeriyor, risk düşük).
- Workspace'deki f8_* geçici dosyaları görev bitti (silinebilir; proje
  dizinine script bırakılmadı).
- **F.8 oturumu sonrası ek kararlar (aynı oturum, bu notun devamı):**
  - **PHP ^8.5'e geçiş kararı** (kullanıcı) → F.9 (plan §4 F.9). Kullanıcı
    WAMP'e PHP 8.5 kuracak; sonraki oturum F.9'a başlar.
  - **asParallel/async → 1.1.0 kararı** (kullanıcı) → tasarım taslağı
    §4 F.10 (kod v1.0.0'a girmez).
  - Grapheme sorusu ertelendi: 8.2.4'te `grapheme_strlen/substr` intl'de
    VAR ama `grapheme_strsplit` YOK; **WAMP build'inde `IntlBreakIterator`
    BOZUK** (ASCII'de -1 döner, Arapça'da memory exhaustion crash'i —
    build-specific). 8.5'te `grapheme_strsplit` ayrı `grapheme` eklentisinde
    → F.9 adımı 8'de yeniden açılacak.

---

## 14. Oturum kapanış notu — 2026-10-03 (F.8 devam: grapheme + PHP 8.5 kararı)

### 14.1 Bu oturumda ne yapıldı
1. **Cince + Arapça (RTL) testleri** eklendi (commit `20c23ad`, 7 test):
   zh pinyin sırası (vs byte/ordinal tersi), ar harf sırası + tashkeel
   (PRIMARY etkiler / SECONDARY yok sayar), BIDI karışık determinizm,
   ar Dictionary entegrasyonu (tashkeel=aynı anahtar, hamza=farklı),
   hash-tutarlılık. Test string'leri açık code-point ile (`ucp('06A9 062A...')`)
   üretiliyor — dosya encoding kazası imkânsız (C3 83 dersi).
2. **Grapheme sorusu** irdelendi (kod değişimi YOK): 8.2'de `grapheme_*`
   intl'de ama build'e göre eksik (`strsplit` yok); 8.3+ ayrı `grapheme`
   eklentisi. **WAMP 8.2.4 build'inde `IntlBreakIterator` crash ediyor**
   (build bug) → "kendi segmentasyonumuzu yazalım" yolu kapalı.
3. **PHP sürüm analizi + KARAR:** (a) 8.2 security desteği Dec 2026'da
   bitiyor; (b) 8.4'ün aktif desteği de Dec 2026'da bitiyor; (c) 8.5 =
   18 ay aktif + 3.5 yıl güvenlik + async roadmap'e yakın zemin.
   **Kullanıcı kararı: `php: ^8.5` (F.9), asParallel → 1.1.0 (F.10).**
   8.5'in async'le ilgisinin dürüst analizi §4 F.10'ta (PHP 8.4/8.5'te
   çekirdek async/thread YOK; fiber/fork/PHP 9 stratejileri).
4. REFACTOR-PLAN güncellendi: başlık/bağlı satırlar, §0 (PHP path notu),
   §1 (context), §4 F.9 + F.10 plan taslakları, §7 (kalan iş), §13.3,
   bu §14.

### 14.2 Bu oturumun commit'leri (main)
- `20c23ad` F.8 ek: Cince + Arapça testleri (562/18524).
- `aeaad41` F.8 ek: REFACTOR-PLAN + README (zh/ar olgu notları, test sayıları).
- (bu commit) F.8 oturum kapanışı + F.9/F.10 plan taslakları.

### 14.3 F.9 SONU — yayın adımı (2026-10-04)
**F.9 TAMAM** (2 commit: `f64b054` adımlar 1-5, `c39400e` adımlar 6-8; Linux
yarısı bu oturumda tamamlandı — commit bekliyor). Kalan YALNIZCA YAYIN:
- **`v1.0.0` annotate tag** → **F.9 son HEAD'i'ne** (mevcut tag `e9e2c22`'de
  SAKLI, geçersiz; taşıma `git tag -f -a v1.0.0 <yeni-head>` **kullanıcı
  onayıyla**).
- GitHub push + Packagist (kullanıcı tarafı, manuel).
- **1.1.0 adayı (kod YOK, not):** `equalsObjects`'in C tarafına taşınması
  (F.9 adım 5 A/B'si C fonksiyonunun dahi yavaş kaldığını kanıtladı);
  `asParallel`/async (§4 F.10); PHP 9 non-blocking çekirdeğiyle grapheme
  yeniden açılımı.


---

## 15. Oturum kapanış notu — 2026-10-10 (F.11-pre.5 + F.11-pre.6)

### 15.1 Bu oturumda ne yapıldı
1. **V1 vs V2 (`SimpleDictionaryV2`) A/B kararı:** kullanıcının `algoTest.php`'deki yeni algoritması karşılaştırıldı (workspace `f11_v1v2_compare.php`; doğruluk kapısı: 5 anahtar tipi × karışık op, bağımsız sade-liste referansına karşı — iki sınıf BİREBİR çıktı). Sıcak yol/bellek: EŞİT; çakışma insert: V1 ~%18 ÖNDE; V2'nin tek galibiyeti çakışma remove'ı (1.75-1.9×, yerinde mutasyondan). V2'nin `create()`/clone'u `new` ile değiştirilmesi FARK YARATMADI (prototype boş nesne; bedel zincir property hop'larında). **Kullanıcı kararı: V1 + in-place silme.**
2. **In-place silme (kullanıcı gözlemi, kanıtla doğrulandı):** `Dictionary::removeByKey`/`removeAndOutValue` → `$chain = &$this->_chains[$hash]` (eski değer-kopya + yeniden atama = her silmede COW zincir kopyası). Benchmark: %100 çakışmada remove 12.2 → 7.0 ms (V2'nin yerinde mutasyonuyla birebir eşit).
3. **F.11-pre.5 — HashSet iki-katman motor** (kullanıcı kararı: "HashSet'e v1 algoritmasını uygulayabilirsin"): eski motor (free list + prime resize + `_buckets`/`_entries`) SİLİNDİ; kararname int add 77.0→16.4 ms (4.7×), str8 add 131.8→36.4 ms (3.6×), bellek 545.3→41.9 byte/öge (13×). **Test yakaladığı bug:** negatif hash → native array'de `|value|` normalizasyonu → `PHP_INT_MAX`'da sıkışma (10k eklemede 1 öge kaybı) → `hashKey()` sign-bit temizliği (eski `getBucketRef` kuralı). Set operasyonları değer-tabanlı yeniden yazıldı (BitHelper slot-mark kalıntısı silindi; `checkUniqueAndUnfoundElements` hash+equals iki kademeli).
4. **F.11-pre.6 — Linux (Docker) üçlü kapı + benchmark:** Docker `php:8.5.11` (ICU 76.1) — üçlü kapı YEŞİL (analyse 0 + flow 22/22 + 553/19757); dict/set senaryoları okundu; README tabloları TBD'den çıktı; göreli sıralama iki platformda AYNI (native ≫ HashSet ≈ Dictionary; oranlar Win 4-15×, Linux 3.3-8.9× → "honest guide" 3-15×).
5. **`algoTest.php` → `.gitignore`** (kullanıcı kararı; motor kütüphanede, taslağın git karşılığı yok).

### 15.2 Bu oturumun commit'leri (main)
- `98f6918` F.11-pre.5: HashSet iki-katman motor + in-place silme (Dictionary+HashSet).
- `e8d5523` F.11-pre.5 docs: README (HashSet motor + benchmark tablosu) + REFACTOR-PLAN.
- `505f554` Cleanup: algoTest.php gitignore.
- `b925128` F.11-pre.6: Linux (Docker) benchmark + üçlü kapı.

### 15.3 Sonraki oturum (kullanıcı kararı, 2026-10-10)
- **Ordered/Sorted koleksiyonlar** — tartışma + tasarım (bkz. §4 F.12: kapsam,
  Comparer semantiği, sıra sözleşmesi, Red-Black motor; Utils'ta hazır
  altyapı: `SortedSetNode`/`TreeRotation`/`NodeColor`).
- **YAYIN ERTELENDİ:** `v1.0.0` tag + GitHub push + Packagist — kullanıcı:
  "yayın aşamasına daha var" → F.12 bitiminden SONRA.
- Oturum başı üçlü kapı: **553/19757** (Windows WAMP 8.5.11; Linux Docker'da
  aynı — F.11-pre.6).

### 15.4 Yeni dersler (hata defterine özet; detay faz bölümlerinde)
- **Negatif hash → native array anahtarı:** PHP native array negatif int
  anahtarını `|value|`'ye normalize eder → native array'i ASIL TABLO yapan
  motorlarda hash→anahtar haritası TEK YÖNLÜ olmak zorunda (`HashSet::hashKey()`,
  sign-bit temizliği). Yakalayan test: `StressAndEdgeCaseTest::testLargeNumbers`
  (10k `PHP_INT_MAX` → count 9999).
- **Docker kanalı:** ro mount'a `composer install` yazılamaz → `cp -r /src /app`
  + image içinde taze kurulum (`.dockerignore` host vendor'ı dışarı atar).
  PowerShell `bash -lc "..."` quoting'İ güvenilmez (backtick/parens/`$` yutma) →
  her zaman **betik dosyası + LF** (CRLF bash'i patlatır).
- **PowerShell + CRLF markdown:** REFACTOR-PLAN.md CRLF (CR adedi == LF adedi);
  çok satırlı search blokları CRLF'ye çevrilmeden bulunmuyor (önce probe).
  PowerShell konsol çıktısı doğru bayt'ları mojibake GÖSTEREBİLİR — doğrulama
  PHP okumasıyla yapılır, konsolla değil (hata defteri 5'in yeni kolu).
- **Bellek ölçümü AYRI SÜREÇ:** aynı süreçte art-ber-art iki sınıf ölçülürse
  GC/gauge artefaktı (V2 0 byte göründü; taze süreçte gerçek değer geldi).
  Bellek karşılaştırması her zaman ayrı süreçle.
- **Gereksiz dosya kuralı:** bu oturumun workspace geçicileri (`f11_*`,
  `hs_old/`, `algoTest.before-v2-new.php`, `f11_linux_gate*`, `f11_*_out*.txt`)
  görevi bitirdi; silinmeleri sonraki oturumun ilk adımı (proje dizinine
  script BIRAKILMADI).