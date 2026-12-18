# OTURUM DEVRİ — GekCollections

> Son güncelleme: 18.12.2026 (**dokümantasyon denetimi bitti + commit**).
> Kod commit'i YOK (HEAD `b47ce8f`); bu oturum yalnız dokümantasyon + bir
> config değeri. Yapılanlar: DECISIONS.md `.gekasistan/` altına taşındı; hata
> defteri `ERRORS.md`'e ayrıldı (Guidelines 1085 → 121 satır); etiket sistemi
> KARAR/İPTAL/ÖNERİ'ye indirildi; DECISIONS §6/§8 taşındı-kaldırıldı, §9-§10
> DONDURULDU; `.gekasistan/` gitignore'dan çıkarıldı (repoda, `export-ignore`
> ile dağıtımda değil); 101 maddenin tamamı ölçüldü → 7'si geçersiz (hata
> defteri 101/102/103); F.26-F3 ReadOnly RED (DECISIONS 4.13); F.33/F.34
> açıldı; `phpstan-flow.neon` `phpVersion` 80200 → 80500 (muhafız 32/32).
> koşullu yetenek kapısı (`IntlSupport` + `NotSupportedException`), `Comparer`
> Collator LAZY, composer'dan silindi → suggest. intl'siz kanıt koşusu
> SABİT-NOKTA: phpunit OK (0 error/failure, 396 skip). v1.0.0 tag'i yanlış
> yerden SİLİNDİ (madde 9.9 kapandı; tag yayın anında atılır). Detay:
> `phases/F.30-ext-intl-opsiyonel.md` (KAPALI) + `changelog/2026-12-12.md`.
> **Başlamadan önce:** `git log --oneline -3` ile HEAD'i buradaki hash ile
> karşılaştır; farklıysa ilk iş senkronizasyon.

## KUZEY YILDIZI — DECISIONS.md

