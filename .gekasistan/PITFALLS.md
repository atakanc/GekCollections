# TUZAKLAR — GekCollections

> Eski hata defterinden elenerek süzülmüş, **hâlâ canlı** tuzaklar. 105
> maddeden 34'ü burada; 71'i elendi (ölü sınıf, iptal edilmiş teşhis, kapının
> zaten koruduğu kontrol, ya da tek seferlik faz dersi).
>
> **Bu dosya append-only DEĞİLDİR.** Bir madde bayatladığında düzeltilir veya
> silinir. Her madde iki durumdan birini taşır: ya **en son doğrulandığı tarih**
> ("23.12.2026 doğrulandı" + mümkünse ölçüm çıktısı), ya **devir etiketi**
> ("eski defterden devir, yeniden doğrulanmadı"). İkincisi bir borçtur: o
> maddeye dayanarak kod yazmadan önce ölçülür. Doğrulanamayan madde silinmez,
> "ölçülemedi, neden" diye işaretlenir.
>
> Bu ayrım bilinçli: aşağıdaki maddelerin bir kısmı 23.12.2026 oturumunda
> fiilen yeniden ölçüldü, bir kısmı ise eski defterden **ölçülmeden** alındı.
> Önceki defterin hastalığı buydu — hangisinin canlı olduğu belli değildi.
>
> Atıf biçimi: maddenin **adıyla**. Numara ile atıf yasak (CONVENTIONS).

---

## Kabuk ve araçlar

**PowerShell'de karmaşık komutu tek satıra sıkıştırma.** `|` içeren regex,
`(` içeren kalıp, tırnak içinde boşluklu kelime ve `;` sonrası düz metin PS
tarafından ayrı ayrı parse edilir. 23.12.2026 oturumunda dört ayrı komut bu şekilde öldü: `-Pattern "^(> |Script "` (`|` pipe sayıldı), `findstr ... (` ("Missing
closing ')'"), `; "geri alindi"` ("geri" komut olarak arandı),
`docker images --format "{{.Repository}}"` ("parameter already specified").
Doğru yol: çok adımlı metin işi için `run_python` (kod stdin'den gider, kabuk
tırnak parserına hiç uğramaz, UTF-8 zorlanmış gelir); kabukta kalacaksan tek
komut, tek kalıp. 23.12.2026 doğrulandı.

**PowerShell 5.1'de `&&` ayracı yoktur** — `;` kullan. 23.12.2026 doğrulandı.

**Birleştirilmiş git sorgusu sahte teşhis üretir.** `git ls-files | ...; git
check-ignore ...` tek satırda koşulduğunda ikinci komutun çıktısı birincinin
sanıldı ve "şu dosya track'li, repodan çıkarılmalı" diye yanlış yayın-engeli
raporu verildi. Kural: `ls-files` / `check-ignore` / `status` / `log` ayrı
ayrı koşar, her çıktı ayrı etiketle gösterilir; geri dönüşü olan bir teşhis
tek birleştirilmiş komuta kurulmaz. 23.12.2026 doğrulandı (`git ls-files --eol` tek başına koşularak ve worktree/index ayrımı ancak böyle
göründü).

**Kodlama teşhisi konsoldan yapılmaz.** PS 5.1 konsolu doğru UTF-8'i
`tüketicisidir` → `tÃ¼keticisidir` diye gösterebilir. Otomatik "çift-kodlama
onarıcı" betiği çalıştırılsaydı tüm docblock'lar bozulurdu. Teşhis daima PHP
veya Python betiğiyle (`mb_check_encoding` + bayt taraması); konsol çıktısı
yalnız ipucu. 23.12.2026 doğrulandı.

**Toplu metin dönüşümünde girinti kazası hiçbir kapı tarafından
yakalanmaz.** 23.12.2026'da `re.sub(r"  +", " ", ...)` satırın TAMAMINA
uygulandı; `     * ` → ` * ` yapan 86 satır üretti. PHPStan görmez
(bosluk semantik değil), testler görmez, `git diff --stat` görmez.
Yakalayan tek şey: `git diff` ile `git diff -w` satır sayılarını
karşılaştırmak. Kural: boşluk daraltması yalnız yorum işaretçisinden
SONRASINA uygulanır; her toplu dönüşüm sonrası bu eşitlik ölçülür.
23.12.2026 doğrulandı (3b: 5820 == 5820; 3c'de aynı ölçüm yeniden koşularak
uygulandı).

**Regex case-insensitive koşulmazsa sessiz eksik temizlik üretir.**
`(?:madde|DECISIONS)` kalıbı `re.I` olmadan koşunca "Madde 3.6:" (büyük M)
74 satırı hiç eşleşmedi ve "kalan: 0" raporu yanlış çıktı. Doğrulama
taraması daima case-insensitive; `atif_sil.py` `build()` içinde `re.IGNORECASE`
ile sabitlendi. 23.12.2026 doğrulandı.

**Bulk metin dönüşümünde `preg_replace` replacement string KULLANMA.**
`preg_replace("/a/", "$1b", "aaa")` → `"bbb"` ölçüldü: `$1` arka referans
olarak yorumlandı, boş yakalandı. `preg_replace_callback` kullan. Aynı aileden:
script replacement'ında `\n` literal basılabilir; çok satırlı ekleme için
`edit_file` ile blok ekle. 23.12.2026 doğrulandı.

**Docker'da PHP CLI `memory_limit` varsayılanı 128M.** Dictionary/HashSet
n=100k ekleme bunu aşar ("Allowed memory size exhausted"). `php -d
memory_limit=1G` zorunlu. Windows native'de unlimited olduğu için sorun orada
görünmez — yani bu yalnız Linux/CI ayağında ortaya çıkan bir farktır.
23.12.2026 doğrulandı (`composer analyse` zaten `--memory-limit=1G`
geçiyor).

**Resmî `php:8.5-cli` imajı intl'i varsayılan olarak İÇERMEZ** (libicu
bağımlılığı) — `apt-get install libicu-dev` + `docker-php-ext-install intl`
zorunlu. Ayrıca PHP 8.5'te `intl_get_icu_version()` fonksiyonu YOK; yerine
`INTL_ICU_DATA_VERSION` sabiti. Docker'da ICU 76.1, WAMP'ta 77.1 — yani ICU
sürümü platformlar arasında farklı, bu da "ICU determinizmi" iddiasını
zayıflatır. `RUN php -r '...'` kalıbı tek dış tırnak + iç çift tırnak olmalı.
23.12.2026 doğrulandı (Dockerfile'daki doğrulama satırı hâlâ bu sabiti
kullanıyor; `docker build` 23.12.2026'da daemon kapalıydı, build koşulamadı).

**Docker PATH'i oturuma bağlıdır.** `docker --version` bir koşuda exit 0 verdi,
bir sonrakinde daemon kapalıydı. Docker ile çalışmadan önce daemon
kontrolü zorunlu; PATH shim'i gerekebilir. 23.12.2026 kısmen doğrulandı.

**`ReflectionProperty::setAccessible()` PHP 8.5'te deprecated** (8.1'den beri
etkisiz). `failOnRisky` açık olduğu için uyarı tek başına kapıyı kirletir —
23.12.2026'da bir probe'da görüldü ve kaldırıldı.

