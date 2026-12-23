# HATA DEFTERİ — GekCollections (aynı taşlara çarpma)

> **Rol:** Çalışırken çıkılan tuzakların numaralı kaydı. Kod yazmadan önce
> TAMAMI okunmaz; ilgili anahtar kelimeyle ARANIR (PHPStan, Docker, EOL,
> expectException, serialize, iterator, benchmark, PowerShell...).
> **Eklenme kuralı:** append-only — yeni ders = yeni numara, BÖLÜM A'nın en
> büyüğünden sonra. Eski madde silinmez ve düzeltilmez; hatalı çıktıysa yeni
> madde düzeltir ve eski numaraya atıf verir.
> **Atıf biçimi:** `hata defteri 97` (BÖLÜM A) veya `bug 10` (BÖLÜM B).
> **Numara çakışması uyarısı (hata defteri 96):** 50, 51 ve 52 numaraları ikişer
> kez kullanılmıştır. Yeni madde eklerken o numaranın BÖLÜM A'da var olduğunu
> kontrol et; mevcut bir maddeye atıf yazarken numara + ilk üç kelime birlikte
> yazılır ("hata defteri 50 — Docker intl").
> **Numarasız maddeler:** BÖLÜM A'da dört madde numarasız kalmıştır (git
> log --pretty, Docker ro mount, PowerShell+CRLF markdown, bellek ayrı süreç).
> Bunlar numaralandırılmadı, başlıklarıyla anılır.
> 18.12.2026'da DEVELOPMENT_GUIDELINES.md §3'ten bu dosyaya taşındı; BÖLÜM B
> 18.12.2026'da DECISIONS.md §6'dan taşındı (bug kaydı karar değildir).

---

## İPTAL ÇİZELGESİ (18.12.2026 toplu doğrulama)

Append-only kuralı gereği geçersiz maddeler silinmedi. Hangi maddenin hangi
numarayla gölgelendiğini buradan oku — madde gövdesi tek başına okunduğunda
tuzağa düşülür.

- **3** → metninde GEÇERSİZ etiketi var (`Enumerable::convertToIterator` yok).
- **14, 15, 24, 39, 45, 60, 78** → **102** (bugün geçersiz veya yanlış
  yönlendirici; 24 ayrıca 100 ile çelişiyor).
- **48, 50(b), 52, 57** → **102 E** (koşullu/kısmen: bugün üretilemedi veya
  koşulu ortadan kalktı).
- **84** → **101** ve **103** (CRLF gerekçesi ölü; 103 araca ilişkin tüm
  iddiayı düzeltiyor).
- **87, 87b** → **97** ve **103** ("çalışma ağacı w/crlf" bugün yanlış).
- **97 (a) bendi** → **103** (araç LF dayatmıyor; içeriğe sadık).
- **101 (a) bendi ve "write_file kullanma" yasağı** → **103** (üç araç da
  içeriğe sadık; yasak gereksiz). 101'in probe biçimi uyarısı geçerli.
- **50, 51, 52 numaraları ikişer maddede** → **96** (atıf numara + başlıkla).

## BÖLÜM A — Tuzaklar ve araç davranışları

### PHP / SPL tuzağı

1. **SPL Iterator tuzağı:** `SplQueue/SplStack/SplObjectStorage/SplHeap` =
   `Iterator` (IteratorAggregate DEĞİL). `SplDoublyLinkedList::add(int,mixed)`
   → koleksiyon `add(mixed)` LSP uyumsuz. Queue arayüzü bilinçli DAR.
