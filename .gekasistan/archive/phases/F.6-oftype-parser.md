# F.6 — OfType tip-ifadesi parser'i (eval'siz) (KAPANDI)

**Durum: KAPANDI (2026; uygulamasi src/'de, testleri tests/Enumerables/
IteratorUnitTest.php).**

## Karar

`ofType`/`cast` ailesinin tip-ifadesi sozdizimi ("int|float", "?int",
"Countable&object") `eval` KULLANILMADAN recursive-descent parser ile
cosulur. Parser tek kaynak: `src/Enumerables/TypeExpressionParser.php`.

## Gramer (kaynak: TypeExpressionParser docblock'u)

    union        = intersection ('|' intersection)*
    intersection = primary ('&' primary)*
    primary      = '(' union ')' | leaf

- leaf'ler: skaler anahtar kelimeler + class/interface/enum adlari
  (instanceof kontrolu).
- "&" (kesim) "|" (birlesim) uzerinden baskin; "?" nullable sozdusumu.

## Neden eval yok

- eval, kullanici girdisinin kod calistirma zincirine ulastigi tek yerdir
  (guvenlik). Parser closure agaci kurar: derlenen ifade bir
  `Closure(mixed): bool` kontroludur, calistirilan kod degildir.
- `cast` (strict mode) ayni grameri kullanir — tek kaynak, splay yok.

## Tarihce

- OfTypeIterator eski OuterIterator tabanli surumunde parser gomuluydu;
  factory modeline gocte paylasimli parser'a tasindi (tek kaynak).

## Iliskili

- **F.5d** (`F.5-release-prep.md` icindeki bolum): eval'li `handleType`
 'in recursive-descent parser'a cevrilmesi — bu fazin kaynagi oradadir.
  F.5d "KAPALI (commit 21c3f6b)" durumundadir; F.6 etiketi tests/'teki
  atimlarin bu dosyaya baglanmasi icin acildi, icerik F.5d ile aynidir.
- F.30/F.35: culture-aware yuzey intl ister; ofType parser'i intl
  TALEP ETMEZ — ordinal tip kontrolu her runtime'ta calisir.
