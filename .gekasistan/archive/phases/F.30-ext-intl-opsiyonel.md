# F.30 — ext-intl GERÇEKTEN opsiyonel (Yol 2: koşullu yetenek kapısı)

Durum: KAPALI (12.12.2026, commit `b47ce8f`'da). Açılış:
11.12.2026 (kullanıcı onayı — Yol 2 + sıra onayı).
Önceki: F.29 KAPALI (`b6a73e1`). Bu faz yayın hazırlığının (madde 9.9/9.10)
son kod engelidir; F.31 dokümantasyon + CI + yayın fazıdır.

## 1. Tetikleyici — DECISIONS §8 uygulanmamış bulunmuştu

DECISIONS §8 (KESİN, 18.10.2026): "ext-intl OPSİYONEL; composer.json
require'dan SİLİNECEK; Str.php'de Transliterator yolu extension_loaded('intl')
guard'ına alınacak; project_structure.md §1'deki 'ext-intl HARD require'
ifadesi güncellenecek."

Tarama (11.12 oturumu): karar HİÇ uygulanmamış. composer.json'da
`"ext-intl": "*"` duruyor; Str.php'de `extension_loaded` SIFIR geçiş.
Kararın kapsamı ayrıca DAR KALMIŞ: Transliterator tek intl yüzeyi değil.

## 2. Kanıt — intl'siz CANLI koşu (probe, workspace/probe_no_intl.php)

Kurulum: WAMP `php.ini` kopyasında YALNIZ `extension=intl` pasife alındı
(`workspace/nointl/php.ini`, üretici: `probe_make_nointl_ini.php`); koşum
`php -c <ini> probe_no_intl.php`. Ortam kanıtı çıktı başlığında: intl HAYIR,
mbstring/json/ctype/tokenizer EVET, Collator/Locale sınıfları YOK.

ÖNCE (F.30 kodu öncesi): OK=6 PATLADI=10 — hepsi `Error: Class "Collator"
not found` / `"Transliterator" not found`. En kritik bulgu:
`Comparer::__construct` HER yolda `new Collator($culture ?? Locale::getDefault())`
üretiyordu; `ordinal()` sonra `collator = null` yapıyordu — locale'siz en hızlı
mod bile intl istiyordu (israf + sahte bağımlılık). `new SortedSet(...)` /
`new PriorityQueue()` intl'siz makinede HİÇ kurulamıyordu (default =
`invariant()` → `new Collator('und')`). `Str::toLowerCase($s, null, 'tr')` →
`Transliterator::create()` guard'sız fatal, null fallback'e düşemiyordu.

SONRA (F.30 kodu sonrası): OK=10 PATLADI=6 — kalan 6'nın HEPSİ beklenen
`NotSupportedException` (culture()/invariant()/ctor('tr')/cultureAware()/
SortedSet/PQ); `Error` SINIFI HATA SIFIR. (Faz açılışındaki "OK=16 PATLADI=0"
hedef ifadesi yanlıştı: ICU yollarının DOĞRU sonucu exception'dır; hedef
`Error`=0 + beklenen NSE=6 idi — madde 85 ailesi: hedefi yanlış yazma,
yanlış hedefi doğrulatma.)

## 3. KARAR-1 — KOŞULLU YETENEK (kullanıcı onayı 11.12)

- **intl'siz de çalışır (garanti):** tüm temel koleksiyonlar,
  `Comparer::ordinal()` / `ordinalIgnoreCase()`,
  `StringEqualityComparer::ordinal()` / `ordinalIgnoreCase()`, `Str` dilsiz
  yolları + dil-parametreli yolların fallback'i, serialize/JSON, Enumerable
  zincirleri.
