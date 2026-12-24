# OTURUM DEVRİ — GekCollections

> Son güncelleme: 24.12.2026 (**3c'nin otomatik kısmı bitti, kapılar yeşil;
> commit bekliyor**).
>
> Bu dosya SABİT commit hash'i TAŞIMAZ. Güncel HEAD için tek kaynak
> `git log --oneline -3`.

# OTURUM DEVRİ — GekCollections

> Son güncelleme: 23.12.2026 gecesi (**DOKÜMAN YAPISI GEÇİŞİ YARIM — aşağıda
> "YARIM İŞ" bölümü, oradan devam edilecek**).
>
> Bu dosya SABİT commit hash'i TAŞIMAZ. Güncel HEAD için tek kaynak
> `git log --oneline -3`.

## Neredeyiz — 3c otomatik kısım BİTTİ, commit bekliyor

`atif_sil.py tests` (with_faz=False) koşumdan working tree durumu:
18 dosyada +141/-141 satır; `tests/`-de `madde X.Y` / `DECISIONS X.Y`
kalması script RED listesine düştü, sonra üç yetim parantez açışı ELLE
düzeltildi (LinkedListTest, PriorityQueueTest, SortedSetTest — "(madde 60"
gibi satır-sonu tasmaları). **Dört kapı YEŞİL**: analyse 0 hata,
flow:check 32 akış, intl'li 1930 test, intl'siz 1875 test. Girinti kazası
ölçümü: `git diff -- tests` == `git diff -w -- tests` (1081 == 1081).

**İlk iş: bu değişikliği commit'le** (ASCII mesaj, `git commit -F`, dört kapı
commit öncesi yeniden koşulsuz commit ATILMAZ — koştu, kanıt yukarıda).

## SIRADAKİ İŞ — adım 4 TAMAM, 5-6 bekliyor

1. **Adım 4 BİTTİ (commit'i bekliyor):** DECISIONS, ERRORS,
   DEVELOPMENT_GUIDELINES, phases/, changelog/ → `.gekasistan/archive/`
   taşındı (66 rename, `git status` R). `.gekasistan/README.md` +
   `project_structure.md`'deki yol referansları archive/ onekli hale
   getirildi. Dört kapı yeniden yeşil.
2. **Adım 5:** `.gekasistan/README.md` tek sayfa indeks olarak yenilenebilir
   (252 satır — 18.12. yapısına ait; rol haritası artık CONVENTIONS/PITFALLS'a
   işaret etmiyor, eski üç dosya archive'ta). Kararı kullanıcı verecek:
   indeksi yeni yapıya göre yeniden yazmak yerine olduğu gibi bırakmak da
   meşru — archive zaten R haritasıyla kendini gösteriyor.
3. **Adım 6:** kök `README.md`'de 10 yerde `DECISIONS X.Y` / `madde X`
   atifi var (393, 753, 756, 803, 877, 1162. satırlar civarı). Bu dosya
   dağıtıma giriyor → atıflar isimli karşılığa çevrilmeli (3a kalıbı).
4. **tests/'de kalan 47 numerli karar atifi BİLİNÇLİ KORUNDU:** hepsi
   `tests/Enumerables/` ve `tests/Regression/` altında; DECISIONS/ERRORS
   artık `archive/`'da ama hâlâ repoda ve repoyu klonlayan bunları görüyor.
   Kural "arşiv silinmiyor, taşınıyor" olduğu için bunlar ölü değil.
   Silinmezse 3c'nin kapsamı genişler; karar kullanıcının.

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
