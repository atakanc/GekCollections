# F.24 — Sözleşme testleri (B işi, DECISIONS madde 9.12)

Durum: KAPALI (27.10.2026 — B3 `a1a620a` + B4 `7522432`. Bundan sonraki
düzeltme/bulgu bu dosyada DEĞİL, günün changelog'unda kaydedilir — README
§1/D kuralı.)

## Amaç

Kapanış sonrası sabit sıranın (26.10 kararı: E → D → A → **B** → C → F) B
ayağı. DECISIONS madde 9.12: 10 koleksiyon tipini **döngüyle** geçen şemsiye
sözleşme testleri (`SerializationContractTest` + `JsonSerializableContractTest`);
kırmızı koşullar — json/payload'da `_` ile başlayan property veya 15+ haneli
sayısal anahtar (madde 9.12 tanımı). Üçüncü ayak (.NET API uyum testi) BU FAZ
DIŞI — F.21 kriter 4 tip tip zaten yaptı; ayrı tur (kullanıcı kararı 27.10).

## Keşif (27.10 — probe `workspace/b_probe1..11.php`, kod değişmeden)

- [K1] YEŞİL — sızıntı dedektörleri 10/10 TEMIZ: payload ağacında `_` prefix
  anahtar YOK, 15+ haneli sayısal anahtar YOK; ham serialize metninde de temiz.
  DECISIONS satır 848 eski Dictionary ihlali tamamen kapalı.
- [K2] YEŞİL — payload şeması 10/10 `['v'=>1,'d'=>...]`; `c` yalnızca özel
  karşılaştırıcıda (madde 3.9). Round-trip 10/10 (boş dahil). Bozuk payload
  savunması 10/10 `InvalidArgumentException` (madde 3.8 + 3.6: v yok / v=99 /
  d yok / d=string). CallableComparer fail-fast çalışıyor (madde 3.9).
- [K3] YEŞİL — json ≡ toArray paritesi 10/10; `jsonSerialize() === toArray()`
  10/10 SİMAYNI (probe P1). Sözlüklerde anahtar+değer SIRASI foreach ile birebir
  (madde 4.2 üçüncü kural + 4.11 tek şekil istisnası doğrulandı).