## PHP dili

**`pack("U*")` PHP'de YOK.** Codepoint dizisini UTF-8'e çevirmek için
`mb_convert_encoding(pack("n*", ...), "UTF-8", "UCS-2BE")` (BMP içi; >0xFFFF'de
surrogate gerekir). 23.12.2026 yeniden doğrulandı: `ValueError: Type U: unknown
format code`.

**`>>` aritmetik shift negatifi -1'e kilitler.** `(-1 >> 1) === -1` — negatif
bir sayıyı `while ($n > 0)` yerine `while ($n < 0)` ile kaydırmak sonsuz döngü.
23.12.2026 yeniden doğrulandı.

**Dizi literalinde `null` anahtar deprecated** ve `float→int` koersiyonu
anahtar kümesini birleştirir: native PHP `1` int / `"1"` string / `1.0` float'ı
AYNI anahtara koersiyonlar; `===` tabanlı koleksiyonlar (Dictionary, HashSet,
OrderedSet, OrderedDictionary) bunları AYRI anahtar sayar. Altın model testi
native array'i referans alıyorsa her test TEK TİP anahtar kullanmak zorunda,
yoksa sahte FAIL üretir. 23.12.2026 yeniden doğrulandı: `Using null as an array
offset is deprecated`.

**`array_splice($a, $i, 0, $x)` dördüncü parametresi scalar kabul eder ama
`null` = `[]` = hiçbir şey eklemez.** Sessiz no-op.