2. **`AsEnumerableInterface`'i IteratorAggregate yapma** — 8 SPL wrapper patlar.
3. [GEÇERSİZ 18.12.2026 — `Enumerable::convertToIterator` kodda YOK (F.27
   motor göçünde kalktı; src/'de sembol yok). Tarihsel kayıt olarak duruyor;]
   `EnumerableInterface` iterasyon sözleşmesi `getIterator()`/generator gövde
   üzerinden kurulur (madde 4.12 Faz C).
4. `EnumerableInterface`'e `extends IteratorAggregate` denendi → patladı.
9. `ObjectStorageSet::count($mode)` ve `Spl\ObjectStorage::count(int $flags)`
   SPL-modlu imzalardır; callable YOK.
11. **Dar tip-imza = LSP ihlali = sınıf hiç yüklenemez** (Typed'ın mezar taşı).
12. **Spl'de `@template` yalnızca isimlendirme.** SPL PHPStan'e generic tipi
    vermiyor; `@template TValue = mixed` çalışma zamanında tip taşımaz.
17. **Generic sayısını SPL belirleyen yerlerde abartma** (`SplFixedArray` TEK).
25. **`SplFixedArray::toArray()` kapasite kadar `null` slot döndürür** →
    `iterator_to_array(getIterator(), false)` kullan.
27. **Spl wrapper'da `@extends SplX<TValue>` + `new Enumerable($this)`** →
    `SplFixedArray` `TValue|null` taşır → `@extends SplFixedArray<TValue|null>`
    + `/** @var Enumerable<TValue> $e */` bridge (bkz. `Spl\FixedArray`,
    `Spl\ObjectStorage`).
29. **"Tıpatıp parent override'ı gereksizdir" genellemesi SPL wrapper'da
    GEÇERSİZ.** (a) `AsEnumerableInterface` soyut metot → somut sınıfın
    `asEnumerable()` override'ı silinirse **fatal**. (b) 7 `Spl\*`'deki
    `count() { return parent::count(); }` silinince regression test kırıldı:
    eski sonsuz-döngüsüne karşı bilinçli sigara + test sözleşmesi. Silmeden
    ÖNCE test dokümanını (regression) ve arayüzün soyut/default durumunu
    kontrol et.
35. **LSP duvarının kanıtı:** `extends SplQueue` + `add(mixed $item): void`
    = **FATAL** (`must be compatible with SplDoublyLinkedList::add(int $index,
    mixed $value)`). Bu duvar yalnızca `CollectionInterface`'e türediğinde
    ortaya çıkar; dar `QueueInterface` (enqueue/dequeue/peek) üzerinde
    SplQueue extend ETMEKTE SORUN YOK.
36. **Stack (array) pop = `array_pop` = O(1)!** Stack'te array vs SPL farkı
    queue'daki gibi DEĞİL (pop son elemandan; shift yok). Fark yalnızca
    sabit oranda (Windows'ta ~%35, Linux'ta ~%40 SPL üstünlük) — muhtemelen
    SPL'in internal C yapısı + opcache'li method dispatch.
38. **Bos `SplQueue`'da `bottom()` VE `dequeue()` RuntimeException atar**
    ("Can't peek at an empty datastructure" / "Can't shift from an empty
    datastructure"). `Queue::peek()` bu yuzden `count()===0` guard'inda
    `null` dondurur (eski dizi tabanli sozlesme korunur; test:
    testPeekEmptyReturnsNull). `dequeue()`'a guard EKLENMEDi (arayuz
    sozlesmesi bozulmasin; .NET `Queue<T>.Dequeue()` de boslukta atar).
    - **REVIZYON (F.21-11b D4, 26.10.2026, kullanici karari):** yukaridaki
      `peek` → `null` sozlesmesi KALDIRILDI. Bos kuyrukta okuma tek sozlesme:
      `dequeue` VE `peek` `InvalidOperationException` atar (.NET
      `Queue<T>.Peek/Dequeue` paritesi + `Stack::peek` hizasi; kütüphanede
      "bos koleksiyondan okuma" artik her tipte ayni). Sessiz akis yeni
      `tryPeek(&$result)` / `tryDequeue(&$result)` kapisindadir (.NET
      paritesi; `tryDequeue` sikistirma mantiginin TEK kaynagi, `dequeue`
      buraya devreder). `testPeekEmptyReturnsNull` → `testPeekEmptyThrows`
      olarak göçürüldü. 1.0.0 oncesi BC serbestisi (Stack `toArray` emsali).
39. **SPL `SplDoublyLinkedList` foreach ile NODE degil DEGER verir:**
    `foreach ($q as $v)` → `$v = data` (node'ya degil); `$node->data`
    okumasi warning uyarir. Iceriden node-tabanli `unlink` (remove-by-value)
    yazilacaksa `rewind()` + `current()` (node objesi) + `next()` ile
    manuel gezinti gerekli.
49. **`pack("U*")` PHP'de YOK** (unknown format code) — codepoint dizisi
    → UTF-8 string için `mb_convert_encoding(pack("n*", ...), "UTF-8",
    "UCS-2BE")` (BMP içi; >0xFFFF'de surrogates gerekli).
50. **PHP 8.5: `ReflectionProperty::setAccessible()` DEPRECATED** (8.1'den
    beri etkisiz) — testlerde de KULLANMA, doğrudan yaz. `failOnRisky` açık
    olduğu için uyarı bile kapıyı kirletir (F.13, 2026-10-13).
51. **"PHP `foreach` object anahtar veremez" NOTU GÜNCEL DEĞİL** (F.13
    probe, 2026-10-13; 8.2.4 VE 8.5.11'de doğrulandı): `Iterator::key()`
    object döndürse de `foreach` ÇALIŞIR (Iterator ve Generator ikisi de).
    Asıl kırılma noktası **array'e dönüş**: `iterator_to_array` (keys
    preserve) ve `toArray()` → `TypeError: Cannot access offset of type
    stdClass on array`. Sonuç: KVP seması zorunluluğu (F.1) aynen duruyor;
    ama iterator'un gerçek object anahtar DÖNDÜRMESİ teknik olarak serbest.
52. **Boş slotlu (sparse) native array bellek cezası SINIRLI ve sabit**
    (F.13 K-1 ölçümü): 100k dolu öğede anahtar sayacı 100k → 10M çıkarken
    bellek +%17'de SABİTLENİYOR, iteration hızı değişmiyor. Yani "unset ile
    boşlanan index'leri sıkıştır" (compaction) mekanizması GENELDE değmez —
    eklemeden önce bu ölçümü kendi senaryon için tekrarla.

### PHPStan

7. `failOnRisky/failOnWarning` phpunit.xml'de AÇIK — warning/deprecation
   üretme. `assert()` PHPStan'de hata üretiyor; if/throw tercih et.
13. **Somut override'daki argsız PHPDoc parent generic'İ EZİYOR.** Yeni metot
    eklerken arayüz ve somut **aynı generic imzayı** taşımalı.
14. **PHPStan'de generic callable tipte parantez zorunlu:**
    `(callable(TValue): int|float)|null`.
15. **`@template` default'ları sıralı olmak zorunda.**
16. **PHPStan 2.x CLI:** `-o`/`--output` yok; `--error-format=json` stdout'a.
    `neon` `includes:` desteklemiyor → ayrı config dosyası.
18. **`TValue|KeyValuePair` union'u PHPStan `Iterable`'a daraltabiliyor** →
    conditional `@return` bunu keser (G4).
19. Probe dosyaları level 8'de kasıtlı hata üretir; `src` dışında + ayrı config.
21. **SOMUT SINIFA OLMAYAN METODU `@method` İLE VAAT ETME.** PHPDoc runtime
    davranış yaratmaz.
22. **Arayüzde generic `@return`, covariance tuzağı.** Çözüm: arayüzde sade
    `array`, generics'i somut sınıf PHPDoc'u taşır.
28. **`self<TValue> $param` native imzada GEÇERSİZ** → docblock `@param
    self<TValue> $x` + native `self $x`.
30. **PHPStan 2.2 (bu phar) `instanceof IntBackedEnum` + `->value`'ı BOZAR**
    ("Class IntBackedEnum not found"; minimal repro ile kanıtlı — UnitEnum
    param, mixed param, FQCN hepsinde). Eşdeğer kalıp: `instanceof BackedEnum
    && is_int($x->value)`. `IntBackedEnum`'a `use` bile yazma.
31. **Ham (ignore'sız) tablo ile say:** ignore tasfiye etmeden önce geçici
    ignore'sız config ile (workspace altında) ham tabloyu çıkar; ignore'ların
    canlı hataya karşılık geldiğini teyit et.
44. **PHPStan 2.x `method.templateTypeNotInParameter`:** `@template T`'ı
    sadece `@param class-string<T>|string|...` union'unda kullanmak level 6'da
    hatayı ATAR (minimal repro ile kanıtlı, F.5d — `interface-string<T>`/
    `enum-string<T>` eklemek de kurtarmıyor). Runtime'da çözülen tip
    ifadesi API'lerinde (ofType) template KULLANMA; `@return <mixed>` +
    açık PHPDoc notu (daraltma tüketici tarafında). `cast()` class-string
    contractını gerçekten tuttuğu için `TCast`'ini KORUR.
45. **`#[\Override]` CONSTRUCTOR TRAP (8.5, F.9 kanıtı):** parent'ta ctor
    YOKSA attribute FATAL ("no matching parent method"); parent'ın ctor'ı
    varken farklı imzayla attribute'lı kendi ctor'ı **de** FATAL (imza
    uyumu isteniyor). Kural: attribute YALNIZCA (a) parent SINIF metodu
    veya (b) implement edilen ARAYÜZ metodu varsa; constructor'lar HARIÇ.
    `__invoke` kapsam dışı KALMAZ: interface `__invoke`'u varsa gerçek
    override'tır.
46. **TRAIT METODU + `#[\Override]` (8.5, F.9 kanıtı):** trait metodu
    kopyalandığı sınıf için override ise (kullanan sınıf interface
    uyguluyor) attribute TRAIT'TE gider ve geçerlidir (probe'la kanıtlı).
    Bazı kullanıcılar için override, bazıları için değilse attribute
    EKLENMEMELİ (compile fatal). Sürpriz mekanizma: `getDeclaringClass()`
    kopyalanan metotta SINIFI döner ama `getFileName()` TRAIT dosyasını
    döner — dosya-bazlı transform ikili kontrol yapmalı (declaring === class
    VE getFileName() === dosya).

### Test / genel PHP

8. `assertNotInstanceOf(EnumerableInterface::class, $coll)` testleri KASTEN.
10. `containsItem` imzası `mixed $value, ?EqualityComparerInterface $comparer
    = null` (contravariance kuralı; Typed gitti, kural hâlâ geçerli).
20. probe/etiket parse'ında CRLF tuzağı: `/\r?$/`; docblock kelimelerini
    etiket sanma (satır sonu odaklı regex).
23. Boş dizin PSR-4'ü kırmaz; Windows'ta IDE kilidi `rmdir`'i engeller (boşsa
    sorun değil).
24. **Her dosya değişikliğinden sonra `php -l <dosya>`.**
33. **PHP parse tuzaqları (benchmark yazımında yinelenen):**
    (a) closure'da `static function (...): void use ($x)` — `use` dönüş tipi
    SONRASINDA gelir: `static function (...) use ($x): void`.
    (b) PHP 8.2 native parametre tipinde `list<float>` GEÇERSİZ — docblock
    `@param array<int,float>` + native `array`.
    (c) arrow function'da `static fn(): void => $obj->method()` YASAK (void
    fonksiyon değer döndürür) — Spl metotlarının void iadesi için closure
    kullan: `static function (object $q, int $i): void { ... }`.
40. **PHP array deger tipi (COW): sequential benchmark fazlari icin
    `runPhase(&$coll, ...)` REFERANS zorunlu.** Kopya-olusturulmus dizi
    sonraki faza TASILMAZ → native array workload'lari bos dizide
    olcumlenir (in_array n=100k'da 1ms gibi IMKANSIZ deger bu tuzagin
    kanitidir). Array closure'lari da `array &$a` parametreli olmalidir
    (18 closure; `f5c_bench_ref_fix.php` ile callback-based toplu
    duzeltme, dry-run + apply).
42. **PHP `>>` ARİTMETİK shift: negatif int'te sonsuz döngü.** `popcount`
    gibi `while ($x !== 0) { $c += $x & 1; $x >>= 1; }` deseninde XOR
    sonucu negatifse (`-1 >> 1 = -1`) döngü ASLA bitmez (A/B script'i
    dondu). Çözüm: popcount'tan önce `& PHP_INT_MAX` (sign bit temiz) —
    63-bit popcount yeterli (ideal 31.5). Test tarafında da aynı
    muhafız: `HashCollisionRegressionTest::popcount63`.
43. **HashTable gezinti SIRASI insertion order DEĞİLDİR (fiziksel kova
    sırası, ters).** .NET `Hashtable` sadakatidir; test assert'leri
    `assertEqualsCanonicalizing` (içerik) KULLANMALI — tam-sıra `assertSame`
    hash fonksiyonunun kova yerleşimine KİLİTLENİR (strGetIntHashCode
    crc32'ye geçişte `HashTableTest::testIterator` tam bu yüzden kırıldı:
    `['a'=>1,'b'=>2,'c'=>3]` → `['c'=>3,'b'=>2,'a'=>1]`). (Not: sınıf
    F.11-pre'de silindi; madde ders olarak kalır.)
48. **IntlBreakIterator BOZUK BUILD'DE sonsuz döngü** (8.2.4 VE 8.5.11
    WAMP): `next()` son boundary'de `false` DÖNMÜYOR (int dönmeye devam
    ediyor). Her probe'da iterasyon tavanı + `set_time_limit` ZORUNLU
    (F.9 probe'su tavansız dondu; kullanıcı zorla durdurdu). Ders: ICU
    build'lerini asla "çalışır" varsayımıyla döngüye sokma.
53. **ALTIN MODEL KOERSİYON TUZAĞI** (F.14, 2026-10-13): native PHP assoc
    array anahtarı `1` int / `"1"` string / `1.0` float'ı AYNI anahtara
    KOERSİYONLAR; `===` (hash ailesi) tabanlı koleksiyonlar (Dictionary/
    HashSet/OrderedSet/OrderedDictionary) bunları AYRI anahtar sayar. Altın
    model testi native array'i referans alıyorsa her test TEK TİP anahtar
    kullanmak ZORUNDA (karışık tip → referans ile koleksiyon ayrışır → sahte
    FAIL). `===` ayırımı altın modelde DEĞİL, ayrı bir unit testte kilitlenir.

### PowerShell / terminal / Docker

5. PowerShell: `php -r "..."`, `Select-String` pipeline format-string parse
   hataları, `echo === x ===` kaçış sorunları; `findstr` çoklu kalıp ve `(`
   parse tuzağı (madde 47) gerçektir.
   [REVİZYON 18.12.2026: Çözüm olarak "workspace'e `*.php` script yaz" demek
   artık GEREKSİZ bir tur maliyeti: ajanın `run_python` aracı kodu stdin'den
   alır, kabuk tırnak parserına hiç uğramaz, UTF-8 zorlanmış gelir. Çok
   adımlı metin işi için önce `run_python` denenir; `*.php` script dosyası
   YALNIZ kalıcı kanıtsa (fazda atıf alacak probe, göç betiği) yazılır ve
   ya repoya (`tools/`) ya silinir — workspace'te birakilmaz. Eski kuralın
   ürettiği yan etki: workspace'te 40+ yetim probe (madde 100).]
6. **BULK METİN DÖNÜŞÜMÜNDE `preg_replace` replacement string KULLANMA —
   `preg_replace_callback` KULLAN.** (`$` öneki `$list` → `$$list` felaketi.)
26. Script replacement'ta `\n` literal basılabilir; multi-line injection'da
    `edit_file` ile blok ekle.
32. **Windows terminal'de docker PATH'te OLAMAZ** (yeni kurulum + session
    çalışmadaki yollar). `set "PATH=...;%PATH%"` bile çalışmadı (parse);
    güvenli yol: workspace `.bat` shim'i (`set PATH` + `cd /d` + `docker %*`).
41. **Docker'da PHP CLI `memory_limit` default 128M** — Dictionary/HashSet
    n=100k ekleme `resize`/`array_fill` ile 128M'i asar (fatal:
    "Allowed memory size ... exhausted"). `docker run ... php -d
    memory_limit=1G tools/benchmark.php`. Windows native PHP'de
    memory_limit unlimited oldugu icin sorun orada gorunmez.
47. **PowerShell `findstr` çoklu kalıp + `(` parse PATLAR** ("Missing
    closing ')'") — `(`, PS komut satırı parse'inde sorunlu. Çözüm: tek
    kalıp + PowerShell tarafında filtreleme veya PHP token tabanlı tarama.
51. **`array_splice($a, $i, 0, $x)` 4. parametresi scalar kabul eder AMA
   `null` = `[]` = HİÇBİR ŞEY EKLEMEZ** (F.12, 2026-10-12): scalar
   `null`/`false`/`""` replacement olarak verilirse `null`→`[]` coerce
   edilir ve insert SESSİZ sıfırlanır — fonksiyon `true` döner,
   versiyon artar, öğe KAYBOLUR. Sessiz veri kaybı = en tehlikeli hata
   sınıfı; altın model testi (null üye + rastgele op) yakaladı. Kural:
   splice ile TEK öğe eklerken hep `[$item]` ARRAY gönder. (probe:
   `f12_splice_probe.php`, workspace.)
52. **PHPStan `trait.unused` = KULLANICI KESİLDİĞİNDE ORTAYA ÇIKAR**
   (F.12, 2026-10-12): `Utils\EnumTrait`'in tek kullanıcıları RB
   altyapısının iki enum'ı (TreeRotation/NodeColor) idi; onlar silinince
   trait "used zero times" hatası verdi (baseline'da görünmedi —
   kullanıcılar o zaman canlıydı). Kural: internal bir trait/helper
   silerken KULLANICI SETİNİ de tarama (proje geneli grep) — silme
   adımıyla birlikte değerlendir; "ignore'sız 0" kapısı ölü yardımcıyı
   ilk kapıda yakalar (iyi).
50. **Docker `php:8.5-cli` + intl (F.9 kanıtı, 3 ders):** (a) resmi imaj
    **intl'i varsayılan olarak İÇERMEZ** (libicu bağımlılığı) — hard-require
    için `apt-get install libicu-dev` + `docker-php-ext-install intl`
    zorunlu (ilk build'in doğrulama satırı tam da bunu yakaladı — istenen
    davranış: sessiz geçiş yok). (b) **PHP 8.5'te `intl_get_icu_version()`
    FONKSİYONU YOK** (uzantının geri kalanı var; hem WAMP 8.5.11 hem Docker
    8.5.11 aynı) → `INTL_ICU_DATA_VERSION` sabiti (Docker'da ICU 76.1;
    WAMP'te 77.1). (c) `RUN php -r '...'` kalıbı TEK-dış-tırnak + iç
    çift-tırnak; `\"` kaçağı sh parse'ini bozup PHP'ye bozuk kod ulaştırıyor
    (ilk denemede "eksik uzantı" sahte alarmı da bundan geldi).
- **PowerShell `git log --pretty=format:...` parse PATLAR** (2026-10-11):
  PowerShell çift tırnak içi `%` format string'ini yutar/burkar; güvenli
  kalıp: `cmd /c "git ... --pretty=format:%h_%ad_%s"` (çift tırnak DIŞARIDA).
- **Docker kanalı (ro mount, 2026-10-10):** ro mount'a `composer install`
  yazılamaz → `cp -r /src /app` + image içinde taze kurulum (`.dockerignore`
  host vendor'ı dışarı atar). PowerShell `bash -lc "..."` quoting'i
  güvenilmez (backtick/parens/`$` yutma) → her zaman **betik dosyası + LF**
  (CRLF bash'i patlatır).
- **PowerShell + CRLF markdown:** çok satırlı search blokları CRLF'ye
  çevrilmeden bulunmuyor (önce probe). PowerShell konsol çıktısı doğru
  bayt'ları mojibake GÖSTEREBİLİR — doğrulama PHP okumasıyla yapılır,
  konsolla değil.
54. **BİRLEŞTİRİLMİŞ GIT SORGUSUNDA ÇIKTILAR KARIŞIR — SAHTE TEŞHİS ÜRETİR**
    (2026-10-13, F.15 öncesi): `git ls-files | Select-String ...; git
    check-ignore ...` tek satırda `;` ile çalıştırıldığında ikinci komutun
    çıktısı birincinin sanıldı → "`algoTest.php`/`playground.php` track'li,
    repodan çıkarılmalı" diye **yanlış** yayın-engeli raporu verildi
    (kullanıcı onayladı; `git rm --cached` → "pathspec did not match").
    Doğru teşhis: `git ls-files -- <yol>` BOŞ (track'li değil) +
    `git check-ignore -v <yol>` → `.gitignore:8/9` (ignore'da) + `git status`
    BOŞ. Kural: `ls-files` / `check-ignore` / `status` / `log` **AYRI AYRI**
    çalıştırılır, her çıktı ayrı etiketle (`echo '=== X ==='`) gösterilir;
    "repo kirliliği" gibi geri dönüşü olan bir teşhis tek birleştirilmiş
    komutla KONMAZ.

55. **`containsItem` ARTIK `CollectionInterface`DE DEGIL** (F.16,
    2026-10-13, commit `142d894`): Madde 10 bu imzayi "gecerli kural" olarak
    anlatiyordu; F.16 ile arayuzden KALDIRILDI. Yeni kural: koleksiyonlar
    tek anlamlı `contains` tasir ve koleksiyonun kendi karsilastirma
    semantigini kullanir. Ozel/gecici karsilastirmali sorgunun evi
    `Enumerable`dir: `$coll->asEnumerable()->containsItem($v, $comparer)`.
    `EnumerableInterface::containsItem` ayricalidir ve KORUNUR (Enumerable
    ve Collection farkli sozlesmelerdir). `CollectionTrait` de bu fazda
    olduruldu.

56. **SENTINEL TESPITI `is_object`/TIP KONTROLU ILE YAPILMAZ** (F.17.5,
    2026-10-14, commit `d8ae1f1`): `HashSet` motoru `_data[$hash]` slotunda ya
    tekil uye ya `ChainSentinel` tutuyor; tespit `!is_object($slot)` idi →
    uyenin KENDISI object oldugunda dolu tekil slot "zincir var" saniliyordu →
    `_chains[$hash]` (yok) okunuyordu → `contains`/`remove`/`toArray`/iterator
    object uyelerde SESSIZCE basarisiz (count dogru, gerisi kirik = en
    tehlikeli hata sinifi). Ayni sinif ikinci tuzak: `null` uye `_data`'da
    `?? null` bos-slot tespitiyle carisiyordu (add(null) count artirir,
    contains(null) false, ikinci add(null) duplicate). Kural: (1) sentinel
    TESPITI sentinelin KIMLIGIYLE (`instanceof ChainSentinel`); uye-turu
    bagimsiz motorlarda tip kontrolu tespit OLAMAZ (Dictionary `is_array`
    kullanir cunku orada slot daima pair-array'dir — uye anahtar degil DEGER,
    bu yuzden orada guvenli; HashSet'te uyenin kendisi slot oldugu icin
    GUVENSIZDI). (2) `null` uye hash motorunda ayri bayrak tasir
    (`_hasNullSlot`), `?? null` ile karistirilmaz. Test boslugu kacisin
    nedeniydi: `HashSetTest`'te `stdClass` 0 kez geciyordu — hash motorlarina
    object + null uye testi ZORUNLU (regresyon: `testObjectMemberBasics`,
    `testNullMember`).

### Benchmark metodolojisi (kalıcı karar kuralları)

34. **KALICI BENCHMARK METODOLOJİSİ:**
    (a) 1 warmup turu atılır (sınıf yükleme işleme girmesin); N ölçülen tur;
    medyan raporlanır (tek tur karar verdirmez).
    (b) MUTLAK rakamlar platformlar arası KARŞILAŞTIRILMAZ (Windows/WSL2/VM
    farklı); karar AYNI platformdaki göreli sıralamaya göre verilir.
    (c) `opcache.enable_cli` rapor başında yazılır; ölçülen iş saf çalışma
    zamanı operasyonu olarak tasarlanır.
    (d) anti-DCE: pop sonuçları $sink'e toplanır + en sonda yazılır;
    döngüler DCE ile silinemez.
    (e) peek gibi O(1) konfor metotları her 1024'te bir ölçülür (gürültünün
    görünebilirliğine katkısı yok denecek kadar az; karar push/pop tarafından
    verilir).
    (f) Docker'da `--report` ro mount'a dosya YAZAMAZ (Read-only file system);
    stdout kanıttır, rapor dosyası ancak rw mount ile.
    (g) `docker build` ilk çekim ~1-2 dk (base image); sonrakileri cache'ten.
37. **`getopt` long-options:** `getopt('', ['scenario::', 'n::', 'report'])`
    — `report` flag (suzsuz), `scenario::`/`n::`/`iterations::` değerli.
    `--n=100000` formatında çekilir; `--n 100000` DESTEKLENMEZ (kullanıcı
    dokümantasyonunda `--flag=value` formatında yaz).
- **Bellek ölçümü AYRI SÜREÇ** (2026-10-10): aynı süreçte art-ber-art iki
  sınıf ölçülürse GC/gauge artefaktı (V2 0 byte göründü; taze süreçte
  gerçek değer geldi). Bellek karşılaştırması her zaman ayrı süreçle.

57. **`cmd /c "findstr ... /c:\"X->Y\""` KALIBI CIKTIYI DOSYAYA YONLENDIRIR**
    (2026-10-18, F.19-0): findstr kalibi `->` iceriyorsa (ornek uyeye erisim
    kalibi aramasi) cmd `>` karakterini YONLENDIRME olarak yorumluyor →
    calisma dizinine sessizce cikti dosyasi dusuyor (F.19-0'da proje kokunde
    `push` adli 1.5 KB'lik artik dosya olustu; `git add -A` ile commit'e girdi →
    amend ile cikarildi, dosya silindi). Kural: (1) `->` iceren kalip aramayi
    PHP satir/token script'i ile yap (workspace); (2) `git add -A` ONCESI her
    zaman `git status --short` ile beklenmedik dosya kontrolu; (3) commit
    sonrasi `git show --stat HEAD` ile dosya listesi teyit. Madde 47'nin
    (findstr parse) kardesi.

58. **SINIF SILERKEN `tools/` DA TARANMALI (F.19-0 borcu, F.19-2'de kapandi):**
    F.19-0 `src/Spl/` sildi ama `tools/benchmark.php` hâlâ `use
    Gek\Collections\Spl\Queue` kullaniyordu → `composer benchmark` (ve
    `--scenario=queue`) F.19-0'dan F.19-2'ye kadar FATAL veriyordu. Neden
    kacti: (a) uclu kapi `tools/` analiz ETMIYOR (phpstan `paths: [src]`,
    phpunit `tests/`), (b) komut-satiri `use` beyani yukleme aninda patlar,
    testte yakalanmaz. Kural: sinif/arayuz silme fazinda tarama kapsami
    `src + tests + tools` (madde 52 kullanici-seti kuralinin ARAÇ ayagi);
    silme sonrasi `composer benchmark` ve `php tools/*.php` bir kez elle
    calistirilir. (F.19-2'de A/B ayagi native `\SplQueue`/`\SplStack`'e
    cevrildi — DECISIONS 1.8 "dequeue O(1) kalir" iddiasinin kaniti da bu.)

59. **"SPL C'DEN HIZLIDIR" GENELLEMESI YAPI-BAGIMLIDIR — KANAL BAZLI OL**
    (F.20, 2026-10-21, OSS kaldirma probe'u): SplObjectStorage add/contains'de
    HashSet'in 3,4x oncesindeydi (53-58 ns/op vs 186-198) ANCAK remove'da
    167x GERISINDE (32,6 mikrosaniye/op), intersectWith'da 21x geride.
    Mikro-probe: saf SPL offsetUnset 31,8 mikrosaniye/op — felc SPL'nin kendi
    yapisinda (hash table + doubly-linked list; her unset = liste koparma +
    bucket repoint, cache-miss). Tek senaryolu benchmark (yalniz add/contains)
    OSS'yi "vazgecilmez" gosterecekti; tip kaldirma karari 4 kanalli probe
    (add/contains/remove/intersect + bellek ayri surec) ile verildi. Kural:
    performans kaniti bir tipin TUM mutasyon kanallarini olcmeli; "C hizli"
    varsayimi ile tip savunma/silme yapilmaz.
60. **SPL `AppendIterator` BOŞ GENERATOR İLE FATAL — PHP BUG #60961**

    (F.21-6b, 2026-10-25, commit `83c2ada`): `AppendIterator::append()`

    içine BOŞ bir generator (`yield from []` gövdesi) konursa `rewind()`

    sırasında "Cannot traverse an already closed generator" ile patlar

    (probe `f21_os_appenditerator.php` V1/V4, PHP 8.5.11'de hâlâ açık;

    dolu generator ve ArrayIterator vakaları sorunsuz). Tuzak Faz C ile

    aktifleşti: koleksiyon üreteçleri generator gövdeye geçince "boş

    koleksiyon = boş generator" oldu ve `concat`/`append`/`prepend`

    zincirleri boş kaynakla kırıldı (EquatableComparerTest satır 560 gerçek

    yakalama — tek başına OrderedSet testleri ZİNCİRDE yakalamıyor; boş

    koleksiyon + zincir testi şart). Çözüm: `ConcatIterator` (child'ı bir

    kez rewind eder, önce `valid()` sorgular — kapalı generator'da

    `valid()` false döner, exception değil). Kural: SPL sınıfına nesne

    verirken "boş/tembel hali"ni probe et; SPL bug'larını php.net bug

    numarasıyla kayda geçir.


 61. **`expectException` TESTIN EN SONUNDA OLMALI (F.22 E-1, 26.10):**

     PHPUnit'te `expectException` beklenen exception firlatildiginda testi

     BAŞARIYLA bitirir; sonrasindaki satirlar HIC KOSMAZ. `HashSetTest::

     testSurfaceLocks` icinde `expectException(...ArgumentOutOfRange...)` +

     `new HashSet(null, -1)` cagrisindan SONRA "iterator Countable kalmali"

     kilitleri duruyordu — satirlar yillarca SESSIZ KOSMADI (kilit yanlis

     iddia etse kimse fark etmezdi). Kural: exception testi ya ayri metot

     olur ya exception tetigi testin SON ifadesi olur; oncesinde tum

     assertler biter. Kod yazarken "bu assert gercekten kosuyor mu?"

     sorusu, test okurken "exception tetiginden sonra satir var mi?" kontrolu.



 62. **MOTOR KARDESI AYNI TUZAGI TASIR — KAPATINCA TARA (F.22 E-1, 26.10):**

     HashSet `toArray` iki-ayri-döngü sıra kırılması T-1 olarak 24.10'da

     kapandı (F.21-4); AYNI desen Dictionary `toArray`/`toList`'te

     duruyordu ve F.21-3 denetimi de kaçırmıştı (test verisi saf

     zincir/saf tekil üretiyordu; karışık yerleşim — tekil + sentinel

     bucket — üretilmemişti). Kapanista keşif P2c yakaladı: foreach

     `a,b,c,d` vs toArray `a,d,b,c`. Kural: (1) bir motor kardeşinde

     sıra/semantik dersi kapaninca diger motor ayni desende taranir

     (`grep: foreach ($this->_data` + ikinci `foreach ($this->_chains`);

     (2) motor testlerinde KARIŞIK yerleşim fixture'i şart (tekil+chain

     hibrit) — saf zincir veya saf tekil vaka tuzagin yarisini örter.


63. **ÇALIŞMA-AĞACI BOZULMASI `git status`'TA `M` GÖREN HER src DOSYASINA
   `php -l` GEREKTİRİR (A işi, 27.10):** `EnumerableInterface.php` çalışma
   ağacında satır 209'da `except()` bildirimi YAN YASTIRA İKİ KERE yazılmıştı
   (`...;public function except(...);`) — edit_file artığı, HEAD temiz. Win
   native benchmark koşusu GEÇTİ (arayüz tembel yüklenir; o sıralamada
   Enumerable'a dokunan iş yükü yoktu), Docker Linux koşusu dict senaryosunda
   `Cannot redeclare` fatal'i verdi. Kural: (1) `git status`'ta beklenmedik
   `M` görürsen hemen `git diff -- <dosya>` — HEAD'de olmayan bir src
   değişikliği tek başına şüphelidir; (2) `php -l` yalnız o an düzenlenen
   dosyaya değil, `M` görünen TÜM src dosyalarına uygulanır; (3) üçlü kapının
   `analyse` adımı bunu yakalar AMA ancak koşu src'yi analiz ettiğinde —
   platformlar arası farklı iş yükü sıralaması ikinci yakalama katmanıdır
   (madde 58'in araç-ayağı kardeşi).

64. **FLOW MUHAFIZI TEMIZ AYAGI HEDEF TIPE ÖZGÜ METOT OLMALI — foreach
   KALIBI SAHTE-YEŞİL ÜRETİR (F.25-B, 28.10, commit `6248d6c`):**
   `toCollection` conditional-return muhafızını `foreach ($c as $v) {
   $v->ghost(); }` ile kurdum; negatif kontrol (arayüz+gövde docblock birlikte
   `CollectionInterface<T>`'e sabitlendi) KOŞULUNCA muhafız yeşil kaldı —
   daralma bozulsa da foreach değeri her iki tipte de `TValue` oldugu için
   ghost hata üretmeye devam ediyor. Doğru kalıp: muhafızın TEMIZ (hata
   vermemesi beklenen) ayağı YALNIZ hedef somut tipte olan metot olmalı
   (`$l->addFirst(9)` — LinkedList'e özgü); daralma düşünce metot tanımsız
   kalır, flow-check'in 2. yön assert'i kırılır. Kalıcı kural: yeni ghost
   yazarken "bu muhafız daralma düşünce GERÇEKTEN kırmızıya düşer mi?"
   sorusunun cevabı negatif kontrol koşmadan verilmez (F.25-A kalıbının
   25-B varyasyonu: docblock-tek-kaynak vakada arayüz+gövde docblock ÇİFTİ
   birlikte sabitlenir).


65. **"X'İ DEVRET" KARARI BAĞLANACAK KAPIYI BELİRLEZ — GEREKÇE CÜMLESİYLE

   ÇELİŞKİ DENETİMİ UYGULAMA ÖNCESİ ŞART (F.25-C, 10.11, commit `36fa02b`):**

   Faz dosyası "sequenceEqual SequenceHelper::walk/sameSequence'e devredilsin

   mi? EVET" diyordu; ilk denemede sequenceEqual'ı doğrudan `walk`'a bağladım

   — teknik olarak doğru, karar gerekçesiyle ÇELİŞKİ: aynı faz dosyası "ölü

   sameSequence gerçek tüketici kazanır" diyordu ve probe (madde 52

   kullanıcı-seti taramasının uygulama-öncesi varyasyonu) sameSequence'in

   src'de hâlâ ölü olduğunu gösterdi. Doğru mimari iki katman çıktı:

   sequenceEqual → sameSequence (politika kapısı) → walk (ham motor). Kalıcı

   kural: devir/taşıma uygulamadan önce faz gerekçe cümlesindeki VARLIK

   iddiaları (ölü kod, tek tüketici, bağımlılık yönü) probe'la denetlenir;

   "yeşil kapı" gerekçeyle çelişen uygulamayı yakalamaz.



66. **MOTOR SAYIM KAVRAMINI BİLMEZ — SAYIM FABRİKALARI ÇAĞIRAN TARAFATAN

   DEVREDİLİR (F.25-C, 10.11):** `SequenceHelper::walk`'a sayım kısayolu

   eklenirken `Countable`/`tryGetNonEnumeratedCount` çözümlemesi motora

   KONMADI; iki opsiyonel `?\Closure $countA/$countB` parametresi eklendi,

   sayılabilirlik çözümleme çağrı tarafında (Enumerable gövdesi) kaldı.

   Gerekçe: motor sayılabilirlik tanısa, ham motoru kullanan diğer yolu

   (ValueEqualityComparer dalı) istemediği bir sayım politikasına sahip

   olurdu; ayrıca motorun "iterable'ı iki kez yürütme" sözleşmesine

   sayım-sorgulama sızmış olurdu. Biri null ise kısayol sessizce devre dışı

   kalır — yanlış sonuç değil, O(n)'ye düşüş. Kalan kural: motor

   politikasız, politika kapıda.



67. **ANONİM EQUALITYCOMPARARİER FIXTURE'I 5 METOT TAŞIR (F.25-C, 10.11):**

   `EqualityComparerInterface` yalnız equalsObjects/getHashCodeObject

   bildirmez; ayrıca `__invoke` + `EquatableInterface` (equals/getHashCode)

   da içerir. Testte anonim sınıf yalnız ikisini uygularsa class yükleme

   anında FATAL: "Class ...@anonymous must implement 3 abstract methods"

   (PHPUnit hatayı stack trace ile verir, test raporu değil). Emsal fixture:

   EnumerableComparerTest::ciEqualityComparer. Kalıcı kural: arayüz

   implement eden anonim test fixture'ı yazarken arayüzün TÜM ata

   arayüzleri/dokunulmaz metotları sayılır (PHPStan yakalamaz — runtime

   fatal).



68. **GÖÇ FAZINA DOSYA ALIRKEN TÜKETİCİNİN FAZI SORULUR — TÜKETİCİSİZ

   DOSYA GİRMEZ (F.27-G2b, 13.11):** Faz dosyası G2b için "WhenIterator

   gelir" diyordu; tüketici when()/pipe() G6 listesindeydi. Ölü sınıf

   taşımak kanıtsız yüzey yasağıyla (2.20/2.24/2.26/2.27) çelişir ve

   PHPStan ölü sınıfı yakalamaz (hatasızdır). Kural: dosya listesi değil

   "kim kullanıyor, hangi fazda" sorusu faz sınırını belirler (madde 52

   kullanıcı-seti kuralının faz-planı ayağı).



69. **İMZA GÖCÜ KAE SEMANTİĞİNİ DE TAŞIR — ESKI PROBE KOŞUSU ZORUNLU

   (F.27-G2b, 13.11):** append/prepend'den $key kaldırılınca ESKI "kaynak

   anahtarlarına 0=> enjekte" davranışı YENİ "tüm akışı 0,1,2 reindex"

   davranışına dönüştü; ESKI testler tek-argüman + int-anahtar kaynak

   kullandığı için ÜÇLÜ KAPI DÜŞÜŞSÜZ GEÇTİ — yeşil kapı davranış

   paritesi/aksiyonu kanıtlamaz. Kural: imza daralması/genişlemesinde

   ESKI ve YENİ probe koşusu (aynı girdi, KAE dökümü) zorunlu; yeni

   semantik ayrı KAE kilidiyle bağlanır.

70. **VOID ARROW-FN PHP 8.5'TE FATAL (F.27-G2b, 13.11):**
   `static fn(): void => null` → "A void method must not return a value"
   (parse-time fatal; PHPUnit değil PHP düşürür). Testte void callable
   gereken yerde `static function (): void {}` yaz (madde 33 ailesi).

71. **KOPYA BİR API'Yİ DARALTIYSA GÖÇ = GERİ GİTMEKTİR; ANA REPO + TEST
   KILIDI KAZANIR (F.27-G5a, 13.11):** Kopyanın `Grouping`'i ana repodaki
   zengin API'yi (count(fn)/any/first/last/OrNull/tryGet ailesi)
   taşımıyordu; "kopyayı aynen al" refleksiyle hareket edilse 10+ kamu
   metodu sessizce yok gidecekti. Kopya motor kalitesi için referanstır,
   YÜZEY genişliği için değil — ana repodaki genel API + onu kilitleyen
   testler davranış kaynağıdır (madde 69'un yüzey ayağı).

72. **WORKTREE A/B'SINDA VENDOR JUNCTION'I SAHTE OLD ÖLÇER — KOPYA +
   DUMP-AUTOLOAD ŞART (F.27-G5a, 13.11):** OLD worktree vendor'u ana
   repoya junction'lanınca, OLD'da OLMAYAN countBy "16,6 ms" ölçtü
   (junction ana vendor'dan yeni sınıfı yükledi). Junction kaldırılıp
   vendor KOPYALANIP `composer dump-autoload -d <worktree>` koşulduktan
   sonra doğru "YOK" sonucu geldi. Kural: A/B'da OLD tarafının autoload
   ağacı fiziksel olarak OLD commitine ait olmalı; paylaşım YASAK (madde
   54 ailesi — sahte teşhis üreten paylaşımlı durum).

73. **PS 5.1 KONSOLU DOĞRU UTF-8'İ MOJIBAKE GİBİ GÖSTERİR — TEŞHİS PHP
   İLE, OTOMATİK ONARIM ÖNCE TEŞHİS İSTER (F.27-G5b, 13.11):**
   `Get-Content`/`Select-String` çıktıları `tüketicisidir` →
   `tÃ¼keticisidir`, `—` → `â€”` olarak göründü; PHP `mb_check_encoding`
   + byte taraması dosyaların TEMİZ olduğunu gösterdi. Otomatik
   "çift-kodlama onarıcı" betiği çalıştırılsaydı tüm docblock'lar bozulurdu
   (betik son anda silindi). Kural: kodlama teşhisi daima PHP betiğiyle
   (`workspace/check_mojibake.php` kalıbı); konsol çıktısı yalnız ipucu;
   dosya yazmayı daima edit_file/write_file veya PHP'ye bırak (madde 26
   ailesi).

74. **ÇİFT-TÜKETİM TESTİNDE İÇ AKIŞ GENERATOR OLMAZ — KURUCU ONU TÜKETİR
   (F.27-G5b, 13.11):** join ailesinde Lookup inşası iç akışı (generator
   ise) tüketir; ikinci tüketim ESKI'de de YENİ'de de atar (probe F5
   paritesi). Testte çift-tüketim kilidi için iç akış ARRAY verilir;
   generator tek-kullanımlılığı AYRI bir parite vakasıyla kilitlenir.
   İlk koşuda 3 test bu yüzden patladı — kilit yanlıştı, motor değil
   (madde 61/62 ailesi: kilit testi, motoru değil). Aynı oturumun kapı
   kontrolü: yeni test dosyasında metod adı transliterasyon taraması
   ("Join" → "Jok" 7 kez, commit öncesi yakalandı).

75. **SÖZLEŞME GÖCÜNDE ARAYÜZÜ PARÇA-PARÇA EDİTLEMEK YARIM-TUTARLILIK
   ÜRETİR; BÖLGE-TAM YENİDEN YAZIM GEREKİR (F.27-G6a, 14.11):** G6a'da
   interface önce kısmen düzenlendi (hem yeni Entry hem eski includeKey bir
   arada kaldı) — bu haliyle ne eski ne yeni sözleşme. Doğru yöntem: ilgili
   bölgeyi (aggregate→elementAt, first→single, max→minBy) bütün halinde
   üretmek. Bağlam kırılması yarım montaj üretti; `git restore` ile temiz
   baseline'a dönülüp tek geçişte yeniden yazıldı. Kural: çok-imzalı
   sözleşme göcü tek dosya-bölgesi-yeniden-yazımıdır, ardışık edit_file
   değil.

76. **BOŞ-AKIŞ THROW'u + CALLABLE-EC İZNİ AYNI COMMİT'TE TEST KİLİTLERİNİ
   ÇELİŞTİRİR (F.27-G6a, 14.11):** sequenceEqual surface-lock "callable
   YASAK (2.11)" diyordu; K5 callable'ı serbest bıraktı → kilit tersine
   çevrilmezse kapı kırmızı. Sözleşme REVİZYONU, REVİZE ettiği kilidi de
   günceller; "test geçiyor" REVİZE sözleşmeyi kanıtlamaz (ders 69'un
   test-kilidi ayağı).

77. **POWERSHELL `php -r` İÇİNDE file_get_contents / 2>&1 YORUMLANAMAZ —
   PHP KODU DOSYAYA (F.27-G6a, 14.11):** `php -r "echo file_get_contents(...)"`
   PS 5.1 parser'ı `file_get_contents`'i cmdlet sanıyor, `2>&1`'i ayrı token
   sayıyor (NativeCommandError). Kural: çok-tırnaklı / fonksiyon-çağrılı PHP
   kodu daima `workspace/*.php` dosyasına yazılıp `php dosya.php` koşulur;
   satır-içi `-r` yalnız tek-satır, tırnaksız, fonksiyonsuz işler için
   (madde 26 ailesi: PS tırnak+$ tuzağı → probe dosyası).

78. **edit_file İLE METOD-SONRASINA EKLEMEDE SÜSLÜ-PARANTEZ KAZASI —
   DÜZENLENEN BÖLGEYİ GERİ OKUMADAN KAPIYA GİRME (F.27-G6b, 14.11):** Test
   dosyasında metoda ekleme yapılırken önceki metodun kuyruğu imzasız blok
   olarak ortada kaldı (`}` + gövde + `}`); php -l "unexpected {" verdi ama
   satır/hint vermedi. Kural: yapısal (metod/dosya) eklemeden sonra hedef
   bölge ±20 satır geri okunur; php -l yalnız sözdizimi kanıtıdır, yapısal
   yarım-montajı bazen geç yakalar.

79. **PHP DİZİ LİTURALİNDE null ANAHTAR DEPRECATED + float→int KOERSİYONU
   KAE TUZAĞIDIR (F.27-G6b, 14.11):** `['x' => 1][null]` PHP 8.1+ deprecated
   + null→"" köşürüm; `[1.0 => 'v']` float anahtarı int 1'e koersiyonlar.
   containsKey/anahtar-KAE testleri diziyle KURULAMAZ — anahtarın gerçek
   tipi yalnız generator'da korunur (`yield 1.0 => ...` anahtarı olduğu gibi
   taşır). Kural: anahtar-tipi iddiaları generator'la + her iddia TAZE
   generator (ders 74 mirası).

80. **MOTOR BİRİM TESTİNDE CHILD SEÇİMİ SÖZLEŞME TAŞIR — ÇİFT-ÇALIP ZORUNLU
   (F.27-G6b, 14.11):** Countable child'da (ArrayIterator) `reversed()` null
   DOĞRUDUR (tampon gerekir), zincir düğümünde (WhereIterator) non-null;
   `findCount()` zincir düğümünde null DOĞRUDUR (eleme motoru sayımı
   devredemez), Countable child'da inherit. Tek-child testi yanlış davranışı
   kilitler. Kalıp: her yeni zincir motoru ÇİFT child ile test edilir
   (Countable + chain) — G6b'den itibaren EnumerableKeyingTest kalıbı.

81. **POWERSHELL 5.1 `&&` SEPARATÖR DEĞİLDİR (F.27-G6b, 14.11):**
   `cd X && composer check` → ParserError ("token '&&' is not a valid
   statement separator"). PS 7+ farkı; bu depo PS 5.1'dir. Kural: komut
   zinciri `;` ile kurulur; ayrıca Select-String pipeline'ında `$(...)`
   interpolasyonu tek-tırnak içinde patlar → `Format-Table` tercih edilir.

82. **KENDİ DOKÜMAN-ONARIM BETİĞİNİ TAHMİNİ ANCHOR'A YAZMA — ÖNCE HAM HASAR
   HARİTASI + KANONİK KAYNAK, SONRA TEK GEÇİŞ KUYRUK-TRUNCATE (F.27-G6b,
   14.11):** Üç ardışık onarım betiği hata defterini üç kez bozdu: (1) blok
   73 başlığının ORTASINA düştü (yanlış anchor — dosyada birden çok geçiş),
   (2) double-heredoc `$(...)` metnini `$_` değişkenine çevirdi ("Undefined
   variable" uyarısı SESSİZ geçti — onarım betiğinin kendi çıktısı da
   doğrulanmalı), (3) truncate anchor'u önceki onarımın silmesiyle buharlaştı
   ve 70-72 gövdeleri düştü. Kurtarma, orijinal ekleme betiklerinin
   (`g2b_guidelines_ekle.php`, `g6_guidelines_append.php`) workspace'te
   yaşamasıyla mümkün oldu. Kurallar: (a) onarımdan ÖNCE ham dump ile
   satır-satır hasar haritası; (b) anchor benzersizlik testiyle + komşu
   bağlam doğrulamasıyla seçilir (Türkçe karakterli anchor bayt-uyuşmazlığı
   riski taşır — SAF ASCII + komşu kontrolü tercih); (c) `$` içeren sabit
   metin YALNIZ NOWDOC (`<<<'TXT'`); (d) onarım tek geçişte
   truncate+yeniden-üretimdir; (e) onarım sonrası madde-sırası dökümü ile
   doğrulama — "dosya yazıldı" onarım kanıtı değildir; (f) kritik doküman
   eklemeleri kanonik betikle yapılır (workspace betikleri fiilî yedektir —
   .gekasistan git'te YOK, asıl ders: yedeksiz kritik doküman). (Madde 78'in
   doküman-katmanı kardeşi; madde 73'ün "onarım betiği çalıştırma" kuralının
   gerekçesi bizzat yaşandı.)


83. **GÖÇTE KOPYA İDDİADIR, KANIT DEĞİLDİR — YÜKLEME NOKTASI, İSTİSNA

   SÖZLEŞMESİ VE TAHSİS KANITLA (F.27-G6c-1, 14.11):** Üç ayrı kanıt

   biçimi: (a) A/B'de YÜKLEME NOKTASI `ReflectionClass::getFileName()` ile

   doğrulanmadan hiçbir sayı geçerli değildir — worktree vendor junction'i

   composer'in `__DIR__` çözümlemesiyle ANA src'ye kaçar (madde 82

   ailesinin ölçüm-katmanı kardeşi; G5a "junction YASAK" kuralına yeniden

   düşüldü, `ab_check` yakaladı). (b) Kopyanın istisna/mesaj sözleşmesi

   olduğu gibi ALINMAZ: kopya null-anahtarı "Duplicate key" mesajına

   düşürüyordu (politika dalı yalan söylüyor) — hedef tipin D2/D3 kilitleri

   korundu, çakışma `InvalidArgumentException`'da kaldı. (c) Politika

   uygulamanın ÇAĞRI DESSETİ tahsis tuzağı taşır: toGroupedDictionary'yi

   "her öğede addKeyValueWithConflict(FirstWins)" yapmak her öğede `new

   ArrayList` tahsisi demekti — A/B 45,7→53,6 ms GERİLEME ölçtü; doğru

   desen `tryGetValue` TEK probe + liste referansıyla biriktirme (−%42).

   Kural: sözleşme göcünde kopya davranışı probe ile doğrulanır, A/B'siz

   performans gerekçesi commit'e girmez.

84. **write_file BETİKLERİ CRLF YAZAR — BETİK-İÇİ ÇOK SATIRLI SABİT YAZMA;
   SATIR-DİZİSİ + implode KULLAN; EOL SAYIMI KANITTIR (F.27-G6c-1 kapanış,
   14.11):** write_file araç çağrısı ürettiği .php betiğini CRLF kaydeder;
   betik-içi NOWDOC / çok satırlı string sabitleri bu yüzden ZATEN CRLF
   içerir. Hedefte str_replace("\n","\r\n") bu sabitleri "\r\r\n" (çift-CR)
   yapar; onarım sanılan str_replace(["\r\n","\r"],"\n") çift-CR'yi "\n\n"
   çevirip her satırı ikiye katlar. Bu oturumda beş dosya birden bozuldu
   (README +12, F.27 +15, GUIDELINES +69, DECISIONS +29 satır; handover 2×).
   Kurallar: (a) doküman ekleme/onarım betiğinde ÇOK SATIRLI sabit YASAK —
   içeriği tek-satırlık string DİZİSİ olarak kur, hedef EOL ile
   implode("\r\n" | "\n", $satirlar) birleştir (tek satırlık sabitler
   CRLF'sizdir, güvenlidir); (b) EOL dönüşümü tek geçiş
   preg_replace("/\r*\n/", $hedefEol, $s) — çift-CR'yi hedefe indirir,
   gerçek boş satırı (\r\n\r\n) KORUR; (c) yazım sonrası EOL SAYIMI
   kanıttır (LF==CRLF==CR ve çift-CR==0); içerik araması tek başına yetmez
   — str_contains/BAŞARILI muhteva+EOL kanıtı değildir (madde 82(e)
   genellemesi); (d) depo dosyalarında depo standardina uy (README eol=lf,
   .gekasistan CRLF) — `git check-attr text eol -- <dosya>` ile sor.

85. **NEGATİF TESPİTİ ARAMA BAYT-DUYARLILIĞINA KURBAN ETME — YOKLUK İDDİASI
   ÜÇ VARYANTLA + CANLI ÇAĞRIYLA DOĞRULANIR (F.27-G6c-2 kapsam etüdü, 15.11):**
   G6c-2 kapsamı çıkarılırken `function empty` araması case-sensitive koşuldu;
   koddaki gerçek ad `function Empty` (sermaye E) olduğundan 0 eşleşme verdi ve
   "ana repoda `empty` YOK, kopyadan gelecek yeni yüzey" YANLIŞ negatifi üretildi.
   Kullanıcı itirazı üzerine case-insensitive tarama + canlı çağrı yapıldı:
   `Enumerable::Empty()` arayüzde + gövdede tanımlı, `Lookup::$emptyStream`
   tüketicisi ve 25+ test çağrısıyla BASTAN BERİ canlıydı; PHP metod adlarını
   case-insensitive çözdüğü için `Enumerable::empty()` de çağrılıyordu.
   Kurallar: (a) bir yüzeyin YOKLUĞU en az üç varyantla aranır — case-insensitive
   regex (`/function\s+X\s*\(/i`), alt-dize (`X` ham, sermaye varyantlarıyla) ve
   tam imza; tek varyantla bulunan "0 eşleşme" kanıt DEĞİLDİR. (b) varlık iddiası
   CANLI çağrı ile doğrulanır (`ReflectionMethod` + gerçek çağrı + çıktı); "yok"
   demek "var" demekten PAHALIDIR — yanlış "yok", mevcut yüzeyin yeniden icat
   edilmesiyle sonuçlanır. (c) Bu, madde 83'ün (kopya iddiadır) KENDİ probe'umuza
   uygulanmasıdır: kopyanın "yeni" dediği yüzeyin ana repoda zaten olması da bir
   (d) KARDEŞ TUZAK (aynı oturum): probe'un `chk()` beklentileri elle yazılınca
   üretilen FAIL'ler motoru değil probe'u suçlattı — anahtar-koruma için "dizi
   kaynağı → anahtar düşer, generator → korunur" VARSAYILMIŞTI. Kural: probe FAIL'ı
   her zaman ÖNCE probe'un kendi varsayımı şüphelisi olarak okunur; motoru
   suçlamadan önce aynı iddia ham PHP (`foreach`, `array_keys`) ile karşılanır.
   (d-son) KURALIN KENDİ KANITI: bu madde yazıldıktan sonra (d) varsayımı
   `g6c2_keycheck.php` ile test edildi ve YANLIŞ çıktı — anahtar koruma
   KAYNAK-TİPİNDEN bağımsızdır, yalnız `toArray(true)` bayrağına bağlıdır (dizi ve
   generator `toArray(true)`'da İKİSİ de anahtarı korur; `toArray(false)` ikisinde
   de düşürür). Doğru sonuç: `reject`/`partition` anahtar-koruma sözleşmesini motor
   ZATEN veriyor, kaynak-tipi dalı gerekmez. Madde 85 yazılırken (d) doğrulanmadan
   yazılmıştı — madde 82(e)'nin kendi maddemize uygulanmış hâlidir; ders silinmedi,
   düzeltilip iz bırakıldı (append-only kuralı: yanlış cümle üstüne düzeltme yazılır).

86. **HEDEF MODELDE TIP GÖRÜNÜRLÜĞÜ, SAYIM KANALI VE HIZLI YOLLAR BİRBİRİNE
   BAĞLIDIR — KERNEL SWAP ÜÇÜNÜ BİRLİKTE DOĞRULAR (F.27-G6c-3b-1, 15.11):**
   G6c-3b-1 govde gocunde uc bulgu tek kokten cikti: `wrap`in fabrika modeli
   (`factoryOf` 6 dal) her kaynagi Closure/GeneratorIteratora cevirip
   `$iterable`dakinin SOMUT TIPINI siliyordu. Silinen sey hız degil BİLGİYDİ:
   (a) dizi → GeneratorIterator → `countFactoryOf` Countable kapisi NULL (sayim
   O(1) kanali olu); (b) motorlarin tip-tanili hizli yollari (TakeLastIterator
   B4 `SeekableIterator+Countable` dali) gorunmez; (c) motor cocugunu taniyamaz.
   Kurallar: (a) **hedef modelde kaynak SOMUT tip olarak saklanir**; sarmalama
   yalniz gercekten gereken yerde (ham generator → GeneratorIterator, traversable
   olmayan nesne → Closure). (b) **Sayim kanali KURULUMDA BIR KEZ hesaplanir**:
   `countFactoryOf` motor dalinda `findCount()`u bir kez çağırıp sonucu sabitler;
   her `count()`ta degil — aksi halde zincir sorgusu tekrar tekrar calisir.
   (c) **B4 GENELLEMESI: tip-tanili hizli yol motorun CHILD TIPINE bakar.**
   Kernel swap child tipini degistirirse hizli yol KENDILIGINDEN GELMEZ, yeni
   tip icin YENIDEN KURULMALIDIR. Olcum: B4 gerilemesi 8x (0.77 → 6.12 ms),
   cozum `is_array` → `array_slice` Yol 0 (0.02 ms, seek yolunun onune).
   (d) **TERS TUZAK — `findCount()` zinciri child olarak `Enumerable` gorurse
   `is_countable` → `count()` → TAM GEZINTI yapar** (olculdu: 1M oge, 32 ms).
   Ctor zincir duzlestirmesi (`$source->iterable` devralma) motorun childini
   pratikte hic `Enumerable` birakmaz; ama sayim kisa yolu kuran her yardimci
   bu dali ya `findCount()`u BIR KEZ cagirarak ya da zincir duzlestirmesine
   guvenerek gezer — "sayim sorgusu akis gezmesin" ilkesi her yeni girdi
   noktasinda kontrol edilir. (e) **GOVDE GOCU OLCUMU PROBE + A/B IKILISIDIR:**
   probe (99 vaka) davranis paritesini, A/B (sink esit + getFileName kaniti,
   madde 83) performans paritesini kanitlar; birisi tek basina yetmez. G6c-3b-1
   sonucu: 22 farkin TAMAMI sayim kanali (kabul, K-B), gerileme YOK, kazanc
   chunk→count %100 / takeLast %98 / take %89 / limit %63.

87. **EOL KARMASIK OLABİLİR — HEDEFLİ DÜZENLEME EOLU DOSYADAN OKUR; DÜZENLEME
   SCRIPTİNİN KENDİ EOLU AYRI TUZAKTIR (F.27-G6c-3b-1, 15.11):**
   Madde 84 "dokuman CRLF, src LF" diyordu; G6c-3b-1 etudu gercegin KARMASIK
   oldugu ortaya cikardi: depo i/lf + calisma agaci w/crlf (.gitattributes
   eol=lf) — yani calisma kopyasindaki src dosyalari CRLF gorunur; ANCAK
   `src/Enumerables/Iterators/` altinda gercekten LF olan dosyalar da var
   (PeekIterator, InjectIterator, KeyedInjectIterator, ReverseIterator).
   Kural: (a) hedefli PHP patch EOLU **dosyanin kendisinden** tespit eder
   (`substr_count($s,"\r\n") === substr_count($s,"\n") ? CRLF : LF`), sabit
   varsaymaz. (b) **IKINCI KATMAN:** duzenleme scriptinin kendisi de CRLF
   yazilmis olabilir; icindeki nowdoc/search blogu `\r\n` icerir ve hedefin
   EOLuna cevirirken `\r\r\n` uretir → 0 eslesme. Kalip: search/replace
   oncesi `str_replace("\r\n","\n",$blok)` ile LFa indir, SONRA hedef EOLuna
   cevir (`g6c3b_stepA.php` kalibi). (c) Yazim sonrasi geri-oku (madde 84)
   aynen gecerli: UTF-8 + CRLF==LF==CR + cift-CR==0.

88. **TRAIT BÖLÜNMESİ KALIBI — #[\Override] TRAIT'TE ÇALIŞIR, @use<T> BEYANI
   ZORUNLU, ÜRETİCİ BLOĞU KAYNAKTAN BYTE-BİREBİR ÇEKER (F.27-G6c-3d-1, 17.11):
   Enumerable.php (2593 satır) trait'lere bölünürken üç kalıp kanıtlandı
   (hepsi oturum içi probe, `workspace/traitprobe/` + `g6c3d_override_test.php`):
   (a) `#[\Override]` TRAIT GÖVDESİNDE geçerlidir (PHP 8.5.11; interface impl +
   parent override; negatif: override yoksa FATAL) — attribute'u bloğa DAHİL et,
   silme; ilk taslak attribute'u geride bırakıp ana dosyada YETİM bırakıyordu.
   (b) PHPStan trait gövdesinde ANA SINIFIN protected alan/metotlarına erişimi
   çözer (level 6 + 8); `@phpstan-property`/`@phpstan-method` beyanı GEREKMEZ.
   (c) GENERIC trait: sınıf tarafında `/** @use Trait<TValue> */` beyanı ZORUNLU
   (missingType.generics — beyansız 4 hata). (d) TAŞIMA ÜRETİCİSİ blokları
   kaynak dosyadan byte-birebir çekmeli (elle yazım = madde 68/83 ihlali riski);
   docblock geriye taraması `*/`→`/**` sınırlı + attribute satırları bloğa dahil.
   (e) TRAIT = DERLEME ZAMANI KOPYA: davranış/performans değişmez; A/B uydurma,
   probe diff 0 yeterli kanıt (G6c-3c emsali). (f) üretici heredoc gövdesi
   buton-EOL taşır (madde 87b) — her koşu sonrası LF'a indir + say.

89. **TAMPONLU MOTORDA child-BAGLANTISI ile GOVDE-KAYNAGI FARKLI SEYLERDIR — reversedViaClone GENELLENEMEZ, YANLIS KISA YOL ÜRETIR (F.27-G6c-2c, 17.11):**
   PartitionIterator ilk taslaginda `reversed()` tampon doluyken ters yayim uretiyordu
   (`reversedRows`). Test zinciri `[1,2,3,4] -> eslesen [2,4] -> reversed [4,2]` GECTI —
   ama motorun `setChildIterator(kaynak)` baglantisi ile govdesinin okudugu tampon FARKLI
   kaynaklardir; `reversedViaClone` deseni child'i ters baglar, govde ise tamponu ILERI
   sirayla okur → partition eslesme mantigi atlanir, YANLIS kisa yol. Tedavi: `reversed()`
   HER ZAMAN notr null; cagiran ReverseIterator tamponuyla DOGRU sonucu kurar. Kisa yol
   felsefesi (K-O + CachedIterator populate-oncesi): ya KESIN bilgi ya notr null, tahmin yok.
   Kural: bir motor hem child zinciri hem ayri bir tampon/durum tasıyorsa, zincir kisayollari
   (reversed/findCount) govdenin gercek kaynagina bakmali — child'a degil. Child ile govde
   kaynagi ayni olmayan motorlarda zincir kisayolu ya notr ya govde-kaynagi uzerinden kurulur.

90. **FLOW MUHAFIZINDA ZINCIR-ICI GHOST SAHTE-YESIL/SAHTE-KIRMIZI ÜRETIR — GHOST AYAGI TERMINAL CALLABLE YA DA SOMUT TIP OLMALI (F.27-G6c-2c, 17.11):**
   ghostFlatteni `flatten()->where(fn($v) => $v->ghostFlatten())` icine koydum; flatten
   `EnumerableInterface<mixed>` dondurunce where deger akisi mixed olur, mixed->ghost() hata
   ÜRETMEZ → muhafiz KIRMIZI (ghost yakalanmadi). Düzeltme: ghost ayagini terminal callable
   icine tasi (sum/orderBy deger akisi) ya da somut tipe ozgu metot (madde 64 kalibi). Kalici
   kural: zincir donduren (EnumerableInterface) bir metot icin muhafizin ghost ayagi ARA
   zincir adiminda degil, tipin UC NOKTADA kullanildigi terminal/ozgu noktada olmali; "daralma
   dusunce ghost gercekten kirmiziya duser mi?" sorusu negatif kontrolle dogrulanir (madde 64).

91. **ESKI DAVRANIŞ KİLİT DEĞİLDİR — BEYAZ LİSTE BUG ETİKETİYLE ZORUNLU; TEK
    GUARD ÜÇ YÜZEYİ ZEHİRLEYEBİLİR (F.27-G6d, 18.11, commit `c004774`):**
    RepeatIterator etüdü ESKI kodda 4 CANLI bug buldu (offsetGet(0) throw /
    offsetGet(count) atmıyor / float-null-bool offset sızması / repeat(x,-1)->count()
    = -1 sessiz) ve probe ESKI'yi altın model alsa bu bug'ları kilitlerdi. Kural:
    (1) ESKI/after diff'te her FARK hangi BUG numarasına karşılık geldiğiyle etiketlenir;
    etiketsiz fark BEKLENMEYEN sayılır (10/10 etiketli, 0 beklenmeyen). (2) Bir guard
    düzeltmesi sonrası guard'a DELEGE EDEN iç tüketiciler taranır: offsetGet(0) hatası
    createReversed() (delege çağrı → repeat()->reverse() anında throw) ve
    elementByKey(0) (ElementTrait ArrayAccess yolu) üzerinden iki yüzeyi daha kırmıştı;
    düzeltme K4 ile delege kaldırılarak (doğrudan yield) kökten kapandı. (3) Model
    kardeşi taraması (madde 62) göç KAPANIŞINDA borç kaydına yazılır ve probe'la
    doğrulanır: RangeIterator'ın kapattığı guard/mutable-index kalıplarının RepeatIterator
    kardesinde canlı olduğu etütle çıktı — "kardes kapandı" varsayımı yasak.

92. **TEK-SATIR ANCHOR BİR CÜMLENİN PARÇASINA DENK GELEBİLİR — EKLEME
    NOKTASI BULUNCA KOMŞU SATIRLARIN BÜTÜNLÜĞÜ KONTROL EDİLİR (F.28 kapanışı,
    11.12.2026):** Madde 82 "anchor'u çok-satırlı string değil TEK-SATIR needle +
    satır-index ile bul" diyordu; F.28'de tek-satır needle doğru bulundu ama o
    satır iki satırlık bir cümlenin İLK satırıydı. REVİZYON notu o satırın
    ardına eklenince cümlenin devamı ("korunacak (saf PHP heap).") notun ALTINDA
    YETİM kaldı — markdown'da ayrı paragraf olarak görünüyor, anlam bozuk.
    Yakalanma biçimi: kapanış turunda dry-run'da komşu satır dokümü okundu.
    Kural: (1) ekleme noktasına karar verildikten sonra HEM ÜST hem ALT 1-2 satır
    okunur (anchor satırı cümle ortasında bitiyorsa — nokta/noktalı virgül
    yoksa — devam satırı vardır); (2) ekleme sonrası hedef bölge ±5 satır
    geri okunur, "dosya yazıldı" başarı değildir (madde 82(e) genellemesi);
    (3) onarımda içerik SİLİNMEZ, birleştirilir — yedek al, sonra düzelt.

93. **SINGLETON VARSAYIMI KANIT İSTER — KİMLİK YERİNE DAVRANIŞ KİLİDİ YAZ
    (F.28, 11.12.2026):** `assertSame(Comparer::ordinal(), $restored->getComparer())`
    yazıldı; probe gösterdi ki `Comparer::ordinal()` singleton DEĞİL (her çağrı
    `new self`), `__unserialize` de yeni nesne üretiyor → kimlik iddiası yanlış.
    Aynı sınıfta `invariant()` ve `Default()` singleton (static local cache).
    Yani aynı ailenin iki fabrikası iki farklı kimlik sözleşmesi taşıyor —
    tahminle `assertSame` yazılamaz. Kural: (1) bir factory'nin singleton
    olduğunu iddia etmeden önce probe et (`$a === $b`); (2) serileştirme
    round-trip testlerinde KİMLİK yerine DAVRANIŞ kilidi yaz —
    `assertSame(1, $restored->getComparer()->compare('a','B'))` ordinal
    davranışını kilitler ve kimlik varsayımı taşımaz; (3) kimlik kilidi
    YALNIZ probe'la doğrulanmış singleton'larda (2.12 null-temsil ve
    F.20d-2b `invariant()` kimlik kilidi emsali — orada kimlik İSTENEN
    sözleşmeydi ve testle korunuyordu).


94. **GEVŞETİLEN İMZADA HER TİP-ÖZEL AYAK ÇİFT TARAF DARALTMASI İSTER —
    SINIF EŞİTLİĞİ RUNTIME GARANTİSİ FLOW'A GÖRÜNMEZ (F.29, 11.12.2026,
    commit `b6a73e1`):** eşitlik kapısı `CollectionInterface` →
    `AsEnumerableInterface` genişletilince `eqCollection` imzası `\Traversable`
    oldu. Gövdedeki `$x instanceof GroupingInterface` dalında `$x->getKey()`
    çağrısı PHPStan'de temiz, ama `$y->getKey()` → "Call to an undefined method
    Traversable<mixed,mixed>::getKey()". Neden: `$x::class === $y::class` (1.
    madde) runtime'da `$y`yi de Grouping yapar, ama bu bir VERİ AKIŞI
    garantisi; flow `$x` daralmasını `$y`ye taşımaz. Doğru kalıp: tip-özel
    ayak `$x instanceof X && $y instanceof X` ÇİFT daraltmasıyla yazılır (her
    iki taraf da daralır). Kural: bir imzayı gevşetip (somut arayüz →
    `\Traversable`/`object`) gövdede `instanceof` dalları bırakıyorsan, her
    dalın her iki tarafını da daralt — tek taraf daraltma yalnız `$x` için
    çalışır, `$y`de sahte-akıl. Emsal: DictionaryInterface dalı zaten
    `$x instanceof DictionaryInterface` idi ama yalnız `$x` okunuyordu
    (`$y`den `getKey` benzeri tip-özel metot çekilmiyordu); Grouping dalı
    ÇİFT okuma yaptığı için ihlali ilk o açığa çıkardı.

95. **TEST EKLERKEN BİTİŞİK-İKİNCİ-DOCBLOCK TUZAĞI — ANNOTATION MEVCUT
   DOCBLOCK'UN İÇİNE YAZILIR (F.30, 12.12.2026):** `@requires extension intl`
   ekleyen betik, hedef metodun üstüne AYRI bir `/** ... */` bloğu koydu;
   metodun zaten `@dataProvider` taşıyan docblock'u vardı → iki bitişik
   docblock oluştu. PHPUnit 10 yalnız SON bitişik docblock'u okur; ilki
   (dataProvider) karardı ve intl'li kapıda "1 error" doğurdu (veri sağlayıcı
   bulunamadı). KURAL: bir üyenin mevcut docblock'u varsa annotation ORAYA
   (` * @...` satırı olarak) eklenir; docblock yoksa standalone konur.
   Tek-satırlık docblock (`/** x */`) önce çok-satırlığa çevrilir.
   Ayrıca: toplu test-göçü betikleri KANIT TABANLI olmalı (koş → düşeni
   etiketle → sabit-nokta); sembol taraması dolaylı kullanımları kaçırır
   (orderBy→Comparer::Default, Str dilli yol, provider'da Sorted* ctor).

96. **HATA DEFTERİNDE ÜÇ NUMARA İKİŞER KEZ KULLANILMIŞ — ATIF NUMARAYLA
    DEĞİL BAŞLIKLA YAPILIR (18.12.2026 doküman denetimi):** 50 (`setAccessible`
    DEPRECATED / Docker `php:8.5-cli` + intl), 51 (`foreach` object anahtar /
    `array_splice` null), 52 (sparse array bellek / `trait.unused`). Somut hasar:
    `project_structure.md` "kanal dersleri hata defteri 50" diyordu — doğru hedef
    Docker maddesi, aynı numara `setAccessible`'e de gidiyor. Append-only kuralı
    gereği numaralar DEĞİŞTİRİLMEDİ (eski atıflar kırılmasın); KURAL: bir maddeye
    atıf yazarken numara + ilk üç kelime birlikte yazılır ("hata defteri 50 —
    Docker intl"). Yeni madde eklerken numara vermeden önce o numaranın defterde
    var olduğu kontrol edilir. Ayrıca dört madde numarasız kalmıştı (git
    log --pretty, Docker ro mount, PowerShell+CRLF markdown, bellek ayrı süreç) —
    bunlar numaralandırılmadı, başlıkla anılır.

97. **ARAÇ EOL DAVRANIŞI İKİ KEZ YANLIŞ TEŞHİS EDİLMİŞ (18.12.2026; madde
    87/87b'yi DÜZELTİR — append-only: eski madde silinmez, ders yeni numaraya):**
    (a) "write_file/edit_file ARACI buton-EOL (CRLF) yazar" iddiası YANLIŞ.
    Ölçüm: CRLF ile oluşturulmuş dosyaya `write_file` yazıldı → sonuç saf LF;
    LF dosya → LF. Araç CRLF DAYATMIYOR, LF yazıyor. Asıl risk tersi: araç
    CRLF'li dosyayı LF'a düşürür.
    (b) "`git checkout --` CRLF'li döndürür (core.autocrlf=true) — checkout
    sonrası EOL sayımı ZORUNLU" iddiası YANLIŞ. Ölçüm: `src/ArrayList.php`
    silinip `git checkout --` ile geri alındı → CRLF=0, LF=874. Neden:
    `.gitattributes` `*.php text eol=lf` satırı `core.autocrlf=true`'yu EZER.
    KALICI KURAL: (1) depo standardı LF ve `.gitattributes` bunu garanti eder —
    `src/`, `tests/`, `*.md`, `*.json`, `*.neon`, `*.xml` checkout'ta LF döner;
    (2) EOL sayımı yalnızca `.gekasistan/` (CRLF standardı) ve depo dışı
    dosyalarda gerekir; (3) EOL'u en sık kendin bozarsın: Python'da `newline=""`
    ile oku, satırsonlarını önce LF'a indirip hedef standarda TEK geçişte çıkar,
    sonra SAY (bu denetimde iki kez karışık EOL üretildi ve ölçümle yakalandı);
    (4) bir aracın davranışını kurala yazmadan önce İKİ yönlü probe et
    (LF→?, CRLF→?) — tek gözlem genelleme için yetmez (madde 93 emsali).

98. **DOKÜMANDA SABİTLENEN HER SAYI/YOL BAYATLAR — ÜRETEN KAYNAKTAN OKUNUR
    (18.12.2026):** `project_structure.md` "flow:check (22 ghost)" diyordu;
    probe'ta 32 `@flow-expect` var ve flow-check çıktısı N'i zaten basıyor.
    Aynı hata `session_handover.md`'de: "Worktree kalıcı: m6b_old + f21_base" —
    `git worktree list` ikisini de `prunable` gösteriyor, dizinler YOK; aynı
    dosyanın başka satırı "A/B worktree'i iş sonrası SİLİNİR" diyor (kalıcı ve
    silinir yan yana). KURAL: bir sayı/yol ikinci yerde KOPYALANMAZ, üreten
    kaynağa atıf yazılır (probe dosyası, `git worktree list`, komut çıktısı).
    Kopyalanması şartsa ölçüm tarihiyle birlikte yazılır.

99. **DECISIONS.md ARTIK REPO İÇİNDE: `.gekasistan/DECISIONS.md` (18.12.2026):**
    Eski yol `C:\gekasistan\workspace\DECISIONS.md` GEÇERSİZ. Taşıma
    bayt-birebir (md5 `ab531199847bfb979e91b47fc1a1e9fc`). Gerekçe: karar
    dosyası projenin parçası; repo dışında durduğu sürece kök README'nin on
    "DECISIONS madde X" atfı klonlayana hiçbir şey ifade etmiyor ve dosya tek
    makineyle birlikte kaybolabiliyordu. `.gekasistan/` gitignore'da KALMAYA devam
    eder (dağıtıma girmez) — taşınma dosyayı git'e sokmadı, yedeği projeyle aynı
    ağaca koydu. KURAL: DECISIONS yolu dokümanlarda mutlak değil
    `.gekasistan/DECISIONS.md` olarak anılır.

100. **KAPI KOMUTLARININ ZATEN YAPTIĞI KONTROL AYRICA KURAL OLARAK
    TUTULMAZ (18.12.2026):** "her düzenleme sonrası `php -l`" ve "test SAYISI
    önceki turla karşılaştırılır" kuralları, PHPStan (level 6, ignore'suz) ve
    phpunit'in zaten garantilediği bir şeyi elle tekrarlıyordu: parse
    edilemeyen dosyayla yeşil kapı koşusu mümkün değil. Elle tekrarlanan her
    kontrol, LLM'in ana işten düşürdüğü bir turdur. Kural: bir kontrolü ancak
    kapı YAKALAMIYORSA kurala yaz (ör. `git diff --stat` — silinen test
    sayısını kapı yakalamaz, diff yakalar). Kapsam daraltması: `php -l` yalnız
    toplu/betikli düzenlemede.

---

101. **EOL MADDELERİNİN ÜÇÜ DE BUGÜN GEÇERSİZ — ARAÇ DAVRANIŞI İKİ YÖNLÜ
     PROBE İLE ÖLÇÜLMEDEN KURALA YAZILMAZ (18.12.2026; 84, 87 ve 97'yi
     DÜZELTİR — append-only, eski maddeler silinmedi):**

     Ölçüm (bugün, aynı oturumda dört araç × iki başlangıç EOL'u):
     - `write_file`: CRLF dosyaya yazdı → sonuç saf LF. LF dosya → LF.
       Yani araç LF YAZIYOR, mevcut EOL'u KORUMUYOR.
     - `edit_file`: CRLF dosyada CRLF 3→3, LF dosyada LF 3→3. Mevcut EOL'u
       KORUYOR.
     - `append_file`: CRLF dosyaya CRLF, LF dosyaya LF ekledi. KORUYOR.
     - `git checkout --`: LF döndürüyor (madde 97(b) doğrulandı).

     Maddenin geçersiz kıldığı önceki iddialar:
     - Madde 84 "write_file araç çağrısı ürettiği betiği CRLF kaydeder" →
       BUGÜN YANLIŞ (tam tersi: LF kaydeder). 84'ün çıkardığı pratik kural
       (çok satırlı sabit yerine satır dizisi + implode) hâlâ iyi bir alışkanlık,
       ama CRLF gerekçesi geçersiz.
     - Madde 87 "çalışma ağacı w/crlf" → BUGÜN YANLIŞ; `.gitattributes`
       `*.php text eol=lf` + `core.autocrlf=true` kombinasyonunda çalışma
       ağacı LF (ölçüldü: src/ArrayList.php checkout sonrası CRLF=0, LF=874).
     - Madde 97(a) "write_file/edit_file" dedi → YARISI YANLIŞ: edit_file EOL'u
       koruyor, yalnız write_file LF'a düşürüyor. İki aracı tek saymak hatası.

     KALICI KURAL:
     - EOL riski tek yönlü: araçlar CRLF DAYATMIYOR; write_file CRLF'li dosyayı
       LF'a DÜŞÜRÜR. Bu yüzden CRLF standardı olan `.gekasistan/` içinde
       write_file KULLANMA — `edit_file`/`append_file` kullan ya da yazdıktan
       sonra tek geçişte CRLF'a çıkar (önce tüm satırsonlarını LF'a indir,
       sonra tek geçişte CRLF'a çıkar).
     - Depo tarafında EOL düşünme: `.gitattributes` `text eol=lf` kefil.
     - Bir aracın davranışını kurala yazmadan önce İKİ yönlü probe et
       (LF→?, CRLF→?) ve ARACIN ADINI TEK TEK an — "edit_file/write_file"
       gibi ikili saymak, birinin davranışını diğerine atfeder (97'nin hatası).
     - Bu maddenin kendisi de eskir: araç kodu değişebilir. Bir EOL kuralına
       dayanmadan önce bugün tekrar ölç; madde numarası kanıt değil, iddiadır.
     - Biçim notu: hata defteri maddesinin İÇ listesi numara ile DEĞİL tire ile
       kurulur — `^\s*\d+\.\s` sayımı iç listeyi madde başlangıcı sanar
       (bu madde yazılırken üretildi ve düzeltildi; bkz. 96).

102. **TOPLU DOĞRULAMA: YEDİ MADDE BUGÜN GEÇERSİZ VEYA YANLIŞ YÖNLENDİRİYOR
     (18.12.2026; 14, 15, 24, 39, 45, 60, 78'i düzeltir — append-only, eski
     maddeler silinmedi):** 101 maddenin tamamı tek tek ele alındı; ölçülebilir
     olanlar bugün yeniden üretildi (PHP 8.5.11, PHPStan 2.2.15 level 8, PS 5.1).

     **A) YANLIŞ YÖNLENDİREN — kod yazımını bozar:**

     - **39 (ikinci yarı):** "`current()` (node objesi)" iddiası YANLIŞ. Ölçüm:
       `SplDoublyLinkedList::current()` boş kümede bile DEĞER döndürüyor
       (`string('a')`), node objesi DEĞİL; `getNode()` metodu da YOK. Yani SPL
       tarafında PHP'den node'a erişen hiçbir API yok — ne `foreach`, ne
       `current()`. Maddenin "içeriden node-tabanlı unlink yaz" reçetesi
       uygulanamaz. Doğru geçiş yolu: kendi düğüm yapını kendin tut (LinkedList
       `Utils\LinkedListNode`'un yaptığı gibi) ya da değere göre silmeyi
       `rewind()/current()/next()` + `key()` konumuyla yap.
     - **60 (yarı geçersiz):** "boş generator `AppendIterator::append()` içinde
       `rewind()`'da patlar, PHP 8.5.11'de hâlâ açık" → BUGÜN İKİ YOLLU:
       `append(new IteratorIterator($bosGenerator))` + `foreach` → **patlamıyor**
       (n=0); `append($bosGenerator)` sarmasız → **patlıyor** ("Cannot traverse
       an already closed generator"). Tuzak gerçek, ama tetiği sarmasız
       append. `ConcatIterator` çözümü hâlâ gerekli (kendi başına bir sarım
       katmanı), ancak "boş koleksiyon + zincir testi şart" kuralı geçerli.
     - **45 (ikinci yarı):** "parent'ın ctor'ı varken FARKLI İMZAYLA attribute'lı
       kendi ctor'ı de FATAL (imza uyumu isteniyor)" → koşullandırma YANLIŞ.
       Ölçüm: parent'ta ctor VAR + aynı imza + `#[\Override]` → yine FATAL
       ("no matching parent method exists"). Yani constructor'da imza
       önemsiz, attribute HİÇ çalışmaz. Maddenin "constructor'lar HARİÇ" kuralı
       doğru, gerekçesi yanlış.

     **B) BUGÜN DOĞRULANAMAYAN — sürümle ölmüş olabilir:**

     - **15:** "`@template` default'ları sıralı olmak zorunda." PHPStan 2.2.15
       level 8'de sırasız default (`@template U of string` sonra
       `@template T of int = 0`) HATA VERMEDİ; iki sıralama da aynı iki
       uyarıyı üretti (`Template type ... not referenced in a parameter`).
       Kural bu sürümde geçerli değil.
     - **14:** "generic callable tipte parantez zorunlu." Parantezli ve
       parantezsiz yazımın ikisinde de ilgili hata üretilmedi. Parantez
       okunabilirlik için iyi, ZORUNLULUK iddiası doğrulanamadı.
     - **24:** "Her dosya değişikliğinden sonra `php -l <dosya>`." Kural
       18.12.2026'da daraltıldı (madde 100): yalnızca toplu/betikli düzenleme.
       Bu madde hâlâ eski kapsamı taşıyor — çelişki burada duruyor, Guidelines
       §2 doğru taraf.
     - **78 (alt iddia):** "`php -l` satır/hint vermedi." Ölçüm: `Unmatched '}'
       ... on line 1` ve `Unclosed '{' on line 1 ... on line 2` — php -l satır
       veriyor. Maddenin ana kuralı (düzenlenen bölgeyi geri oku) sağlam;
       php -l'in yetersizliği gerekçesi zayıf. Doğru gerekçe: php -l sözdizimini
       yakalar ama YARIM MONTAJI (iki metodun gövdesinin iç içe geçmesi)
       sözdizimi hatası olmayan dosyalarda da kaçırır.

     **C) DOĞRULANANLAR (seçme — tam liste changelog/2026-12-18.md §10):**
     1, 6, 9, 11, 13, 21, 22, 25, 28, 33 (üç ayağı: `use` dönüş tipinden ÖNCE
     gelince parse hatası; native `list<float>` parametre tipi geçersiz;
     `static fn(): void =>` fatal), 35, 36 (yalnız DAVRANIŞ ayağı — `array_pop`
     O(1); %35/%40 sayıları D'de), 37, 38, 40, 42, 43, 49, 50(a), 51, 53, 54,
     55, 67, 73, 77, 79, 81, 93, 97, 100, 101, 4 (ne `EnumerableInterface` ne
     `AsEnumerableInterface` `IteratorAggregate` uyguluyor), 58
     (`tools/benchmark.php` native `\SplQueue`/`\SplStack` kullanıyor; silinen
     `Gek\Collections\Spl\*` yok).

     **D) DOĞRULANAMAZ KÜME (tek seferlik gözlem):** benchmark sayıları
     (34, 36, 59, 72, 83), "beş dosya bozuldu" (84), "14+ dosya CRLF'ye düştü"
     (87), probe JSON dosya adları (85, 86), 36'nın %35/%40'ı, 52'nin +%17'si.
     Bunlar o oturumda yaşandı; bugün yeniden üretilemez. Doğrulanamazı
     doğrulanmış gibi okumamak için kural: bu kümedeki sayılara dayanarak karar
     VERME, yalnızca yön olarak al.

     **E) KOŞULU / KISMEN DOĞRULANANLAR:**

     - **57 ayrıca:** `cmd /c findstr /c:"X->Y"` kalıbının çalışma dizinine dosya
       düşürmesi bugün yeniden üretilemedi (eşleşmeyen dosya + aynı komut: yeni
       dosya YOK). Ya quoting farkı ya davranış değişti; kural (`git add -A`
       öncesi `git status --short`) ucuz olduğu için duruyor.
     - **50(b) kısmen:** WAMP tarafı doğrulandı (`intl_get_icu_version()` YOK,
       `INTL_ICU_DATA_VERSION` = 77.1). Docker imaj iddiaları (intl varsayılan
       değil, ICU 76.1) docker koşusu gerektiriyor — bugün koşulmadı.
     - **48 kısmen:** `IntlBreakIterator` bu build'de (ICU 77.1) karakter ve
       kelime örneklemesiyle ÇALIŞIYOR, boş metin `[0]` veriyor. "Bozuk build'de
       sonsuz döngü" iddiası bu ortamda çürütülemez; bozuk build koşulu bugün
       yok. Madde koşulsuz uyarı olarak okunmamalı.
     - **52 yön doğru, sayı doğrulanmadı:** yeniden üretimde 100k dolu 4.5 MB →
       50k'si silinmiş (sparse) 4.5 MB → 10M anahtar 10.5 MB. Maddenin "+%17'de
       sabitleniyor" sayısı bu ölçümle çıkmadı (madde ayrı süreç + farklı
       yöntem diyordu). Sonuç aynı: sparse cezası küçük, compaction değmez.

     KALICI KURAL: bir maddeyi ilk kez KULLANACAĞIN zaman (atıf yapacağın,
     kodunu ona göre yazacağın) tek bir probe ile doğrula. Madde numarası
     kanıt değil, iddiadır — 101 maddenin 7'si bugün geçersiz ya da yanlış
     yönlendirici çıktı ve hepsi bir zamanlar "probe'la kanıtlı" etiketi
     taşıyordu.
     BÖLÜM B için ayrı canlılık denetimi yapıldı (BÖLÜM B başındaki not). 15
     kayıttan: 7'si bugün KAPANDI doğrulandı (3, 4, 5, 7, 8, 9, 11), 1'i kısmen
     ölmüş (2), 1'i kısmen CANLI ve somut hasar üretiyor (13 — public iç yapı;
     dışarıdan yazılınca sıralı invariant sessizce bozuluyor), 5'i zaten
     ÖLDÜ/KAPANDI etiketliydi (1, 6, 10, 12, 14), 1'i bug değil (15). Kod
     değiştirilmedi — karar kullanıcıya ait.
103. **ARAÇLAR EOL DÖNÜŞTÜRMEZ — İÇERİĞE SADİKTİR; 97 VE 101'İN (a)
     YARISI YANLIŞ (18.12.2026, kullanıcı uyarısıyla yeniden ölçüldü):**

     97(a) "araç LF yazıyor", 101 "write_file CRLF'li dosyayı LF'a düşürür,
     edit_file/append_file koruyor" diyordu. İkisi de aynı ölçüm hatasından:
     araca gönderilen İÇERİK LF idi. Araç ne dosyanın EOL'una bakıyor ne de
     kendi bir standart dayatıyor — gönderilen baytları yazıyor.

     Yeniden ölçüm (üç araç × iki içerik × iki başlangıç dosyası):
     - `write_file`, içeriğe CRLF gönderildi → dosya CRLF (2 CRLF, 0 LF).
     - `write_file`, içeriğe LF gönderildi → dosya LF. Mevcut CRLF dosyanın
       üstüne LF içerik yazınca dosya LF oldu: nedeni "dönüştürme" değil,
       içeriğin zaten LF olması.
     - `edit_file`, CRLF dosyada çok satırlı replace_block → blok İÇİNDEKİ LF
       olduğu gibi kaldı, dosyanın kendi satırsonu sona eklendi:
       `one\r\nTWO\nX\r\nthree\r\n` → KARMA EOL.
     - `append_file`, CRLF dosyaya LF içerik → `one\r\ntwo\r\nthree\nfour`
       → KARMA EOL.

     Üçünün ortak davranışı: İÇERİĞE SADİK. Dosyanın EOL'unu korumuyor,
     dönüştürmüyor, denetlemiyor.

     KALICI KURAL:
     - EOL'u belirleyen tek şey aracın içine koyduğun metin. CRLF standardı
       olan bir yere (`.gekasistan/`) CRLF satırsonu ÜRETMEN gerekiyor;
       editör/LLM/Python string doğallığı LF üretir, o yüzden LF sızar.
     - Bu, "write_file kullanma" yasağı DEĞİL — 101'in o önerisi geçersiz.
       Üç araçta da geçerli olan tek şey: üretilen içeriğin satırsonunu
       sen kontrol et.
     - En sağlam kalıp: aracı hangi modda kullanırsan kullan, yazdıktan sonra
       hedef dosyada TEK GEÇİŞ normalizasyon yap (tüm satırsonlarını LF'a
       indir, sonra hedef EOL'a çıkar) ve SAY. 97'nin (3) ve (4) bentleri
       doğruydu; (1) ve (2)'nin gerekçesi bu maddeyle değişti.
     - Sayım komutu: `CRLF = dosya.count(b"\r\n")`, `LF-only =
       dosya.count(b"\n") - CRLF`. İkisi birden sıfırdan büyükse karışık.
     - 97 ve 101 silinmedi (append-only); (a) bentleri bu maddeyle geçersiz.
       97(b) (git checkout LF döndürür) ve 101'in probe biçimi uyarısı
       (iki yönlü + araç adı tek tek) hâlâ geçerli — hatta bu maddenin hatası
       tam olarak o uyarının gerekçesini doğruluyor: tek yönlü probe yaptım.

---

104. **FAZ DOSYASININ SAYDIĞI KAPI HER COMMIT'TE KOŞULUR; YENİ TEST
     KOMŞU TESTİN @requires KALIBINI DEVRALIR (19.12.2026, F.33 oturumu):**

     Hata 1 — dördüncü kapı altı adım boyunca hiç koşulmadı. F.33 faz
     dosyasının `## Kapı` bölümü açıkça "üçlü kapı + intl'siz phpunit"
     yazıyordu; DEVELOPMENT_GUIDELINES §2 de intl yüzeyine dokunulduğunda
     dördüncü kapıyı zorunlu kılıyor. Altı sınıf commit'inde yalnız
     `composer check` (üçlü kapı) koşuldu. Yedinci adımda koşuldu ve
     F.33-1'de benim yazdığım test Error verdi: SortedSet ctor 2.12
     null-temsil için her koşulda `Comparer::invariant()` çağırıyor
     (SortedSet.php:109), intl yoksa `NotSupportedException`. Yani
     SortedSet nesnesi intl'siz ortamda HİÇ kurulamıyor — görünürlük
     testi değil, nesne kurulumu patlıyor.

     Hata 2 — aynı testte `@requires extension intl` yoktu. Dosyadaki her
     SortedSet testi o kalıbı taşıyordu; yeni test yazarken komşuya
     bakılmadı. Komşu kalıbını devralmak tembellik değil, dosyanın
     sözleşmesini okumaktır: @requires'ı kaldırmak testi intl'siz kapıda
     koşmaya zorlamak demek, yani hatayı gizlemek.

     KALICI KURAL:
     - Faz dosyası kaç kapı sayıyorsa her commit'te o kadar kapı koş.
       "Dokunulan yüzey intl kapısına dokunmuyor" değerlendirmesi
       yapılabilir ama koşuyu atlamak gerekçesi değildir: koş, gör,
       sonra söyle. Erken koşmak en ucuzu — F.33-1'deki hata altıncı
       adımda değil birincide yakalansaydı düzeltme tek testti.
     - Yeni test, aynı dosyadaki komşu testin sınıf/üzey @requires
       kalıbını devralır. Kaldırmadan önce komşunun neden taşıdığını oku.
     - Bir koleksiyonun ctor'u hangi koşulda hangi arayüzü kuruyor,
       test yazmadan önce ctor'un ilk satırından okunur: null-temsil
       kararı okuma noktasında çözülse bile ctor normalize() çağırıyor.
     - 100 ile çelişki YOK. 100 "kapının ZATEN YAPTIĞI kontrolü elle
       tekrar etme" diyordu; bu madde "kapının YAPMADIĞI koşuyu atlama"
       diyor. Üçlü kapı dördüncüyü kapsamıyor (hâlâ elle hatırlanıyor,
       F.31'de composer check'e bağlanacak açık iş).

---

105. **YOKLUK İDDİASI REFLECTION İLE KURULUR; GREP/ARAMA YER BULUR,
     YOKLUĞU KANITLAMAZ (19.12.2026, F.34 keşfi + kullanıcı gözlemi):**

     Olay: F.34 keşfinde `function toCollection` araması yapıldı, çıktı
     bağlam korumasıyla kesildi, arayüz imzası görüldü ve gövde ayrıca
     doğrulanmadı. Aynı oturumda kullanıcı IDE'in "go to implementations"
     komutuyla aynı sonuca vardı: "toCollection hiç implemente edilmemiş".
     İkisi de yanlıştı: gövde `EnumerableTraits/ConversionTrait.php`
     satır 170-221'de. Neden görünmüyor: `Enumerable` 15 trait'e bölünmüş
     (DECISIONS 4.7 önerisi, F.27'de uygulandı) ve 94 somut sınıftaki 1173
     kendi-bildirimi metodun 494'ünün gövdesi başka dosyada
     (`EnumerableChainTrait` 360, `ElementTrait` 24, `AggregationTrait` 21).

     Yani bu depoda "metot sınıf dosyasında yok" İSTİSNA değil, VAR
     OLANIN adı. Dosya-temelli arama bu projede sistematik olarak
     yanlış-negatif üretir.

     KALICI KURAL:
     - Bir üyenin var/yok iddiası reflection ile kurulur:
       `ReflectionClass::hasMethod()` / `getMethod()` +
       `getDeclaringClass()->getName()` + `getFileName()`. Arama (grep,
       Select-String, IDE) yalnız YER bulmak içindir; "bulamadım" cümlesi
       "yok" demek değildir. Üretici: `workspace/f34_impl_audit.php`
       (tüm Contracts arayüzleri × tüm uygulayıcı sınıflar, eksik: 0).
     - Bu kural DEVELOPMENT_GUIDELINES §1'deki mevcut kuralın ("keşifte
       arayüz uygulayıcısı sayımı = reflection implementsInterface, grep
       değil — 13/10 envanter sayıları böyle doğrulanır") kapsam
       genişletilmiş halidir: orada ÜYE SAYIMI, burada ÜYE VARLIĞI.
       Aynı kök neden, aynı tedavi.
     - Neden pahalı: yanlış-yokluk iddiası, yanlış-uygulama iddiasından
       daha pahalıdır. F.34'te "gövde yok" denseydi faz iki gün erken
       kapanır ve karar (PQ kapsam dışı) yanlış bir ön kabul üzerine
       kurulurdu. Yokluk iddiası, varlık iddiasından daha sık
       doğrulanmalıdır — 2026-12-18 OTURUM 2 §0'ın dersi aynı.
     - PHP'nin kendi garantisi üç katmanlı ve LLM disiplinine bağlı
       değil: (1) uygulanan arayüz metodu gövdesiz bırakılırsa sınıf
       HİÇ yüklenemez (abstract method fatal), (2) PHPStan level 6
       ignore'suz koşar, (3) kod tabanı `#[\Override]` kullanıyor —
       arayüzde olmayan isim compile-time fatal. Bir iddiayı bu
       garantilerden birine yaslamak, onu yeniden icat etmekten ucuz.

106. **STRICT_TYPES GÖÇÜNDE TEK SESSİZ KIRILMA NOKTASI: FLOAT DÖNDÜREN
     MATEMATİK FONKSİYONU + TİPLİ DÖNÜŞ (F.32, 23.12.2026):**

     `BitHelper::ToIntArrayLength(int $n): int` gövdesi `floor(...)`
     döndürüyordu. Gevşek modda float, `: int` dönüş tipine SESSİZCE
     sıkıştırılıyordu; `declare(strict_types=1)` aynı satırda `TypeError`
     veriyor. Test buldu (`UtilsTest::testToIntArrayLength`, `assertSame` tam
     tip bekliyor) — yani kapıların bulması için testin o satırı KESİN tiple
     doğrulaması gerekiyordu; `assertEquals` olsa görünmezdi.

     Kalıp: `floor` / `ceil` / `round` / `sqrt` / `log` / `pow` — hepsi float
     döndürür, hiçbiri tipli bir dönüşle yan yana gelmemeli. Tedavi: `intdiv()`
     + kalan kontrolü. Kuralın kaynağı DECISIONS DEĞİL, KOD: bu depoda
     `ChunkIterator::findCount()` yorumu aynı tuzağı zaten anlatıyordu
     ("`ceil()` float döndürür ve `?int` dönüş tipinde implicit çevirim
     deprecation'i üretir") ve `intdiv` kullanıyordu. DERS: göç sırasında
     bulunan her tuzak için önce kod tabanında emsal var mı diye bak — bu
     depoda çoğu zaman var ve DECISIONS ona işaret etmiyor olabilir.

     Neden PHPStan yakalamadı: level 6 + `treatPhpDocTypesAsCertain: false`.
     Float→int örtük dönüşümü bu seviyede bildirilmiyor; level 8 de bildirmiyor
     (ölçüldü — aynı dosyada level 8 yalnız `list<int>` uyumsuzluğu verdi). Yani
     bu hata sınıfı SADECE runtime'da, yani testte görünür. Göçün asıl kanıtı
     phpunit, analyse değil — DECISIONS 4.9'un uygulama protokolü madde 4 bunu
     önceden söylüyordu, F.32 doğruladı.

     Eşdeğerlik kanıtı (davranış değişmedi, tip düzeldi): `floor((n-1)/S + 1)`
     ile `intdiv(n-1, S) + 1` PHP'de brute-force kıyaslandı; `n = 1..200000`
     için `S = 64` ve `S = 32`de birebir aynı sonuç.

107. **DOSYAYI BAYT DÜZEYİNDE KENDİN YÖNETME — EOL'U WORKTREE'DEN
     TÜRETME, UTF-8'İ ELLE ENCODE ETME (23.12.2026, F.32 sırasında iki kez
     ölçüldü):**

     Aynı kök nedenin iki yüzü: bir dosyanın bayt akışını araç yerine elle
     kurmaya çalışmak. İkisinde de bozulma ekranda görünmüyor.

     (a) EOL'u worktree'den türetmek. F.32'de 51 dosyaya `declare` eklenirken
     her dosyanın EOL'u "ilk satırında ne varsa" diye belirlendi. `git config
     core.autocrlf` = `true` olduğu için worktree'deki bazı dosyalar CRLF,
     index ise LF. Sonuç: 29 dosya KARMA EOL ve `git diff`'te her satır
     değişmiş göründü — diff çıktısında `\r` görünmez, yani sessiz tahribat.
     `git checkout -- src/` ile geri alındı, yeniden yazıldı.
     DOĞRULAMA ARACI: `git ls-files --eol <path>` → `i/lf w/crlf` ayrımını
     gösteren tek komut bu. Depo standardı LF olduğundan (madde 101 +
     `.gitattributes` `*.php text eol=lf`) src/ yazarken soru "dosya hangi
     EOL'da" DEĞİL, "hangi EOL'da OLMALI" — cevap her zaman LF. Commit sonrası
     `git diff --numstat`'ın SADECE eklenen satırları göstermesi (50 dosyada
     +2/-0) bu fazın asıl EOL kanıtı oldu.

     (b) UTF-8'i elle encode etmek. Aynı fazda DECISIONS.md'nin başlık
     damgası Python'da bayt dizisiyle (`b"G\xfcncelleme..."`) değiştirildi;
     `\xfc` tek başına geçersiz UTF-8 devam baytı. Dosya 211 KB'lık tek satıra
     düştü ve `decode()` patladı. `git checkout` ile geri alındı, `edit_file`
     ile yeniden yapıldı.
     KURAL: metin dosyasının içeriğini byte literal ile kurma; `edit_file` /
     `edit_file_multiple` kullan (UTF-8 ve satırsonu sorumluluğunu üstleniyor
     olanlar onlar). Bir dosyayı elle yazdıktan sonra tek satırlık doğrulama
     zorunlu: `open(p, encoding="utf-8").read()` — geçersiz bayt varsa orada
     ölüyor, sonraki oturumda değil. İkinci doğrulama: yazimdan ONCEKI ve
     SONRAKI `CRLF/LF sayilari` — dosyanin kendi EOL'u neyse o kalmali
     (ERRORS.md worktree'de LF, DECISIONS.md ve session_handover.md CRLF — yani
     DEVELOPMENT_GUIDELINES §1'in "tek istisna `.gekasistan/` (CRLF)" cümlesi
     dosya bazında doğru değil; doğru sorunun cevabı `git ls-files --eol`).

     Neden pahalı: (a) fark edilmezse commit'e giren karma EOL sonraki her
     diff'i okunamaz kılar; (b) fark edilmezse dosyanın tamamı çöp olur ve
     append-only defterlerde tek satıra inmiş bir dosya geri yazılamaz.

## BÖLÜM B — Doğrulanan buglar (karar değil, iş)

> DECISIONS.md §6'dan 18.12.2026'da taşındı. Atıf biçimi: `bug 10`.
> Bu kayıtlar KAPANDI; burada durmalarının nedeni kök neden analizinin
> tekrarlanmaması. Bir bug'ın DERSİ kalıcıysa BÖLÜM A'ya numara ile geçer.
>
> **ATIF ÇEVİRİSİ (18.12.2026):** Aşağıdaki kayıtlar DECISIONS §6'dan METİN
> OLARAK DEĞİŞMEDEN taşındı; içlerindeki `madde X` atıfları o günün DECISIONS
> numaralarıdır. Bugün çözümleri: `(madde 13)` → BÖLÜM A madde 13 (PHPStan
> argsız PHPDoc); `madde 6.15` → bu bölümün 15. bug'ı; `madde 2.x / 3.x / 10.x`
> → DECISIONS'ta aynı numaralı maddeler (hâlâ var). Metinlerine dokunulmadı.
>
> **CANLILIK DENETİMİ (18.12.2026, reflection + çalıştırma):** Kayıtların
> bir kısmı o günden beri ÖLÜ ya da KISMEN kapanmış. Yalnız durum tespiti —
> kod değiştirilmedi, karar kullanıcıya ait:
> - **bug 2 KISMEN ÖLDÜ:** `toGroupedDictionary` imzası artık
>   `(callable $groupKeySelectorFn, ?callable $itemSelectorFn)` — comparer
>   parametresi YOK. `toDictionary` comparer ALIYOR. Yani "ikisi de Dictionary
>   üretiyor ama biri comparer alıyor" eşitsizliği hâlâ var, yönü değişti.
> - **bug 3 KAPANDI:** `removeRange(1, 0)` artık no-op (`[1,2,3]` dönüyor).
> - **bug 4 KAPANDI (bilinçli ayrışma):** `containsItem(mixed, comparer)` vs
>   `contains(mixed)` — DECISIONS F.16 ile iki ayrı sözleşme olarak kabul edildi.
> - **bug 5 KAPANDI:** `src/Enumerables/EqualityComparer.php` yok; tek
>   `src/EqualityComparer.php` var.
> - **bug 7 KAPANDI:** `indexOf('1')` → `-1` (numeric string reddediliyor).
> - **bug 8 KAPANDI:** `EqualityComparer::Default()` dönüş tipi somut
>   `ReferenceEqualityComparer` (ne `self` ne `static`).
> - **bug 9 KAPANDI:** `Dictionary::__serialize()` VAR.
> - **bug 11 KAPANDI:** `serialize(Enumerable)` ve `json_encode(Enumerable)`
>   artık `NotSupportedException` atıyor (DECISIONS 3.3 uygulandı).
> - **bug 13 KISMEN CANLI:** `_comparer` artık protected (dışarıdan yazılamıyor
>   — (c) ayağı kapandı). ANCAK `_items` (SortedSet), `_keys`/`_values`
>   (SortedDictionary), `_data`/`_chains`/`_count` (Dictionary, HashSet),
>   `_slots`/`_index`/`_chains`/`_nextSlot`/`_count` (OrderedSet),
>   `_slotKeys`/`_slotValues`/`_index`/`_chains`/`_nextSlot`/`_count`
>   (OrderedDictionary) hâlâ PUBLIC. Doğrulanan hasar: `$set->_items=['zzz','aaa']`
>   yazıldıktan sonra `contains('a')` false, `min()` 'zzz' — sıralı invariant
>   sessizce bozuluyor, exception yok. `json_encode` iç state sızdırması
>   (b) ayağı: SortedSet `["a","b"]`, Dictionary `[["a",1]]` dönüyor — yani
>   jsonSerialize artık 4.11/4.2 sözleşmesini izliyor, sızıntı YOK. Kalan
>   sorun yalnız (a): yazılabilir public iç yapı.
> - **bug 15 DOĞRULANDI (bug değil, doküman):** `SortedSet::getByIndex(1)`
>   `'b'` (O(log n) ikili arama); `OrderedDictionary::getByIndex` YOK (K-8).

1. [KAPANDI 19.10.2026 — Faz 2] orderBy ve orderByDescending'de "= null" eksik →
   orderBy(fn($x) => $x) ArgumentCountError veriyordu, en temel kullanım yazılamıyordu.
   max/min'de varsayılan VARDI.
   KÖK: eksik olan davranış değil İMZAYDI — gövdedeki `$comparer ??= $this->_comparer;`
   zaten null bekliyordu, OrderedIterator ctor'ı da `$comparer ?? Comparer::Default()`
   ile çözüyordu. Kardeş metotların dördünde (order/orderDescending/orderByKey/
   orderByKeyDescending), thenBy ailesinde ve max/min'de varsayılan VARDI.
   DÜZELTME: arayüz + somut birden (madde 13) `= null`. Test:
   OrderByDefaultComparerTest (+11) — reflection ile hem arayüz hem somut imza kilitli
   (bug imzada olduğu için davranış testi tek başına yetmez; yarın biri arayüzden
   varsayılanı silerse davranış testi geçer, imza patlar).
   TEST DERSİ: ctor comparer etkisini `['apple','Banana']` ile ölçmeye çalışmak FAIL
   verdi — Comparer::Default() string'lerde culture-aware. Doğru yöntem KARŞIT KANIT:
   ctor'a tam ters yönlü comparer ver, iki çıkışın ayrışmasını ölç. Varsayılan
   davranışı ezberden yazma.
2. toGroupedDictionary comparer almıyor, toDictionary alıyor — ikisi de Dictionary üretiyor.
3. removeRange(index, 0) exception atıyor, .NET'te no-op. Sebep: ikinci checkIndex(-1).
4. containsItem (Enumerable) vs contains (Collection) — aynı semantik, iki isim.
5. src/EqualityComparer.php ile src/Enumerables/EqualityComparer.php isim çakışması.
6. [KAPANDI 18.10.2026 — TESPİT YANLIŞTI] "src'de SIFIR kullanım" tespiti yanlış: düz metin araması 'intl' kelimesini aradı, sınıf adını aramadı. Gerçek: src/Utils/Str.php Transliterator kullanıyor (satır 7 use, 337/346 Lower/Upper, 738-743 transliterate(), 767-775 getTransliterator() cache). require'dan çıkarmak Str'i fatal yapardı. Yeni karar madde 8: ext-intl OPSİYONEL (extension_loaded guard'ı), kullanıcı kararı 18.10.2026.
7. checkIndex numeric string kabul ediyor, doküman int diyor. Tutarlı karar verilecek (öneri: is_int zorunluluğu).
8. EqualityComparer::Default() dönüş tipi self → static olmalı.
9. Dictionary::__serialize() yok (madde 3.4).
10. [ÖLDÜ 18.10.2026] ArrayList custom comparer kaybı — taşıyıcı değişken ortadan kalktı (madde 2.10: ArrayList ctor'u comparer almıyor). Düzeltilmesi gereken bir bug değil, silinecek bir parametre.
11. serialize(Enumerable) engelsiz (madde 3.3).
12. [KAPANDI] ObjectStorageSet — madde 3.5 yeni kararla kopya semantigi belirlendi.
13. SortedSet ve SortedDictionary property'leri PUBLIC: $_items, $_version, $_comparer, $_keys, $_values.
    Uc sonuc: (a) $set->_items = [] yazilabilir, sirali yapi ve _version bozulur, hicbir sey fark etmez;
    (b) json_encode ic state sizdiriyor (dogrulandi: {"_items":[...],"_version":1,"_comparer":{}}) —
    sebebi artik belli, private olsaydi {} olurdu, sızıntı olmazdı; (c) _comparer public ise kullanicı
    koleksiyonun kimligini calisma zamaninda degistirebilir — madde 2.2'nin korudugu sey dil seviyesinde
    korunmuyor. _version public ise fail-fast garanti degil.
    Karsilastirma: Stack'te protected, FixedArrayList'te $splFixedArray private — dogru deseni biliyorsun,
    bu iki sinifta uygulanmamis. Karar: hepsi private. Madde 4.5'teki _ prefix kaldirma refactor'uyla
    BIRLIKTE yap (ayni dosyalara iki kez dokunma).
14. [ÖLDÜ 18.10.2026] FixedArrayList comparer kullanıyor mu sorusu anlamsızlaştı — ctor'dan comparer kalkıyor (madde 2.10), contains default eşitlik kullanacak. Yapılacak iş: ctor parametresini ve varsa comparer çağrılarını kaldırmak.
15. SortedSet ordinal API'si (getByIndex, indexOf) ile OrderedDictionary K-8 karari gorusel olarak
    celiskili — ikisi de "sirali ama indeks-temelli olmayan" yapi. AMA maliyet farkli ve karar dogru:
    SortedSet sirali dizi uzerinde ikili arama ile O(log n); OrderedDictionary slot motorunda O(n).
    Bug degil, dokumman eksigi — madde 10.18.

---