- [K4] KRİTİK — LinkedList `==` şemsiye testi patlatır: `new LinkedList([1,2])
  == new LinkedList([1,2])` → `Error: Nesting level too deep` (döngüsel halka,
  her n'de). Diğer 9 tipte güvenli. Kalıp: round-trip doğrulaması
  `assertSame($c->toArray(), $rt->toArray())` (veya `EqualityComparer::value()
  ->equalsObjects()`); `assertEquals($koleksiyon, ...)` LL'de YASAK.
- [K5] BULGU (madde 3.3 YARIM) — `Enumerable`'da `__serialize` YOK,
  `jsonSerialize` YOK, `JsonSerializable` uygulamıyor:
  `serialize(Enumerable)` → `Serialization of 'Closure' is not allowed` (kaza
  eseri kapanıyor, "önce toArray()" yönergesi mesajda yok);
  `json_encode(Enumerable)` → `'{}'` SESİZ BOŞ = madde 3.3'ün AÇIK ihlali
  ("jsonSerialize() → NotSupportedException"). Zincirli varyantlarda da aynı.
- [K6] BULGU (madde 11 çelişkisi) — `__clone` envanteri: LinkedList own (doğru,
  F.21-2); OrderedDictionary/OrderedSet/SortedDictionary/SortedSet'te BOŞ
  `__clone(): void {}` tıkaçları var (madde 11 "diğer tüm tiplerde YOK" diyor;
  OrderedDictionary için "kaldırılacak"). PHP varsayılanı yeterli → ölü kod.
- [K7] MEVCUT KAPSAM — 10 tip dosyasında ~140 serileştirme/JSON testi zaten var
  (Dictionary 23, OrderedDictionary 17, SortedSet 15...). Şemsiye testin değeri
  TEKRAR değil; katkısı: (1) yeni tip unutulursa yakala (otomatik keşif kilidi),
  (2) tipler arası tutarlık tek yerde, (3) sözleşme değişince 1 dosyada kırılır.
  DECISIONS satır 961'in ("test olsaydı hiç biriktirilmezdi") gerçek panzehiri.

## Kararlar (kullanıcı onayı 27.10 — B2, tek mesaj)

- B1: İki şemsiye test dosyası `tests/Collections/` (tutarlılık:
  ToArrayContractTest orada):
  - `SerializationContractTest` — __serialize/__unserialize varlığı (3.2),
    payload şeması v/d (3.6), sızıntı dedektörleri (3.4), round-trip (toArray
    paritesi — K4 kalıbı), bozuk payload reddi (3.8, `__unserialize` doğrudan
    çağrı), eski `Serializable` arayüzü yok (3.1), Enumerable serialize →
    NotSupportedException (3.3).
  - `JsonSerializableContractTest` — arayüz varlığı (4.1), jsonSerialize ≡
    toArray simayniliği, json ≡ toArray paritesi (4.2), iç-yapı anahtar
    sızıntısı yok (9.12; `json_decode` sonrası ANAHTAR taraması — değer `_foo`
    sahte pozitif vermez), boş → `[]` (sessiz `{}` değil), Enumerable json →
    NotSupportedException (3.3).
- B2: Otomatik keşif kilidi — `src/` kök-namespace'ında `CollectionInterface`
  uygulayan somut sınıflar reflection ile taranır; provider listesiyle
  çaprazlanır. Yeni tip listeye eklenmezse KIRMIZI.
- B3 (tamir-1, madde 3.3): `Enumerable::__serialize()` + `jsonSerialize()` →
  `NotSupportedException` (mesaj: "önce toArray() ile materialize et").
  `OrderedEnumerable` türev olduğu için miras alır. `#[\Override]` YOK
  (arayüzde/metotta karşılığı yok — madde 45).
- B4 (tamir-2, madde 11): 4 boş `__clone(): void {}` kaldırılır
  (OrderedDictionary/OrderedSet/SortedDictionary/SortedSet). Davranışsız
  (PHP varsayılanı yeterli); mevcut `testCloneIndependence` testleri korunur.
- B5: Test yazım kalıpları — round-trip `assertSame(toArray)` (K4); bozuk
  payload `__unserialize` doğrudan çağrı (FQCN-uzunluğu kırılganlığı yok);
  expectException SONDA (madde 61); docblock `@dataProvider` (depo kalıbı).
- B6: Kapsam sürünmesi yok — src'de yalnız `Enumerable.php` + 4 koleksiyon
  `__clone`'u değişir; commit'ler ayrı (test + tamir-1 + tamir-2, F.23 kalıbı).

## Uygulama sırası

1. İki şemsiye test yazılır → koşu **kırmızı** başlamalı (Bulgu K5'i yakalar).
2. B3 tamiri (Enumerable) → serialize/json sözleşme testleri yeşile döner.
3. B4 tamiri (boş __clone ×4) → clone bağımsızlık testleri hâlâ yeşil.
4. Üçlü kapı YEŞİL → commit'ler + changelog + handover.

## B3 KAPANDI (27.10, commit `a1a620a`)

- Kapı: analyse 0 + flow 22/22 + 1242 test / 158 265 assertion (B4 dahil
  ölçüm; B3 tek başına 1238).
- Uygulama: `Enumerable::__serialize` + `jsonSerialize` → NotSupportedException
  (JsonSerializable uygulandı; OrderedEnumerable miras alır; `#[\Override]`
  yok — madde 45). Üç yeni test dosyası: `CollectionContractSupport`
  (envanter + dedektörler + bozuk payload matrisi tek kaynak),
  `SerializationContractTest` (13 test), `JsonSerializableContractTest`
  (8 test). Otomatik keşif kilidi: `testContractTypeListMatchesSourceTree`.
- Kırmızı-önce kanıtı: testler tamir ÖNCESİ koşulduda 6 failure verdi —
  4'ü K5 (Enumerable serialize/json), 2'si mesaj sözleşmesi ince ayarı
  ("Unsupported serialized ... format version" ayrı mesaj ailesi; dedektör
  'serialized' ortak köküne daraltıldı). Tamir sonrası 26/26 yeşil.

## B4 KAPANDI (27.10, commit `7522432`)

- Kapı: analyse 0 + flow 22/22 + 1242 test / 158 265 assertion.
- Uygulama: 4 boş `__clone` docblock'larıyla kaldırıldı (−47 satır);
  Queue/Stack `testNoCloneMethodDefined` kalıbı 4 tipe eklendi (+4 test).
  `testCloneIndependence` testleri değişmeden yeşil (davranışsızlık kanıtı).
- Betik dersi: regex tabanlı ilk silme denemesi 0 eşleşme verdi (docblock
  regex kırılganlığı); string-indeks + govde-boşluk + blok-içerik
  doğrulamalı versiyon 4/4 temiz (dry-run + --apply + çakışma sayacı).

## F.24 KAPANIŞ NOTU

- Dersler changelog 27.10 F.24 maddesinde (döngüde expectException yasağı,
  K4 `==`/assertEquals LL tuzağı, JSON bayrak sabiti, jsonSerialize throw
  propagasyonu).
- Sıra devamı (değişmez): C (2.17 terminal dönüş yüzeyi tartışması) →
  F (küçük borçlar).
- Kullanıcı arayışı (paralel): ReversedCopyInterface alternatifi.
