# PTT News: Vodič kroz višejezični sadržaj u XOOPS-u 2.8.0

## Dio 1 — Kako XOOPS 2.8.0 upravlja s više jezika

XOOPS oduvijek razdvaja *jezik korisničkog sučelja* od *sadržaja*. Razumijevanje
ove razlike je ključ za sve ostalo u ovom vodiču.

### 1.1 Dvije različite vrste "jezika" u XOOPS-u

XOOPS 2.8.0 zapravo radi s jezikom na dva nezavisna sloja:

1. **Jezički paketi sučelja (UI)** — statični, na datotekama zasnovani prijevodi
   oznaka, dugmadi i sistemskih poruka. Nalaze se u `language/<kod>/` unutar
   XOOPS jezgre i unutar svakog modula, kao obične PHP datoteke pune
   `define('_NEKI_KLJUC', 'Neki tekst');` konstanti. Jezik sučelja posjetioca
   bira se jednom (konfiguracijom sajta, postavkom preglednika/sesije posjetioca,
   ili parametrom upita `language`) i svaka `_NEKI_KLJUC` konstanta koja se
   koristi bilo gdje na stranici razrješava se iz tog jednog paketa. To je ono
   što većina ljudi misli pod "prevođenjem XOOPS-a" i to je ono što pružaju
   moduli poput `admin.php`, `main.php` i `modinfo.php`.

2. **Jezici sadržaja** — jezik(ci) na kojima je napisan komad *podataka* (članak,
   kategorija, opis proizvoda). Ovo nema nikakve veze s tim koji je UI jezički
   paket instaliran. Posjetilac koji govori njemački može pregledavati sajt čije
   je sučelje na engleskom, dok čita članak koji postoji samo na francuskom i
   njemačkom. XOOPS 2.8.0 ne rješava ovaj problem na nivou jezgre — to je briga
   svakog modula pojedinačno, i to je upravo problem koji rješava obrazac
   **Parallel Translation Tables (PTT)**.

Miješanje ova dva pojma je najčešća greška pri dodavanju "višejezične podrške"
modulu: instaliranje poljskog UI jezičkog paketa **ne** daje modulu mogućnost
da pohrani poljsku verziju novinskog članka. Za to je potreban PTT.

### 1.2 Tradicionalni (naslijeđeni) pristup: xLanguage zagradne oznake

Prije PTT-a, mnogi XOOPS moduli su pohranjivali višejezični sadržaj tako što su
spajali svaki jezik u jedno tekstualno polje koristeći zagradne oznake, na
primjer:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Prilikom prikaza, pomoćna klasa (xLanguage) je skenirala string, pronalazila
blok koji odgovara trenutnom UI jeziku, i prikazivala samo taj blok. Ovo radi,
ali ima stvarne troškove: svaki red raste sa svakim dodatim jezikom, nema
načina da se zna koji su jezici zaista prisutni bez raščlanjivanja cijelog
stringa, indeksiranje baze podataka i pretraga punog teksta na jednom jeziku
su nemogući, a dodavanje potpuno novog jezika znači uređivanje svakog
postojećeg reda umjesto jednostavnog umetanja novih. `Xmf\Ptt\XLanguageParser`
postoji upravo zato da čita ovaj naslijeđeni format zagradnih oznaka kako bi se
moglo migrirati dalje od njega.

### 1.3 Moderni pristup: Parallel Translation Tables (PTT)

PTT dijeli svaku prevodivu *stvar* na dvije tabele:

- **Osnovna tabela** koja sadrži sve što je jezički neutralno: numerički ID,
  slug/URL ključ, vremenske oznake, status objave, i strane ključeve prema
  drugim osnovnim tabelama. Postoji tačno jedan osnovni red po "stvari", bez
  obzira na koliko je jezika prevedena.
- **Tabela prijevoda** koja sadrži sve što *jeste* jezički specifično: naslov,
  sažetak, sadržaj, SEO naslov/opis. Postoji jedan red prijevoda po paru
  (osnovni red, jezik) — onoliko redova koliko imate prijevoda, ni jedan više.

Ove dvije tabele su povezane preko ID-a osnovnog reda plus kolone `locale`, a
`UNIQUE KEY` preko `(base_id, locale)` garantuje da nikada ne možete slučajno
pohraniti dva konkurentska prijevoda za isti jezik. Dodavanje 33. jezika modulu
izgrađenom na ovaj način ne košta nikakve promjene šeme niti promjene
postojećih redova — jednostavno su to novi redovi prijevoda.

