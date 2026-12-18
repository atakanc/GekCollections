# F.22 — M6 Faz C motor-bazlı retrofit turları (E işi)

Durum: KAPALI (26.10.2026, `5abc4eb` — E-1 `5cc086d` + E-2 bu dosyada;
faz kapanışı aşağıda. Bundan sonraki düzeltme/bulgu bu dosyada DEĞİL,
günün changelog'unda kaydedilir — README §1/D kuralı.)
## Amaç

4.12 M6 Faz C'nin kalan dört müşterisini (F.21 tip akışının DIŞINDA,
25.10 kararı: model-bazlı retrofit — kapanan tiplerin iterator'ları tek
tek değil, motor-bazlı turlar) fabrika modeline taşımak:

- **E-1 — hash motoru:** Dictionary + HashSet (ikili-katman motor;
  `DictionaryIterator` + `HashSetIterator` sınıfları silinecek).
- **E-2 — dizi/node motoru:** ArrayList + LinkedList (`ListIterator` +
  `LinkedListIterator`; yüzey kararları — Seekable/ArrayAccess/
  ReversedCopy — bu turda ayrıca tartışılacak).

Faz C kalıbı (emsaller: OrderedSet `ecdb76b`, OrderedDictionary `93888c9`,
SortedSet `486e13a`, SortedDictionary `f6d0566`, Stack `e361dd5`,
Queue `fe28bc1`): `getIterator()` üretici gövde koleksiyonda + COW takma
adı ÜRETİM anında (madde 4.10) + `asEnumerable()` → `new Enumerable($this)`
+ sayım O(1) `countFn` kanalı + sınıf-iterator SİLİNDİ + sınıf-yokluk
kilitleri.

## E-1 keşif (26.10 — probe `workspace/e1_probe.php` P1–P8 + `e1_probe2/3.php`)

- [K1] PERFORMANS (n=100k, medyan 5, Win): Dict foreach 31,93 → 2,63 ms
  (12,1x — bugüne kadarki en büyük Faz C kazancı); Dict getKeys→array
  27,20 → 3,08 ms (8,8x); HS foreach HashSetIterator 13,58 →
  createIterator doğrudan 4,97 ms (2,7x — sarmalayıcı katman maliyeti).
- [K2] KRİTİK — DictionaryIterator CANLI OKUMA (madde 4.10 ihlali;
  Stack I-2 / Queue emsali yerini buldu): rewind yalnızca bucket listesini
  donduruyor, slot okuması `$this->_dictionary->_data` üzerinden CANLI.
  P2: tur içi `removeByKey('c')` → `["a","b","d"]`; tur içi `clear()` →
  `["a"]`. P2b (zincir motor): gezilmemiş bucket'ların zinciri canlı —
  yarı-canlı hibrit. Çözüm: iki tablonun COW takma adı üretim anında
  (OrderedDictionary 7b kalıbı).
- [K3] EK BULGU — Dictionary SIRA KIRILMASI (madde 4.2 üçüncü kural
  ihlali; F.21-4 HashSet T-1 dersinin kardeşi, probe2 kanıtı): karışık
  yerleşimde (tekil + sentinel bucket) `toArray`/`toList`/`jsonSerialize`
  İKİ AYRI DÖNGÜ (`_data` tekilleri, sonra `_chains` zincirleri)
  yüzünden foreach'ten farklı sıra üretiyordu: foreach `a,b,c,d` vs
  toArray `a,d,b,c`. Çözüm: tek iç içe geçiş (bucket sırası + zincir
  sırası) — HashSet F.21-4 kalıbının birebir uygulaması. DAVRANIŞ
  DEĞİŞİKLİĞİ: toArray/toList/json sırası foreach'a hizalandı.
- [K4] `asEnumerable()` M6 kusuru her iki tipte: `new Enumerable(
  $this->getIterator())` — iterator ÖRNEĞİ sabitleniyor; iki paralel
  tüketici aynı iterator'ı paylaşır. Çözüm: `new Enumerable($this)`.
- [K5] `_keys`/`_values` CACHE'i (P4: aynı nesne) — OrderedDictionary
  K-6 "CACHE YOK" kararıyla çelişki. Cache'in tek varlık sebebi `__clone`
  (F.21-3 P17). Cache kalkarsa `__clone` da gereksizleşir (madde 11,
  HashSet emsali).
