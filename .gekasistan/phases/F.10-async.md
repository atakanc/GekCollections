# F.10 — `asParallel`/async — 1.1.0 TASARIM TASLAĞI

**Durum: DONDU (1.1.0; kod YOK).** Bu dosya yalnızca dondurulmuş
tasarım notudur; v1.0.0'a girmez.

**KARAR (kullanıcı, 2026-10-03): `asParallel` v1.0.0'a GİRMEZ,
1.1.0'a kalır.** Bu bölüm yalnızca tasarım taslağıdır; kod F.9 sonrası
(1.1.0'da) yazılır.

## PHP gerçeği (dürüst fotoğraf)

PHP 8.4 **VE** 8.5'te çekirdekte thread/parallel/async YOK. `.NET
asParallel`'ın PHP karşılığı sürümle değil stratejiyle gelir:

| Strateji | Ne sağlar | PHP'de | Windows |
|---|---|---|---|
| Fibers (8.1+) | *Concurrency* (tek çekirdek, kooperatif) — IO-bound | Çekirdek var; 8.3'te `getScheduled/getCurrent` | ✅ |
| Process pool (`pcntl_fork`) | *CPU parallel* — gerçek asParallel | PECL, Unix-only | ❌ (fork YOK) |
| Çekirdek thread/async | asParallel gerçek karşılığı | **PHP 9 roadmap'inde** | — |

## Tasarım iskeleti (1.1.0 adayı — şimdi dondurulmaz, yalnızca not)

- `EnumerableInterface::asParallel(): ParallelEnumerableInterface`
  (aynı terminal metotları: toArray/first/count/sum/orderBy...).
- `ParallelEnumerableInterface` + `ParallelStrategy` enum:
  `Fiber` (IO-bound, her platform) / `Process` (CPU-bound, Unix-only) /
  `Auto` (platform + iş yüküne göre seç; Windows+CPU-bound →
  `NotSupportedException` ile DÜRÜST geri bildirim: "CPU-parallel
  requires fork (Unix) or a multi-process runtime; see docs").
- Sınır: paralelleştirme yalnızca **terminal** aşamasında (where/select
  zinciri lazy kalmaya devam; paralel bölüm terminal taraması).
- `.NET sadakati notu:** .NET `AsParallel` da CPU-bound iş için
  ThreadPool'ü kullanır; IO'da concurrency, CPU'da parallel. PHP'de bu
  ayrım runtime'a (fiber/fork/çekirdek) düşer — README'ye dürüst rehber
  (F.5c.5 performans rehberi deseniyle).

## F.9 ile bağlantı

F.9'un 8.5 seçimi, 1.1.0'daki fiber scheduler + PHP 9 non-blocking
çekirdeğine en yakın zemini kurar.

## 1.1.0 performansı adayı (F.9 adım 5 bağlantısı)

`equalsObjects`'in C tarafına (native) taşınması: `array_find` A/B'si
(0.78×) C fonksiyonunun dahi `ArrayList::indexOf`/`contains`'tan
yavaş kaldığını kanıtladı; eşitlik semantiği (closure hop) C'yi geçiyor.
Detay: `F.9-php85.md` adım 5.
