# OTURUM DEVRİ — GekCollections

> Son güncelleme: 23.12.2026 gecesi (**DOKÜMAN YAPISI GEÇİŞİ YARIM — aşağıda
> "YARIM İŞ" bölümü, oradan devam edilecek**).
>
> Bu dosya SABİT commit hash'i TAŞIMAZ. Güncel HEAD için tek kaynak
> `git log --oneline -3`.

## Neredeyiz — 3b BİTTİ, 3c'den devam

3b (src'den ölü atıfların silinmesi) **commit'lendi ve dört kapı üstünde
koştu**: analyse 0 hata, flow:check 32 akış, intl'li 1930 test, intl'siz
1875 test, 0 error 0 failure. Girinti kazası ölçümü: `git diff -- src` satır
sayısı == `git diff -w -- src` sayısı (5820 == 5820), yani bosluk/girinti
kazası yok. HEAD ve son commit'ler için `git log --oneline -3`.

**İlk iş: 3c — `tests/`'den sayısal karar atıflarını sil.** Kural `src/`'den
farklı: orada `madde X.Y` **ve** `F.NN` faz kodları silindi; `tests/`'de
yalnız `madde X.Y` / `DECISIONS X.Y` silinecek, **faz kodları KALACAK**
(arşiv silinmiyor, taşınıyor; repoyu klonlayan `phases/`i görebilir).
Hazır araçlar `C:\gekasistan\workspace\` altında duruyor: `atif_sil.py`
(içinde `with_faz` bayrağı var — `tests` için False), `madde_buyukM.py`
(case-insensitive ikinci geçiş), `gercek_bozulma.py` (delta tabanlı kırılma
taraması). Bu üçü 3b'de kullanıldı ve işe yaradı; yeniden yazma.

3c'nin bilinen tuzakları (3b'de tek tek yaşandı, PITFALLS'a yazılmalı):
- Regex **case-insensitive** koşulmazsa "Madde X.Y" (büyük M) sessizce
  kaçıyor — 3b'de 74 satır böyle kaçtı ve ilk "kalan: 0" raporu yanlış oldu.
- Satır içi bosluk daraltması (`re.sub(r"  +", " ", ...)`) **satır
  başındaki girintiye uygulanırsa** girinti kazası üretir; hiçbir kapı
  yakalamaz. Ölçüm: `git diff` == `git diff -w` satır sayısı.
- Otomatik dönüşümün bırakığı yetimler ("X'dan beri" → "beri", "… yeni
  yuzeyi") otomatik taramayla bulunamıyor, salt okuyarak görülüyor.

## Neden `src/`'den her sayısal atıf silindi

Ölçüm: `git archive --format=tar HEAD` çıktısının tepesi
`['LICENSE', 'README.md', 'composer.json', 'src']` — 139 dosya.
`.gitattributes`'ta `/.gekasistan/ export-ignore` ve `/tests/ export-ignore`
var. Yani **kullanıcının gördüğü dağıtımda doküman hiç yok**; `src/`'deki
`madde 4.12` de `F.27-G2b` de kullanıcı için çözülemez.

Kullanıcı kararı (23.12.2026, oturum alıntısı: *"yayına çıktığımızda kodu
okuyan kullanıcılar için bu atıflar kafa karıştırıcı olacaktır. Kodun içinde
atıfın gösterdiği açıklamayı dokümanlarda bulamıyorsak o atıfı silelim"* ve
ardından *"faz kodları da silinsin"*).

Kural böylece ikiye ayrıldı:
- `src/` → `madde X.Y`, `DECISIONS X.Y` **ve** `F.NN` faz kodları silinir.
- `tests/` → sayısal karar atıfları silinir, **faz kodları kalır** (arşiv
  silinmiyor, taşınıyor; repoyu klonlayan `phases/`'i görebilir).

## YARIM İŞ — doküman yapısı geçişi

Yazılan iki dosya **commit'lendi**: `.gekasistan/CONVENTIONS.md` (160 satır,
tek çalışma kuralı kaynağı) ve `.gekasistan/PITFALLS.md` (228 satır, 105
maddelik eski hata defterinden süzülmüş 27 madde).

Eski üç dosya **henüz yerinde duruyor ve henüz kimse onları silmedi**:
`DECISIONS.md` (2083), `ERRORS.md` (1433), `DEVELOPMENT_GUIDELINES.md` (121).
Yani şu an iki paralel yapı var; bu geçiş hali, kalıcı değil.

Adım sırası ve durum:

| adım | iş | durum |
|---|---|---|
| 1 | CONVENTIONS.md yaz | ✅ commit'li |
| 2 | PITFALLS.md yaz | ✅ commit'li |
| 3a | `src/`+`tests/` sayısal karar atıflarını isimli karsiliga çevir | ✅ commit'li (199 atıf) |
| 3b | `src/`'den kalan ölü atıfları ve faz kodlarını sil | ✅ commit'li, dört kapı yeşil |
| 3c | `tests/`'den sayısal karar atıflarını sil (faz kodları KALACAK) | ⏳ hiç başlamadı (~84 satır) |
| 4 | `archive/` taşı: DECISIONS, ERRORS, DEVELOPMENT_GUIDELINES, phases/, changelog/ | ⏳ 3b+3c bitmeden yapılamaz |
| 5 | yeni `session_handover.md` + `.gekasistan/README.md` (tek sayfa indeks) | ⏳ |
| 6 | kök `README.md`'deki ölü DECISIONS atıflarını temizle (dağıtıma giriyor) | ⏳ |

3b'nin 3c'den, 3c'nin 4'ten önce bitmesi gerekiyor: arşiv taşıması
DECISIONS'ı yerinden edeceğini için, o dosyaya bakan ölü atıf kalmamalı.

## Bu oturumda öğrenilen ve PITFALLS'a yazılması gereken iki şey

**Toplu metin dönüşümünde girinti kazası hiçbir kapı tarafından yakalanmıyor.**
İkinci script'te `re.sub(r"  +", " ", new)` satırın TAMAMINA uygulandı ve
`     * ` → ` * ` yapan 86 satır üretti. PHPStan görmez (bosluk semantik
değil), testler görmez, `git diff --stat` görmez. Yakalayan tek şey `git diff`
ile `git diff -w` satır sayılarını karşılaştırmak. Düzeltme: bosluk
daraltmasını yalnız yorum işaretçisinden SONRASINA uygula.

**Regex'i case-sensitive yazmak sessiz eksik temizlik üretir.** `(?:madde|
DECISIONS)` kalıbı `re.I` olmadan koştu; **"Madde 3.6:" (büyük M) 74 satırı
hiç eşleşmedi** ve ilk "kalan: 0" raporum yanlış oldu. Doğrulama taraması
case-insensitive yapılmalı. Aynı aileden: `Madde` ile başlayan satırların
varlığı, taramanın `^` anchor'ı olmadığını da gösteriyor.

## Kalıcı kararlar (bu oturumda alındı)

- **İki temel kural** CONVENTIONS'ın başında: (1) "kullanıcı onayı" yazmak
  yasak, yazılabilecek tek şey oturumdaki alıntı cümlesi; (2) numaralı atıf
  yazmak yasak, atıf anlatılan şeyin adıyla yapılır. Gerekçe: eski DECISIONS
  60'dan fazla yerde "kullanıcı kararı" iddia ediyordu ve kullanıcı bunları
  hatırlamıyordu — F.30'daki "invariant fallback reddedildi" kaydı böyle yanlış
  çıktı.
- **Varsayılan sıralayıcı `invariant()` → `ordinal()`** (`BREAKING:` commit'li).
  Kullanıcı kararı. Gerekçe kodun içinde `Comparer::ordinal()` docblock'unda.
  Yan fayda: `new SortedSet/SortedDictionary/PriorityQueue`, `orderBy`,
  `max`/`min`, `Comparer::Default()` artık intl'siz makinede çalışıyor
  (ölçüldü, 9/9). ICU yüzeyi 5/5 temiz `NotSupportedException`.
- **PITFALLS append-only değil**: bayatlayan madde düzeltilir veya silinir.
  Eski defterin kendi kuralı kendi kendini zehirliyordu.
- **PITFALLS'ta "devir etiketi"**: 9 madde eski defterden ölçülmeden alındı,
  iki bölümün başında "yeniden doğrulanmadı, üzerinde çalışmadan önce ölç"
  yazıyor. Bilinçli borç, sessiz iddia değil.

## Kaldığımız yerden devam ederken okunacaklar

1. Bu dosya.
2. `git log --oneline -3` — HEAD ne, son commit'ler ne.
3. `.gekasistan/CONVENTIONS.md` — artık tek kural kaynağı.
4. İşe göre: tuzağa çarptıysan `PITFALLS.md`'de anahtar kelime ara
   (dosya baştan okunmaz); karar sorusu çıkarsa DECISIONS hâlâ yerinde ama
   **güvenilirliği kısmi** — son 6 maddesi canlı, eskisi bayat.

Değişmez çalışma kuralları burada yazılmaz, tekrar yasağı: CONVENTIONS.md.
