# GEKASISTAN DOKUMANTASYON REHBERI (LLM ICIN)

Bu dosya bir INDEKS. Icerik tasimaz — hangi bilginin hangi dosyada oldugunu
soyler. Tek sayfa kalmali; buyurse bolumlerden birini archive'a tasir.

Yapi: 23-24.12.2026 gecesinde yeniden kuruldu. Eski uc dosya (DECISIONS,
ERRORS, DEVELOPMENT_GUIDELINES) + phases/ + changelog/ `.gekasistan/archive/`
altina tasindi; canli calisma yuzeyi CONVENTIONS + PITFALLS'a indi.

---

## 1. CANLI DOSYALAR — her oturum basinda bunlar

- `session_handover.md` — **SU AN NEREDEYIZ + SIRADAKI IS.** Tek is listesi
  buradadir. 120 satir tavanı. Her oturumun ILK ve tek zorunlu okumasi.
  Sayi/yol/hash KOPYALANMAZ; ureten komut yazilir (git log --oneline -3).
- `CONVENTIONS.md` — **NASIL CALISILIR.** Tek calisma kurali kaynagi:
  iki temel kural (kullanici-onayi iddiasi yasak, numarali atif yasak),
  dort kapi, kanit disiplini, dosya duzenleme, test kaliblari, commit
  disiplini. Kod yazmadan once §1'i okumak yeterli; geri kalanini aramayla.
- `PITFALLS.md` — **NELERE CARTTIK.** Baslina bakilmaz; anahtar kelimeyle
  ARANIR (regex, EOL, PowerShell, Docker, benchmark, phpstan...). Append-
  degildir: bayatlayan madde duzeltilir veya silinir. Her madde ya
  "tarih + olcum" tasir ya "devir etiketi" (olcumlenmedi, calismadan once
  olcu) tasir.
- `project_structure.md` — **NASIL KURULU.** Statik mimari: arayuz agaci,
  motor secimleri, config'ler, kapı komutlari. Yalniz yapisal kod
  degisikliginde guncellenir.

## 2. ARSIV — `archive/` — okunur ama CANLI DEGILDIR

- `archive/DECISIONS.md` — eski karar defteri (2082 satir). Son 6 maddesi
  canliyken eskisi bayat; karar celiskisinde CONVENTIONS'in iki temel kurali
  precede eder.
- `archive/ERRORS.md` — eski hata defteri (1432 satir). CANLI dersler
  PITFALLS'a suzuldu; kalanlari tarih kanitidir.
- `archive/DEVELOPMENT_GUIDELINES.md` — eski yonu; CONVENTIONS yerini aldı.
- `archive/phases/F.<num>-<ad>.md` — faz gunlukleri. Kararin dogdugu yer:
  tartisma, benchmark, alternatifler. Silinmiyor, tasindi — repoyu klonlayan
  gorur, kod comment'lerindeki F.<num> atiflari buna baglanir.
- `archive/changelog/YYYY-MM-DD.md` — gunluk oturum kaydi. YENI gunun
  dosyasi da buraya yazilir (yapi boyle kuruldu; taze changelog/ yok).

## 3. ISINE GORE YONLENDIRME

- **Yeni oturum actim** -> `session_handover.md` (tamami) +
  `git log --oneline -3` + dort kapiyi kos.
- **Kod yazacagim / metot ekleyecegim** -> `CONVENTIONS.md` (tamami,
  160 satir) + `project_structure.md` ilgili arayuz satiri.
- **Bir davranisin nedenini soruyorum** -> once kodun kendisi +
  `project_structure.md`; gerekce sorusu derinlesirse `archive/phases/`
  ilgili faz dosyasi. Numarali karar atifi KULLANILMAZ (CONVENTIONS kural 2).
- **Bir tuzağa carptim / komut beklenmedik davrandi** -> `PITFALLS.md`'de
  anahtar kelime ara. Bulamazsan isini bitir, dersi madde olarak ekle
  (dogrulama tarihi + olcum ile).
- **Test yaziyorum** -> `CONVENTIONS.md` "Test yazim kaliblari" bolumu.
- **Commit atacagim** -> `CONVENTIONS.md` "Commit disiplini" (ASCII mesaj,
  dort kapi yesil olmadan commit YOK).
- **Faz kapatacagim** -> `archive/phases/F.<num>` Durum: satiri +
  `archive/changelog/YYYY-MM-DD.md` + `session_handover.md`.

## 4. OKUMA PROTOkOLU

Basindan: `session_handover.md` (her oturum), `CONVENTIONS.md` (kod
yazmadan once). Aramayla: `PITFALLS.md`, `project_structure.md`,
`archive/*`. Arsivi basindan okumak neredeyse her zaman yanlistir —
toplam ~4000 satir; ilgili maddeyi bul.

## 5. BU KLASORUN REPO DURUMU

`.gekasistan/` gitignore'da DEGIS; repoda, ama `.gitattributes` icindeki
`/.gekasistan/ export-ignore` sayesinde Composer dist/Packagist dagitimina
girmez: gelistirici klonunda var, kullanici paketinde yok. Kok `README.md`
ise dagitima girer — numarali atif icermez (24.12.2026 temizlendi).
