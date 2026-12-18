# F.9 — PHP ^8.5 upgrade

**Durum: KAPALI (2026-10-05, git tarihi; commit `f64b054` adımlar 1-5
+ `c39400e` adım 6-8 + `3753b9f` Linux yarısı).** Dosya DONMUŞTUR.

## YAPILAN (kanıtla)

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

## F.9 riskleri (gerçekleşme)

8.5 deprecation'ları: implicit nullable (8.4'ten beri — temiz),
`__sleep/__wakeup` (biz `__serialize` → temiz),
`SplObjectStorage::attach/contains/detach` (**YENİ, 8.5'te deprecate →
offset API'ye geçildi**), `ReflectionProperty::setAccessible` (**test
kalıntısı, temizlendi**), non-canonical cast / backtick / argsız
`get_class` (taramada 0). PHPStan 2.2, 8.5 syntax'ını (`#[\Override]`)
parse etti (analyse 0 ile kanıtlı).

## KARAR (kullanıcı, 2026-10-03): `php: ^8.5`. 8.4'te değil. Gerekçe:

1. **Destek takvimi (php.net/supported-versions.php, 2026-10-03 itibarıyla):**
   - 8.2: security desteği **31 Dec 2026'da bitiyor** (2 ay) → EOL.
   - 8.3: aktif bitti (Dec 2025); security 31 Dec 2027.
   - 8.4: **aktif destek 31 Dec 2026'da bitiyor** (2 ay) → security
     31 Dec 2028.
   - **8.5: aktif destek 31 Dec 2027 (18 ay) + security 31 Dec 2029
     (3.5 yıl)** → en uzun kuyruk. 11 aydır stabil (Kasım 2025).
2. **Maliyet aynı:** BC-break'i v1.0.0 ÖNCESİ tek seferde ödüyoruz;
   8.4'e geçip sonra 8.5'e geçmekten daha pahalı.
3. **async roadmap (F.10) 8.5 lehine:** PHP'nin non-blocking çekirdeği
   (PHP 9) 8.5 baz üzerine kurulacak → `^8.5` = daha az migrasyon
   yüzeyi. 8.5'e özgü async'le uyumlu: persistent cURL share handles
   (fiber/IO-bound), closures in constant expressions (policy
   attribute'ları), `Closure::getCurrent()`, yeni JIT (IR framework,
   8.4'ten beri).

## Plan (adım adım, her adımda üçlü kapı) — YAPILDI

| Adım | İş |
|---|---|
| 0 | **Kullanıcı: WAMP'e PHP 8.5 kur** (WAMP control panel). `php -v` ile doğrulandı |
| 1 | `composer.json` → `"php": "^8.5"` |
| 2 | **Dockerfile → `php:8.5-cli`** + `.gitignore`/benchmark rapor adları (`bench-...-php-8-5-*`) |
| 3 | **Implicit nullable taraması + düzeltme** — önce dry-run raporu, sonra uygulama + `php -l` |
| 4 | **`#[\Override]` geçişi** (PHP 8.3+ attribute) — önce sayım/dry-run, sonra toplu ekleme (callback-based) |
| 5 | (Opsiyonel) `array_find`/`array_any`/`array_first`/`array_last` (8.4+) iç döngülere A/B benchmark — RED (0.78×) |
| 6 | **Üçlü kapı 8.5'te + TAM benchmark matrisi yeniden** (çift platform; metodoloji DEVELOPMENT_GUIDELINES §3/34) |
| 7 | README: Requirements (`^8.5`), "Measured reference" PHP sürümü notu, test sayıları |
| 8 | **Grapheme kararı kapanır** — KAPANDI (yukarıda) |

**Başlangıç risk notu (bilinçli):** WAMP 8.5 kurulumu kullanıcı
tarafındaydı; kurulum bitmeden F.9.1+ başlanmazdı. PHPStan 2.2'nin
8.5 syntax'ını parse edememesi olasıydı → gerekirse phar yükseltmesi
(gerektirmedi).

## Kapanış (2026-10-05, git tarihi)

**F.9 TAMAM** (2 commit: `f64b054` adımlar 1-5, `c39400e` adımlar 6-8;
Linux yarısı `3753b9f` bu oturumda tamamlandı). Kalan YALNIZCA YAYIN:
- **`v1.0.0` annotate tag** → F.9 son HEAD'i'ne (mevcut tag `e9e2c22`'de
  SAKLI, geçersiz; taşıma `git tag -f -a v1.0.0 <yeni-head>` **kullanıcı
  onayıyla**). → F.12 sonrasına ertelendi (kullanıcı, 2026-10-10).
- GitHub push + Packagist (kullanıcı tarafı, manuel).
- **1.1.0 adayı (kod YOK, not):** `equalsObjects`'in C tarafına
  taşınması (F.9 adım 5 A/B'si C fonksiyonunun dahi yavaş kaldığını
  kanıtladı); `asParallel`/async (F.10); PHP 9 non-blocking çekirdeğiyle
  grapheme yeniden açılımı.
