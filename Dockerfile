# GekCollections benchmark imaji.
# Amac: Windows native (WAMP PHP 8.5.x) ile ayni PHP major/minor surumunu
# Linux ortaminda calistirip benchmark sonuclarini platformlar arasinda
# dogru karsilastirabilmek (hata defteri 5.34b: MUTLAK rakamlar platformlar
# arasi karsilastirilMAZ; karar ayni platformdaki goreli siralamaya gore).
#
# F.9 (2026-10): php:8.2.4-cli -> php:8.5-cli.
#   Kullanicinin WAMP build'i 8.5.11; resmi 8.5-cli imaji ayni major/minor.
#   DERS (ilk build, 2026-10-04): resmi imaj intl'i varsayilan olarak
#   ICERMEZ (libicu) -> acik docker-php-ext-install intl zorunlu.
#   SONRASI: asagidaki RUN satiri her iki uzantiyi da dogrular; eksikse
#   build BASARISIZ olur (sessiz gecis yok).
#
# KULLANIM:
#   docker build -t gek-bench .
#   docker run --rm -v "C:\works\Projeler\GekCollections:/app:ro" gek-bench php -d memory_limit=1G tools/benchmark.php
#
# Not: Image'da composer YOK. Benchmark, vendor/autoload.php yoksa inline
# PSR-4 autoloader ile calisir (zero-runtime-dependency felsefesi).

FROM php:8.5-cli

# KANIT (2026-10-04, ilk build): resmi php:8.5-cli imaji mbstring'i icerir ama
# INTL'I ICERMEZ (libicu bagimliligi yuzunden varsayilan disinda). F.8 hard-
# require'i (ext-intl) icin acik kurulum zorunlu: libicu-dev sistem paketi
# + docker-php-ext-install. (apt temizligi tek katman; build ~2 dk.)
RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install intl

WORKDIR /app

# F.8/8.5 dogrulama: kullanicinin hard-require uzantilari imajda olmalidir.
# intl yoksa bu satir hata verir ve build BASARISIZ olmustur (istenen davranis).
# (Dersler, 2026-10-04 ilk build: (a) RUN php -r '...' tek-dis-tirnak + ic
#  dis-tirnak; (b) PHP 8.5'te intl_get_icu_version() FONKSİYONU YOK — yerine
#  INTL_ICU_DATA_VERSION sabiti; hem WAMP 8.5.11 hem Docker 8.5 ayni
#  davranisi gosterdi.)
RUN php -r 'if (!extension_loaded("mbstring") || !extension_loaded("intl") || !defined("INTL_ICU_DATA_VERSION")) { fwrite(STDERR, "eksik uzanti: mbstring/intl\n"); exit(1); } echo "ext dogrulandi: mbstring+intl, ICU ", INTL_ICU_DATA_VERSION, PHP_EOL;'

# Proje host tarafindan /app'e ro olarak mount edilir; calisma dizini hazir.
