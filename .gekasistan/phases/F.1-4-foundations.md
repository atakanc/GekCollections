# Faz 1-4 — Temel katmanlar (Faz 1, Faz 2, Faz 3/F.1/F.2, F.4)

**Durum: KAPALI (2026-06-15; git baseline commit `2235d94`).**
Dosya DONMUŞTUR. İçerik: REFACTOR-PLAN §2 "Yapılan refactor'ların
hikâyesi" (birebir taşıma).

## Faz 1: Base katmanı + EnumerableTrait temizliği (A → D) — KAPANDI

1. ✅ Bug-fix'ler + `ApiContractRegressionTest` (12 test).
2. ✅ Deprecation temizliği → 0 deprecation.
3. ✅ `phpstan.neon` delimiter düzeltmeleri +
   `treatPhpDocTypesAsCertain: false`.
4. ✅ `BaseComparerInterface`, `BaseEqualityComparerInterface`,
   `BaseSetInterface`, `BaseQueueInterface` silindi. `QueueInterface` →
   `AsEnumerableInterface + enqueue/dequeue/peek` (CollectionInterface
   DEĞİL — `SplDoublyLinkedList::add(int,mixed)` LSP).
5. ✅ `AsEnumerableInterface extends EnumerableInterface` bağı KESİLDİ →
   saf işaret arayüzü (`asEnumerable()`).
6. ✅ **Adım A: `EnumerableTrait` TAMAMEN SİLİNDİ** (76 metot). Yerine
   `src/Utils/CollectionTrait.php`: **tek metot** `containsItem`.
7. ✅ **count sadeleştirmesi:** 19 koleksiyonda
   `count(?callable $fn = null)` → `count(): int`. SPL-modlu iki
   istisna: `ObjectStorageSet::count($mode)`,
   `Spl\ObjectStorage::count(int $flags)`.
8. ✅ src içi self-call'lar `asEnumerable()` üzerinden.
9. ✅ **Adım B:** ~31 test çağrısı çevrildi.
10. ✅ **Adım C: Base arayüzleri silindi.**
11. ✅ **Adım D: ignore temizliği.** `reportUnmatchedIgnoredErrors: true`.

## Faz 2: Tip akışı hattı (G2 → G4) — KAPANDI

12. ✅ **G2:** `EnumerableInterface` içinde 70+ metot generic
    callable/@return imzalarına taşındı
    (`@template TSelected/TResult/TKey/TOf...`).
13. ✅ **G3a:** `TypedList` çocuklarına `@extends` (artık G5'te silindi).
14. ✅ **G3b:** Çekirdek koleksiyonlar `@template TValue` + `@implements`.
15. ✅ **G3c (EN KRİTİK):** Somut `Enumerable` motorunun 64 metot
    PHPDoc'u arayüzle senkron (5.13).
16. ✅ **G3d:** 9 Spl sarmalayıcı + `OrderedEnumerable`. Spl'de
    `@template` yalnızca adlandırma (5.12).
17. ✅ **G4:** `includeKey` bayraklı 10 metotta conditional `@return`.
18. ✅ **Kalıcı muhafız:** `tests/FlowProbes/TypeFlowProbe.php` +
    `tools/flow-check.php` (iki yönlü assert) + `phpstan-flow.neon`.

## Faz 3: Adım F mimari kararları (F.2 + F.1) — KAPANDI

19. ✅ **F.2 — Typed ailesi TAMAMEN KALDIRILDI.** LSP duvarı (dar
    tip-imza = sınıf yüklenemez) + aile içi kopukluk + yayınlanmamış →
    BC-break serbest.
    **YERİNE BİR ŞEY KOYMA KARARI:** tip korumalı koleksiyon isteyen
    kullanıcı **kompozisyon + runtime guard** yazar; arayüzü
    `add(mixed $item): void` imzasıyla olduğu gibi uygular (LSP'ye
    uygun). Örnek:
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
    (Bu örnek README'ye yazıldı.)
    - **Korunanlar:** `Contracts\Integerable`/`Floatable`
      (EnumHelper/EnumTrait parçası — Typed'ın değil).
20. ✅ **F.1 — Terminal/convert sözleşmesi.** Karar: **array tek
    evrensel çıkış kapısı.** `CollectionInterface::toArray(): array`;
    diğer dönüşümler `asEnumerable()->toX()` zincirinde.
    - **Anahtar semantiği kuralı:** liste/kume/yığında `TValue` listesi,
      anahtarlar düşülür; sözlüklerde (object/float anahtar
      taşınabildiği için) her girdi `KeyValuePair<TKey,TValue>`.
    - Arayüzde dönüş tipi SADE `array` (covariance tuzağı 5.22); somut
      sınıfta `list<TValue>` / `list<KeyValuePair<TKey,TValue>>`.
    - Sözleşme testi: `tests/Collections/ToArrayContractTest.php`
      (15 test).

## Faz 4: F.4 küçük temizlik — KAPANDI (2026-06-15)

21. ✅ **F.4-1 — "gereksiz" `asEnumerable()` override taraması: silecek
    YOK (kanıtlı).** 12 aday (Grouping, RangeIterator, LinkedList,
    ObjectStorageSet, QueueSpl + 7 `Spl\*`) + parent-zincir analizi +
    arayüz okuması: `AsEnumerableInterface::asEnumerable()` SOYUT metot;
    somut sınıftan silinirse **fatal** (arayüz implement edilmedi).
    Plan ifadesi yanlıştı. Yan bulgu: 7 `Spl\*`'deki
    `count() { return parent::count(); }` silinince
    `SplWrapperRegressionTest::testAllSplWrappersOverrideCount` KIRDI →
    bilinçli sigara + test sözleşmesi; `git checkout` ile geri alındı
    (5.29).
22. ✅ **F.4-2 — `OrDefault` ailesi conditional'a taşındı**
    (commit `35c4a99`): `elementAt/first/last/singleOrDefault` +
    Grouping'in `first/lastOrDefault` → `@template TDefault` +
    `@return ($includeKey is true ?
    KeyValuePair<array-key, TValue|TDefault> : TValue|TDefault)`.
    `firstOrDefault` includeKey `bool|null` → `bool` (8.4
    deprecation). Probe 16 → 22 ghost (6 yeni OrDefault + negatif
    `cleanOrDefault`).
23. ✅ **F.4-4 — 7 PHPStan ignore TAMAMEN TÜKETİLDİ**
    (commit `68f4f36`): `phpstan.neon` ignoreSIZ, ham level-6 tablosu
    0 hata.
    - IntBackedEnum ×2: PHPStan 2.2 bug'ı (5.30) →
      `instanceof BackedEnum && is_int($value)`
      (EnumHelper::convertToInt, EnumTrait::toInt).
    - HashSet::StackAllocThreshold (kullanımsız private const) →
      silindi.
    - SortedSetNode::getCount (kullanımsız) → silindi;
      `assert(XOR)` → bool; `@var self` → `self|null`.
    - Str::fixSpaces dead `!== null` kolu → kaldırıldı.
24. ⬜ **F.4-3 — `aggregate` bilinçli argsız `callable` KALIR**
    (referans mutasyon semantiği; gerekçe arayüz + somut PHPDoc'ta).
