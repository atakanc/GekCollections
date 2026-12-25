# F.19 — SPL mirasi birakildi: composition + Spl/ silme (KAPANDI)

**Durum: KAPANDI (F.19-0 `a240078` 18.10.2026; F.19-1/2 ayni hafta).**

## Karar

"SPL'ye bulasmamak" degil, "SPL'i MIRAS ALMAMAK." src/'de SPL siniflarindan
miras alan HICBIR sinif kalmadi (F.19-0/1/2 sonrasi olculdu).

## Uygulama adimlari

- **F.19-0**: `Gek\Collections\Spl\*` sarmalayici ailesi tamamen
  kaldirildi (8 sinif: DoublyLinkedList, FixedArray, MaxHeap, MinHeap,
  ObjectStorage, PriorityQueue, Queue, Stack). Gerekce: SPL siniflari
  CollectionInterface veya karsilastirma sozlesmesi tasimiyor; tek
  katkiları `asEnumerable()` koprusuydu. Ham SPL nesnesini sorgulamak
  icin `Enumerable::wrap($splObject)`; kendi tipini kutuphaneye
  sokmak icin `AsEnumerableInterface` uygula.
- **F.19-1**: ObjectStorageSet composition'a gecti (id-array'i CAL-
  TIRMADI — "id-array remove'da C'den yavas olur" uyari kismi hakli
  cikti, madde 2.19/F.20 ile tip tamamen kaldirildi).
- **F.19-2**: Queue composition'a gecti — `extends SplQueue` yerine
  PHP array + head index (O(1) amortize dequeue, COMPACTION_MIN_HEAD).

## Ilke

Kompozisyon serbest, inheritance YASAK. Kalici ilke olarak
CONVENTIONS'a islenmedi (arsiv DECISIONS 1.6'da yasiyor); yeni bir
sinif yazilirken SPL'e miras almama kurali buradan okunur.

## tests/'teki atiflar

- QueueTest.php:2 (F.19-2 sinif composition'a gecti — extends SplQueue
  yorumu + F.19-2 bolum basligi)
- ToArrayContractTest.php (F.19-2'den beri CollectionInterface)
- EnumerableConstructionTest.php (F.19-0 Spl ailesi kaldirildi)

## Iliskili

- F.16 (containsItem kaldirildi), F.20 (tip kaldirma), F.21 (koleksiyon
  denetimi), F.34 (CollectionType/PriorityQueue).
