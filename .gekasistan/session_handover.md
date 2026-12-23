# OTURUM DEVRİ — GekCollections

> Son güncelleme: 23.12.2026 (**F.32 KAPALI; sıradaki iş F.31 — yayın hazırlığı**).
> Bu dosya SABİT commit hash'i TAŞIMAZ (hata defteri 98): güncel HEAD ve son
> commit'ler için tek kaynak `git log --oneline -3`.
> Bugün: F.32 tek commit ile kapandı — `src/`'de 51 dosyaya
> `declare(strict_types=1)`, artık 130/130 strict. Tek davranış etkisi
> `BitHelper::ToIntArrayLength` (`floor()` float döndürüyordu, `:int` dönüş
> tipinde TypeError; çözüm `intdiv`, emsal `ChunkIterator::findCount`).
> Hata defteri 106 (float döndüren matematik + tipli dönüş — PHPStan level
> 6/8 yakalamıyor, yalnız test görür) ve 107 (EOL'u worktree'den türetme,
> UTF-8'i elle encode etme; F.32 sırasında iki kez ölçüldü). DECISIONS 4.9
> REVİZYON: maddenin "§9.16" atfı GEÇERSİZ (§9 donduruldu, madde hiç
> yazılmadı) ve "göçün riski davranış değil" cümlesi YETERSİZDİ — strict mod
> tanımlı dosyanın ayarı olduğundan `declare` eklemek gevşek çağıran KULLANICI
> kodunu kırar, yani dış yüzeyde BC-break. Kanıt: `phases/F.32-strict-types.md`
> + changelog 2026-12-23.
> Önceki oturum (19.12): F.33 yedi commit ile kapandı (20 public iç alan
> `private`, DECISIONS 4.14, hata defteri 104); F.34 keşifle açıldı, RED ile
> kapandı — PQ `CollectionType`'a case OLARAK EKLENMEDİ (DECISIONS 2.17
> REVİZYON, hata defteri 105). Kanıt: changelog 2026-12-19 OTURUM 2-3.
> **Başlamadan önce:** `git log --oneline -3` + `composer check` + intl'siz
> phpunit (madde 104 — dört kapı, ilki değil).

## KUZEY YILDIZI — DECISIONS.md

