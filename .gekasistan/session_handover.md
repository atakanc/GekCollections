# OTURUM DEVRİ — GekCollections

> Son güncelleme: 19.12.2026 (**F.33 + F.34 KAPALI; sıradaki iş F.32**).
> Bu dosya SABİT commit hash'i TAŞIMAZ (hata defteri 98): güncel HEAD ve son
> commit'ler için tek kaynak `git log --oneline -3`.
> Bugün: A seçeneği (sabit HEAD'ler kaldırıldı, iş listesi onarıldı, üç
> `.bak-*` silindi) → F.33 yedi commit ile kapandı → F.34 keşifle açıldı,
> RED ile kapandı (kod değişmedi). F.33: 20 public iç alan `private` +
> DECISIONS 4.5 rename, kural 4.14, hata defteri 104 (dördüncü kapı altı
> commit atlandı). F.34: PQ `CollectionType`'a case OLARAK EKLENMEDİ —
> 18.12'nin "EKLENECEK" kararı ölçümle geri alındı (eleman tipi + BC
> dönüş tipi + options; DECISIONS 2.17 REVİZYON), hata defteri 105 (yokluk
> iddiası reflection ile kurulur). Kanıt: changelog 2026-12-19 OTURUM 2-3.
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
- **TÜM FAZLAR KAPALI.** F.34 (PQ terminal yüzeyi — KARAR RED, 19.12),
  F.33 (iç yapı görünürlüğü, 19.12), F.30 (ext-intl), F.29 (eşitlik
  kapısı), F.28 (G0..G7), F.27 (G0..G6c-4 + G6d borç), F.21-F.25 (dondu),
  F.26 (F1+F2+F3 — F3 ReadOnly RED, DECISIONS 4.13). AÇIK olan tek yeni iş
  fazı: F.32 (aşağıda §SIRADAKİ İŞ).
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
> stil işinden ve yayından ÖNCE gelir. F.33 (görünürlük) ve F.34 (terminal
> yüzeyi) bu ilkeyle F.32/F.31'den önce bitti; F.32 (strict_types) API'yi
> değiştirmez, F.31 (yayın) en son.

1. **F.32 strict_types geriye dönük göçü — SIRADAKİ İŞ** (DECISIONS 4.9 +
   9.16): `src/`'de 51 dosyada eksik — 10 koleksiyon sınıfının tamamı +
   Contracts + Exceptions + Iterators. Kör ekleme YASAK; dosya bazında +
   DÖRT kapı (madde 104: ilki değil, hepsi). Faz dosyası YOK — F.32
   açılırken `phases/F.32-strict-types.md` yazılır. RİSK NOTU:
   strict_types davranış değiştirir (koersiyon), A/B gerekirse madde 83.
2. **F.31 YAYIN HAZIRLIĞI — EN SON, yayına çıkmadan hemen önce** (madde 9.10
   "yayına hazır" tanımı): CHANGELOG.md (kök), CONTRIBUTING, SECURITY,
   `.github/workflows/ci.yml` (üçlü kapı + **intl'li/intl'siz matris** —
   yerel `-c nointl\php.ini` yöntemi CI'a), remote tanımlama + Packagist,
   yayın tag'i. EKLENDİ: DECISIONS §10 listesi README'ye karşı diff'lenip
   tüketilecek (43 maddenin 23'ünün README'de karşılığı yok, 18.12 ölçümü);
   dördüncü kapı (intl'siz phpunit) `composer check`'e bağlanacak.
3. **F.26-F3 ReadOnly KAPANDI — RED** (18.12.2026, DECISIONS 4.13). ReadOnly
   eklenmiyor; v1.1+ gündemi. Yayın öncesi API yüzeyi genişletilmiyor.
   F.33 ile birlikte `final` sınıf kararı da v1.1+'e ertelendi (4.14).
4. **Async taşıma-kararı tartışması** — kod YOK (ana repoda 0 iz); harici
   prototip `C:\works\Projeler\Deneme-GekCollections` (61 dosya / 7132 satır,
   Fiber tabanlı, 0 test). v1.1+ gündemi; F.10 DONDU emsali.

Kalıcı kalıplar `ERRORS.md` BÖLÜM A'da — **son: 105 YOKLUK İDDİASI
REFLECTION İLE KURULUR** (grep/IDE "go to implementations" bu depoda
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
