# GEKASİSTAN DOKÜMANTASYON REHBERİ (LLM İÇİN)







Bu dosya bir İNDEKS. İçerik taşımaz — hangi bilginin hangi dosyada olduğunu ve
o bilgiye ne zaman bakılacağını söyler. Kendi başına okunduğunda proje hakkında
hiçbir şey anlatmaması doğaldır; anlatması zaten yanlış.







Yapı 2026-10-11'de tek dosyalık `REFACTOR-PLAN.md`'dan taşınarak kuruldu;
18.12.2026'da rol dağılımı yeniden kuruldu (nedeni §5).







---







## 1. ROL HARİTASI — her dosya tek bir şeyi taşır







- `session_handover.md` — **ŞU AN NEREDEYİZ + SIRADAKİ İŞ.** Tek iş listesi
  burası. 120 satır tavanı. Her oturumun İLK ve tek zorunlu okuması.
- `archive/DECISIONS.md` — **NEDEN BÖYLE.** Kesinleşmiş tasarım kararları. 62 madde,
  11 bölüm. Karar çelişkisinde son söz burada.
- `project_structure.md` — **NASIL KURULU.** Statik mimari: arayüz ağacı, motor
  seçimleri, config'ler, kapı komutları. Kodun haritası.
- `archive/DEVELOPMENT_GUIDELINES.md` — **NASIL ÇALIŞILIR.** §1 çalışma kararları, §2
  commit disiplini. 121 satır; her oturumda baştan okunabilir.