**Sentinel tespiti tip kontrolüyle yapılmaz.** Hash motoru bir slot ya tekil
üye ya sentinel tutuyorsa, tespiti `!is_object($slot)` yapmak, üyenin KENDİSİ
object olduğunda dolu slotu "zincir var" sayar → `contains`/`remove` object
üye üzerinde SESSIZCE başarısız olur (sayım doğru, gerisi kırık = en tehlikeli
hata sınıfı). Aynı aileden: `null` üye `?? null` boş-slot tespitiyle çarpışır.
Kural: sentinel tespiti sentinelin kimliğiyle (`=== $sentinel`) yapılır, tipiyle
değil.

**`foreach` bir `Iterator`'ın object anahtarını kaldırır ama array'e dönüşte
patlar.** `Iterator::key()` object döndürse de `foreach` çalışır; kırılma
`iterator_to_array` ve `toArray()` tarafındadır (`TypeError: Cannot access
offset of type stdClass on array`). Sonuç: key-value-pair seması zorunlu,
iterator'un object anahtar döndürmesi teknik olarak serbest.

**Boş slotlu (sparse) native array bellek cezası sınırlı ve sabittir.** 100k
dolu öğede anahtar sayacı 100k → 10M çıkarken bellek +%17'de sabitleniyor,
iterasyon hızı değişmiyor. "unset ile boşalan index'leri sıkıştır" mekanizması
genelde değmez; eklemeden önce ölçümü kendi senaryon için tekrarla.

**PHPStan 2.x CLI:** `-o`/`--output` yok; `--error-format=json` stdout'a. Neon
`includes:` desteklemiyor → ayrı config dosyası.

**Boş dizin PSR-4'ü kırmaz;** Windows'ta IDE kilidi `rmdir`'i engelleyebilir
(dizin boşsa sorun değil).

## Bu projenin mimarisi

> **Eski defterden devir — 23.12.2026'da yeniden doğrulanmadı.** Aşağıdaki altı
> madde kod tabanının kendi mimarisi hakkında ve büyük olasılıkla hâlâ doğru,
> ama bu oturumda hiçbiri probe ile sınanmadı. Üzerinde çalışmadan önce ölç.

**Bir arayüzü uygulayan anonim test fixture'ı, arayüzün TÜM ata arayüzlerini
sayar.** `EqualityComparerInterface` yalnız `equalsObjects`/`getHashCodeObject`
bildirmez; `__invoke` + `EquatableInterface` (`equals`/`getHashCode`) de
içerir. Eksik uygularsan class yükleme anında fatal verir ve PHPStan bunu
yakalamaz.

**Motor sayılabilirlik kavramını bilmez; sayım kısayolu çağıran tarafa devir
edilir.** Ham motora `Countable` çözümlemesi sızarsa, motoru kullanan diğer
yol istemediği bir sayım politikasına sahip olur. İki opsiyonel closure
parametresiyle kısayol çağıran tarafta çözülür; biri null ise kısayol sessizce
O(n)'ye düşer — yanlış sonuç değil, yavaşlama.

**İmza daraltması/genişlemesi davranış semantiğini de taşır ve eski testler
bunu yakalamayabilir.** Anahtar parametresi kaldırılınca "kaynak anahtarlarını
koru" davranışı "tüm akışı yeniden indeksle" davranışına dönüştü; eski testler
tek-argüman ve int-anahtar kaynak kullandığı için üç kapı düşüşsüz geçti.
Kural: imza değişiminde ESKİ ve YENİ probe koşusu (aynı girdi, anahtar
dökümü) zorunlu. Yeşil kapı davranış paritesi kanıtlamaz.

**Aynı committe iki sözleşme değişirse test kilitleri çelişir.** Boş akışta
throw + callable'a izin kararı aynı anda girince, "callable yasak" diyen
yüzey kilidi tersine çevrilmezse kapı kırmızı kaldı.

**Trait bölünmesi kalıbı:** `#[\Override]` trait gövdesinde geçerlidir
(negatif: override yoksa fatal) — attribute'u bloğa dahil et, geride bırakma.
PHPStan trait gövdesinde ana sınıfın protected üyelerini çözer; `@use<T>`
beyanı zorunlu. Üretici blok kaynaktan bayt-birebir çekilir.

**Tamponlu motorda child-bağlantısı ile gövde-kaynağı farklı şeylerdir.**
Ters çevirme kısayolu child'ı ters bağlarsa ama gövde tamponu ileri sırada
okursa kısayol yanlış sonuç üretir ve test zinciri bunu geçebilir. Kural:
ters çevirme ya her zaman nötr (null) döner ve çağıran tamponuyla doğru sonucu
kurar, ya da gövde kaynağı net olmalı.

