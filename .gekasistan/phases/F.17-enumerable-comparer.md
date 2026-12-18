# F.17 — Comparer'ın `Enumerable`'a taşınması

**Durum: KAPALI (2026-10-13, commit `3841ede`).** Yayın öncesi programın 3. fazı. API **ekleme**
fazı (defaultlu parametre → BC uyumlu). Üçlü kapı YEŞİL: analyse 0 + flow
22/22 + phpunit 782 / 150 863 (+18 test).

## Kullanıcı isteği (2026-10-13)

> Koleksiyonlarda ctor'da eklediğimiz `EqualityComparerInterface` ve
> `ComparerInterface` gibi karşılaştırma nesnelerinin tutarlılık için
> `Enumerable`'a da taşınması. Ayrıca `Enumerable::wrap` ve `Enumerable`
> ctor'unda da bu seçenek olmalı.

## Neden F.16 ile birlikte anlam kazanıyor

F.16'da `containsItem`'ı kaldırma gerekçemiz: *"özel karşılaştırma lazımsa
`asEnumerable` var."* Eğer `Enumerable` ctor'unda comparer olmazsa bu gerekçe
**eksik** kalır — kullanıcı comparer'lı sorgu için `where`'a closure yazmak
zorunda kalır. F.16 + F.17 birbirinin gerekçesini tamamlıyor.

## Kapsam taslağı

1. `Enumerable::__construct(iterable $iterable, ?EqualityComparerInterface $comparer = null)`
2. `Enumerable::wrap(mixed $iterable, ?EqualityComparerInterface $comparer = null)`
3. `AsEnumerableInterface::asEnumerable(?EqualityComparerInterface $comparer = null)`
   — defaultlu, BC uyumlu. 12+ implementasyon dokunulacak.
4. `Enumerable` içindeki per-call comparer alan operatörler: `distinct`,
   `except`, `intersect`, `groupBy`, `join`, `toDictionary`, `containsItem`,
   `orderBy` (ComparerInterface).

## KARARLAR (kullanıcı onayı 2026-10-13 — DONDU)

**S-1 — Öncelik kuralı. → per-call kazanır.** Ctor'da comparer var VE operatöre
per-call comparer verildi → **per-call** kullanılır; ctor yalnız varsayılanı
doldurur (`$comparer ??= $this->_equalityComparer`).

**S-2 — Zincirde aktarım. → EVET, miras alınır.** `where`/`select`/`skip` gibi
arayıcı (lazy) operatörlerin ürettiği yeni `Enumerable`, ctor comparer'larını
(`_equalityComparer` + `_comparer`) **miras alır**. Uygulama: `Enumerable` iç
üretim noktaları `new self($it)` yerine `protected derive(Iterator): self`
helper'ı üzerinden (`new self($it, $this->_equalityComparer, $this->_comparer)`).
Mevcut `new self` semantiği korunur (OrderedEnumerable üzerinde çağrı yine
`Enumerable` döndürür — `self` bağlamı değişmez).

**S-3 — `ComparerInterface` (sıralama) de ctor'a girer. → EVET.** Kullanıcı
gerekçesi: özel comparer kullanan koleksiyonlar (SortedSet/SortedDictionary)
var; kullanıcı `asEnumerable()` ile geçince **aynı sıralama davranışını**
bekler. Dolayısıyla ctor İKİ comparer taşır:
`?EqualityComparerInterface $equalityComparer` (EQ) + `?ComparerInterface
$comparer` (CMP). İkisi AYRI kalır (.NET `IEqualityComparer`/`IComparer`
ayrımı); eşitlik operatörleri EQ, `order`/`orderBy`/`max`/`min` ailesi CMP
kullanır.

**S-4 — `EqualityComparer::Default()` ctor'a YAZILMAZ. → null kalır.** Ctor
`null` tutar; `Default()` yalnız kullanım anında çözülür (F.19 serialization
için de kritik — comparer serialize edilmez).

**Ek — `Floatable`/`Integerable`. → AYRI FAZ.** F.17 kapsamına ALINMADI
(kullanıcı onayı). `sum`/`min`'de nesne → float/int otomatik çevirim
(`Stringable` benzeri) ayrı bir mini-fazda ele alınacak. F.17 zaten 22
`asEnumerable` implementasyonu + Enumerable 40+ üretim noktasına dokunuyor.

