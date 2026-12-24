# ÇALIŞMA KURALLARI — GekCollections

> Bu dosya projenin **tek** çalışma kuralı kaynağıdır. Karar defteri, hata
> defteri ve faz arşivi burada tanımlanan kurallara tabidir.
>
> **İki temel kural — bunlar diğer her şeyden önce gelir. Kaynağı:**
> 23.12.2026 tarihli oturumda kullanıcı "kural referans kodları kafa karıştırıcı ve
> çoğu zaman neden bahsettiğini anlayamıyorum" ve "bu kadar karmaşıklaştırmaya
> gerek yok" dedi; önerilen iki kuralı "Tüm önerilerini onaylıyorum" ile kabul
> etti. (Bu satır kuralın kendisini ihlal etmez: bir KARARI değil, kuralın
> varlık sebebini alıntıyla belgeliyor.)
>
> 1. **"Kullanıcı onayı" yazmak yasaktır.** Bir kararın sana ait olduğunu
>    iddia eden hiçbir satır yazılamaz. Yazılabilecek tek şey kullanıcının o
>    oturumdaki **alıntı cümlesidir**. Alıntı yoksa "karar bekliyor" yazılır.
>    Gerekçe: eski DECISIONS.md 60'dan fazla yerde "kullanıcı kararı/onayı"
>    iddia ediyordu ve kullanıcı bunları hatırlamıyordu. Bir karar defterinin
>    tek işlevi "kim neye onay verdi"dir; o işlev güvenilmez hâle gelmişti.
>
> 2. **Numarasız atıf yazılır.** "madde 2.16", "hata defteri 104", "bug 13"
>    gibi bir sayıya bağlı atıf yazmak yasaktır. Atıf, anlatılan şeyin **adıyla**
>    yapılır: "eşitlik kapısı kararı", "dört kapı kuralı". Bir dosyadaki madde
>    numaraları yeniden adlandırılabilmeli; kod yorumları buna bağlanamaz.
>    Faz atfı serbesttir ama isimli olmak zorundadır: `F.27-G6c (motor göçü,
>    terminal yüzey)` — çünkü arşiv silinmiyor, taşınıyor.
>    **tests/ uygulaması (24.12.2026 örneklemesi, 419 faz satırı):** üç kalıp
>    isimli sayılır — `#region`/`#endregion` etiketi, satır içi parantezli ad,
>    `F.NN: anlatım` iki-nokta kalıbı. Dışlarındaki ~54 satır "F.NN ile"/"F.NN'un"
>    gibi ekli/geçiş kullanımıdır; dokunulmadı, borç olarak kayıtlı. tests/
>    arşiv repoda olduğundan bu atıflar ölü değil; kuralın kesinliği src/README
>    (dağıtım) içindir, tests/'te örneklemeye tabidir.

---

## İletişim ve çıktı

- Türkçe iletişim.
- Kullanıcı NVDA kullanır: çıktı ve dokümanlarda ASCII sanatı, kutu çizimi,
  tablo çizgisi YOK. Düz hiyerarşik liste.
- Kod tanımları, dosya yolları, komutlar ve hata mesajları çevrilmez.

## Dört kapı — her commit öncesi, hepsi

Kural: **bir faz dosyasının ya da commit mesajının saydığı kapı sayısı değil,
dördünün hepsi her commit'te koşılır.** Altı commit boyunca dördüncü kapıyı
atlamak mümkün olmuştu (F.33); kapıyı koşmamak, kapının yeşil olmasından
ucuz görünür çünkü sessizdir.

