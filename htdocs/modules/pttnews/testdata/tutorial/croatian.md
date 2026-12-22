# PTT News: Vodič kroz višejezični sadržaj u XOOPS-u 2.8.0

## Dio 1 — Kako XOOPS 2.8.0 upravlja s više jezika

XOOPS oduvijek razdvaja *jezik sučelja* od *sadržaja*. Razumijevanje ove
razlike ključno je za sve ostalo u ovom vodiču.

### 1.1 Dvije različite vrste "jezika" u XOOPS-u

XOOPS 2.8.0 zapravo se bavi jezikom na dvije neovisne razine:

1. **Jezični paketi sučelja (UI)** — statični prijevodi oznaka, gumbi i
   sistemskih poruka temeljeni na datotekama. Nalaze se u `language/<kod>/`
   unutar XOOPS jezgre i unutar svakog modula, kao obične PHP datoteke pune
   konstanti `define('_NEKI_KLJUC', 'Neki tekst');`. Jezik sučelja
   posjetitelja bira se jednom (konfiguracijom stranice, postavkom
   preglednika/sesije posjetitelja, ili parametrom upita `language`) i svaka
   konstanta `_NEKI_KLJUC` korištena bilo gdje na stranici razrješava se iz
   tog jednog paketa. To je ono što većina ljudi podrazumijeva pod
   "prevođenjem XOOPS-a", i to je ono što pružaju moduli poput `admin.php`,
   `main.php` i `modinfo.php`.

2. **Jezici sadržaja** — jezik(ci) na kojima je napisan komad *podataka*
   (članak, kategorija, opis proizvoda). To nema nikakve veze s time koji je
   UI jezični paket instaliran. Posjetitelj koji govori njemački može
   pregledavati stranicu čije je sučelje na engleskom, dok čita članak koji
   postoji samo na francuskom i njemačkom. XOOPS 2.8.0 ne rješava taj problem
   na razini jezgre — to je briga svakog modula pojedinačno, i to je upravo
   problem koji rješava obrazac **Parallel Translation Tables (PTT)**.

Miješanje ta dva pojma najčešća je pogreška pri dodavanju "višejezične
podrške" modulu: instaliranje poljskog UI jezičnog paketa **ne** daje modulu
mogućnost pohranjivanja poljske verzije novinskog članka. Za to je potreban
PTT.

### 1.2 Tradicionalni (naslijeđeni) pristup: xLanguage oznake u zagradama

Prije PTT-a, mnogi su XOOPS moduli pohranjivali višejezični sadržaj tako da
su spajali svaki jezik u jedno tekstualno polje koristeći oznake u
zagradama, na primjer:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Prilikom prikaza, pomoćna klasa (xLanguage) pretraživala je niz znakova,
pronalazila blok koji odgovara trenutnom jeziku sučelja, i prikazivala samo
taj blok. To funkcionira, ali ima stvarne troškove: svaki redak raste sa
svakim dodanim jezikom, nema načina saznati koji su jezici doista prisutni
bez raščlambe cijelog niza, indeksiranje baze podataka i pretraživanje
punog teksta na jednom jeziku nemogući su, a dodavanje potpuno novog jezika
znači uređivanje svakog postojećeg retka umjesto jednostavnog umetanja
novih. `Xmf\Ptt\XLanguageParser` postoji upravo zato da čita taj naslijeđeni
format oznaka u zagradama kako bi se s njega moglo migrirati.

### 1.3 Moderni pristup: Parallel Translation Tables (PTT)

PTT dijeli svaku prevodivu *stvar* na dvije tablice:

- **Osnovnu tablicu** koja sadrži sve što je jezično neutralno: numerički
  ID, slug/URL ključ, vremenske oznake, status objave, i strane ključeve
  prema drugim osnovnim tablicama. Postoji točno jedan osnovni redak po
  "stvari", bez obzira na koliko je jezika prevedena.
- **Tablicu prijevoda** koja sadrži sve što *jest* jezično specifično:
  naslov, sažetak, sadržaj, SEO naslov/opis. Postoji jedan redak prijevoda
  po paru (osnovni redak, jezik) — onoliko redaka koliko imate prijevoda, ni
  jedan više.

Te dvije tablice povezane su preko ID-a osnovnog retka plus stupca `locale`,
a `UNIQUE KEY` preko `(base_id, locale)` jamči da nikada ne možete slučajno
pohraniti dva konkurentska prijevoda za isti jezik. Dodavanje 33. jezika
modulu izgrađenom na ovaj način ne stoji nikakve promjene sheme niti
promjene postojećih redaka — jednostavno su to novi redci prijevoda.

