# F.32 — strict_types geriye dönük göçü

Durum: KAPALI (23.12.2026 — tek commit, `git log --oneline`de `F.32:` önekiyle).
`src/`'de 51 dosyaya `declare(strict_types=1)` eklendi; 130/130 strict. Tek
davranış etkisi `BitHelper::ToIntArrayLength` içinde düzeltildi. Kaynak:
DECISIONS 4.9 (karar 19.10.2026, uygulama bu faz).

## Kapsam (ölçüm 23.12.2026, faz öncesi)

`src/` 130 PHP dosyasının 51'inde `declare(strict_types=1)` yoktu. DECISIONS
4.9'daki 18.12 ölçümüyle birebir aynı — sayı bu fazda yeniden üretildi,
kopyalanmadı (hata defteri 98):

- `src/` kökü 16/19: 10 koleksiyon sınıfının tamamı + `Comparer`,
  `EqualityComparer`, `ComparisonEqualityComparer`, `StringEqualityComparer`,
  `CollectionType`
- `Contracts/` 12/12, `Exceptions/` 6/6, `Iterators/` 3/3
- `Utils/` 6/9 (`BitHelper`, `CollectionHelper`, `IntlSupport`, `KeyValuePair`,
  `LinkedListNode`, `Str`)
- `Enumerables/` 81 dosyanın 8'i

## Neden yayından önce (sıra ilkesinin asıl gerekçesi)

Handover "F.32 API'yi değiştirmez" diyordu — doğru ama eksik, bu fazda
düzeltildi. DECISIONS 4.9'un kendi araştırma bulgusu: strict mod, fonksiyonun
TANIMLI olduğu dosyanın ayarıdır, çağıranın değil. Dolayısıyla `declare`
eklemek, kütüphaneyi gevşek çağıran KULLANICI kodunu kırar (`$list->add("5")`
bugün sessizce `int`, bu fazdan sonra `TypeError`).

Sonuç: bu kırılma v1.0.0'dan önce olmak ZORUNDA. F.31'den sonra yapılsaydı
yayınlanmış sürümde BC-break olurdu. İkinci gerekçe: `Enumerables/` %90
oranda zaten strict'ti, yani yayına girecek paket tutarsızdı — LINQ zinciri
strict, koleksiyon sınıfları değil.

## Uygulama

Toplu ekleme, tek commit. Kör ekleme DEĞİL: her dosyaya elle müdahale
edilmedi ama sonuç kör de bırakılmadı — dört kapının tamamı hem ekleme
öncesi (temiz zemin) hem sonrası koşuldu.

Kalıp: `<?php` / boş satır / `declare(strict_types=1);` / boş satır / gövde.
Depoda zaten strict taşıyan 79 dosyanın 65'i bu kalıpta (ikinci en yaygın:
boş satırsız, 7 dosya). Yeni 51 dosya çoğunluk kalıbına uyduruldu.

Diff karakterizasyonu (commit öncesi doğrulandı): 51 dosyanın 50'sinde
`+2 / -0` — yani SADECE iki satır eklendi, hiçbir mevcut satırın sonu
oynanmadı. Beş dosyada `+3 / -0` (dosya başında `@noinspection` yorumu vardı,
`declare` ondan önce geldi). Altıncı farklı dosya `BitHelper.php`: `+5 / -1`,
içinde gerçek kod değişikliği var.

## Tek davranış etkisi: BitHelper::ToIntArrayLength

`floor()` float döndürür; gevşek modda `:int` dönüş tipine sessizce
sıkıştırılıyordu, strict mod bu örtük dönüşümü `TypeError` ile reddetti.
Test buldu: `UtilsTest::testToIntArrayLength` (`assertSame` tam tip bekliyor).

    TypeError: Return value must be of type int, float returned
    src/Utils/BitHelper.php:74

