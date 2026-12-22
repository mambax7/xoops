# PTT News: En guide til flerspråklig innhold i XOOPS 2.8.0

## Del 1 — Hvordan XOOPS 2.8.0 håndterer flere språk

XOOPS har alltid skilt *grensesnittspråk* fra *innhold*. Å forstå dette skillet er nøkkelen til alt annet i denne guiden.

### 1.1 To forskjellige typer "språk" i XOOPS

XOOPS 2.8.0 håndterer faktisk språk på to uavhengige lag:

1. **UI-språkpakker** — de statiske, filbaserte oversettelsene av etiketter, knapper og systemmeldinger. Disse ligger under `language/<code>/` inne i XOOPS-kjernen og inne i hver modul, som vanlige PHP-filer fulle av `define('_NOE_NØKKEL', 'Noe tekst');`-konstanter. En besøkendes UI-språk velges én gang (av nettstedets konfigurasjon, den besøkendes nettleser-/øktpreferanse, eller en `language`-spørringsparameter), og hver `_NOE_NØKKEL`-konstant som brukes hvor som helst på en side, hentes deretter fra denne ene pakken. Dette er hva de fleste mener med "å oversette XOOPS", og dette er hva modulpakker som `admin.php`, `main.php` og `modinfo.php` leverer.

2. **Innholdslokaliteter (content locales)** — språket(ene) et stykke *data* (en artikkel, en kategori, en produktbeskrivelse) er skrevet på. Dette har ingenting å gjøre med hvilken UI-språkpakke som er installert. En tysktalende besøkende kan bla gjennom et nettsted hvis grensesnitt er på engelsk, mens de leser en artikkel som bare finnes på fransk og tysk. XOOPS 2.8.0 løser ikke dette problemet på kjernenivå — det er en sak for hver enkelt modul, og det er nøyaktig det problemet mønsteret **Parallel Translation Tables (PTT)** finnes for å løse.

Å forveksle de to er den vanligste feilen når man legger til "flerspråklig støtte" i en modul: å installere en polsk UI-språkpakke gir **ikke** en modul muligheten til å lagre en polsk versjon av en nyhetsartikkel. Det krever PTT.

### 1.2 Den tradisjonelle (utdaterte) tilnærmingen: xLanguage-parentestagger

Før PTT lagret mange XOOPS-moduler flerspråklig innhold ved å sette sammen hvert språk i ett enkelt tekstfelt ved hjelp av parentestagger, for eksempel:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Ved rendering skannet en hjelper (xLanguage) strengen, fant blokken som matchet gjeldende UI-språk, og viste bare den blokken. Dette fungerer, men det har reelle kostnader: hver rad vokser med hvert språk du legger til, det er ingen måte å vite hvilke språk som faktisk er til stede uten å analysere hele strengen, databaseindeksering og fulltekstsøk på ett enkelt språk er umulig, og å legge til et helt nytt språk betyr å redigere hver eksisterende rad i stedet for ganske enkelt å sette inn nye. `Xmf\Ptt\XLanguageParser` finnes spesifikt for å lese dette utdaterte parentestag-formatet slik at man kan migrere bort fra det.

### 1.3 Den moderne tilnærmingen: Parallel Translation Tables (PTT)

PTT deler hver oversettelige *ting* inn i to tabeller:

- En **basistabell**, som inneholder alt som er språknøytralt: den numeriske ID-en, slug/URL-nøkkelen, tidsstempler, publiseringsstatus, og fremmednøkler til andre basistabeller. Det finnes nøyaktig én basisrad per "ting", uansett hvor mange språk den er oversatt til.
- En **oversettelsestabell**, som inneholder alt som *er* språkspesifikt: tittel, sammendrag, brødtekst, SEO-tittel/-beskrivelse. Det finnes én oversettelsesrad per par (basisrad, locale) — like mange rader som du har oversettelser, og ikke én mer.

De to tabellene er bundet sammen av basisradens ID pluss en `locale`-kolonne, og en `UNIQUE KEY` over `(base_id, locale)` garanterer at du aldri ved en feil kan lagre to konkurrerende oversettelser for samme språk. Å legge til et 33. språk i en modul bygget på denne måten koster null skjemaendringer og null endringer i eksisterende rader — det er ganske enkelt nye oversettelsesrader.