Tek kaynak: `.gekasistan/DECISIONS.md` (repo İÇİNDE ve git'te). 18.12.2026'da
`C:\gekasistan\workspace\DECISIONS.md`'den buraya taşındı — eski yol GEÇERSİZ
(hata defteri 99). YAZILABİLİR: yedek `workspace\_yedek-<tarih>\` altına +
EOL/UTF-8 koru + append-only + yapısal yerleşim kontrolü + 15 satır madde
tavanı (DECISIONS başlığındaki YAZIM KURALI). Kod okumadan önce ilgili maddeyi
oku; çelişki çıkarsa DECISIONS
kazanır ve changelog'a ders yazılır. Son notlar: 8 REVİZYON + 9.9 KAPANIŞ
(12.12 — F.30 ext-intl koşullu yetenek; tag silindi); 2.16 F.29 REVİZYONU
(11.12 — eşitlik kapısı AsEnumerable); 1.9 KAPANIŞ NOTU (11.12 — PQ);
2.29 G6d KAPANIŞ NOTU (18.11 — ESKİ davranış kilit değildir dersi).

## Şu anki durum

- Git (lokal, `main`): HEAD `b47ce8f` (F.30 ext-intl kapısı); öncekiler
  `b6a73e1` F.29 eşitlik kapısı, `d421e38` F.28-G7 devir. Working tree
  `.gekasistan/` + `.gitignore` + `.gitattributes` düzenlendi, commit BEKLİYOR.
  `.gekasistan/` artık ignore'da DEĞİL (18.12.2026) — ilk `git add` ile repoda.
  Remote TANIMSIZ. TAG YOK (bilinçli —
  yayın anında atılır).
- **TÜM FAZLAR KAPALI.** F.30 (ext-intl), F.29 (eşitlik kapısı), F.28 (G0..G7),
  F.27 (G0..G6c-4 + G6d borç), F.21-F.25 (dondu), F.26 (F1+F2+F3 — F3 ReadOnly
  RED, DECISIONS 4.13). AÇIK olan tek şey yeni iş fazları: F.32, F.33, F.34
  (aşağıda §SIRADAKİ İŞ).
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

## SIRADAKİ İŞ — TEK İŞ LİSTESİ burasıdır

> DECISIONS §9 ve §10 18.12.2026'da DONDURULDU: yeni açık iş buraya yazılır,
> oraya değil. Üç ayrı iş listesi üç farklı şey söylüyordu (hata defteri 98).

1. **Dokümantasyon denetimi BİTTİ** (18.12.2026) — 101 madde ölçüldü, 7'si
   geçersiz (hata defteri 101/102/103). Ayrıntı: changelog 2026-12-18.
2. **F.31 YAYIN HAZIRLIĞI + DOKÜMANTASYON — EN SON, yayına çıkmadan hemen
   önce** (kullanıcı kararı 18.12.2026; diğer tüm fazlar F.31'den önce).
   İçerik (madde 9.10 "yayına hazır" tanımı): CHANGELOG.md (kök), CONTRIBUTING, SECURITY,
   `.github/workflows/ci.yml` (üçlü kapı + **intl'li/intl'siz matris** —
   yerel `-c nointl\php.ini` yöntemi CI'a), remote tanımlama + Packagist,
   yayın tag'i. EKLENDİ: DECISIONS §10 listesi README'ye karşı diff'lenip
   tüketilecek (43 maddenin 23'ünün README'de karşılığı yok, 18.12 ölçümü);
   dördüncü kapı (intl'siz phpunit) `composer check`'e bağlanacak.
3. **F.32 strict_types geriye dönük göçü** (DECISIONS 4.9 + 9.16): `src/`'de
   51 dosyada eksik — 10 koleksiyon sınıfının tamamı + Contracts + Exceptions
   + Iterators. Kör ekleme YASAK; dosya bazında + üçlü kapı.
4. **F.33 iç yapı görünürlüğü (bug 13'ün kalan ayağı)** — KARAR VERİLDİ: ayrı
   faz. 6 koleksiyonda iç yapılar public (`SortedSet::_items`,
   `Dictionary::_data/_chains/_count`, `HashSet::...`,
   `OrderedSet::_slots/_index/_chains/_nextSlot/_count`,
   `OrderedDictionary::_slotKeys/...`, `SortedDictionary::_keys/_values`).
   Ölçülen hasar: `$s->_items=['zzz','aaa']` sonrası `contains('a')` false,
   `min()` 'zzz' — sıralı invariant SESSİZ bozuluyor. DECISIONS 4.1 yasaklıyor,
   kod uygulanmamış. `PriorityQueue` tek temiz örnek (hepsi private).
5. **F.34 `CollectionType`'a `PriorityQueue` case'i** — KARAR VERİLDİ: ayrı faz
   (DECISIONS 2.17'ye işlendi). Teknik soru: PQ `CollectionInterface`
   uygulamıyor (PQ-K2) → `toCollection` dönüş tipi + `$options` sözleşmesi PQ
   için ayrıca tanımlanmalı.
6. **F.26-F3 ReadOnly KAPANDI — RED** (18.12.2026, DECISIONS 4.13). ReadOnly
   eklenmiyor; v1.1+ gündemi. Yayın öncesi API yüzeyi genişletilmiyor.
7. **Async taşıma-kararı tartışması** — kod YOK (ana repoda 0 iz); harici
   prototip `C:\works\Projeler\Deneme-GekCollections` (61 dosya / 7132 satır,
   Fiber tabanlı, 0 test). v1.1+ gündemi; F.10 DONDU emsali.

Kalıcı kalıplar `ERRORS.md` BÖLÜM A'da — **son: 103 ARAÇLAR EOL DÖNÜŞTÜRMEZ**
(97/101'in (a) bendini geçersiz kılar), 102 TOPLU DOĞRULAMA (7 madde geçersiz:
14, 15, 24, 39, 45, 60, 78), 101 EOL, 100 KAPI TEKRARI, 99 DECISIONS REPODA,
98 SABİT SAYI BAYATLAR, 96 NUMARA ÇAKIŞMASI. Faz detayı changelog'da.

## Değişmez çalışma kuralları

BURADA YAZILMAZ (tekrar yasağı; blok DEVELOPMENT_GUIDELINES §1/§2'de).
Oturum başı protokolü — TAMAMI okunacak dosya sayısı: 1 (+ iş başına 1):

1. Bu dosya (handover) — neredeyiz, sıradaki ne.
2. `git log --oneline -3` → HEAD üstteki hash ile aynı mı?
3. `composer check` → üçlü kapı.
4. Sonra İŞE GÖRE tek dosya: karar → DECISIONS ilgili madde; kod yazarken
   kural → DEVELOPMENT_GUIDELINES §1-§2; tuzağa çarptım → ERRORS.md'de
   ANAHTAR KELİME ARAMA (dosya baştan okunmaz); mimari → structure.
5. Oturum sonu: changelog + burası güncellenir (120 satır tavanı).