Prilikom čitanja, **lanac zamjena (fallback chain)** odlučuje koji će red
prijevoda zaista biti prikazan posjetiocu: prvo se pokušava tačan jezik koji je
posjetilac tražio; ako ne postoji, pokušava se osnovni jezik tog jezika
(npr. `de` za zahtjev `de_AT`); ako to i dalje ne postoji, prelazi se na
podrazumijevani jezik konfigurisan za modul, zatim na podrazumijevani jezik
sajta, i konačno na fiksno rješenje (`en_US`). Posjetilac uvijek vidi *nešto*
smisleno umjesto praznog polja, a urednici nikada nisu prisiljeni da prevedu
sve na svaki jezik prije objavljivanja.

## Dio 2 — Modul PTT News: Arhitektura i ponašanje u radu

`pttnews` je stvarna referentna implementacija PTT-a za XOOPS 2.8.0 — mali
modul za vijesti (kategorije i članci) izgrađen posebno da demonstrira obrazac
od početka do kraja, uz minimalni modul `pttdemo`.

### 2.1 Šema baze podataka

`pttnews` definiše pet tabela (vidjeti `sql/mysql.sql`):

| Tabela                  | Uloga                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Osnovna tabela za kategorije: `category_id`, `slug`, vremenske oznake |
| `pttnews_category_tr`   | Prijevodi kategorija: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Osnovna tabela za članke: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, vremenske oznake |
| `pttnews_article_tr`    | Prijevodi članaka: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Modulov vlastiti **registar jezika sadržaja** (vidjeti niže)  |

Obje tabele prijevoda nose `UNIQUE KEY (parent_id, locale)`, tačno kako je
opisano u Dijelu 1.3, i obje koriste kolonu `locale` proširenu na
`VARCHAR(35)` kako bi mogla sadržati pune BCP-47 oznake poput `pt_BR` ili
`zh_Hant`, ne samo dvoslovne kodove.

### 2.2 Registar jezika sadržaja (`pttnews_locale`)