Tek kaynak: `.gekasistan/DECISIONS.md` (repo İÇİNDE ve git'te). 18.12.2026'da
`C:\gekasistan\workspace\DECISIONS.md`'den buraya taşındı — eski yol GEÇERSİZ
(hata defteri 99). YAZILABİLİR: yedek `workspace\_yedek-<tarih>\` altına +
EOL/UTF-8 koru + append-only + yapısal yerleşim kontrolü + 15 satır madde
tavanı (DECISIONS başlığındaki YAZIM KURALI). Kod okumadan önce ilgili maddeyi
oku; çelişki çıkarsa DECISIONS kazanır ve changelog'a ders yazılır. Son notlar:
8 REVİZYON + 9.9 KAPANIŞ (12.12 — F.30 ext-intl koşullu yetenek; tag silindi);
2.16 F.29 REVİZYONU (11.12 — eşitlik kapısı AsEnumerable); 1.9 KAPANIŞ NOTU
(11.12 — PQ); 2.29 G6d KAPANIŞ NOTU (18.11 — ESKİ davranış kilit değildir
dersi).

## Şu anki durum

- Git (lokal, `main`): HEAD ve son üç commit → `git log --oneline -3` (bu dosya
  bilinçli olarak sabit hash taşımıyor, hata defteri 98). Working tree temiz.
  Remote TANIMSIZ. TAG YOK (bilinçli — yayın anında atılır).
- **TÜM FAZLAR KAPALI.** F.32 (strict_types göçü, 23.12), F.34 (PQ terminal
  yüzeyi — KARAR RED, 19.12), F.33 (iç yapı görünürlüğü, 19.12), F.30
  (ext-intl), F.29 (eşitlik kapısı), F.28 (G0..G7), F.27 (G0..G6c-4 + G6d
  borç), F.21-F.25 (dondu), F.26 (F1+F2+F3 — F3 ReadOnly RED, DECISIONS 4.13).
  AÇIK olan tek iş: F.31 yayın hazırlığı (aşağıda §SIRADAKİ İŞ).
- ÇİFT KAPI DOĞRULANDI (intl'Lİ + intl'SİZ yeşil). Sayılar, INTL YÜZEY HARİTASI
  ve @requires envanteri burada DEĞİL (hata defteri 98: üreten kaynaktan okunur)
  → `changelog/2026-12-18.md` §5 + `phases/F.30-ext-intl-opsiyonel.md` (KAPALI).
  Yeniden üret: `composer check` + `php -c C:\gekasistan\workspace\nointl\php.ini
  vendor\bin\phpunit --no-coverage` (intl'siz ortam: WAMP php.ini kopyasında
  yalnız `extension=intl` pasif; üretici `workspace/probe_make_nointl_ini.php`).
- **EŞİTLİK KAPISI (F.29, DECISIONS 2.16 REVİZYON):** koleksiyon dalı
  `AsEnumerableInterface && \Traversable`; `eqCollection`/`hashCollection`
  imzası `\Traversable`; `count()` yalnız `instanceof Countable` O(1) KISAYOL.
  BİRLEŞTİREN İLKE: eşitlik tipin DIŞA-VERDİĞİ Sözleşmeyi görür. ASENUMERABLE
  ENVANTERİ 13 uygulayıcı (`ReconsumeContractTest` kilidi 13 — artık sınıf
  düzeyi @requires taşır, intl'siz atlanır).
- KÖPRÜ KODU SIFIR (src: derive/factoryOf/iteratorize/countFactoryOf = 0);
  KALICI KARARLARIN TAMAMI DECISIONS'TA (2.28 motor, 2.29 göç sözleşmesi,
  1.9 PQ-K1..K8) — burada özetlenmez (hata defteri 98).
- KOPYADAN ALINMAYACAK ÇÖP listesi: DECISIONS 2.28 + hata defteri 68.
- A/B: `tools/bench-enum-ab.php --root=<repo> --suit=flow|order|set`.
  Worktree: `m6b_old`/`f21_base` KALICI DEĞİL, artık YOK (`git worktree list`
  `prunable` gösteriyor; 18.12.2026 doğrulandı) — A/B gerekiyorsa yeniden
  oluşturulur (hata defteri 98). F.29/F.30
  A/B'siz kapandı: davranış/yetenek düzeltmesi, OLD tarafı YOK (madde 83).

## SIRADAKİ İŞ — TEK İŞ LİSTESİ burasıdır (sıra kullanıcı onaylı, 19.12.2026)

> DECISIONS §9 ve §10 18.12.2026'da DONDURULDU: yeni açık iş buraya yazılır,
> oraya değil. Üç ayrı iş listesi üç farklı şey söylüyordu (hata defteri 98).
> SIRA İLKESİ (19.12.2026 onaylı, uygulandı): API yüzeyini değiştiren işler
> stil işinden ve yayından ÖNCE gelir. F.33, F.34 ve F.32 bu ilkeyle F.31'den
> önce bitti. 23.12 DÜZELTME: eski metin "F.32 API'yi değiştirmez" diyordu —
> YANLIŞMIŞ. `declare(strict_types=1)` gevşek çağıran kullanıcı kodunu kırar
> (strict mod tanımlı OLAN dosyanın ayarıdır), yani F.32 bir dış-yüzey işiydi
> ve F.31'den önce bitmek ZORUNDAYDI. Sıra değişmedi, gerekçe düzeldi.

1. **F.31 YAYIN HAZIRLIĞI — SIRADAKİ İŞ, yayına çıkmadan hemen önce** (madde 9.10
   "yayına hazır" tanımı): CHANGELOG.md (kök), CONTRIBUTING, SECURITY,
   `.github/workflows/ci.yml` (üçlü kapı + **intl'li/intl'siz matris** —
   yerel `-c nointl\php.ini` yöntemi CI'a), remote tanımlama + Packagist,
   yayın tag'i. EKLENDİ: DECISIONS §10 listesi README'ye karşı diff'lenip
   tüketilecek (43 maddenin 23'ünün README'de karşılığı yok, 18.12 ölçümü);
   dördüncü kapı (intl'siz phpunit) `composer check`'e bağlanacak.
2. **F.26-F3 ReadOnly KAPANDI — RED** (18.12.2026, DECISIONS 4.13). ReadOnly
   eklenmiyor; v1.1+ gündemi. Yayın öncesi API yüzeyi genişletilmiyor.
   F.33 ile birlikte `final` sınıf kararı da v1.1+'e ertelendi (4.14).
3. **Async taşıma-kararı tartışması** — kod YOK (ana repoda 0 iz); harici
   prototip `C:\works\Projeler\Deneme-GekCollections` (61 dosya / 7132 satır,
   Fiber tabanlı, 0 test). v1.1+ gündemi; F.10 DONDU emsali.

Kalıcı kalıplar `ERRORS.md` BÖLÜM A'da — **son: 107 DOSYAYI BAYT DÜZEYİNDE
KENDİN YÖNETME** (EOL'u worktree'den türetme: `core.autocrlf=true` yüzünden
worktree CRLF, index LF — `git ls-files --eol` sorulur; UTF-8'i elle encode
etme: DECISIONS.md bir ara tek satıra düştü), 106 FLOAT DÖNDÜREN MATEMATİK +
TİPLİ DÖNÜŞ (PHPStan level 6/8 yakalamıyor, yalnız test görür), 105 YOKLUK
İDDİASI REFLECTION İLE KURULUR (grep/IDE "go to implementations" bu depoda
sistematik yanlış-negatif üretir: 1173 metodun 494'ünün gövdesi trait'te),
104 FAZ DOSYASININ SAYDIĞI KAPI HER COMMIT'TE KOŞULUR (F.33: dördüncü
kapı altı commit atlandı), 103 ARAÇLAR EOL DÖNÜŞTÜRMEZ (97/101'in (a)
bendini geçersiz kılar), 102 TOPLU DOĞRULAMA (7 madde geçersiz:
14, 15, 24, 39, 45, 60, 78), 101 EOL, 100 KAPI TEKRARI, 99 DECISIONS REPODA,
98 SABİT SAYI BAYATLAR, 96 NUMARA ÇAKIŞMASI. Faz detayı changelog'da.

## Değişmez çalışma kuralları

BURADA YAZILMAZ (tekrar yasağı; blok DEVELOPMENT_GUIDELINES §1/§2'de).
Oturum başı protokolü — TAMAMI okunacak dosya sayısı: 1 (+ iş başına 1):

1. Bu dosya (handover) — neredeyiz, sıradaki ne.
2. `git log --oneline -3` — HEAD'in NE OLDUĞU buradan okunur, bu dosya hash
   taşımıyor; changelog'un en son maddesiyle çelişki var mı diye bakılır.
3. `composer check` → üçlü kapı.
4. Sonra İŞE GÖRE tek dosya: karar → DECISIONS ilgili madde; kod yazarken
   kural → DEVELOPMENT_GUIDELINES §1-§2; tuzağa çarptım → ERRORS.md'de
   ANAHTAR KELİME ARAMA (dosya baştan okunmaz); mimari → structure.
5. Oturum sonu: changelog + burası güncellenir (120 satır tavanı).