- **intl ister, yoksa temiz `NotSupportedException`:** `Comparer::culture()` /
  `invariant()` / `Default()` / `new Comparer($culture)`,
  `StringEqualityComparer::cultureAware()`, `SortedSet` / `SortedDictionary` /
  `PriorityQueue` (default invariant), `Str` Transliterator yolu (o istisna:
  null → dilsiz fallback, DECISIONS §8'in kendi kararı).

Dürüst ifade: "ext-intl culture-aware karşılaştırma ve sıralı koleksiyonlar
için ZORUNLU, geri kalan yüzey için OPSİYONEL."

REDDEDİLEN — `invariant()`'a intl'siz fallback (ordinal/bayt sıralaması):
platformlar-arası sıralama determinizmini kırardı (intl'li makine ICU 'und',
intl'siz makine bayt sırası → aynı SortedSet farklı sıra). Sessiz yanlış
sıralama, net exception'dan kötüdür.

REDDEDİLEN — Yol 1 (hard require kalır): DECISIONS §8 sahibi kullanıcının
kararı; Alpine'da `composer install` kırılmasın gerekçesi geçerli.

## 4. KARAR-2 — guard tipi: `NotSupportedException`

`Gek\Collections\Exceptions\NotSupportedException` (mevcut; CallableComparer
`__serialize` emsali). RuntimeException YARATILMADI (src'de 0 kullanım — yeni
tip icadı, madde 68). Mesaj TEK kaynaktan: `IntlSupport::requireIntl()`.

## 5. KARAR-3 — `Comparer::Default()` eager guard ALIR (farklı gerekçe)

`Default()` → `culture()` delegasyonu sayesinde intl ister. Doğru gerekçe:
`Default()` BİR CULTURE-AWARE COMPARER'dır (platform varsayılanı = ICU locale).
`CollectionHelper` (binarySearch/sentinelLinearSearch) çağıranları yalnız
Sorted*/PQ yollarından erişir — onların `invariant()` default'u zaten intl
ister; dolayısıyla intl-free hiçbir kamu yolu `Default()` üzerinden geçmez.
(Kanıt: src çağrı taraması + intl'siz phpunit sabit-noktası.)

## 6. Uygulama (UYGULANDI)

- **`src/Utils/IntlSupport.php`** (YENİ, final, @internal): `available()` =
  `extension_loaded('intl') && class_exists(Collator)` (ikili kontrol — intl
  var ama Collator yok tuzağı) + `requireIntl(string $feature): never`.
- **`src/Comparer.php`:** Collator LAZY — ctor artık Collator ÜRETMEZ;
  `$culture !== null` fail-fast guard; `culture()` eager guard (null →
  `Locale::getDefault()` da ICU); `compare()` MODE_CULTURE dalı `collator()`
  lazy erişimi (yalnız string-string yolunda); `__unserialize` MODE_CULTURE
  Collator kurmaz → intl'siz makinede eski payload uyanışı ilk string
  kıyasında temiz exception (fatal değil). `Default()` docblock'una KARAR-3.
- **`src/StringEqualityComparer.php`:** ctor MODE_CULTURE dalına guard (ctor
  private, tek culture girişi `cultureAware()` → eager doğru).
- **`src/Utils/Str.php`:** `getTransliterator()` başı `available()` → null →
  mevcut `mb_convert_case` fallback (DECISIONS §8'in istediği davranış).
- **`composer.json`:** `ext-intl` require'dan SİLİNDİ → `suggest`e.
- **`README.md`:** Requirements iki katman; "Encoding and locale" intl notu.
- **`project_structure.md` §1:** "ext-intl HARD require" → KOŞULLU (DECISIONS
  §8'in emri, F.30 ile kapandı).
- **`Dockerfile` DOKUNULMADI** (bilinçli): imaj intl'li kalmalı — tam yüzeyi
  doğrulayan referans ortam; intl'siz matris F.31 CI'ın işi.

## 7. Testler (UYGULANDI)

- **Yeni `tests/Utils/IntlSupportTest.php`** (+14 test): kapı senkronu;
  ordinal yüzeyin intl-bağımsızlığı; **lazy Collator reflection kilidi**
  (`ordinal()` ve `new Comparer(null)` collator'ı null — eski israfın geri
  gelmesini engeller); ICU yüzeyi ortama dallanmalı (intl yoksa NSE tipi +
  mesaj kilitleri, intl varsa davranış); Str fallback kilidi. Sınıf
  `@requires` LİSTESİ DIŞINDA — intl'siz koşuda da YEŞİL (F.30 taahhüdü).
- **`@requires extension intl` yerleşimi — KANIT TABANLI (v8 betiği):**
  Sembol taraması (2 tur denendi) dolaylı kullanımları kaçırdı
  (`orderBy`→`Default()`, `Str` dilli yol, provider'da Sorted* ctor) ve
  bitişik-ikinci-docblock tuzağıyla `@dataProvider`'ı kararttı (madde 95).
  Kesin yöntem: intl'siz koşuda DÜŞEN test = kanıt; sabit-nokta döngüsü
  (koş → düşeni @requires'la → yeniden koş) 3 turda 0'a indi. Sonuç: 372
  @requires / 28 dosya; 2 sınıf-düzeyi + 1 load-hatası sınıfı
  (ReconsumeContractTest — provider'da Sorted*), kalanı metod-düzeyi
  (Sorted*/PQ test sınıflarında bile intl-sizimseyen 1-3 test çıktı;
  kanıt yöntemi bunları ayırt etti).
- **Kapılar:** intl'Lİ: analyse 0 + flow 32/32 + phpunit **1894 / 321 641**
  (+14; 2 skip = IntlSupportTest dalları). intl'SİZ: phpunit **OK**
  (1839 koşu, 396 skip, 0 error 0 failure).

## 8. A/B — KOŞULMADI (madde 83 istisnası)

Yapılandırma/yetenek kapısı değişikliği; OLD tarafında "intl'siz ortam"
tanımlı değil (eski kod orada fatal veriyor → ölçülebilir rakip yok).
Gerekçe commit mesajında. Yapısal not (nicel iddia UYDURULMADI):
`Comparer::ordinal()` artık her çağrıda Collator + `Locale::getDefault()`
üretmiyor.

## 9. Kalanlar / devir

- F.31: CHANGELOG, CONTRIBUTING, SECURITY, `.github/workflows/ci.yml`
  (üçlü kapı + **intl'li/intl'siz matris** — yerel `-c nointl\php.ini`
  yöntemi CI'a taşınır), README bölünme değerlendirmesi, remote + Packagist,
  yayın tag'i (madde 9.9 kapanışının ikinci ayağı: tag YAYIN ANINDA atılır).
- Docker daemon bu oturumda kapalı → intl'siz kanıt yerel; Linux/intl'siz
  kanıt F.31 CI'a devir.
- Handover düzeltmeleri bu oturumda yapıldı: "son: 93" → 94 (+95 yeni);
  Async madde tanımı ("harici prototipi taşıma kararı", 61 dosya/7132 satır,
  0 test; ana repoda 0 iz); v1.0.0 tag'i silindi (kanıt: changelog).
- DECISIONS: §8 REVİZYON + madde 9.9 KAPANIŞ yazıldı (repo dışı tek kaynak).
