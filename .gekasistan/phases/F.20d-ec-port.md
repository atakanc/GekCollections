# F.20d — EC portu (madde 2.16: lab → src)

Durum: KAPALI (22.10.2026, commit `a579b6d`). Alt adımlar: 2d-1 `3e334d2`,
2d-1b `2d7ccb4`, 2d-2a `2d0e71b`, 2d-2b `278433e`, 2d-3 `a579b6d` — hepsi
KAPANDI. Dosya DONMUŞTUR: sonraki düzeltme/bulgu burada DEĞİL, changelog'da.

## Amaç

EC laboratuvarının (workspace/ec-lab, 4719 OK / 0 FAIL) doğrulanmış
Reference/Value eşitlik + hash motorunu src'ye taşımak; eski
DefaultEqualityComparer'in 7 sözleşme ihlalini kapatmak (DECISIONS 2.16).

## Alt adım sırası (kullanıcı bölme onayı 21.10)

1. **2d-1 — Motor portu (KAPANDI 21.10, `3e334d2`).**
   - Yeni: `Utils/HashEngine` (@internal), `ReferenceEqualityComparer`,
     `ValueEqualityComparer` (final), `EqualityComparer::reference()/value()`
     singleton + `Default()` alias.
   - Silinen: `DefaultEqualityComparer` (7 ihlalin taşıyıcısı).
   - StringEq üç modu `HashEngine::hashString`'e bağlandı (ordinal ≡ Reference
     string hash; karşılıklı delegasyon testi kilitli).
   - Test: `EqualityComparerContractTest` (30 test; lab P1–P15 + seed'li fuzz)
     + `tests/Collections/Fixtures/` (EqAlwaysTrue, EqGood, PlainPoint,
     Secretive, Suit).
   - Lab uyarlaması (tek): `$f !== $f` → `is_nan($f)` — PHPStan level 6
     `notIdentical.alwaysFalse`; semantik aynı.
   - Kapı: analyse 0 + flow 22/22 + 818 test / 156 045 assertion.
   - 7 ihlal kapandı ve regresyon kilidine bağlandı (probe 20.10 listesi:
     -0.0 çift anahtar CANLI BUG, Equatable B1 asimetrisi ×2, NaN E_WARNING,
     hashKey 0≡PHP_INT_MIN, StringEq delegasyon -0.0 mirası).

2. **2d-1b — hashKey() 63-bit maskesini kaldırma (KAPANDI 21.10.2026).**
   Önceki oturumda `?int` göçü planlanmıştı; bu oturumda plan DEĞİŞTİ —
   kullanıcı sorusu ("findItemIndex'e neden ihtiyacımız var?") soyutlamanın
   kendisini tartışmalı kıldı ve çözüm göç değil İPTAL oldu:
   - `findItemIndex` + `NOT_FOUND` SİLİNDİ. İki tüketicinin de hash'e
     ihtiyacı yoktu: `contains` bool, `checkUniqueAndUnfoundElements`
     deger-benzersizliği istiyordu. `contains` kendi bool gövdesine geçti;
     seen-set el yapımı `seenByHash` (hash→deger listesi, lineer) yerine
     geçici `HashSet`'e geçti (`intersectWithIterable` keep-set deseniyle
     aynı kalıp). `?int` göçü GEREKMEDİ — sentinel sorunu buharlaştı.
   - `OrderedSet`/`OrderedDictionary` `findSlot` + `NOT_FOUND` KALDI: orada
     dönen değer HASH değil SLOTKEY (monoton sayaç, daima >= 0) → -1
     sentinel'i yapısal olarak güvenli. Yüzey kilidi testte.
   - `addIfNotPresent`'ten ölü `&$location` out-param'si silindi (9 çağrı
     noktasının 9'unda `$_`'e çöp atılıyordu); `public` → `private`;
     OrderedSet/SortedSet imza paritesi geldi.
   - KULLANICI LAYOUT ÖNERİSİ A/B ile değerlendirildi (workspace/
     f20d1b_layout_bench.php): `array_key_exists` + state out-param deseni
     tek-probe `?? null` karşısında %22-38 YAVAŞ (3 profil) + `add` zincir
     yolunda mantık bug'ı taşıyordu (index === -1 → return false, öğe
     kaybı). Reddedildi; tek parçası alındı: `findIndexInChain` ortak
     yardımcısı (add/remove/contains/tryGetValue zincir taraması DRY).
   - Üç motorda `hashKey()` + `HASH_KEY_MASK` silindi; hash TAM aralık.
     `Lookup::internalGetHashCode`'taki `& 0x7FFF...` KALDI (bucket
     aritmetiği — bucket aritmetiğinin parçası; koleksiyon maskesi değil).
   - Bayat yorum silindi: "negatif int anahtar mutlak değere normalize
     edilir" — probe `f20d_negkey_out.txt` ile yanlışlığı kanıtlıydı.
   - Test: `tests/Regression/FullRangeHashRegressionTest.php` (+9 test,
     74 assertion): 0/-1/PHP_INT_MIN/PHP_INT_MAX ayrı slot; sabit-NEGATİF
     hash ile zincir yolu (add/contains/remove/settleChain) üç motorda;
     zayıf-hash altında seen-set benzersizlik sayımı; reflection ile yüzey
     kilitleri (findItemIndex/NOT_FOUND YOK, maske YOK, out-param YOK,
     Ordered* NOT_FOUND VAR). Kapı: analyse 0 + flow 22/22 + 827 test /
     156 119 assertion.