Ved lesing avgjør en **fallback-kjede** hvilken oversettelsesrad som faktisk vises til en besøkende: prøv først den eksakte locale den besøkende ba om; hvis den ikke finnes, prøv basisspråket til den locale (f.eks. `de` for en forespørsel om `de_AT`); hvis den fortsatt ikke finnes, fall tilbake til modulens konfigurerte standardspråk, deretter nettstedets standardspråk, og til slutt en hardkodet siste utvei (`en_US`). Den besøkende ser alltid *noe* fornuftig i stedet for et tomt felt, og redaktører blir aldri tvunget til å oversette alt til hvert språk før publisering.

## Del 2 — PTT News-modulen: Arkitektur og kjøretidsatferd

`pttnews` er den virkelige referanseimplementeringen av PTT i XOOPS 2.8.0 — en liten nyhetsmodul (kategorier og artikler) bygget spesifikt for å demonstrere mønsteret fra ende til annen, sammen med den minimale modulen `pttdemo`.

### 2.1 Databaseskjema

`pttnews` definerer fem tabeller (se `sql/mysql.sql`):

| Tabell                  | Rolle                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Basistabell for kategorier: `category_id`, `slug`, tidsstempler |
| `pttnews_category_tr`   | Oversettelser av kategorier: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Basistabell for artikler: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, tidsstempler |
| `pttnews_article_tr`    | Oversettelser av artikler: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Modulens egen **innholdsspråk-register** (se nedenfor)  |

Begge oversettelsestabellene har en `UNIQUE KEY (parent_id, locale)`, nøyaktig som beskrevet i del 1.3, og begge bruker en `locale`-kolonne utvidet til `VARCHAR(35)` slik at den kan romme fulle BCP-47-tagger som `pt_BR` eller `zh_Hant`, ikke bare tobokstavskoder.

### 2.2 Innholdsspråk-registeret (`pttnews_locale`)

Dette er delen som går utover det minimale PTT-mønsteret, og det er kjernen i hvordan `pttnews` styrer *hvilke* innholdsspråk som finnes. I stedet for å hardkode en liste over locales, lagrer `pttnews` sin egen registertabell: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Dette registeret er bevisst uavhengig av hvilke XOOPS UI-språkpakker som er installert. En nettstedadministrator kan aktivere et "bulgarsk" innholdsspråk for artikler selv om det ikke er installert noen bulgarsk UI-språkpakke for selve `pttnews` — besøkende ville da lese bulgarske artikkeltekster inne i en engelsk (eller annen) admin-/UI-ramme. `ContentLocaleRepository::all()` krysssjekker faktisk de installerte UI-pakkene (via `InstalledLanguagePackDiscovery`, med fallback til å skanne `language/*/global.php` hvis den tjenesten ikke er tilgjengelig) rent for å merke hver rad med `ui_pack_available`, som et hint til redaktører — aldri som en begrensning på hvilke innholdsspråk som er tillatt.

`ContentLocaleService` er stedet hvor registerets regler bor:

- **`select()`** velger det ene beste locale å rendere akkurat nå, ved å prøve i rekkefølge: den forespurte taggen, basisspråket til den forespurte taggen, modulens konfigurerte standard, nettstedets standard, og til slutt det hardkodede `en_US`.
- **`chain()`** bygger den *hele* ordnede fallback-listen i stedet for én vinner — brukes overalt hvor UI-et trenger å prøve flere oversettelsesrader i rekkefølge (for eksempel ved rendering av en liste der hver artikkel kan ha et annet faktisk språk tilgjengelig).
- **`assertNoFallbackCycles()`** går gjennom `fallback_tag`-kjeden til hver rad ved konstruksjon og kaster et unntak hvis to locales faller tilbake på hverandre, noe som forhindrer en uendelig løkke i å noensinne nå rendringslaget.
- **`editorState()`** beregner nøyaktig hvilke locale-rader et redigeringsskjema skal vise: hver locale som allerede har en lagret oversettelse, pluss enhver locale administratoren aktivt legger til, samtidig som det fortsatt er mulig å redigere en tidligere brukt locale selv etter at en administrator deaktiverer eller fjerner den fra registeret (`editorRows()` syntetiserer en plassholderrad merket `is_removed` for foreldreløse oversettelser, slik at redaktører aldri mister tilgang til innhold som teknisk sett er "usynlig" for nye redigeringer).