- `archive/ERRORS.md` — **NELERE ÇARPTIK.** Hata defteri. BÖLÜM A: tuzaklar ve araç
  davranışları. BÖLÜM B: doğrulanan buglar. Madde sayısı burada YAZILMAZ
  (hata defteri 98 — her yeni madde README'yi bayatlatıyordu): canlı sayım
  `archive/`ERRORS.md`` BÖLÜM A'nın en büyük numarası. BAŞTAN OKUNMAZ,
  `archive/ERRORS.md` BÖLÜM A'nın en büyük numarası. BAŞTAN OKUNMAZ,
  ANAHTAR KELİMEYLE ARANIR. Aramadan önce baştaki İPTAL ÇİZELGESİ okunur —
  hangi madde hangi numarayla gölgelenmiş, orada. (18.12.2026 doğrulaması:
  101 maddenin 7'si geçersiz çıktı; eski madde gövdesi tek başına okununca
  tuzağa düşülür.)
- `archive/phases/F.<num>-<ad>.md` — **O FAZDA NE OLDU.** Kararın doğduğu yer:
  tartışma, benchmark, kanıt, alternatifler.
- `archive/changelog/YYYY-MM-DD.md` — **O GÜN NE YAPILDI.** Oturum kaydı, kapı kanıtı.







## 2. İŞE GÖRE YÖNLENDİRME — asıl tablo







Sol sütun başınıza gelirse, sağ sütunu okuyun. Sırasıyla.







- **Yeni oturum açtım** → `session_handover.md` (tamamı) + `git log --oneline -3`
  + `composer check`.
- **Kod yazacağım / metot ekleyeceğim** → `archive/`DEVELOPMENT_GUIDELINES.md`` §1 +
- **Kod yazacağım / metot ekleyeceğim** → `archive/DEVELOPMENT_GUIDELINES.md` §1 +
  `project_structure.md` ilgili arayüz satırı.
- **Bir davranışın nedenini soruyorum** → `archive/DECISIONS.md` ilgili madde; madde
  gerekçeyi taşımıyorsa onun `archive/phases/F.<num>` dosyası.
- **Yeni tip/metot/arayüz ekliyorum** → `archive/DECISIONS.md` §1 (envanter) + §2-§4
  (ilgili aile) + `project_structure.md` §3/§3b.
- **Karar vermem gerekiyor, emsal arıyorum** → `archive/DECISIONS.md` §2 (karşılaştırma),
  §3 (serileştirme), §4 (arayüz/stil), §11 (clone).
- **Bir tuzağa çarptım / komut beklenmedik davrandı** → `archive/`ERRORS.md``'de anahtar
- **Bir tuzağa çarptım / komut beklenmedik davrandı** → `archive/ERRORS.md`'de anahtar
  kelime ara (PHPStan, EOL, Docker, expectException, serialize, iterator,
  benchmark, PowerShell, worktree...). Bulamazsan işi bitir, dersi yeni numara
  olarak BÖLÜM A'ya ekle.
- **Test yazıyorum** → `archive/`DEVELOPMENT_GUIDELINES.md`` §1 (test kalıpları) +
- **Test yazıyorum** → `archive/DEVELOPMENT_GUIDELINES.md` §1 (test kalıpları) +
  `archive/`ERRORS.md``'de `expectException` / `dataProvider` / `docblock` ara.
  `archive/ERRORS.md`'de `expectException` / `dataProvider` / `docblock` ara.
- **Commit atacağım** → `archive/`DEVELOPMENT_GUIDELINES.md`` §2.
- **Commit atacağım** → `archive/DEVELOPMENT_GUIDELINES.md` §2.
- **Faz kapatacağım** → `archive/phases/F.<num>` `Durum:` satırı + changelog +
  `session_handover.md` §SIRADAKİ İŞ.
- **Yayın/CI/packagist işi** → `session_handover.md` §SIRADAKİ İŞ madde 2.
- **Açık iş bulacağım** → `session_handover.md` §SIRADAKİ İŞ. BAŞKA YERDE İŞ
  LİSTESİ YOKTUR (§9 ve §10 donduruldu).







## 3. OKUMA PROTOKOLÜ — ne kadar okunur







Baştan okunacak dosyalar: `session_handover.md` (her oturum),
`archive/`DEVELOPMENT_GUIDELINES.md`` §1-§2 (kod yazmadan önce).
`archive/DEVELOPMENT_GUIDELINES.md` §1-§2 (kod yazmadan önce).







Aranacak dosyalar: `archive/DECISIONS.md`, `archive/`ERRORS.md``, `project_structure.md`,
Aranacak dosyalar: `archive/DECISIONS.md`, `archive/ERRORS.md`, `project_structure.md`,
`archive/phases/*`. Bu dördünden birini baştan sona okumak neredeyse her zaman
yanlıştır — ilgili maddeyi, bölümü veya anahtar kelimeyi bulun.







Gerekçe: dört dosya toplam ~3400 satır. Hepsini baştan okumak oturum bağlamının
ciddi bir dilimini tüketir ve kurallara uymaya çalışan ajan asıl işi kaçırır.







## 4. DOSYA KURALLARI







- **`session_handover.md`:** 120 satır tavanı. Aşarsa taşan kısım changelog'a
  itilir. "Önceki:" yığını yoktur. Sayı/yol/istatistik KOPYALANMAZ, üreten
  kaynağa atıf verilir (hata defteri 98). Aynı kural **commit hash'leri** için
  de geçerlidir (19.12.2026): HEAD, son commit'ler, tag hedefi KOPYALANMAZ —
  üreten komut `git log --oneline -3` yazılır. Gerekçe ölçüldü: handover bir
  oturum boyunca üç kez kendi hash'ini düzeltti ve her seferinde bayatladı;
  düzeltme sırasında bir madde başlığı silindi (hata defteri 92 ihlali).
  Elde tutulan tek meşru hash: bir fazın KAPANIŞ hash'i — o değişmez, çünkü
  kapanan commit'in kendisi bir daha hareket etmez.
- **`archive/DECISIONS.md`:** append-only + madde içi REVİZYON/İPTAL notu; eski metin
  silinmez. Başlıktaki "Güncelleme:" tarih damgası HER düzenlemede yenilenir.
  **Madde tavanı 15 satır** — fazlası `archive/phases/` dosyasına (18.12.2026 kuralı;
  eski maddeler muaf). Etiketler: KARAR / İPTAL / ÖNERİ. Uygulama durumu
  başlıkta etiketle değil, parantezdeki commit hash'i ile belirtilir.
- **`archive/`ERRORS.md``:** append-only, yeni ders = yeni numara (BÖLÜM A'nın en
- **`archive/ERRORS.md`:** append-only, yeni ders = yeni numara (BÖLÜM A'nın en
  büyüğünden sonra). Eski madde silinmez ve düzeltilmez; hatalı çıktıysa yeni
  madde düzeltir ve eski numaraya atıf verir. Numara vermeden önce o numaranın
  BÖLÜM A'da var olduğu kontrol edilir (hata defteri 96).
- **`project_structure.md`:** yalnızca yapısal kod değişikliğinde güncellenir.
  Test istatistiği, ghost sayısı, tarih bazlı durum, iş listesi GİRMEZ.
- **`archive/phases/`:** `Durum:` satırı `AÇIK`, `KAPALI (tarih, commit)` veya
  `DONDU (hedef, gerekçe)`. KAPALI dosyanın GÖVDESİ donar; **`Durum:` satırı
  donmuş değildir** — faz kapandığı oturumda, kaçırıldıysa sonraki ilk oturumda
  KAPALI'ya çekilir. Kapanan fazın gövdesine düzeltme yazılmaz, changelog'a
  yazılır.
- **`archive/changelog/`:** `YYYY-MM-DD.md`. Günün dosyası yoksa oluşturulur, varsa
  sona eklenir. Commit hash'leri buraya yazılır; çapraz doğrulama hash ile.







## 5. YASAKLAR VE NEDENLERİ







- **İş listesi üç yere yazılmaz.** §9 (DECISIONS açık kalanlar) ve §10
  (README'ye yazılacak cümleler) 18.12.2026'da DONDURULDU; tek iş listesi
  handover'da. Üç liste üç farklı şey söylüyordu.
- **Aynı içerik başka dosyada tekrarlanmaz.** Kuralın uygulanma biçimi
  (18.12.2026): kuralın TAMAMI tek dosyada yaşar, diğerleri tek cümlelik özet +
  atıf taşır. Özet bayatladığında en azından fark edilir; üç tam kopya fark
  edilmeden bayatlar (ctor karşılaştırıcı kuralının üç kopyasının ikisi öyle
  bayattı).
- **Kök dizine geçici dosya bırakılmaz;** yedek
  `C:\gekasistan\workspace\_yedek-<tarih>\` altında. `.bak-*` dosyaları
  `archive/phases/` ve `archive/changelog/` içinde barındırılmaz.
- **Sayı ve yol sabitlenmez.** Ghost sayısı, worktree yolu, test istatistiği →
  üreten komuta atıf (hata defteri 98).
- **Eski tek-dosya yapısına dönülmez.** 18.12.2026'da DECISIONS 2000 satıra,
  DEVELOPMENT_GUIDELINES 1085 satıra (950'si hata defteri) ulaşmıştı; her yeni
  bilgi "zaten her şeyi anlatan" dosyaya yazılmak zorunda kalıyordu. Bölünme bu
  yığılmayı durdurmak için yapıldı, estetik için değil.







## 6. BU KLASÖRÜN REPO DURUMU







`.gekasistan/` 18.12.2026'dan beri gitignore'da DEĞİL — repoda, ama
`.gitattributes` içindeki `/.gekasistan/ export-ignore` sayesinde Composer
dist/Packagist dağıtımına girmez. Yani: geliştirici klonunda var, kullanıcı
paketinde yok. Kök `README.md`'deki "DECISIONS madde X" atıfları bu sayede
geliştirici için çözülebilir.