**Çift-tüketime karşı koruma: bir akışın iç generator'ı kurucuda tüketilmez.**
Kurucu tüketirse ikinci tüketim sessizce boş görür.

**Negatif tespiti arama bayt-duyarlılığına kurban etme.** `function empty`
araması case-sensitive koşulunca koddaki `function Empty` bulunamadı ve "bu
yüzey yok" yanlışı üretildi. Üç varyant (büçük/büyük harf, çağrı biçimi) +
canlı çağrı ile doğrulanır.

**Kendi doküman-onarım betiğini tahmini anchor'a yazma.** Bir onarım betiği
hata defterini üç kez bozdu: yanlış anchor bloğun ortasına düştü, heredoc
içindeki `$(...)` metnini değişkene çevirdi (uyarı SESSİZ geçti), truncate
anchor'u buharlaştı. Kural: onarım betiği çalıştırmadan önce ham hasar
haritası çıkarılır, betiğin kendi çıktısı da doğrulanır.

**"X'i devret" kararı bağlanacağı kapıyı belirlemez — gerekçe cümlesindeki
varlık iddialarını uygulama öncesi denetle.** Bir devir teknik olarak doğru
olabilir ama aynı kararın gerekçesiyle çelişebilir ("ölü X gerçek tüketici
kazanır" derken X hâlâ ölüdür). Yeşil kapı gerekçeyle çelişen uygulamayı
yakalamaz.

## Benchmark

> **Eski defterden devir — 23.12.2026'da yeniden doğrulanmadı.** Bu oturumda
> hiçbir benchmark koşusu yapılmadı (izole makine gerekçesiyle ertelendi).
> Metodoloji maddeleri mantıksal olarak duruyor ama sayılar ölçülmedi.

**Kalıcı metodoloji:** 1 warmup turu + N ölçülen tur, medyan raporlanır.
MUTLAK rakamlar platformlar arası karşılaştırılamaz (Windows/WSL2/VM farklı) —
karar aynı platformdaki göreli sıralamaya göre verilir. `opcache.enable_cli`
rapor başında yazılır. Anti-DCE: sonuçlar `$sink`'e toplanır ve sonda
yazılır, yoksa döngüler optimizer'la silinir. O(1) konfor metotları seyrek
ölçülür (gürültüye katkısı yok). Docker'da `--report` ro mount'a yazamaz —
stdout kanıttır.

**PHP array değer tipi COW'dur: sıralı benchmark fazlarında koleksiyonu
referansla geçir** (`runPhase(&$coll, ...)`), yoksa her faz kopya üzerinde
çalışır ve ölçüm yanlış olur.

**"SPL C'den hızlıdır" genellemesi yapı-bağımlıdır ve kanal bazlı ölçülür.**
Stack'te `array_pop` O(1)'dir, SPL farkı queue'daki gibi değildir. Karar tek
bir "hızlı" cümlesiyle değil, kanal kanal ölçümle verilir.

**`getopt` uzun seçenekleri `--key=value` ve `--key value` biçimlerini ayrı
ele alır** — beklediğin biçime göre test et.

## Silme işlemleri

**Bir sınıf/arayüz silerken tarama kapsamı `src + tests + tools`.** Kapıların
hiçbiri `tools/` analiz etmiyor (PHPStan `paths: [src]`, phpunit `tests/`) ve
komut satırındaki `use` bildirimi yükleme anında patlar, testte yakalanmaz.
Silme sonrası `composer benchmark` ve `php tools/*.php` elle bir kez koşulur.
23.12.2026 yeniden doğrulandı: üç tip silindi, `tools/` ve `bench/` taraması
temiz çıktı.

**Internal bir trait/helper silerken kullanıcı seti proje geneli taranır.**
Bir trait'in tek kullanıcıları silinince trait "used zero times" hatası verdi;
baseline'da görünmemişti çünkü kullanıcılar o zaman canlıydı.

**Çalışma ağacında beklenmedik `M` görürsen o dosyayı `php -l`'den geçir.**
Bir arayüz dosyasında edit artığı olarak yan yana iki kez yazılmış metod
bildirimi Windows native koşusunu geçti (arayüz tembel yüklenir), Docker
Linux koşusunda `Cannot redeclare` fatal verdi. Platformlar arası farklı iş
yükü sıralaması ikinci yakalama katmanıdır.
