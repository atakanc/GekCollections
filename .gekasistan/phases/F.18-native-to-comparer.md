# F.18 — Koleksiyonlarda native → comparer geçişi

**Durum: KAPALI (2026-10-14, commit `b8bfcf9`; kod + kapı YEŞİL).** Kullanıcı
commit'i onayladı; **kod incelemesini sonraki oturumda yapacak** ve belki
revizyon gelecek (inceleme commit-sonrası — iş akışında bilinçli istisna;
revizyon gelirse bu dosyaya "## Revizyon" alt başlığı eklenir). Yayın öncesi
programının 4. fazı. F.17 omurgayı (`Enumerable` comparer) kurdu; bu faz
omurgayı koleksiyonların kendisine uyguladı.

## Kullanıcı isteği (birebir)

> Koleksiyonların native karşılaştırma ve kıyaslama yerine
> `EqualityComparerInterface` ve `ComparerInterface` kullanmasını sağlamalıyız.
> Bu çok önemli: native karşılaştırmalar ve kıyaslamalar `EquatableInterface`
> ve/veya `ComparableInterface` uygulayan nesnelerin beklenen davranışı
> göstermemesine neden olur.

## Q-3 PROBE SONUCU (2026-10-13, PHP 8.5.11, calisma zamaninda dogrulandi)

**Kullanicinin suphesi KISMEN DOGRULANDI — kirik olan taraf EQ tarafi, CMP
tarafi saglam.**

### CMP tarafi (siralama) — SAGLAM ✅

`Comparer::compare()` icinde delegasyon ZATEN VAR (`src/Comparer.php:159-164`):

```php
if ($a instanceof ComparableInterface) { return $a->compareTo($b); }
if ($b instanceof ComparableInterface) { return -$b->compareTo($a); }
```

Probe: `compareTo`'u AZALAN tanimlayan bir nesneyle `SortedSet` → `100 75 50`,
`SortedDictionary` anahtarlari → `100 50`. **Bu tarafta is yok** (F.18'de de
degismedi; parite testi `testComparableIsHonouredInSortedCollections`).

### EQ tarafi (esitlik) — KIRIKTI ❌ → DUZELTILDI

`DefaultEqualityComparer::equalsObjects()` duz kimlik karsilastirmasi;
`getHashCodeObject()` object icin `spl_object_id()` — `EquatableInterface`
yok sayiliyordu. Dugum varsayilan comparer'da → ctor'da comparer OLANLARDA
da bozuktu.

## Kararlar (kullanici onayi 2026-10-13/14 — DONDU)

- **Q-4 = B1 (KRITIK, benchmark ile dogrulandi):** `equalsObjects` +
  `getHashCodeObject`'e TEK yonlu `instanceof EquatableInterface` kontrolu
  EKLENDI; olmayanlarda mevcut hizli yollar (int kendisi / `spl_object_id` /
  crc) AYNEN kaldi. Ikisi BIRLIKTE degisti (tek tarafi degistirmek daha gizli
  kirik uretiriydi). B2 (simetrik) reddedildi: `equalsObjects`'te ek
  ~%12-13 maliyet, pratikte gereksiz.
- **Q-1:** `Stack`/`Queue` ctor'una `?EqualityComparerInterface` (defaultlu →
  BC). `Stack::contains` LIFO/FIFO sirasi GARANTI ETMEZ (dokumante edildi);
  `QueueInterface` dar kaldigi icin `contains` tasimaz — comparer yalniz
  `asEnumerable()` zincirine miraslanir.
- **Q-2:** `SortedSet`/`SortedDictionary`'ye ek EQ comparer EKLENMEDI —
  sirali yapida esitlik `compare()===0`'dan turer (probe dogruladi).
- **Q-5:** Genisletme YOK — yalniz `EquatableInterface`. `Stringable`/
  `BackedEnum` kapsam disi (surpriz hash semantigi riski).
- **Madde 0 (S-3 garantisi):** 6 koleksiyon ctor comparer'ini
  `asEnumerable()`a aktarir: `Dictionary`/`HashSet`/`OrderedSet`/
  `OrderedDictionary`/`ArrayList`/`FixedArrayList`/`LinkedList`/`Stack`/
  `Queue` → EQ; `SortedSet`/`SortedDictionary` → CMP. Per-call verilirse O
  kazanir (S-1: `?? `). S-4 paritesi: `Default()` alana YAZILMAZ, kullanim
  aninda cozulur.
- **Madde 6:** `ObjectStorageSet` BILINCLI ISTISNA — `SplObjectStorage` kimlik
  semantigi sinifin varlik sebebi; ctor comparer ALMAZ (Reflection testiyle
  kilitli). Deger-esitlikli kume isteyen `HashSet` kullanir.

## Q-4 BENCHMARK (2026-10-14, Win WAMP 8.5.11, opcache_cli=1, n=100k, medyan 7)

