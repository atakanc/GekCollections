# F.29 — Eşitlik/hashing kapısı: AsEnumerable uygulayıcılarının kapsam dışı kalması

Durum: KAPALI (11.12.2026, commit `b6a73e1`).

## 1. Bulgular (F.28 G7, 11.12.2026)

F.28 PriorityQueue eklenirken madde 91.3 gereği kardeş taraması yapıldı. Tarama
PQ'da değil, **eşitlik/hashing motorlarında** bir bug sınıfı buldu.

- **Kapı sorunu:** `ValueEqualityComparer::eq` ve `HashEngine::hashValue`
  koleksiyon dalına şu koşulla giriyordu:
  `$x instanceof CollectionInterface && $x instanceof \Traversable`.
- **Sonuç:** `CollectionInterface` UYGULAMAYAN ama `AsEnumerableInterface` +
  `Traversable` uygulayan tipler düz-nesne yoluna düşüyor → `eqProps` →
  `get_object_vars` → private alanlar dışarıdan görünmez, boş dizi → **her
  örnek birbirine eşit ve hash'leri eşit**.
- **Etkilenen tipler (3):** `Grouping`, `RangeIterator`, `PriorityQueue`.
  İlk ikisi F.28'den beri böyleydi — PQ bug'u yaratmadı, üçüncü örnek yaptı.

## 2. Kanıt (canlı probe)

- `workspace/probe_g7_bug_proof.php` — PQ: 3 öğeli ile 1 öğeli eşit `true`.
- `workspace/probe_g7_bug_class.php` — Grouping/RangeIterator: farklı içerikler
  eşit `true`.
- `workspace/probe_g7_fixscope.php` — src ağacında AsEnum=1 & Coll=0 & Trav=1 =
  tam olarak 3 sınıf.
- **Kodun kendi itirafı:** `ValueEqualityComparer` yorumu aynı bugu 22.10'da
  ArrayList için tanımlıyor ("butun ArrayList'leri esitlerdi — CANLI BUG").
  22.10 tedavisi koleksiyon dalını ekledi ama kapıyı `CollectionInterface`'e
  sabitledi; o arayüzü taşımayanlar dışarıda kaldı.

## 3. Neden F.28 içinde kapatılmadı

- F.28'nin kapsamı PriorityQueue'ydi; motorlar değil (madde 68 faz-planı ayağı).
- Düzeltme Grouping ve RangeIterator davranışını değiştirir → kendi başına faz.
- Kullanıcı kararı 11.12: F.28 kapansın, bug F.29 olarak kayda geçsin.

## 4. KARARLAR (kullanıcı onayı 11.12.2026 — oturum içi tartışma ile netleşti)

Tarama (madde 91 "eski davranış kilit değildir"): Grouping/RangeIterator/PQ'nun
KIRIK (her-örnek-eşit) davranışını kilitleyen test YOK. `ValueCollectionRegressionTest`
yalnız 10 koleksiyon tipini kapsıyor; `testNonTraversableCollectionInterfaceFallsBackToPlainObject`
Traversable-OLMAYANI test ediyor (bozulmaz, korunur). Sıfır borçla düzeltildi.

- **KAPI-1 (madde 1):** kapı `AsEnumerableInterface && \Traversable`.
  SADELEŞTİRME: `CollectionInterface` zaten `extends Countable,
  AsEnumerableInterface` → `(CollectionInterface || AsEnumerableInterface)`
  kümesi ≡ `AsEnumerableInterface`. Reflection kanıtı: mevcut kapı 10 tip, yeni
  kapı 13 tip, fark tam olarak 3 kırık tip. Yeni kapı eskisini İÇERİR → 10
  koleksiyonun davranışı birebir korunur.
- **İMZA-2 (madde 2, Yol A):** `eqCollection`/`hashCollection` imzası
  `\Traversable`; `count()` O(1) KISAYOL, yalnız `instanceof \Countable` ise.
  Gerekçe: kapı artık `count()` Sözleşmesi vermiyor; sayım yalnız kısayol,
  `SequenceHelper::walk` uzunluk farkını yürüyüşte yakalar. Tutarlılık sınıf
  eşitliğinden gelir (madde 1: eşitler aynı sınıf → ya hep Countable ya hiç).
  Gelecekte Countable olmayan AsEnumerable+Traversable tipi aynı bugu
  tekrarlamaz (KAPI-1 dondurulmuş dersi).
- **COMPARER-3 (madde 3):** `structuralComparerOf` yalnız `PriorityQueue` ekler
  (CMP tarafı). Queue/Stack/Grouping/RangeIterator null kalır (madde 2.10 —
  yapsal karşılaştırıcı yüzeyleri YOK). Probe: PQ default = `Comparer::invariant()`
  SINGLETON → cmp etiketi (spl_object_id) iki default PQ'da eşit → "eşit ⇒ eşit
  hash" kırılmaz.
