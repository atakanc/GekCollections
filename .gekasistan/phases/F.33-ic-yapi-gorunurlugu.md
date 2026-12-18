# F.33 — İç yapı görünürlüğü (bug 13'ün kalan ayağı)

Durum: AÇIK (18.12.2026 açıldı — kullanıcı kararı: ayrı faz). Kaynak: DECISIONS
4.1 (iç yapı sızıntısı yasak) + `ERRORS.md` BÖLÜM B bug 13.

## Neden faz, neden şimdi değil

18.12.2026 doküman denetiminde ölçüldü: bug 13'ün üç ayağından ikisi kapanmış,
biri canlı.

- (b) `json_encode` iç state sızdırması — KAPANDI. SortedSet `["a","b"]`,
  Dictionary `[["a",1]]` dönüyor; 4.11/4.2 sözleşmesi çalışıyor.
- (c) `_comparer` public → runtime'da kimlik değiştirme — KAPANDI, protected.
- (a) iç yapılar public — **CANLI.**

Karar var (DECISIONS 4.1: "iç yapı sızıntısı" F.21 kriter 2'nin konusu), kod
uygulanmamış. Kendi başına küçük bir iş değil: görünürlük daralması, o
property'lere dayanan testleri ve iç tüketicileri kırar.

## Ölçülen hasar (18.12.2026, PHP 8.5.11)

```
$s = new SortedSet(['c','a','b']);
$s->_items = ['zzz','aaa'];
$s->contains('a')   // false
$s->contains('zzz') // true
$s->min()           // 'zzz'
```

Sıralı invariant sessizce bozuluyor; exception yok, uyarı yok. Bu, kütüphanenin
kendi sıra sözleşmesini (DECISIONS 4.2) dil seviyesinde korumadığı tek nokta.

## Etkilenen yüzey (reflection ile sayıldı, 18.12.2026)

- `SortedSet`: `_items`
- `SortedDictionary`: `_keys`, `_values`
- `Dictionary`: `_data`, `_chains`, `_count`
- `HashSet`: `_data`, `_chains`, `_count`
- `OrderedSet`: `_slots`, `_index`, `_chains`, `_nextSlot`, `_count`
- `OrderedDictionary`: `_slotKeys`, `_slotValues`, `_index`, `_chains`,
  `_nextSlot`, `_count`

Karşı örnek: `PriorityQueue` — `elements`, `priorities`, `size`, `comparer`
dördü de private. F.28'de yazılırken doğru yapılmış; bu faz için kalıp kaynağı.
`ArrayList`/`LinkedList`/`Stack`/`Queue` protected taşıyor (public yok).

## Fazın açacağı karar soruları

1. **protected mı private mı?** `_comparer` protected (alt sınıf senaryosu yok,
   `final` sınıflar) — madde 2.12 null-temsil deseni protected varsayıyor
   olabilir; kontrol edilmeli.
2. **`_count` ne olacak?** Sayım için motor durumu tek kaynak; public `_count`
   hem invariant kırar hem `count()` ile ayrışabilir.
3. **Test göçü.** Mevcut testler bu property'lere doğrudan yazıyor olabilir —
   kör daraltma kırmızı kapı üretir. Önce `grep` ile test tarafı sayılmalı,
   sonra hangi testin neden yazdığı belirlenmeli (motor birim testi mi, yoksa
   yanlışlıkla iç yapıya yaslanan davranış testi mi).
4. **PHPDoc.** Private yapılınca PHPStan `unused` / `writeOnly` üretebilir;
   madde 52'nin dersi (trait.unused kullanıcı kesildiğinde ortaya çıkar).

## Kural

Kör görünürlük daraltması YASAK (DEVELOPMENT_GUIDELINES §1). Sıra: önce test
tarafı taraması + dry-run raporu, sonra tip bazında daraltma, her adımda üçlü
kapı. Bir sınıf = bir commit.

## Kapı

Üçlü kapı + intl'siz phpunit (yüzey intl kapısına dokunmuyor ama Sorted*
varsayılanı invariant comparer; intl'siz koşuda `NotSupportedException`
üretmeyen bir yol olmalı — F.30 yüzey haritasına bakılacak).