3. **2d-2 — Koleksiyon eşitlikleri Value'ya (22.10'da ikiye bölündü).**

   - **2d-2a — Sozluk toArray seması (KAPANDI 22.10.2026, `2d0e71b`).**

     Kullanıcı kararı: `toArray()` "doğal PHP türü" sözleşmesini taşır; KVP

     sızması kabul edilemez → üç sözlükte `list<array{0: TKey, 1: TValue}>`.

     KVP meşru yüzeyleri durur: `add()` girdisi (2.5) + `toList()` çıkışı.

     DECISIONS 4.11 KESİN; 10.12 REVİZE; 4.2 ŞEKİL istisnası pair'e güncellendi.

     BREAKING CHANGE v0.x (changelog beyanlı). Kapı: analyse 0 + flow 22/22 +

     827 test / 156 091 assertion.

   - **2d-2b — Value koleksiyon dalı (KAPANDI 22.10.2026, `278433e`).**
     Eski S1/S2/S4 kategori planı İPTAL (kullanıcı modeli daha sade: "Value
     gözünde koleksiyon = kendi foreach sırasıyla bir PHP dizisi"). Eşitlik 5
     madde: sınıf + yapısal comparer eşitliği (EQ: `equals` sınıf-kimliği;
     CMP: `===`) + sayı + foreach sırası özyinelemeli eşitlik (sözlük `(k,v)`
     iki ayaklı) + Stack/Queue erişim sırası. Hash: sınıf + comparer etiketi
     (EQ: sınıf adı; CMP: spl_object_id) + count + rolling; elemanlar
     orderSensitive=false (P13 senkronu). Reference'a dal GİRMEDİ.
     `Utils/SequenceHelper` (@internal: walk + sameSequence).
     `HashEngine::structuralComparerOf` = 2.2 dağılımının tek okuyucusu
     (esitlik + hash aynı kaynaktan). Dal koşulu eq ve hash'te AYNI:
     `CollectionInterface && \Traversable` (CI'da iterasyon sözleşmesi YOK).
     `Comparer::invariant()` SINGLETON yapıldı (kimlik kilidi: set-op hızlı
     yolu + Value madde 2 + hash cmp etiketi; önceki davranışta iki default
     Sorted* !== comparer taşıyordu). CANLI BUG kapandı (probe
     `workspace/f20d2_live_probe.php`: ArrayList çiftleri TRUE — protected
     storage; HashSet kova sızıntısı) → regresyon kilidi.
     Test: ValueCollectionRegressionTest (+23/554) + SequenceHelperTest
     (+10/14). Kapı: analyse 0 + flow 22/22 + 860 test / 156 659 assertion.
     Tam spesifik: DECISIONS 2.16 REVİZYON bloğu.

4. **2d-3 — Temizlik (KAPANDI 22.10.2026, `a579b6d`).**
   - `HashCodeHelper` SİLİNDİ (src + benchmark senaryosu + test yorumu
     atması; -173 satır). Gerekçe: src'de sıfır tüketici; gövdesi
     md5/serialize — 2.16'nın kapattığı ihlallerin taşıyıcısı; ham-motor
     karşılaştırma kanıtı F.5c'de arşivli.
   - `algoTest.php` + `playground.php` KALIYOR (kullanıcı kararı: aktif
     kazı alanı; track'siz + ignore'da).
   - StringEq delegasyon son hali PROBE ile doğrulandı: ordinal ≡
     Reference ≡ `HashEngine::hashString` (10 örnek, xxh64 yolu dahil);
     non-string delegasyon aynı. Test kilidi mevcut (ComparerTest
     testStringEqHashContract + testStringEqNonStringDelegates) — ek
     test gerekmedi.
   - README'de HashCodeHelper referansı YOK (grep); structure EC bloğu
     senkron. Kapı: analyse 0 + flow 22/22 + 860 test / 156 659 assertion.

## Kanıtlar

- Lab: `C:\gekasistan\workspace\ec-lab\` (4719 OK / 0 FAIL; bench_out.txt).
- Probe: workspace/ec_bug_probe_out.txt (7 ihlal), ec_q_probe (Q4 maske).
- 2d-1 smoke: workspace/f20d_smoke_out.txt (21/21 YEŞİL).
- Negatif native array anahtarı probe'u: workspace/f20d_negkey_out.txt
  ([-1], [PHP_INT_MIN] AYRI slot — eski "mutlak değere normalize" yorumu
  YANLIŞTI; maske kaldırmanın ön koşulu teknik olarak güvenli).
