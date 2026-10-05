# GekCollections benchmark imaji.
# Amac: Windows native (WAMP PHP 8.5.x) ile ayni PHP major/minor surumunu
# Linux ortaminda calistirip benchmark sonuclarini platformlar arasinda
# dogru karsilastirabilmek (hata defteri 5.34b: MUTLAK rakamlar platformlar
# arasi karsilastirilMAZ; karar ayni platformdaki goreli siralamaya gore).
#
# F.9 (2026-10): php:8.2.4-cli -> php:8.5-cli.
#   Kullanicinin WAMP build'i 8.5.11; resmi 8.5-cli imaji ayni major/minor.
#   Imajda intl+mbstring varsayilanlar arasinda (ilk build'de ASAGIDAKI
#   RUN satiri kanitlar; eksik olursa build BASARISIZ olur — sessiz gecis yok).
#
# KULLANIM:
#   docker build -t gek-bench .
#   docker run --rm -v "C:\works\Projeler\GekCollections:/app:ro" gek-bench php -d memory_limit=1G tools/benchmark.php
#
# Not: Image'da composer YOK. Benchmark, vendor/autoload.php yoksa inline
# PSR-4 autoloader ile calisir (zero-runtime-dependency felsefesi).

FROM php:8.5-cli

WORKDIR /app

# F.8/8.5 dogrulama: kullanicinin hard-require uzantilari imajda olmalidir.
# intl yoksa bu satir hata verir ve build BASARISIZ olmustur (istenen davranis).
RUN php -r "if (!extension_loaded('mbstring') || !extension_loaded('intl') || !function_exists('intl_get_icu_version')) { fwrite(STDERR, \"eksik uzanti: mbstring/intl icin resmi imaji kontrol edin\n\"); exit(1); } echo \"ext dogrulandi: mbstring+intl, ICU \", intl_get_icu_version(), PHP_EOL;"

# Proje host tarafindan /app'e ro olarak mount edilir; calisma dizini hazir.