- [K6] Countable gerekçesi geçersiz: F.21-4 "gerçek tüketicisi kanıtlı"
  notu Faz A'da `tryCountCalculate` silinince öksüz kaldı; sayım artık
  `countFn` kanalından (koleksiyonun canlı `count()`'u — aynı semantik).
- [K7] HS anahtar semantiği (hash kodları, null-üye anahtarı 0)
  `createIterator` ile birebir; üretici gövde aynen korur (P7).
- [K8] `iterator_to_array` object anahtarda iki modelde de TypeError
  (hata defteri 51 paritesi); object/float/bool anahtar FOREACH iki
  modelde de çalışıyor (probe3 — SortedDictionary üretici gövde emsali).
- Yüzey envanteri: `HashSet::createIterator()` public ama interface
  dışı; tek harici tüketici HashSetIterator (silinecek), tek iç tüketici
  `symmetricExceptWithUniqueHashSet`. `tools/benchmark.php` iki sınıfı
  da kullanmıyor (F.19-0 taraması).

## E-1 kararları (kullanıcı onayı 26.10 — tek mesaj, tek onay)

- D1: Faz C gövdeleri — Dict `getIterator()` üretici gövde + iki-tablo
  COW; `DictionaryIterator` SİLİNDİ (OnlyKeys/OnlyValues modları →
  `getKeys`/`getValues` closure gövdeleri, OrderedDictionary 7b kalıbı).
  HS `getIterator()` üretici gövde; `HashSetIterator` SİLİNDİ.
- D2-b: `HashSet::createIterator()` SİLİNİR; gövde `getIterator()`'a
  taşınır; iç tüketici `getIterator()` çağırır (Stack `e361dd5`
  createIterator silme emsali; interface dışı, pre-1.0 F.20 emsali).
- D3: `_keys`/`_values` cache'i + `__clone` SİLİNİR; her çağrı taze
  `Enumerable(factory, countFn)`. P17 kilitleri pozitif klon-bağımsızlığı
  + `__clone` yokluk kilidine dönüşür (F.21-5 dersi: tersine çevirme +
  pozitif kontrol).
- D4: `asEnumerable()` → `new Enumerable($this)` her iki tipte.
- D5: Sayım kilitleri — `count()` O(1) (countFn) + CANLI sayım semantiği
  göçü.
- D6: Sıra/anahtar kilitleri — karışık yerleşim paritesi (foreach =
  toArray = toList = json = getKeys/getValues), HS hash-anahtar +
  null-üye-ilk, boş-koleksiyon zincir güvenliği (madde 60).
- D7: Ölçüm — P8 probe A/B önce/sonra (tools/benchmark.php dict/set
  senaryolarında iteration fazı YOK; faz eklemek A işinin kapsamı —
  kapsam sürünmesi engellenir, changelog'a not).

## E-1 KAPANDI (26.10, commit `5cc086d`)

- Kapı: analyse 0 + flow 22/22 + 1174 test / 157 784 assertion.
- Test: DictionaryTest 59→67 (+8 net: eski Countable bölgesi 3 test kalktı,
  F.22 bölgesi 11 test geldi); HashSetTest +6 (F.22 bölgesi) +
  testSurfaceLocks göçü. Fixture'lar: F22DictMixedHashComparer,
  F22HashSetFixedHashComparer.- Ölçüm (Win n=100k medyan 5): Dict foreach 31,93 → 6,81 ms (4,7x);
  getKeys→array 27,20 → 4,21 (6,5x); asEnum count(fn) 34,03 → 9,54 (3,6x);
  asEnum count() O(1); HS foreach 13,58 → 5,08 (2,7x).
- EK BULGU (uygulama sırasında): karışık yerleşim sıra kırılması
  (toArray/toList iki ayrı döngü — madde 4.2; keşif P2c) — D6 parite
  kilidi bu vakayı hedefler (GUIDELINES madde 62).
- Dersler: expectException-sırası tuzağı (GUIDELINES madde 61); T-1
  kardeş-motor taraması (madde 62).
- tools/benchmark.php dict/set'te iteration fazı YOK — A işine devir
  (kapsam sürünmesi yok).

## E-2 planı (sonraki tur — keşif burada başlamayacak, taze oturum)

- `ListIterator` yüzeyleri: `Countable` + `ArrayAccess` +
  `SeekableIterator` + `ReversedCopyInterface` + test kilitleri
  (`ArrayListTest.php:864-905`). Generator bu yüzeyleri yapısal siler —
  yüzey kaybı KULLANICI KARARI (muhtemel kalıp: closure üretici +
  countFn; reverse/TakeLast hızlı yolları `ReversedCopyInterface`
  tüketimini `Enumerable::reverse` tarafında çözer — SortedSet `reverse`
  emsali).
- `LinkedListIterator`: `ReversedCopyInterface` + `asEnumerable` yolu
  `Enumerable.php` tarafında `ReverseIterator`/`TakeLastIterator`
  tarafından GERÇEKTEN tüketiliyor — keşifte yeniden doğrulanacak.
- Worktree'ler A/B için hazır: `m6b_old` (d5c2fdd) + `f21_base` (6a31299).

## E-2 kararları (kullanıcı onayı 26.10 — keşif sunumu sonrası tek mesaj)

- Kullanıcı kararı (keşif raporu + ölçüm sonrası): "İteratör sınıfları gidip
  yerine diğer koleksiyonlarda kullandığımız generatör deseni gelsin.
  ReversedCopyInterface avantajını şimdilik göz ardı edelim; üzerinde çalışıp
  başka bir çözüm üretmeye çalışacağım." Seekable/ArrayAccess kaybı önceden
  onaylıydı; D3-a (koleksiyon-seviyesi `reversed()` önerisi) bu turda
  UYGULANMADI — ReversedCopy arayışı kullanıcıda.
- D1: ArrayList `getIterator()` index tabanlı üretici gövde + COW takma adı
  gövde başında; `ListIterator` SİLİNDİ. LinkedList `getIterator()` canlı
  halka gövdesi (S5 + I-3 semantiği testli parite); `LinkedListIterator`
  SİLİNDİ. `asEnumerable()` → `new Enumerable($this)` (ArrayList; LinkedList
  zaten `new Enumerable($this)`).
- D2: Yüzey kayıpları bilincli — Countable (countFn aldı), ArrayAccess/
  SeekableIterator (elementAt/takeLast fallback), ReversedCopyInterface
  (reverse zinciri KvpArrayIterator tamponu). Arayüz + Enumerable fallback
  dalları DURUYOR (Enumerable motor iterator'ları uyguluyor).
- D3: LinkedList `reversed()` closure üretici + countFn (486e13a emsali;
  sınıf-iterator silmenin doğal sonucu), azalan anahtar semantiği korundu.
- D4: EK BULGU — TakeLastIterator fallback rewind-sonrası-foreach tuzağı
  (madde 62 taraması; E-1'den beri latent: boş Dict/HS takeLast çöküyordu)
  while(valid)'a çevrildi. Kardes taramada Union/UnionBy aynı desen → D
  işine borç (kapsam sürünmesi yok).

## E-2 KAPANDI (26.10, commit `5abc4eb`) — F.22 KAPALI

- Kapı: analyse 0 + flow 22/22 + 1187 test / 157 823 assertion.
- A/B (Win n=100k medyan 5; `e2_base` worktree 5cc086d + prepend-autoloader
  kanıtı — junction/vendor tuzağı changelog'da): AL foreach 10,5→3,3 (3,2x);
  AL asEnum sum 9,4→5,4 (1,7x); LL foreach 20k 2,4→1,0 (2,4x); LL reversed
  2,3→0,8 (2,8x). reverse/takeLast zincirlerinde ReversedCopy/Seekable hızlı
  yol kaybı BİLİNÇLİ (davranış doğru, hız duser — kullanıcının arayış
  gerekçesi).
- Test: ArrayListTest 3 göç + 9 kilit; LinkedListTest 1 göç + 6 kilit
  (detay changelog 26.10).
- DECISIONS: 2.21 + 4.12 uygulama notları 26.10 eklendi (yüzey envanteri
  gerçeği; ReversedCopy gözardı kaydı). Yedek: DECISIONS.md.bak-2026-10-26-e2.
- Worktree envanteri: `m6b_old` + `f21_base` duruyor; `e2_base` ölçüm
  sonrası silindi.