- **PQ-4 (madde 4):** PriorityQueue'da ÖNCELİK eşitliğe GİRMEZ. foreach yalnız
  element verir (öncelik düşürülür) → aynı dequeue sırası = eşit. Doğru
  gerekçe "işlevsel aynı" DEĞİL (aynı işlemden sonra farklı sonuç üretebilirler
  — Leibniz), "öncelik GİZLİ DURUMDUR, dışa-verilmemiştir"dir. Önceliği
  eşitliğe sokmak yeni kamu API'si icadı = faz ihlali (madde 68); .NET
  `PriorityQueue<T,TP>` de Equals sunmaz.
- **GROUPING-5 (madde 5):** Grouping'de KEY eşitliğe GİRER. `getKey()`
  `GroupingInterface`'in TEK metodu → key dışa-verilmiş kimliktir; grup tam da
  key ile tanımlanır. Dictionary `(k,v)` kalıbının kızkardeşi (yeni icat yok).
  Aynı içerikli farklı anahtarlı grupların `distinct`/`except`'te sessiz
  tekilleşmesini engeller. `hashCollection`'a da key ayağı girer (eşitlik⇒hash).

**BİRLEŞTİREN İLKE (2.16'nın tek cümlesini bozmaz, geneller):**
> Value gözünde koleksiyon, **dışa verdiği sözleşmeyle** bir değerdir: foreach
> sırası + (varsa) arayüzünde bildirilen kimlik ayağı.

Uygulamalar: ArrayList/Stack/Queue → yalnız foreach. Dictionary → foreach zaten
(k,v). Grouping → foreach + getKey. PQ → foreach (öncelik arayüzde yok).
Sorted* → foreach + structuralComparerOf.

## 5. Uygulama (commit `b6a73e1`)

- `ValueEqualityComparer`: kapı `AsEnumerableInterface`; `eqCollection` imzası
  `\Traversable`; sayım `instanceof \Countable` kısayolu; `GroupingInterface`
  key ayağı (Dictionary dalının yanına, stack yazıldıktan sonra → döngü koruması
  key için de aktif). Sınıf docblock'una KAPI + DIŞA-VERİLMİŞ SÖZLEŞME blokları.
- `HashEngine`: `hashCollection` imzası `\Traversable`; sayım Countable-koşullu;
  Grouping key ayağı; `hashValue` kapısı `AsEnumerableInterface`;
  `structuralComparerOf`'a PQ (CMP).
- Test: `AsEnumerableEqualityRegressionTest` (+21 test — 3 tipin yeni Sözleşmesi,
  Yol A Countable-olmayan fixture, Reference identity, iç içe özineleme, öz-key
  döngü koruması). `ValueCollectionRegressionTest` envanter kilidi güncellendi
  (PQ structuralComparerOf VAR, RangeIterator null).
- README: "Content equality" bölümü — kapı + dışa-verilmiş Sözleşme ilkesi +
  Grouping key + PQ öncelik notu.

## 6. Yayın ilişkisi

F.29 kapandı → `EqualityComparer::value()` (README "Content equality" vitrin
özelliği) artık 13/13 AsEnumerable uygulayıcısında doğru. v1.0 yayını önündeki
bilinen engel kalktı. README'ye "bilinen sınır" notu gerekmedi (faz §5 kararı).

## 7. Donmuş dersler

- **Bir arayüzün KAPI olarak seçimi, o arayüzü taşımayan yetenekli tipleri
  sessizce hariç bırakır — kapılar YETENEK bazlı seçilmeli (Traversable /
  AsEnumerable), KİMLİK bazlı (CollectionInterface) değil.** Kapı yetenek
  bazlıysa semantiği taşıyan her tip otomatik kapsanır; kimlik bazlıysa her yeni
  arayüz-dışı tip sessizce düşer.
- **Kapı genişleyince imza gevşer, imzada kaybolan Sözleşme (burada `count()`)
  ya zorunlu yetenek olur ya opsiyonel kısayol.** Yol A (opsiyonel kısayol)
  seçildi: doğruluk yürüyüşte zaten garanti, sayım yalnız hız.
- **Eşitlik, tipin DIŞA-VERDİĞİ Sözleşmeyi görür; gizli durumu değil.** Bu tek
  ilke PQ (öncelik girmez) ve Grouping (key girer) ayrımını açıklar: öncelik
  private + arayüzde yok, key `GroupingInterface`'de. "İşlevsel aynılar"
  argümanı Leibniz'i karşılamaz (sonradan eklemede ayrışırlar) — doğru gerekçe
  dışa-verilmişliktir.
- **structuralComparerOf'a tip eklerken hash etiketinin singleton/kimlik
  Sözleşmesi probe'lanır** (madde 93 ailesi): PQ default `invariant()` singleton
  olduğu için cmp etiketi güvenli; olmasaydı "eşit ama farklı hash" kırılırdı.
