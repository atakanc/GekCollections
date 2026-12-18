# F.8 — i18n/encoding temeli

**Durum: KAPALI (2026-10-04, git tarihi; 6 commit: `8bb3ab5`,
`bd6a658`, `59864c7`, `830d460`, `a19fb73`, `20c23ad`).** Dosya DONMUŞTUR.

**Kullanıcı motivasyonu (2026-10-03):** "Kendi dilimde alfabetik
sıralayamadığım bir kütüphane benim için çöptür" — multibyte +
multilingual çalışma zorunlu; sıfır-bağımlılık kuralı "doğru çalışmak"
karşısında esnetilebilir (karar: PHP uzantıları hard dependency, yeni
composer paketi YOK — dil tespiti `suggest` olarak).

## F.8.0 — Dependency beyanı (commit `8bb3ab5`)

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

## F.8.1 — Str yeniden inşası (commit `bd6a658`)

- Kullanım haritası (kanıtlı): src'de TEK canlı kullanım
  `OfTypeIterator::parseType` → `Str::toArray` (artık `Str::chars`).
- TUTULAN/GENİŞLETİLEN: `format` (DateTime format specifier'lı), `chars`
  (YENİ — `mb_str_split` tek O(n) çağrı + geçersiz byte'da temiz
  `InvalidArgumentException`), `toLowerCase/UpperCase/TitleCase`
  (language parametresi: `Transliterator` `tr-Lower`/`Any-Lower`;
  cache'li), `ucFirst/lcFirst`, `startsWith/endsWith/contains/
  containsCount/indexOf/lastIndexOf/len/equals` (encoding+language
  parametreli), `toUtf8` (YENİ: açık encoding → `mb_check_encoding`
  VALIDASYONU + convert; bilinmeyen kaynak → BOM-first (UTF-8/32LE/32BE/
  16LE/16BE) + aday listesi UTF-8→ISO-8859-9→windows-1254), `detectEncoding`
  (YENİ: sıralı aday + yapısal `mb_check_encoding`; HEURİSTİK
  `mb_detect_encoding` YOK — sahte-pozitif sorunu).
- SİLİLEN: `unicodeToEscapedUnicode` (eval + bozuk davranış: UTF-8
  byte'larını kod noktasıymış gibi kaçışlıyordu — F.5d'de ertelenen
  eval böyle kapatıldı), `fixSpaces`, `ensureMaximumLength`, `toArray`
  (`chars` ile ikame), eski `detectEncoding` (heuristic),
  `checkEncoding`, `convertEncoding` (`toUtf8` ile birleşti), `bc`
  (double base64, dokümansız).
- **`Str` adı KULLANICI KARARI ile korundu** (kısa; F.8.1'de "kullanıcı
  direk kullanmayacağı için anlamlı isim" tartışması → kullanıcı
  Str tercihi).
- **ICU 71.1 ÖLÇÜM BULGULARI (testlerin dayandığı gerçekler):**
  - .NET tr kuralı Collator'da 2 ÇİFT olarak korunur (SECONDARY
    strength): `I == ı`, `İ == i`; `I != i`, `İ != ı`. "Dört sembol tek
    sınıf" HEVESİ YANLIŞTI — ölçümle düzeltildi (tr-Lower: I→ı, İ→i).
  - tr'de `isik != ISIK` (I/i karışık) ama `isik == İSİK` (I→i, I→i)
    — pratik kanıt testte.
  - `mb_strtolower('İ')` = `i`+COMBINING DOT (dil-nötr fold) → 'İ'
    dil-nötrde 'i'ye EŞİT DEĞİL; 'I' → 'i' (eşit).
  - `tr-Upper('ß')` = 'SS' (Transliterator üstel yol de'de karar
    veriyor).
  - `mb_str_split` geçersiz byte'da U+FFFD üretir (istisna ATMAZ) →
    `chars`/`toUtf8` ön-validasyonla temiz istisnaya çevrildi.
  - `mb_convert_encoding` UTF-16LE'de byte sıralamasına duyarlı (test
    vektörleri `\x64\x00\xFC\x00...` formatında yazıldı).
- Kanıt (üçlü kapı): analyse 0 + flow 22/22 + phpunit 538/18419.

## F.8.2 — Comparer fabrikaları + StringEqualityComparer (commit `59864c7`)

- `Comparer`: ctor `?string $culture` (BC: `new Comparer('tr')` = culture
  modu, eski davranış birebir). Yeni fabrikalar: `ordinal()`
  (`<=>`/strcmp, Collator YOK), `ordinalIgnoreCase()` (string:
  `mb_strtolower` fold), `culture(?locale)`, `invariant()` (root 'und').
  Null sıralaması (null önce) + `ComparableInterface` + `<=>` fallback
  korundu.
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
    equals⇒hash ve gerçek Dictionary/HashSet entegrasyonu (tr: 'isik'
    vs 'ISIK' FARKLI anahtar; 'isik' vs 'İSİK' AYNI anahtar —
    overwrite).
- Kanıt (üçlü kapı): analyse 0 + flow 22/22 + phpunit 552/18491.

## F.8.3 — StringIterator yeniden inşası (commit `830d460`)

- Eski: her `current()` → `mb_substr($str, $pos, 1)` = **O(n²)**.
- Yeni: ctor'da tek `Str::chars()` (O(n)); geçersiz byte'da temiz
  `InvalidArgumentException` (U+FFFD sızıntısı YOK).
- `Enumerable::wrap("...")` semantiği AYNI (karakter akışı); multibyte
  + rewind testleri eklendi (555/18497).

## F.8.4 — README (commit `a19fb73`)

- Requirements: ext-intl+ext-mbstring HARD + languagedetector suggest.
- Yeni "Encoding and locale" bölümü: toUtf8/detectEncoding, Comparer
  fabrika tablosu (.NET karşılıkları), TR/EN sıralama kanıtı
  (`ıtır/iş` çifti), StringEqualityComparer mod tablosu +
  hash-tutarlılık, case conversion + language, dil tespiti politikası
  (çekirdek HEURİSTİK YAPMAZ; .NET paraleli + suggest). Örnekler
  smoke-test ile doğrulandı (`f8_readme_verify.php`).
- Test sayıları: 521/18380 → **562/18524**.

## F.8 ek — Cince + Arapça (RTL) testleri (commit `20c23ad`)

- **zh (Cince):** `Comparer::culture('zh')` **PINYIN** sırası kullanıyor
  (kanıt: `ai < beijing < nihao < shijie < zhongguo`); byte/ordinal'da
  TERSİ (unicode codepoint sırası). `zh-Hans` aynı sonuç.
- **ar (Arapça/RTL):**
  - Harf sırası kanıtı: `bab(ب) < cemel(ج) < ramag(ر) < samak(س) <
    kitab(ك)` (Unicode codepoint sırasıyla AYNI çıktı bu fixture'da —
    ayırt edici senaryo tashkeel).
  - **Tashkeel (diacritic):** PRIMARY'de sıralamayı ETKİLİYOR (farklı),
    **SECONDARY'de YOK SAYILIYOR** (eşit + aynı sortKey/hash) →
    `StringEqualityComparer::cultureAware('ar')`'da tashkeel farkı =
    AYNI anahtar (Dictionary entegrasyon testi: overwrite);
    alef-hamza (0623) vs alef (0627) = FARKLI anahtar (ICU'da ikincil
    güçte de ayrım).
  - **BIDI/RTL:** ek kod GEREKMEZ — Collator yönü umursamaz, codepoint
    sırasını karşılaştırır; yön yalnızca RENDER konusudur. LTR+RTL
    karışık string'lerde sonuç deterministik (testle kilitli:
    `helloسلام` < `helloسلامx` ar VE en'de).
  - **`chars()`/`wrap` notu:** Arapça tashkeelli kelimede `chars()`
    CODE-POINT sayısını verir (kitab+tashkeel = 6; görsel harf/grapheme
    olsaydı 4). `grapheme_strsplit` (ext-intl) ortamda YÜKLENMİŞ DEĞİL
    (ICU 71.1 bile `grapheme` fonksiyonlarını getirmiyor — PHP 8.3+
    `grapheme` eklentisi ayrı). `Enumerable::wrap("...")` sözleşmesi
    code-point; Arapça tashkeel/grapheme ihtiyacı gelirse `grapheme`
    eklentisi önerilir (ayrı karar).
- Testler: 7 yeni (555→562 test / 18524 assertion).
- Test string'leri açık code-point ile (`ucp('06A9 062A...')`) üretiliyor
  — dosya encoding kazası imkânsız (C3 83 dersi).

## Donan/ertelenen (F.8 kapsamı DIŞI, bilinçli)

- `cuni2006/languagedetector` SARMALAYICI sınıfı yazılmadı (suggest +
  README yetiyor; kullanıcı entegrasyon kararı).
- `ComparableInterface`/`EquatableInterface` sözleşme metinleri
  (interface'lere dokunulmadı — F.8 somut katmanda tamamlandı).
- Docker'da intl doğrulaması (daemon kapalı; ilk benchmark'ta
  doğrulanır).

## F.8 oturumu sonrası ek kararlar (aynı oturum)

- **PHP ^8.5'e geçiş kararı** (kullanıcı) → F.9. Kullanıcı WAMP'e
  PHP 8.5 kuracak; sonraki oturum F.9'a başlar.
- **asParallel/async → 1.1.0 kararı** (kullanıcı) → tasarım taslağı
  F.10 (kod v1.0.0'a girmez).
- Grapheme sorusu ertelendi: 8.2.4'te `grapheme_strlen/substr` intl'de
  VAR ama `grapheme_strsplit` YOK; **WAMP build'inde `IntlBreakIterator`
  BOZUK** (ASCII'de -1 döner, Arapça'da memory exhaustion crash'i —
  build-specific). 8.5'te `grapheme_strsplit` ayrı `grapheme`
  eklentisinde → F.9 adımı 8'de yeniden açıldı (KAPANDI, emülasyon YOK).
