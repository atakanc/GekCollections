# GELİŞTİRME STANDARTLARI + HATA DEFTERİ — GekCollections

> Güncelleme kuralı (bkz. README §1.C): çalışma kuralları kullanıcı kararıyla
> güncellenir; hata defteri **append-only** — yeni ders = yeni numara.

---

## 1. İletişim / çalışma kararları (kullanıcı tercihi — asla unutma)

- **Türkçe iletişim.**
- `asEnumerable()->where(...)` açık geçişi resmî API; `toArray()` tek
  yapısal terminal (F.1).
- Fazlar halinde ilerle; **her faz sonunda `analyse (0 hata) + flow:check
  (YEŞİL) + phpunit` kanıtı gösterilmeden "bitti" denmez.**
- Kör regex ile toplu dönüşüm YAPILMAZ: önce **dry-run raporu**, tip kanıtı,
  sonra uygulama. Replacement hep callback.
- Script'lere **benzersiz-string + çakışma sayacı** koy.
- **Kök dizine geçici dosya BIRAKILMAZ.** Kaynak kod dosyası silmek kullanıcı
  kararıdır (faz kararı); LLM kendi başına src/tests dosyası silmez.
  Geçici script/probe'lar her zaman `C:\gekasistan\workspace` altında
  açılır. [REVİZYON 18.12.2026: Eski metin "Gereksiz dosya KALDIRILMAZ" ile
  "görevini bitiren referans dosyası aynı adımda silinir"i aynı maddeye
  koyuyordu — iki cümle zıt yönde, LLM hangisini uygulayacağını seçemiyordu.
  Yeni hali kapsamı ayırır: KAYNAK dosya dokunulmaz, ATIK dosya workspace'e.]
- **Yedek (`.bak`) dosyaları proje ağacında BIRAKILMAZ.** Düzenleme öncesi
  yedek gerekiyorsa `C:\gekasistan\workspace\_yedek-<tarih>\` altına alınır
  (hata defteri 92.3 "yedek al" kuralının yaşayacağı yer; 18.12.2026).
- **Git (lokal, main):** geri alma ağı commit'ler. Faz bitince üçlü kapı
  YEŞİL ise commit. Kötü iş: `git diff` + `git checkout -- <dosya>`.
- Yeni metot/generik eklerken **tip akışını probe ile doğrula**; "PHPStan
  yeşil" tek başına hiçbir şey kanıtlamaz (hata defteri 13 — argsız PHPDoc parent generic'i ezer; aynı ders DECISIONS 6.1'de bug olarak kayıtlı).
- **Somut karar örnekleri:** kullanıcı "kaldır" dedi mi yerine dolgu koyma;
  boş soyutlama çukuruna düşme — dokümantasyon + kompozisyon öner (F.2/F.5).
- **Ctor karşılaştırıcıda callable kuralı (GÜNCELLENDİ 18.10.2026 — DECISIONS
  2.11; eski 2026-10-11 "INTERFACE ONLY" kararı DARALTILDI):**
  - EŞİTLİK tarafı (`EqualityComparerInterface`) ctor'da callable **YASAK** —
    eşitlik iki ayaklıdır (`equals` + `getHashCode`), callable hash taşımaz.
  - SIRALAMA tarafı (`ComparerInterface`) ctor'da callable **SERBEST** — ctor
    gelen callable'ı otomatik `CallableComparer`'a sarar. SARMALAMA ÖNCELİĞİ:
    önce `instanceof ComparerInterface` (olduğu gibi al), sonra `is_callable`
    (sar). Sırasız yazılırsa arayüz uygulayan nesne gereksiz sarılır.
    `CallableComparer::__serialize()` → NotSupportedException (closure
    serileştirilemez; adlandırılmış ComparerInterface sınıfına yönlendir).
  - Yapısal ctor karşılaştırıcı 7 tipte. TEK KAYNAK DECISIONS 2.2 dağılımı
    (burada tip listesi YİNELMEZ — üç kopya üç ayrı bayatlama riski üretti,
    18.12.2026 denetiminde ikisi bayattı). Dağılım oradan okunur.
  - Per-call sıralama/filtreleme parametreleri `|callable` almaya devam eder
    (operasyonel, state bırakmaz, serileştirme kapsamı dışı — DECISIONS 2.10).
- **Dosya işlemlerinde arama bloklarını tam ve birebir ver.**
  [REVİZYON 18.12.2026: "her düzenleme sonrası `php -l`" kapsami daraltildi.
  Gerekçe: PHPStan (level 6, ignore'suz) ve phpunit parse hatasını zaten
  yakalar — parse edilemeyen dosyayla yeşil koşu mümkün değil. `php -l`
  yalnız TOPLU dönüşüm ve betik-içi yazımda, yani kapıların henüz
  çalıştırılmadığı adımda anlamlı.]
- **Test yazım kalıpları (18.12.2026'da handover'dan taşındı — tekrar yasağı,
  README §3):** döngüde `expectException` YOK (hata defteri 61); koleksiyon
  karşılaştırması `assertSame($a->toArray(), $b->toArray())`; throw kilitleri
  TİP düzeyinde; kilit SİLİNMEZ, yön değiştiyse tersine çevrilir + pozitif
  kontrol.
- **PHPStan kalıpları:** arayüz docblock tipi için sınıf dosyada `use`
  edilmeli; test namespaceinde `\RuntimeException`. Tip-deristiren
  `newTypedEnumerable`, tip-koruyan `newEnumerable`. Test fixture'i
  `Gek\Collections\Tests\` psr-4.
- **Motor birim testinde child seçimi Sözleşme taşır** (hata defteri 80); tamponlu
  motorda child-bağlantısı ≠ gövde-kaynağı (hata defteri 89).
- **PowerShell `>` UTF-16 yazar** — dosya yazmayı PHP/Python'a bırak; PS 5.1:
  `&&` YOK, `;` kullan (hata defteri 81).
- **Kullanıcı NVDA kullanır:** çıktı ve dokümanlarda ASCII sanatı YOK,
  hiyerarşik liste.
- **EOL kuralı (18.12.2026'da hata defteri 97 ile tek satıra indirildi):** depo
  standardı LF ve `.gitattributes` bunu zorlar; tek istisna `.gekasistan/`
  (CRLF). Bir dosya yazdıktan sonra EOL'u SADECE `.gekasistan/` içinde
  say. Geri kalan her yerde `.gitattributes` kefil. Anchor bulma ve komşu
  satır bütünlüğü kuralı duruyor (hata defteri 92).
- **PHPUnit 10 bu depoda docblock kalıbı kullanır** (`@dataProvider`,
  `@requires`); attribute YOK. Keşifte arayüz uygulayıcısı sayımı = reflection
  `implementsInterface` (grep değil — 13/10 envanter sayıları böyle doğrulanır).
- **Bench OLD koşusu:** worktree vendor'u KOPYALA + `composer dump-autoload`
  (junction YASAK); HER koşuda yükleme noktası `getFileName()` ile kanıtlanır
  (hata defteri 83). A/B worktree'i iş sonrası SİLİNİR — kalıcı depo değildir (98).
  A/B koşulmayan commit: gerekçeyi mesaja yaz.

---

## 2. Commit disiplini

- **Yeşil checkpoint commit'lenir:** üçlü kapı yeşil olmadan commit ATILMAZ
  (cwd=repo): `composer analyse` + `composer flow:check` +
  `vendor\bin\phpunit --no-coverage`. F.30'dan itibaren DÖRDÜNCÜ kapı:
  dokunulan yüzey intl kapısına dokunuyorsa
  `php -c C:\gekasistan\workspace\nointl\php.ini vendor\bin\phpunit --no-coverage`
  → 0 error 0 failure. Bu dördüncü kapı `composer check`'te TANIMSIZ
  (elle hatırlanıyor) — F.31'de CI ile birlikte script'e bağlanacak açık iş.
  Faz bitince commit + changelog (`changelog/YYYY-MM-DD.md`) maddesi.
- **Commit mesajı ASCII** (bayt düzeyi `ord($b[$i]) > 127`; U+2014 em-dash,
  U+00A7 § ve U+0131 ı tuzağı), gövde `git commit -F dosya`. Amend sonrası
  YENİ hash dokümana yazılır.
- **Toplu/betikli düzenlemeden sonra** `php -l` koş; tekil edit'te kapı
  komutları yeter (hata defteri 100). Test SAYISI takibi artık elle yapılmıyor:
  phpunit bir dosyayı parse edemezse zaten patlıyor; sayı düşüşü yalnız
  test SİLINDİĞİNDE sessiz kalır — onu da `git diff --stat` gösteriyor.
- Büyük çoklu edit'ten sonra dosyayı BAŞTAN OKU ve `git diff --stat` ile
  kontrol et (2026-10-01'deki REFACTOR-PLAN edit kazası dersi).
- Commit mesajı formatı (mevcut seriden): `<faz>: <özet> — <detay>`.

---

## 3. Hata defteri AYRILDI (18.12.2026)

Numaralı tuzak kayıtları artık `ERRORS.md` içinde (BÖLÜM A: tuzaklar ve araç
davranışları, 100 madde; BÖLÜM B: doğrulanan buglar, DECISIONS §6'dan taşındı).

Gerekçe: bu dosya 1085 satırdı, 950'si hata defteriydi. Çalışma kuralları her
oturumda baştan okunur; hata defteri ARANIR. İkisi aynı dosyada olunca okuma
maliyeti 8 katına çıkıyordu.

Bu dosyada kalan: §1 çalışma kararları, §2 commit disiplini.
Atıf biçimi değişmedi: `hata defteri 97` → ERRORS.md BÖLÜM A madde 97.
`bug 10` → ERRORS.md BÖLÜM B.

