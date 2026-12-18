# F.34 — CollectionType'a PriorityQueue case'i

Durum: AÇIK (18.12.2026 açıldı — kullanıcı kararı: ayrı faz). Kaynak: DECISIONS
2.17 (terminal dönüş yüzeyi) + 1.9 (PQ-K1..K8) + F.28 kapanış eksiği.

## Sorun

`CollectionType` backed enum 10 case taşıyor: ArrayList, LinkedList, Stack,
Queue, HashSet, OrderedSet, SortedSet, Dictionary, OrderedDictionary,
SortedDictionary. `PriorityQueue` case DEĞİL.

Sonuç: F.28 ile kütüphaneye giren bir tip, F.25'te kurulan terminal dönüş
yüzeyinin dışında. `$enum->toCollection(CollectionType::???)` ile PQ üretilemiyor
— kullanıcının geçiş yolu `new PriorityQueue($enum)`.

Bu bir tutarsızlık, bir bug değil: F.28 kapanışında 2.17 güncellenmemiş.

## Fazın asıl işi: iki teknik karar

1. **Dönüş tipi.** `toCollection()` imzası `CollectionInterface` döndürüyor.
   PQ `CollectionInterface`'i bilinçli olarak UYGULAMIYOR (PQ-K2 — .NET
   paritesi: orada da `ICollection`/`IEnumerable` değil; `add(mixed)` öncelik
   kuyruğunda tanımsız). Yani `CollectionType::PriorityQueue` eklenirse
   `toCollection`'ın dönüş sözleşmesi ya `CollectionInterface|PriorityQueue`
   olacak ya da conditional `@return` dışında bir kapı gerekecek.
2. **`$options` sözleşmesi.** 2.17'nin options anahtarları tipe göre beyan
   ediliyor. PQ için anlamlı options ne? Kapasite yok (2.26 capacity'yi
   kaldırdı), comparer ctor'da (PQ-K1) — `toCollection` comparer taşıyamıyor.
   Options'ı boş küme ilan etmek de bir karar.

## Emsal

`PriorityQueue` arayüz hiyerarşisinde `CollectionInterface` dışı olan tek tip.
Kütüphanede "CollectionInterface uygulamayan ama CollectionType'ta olan" bir
case, enum'un kendi sözleşmesini zayıflatır: enum adı "collection türü".

Üç seçenek: (a) case ekle + dönüş tipini genişlet, (b) case ekle + PQ'yu özel
dal olarak belge, (c) case EKLEME ve 2.17'ye "PQ kapsam dışı" kararını yaz.
(c) de geçerli bir yanıttır — önemli olan sessiz kalmamak.

## Kapı

Üçlü kapı + intl'siz phpunit: PQ'nun varsayılan comparer'ı ICU invariant
(F.30 yüzey haritası), yani `toCollection(PQ)` intl'siz ortamda
`NotSupportedException` üretirse bu davranış dokümante edilmeli.

## Kural

Kod yazmadan önce DECISIONS 2.17 ve 1.9 okunur; karar değişirse 2.17'ye REVİZYON
notu düşülür (madde kartı tavanı: 15 satır, fazlası bu dosyada kalır).