Varyantlar: A = uretim (eski), B1 = tek `instanceof`, B2 = simetrik.
Object dataset'leri Dictionary uzerinden olculdu (HashSet object yolu o sirada
F.17.5 motor-bug'u nedeniyle kirikti). `objEqId` (Equatable, hash=
`spl_object_id`) = saf maliyet olcu.

| Motor: Dictionary | A (ms) | B1 | B2 |
|---|---|---|---|
| objEqId containsHit | 55.0 | **+16.1%** | +19.1% |
| objEqId churn2000 | 33.5 | **+16.7%** | +21.4% |
| objEqId add | 30.3 | +5.4% | +4.3% |

- Bedel YALNIZCA `EquatableInterface` uygulayan nesnelerde odeniyor;
  plain object/int/str'da kalici maliyet YOK.
- objPlain'deki negatif farklar warm-up/dispatch anomalisi → karara
  dayandirilmadi (kural 34).
- Karar: **B1 kabul** (~%16 bedel karsiligi semantik dogruluk; B2 gereksiz).

## Uygulama (2026-10-14)

- `DefaultEqualityComparer`: `equalsObjects` + `getHashCodeObject` →
  `instanceof EquatableInterface` delegasyonu (BIRLIKTE).
- Madde 0: 11 koleksiyon `asEnumerable` govdesi ctor comparer'ini aktarir
  (`$equalityComparer ?? $this->_comparer` / `$comparer ?? $this->_comparer`).
  Grouping/RangeIterator/Spl\* kendi ctor comparer'i tasimiyor → aktarim yok
  (dogru).
- Madde 2: `ArrayList`/`FixedArrayList`/`LinkedList`/`Stack`/`Queue` ctor'una
  `?EqualityComparerInterface $comparer = null` + `_comparer` alani +
  `getComparer()` (Dictionary/HashSet paritesi). Closure YASAK (D-C).
- Madde 3: `FixedArrayList::indexOf` → comparer dongusu (native
  `array_search(..., true)` terk). **Bonus duzeltme:** eski yol
  `splFixedArray->toArray()` kapasite kadar `null` slot tasidigi icin
  `indexOf(null)` bos slotlarda 0 donebiliyordu (madde 25'in kuyruk
  etkisi); yeni dongu `listCount`'a kadar tarar — probe ile dogrulandi.
- Madde 4: `ArrayList::indexOf` → `$this->_comparer ?? Default()`.
- Madde 5: `LinkedList::find/findLast` → ctor comparer; ayri `null` dallari
  kaldirildi (varsayilan comparer `null === $v` ile ayni sonucu veriyor —
  regresyon testiyle kilitli). `Stack::contains/remove` → per-call > ctor >
  Default onceligi.
- Madde 6: `ObjectStorageSet` sinif dokumanina BILINCLI ISTISNA notu.

## Test

`tests/Collections/EquatableComparerTest.php` (18 test / 82 assertion):
Q-4 semantigi + regresyon (plain object/int kimlik), liste/set/sozluk
ailelerinde Equatable davranisi, `indexOf`/`find`, ctor comparer +
`getComparer`, S-1 per-call onceligi, madde 0 aktarimi (concat ile AYIRT
EDICI kanit: zincire koleksiyonda olmayan ogeler eklenir), CMP aktarimi,
`ObjectStorageSet` istisnasi (Reflection), hash/equals tutarliliginin
BILINEN SINIR oldugu kilidi.

## Uclu kapi (Win WAMP 8.5.11) — YESIL

analyse 0 (level 6, ignoresiz) + flow 22/22 + phpunit **808 test /
151 002 assertion** (F.17.5 sonrasi 790 / 150 920; +18 test), 0 deprecation.

## Davranis degisiklikleri (bilincli, BC — 1.0.0 oncesi)

1. `EquatableInterface` uygulayan nesneler artik TUM koleksiyonlarda deger
   esitligiyle muamele gorur (eskiden yalniz ozel comparer verildiginde).
2. `DefaultEqualityComparer` artik `EquatableInterface` oldugundan iki farkli
   instance deger-esit sayilir (yan etki; testle kilitli).
3. `Dictionary`/`OrderedDictionary` deger-esit anahtarlari duplicate sayar →
   `addKeyValue` ATAR, `offsetSet` overwrite eder (sozlesme ayni; duplicate
   tanimi genisledi).
4. `FixedArrayList::indexOf(null)` bos slotlarda artik -1 (eskiden 0 donebilir-
   di — bonus duzeltme).

## F.18 / F.19 siniri

Serialization (F.19) icin kritik: koleksiyonlar `_comparer`'i null tutar
(S-4), `Default()` alana yazilmaz → serializer'a giden state temiz.
`ObjectStorageSet` istisnasi F.19'da da gecerli (kimlik semantigi
serilestirmeye tasinmaz).