Çözüm `intdiv($n - 1, self::IntSize) + 1`. Kalıp DECISIONS değil KOD içinde
zaten vardı: `ChunkIterator::findCount()` yorumu aynı tuzağı anlatıyor
("`ceil()` float döndürür ve `?int` dönüş tipinde implicit çevirim
deprecation'i üretir") ve `intdiv` kullanıyor. Emsale uyuldu.

Eşdeğerlik PHP'de brute-force doğrulandı: `floor((n-1)/S + 1)` ile
`intdiv(n-1, S) + 1` `n = 1..200000` için `S = 64` ve `S = 32`de birebir aynı.
Davranış değişmedi, tip düzeldi.

Neden PHPStan yakalamadı: level 6 + `treatPhpDocTypesAsCertain: false` bu
örtük dönüşümü bildirmiyor; level 8 de bildirmiyor (aynı dosyada level 8
koşusu yalnız `list<int>` uyumsuzluğu verdi). Yani bu hata sınıfı yalnız
runtime'da görünür — göçün asıl kanıtı phpunit, analyse değil. Kalıp hata
defteri 106.

## Uygulama sırasında kaçınılan iki tuzak (hata defteri 107)

İkisi de dosyanın bayt akışını araç yerine elle kurmaya çalışmaktan çıktı ve
ikisi de ekranda görünmeyen bozulma üretti.

1. **EOL.** İlk denemede her dosyanın satırsonu "ilk satırında ne varsa" diye
   türetildi. `core.autocrlf=true` olduğu için worktree'de bazı dosyalar CRLF,
   index LF — sonuç 29 dosyada karma EOL ve `git diff`'te her satır değişmiş
   görünüyor (`\r` diff çıktısında görünmez). `git checkout -- src/` ile geri
   alındı. Doğrulama aracı `git ls-files --eol`; depo standardı LF olduğu için
   src/ yazarken soru "dosya hangi EOL'da" değil "hangi EOL'da olmalı".
2. **UTF-8.** DECISIONS.md'nin başlık damgası Python'da bayt literal ile
   değiştirilmeye çalışıldı; tek başına `\xfc` geçersiz devam baytı. Dosya
   211 KB'lık TEK SATIRA düştü. `git checkout` ile geri alındı, `edit_file`
   ile yeniden yapıldı.

Yan bulgu, kapsam dışı: DEVELOPMENT_GUIDELINES §1 "tek istisna `.gekasistan/`
(CRLF)" diyor ama `git ls-files --eol .gekasistan` dosyalar arası fark
gösteriyor — `ERRORS.md` worktree'de LF, `DECISIONS.md` ve `session_handover.md`
CRLF. Kural cümlesi tam doğru değil; çalışma kuralı olduğu için kullanıcı
kararı olmadan değiştirilmedi, hata defteri 107'ye not düşüldü.

## Kapı (madde 104'ün doğrudan uygulaması)

Faz dosyası DÖRT kapıyı tanımlar ve dördü de her adımda koşuldu:

1. `composer analyse` → [OK] No errors
2. `composer flow:check` → [YESIL] 32 akış
3. `vendor\bin\phpunit --no-coverage` → 1896 test, 0 error 0 failure
4. `php -c C:\gekasistan\workspace\nointl\php.ini vendor\bin\phpunit --no-coverage`
   → 1841 test, 0 error 0 failure

Üçüncü ve dördüncü koşu bitiş sayıları: intl'li 1896 / intl'siz 1841, skip 2 /
398. Bu iki sayı KOPYA DEĞİL, bu fazın kendi koşulardan geldi.

## Kapsam dışı bırakılanlar (bilinçli)

- `tests/` 73 dosyanın 29'unda hâlâ `declare` yok. Faz kapsamı `src/` idi
  (DECISIONS 4.9 "tüm `src/` dosyaları" diyor). Test tarafı BC riski taşımıyor;
  F.31'e ya da ayrı bir işe kalabilir.
- `tools/` 3/3 zaten strict, `bench/` PHP yok.
- Worktree EOL kalıntısı: `git ls-files --eol src` index'te 130/130 LF
  gösteriyor (doğru) ama worktree'de 18 dosya CRLF + 7 dosya mixed. Bunlar
  F.32'nin dokunduğu 51 dosyadan değil; `core.autocrlf=true` + eski checkout
  artığı. `.gitattributes` (`*.php text eol=lf`) commit'te normalize ediyor.
  Ayrı iş, F.32'yi ilgilendirmiyor.