Prilikom čitanja, **lanac zamjena (fallback chain)** odlučuje koji će redak
prijevoda doista biti prikazan posjetitelju: prvo se pokušava točan jezik
koji je posjetitelj tražio; ako ne postoji, pokušava se osnovni jezik tog
jezika (npr. `de` za zahtjev `de_AT`); ako to i dalje ne postoji, prelazi se
na zadani jezik konfiguriran za modul, zatim na zadani jezik stranice, i
naposljetku na fiksno rješenje (`en_US`). Posjetitelj uvijek vidi *nešto*
smisleno umjesto praznog polja, a urednici nikada nisu prisiljeni prevesti
sve na svaki jezik prije objave.

## Dio 2 — Modul PTT News: arhitektura i ponašanje tijekom rada

`pttnews` je stvarna referentna implementacija PTT-a za XOOPS 2.8.0 — mali
modul za vijesti (kategorije i članci) izgrađen posebno kako bi demonstrirao
obrazac od početka do kraja, uz minimalni modul `pttdemo`.

### 2.1 Shema baze podataka

`pttnews` definira pet tablica (vidi `sql/mysql.sql`):

| Tablica                 | Uloga                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Osnovna tablica za kategorije: `category_id`, `slug`, vremenske oznake |
| `pttnews_category_tr`   | Prijevodi kategorija: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Osnovna tablica za članke: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, vremenske oznake |
| `pttnews_article_tr`    | Prijevodi članaka: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Modulov vlastiti **registar jezika sadržaja** (vidi niže)  |

Obje tablice prijevoda imaju `UNIQUE KEY (parent_id, locale)`, točno kako je
opisano u Dijelu 1.3, i obje koriste stupac `locale` proširen na
`VARCHAR(35)` kako bi mogao sadržavati pune BCP-47 oznake poput `pt_BR` ili
`zh_Hant`, ne samo dvoslovne kodove.

### 2.2 Registar jezika sadržaja (`pttnews_locale`)