## KESİN İMZALAR (uygulama sözleşmesi)

```php
// Enumerable
public function __construct(
    iterable $_iterable,
    ?EqualityComparerInterface $equalityComparer = null,
    ?ComparerInterface $comparer = null
)
public static function wrap(
    mixed $iterable,
    ?EqualityComparerInterface $equalityComparer = null,
    ?ComparerInterface $comparer = null
): self
protected function derive(Iterator $iterator): self   // S-2 zincir aktarımı

// AsEnumerableInterface (defaultlu → BC uyumlu; 22 implementasyon)
public function asEnumerable(
    ?EqualityComparerInterface $equalityComparer = null,
    ?ComparerInterface $comparer = null
): EnumerableInterface
```

Per-call EQ operatörleri (`containsItem`, `distinct`, `distinctBy`, `except`,
`exceptBy`, `intersect`, `intersectBy`, `groupBy`, `groupJoin`, `join`,
`sequenceEqual`, `union`, `unionBy`, `toDictionary`, `toHashSet`):
`$comparer ??= $this->_equalityComparer` (S-1). Terminal `toX` hedef
koleksiyonun ctor'una geçirir.

Per-call CMP operatörleri (`order`, `orderDescending`, `orderBy`,
`orderByDescending`, `orderByKey`, `orderByKeyDescending`, `max`, `min`,
`maxBy`, `minBy`): `$comparer ?? $this->_comparer` (S-3). `sort`/`sortDesc`/
`sortKey`/`sortKeyDesc` **kapsam dışı** — native `?callable` alırlar,
`ComparerInterface` değil (karıştırmak tip ihlali).

## F.17/F.18 SINIR KESİMİ (kullanıcı S-3 gerekçesiyle netleşti)

Kullanıcı S-3'te "asEnumerable ile geçince aynı davranış" beklediğini belirtti.
Bu beklentinin **iki yarısı** var:

1. **Omurga (F.17 — BU faz):** `asEnumerable($eq, $cmp)` parametre kabul eder,
   Enumerable'a geçirir; zincir ve per-call aktarım çalışır. Kullanıcı açık
   comparer verirse davranır.
2. **Koleksiyonun KENDİ comparer'ını otomatik aktarma (F.18):** `HashSet`
   ctor'undaki `_comparer`'ın `asEnumerable()` içinde `new Enumerable(...,
   $this->_comparer, ...)` olarak geçirilmesi. Bu bir **comparer sahipliği
   aktarımı** ve F.18 matrisinin (ctor'da comparer sahipliği borcu) ilk
   maddesidir. F.17'de koleksiyon gövdelerine DOKUNULMAZ (yalnız imza).

Gerekçe: F.18 tam olarak "koleksiyonlarda native → comparer geçişi + comparer
sahipliği borcu"dur; `asEnumerable` aktarımı o matrisle iç içedir. F.17
omurgayı kurar, F.18 omurgayı koleksiyonların kendi comparer'ına bağlar.
Kullanıcının S-3 beklentisi F.18'in 1. maddesi olarak **garanti altına
alındı** (F.18 dosyasına işlendi).

## F.15/F.16'dan gelen girdiler

- `ArrayList::indexOf` şu an `EqualityComparer::Default()` kullanıyor — ctor'da
  kendi comparer'ı YOK. **F.18'in konusu** (`phases/F.18-native-to-comparer.md`).
- `ObjectStorageSet` ctor'da comparer taşımıyor (obje kimliği = SplObjectStorage
  semantiği). **Bilinçli istisna** olarak kalacak; F.18'de dokümante edilecek.

## F.17 → F.18 sınırı

F.17 yalnızca **omurgayı** kurar: `Enumerable` ctor/wrap/asEnumerable comparer
kabul eder, öncelik kuralı (S-1) ve zincir aktarımı (S-2) netleşir.
Koleksiyonların kendi ctor'larına comparer eklemek ve native
`array_search`/`==`/`===` kullanımlarını comparer'a çevirmek **F.18**'dir.
Bu fazda koleksiyon dosyalarına DOKUNULMAZ (yalnızca `asEnumerable()` imzası).

## İş planı

1. S-1..S-4 kararları
2. Faz dosyasına kesin imzalar yazılır
3. Uygulama + test + README
4. Üçlü kapı + commit