`ContentLocaleContext::fromRequest()` er det ene inngangspunktet som de fleste frontend-sider bruker: den laster registeret, løser modulstandarden og nettstedstandarden, leser en eventuell `locale`-spørringsparameter-overstyring, og returnerer ett uforanderlig objekt som bærer den løste locale-taggen pluss en `links()`-hjelpemetode som produserer en renderingsklar språkveksler (én lenke per aktivert locale, korrekt merket `active`, med `direction` allerede løst via `Xmf\I18n\Direction` for høyre-til-venstre-språk som arabisk, hebraisk og persisk).

### 2.3 Lesing av oversatt innhold

`Repository\NewsRepository` er stedet der basisrader knyttes sammen med oversettelsesrader. Typiske lesemetoder tar imot en forespurt locale, løser den via `ContentLocaleService`, og utfører en `LEFT JOIN` på oversettelsestabellen på `(id, locale)`, med fallback til neste locale i kjeden når den eksakte joinen ikke gir noen rad — samme fallback-logikk beskrevet i del 1.3, anvendt konkret på `pttnews_article_tr` og `pttnews_category_tr`.

`ContentPresenter` tar deretter en rå sammenkoblet rad og forvandler den til noe en mal kan bruke direkte: den bygger artikkel-/kategori-URL-ene (og bevarer den løste `locale` som en spørringsparameter slik at en besøkende som eksplisitt har valgt et språk fortsetter å bla i det), setter `html_locale` (locale-tagg med understreker gjort om til bindestreker, som kreves av HTML-attributtet `lang`), løser tekst-`direction` for malens `dir="ltr|rtl"`-attributt, saniterer artikkelteksten via XOOPS' `MyTextSanitizer` og `HtmlSanitizer::purify()`, og formaterer publiseringstidsstempelet.

`ArticleCoverageMatrix` bygger dataene bak admin-dashbordet for "oversettelsesdekning": for hver artikkel og hver registrert locale rapporterer den om en oversettelsesrad faktisk finnes, og produserer en bruksklar redigerings-URL for akkurat den artikkel/locale-cellen — den konkrete implementeringen av admin-mønsteret "Translation Matrix" (én rad per innholdselement, én kolonne per locale).

### 2.4 Redigering av oversatt innhold

`Form\ArticleForm`, `Form\CategoryForm` og `Form\LocaleFieldset` bygger admin-redigeringsskjermene. I stedet for ett flatt skjema består en artikkels redigeringsskjerm av basisfeltene (slug, kategori, publiseringsstatus/-dato) pluss en gjentakende **locale fieldset**-blokk — én blokk per locale som for øyeblikket er i spill for den artikkelen, produsert av `ContentLocaleService::editorState()`. Lagring sender én oppdatering av basistabellen pluss én upsert per innsendt oversettelsesrad (en innsetting hvis `(article_id, locale)` ikke eksisterer ennå, en oppdatering hvis den gjør det — det samme "upsert i oversettelsestabellen"-trinnet beskrevet generisk i PTT-migreringsguiden).

### 2.5 Installasjon, oppdatering og eksempeldata

`SchemaManager` eier modulens databaselivssyklus. `ensure()` kalles både ved en ny installasjon og ved hver modulopdatering: den leser `sql/mysql.sql`, sammenligner CREATE TABLE-setningene med `information_schema` for å finne ut hvilke av de fem tabellene som faktisk mangler, og oppretter bare disse — noe som gjør oppdateringer idempotente og ikke-destruktive for eksisterende data. Når selve tabellen `pttnews_locale` er den som opprettes (ny installasjon, eller en oppdatering fra en før-register-versjon av modulen), sår `ensure()` også de fem innebygde standardene (engelsk, tysk, arabisk, fransk, spansk) via `ContentLocaleRepository::seedDefaultsIfEmpty()`, og kaller separat `seedMissingStoredLocales()` for å sikre at hvis oversettelsesrader allerede finnes for en locale som ennå ikke har en registeroppføring, blir den locale automatisk lagt til registeret i stedet for stille å bli utilgjengelig for redaktører. `ensureLocaleWidth()` utvider dessuten enhver smalere eldre `locale`-kolonne den finner til den nåværende `VARCHAR(35)`, slik at eldre installasjoner trygt kan motta BCP-47-tagger fremover.

