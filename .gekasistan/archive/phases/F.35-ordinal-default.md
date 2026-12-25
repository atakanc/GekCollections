# F.35 — Varsayilan siralayici: invariant() -> ordinal() (KAPANDI)

**Durum: KAPANDI (kullanici karari 23.12.2026; uygulamasi 24.12.2026).**

## Karar

Kutuphanenin varsayilan siralamasi `Comparer::invariant()` (ICU root
collation) yerine `Comparer::ordinal()` (bayt sirasi) oldu. `BREAKING:`
commit'i ile birlikte `new SortedSet/SortedDictionary/PriorityQueue`,
`orderBy`, `max`/`min` ve `Comparer::Default()` artik intl'siz calisir.

## Gerekce (kaynak: Comparer::ordinal() docblock'u)

- PHP'de .NET'teki gibi her zaman mevcut, her zaman ayni olan bir
  culture katmani YOKTUR: ICU opsiyonel bir eklentidir ve root ('und')
  collation'i bile baglanan ICU surumune gore degisir.
- Bayt sirasi paketin kuruldugu HER runtime'ta ayni davranan tek
  karsilastirmedir; "durmeculuk" (honest) varsayilan budur.
- Culture-aware siralama culture()/invariant() ile tamamen kullanilabilir
  kalir; intl'siz makinede `NotSupportedException` firlatir (F.30 ilkesi —
  sessiz fallback yok).

## Yan faydalar (olculdu, 24.12.2026)

- `new SortedSet/SortedDictionary/PriorityQueue`, `orderBy`, `max`/`min`,
  `Comparer::Default()` intl'siz makinede calisir (9/9 olcum).
- ICU yuzeyi 5/5 temiz `NotSupportedException` verir.

## Single-origin kaydi

- Kararin gerekcesi kodda: `src/Comparer.php` — `ordinal()` ve
  `Default()` docblock'lari (kullanici karari 23.12.2026 alintisiyla).
- Kurallar: `CONVENTIONS.md` "Kod yazarken" bolumu (ctor karsilastirici
  kurali) ve `session_handover.md` "Kalici kararlar" bolumu.
- tests/'teki F.35 atiflari (17 kez) bu dosyaya baglanir.

## Iliskili fazlar

- F.30 (ext-intl opsiyonel): culture-aware yuzey intl ister, ordinal
  istemez — F.35 bu siniri varsayilanin sectigi noktada kullanir.
- F.34 (CollectionType/PriorityQueue): PQ'nin dar sozlesmesi.