Ovo je dio koji nadilazi minimalni PTT obrazac, i srž je toga kako `pttnews`
upravlja time *koji* jezici sadržaja postoje. Umjesto tvrdog kodiranja
popisa jezika, `pttnews` čuva vlastitu registarsku tablicu: `locale_id`,
`tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Ovaj je registar namjerno neovisan o tome koji su XOOPS UI jezični paketi
instalirani. Administrator stranice može omogućiti "bugarski" jezik
sadržaja za članke čak i ako nijedan bugarski UI jezični paket za sam
`pttnews` nije instaliran — posjetitelji bi čitali tijela bugarskih članaka
unutar engleskog (ili bilo kojeg drugog) admin/UI okvira.
`ContentLocaleRepository::all()` unakrsno provjerava instalirane UI pakete
(putem `InstalledLanguagePackDiscovery`, uz povratak na skeniranje
`language/*/global.php` ako ta usluga nije dostupna) isključivo kako bi
označio svaki redak s `ui_pack_available`, kao napomenu urednicima — nikada
kao ograničenje na to koji su jezici sadržaja dopušteni.

`ContentLocaleService` mjesto je gdje žive pravila registra:

- **`select()`** bira jedan najbolji jezik za prikaz upravo sada, pokušavajući
  redom: traženu oznaku, osnovni jezik tražene oznake, konfigurirani zadani
  jezik modula, zadani jezik stranice, i naposljetku fiksni `en_US`.
- **`chain()`** gradi *cijeli* uređeni popis zamjena umjesto jednog
  pobjednika — koristi se svugdje gdje sučelje treba isprobati nekoliko
  redaka prijevoda redom (na primjer, prilikom prikaza popisa gdje svaki
  članak može imati drukčiji stvarno dostupan jezik).
- **`assertNoFallbackCycles()`** prolazi kroz lanac `fallback_tag` svakog
  retka u trenutku izgradnje i baca grešku ako se dva jezika međusobno
  zamjenjuju, sprječavajući beskonačnu petlju da ikada dosegne sloj prikaza.
- **`editorState()`** izračunava točno koje retke jezika obrazac za
  uređivanje treba prikazati: svaki jezik koji već ima pohranjen prijevod,
  plus svaki jezik koji administrator trenutno dodaje, uz i dalje
  omogućavanje da se prethodno korišten jezik uređuje čak i nakon što ga
  administrator onemogući ili ukloni iz registra (`editorRows()` sintetizira
  zamjenski, `is_removed`-označen redak za osirotjele prijevode kako
  urednici nikada ne bi izgubili pristup sadržaju koji je tehnički
  "nevidljiv" za nova uređivanja).

`ContentLocaleContext::fromRequest()` jedina je ulazna točka koju koristi
većina stranica na frontendu: učitava registar, razrješava zadani jezik
modula i stranice, čita eventualno zamjensko `locale` u parametru upita, i
vraća jedan nepromjenjivi objekt koji nosi razriješenu oznaku jezika plus
pomoćnik `links()` koji proizvodi spreman prekidač jezika za prikaz (jednu
poveznicu po omogućenom jeziku, ispravno označenu s `active`, s `direction`
već razriješenim putem `Xmf\I18n\Direction` za jezike koji se pišu zdesna
nalijevo poput arapskog, hebrejskog i perzijskog).

### 2.3 Čitanje prevedenog sadržaja

`Repository\NewsRepository` mjesto je gdje se osnovni redci spajaju s
redcima prijevoda. Tipične metode čitanja prihvaćaju traženi jezik,
razrješavaju ga putem `ContentLocaleService`, i rade `LEFT JOIN` tablice
prijevoda na `(id, locale)`, prelazeći na sljedeći jezik u lancu kada točan
spoj ne proizvede redak — ista logika zamjene opisana u Dijelu 1.3,
primijenjena konkretno na `pttnews_article_tr` i `pttnews_category_tr`.

`ContentPresenter` zatim uzima sirovi spojeni redak i pretvara ga u nešto
što predložak može izravno koristiti: gradi URL-ove članka/kategorije
(čuvajući razriješeni `locale` kao parametar upita kako bi posjetitelj koji
je izričito odabrao jezik nastavio pregledavati na njemu), postavlja
`html_locale` (oznaka jezika s donjim crtama pretvorenim u crtice, kako to
zahtijeva HTML atribut `lang`), razrješava `direction` teksta za atribut
`dir="ltr|rtl"` predloška, čisti tijelo članka putem XOOPS-ova
`MyTextSanitizer` i `HtmlSanitizer::purify()`, i formatira vremensku oznaku
objave.

`ArticleCoverageMatrix` gradi podatke iza admin nadzorne ploče "pokrivenost
prijevoda": za svaki članak i svaki registrirani jezik, izvještava postoji
li redak prijevoda doista, i proizvodi spreman URL za uređivanje te
specifične ćelije članak/jezik — konkretna implementacija admin obrasca
"Matrica prijevoda" (jedan redak po elementu sadržaja, jedan stupac po
jeziku).

### 2.4 Uređivanje prevedenog sadržaja

`Form\ArticleForm`, `Form\CategoryForm` i `Form\LocaleFieldset` grade admin
zaslone za uređivanje. Umjesto jednog ravnog obrasca, zaslon za uređivanje
članka jesu osnovna polja (slug, kategorija, status/datum objave) plus
ponavljajući blok **skupa polja za jezik** — jedan blok po jeziku trenutno u
igri za taj članak, proizveden funkcijom
`ContentLocaleService::editorState()`. Spremanje šalje jedno ažuriranje
osnovne tablice plus jedan upsert po podnesenom retku prijevoda (umetanje
ako `(article_id, locale)` još ne postoji, ažuriranje ako postoji — isti
korak "upsert u tablicu prijevoda" opisan generički u vodiču za migraciju
PTT-a).

### 2.5 Instalacija, ažuriranje i primjer podataka

`SchemaManager` vlasnik je životnog ciklusa baze podataka modula. `ensure()`
poziva se i pri svježoj instalaciji i pri svakoj nadogradnji modula: čita
`sql/mysql.sql`, uspoređuje CREATE TABLE izjave s `information_schema` kako
bi pronašao koje od pet tablica doista nedostaju, i stvara samo njih —
čineći nadogradnje idempotentnima i bezopasnima za postojeće podatke. Kada
se sama tablica `pttnews_locale` stvara (svježa instalacija, ili nadogradnja
s verzije modula prije registra), `ensure()` također sije pet ugrađenih
zadanih vrijednosti (engleski, njemački, arapski, francuski, španjolski)
putem `ContentLocaleRepository::seedDefaultsIfEmpty()`, i zasebno poziva
`seedMissingStoredLocales()` kako bi osigurao da, ako redci prijevoda već
postoje za jezik koji još nema unos u registru, taj jezik bude automatski
dodan u registar umjesto da tiho postane nedostupan urednicima.
`ensureLocaleWidth()` dodatno proširuje svaki uži naslijeđeni stupac
`locale` koji pronađe na trenutni `VARCHAR(35)`, tako da starije instalacije
mogu sigurno primati BCP-47 oznake ubuduće.

`loadSamplesIfEmpty()` akcija je "Učitaj primjer sadržaja" prikazana na
admin nadzornoj ploči (konstante `_AM_PTTNEWS_SAMPLE_*` u `admin.php`):
učitava malu fiksnu skupinu demo kategorija i članaka, prevedenih na pet
ugrađenih jezika, iz YAML fixture datoteka pod `testdata/` — ali samo ako su
sve tablice modula i dalje potpuno prazne, tako da nikada ne može prepisati
stvarni sadržaj.

## Dio 3 — Prilagodba vlastitog modula PTT arhitekturi

Na visokoj razini, prebacivanje postojećeg modula s jednojezičnog (ili
naslijeđenog pristupa oznakama u zagradama) pohranjivanja na PTT ima šest
koraka:

1. **Podijelite svoju shemu.** Za svaku tablicu koja trenutno miješa
   strukturne i prevodive stupce, izradite novu tablicu `<tablica>_tr` koja
   sadrži samo prevodive stupce plus `locale`, i dodajte
   `UNIQUE KEY (parent_id, locale)` (s `FOREIGN KEY ... ON DELETE CASCADE`
   natrag prema osnovnoj tablici, ako vaš mehanizam pohrane to podržava).
   Ostavite preostale stupce osnovne tablice kao čistu strukturu: ID-ove,
   slug-ove, datume, statusne oznake, strane ključeve.
2. **Modelirajte obje polovice u kodu.** Osnovna domenska klasa plus klasa
   prijevoda s `setTranslation()`/`getTranslation(string $locale)`,
   oslikavajući `pttnews`-ovu podjelu osnova/`_tr`, sprječava da se te dvije
   brige prelijevaju jedna u drugu.
3. **Dodajte repozitorij prijevoda.** Jedna metoda za `upsert()` retka
   prijevoda (umetanje-ili-ažuriranje na jedinstvenom ključu
   `(parent_id, locale)`) i jedna za `findExact()` jednog retka — to je sve
   što je sloju za postojanost potrebno za punu CRUD podršku prijevoda.
4. **Razriješite jezike na isti način kao `pttnews`.** Ili ponovno koristite
   `ContentLocaleService`/`ContentLocaleContext` izravno ako vaš modul može
   ovisiti o `pttnews`-u, ili replicirajte iste tri ideje u vlastitom
   modulu: mali registar omogućenih jezika sadržaja s oznakama zamjene i
   težinama, par `select()`/`chain()` za razrješavanje jednog jezika naspram
   pune liste zamjena, i detekciju ciklusa na `fallback_tag`. U svakom
   slučaju, `Xmf\Ptt\LocaleFallback::chain()` dostupan je kao generički,
   od modula neovisan gradivni blok ako vam ne treba puna registarska
   tablica.
5. **Migrirajte naslijeđeni sadržaj jednom, pa ga zadržite kao sigurnosnu
   mrežu.** Ako vaš modul trenutno pohranjuje xLanguage sadržaj s oznakama u
   zagradama, provedite ga kroz `Xmf\Ptt\XLanguageParser` u jednokratnoj
   migracijskoj skripti kako biste popunili novu tablicu prijevoda, ali
   zadržite staru kolonu na mjestu (samo za čitanje) barem jedno izdanje,
   vraćajući se na nju samo kada još ne postoji redak PTT prijevoda —
   nikada ne brišite naslijeđene podatke dok niste sigurni da je svaki redak
   migriran.
6. **Ažurirajte svoje admin sučelje na kraju.** Dodajte pregled u stilu
   "Matrice prijevoda" (jedan redak po stavci, jedan stupac po jeziku, po
   uzoru na `ArticleCoverageMatrix`) i ponavljajući blok skupa polja za
   jezik na svakom obrascu za uređivanje (po uzoru na `Form\LocaleFieldset`)
   kako bi urednici mogli vidjeti pokrivenost na prvi pogled i dodati
   nedostajući prijevod bez traganja za njim.

Modul `pttdemo` minimalni je skelet koji prikazuje korake 1–4 izolirano, s
gotovo nikakvom drugom logikom koja bi odvraćala pažnju; `pttnews` (ovaj
modul) realistična je verzija s kategorijama, člancima, admin nadzornom
pločom, primjer podacima, i registrom jezika sadržaja izgrađenim na vrhu; a
vodič za programere (`docs/PTT_Migration_Guide.md`) plus vodič za
prevoditelje (`docs/Translators_Guide.md`) koji dolaze unutar ovog modula
pokrivaju isto područje iz perspektive programera, odnosno prevoditelja.
Čitanje sve tri zajedno najbrži je put prema prilagodbi pravog modula.
