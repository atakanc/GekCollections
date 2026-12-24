# F.26 — Küçük borçlar (F işi, sabit sıra — kullanıcı kararı 26.10)

Durum: KAPALI (18.12.2026 — F3 RED kararıyla son ayak kapandı; kod commit'i
YOK, karar belgesi işi). Alt fazlar: F2 `b12168f` (KAPANDI 11.11), F1 `1b9d487`
(KAPANDI 11.11), F3 (KAPANDI 18.12.2026 — RED, DECISIONS 4.13).

## Kapsam (session_handover SIRADAKİ İŞ maddesi 1)

- **F1 — Grouping.php debug_backtrace anti-pattern'i** (madde 7.1
  tedavisi; LinkedList `1506e69` uygulandı, Grouping borçtu).
  Ön keşif (11.11): `__get`/`__set`/`__call` üçlüsü + `InternalAccessPerms
  = [Lookup, GroupedIterator]` satır 166/184/203. Lookup'un TÜM erişimi
  zaten public getter/setter üzerinden (`getNext/setNext/getHashCode/
  setHashCode/getHashNext/setHashNext/setKey/add`); src+tests taramasında
  magic tetikleyen doğrudan property erişimi SIR. Aday tedavi: magic üçlü
  + whitelist ÖLÜ KOD olarak silinir (asimetrik görünürlüğe bile gerek
  yok — kanıtla doğrulanacak). Yan keşif: Grouping `Iterator` uyguluyor
  (madde 4.1 + 4.12 ihlali) — aynı turda değerlendirilecek.
  **KAPANDI (11.11.2026, `1b9d487`):** Ön keşif doğru çıktı — magic üçlü +
  `InternalAccessPerms` ÖLÜ KOD olarak silindi (asimetrik görünürlük
  tedavisine gerek kalmadı; Lookup'un tüm erişimi public getter/setter).
  Iterator → IteratorAggregate + `yield from` generator gövde (madde 4.12);
  `$index` gezinti alanı kalktı. `@implements ArrayAccess<int,TValue>`
  generic eklendi (PHPStan missingType.generics). Test +2: yüzey kilidi
  (magic YOK, Iterator YOK, IteratorAggregate VAR, index YOK) + çift
  tüketim/iç içe tur (36 — self-Iterator tuzağında 3). Kapı: analyse 0 +
  flow 25/25 + 1297 / 158 392. **Yan kayıt (kapsam dışı):** GroupedIterator
  `getInnerIterator()` `source` döndürüyor ama gerçek iç iterator rewind'da
  üretilen `tempIterator` — madde 2.21 sahte-OuterIterator kriteri; motor
  iterator ailesi, ayrı değerlendirme.
- **F2 — EnumHelper test borcu: KAPANDI (11.11.2026, `b12168f`).**
  Test borcu olarak DEĞİL, kaldırma olarak kapandı. Karar: madde 2.27.
  Özet: sınıf-constant-enum döneminden kalma; sıfır tüketici; EnumTrait
  planı RED (trait helper'ın sarmalayıcısı olurdu; `asEnumerable()`
  tasarımı skaler harita üretip enum-instance semantiğini düşürüyordu;
  `wrap(cases())` zaten üstün kapı). Kapı: analyse 0 + flow 25/25 +
  1295/158 382 (baseline ile kimlik, göç yok).
- **F3 — ReadOnly koleksiyonlar:** ayrı değerlendirme (madde 2.20
  `AsReadOnly` RED emsali). Karar belgesi işi; kod işi değil.
  **ERTELENDİ (11.11 gece, kullanıcı onayı):** F.27 motor göcü arayüzü
  akıtır (Entry ailesi, KeyConflict, yeni terminal ailesi); salt-okunur
  kararı arayüz stabilize olduktan sonra daha sağlıklı. F3 F.27 kapanışının
  ardından aynı üç seçenekle (RED / kısmi asReadOnly / v1.1) ele alınacak.
  Değerlendirme seçenekleri (11.11 oturum sonu tartışması — KARAR
  BEKLİYOR): (1) RED + KAPAT — mevcut tasarım savunmalı (salt-okunur
  tipler mutasyonda NotSupportedException atıyor; Grouping/Lookup kanıtı
  F.26-F1); ReadOnly sarmalayıcı = ikinci tip ağacı + delegasyon, PHP'de
  dil-seviyesi garanti yok (`readonly` property koleksiyon İÇ mutasyonunu
  engellemez). (2) Kısmi: `asReadOnly()` modu — aynı tipler, mutasyonda
  throw; tüm tiplere "sessiz başarısızlık yerine exception" sözleşmesi
  yayar, sürpriz riski. (3) Ertele: v1.1, gerçek talep gelene kadar.

  **KAPANDI (18.12.2026, kullanıcı kararı): RED.** ReadOnly / `asReadOnly()`
  yüzeyi eklenmiyor; v1.1+ gündemi. Seçenek (1)'in gerekçesi kabul edildi —
  PHP'de `readonly` property koleksiyon İÇ mutasyonunu engellemez, yani
  dil-seviyesi garanti yok; eklenecek her sarmalayıcı ikinci bir tip ağacı ve
  delegasyon yükü. Yayın öncesi API yüzeyi genişletilmiyor: 1.0.0 sonrası
  kaldırmak sürüm kırar. Karar maddesi: DECISIONS 4.13. Sıralama notu: önce
  F.33 (iç yapı görünürlüğü, bug 13) — görünürlük sızıntısı varken salt-okunur
  görünümün anlamı yok.

## Dondurulmuş dersler

- (F2) "Planlanmış ama inşa edilmemiş trait", ölü internal kodu
  taşımanın gerekçesi olamaz. Sıfır tüketici + kök-nesil uyumsuzluğu =
  kaldırma (emsal zinciri: 2.24, 2.26, 2.19, F.15).
- (F2, araç dersi) ASCII probe bayt düzeyinde olmalı: `preg_match_all
  ('/[\x80-\xFF]/u')` kodpoint bazlı çalıştığı için UTF-8 çok-baytlı
  karakterleri yakalamıyor (yanlış-yeşil); `ord($b[$i]) > 127` döngüsü
  doğru kalıp.
