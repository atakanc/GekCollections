# GekCollections benchmark imaji.
# Amac: Windows native (WAMP PHP 8.2.4) ile birebir ayni PHP patch surumunu
# Linux ortaminda calistirip benchmark sonuclarini platformlar arasinda
# dogru karsilastirabilmek (hata defteri: MUTLAK rakamlar platformlar arasi
# karsilastirilMAZ; ayni patch surumu ayni hizlanma profili demektir).
#
# KULLANIM:
#   docker build -t gek-bench .
#   docker run --rm -v "C:\works\Projeler\GekCollections:/app:ro" gek-bench php tools/benchmark.php
#
# Not: Image'da composer UZUNSUNSUZ yok. Benchmark, vendor/autoload.php
# yoksa inline PSR-4 autoloader ile calisir (zero-runtime-dependency
# felsefesinin Linux tarafinda da dogrulanmasi).

FROM php:8.2.4-cli

WORKDIR /app

# Proje host tarfindan /app'e ro olarak mount edilir; calisma dizini hazir.