1. `composer analyse` — PHPStan level 6, ignore'suz, 0 hata
2. `composer flow:check` — tip akışı muhafızı, beklenmeyen hata yok
3. `vendor\bin\phpunit --no-coverage` — 0 error 0 failure (intl'li)
4. `php -c C:\gekasistan\workspace\nointl\php.ini vendor\bin\phpunit --no-coverage`
   — 0 error 0 failure (intl'siz)

Kapı 4 zorunludur çünkü ext-intl **opsiyonel** bir yetenektir ve intl'siz
koşumda atlanan test sayısı intl'liden çok farklıdır; "yeşil" iki farklı
anlama gelir. Dördüncü kapı `composer check`'te tanımlı DEĞİLDİR; yerelde
elle hatırlanır. **CI matrisi kuruldu (24.12, `.github/workflows/ci.yml`,
F.31):** `intl: [false, true]` matrisi iki bacak — intl'siz bacak dördüncü
kapıyı, intl'li bacak üçüncü kapıyı taşır; aynı PHP 8.5, tek fark ext-intl.
CI yeşil olmadan main'e push anlamsızdır; yerel dört kapı commit öncesinde
koşulmaya devam eder.

Kapıların zaten yaptığı kontrolü ayrıca kural olarak yazma (ör. "her dosya
değişikliğinden sonra `php -l` koş"). Parse edilemeyen bir dosyayla PHPStan
yeşil koşamaz. `php -l` yalnız **toplu/betikli düzenlemeden sonra**, yani
kapıların henüz koşmadığı adımda anlamlı.

## Kanıt disiplini

- **Yokluk iddiası en tehlikeli iddiadır ve yapısal olarak kurulur.** Arama
  (grep, Select-String, IDE "go to implementations") yalnız YER bulur;
  "bulamadım" cümlesi "yok" demek değildir. Bir üyenin var/yok iddiası
  `ReflectionClass`/`ReflectionMethod` ile kurulur. Bu depoda `Enumerable`
  15 trait'e bölünmüştür ve birçok metodun gövdesi kendi sınıf dosyasında
  değildir — dosya-temelli arama sistematik yanlış-negatif üretir. Arama
  case-insensitive koşulmalı: PHP metod adlarını case-insensitive çözer,
  `function Empty` `function empty` aramasıyla bulunmaz.
- **Dokümana sabit sayı, yol veya commit hash'i yazılmaz** — üreten komut
  yazılır (`git log --oneline -3`, `git ls-files --eol`). Bir oturum içinde
  üç kez kendi hash'ini düzeltmek zorunda kalan bir doküman bayattır.
- **Bir şeyi çalıştırmadıysan çalıştırmış gibi yazma.** Çalıştıramadığın şeyi
  "çalıştıramadım, çünkü X" diye bildir.
- **Kopya iddiadır, kanıt değildir.** A/B karşılaştırmasında OLD tarafının
  autoload ağacı fiziksel olarak OLD commitine ait olmalı (junction YASAK —
  ana repodan yeni sınıfı yükleyip sahte "hızlı" ölçer); her koşuda yükleme
  noktası `ReflectionClass::getFileName()` ile doğrulanır.

## Dosya düzenleme

- **EOL'u asla worktree'den türetme.** `core.autocrlf=true` olduğu için
  worktree'deki bazı dosyalar CRLF, index LF'dir. Depo standardı LF ve
  `.gitattributes` bunu zorlar. Bir dosyanın gerçek EOL'unu öğrenmenin tek
  yolu `git ls-files --eol <yol>` — `i/lf w/crlf` ayrımını gösteren tek komut
  bu. `.gekasistan/` içinde dosyalar arası fark vardır (bazıları LF, bazıları
  CRLF): "`.gekasistan/` CRLF'dir" genellemesi doğru değil, sorulur.
- **Metin dosyasının içeriğini bayt literal ile kurma.** Geçersiz bir devam
  baytı dosyayı tek satıra düşürür ve bu ancak okumaya çalışınca anlaşılır.
  `edit_file` / `edit_file_multiple` kullan. Elle yazdıysan tek satırlık
  doğrulama zorunlu: `open(p, encoding="utf-8").read()`.
- **Toplu/betikli düzenlemeden sonra** dosyayı baştan oku ve `git diff --stat`
  ile kontrol et. Tek satır anchor bir cümlenin parçasına denk gelebilir;
  ekleme noktası bulunca komşu satırların bütünlüğü kontrol edilir.
- Bulk metin dönüşümünde `preg_replace` replacement string KULLANMA —
  `preg_replace_callback` kullan (`$1` referans olarak yorumlanır).
- Kök dizine geçici dosya bırakılmaz; geçici iş `C:\gekasistan\workspace`
  altında, yedek `workspace\_yedek-<tarih>\` altında. Kaynak kod dosyası
  silmek kullanıcı kararıdır.

## Test yazım kalıpları

- Döngüde `expectException` YOK — ilk fırlatma testi bitirir, geri kalanı
  hiç koşmaz. Döngü içinde `try/catch` + `fail()` yaz.
- Koleksiyon karşılaştırması `assertSame($a->toArray(), $b->toArray())`.
  `assertEquals($koleksiyon, ...)` KULLANILMAZ — döngüsel halka grafiği PHP
  `==` karşılaştırmasında "Nesting level too deep" üretir.
- Kilit SİLİNMEZ, yön değiştiyse tersine çevrilir + pozitif kontrol eklenir.
  Bir sözleşme revizyonu, revize ettiği testi de günceller; "test geçiyor"
  revize sözleşmeyi kanıtlamaz.
- **Singleton varsayımı kanıt ister.** Kimlik yerine davranış kilidi yaz: bir
  nesnenin cached olduğunu varsayan `assertSame`, cache'i kaybeden bir
  `__unserialize` yolunda sessizce yanlış davranışı onaylar.
- Arayüz uygulayan anonim test fixture'ı yazarken arayüzün TÜM ata arayüzleri
  sayılır — PHPStan yakalamaz, class yükleme anında fatal verir.
- PHPUnit 10 bu depoda docblock kalıbı kullanır (`@dataProvider`, `@requires`);
  attribute YOK. Annotation mevcut docblock'un İÇİNE yazılır; bitişik ikinci
  docblock bloğu karartır.
- Bir testin gerçekten neyi koruduğunu tek satırda yaz. Test SAYISI takip
  edilmez: phpunit bir dosyayı parse edemezse zaten patlıyor, sayı düşüşü
  yalnız test silindiğinde sessiz kalır — onu `git diff --stat` gösteriyor.

## Doccomment / anlatı ayrımı (24.12.2026'da kuruldu, PriorityQueue.php
ile oturuldu, 40+ dosyada uygulandı)

- **Doccomment (`/** ... */`) İNGİLİZCE yazılır.** IDE'nin gösterdiği
  yönlendirme yüzeyi budur: tek cümle özet + `@param`/`@return`/`@throws`
  sözleşmesi. Türkçe anlatı docblock'un içine GÖMÜLMEZ.
- **Uzun Türkçe anlatı (`/* ... */`), dosya başına tek blok** olarak
  docblock'un HEMEN ÜSTÜNE yazılır ("Gelistirici anlatti — <Sinif/metot>
  (Türkçe)." başlığıyla). İçerik serbest: motor gerekçesi, ölçüm, emsal.
- **Ardışık üç satırdan fazla `//` yorumu `/* ... */` bloğuna çevrilir**
  (ekran okuyucuda rahat okunma kararı).
- **TR karakter taraması false-positive üretir:** İngilizce cümle içindeki
  'ı'/'İ'/'ç' ÖRNEKLERİ (Str.php, Comparer.php,
  StringEqualityComparer.php) taramaya takılır. Ölçüt: TR karakteri + Türkçe
  FONKSİYON kelimesi birlikte; yalnız karakter değil.
- Bu kural 24.12.2026'da 40+ dosyada uygulandı; `tests/` KAPSAM DIŞI
  (oradaki yorumlar geliştirici anlatısı, doccomment işi yalnız `src/`).

## Kod yazarken

- Yeni metot/generik eklerken tip akışını probe ile doğrula; "PHPStan yeşil"
  tek başına hiçbir şey kanıtlamaz (argsız PHPDoc, parent generic'ini ezer).
- Ctor karşılaştırıcıda kural: EŞİTLİK tarafı
  ctor'da callable YASAK (iki ayaklı: equals + getHashCode, callable hash
  taşımaz). SIRALAMA tarafı callable SERBEST, otomatik `CallableComparer`'a
  sarılır. Sarmalama önceliği: önce `instanceof ComparerInterface`, sonra
  `is_callable` — sırası yanlışsa arayüz uygulayan nesne gereksiz sarılır.
- Bir sınıf/arayüz silerken tarama kapsamı `src + tests + tools`. Kapıların
  hiçbiri `tools/` analiz etmiyor (PHPStan `paths: [src]`, phpunit `tests/`),
  komut satırındaki `use` bildirimi ise yükleme anında patlar ve testte
  yakalanmaz. Silme sonrası `composer benchmark` ve `php tools/*.php` elle
  bir kez koşulur.
- Internal bir trait/helper silerken kullanıcı seti proje geneli taranır.
- Motor birim testinde child seçimi Sözleşme taşır; tamponlu motorda
  child-bağlantısı ile gövde-kaynağı farklı şeylerdir.
- `asEnumerable()->where(...)` açık geçişi resmî API; `toArray()` tek
  yapısal terminal.

## Commit disiplini

- Yeşil checkpoint commit'lenir; dört kapı yeşil olmadan commit ATILMAZ.
- **Commit mesajı ASCII** (`ord($c) > 127` olan hiçbir bayır). Em-dash, `§`
  ve `ı`/`İ` tuzağı: mesajı yazdıktan sonra ASCII taraması koş, sonra commit.
  Gövde `git commit -F <dosya>` ile verilir.
- Format: `<faz veya bulgu>: <özet> — <detay>`. Davranış değiştiren commit
  `BREAKING:` ile başlar.
- A/B koşulmayan commit: gerekçesini mesaja yaz.
- Faz bitince commit + changelog maddesi. Kötü iş: `git diff` + `git checkout
  -- <dosya>`.

## Bu dosyaya madde ekleme kuralı

Bir madde ancak üçünü birden karşılıyorsa girer: (1) tekrarlanabilir bir
tuzak ya da kalıcı bir çalışma kararı, (2) bir kerelik faz işi değil, (3)
bugün doğrulanmış. Doğrulama tarihi olmayan madde giremez. **Append-only
değildir**: bayatlayan madde düzeltilir veya silinir. Geçmiş gerekçesiyle
kalmak zorunda değildir — git geçmişi orada.