Ovo je dio koji ide iznad minimalnog PTT obrasca, i to je srž toga kako
`pttnews` upravlja time *koji* jezici sadržaja postoje. Umjesto da tvrdo
kodira listu jezika, `pttnews` čuva vlastitu registarsku tabelu: `locale_id`,
`tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Ovaj registar je namjerno nezavisan od toga koji su XOOPS UI jezički paketi
instalirani. Administrator sajta može omogućiti "bugarski" jezik sadržaja za
članke čak i ako nijedan bugarski UI jezički paket za sam `pttnews` nije
instaliran — posjetioci bi čitali tijela bugarskih članaka unutar engleskog
(ili bilo kojeg drugog) admin/UI okvira. `ContentLocaleRepository::all()`
unakrsno provjerava instalirane UI pakete (putem
`InstalledLanguagePackDiscovery`, uz povratak na skeniranje
`language/*/global.php` ako ta usluga nije dostupna) isključivo da bi označila
svaki red sa `ui_pack_available`, kao napomenu urednicima — nikada kao
ograničenje na to koji su jezici sadržaja dozvoljeni.

`ContentLocaleService` je mjesto gdje žive pravila registra:

- **`select()`** bira jedan najbolji jezik za prikaz upravo sada, pokušavajući
  redom: traženu oznaku, osnovni jezik tražene oznake, konfigurisani
  podrazumijevani jezik modula, podrazumijevani jezik sajta, i na kraju
  fiksni `en_US`.
- **`chain()`** gradi *cijelu* uređenu listu zamjena umjesto jednog pobjednika
  — koristi se svugdje gdje sučelje treba isprobati nekoliko redova prijevoda
  redom (na primjer, prilikom prikaza liste gdje svaki članak može imati
  drugačiji stvarno dostupan jezik).
- **`assertNoFallbackCycles()`** prolazi kroz lanac `fallback_tag` svakog reda
  u trenutku izgradnje i baca grešku ako se dva jezika međusobno zamjenjuju,
  sprječavajući beskonačnu petlju da ikada dosegne sloj prikaza.
- **`editorState()`** izračunava tačno koje redove jezika obrazac za
  uređivanje treba prikazati: svaki jezik koji već ima pohranjen prijevod,
  plus svaki jezik koji administrator trenutno dodaje, dok i dalje omogućava
  da se prethodno korišten jezik uređuje čak i nakon što ga administrator
  onemogući ili ukloni iz registra (`editorRows()` sintetiše zamjenski,
  `is_removed`-označen red za osirotele prijevode kako urednici nikada ne bi
  izgubili pristup sadržaju koji je tehnički "nevidljiv" za nova uređivanja).

`ContentLocaleContext::fromRequest()` je jedina ulazna tačka koju koristi
većina stranica na frontendu: učitava registar, razrješava podrazumijevani
jezik modula i sajta, čita eventualni `locale` parametar upita, i vraća jedan
nepromjenjiv objekat koji nosi razriješenu oznaku jezika plus pomoćnik
`links()` koji proizvodi spreman prekidač jezika za prikaz (jedna veza po
omogućenom jeziku, ispravno označena sa `active`, sa `direction` već
razriješenim putem `Xmf\I18n\Direction` za jezike koji se pišu zdesna nalijevo
poput arapskog, hebrejskog i perzijskog).

### 2.3 Čitanje prevedenog sadržaja

`Repository\NewsRepository` je mjesto gdje se osnovni redovi spajaju sa
redovima prijevoda. Tipične metode čitanja prihvataju traženi jezik,
razrješavaju ga putem `ContentLocaleService`, i rade `LEFT JOIN` tabele
prijevoda na `(id, locale)`, prelazeći na sljedeći jezik u lancu kada tačan
spoj ne proizvede red — ista logika zamjene opisana u Dijelu 1.3, primijenjena
konkretno na `pttnews_article_tr` i `pttnews_category_tr`.

`ContentPresenter` zatim uzima sirovi spojeni red i pretvara ga u nešto što
šablon može direktno koristiti: gradi URL-ove članka/kategorije (čuvajući
razriješeni `locale` kao parametar upita kako bi posjetilac koji je izričito
odabrao jezik nastavio pregledavati u njemu), postavlja `html_locale` (oznaka
jezika sa donjim crtama pretvorenim u crtice, kako to zahtijeva HTML atribut
`lang`), razrješava `direction` teksta za atribut `dir="ltr|rtl"` šablona,
čisti tijelo članka putem XOOPS-ovog `MyTextSanitizer` i
`HtmlSanitizer::purify()`, i formatira vremensku oznaku objave.

`ArticleCoverageMatrix` gradi podatke iza admin panela "pokrivenost prijevoda":
za svaki članak i svaki registrovani jezik, izvještava da li red prijevoda
zaista postoji, i proizvodi spreman URL za uređivanje te specifične ćelije
članak/jezik — konkretna implementacija admin obrasca "Matrica prijevoda"
(jedan red po elementu sadržaja, jedna kolona po jeziku).

### 2.4 Uređivanje prevedenog sadržaja

`Form\ArticleForm`, `Form\CategoryForm` i `Form\LocaleFieldset` grade admin
ekrane za uređivanje. Umjesto jednog ravnog obrasca, ekran za uređivanje
članka je osnovna polja (slug, kategorija, status/datum objave) plus
ponavljajući blok **skupa polja za jezik** — jedan blok po jeziku trenutno u
igri za taj članak, proizveden od `ContentLocaleService::editorState()`.
Snimanje šalje jedno ažuriranje osnovne tabele plus jedno upsert po
podnesenom redu prijevoda (umetanje ako `(article_id, locale)` još ne
postoji, ažuriranje ako postoji — isti korak "upsert u tabelu prijevoda"
opisan generički u vodiču za migraciju PTT-a).

### 2.5 Instalacija, ažuriranje i primjer podataka

`SchemaManager` je vlasnik životnog ciklusa baze podataka modula. `ensure()`
se poziva i pri svježoj instalaciji i pri svakom ažuriranju modula: čita
`sql/mysql.sql`, poredi CREATE TABLE izjave sa `information_schema` da nađe
koje od pet tabela zaista nedostaju, i kreira samo njih — čineći ažuriranja
idempotentnim i bezopasnim za postojeće podatke. Kada se sama tabela
`pttnews_locale` kreira (svježa instalacija, ili ažuriranje sa verzije modula
prije registra), `ensure()` također sije pet ugrađenih podrazumijevanih
vrijednosti (engleski, njemački, arapski, francuski, španski) putem
`ContentLocaleRepository::seedDefaultsIfEmpty()`, i posebno poziva
`seedMissingStoredLocales()` kako bi osigurao da, ako redovi prijevoda već
postoje za jezik koji još nema unos u registru, taj jezik bude automatski
dodan u registar umjesto da tiho postane nedostupan urednicima.
`ensureLocaleWidth()` dodatno proširuje svaku užu naslijeđenu kolonu `locale`
koju pronađe na trenutni `VARCHAR(35)`, tako da starije instalacije mogu
sigurno primati BCP-47 oznake ubuduće.

`loadSamplesIfEmpty()` je akcija "Učitaj primjer sadržaja" prikazana na admin
kontrolnoj tabli (`_AM_PTTNEWS_SAMPLE_*` konstante u `admin.php`): učitava
malu fiksnu skupinu demo kategorija i članaka, prevedenih na pet ugrađenih
jezika, iz YAML fixture datoteka pod `testdata/` — ali samo ako su sve tabele
modula i dalje potpuno prazne, tako da nikada ne može prepisati stvarni
sadržaj.

## Dio 3 — Prilagođavanje vlastitog modula PTT arhitekturi

Na visokom nivou, prebacivanje postojećeg modula sa jednojezičnog (ili
naslijeđenog pristupa zagradnih oznaka) skladištenja na PTT ima šest koraka:

1. **Podijelite svoju šemu.** Za svaku tabelu koja trenutno miješa strukturne
   i prevodive kolone, kreirajte novu `<tabela>_tr` tabelu koja sadrži samo
   prevodive kolone plus `locale`, i dodajte `UNIQUE KEY (parent_id, locale)`
   (sa `FOREIGN KEY ... ON DELETE CASCADE` nazad ka osnovnoj tabeli, ako vaš
   mehanizam skladištenja to podržava). Ostavite preostale kolone osnovne
   tabele kao čistu strukturu: ID-ove, slug-ove, datume, statusne oznake,
   strane ključeve.
2. **Modelujte obje polovine u kodu.** Osnovna domenska klasa plus klasa
   prijevoda sa `setTranslation()`/`getTranslation(string $locale)`,
   oslikavajući `pttnews`-ovu podjelu osnova/`_tr`, sprječava da se ove dvije
   brige prelijevaju jedna u drugu.
3. **Dodajte repozitorijum prijevoda.** Jedna metoda za `upsert()` reda
   prijevoda (umetanje-ili-ažuriranje na jedinstvenom ključu
   `(parent_id, locale)`) i jedna za `findExact()` jednog reda — to je sve
   što je slojevi za perzistenciju potrebno za punu CRUD podršku prijevoda.
4. **Razriješite jezike na isti način kao `pttnews`.** Ili ponovo koristite
   `ContentLocaleService`/`ContentLocaleContext` direktno ako vaš modul može
   zavisiti od `pttnews`-a, ili replicirajte iste tri ideje u vlastitom
   modulu: mali registar omogućenih jezika sadržaja sa oznakama zamjene i
   težinama, par `select()`/`chain()` za razrješavanje jednog jezika naspram
   pune liste zamjena, i detekciju ciklusa na `fallback_tag`. U svakom
   slučaju, `Xmf\Ptt\LocaleFallback::chain()` je dostupan kao generički,
   modulu-nezavisan gradivni blok ako vam ne treba puna registarska tabela.
5. **Migrirajte naslijeđeni sadržaj jednom, pa ga zadržite kao sigurnosnu
   mrežu.** Ako vaš modul trenutno pohranjuje xLanguage sadržaj sa zagradnim
   oznakama, provedite ga kroz `Xmf\Ptt\XLanguageParser` u jednokratnoj
   migracijskoj skripti kako biste popunili novu tabelu prijevoda, ali
   zadržite staru kolonu na mjestu (samo za čitanje) barem jedno izdanje,
   vraćajući se na nju samo kada još ne postoji red PTT prijevoda — nikada ne
   brišite naslijeđene podatke dok niste sigurni da je svaki red migriran.
6. **Ažurirajte svoje admin sučelje na kraju.** Dodajte pregled u stilu
   "Matrice prijevoda" (jedan red po stavci, jedna kolona po jeziku, po uzoru
   na `ArticleCoverageMatrix`) i ponavljajući blok skupa polja za jezik na
   svakom obrascu za uređivanje (po uzoru na `Form\LocaleFieldset`) kako bi
   urednici mogli vidjeti pokrivenost na prvi pogled i dodati nedostajući
   prijevod bez traganja za njim.

Modul `pttdemo` je minimalni skelet koji pokazuje korake 1–4 izolovano, sa
gotovo bez ikakve druge logike koja bi odvraćala pažnju; `pttnews` (ovaj
modul) je realistična verzija sa kategorijama, člancima, admin kontrolnom
tablom, primjer podacima, i registrom jezika sadržaja izgrađenim na vrhu; a
vodič za programere (`docs/PTT_Migration_Guide.md`) plus vodič za prevodioce
(`docs/Translators_Guide.md`) koji dolaze unutar ovog modula pokrivaju isto
tlo iz perspektive programera, odnosno prevodioca. Čitanje sve tri zajedno je
najbrži put ka prilagođavanju pravog modula.
