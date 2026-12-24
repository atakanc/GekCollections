# F.20 — Tip kaldırma: FixedArrayList + ObjectStorageSet + toSplFixedArray

**Durum: KAPALI** (2026-10-21, commit `7f4c3f5` — DECISIONS 2.19 KESİN;
probe + silme + test göçü + README + üçlü kapı tamam; kararname DONDU).

**Tema (kullanıcı, 21.10.2026):** Faz 2c "SPL arınma" (madde 2.18, donustur
planı) İPTAL — iki tip tamamen kaldırılıyor. Kullanıcı gerekçesi: FAL bellek
hariç bir şey katmıyordu ve kaydırma performansı felçti; OSS'nin tek
avantajı SPL C hızıydı, oysa HashSet'in varsayılan eşitliği zaten
`spl_object_id` + `===` ile identity çalışıyor — "sadece object tutan bir
HashSet" aynı işi görüyor.

## Kapsam

1. `src/FixedArrayList.php` SİLİNİR → yerine ArrayList.
2. `src/ObjectStorageSet.php` SİLİNİR → yerine HashSet<object>
   (varsayılan EC identity) veya OrderedSet<object> (sıra garantisi).
3. `LinkedList::toSplFixedArray()` + `Enumerable::toSplFixedArray()` KALKAR
   (SPL tipini dışa veren son iki kapı; 2.17 to* yüzeyinin öncü adımı).
4. `CollectionHelper::floatLeft/floatRight` silinir (tek tüketici FAL);
   `binarySearch`/`sentinelLinearSearch` imzalarından `SplFixedArray`
   union üyeleri çıkar.
5. Test göçü: OSS identity sözleşme testleri → HashSetTest "object
   identity" bölümü; FixedArrayListTest + UtilsTest float testleri +
   toSplFixedArray testleri silinir; EquatableComparerTest "Madde 6
   istisnası" testi kalkar.
6. Doküman: README tip/karmaşıklık tabloları, CollectionInterface
   docblock'ları, project_structure.md.

## Probe kanıtları (21.10, Win WAMP 8.5.11, n=100k, warmup + medyan 5,
anti-DCE checksum, bellek ayrı süreç — kural 34; kural 34b: karar aynı
platformdaki göreli orana göredir)

Kaynak: workspace/f20_probe.php (+ f20_probe_out.txt),
workspace/f20_micro.php (+ f20_micro_out.txt).

### A — ObjectStorageSet vs HashSet<object> (plain stdClass)

| İş (medyan) | OSS | HashSet | Oran |
|---|---|---|---|
| add x100k | 5,27 ms (53 ns/op) | 18,63 ms (186 ns/op) | OSS 3,5× hızlı |
| contains x100k (hit) | 5,77 ms (58 ns/op) | 19,80 ms (198 ns/op) | OSS 3,4× hızlı |
| remove x100k (build dahil) | **3255 ms (32,6 µs/op)** | 19,50 ms (195 ns/op) | **HashSet 167× hızlı** |
| intersectWith 100k∩150k | **822 ms (8,2 µs/op)** | 38,27 ms (383 ns/op) | **HashSet 21× hızlı** |
| bellek (100k obje) | 69,3 B/öge | 43,3 B/öge | HashSet 1,6× küçük |

Mikro-probe (yavaşlığın kaynağı bizim sarmalayıcı mı, SPL mi?):
saf `SplObjectStorage` offsetSet 28 ns/op, offsetExists 22 ns/op,
offsetUnset **31,8 µs/op** — yavaşlık SPL'İN KENDİSİNDE (hash table +
doubly-linked list; her unset = liste koparma + bucket repoint, cache-miss
ağır). Karşılaştırma: id-array unset 33 ns/op. Yani OSS'nin remove/
intersect felci taşınarak düzeltilemez; kaldırmada karar doğrulandı.

**Kanal analizi (dürüst beyan):** OSS yalnızca add/contains'de üstün
(~3,4×; mutlak karşılık 186-198 ns/op — hâlâ çok hızlı). remove/
intersect'te felç + bellek 1,6× büyük. HashSet<object> her senaryoda
dengeli → "bilinçli performans bedeli" yalnızca add/contains kanalında.

### B — FixedArrayList vs ArrayList (kaydırma ağırlıklı, n=20k, 500 op)

| İş (medyan) | FAL | ArrayList | Oran |
|---|---|---|---|
| append x100k | 7,83 ms | 4,16 ms | AL 1,9× hızlı |
| insert(0) x500 @20k | 613,7 ms (1,23 ms/op) | 17,62 ms (35 µs/op) | **AL 34,8× hızlı** |
| insert(n/2) x500 @20k | 461,9 ms | 17,37 ms | **AL 26,6× hızlı** |
| removeAt(0) x500 @20k | 304,4 ms | 15,90 ms | **AL 19,1× hızlı** |
| bellek (100k int) | 16,6 B/öge | 45,4 B/öge | FAL 2,7× küçük |

FAL'in tek üstünlüğü bellek; kullanıcı kararı: "sabit kapasite bir
davranış değil, implementasyon detayı; 2,7× bellek için 19-35× kaydırma
cezası kabul edilemez."

### C — == dürüstlüğü (DECISIONS 4.10)

- `FixedArrayList([1,2]) == FixedArrayList([3,4])` → **TRUE (canlı bug;
  SplFixedArray internal storage property-karşılaştırmaya girmez — 20.10
  spl_probe + 21.10 f20_probe iki kez doğruladı)**
- `ArrayList([1,2]) == ArrayList([3,4])` → false (doğru)
- OSS ve HashSet (farklı objeler) → false (doğru; OSS'de tuzak yok çünkü
  SplObjectStorage property karşılaştırmasına giriyor — tek state SPL
  olan FAL tuzağından farklı)

## Kararlar

- D-A: Her iki tip + iki toSplFixedArray + floatLeft/floatRight KALKAR.
  "Kaldır = dolgu yok" kültürü; dal (branch) değil silme.
- D-B: Test göçü — OSS'nin identity sözleşmesi HashSetTest'te yaşamaya
  devam eder (çift ekleme, contains/remove identity, set operasyonları
  object'lerle). FAL sözleşmesi zaten ArrayListTest'te (ListInterface).
- D-C: src'de SPL: storage SIFIR VE ÜRETİM SIFIR (1.6 fiilen pekişti).
  Kalan tek SPL teması: Queue benchmark referansı (yorumda, koda değil).

## İş planı

1. TAMAM Probe (bu dosya, A/B/C tabloları).
2. TAMAM DECISIONS: 1.5 REVİZE, 1.7 GECERSIZ, 2.18 İPTAL, 2.19 KESİN.
3. TAMAM Silme: 2 sınıf + floatLeft/floatRight + imza union'ları +
   2 toSplFixedArray + CollectionInterface docblock istisnaları.
4. TAMAM Test göçü + silmeleri.
5. TAMAM README + project_structure.md (structure'da iki tipe referans
   yoktu — değişiklik gerekmedi).
6. TAMAM Üçlü kapı → tek commit `7f4c3f5` (analyse 0 + flow 22/22 +
   788 test / 151 247 assertion).
7. TAMAM changelog (2026-10-21 2. oturum) + handover (Faz 2 sırası: 2c
   kalkar, 2d EC portu başa geçer) + bu dosyaya KAPALI.