`loadSamplesIfEmpty()` er handlingen "Last inn eksempelinnhold" som vises på admin-dashbordet (`_AM_PTTNEWS_SAMPLE_*`-konstanter i `admin.php`): den laster inn et lite fast sett med demo-kategorier og -artikler, oversatt til de fem innebygde locales, fra YAML-fixture-filene under `testdata/` — men bare hvis alle modulens tabeller fortsatt er helt tomme, slik at den aldri kan overskrive ekte innhold.

## Del 3 — Konvertering av din egen modul til PTT-arkitekturen

På et overordnet nivå er det å flytte en eksisterende modul fra enspråklig (eller utdatert parentestag-) lagring til PTT seks trinn:

1. **Del opp skjemaet ditt.** For hver tabell som for øyeblikket blander strukturelle og oversettelige kolonner, opprett en ny `<tabell>_tr`-tabell som bare inneholder de oversettelige kolonnene pluss `locale`, og legg til en `UNIQUE KEY (parent_id, locale)` (med en `FOREIGN KEY ... ON DELETE CASCADE` tilbake til basistabellen, hvis lagringsmotoren din støtter det). La de resterende kolonnene i basistabellen forbli ren struktur: ID-er, slugs, datoer, statusflagg, fremmednøkler.
2. **Modeller begge halvdeler i kode.** En basis-domeneklasse pluss en oversettelsesklasse med `setTranslation()`/`getTranslation(string $locale)`, som speiler `pttnews`s base/`_tr`-oppdeling, forhindrer at disse to hensynene lekker inn i hverandre.
3. **Legg til et oversettelses-repository.** Én metode for å `upsert()` en oversettelsesrad (sett inn-eller-oppdater på den unike nøkkelen `(parent_id, locale)`) og én for å `findExact()` en enkelt rad — det er alt persistenslaget trenger for å støtte full CRUD på oversettelser.
4. **Løs locales på samme måte som `pttnews`.** Enten gjenbruk `ContentLocaleService`/`ContentLocaleContext` direkte hvis modulen din kan avhenge av `pttnews`, eller gjenta de samme tre ideene i din egen modul: et lite register over aktiverte innholdsspråk med fallback-tagger og vekter, et `select()`/`chain()`-par for å løse én locale versus en full fallback-liste, og syklusdeteksjon på `fallback_tag`. Uansett er `Xmf\Ptt\LocaleFallback::chain()` tilgjengelig som en generisk, modul-uavhengig byggekloss hvis du ikke trenger en full registertabell.
5. **Migrer eldre innhold én gang, behold det deretter som et sikkerhetsnett.** Hvis modulen din for øyeblikket lagrer xLanguage-parentestag-innhold, kjør det gjennom `Xmf\Ptt\XLanguageParser` i et engangs migreringsskript for å fylle den nye oversettelsestabellen, men behold den gamle kolonnen på plass (skrivebeskyttet) i minst én utgivelse, og fall bare tilbake til den når det ennå ikke finnes noen PTT-oversettelsesrad — slett aldri eldre data før du er sikker på at alle rader er migrert.
6. **Oppdater admin-UI-et ditt sist.** Legg til en oversikt i "Translation Matrix"-stil (én rad per element, én kolonne per locale, à la `ArticleCoverageMatrix`) og en gjentakende locale-fieldset-blokk på hvert redigeringsskjema (à la `Form\LocaleFieldset`), slik at redaktører kan se dekningen med et øyekast og legge til en manglende oversettelse uten å måtte lete etter den.

`pttdemo`-modulen er det minimale skjelettet som viser trinn 1-4 isolert med nesten ingen annen logikk som distraherer fra dem; `pttnews` (denne modulen) er den realistiske versjonen med kategorier, artikler, et admin-dashbord, eksempeldata, og innholdsspråk-registeret lagt oppå; og utviklerguiden (`docs/PTT_Migration_Guide.md`) pluss oversetterguiden (`docs/Translators_Guide.md`) som følger med denne modulen, dekker samme terreng fra henholdsvis utviklerens og oversetterens synspunkt. Å lese alle tre sammen er den raskeste veien til å konvertere en ekte modul.
