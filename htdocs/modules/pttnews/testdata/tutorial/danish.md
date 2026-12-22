# PTT News: En guide til flersproget indhold i XOOPS 2.8.0

## Del 1 — Sådan håndterer XOOPS 2.8.0 flere sprog

XOOPS har altid adskilt *grænsefladesprog* fra *indhold*. At forstå denne adskillelse er nøglen til alt andet i denne guide.

### 1.1 To forskellige former for "sprog" i XOOPS

XOOPS 2.8.0 arbejder faktisk med sprog på to uafhængige lag:

1. **UI-sprogpakker** — de statiske, filbaserede oversættelser af etiketter, knapper og systembeskeder. De ligger under `language/<code>/` inde i XOOPS-kernen og inde i hvert modul, som almindelige PHP-filer fulde af `define('_NOGEN_NØGLE', 'Noget tekst');`-konstanter. En besøgendes UI-sprog vælges én gang (af sitets konfiguration, den besøgendes browser-/sessionspræference eller en `language`-forespørgselsparameter), og hver `_NOGEN_NØGLE`-konstant, der bruges hvor som helst på en side, hentes derefter fra denne ene pakke. Dette er, hvad de fleste mener med "at oversætte XOOPS", og det er, hvad modulpakker som `admin.php`, `main.php` og `modinfo.php` leverer.

2. **Indholdslokaler (content locales)** — det/de sprog, som et stykke *data* (en artikel, en kategori, en produktbeskrivelse) er skrevet i. Dette har intet at gøre med, hvilken UI-sprogpakke der er installeret. En tysktalende besøgende kan browse et site, hvis grænseflade er på engelsk, mens vedkommende læser en artikel, der kun findes på fransk og tysk. XOOPS 2.8.0 løser ikke dette problem på kerneniveau — det er en sag for de enkelte moduler, og det er præcis det problem, mønstret **Parallel Translation Tables (PTT)** findes for at løse.

At forveksle de to er den mest almindelige fejl, når man tilføjer "flersproget support" til et modul: at installere en polsk UI-sprogpakke giver **ikke** et modul mulighed for at gemme en polsk version af en nyhedsartikel. Det kræver PTT.

### 1.2 Den traditionelle (forældede) tilgang: xLanguage-parentestags

Før PTT gemte mange XOOPS-moduler flersproget indhold ved at sammenkæde hvert sprog i ét enkelt tekstfelt ved hjælp af parentestags, for eksempel:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Ved rendering scannede en hjælper (xLanguage) strengen, fandt den blok, der matchede det aktuelle UI-sprog, og viste kun denne blok. Det virker, men det har reelle omkostninger: hver række vokser med hvert sprog, du tilføjer, der er ingen måde at vide, hvilke sprog der faktisk er til stede, uden at analysere hele strengen, databaseindeksering og fuldtekstsøgning på ét enkelt sprog er umulige, og at tilføje et helt nyt sprog betyder at redigere hver eksisterende række i stedet for blot at indsætte nye. `Xmf\Ptt\XLanguageParser` findes specifikt til at læse dette forældede parentestag-format, så man kan migrere væk fra det.

### 1.3 Den moderne tilgang: Parallel Translation Tables (PTT)

PTT opdeler hver oversættelig *ting* i to tabeller:

- En **basistabel**, der indeholder alt, der er sprogneutralt: det numeriske ID, slug/URL-nøglen, tidsstempler, publiceringsstatus og fremmednøgler til andre basistabeller. Der findes præcis én basisrække pr. "ting", uanset hvor mange sprog den er oversat til.
- En **oversættelsestabel**, der indeholder alt, der *er* sprogspecifikt: titel, resumé, brødtekst, SEO-titel/beskrivelse. Der findes én oversættelsesrække pr. par (basisrække, locale) — lige så mange rækker, som du har oversættelser, og ikke én mere.

De to tabeller er bundet sammen af basisrækkens ID plus en `locale`-kolonne, og en `UNIQUE KEY` over `(base_id, locale)` garanterer, at du aldrig ved en fejl kan gemme to konkurrerende oversættelser for samme sprog. At tilføje et 33. sprog til et modul bygget på denne måde koster nul skemaændringer og nul ændringer af eksisterende rækker — det er blot nye oversættelsesrækker.

Ved læsning afgør en **fallback-kæde**, hvilken oversættelsesrække der rent faktisk vises for en besøgende: prøv det nøjagtige locale, den besøgende bad om; hvis det ikke findes, prøv det pågældende locales basissprog (f.eks. `de` for en forespørgsel om `de_AT`); hvis det stadig ikke findes, falder man tilbage til modulets konfigurerede standardsprog, derefter sitets standardsprog, og til sidst en hårdkodet sidste udvej (`en_US`). Den besøgende ser altid *noget* fornuftigt i stedet for et tomt felt, og redaktører tvinges aldrig til at oversætte alt til hvert sprog før publicering.

## Del 2 — PTT News-modulet: Arkitektur og runtime-adfærd

`pttnews` er XOOPS 2.8.0's virkelige referenceimplementering af PTT — et lille nyhedsmodul (kategorier og artikler) bygget specifikt til at demonstrere mønstret fra ende til anden, sammen med det minimale `pttdemo`-modul.

### 2.1 Databaseskema

`pttnews` definerer fem tabeller (se `sql/mysql.sql`):

| Tabel                  | Rolle                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Basistabel for kategorier: `category_id`, `slug`, tidsstempler |
| `pttnews_category_tr`   | Oversættelser af kategorier: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Basistabel for artikler: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, tidsstempler |
| `pttnews_article_tr`    | Oversættelser af artikler: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Modulets eget **indholdssprogregister** (se nedenfor)  |

Begge oversættelsestabeller har en `UNIQUE KEY (parent_id, locale)`, nøjagtigt som beskrevet i del 1.3, og begge bruger en `locale`-kolonne udvidet til `VARCHAR(35)`, så den kan rumme fulde BCP-47-tags som `pt_BR` eller `zh_Hant`, ikke kun tobogstavskoder.

### 2.2 Indholdssprogregisteret (`pttnews_locale`)

Dette er den del, der går ud over det minimale PTT-mønster, og det er kernen i, hvordan `pttnews` styrer, *hvilke* indholdssprog der findes. I stedet for at hardkode en liste af locales, gemmer `pttnews` sin egen registertabel: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Dette register er bevidst uafhængigt af, hvilke XOOPS UI-sprogpakker der er installeret. En siteadministrator kan aktivere et "bulgarsk" indholdssprog til artikler, selvom der ikke er installeret nogen bulgarsk UI-sprogpakke til selve `pttnews` — besøgende ville derefter læse bulgarske artikeltekster inde i en engelsk (eller anden) admin-/UI-ramme. `ContentLocaleRepository::all()` krydstjekker faktisk de installerede UI-pakker (via `InstalledLanguagePackDiscovery`, med fallback til at scanne `language/*/global.php`, hvis den tjeneste ikke er tilgængelig) udelukkende for at markere hver række med `ui_pack_available`, som et fingerpeg til redaktører — aldrig som en begrænsning af, hvilke indholdssprog der er tilladt.

`ContentLocaleService` er stedet, hvor registerets regler bor:

- **`select()`** vælger det ene bedste locale at rendere lige nu ved at prøve i rækkefølge: det efterspurgte tag, det efterspurgte tags basissprog, modulets konfigurerede standard, sitets standard og til sidst det hårdkodede `en_US`.
- **`chain()`** bygger *hele* den ordnede fallback-liste i stedet for én vinder — bruges overalt, hvor UI'et skal prøve flere oversættelsesrækker i rækkefølge (for eksempel ved rendering af en liste, hvor hver artikel kan have et andet faktisk sprog tilgængeligt).
- **`assertNoFallbackCycles()`** gennemgår hver rækkes `fallback_tag`-kæde ved konstruktion og kaster en fejl, hvis to locales falder tilbage på hinanden, hvilket forhindrer en uendelig løkke i nogensinde at nå renderingslaget.
- **`editorState()`** beregner præcis, hvilke locale-rækker en redigeringsformular skal vise: hvert locale, der allerede har en gemt oversættelse, plus ethvert locale, administratoren aktivt er ved at tilføje, samtidig med at det stadig er muligt at redigere et tidligere anvendt locale, selv efter en administrator deaktiverer eller fjerner det fra registeret (`editorRows()` syntetiserer en pladsholderrække markeret `is_removed` for forældreløse oversættelser, så redaktører aldrig mister adgang til indhold, der teknisk set er "usynligt" for nye redigeringer).

`ContentLocaleContext::fromRequest()` er det ene indgangspunkt, som de fleste frontend-sider bruger: det indlæser registeret, løser modulets standard og sitets standard, læser en eventuel `locale`-forespørgselsparameter-tilsidesættelse og returnerer ét uforanderligt objekt, der bærer det løste locale-tag plus en `links()`-hjælpemetode, der producerer en klar-til-rendering sprogvælger (ét link pr. aktiveret locale, korrekt markeret `active`, med `direction` allerede løst via `Xmf\I18n\Direction` for højre-til-venstre-sprog som arabisk, hebraisk og persisk).

### 2.3 Læsning af oversat indhold

`Repository\NewsRepository` er stedet, hvor basisrækker joines mod oversættelsesrækker. Typiske læsemetoder modtager et efterspurgt locale, løser det via `ContentLocaleService` og udfører `LEFT JOIN` på oversættelsestabellen på `(id, locale)`, med fallback til det næste locale i kæden, når det nøjagtige join ikke giver nogen række — den samme fallback-logik beskrevet i del 1.3, anvendt konkret på `pttnews_article_tr` og `pttnews_category_tr`.

`ContentPresenter` tager derefter en rå joinet række og omdanner den til noget, en skabelon kan bruge direkte: den bygger artikel-/kategori-URL'erne (bevarer det løste `locale` som forespørgselsparameter, så en besøgende, der eksplicit har valgt et sprog, fortsætter med at browse i det), sætter `html_locale` (locale-tag med understregninger ændret til bindestreger, som krævet af HTML-attributten `lang`), løser tekst-`direction` til skabelonens attribut `dir="ltr|rtl"`, saniterer artikelteksten via XOOPS' `MyTextSanitizer` og `HtmlSanitizer::purify()`, og formaterer publiceringstidsstemplet.

`ArticleCoverageMatrix` bygger dataene bag admin-dashboardet for "oversættelsesdækning": for hver artikel og hvert registreret locale rapporterer den, om en oversættelsesrække faktisk findes, og producerer en klar-til-brug redigerings-URL for netop den artikel/locale-celle — den konkrete implementering af admin-mønstret "Translation Matrix" (én række pr. indholdselement, én kolonne pr. locale).

### 2.4 Redigering af oversat indhold

`Form\ArticleForm`, `Form\CategoryForm` og `Form\LocaleFieldset` bygger admin-redigeringsskærmene. I stedet for én flad formular består en artikels redigeringsskærm af basisfelterne (slug, kategori, publiceringsstatus/-dato) plus en gentagen blok af **locale-fieldset** — én blok pr. locale, der aktuelt er i spil for den pågældende artikel, produceret af `ContentLocaleService::editorState()`. At gemme sender én opdatering af basistabellen plus én upsert pr. indsendt oversættelsesrække (en indsættelse, hvis `(article_id, locale)` endnu ikke findes, en opdatering, hvis den gør — det samme "upsert i oversættelsestabellen"-trin beskrevet generisk i PTT-migrationsguiden).

### 2.5 Installation, opdatering og eksempeldata

`SchemaManager` ejer modulets databaselivscyklus. `ensure()` kaldes både ved en frisk installation og ved hver modulopdatering: den læser `sql/mysql.sql`, sammenligner CREATE TABLE-udsagnene med `information_schema` for at finde ud af, hvilke af de fem tabeller der faktisk mangler, og opretter kun dem — hvilket gør opdateringer idempotente og ikke-destruktive over for eksisterende data. Når selve tabellen `pttnews_locale` er den, der oprettes (frisk installation, eller en opdatering fra en før-register-version af modulet), sår `ensure()` også de fem indbyggede standardværdier (engelsk, tysk, arabisk, fransk, spansk) via `ContentLocaleRepository::seedDefaultsIfEmpty()`, og kalder separat `seedMissingStoredLocales()` for at sikre, at hvis der allerede findes oversættelsesrækker for et locale, der endnu ikke har en registerpost, bliver dette locale automatisk tilføjet til registeret i stedet for stiltiende at blive utilgængeligt for redaktører. `ensureLocaleWidth()` udvider desuden enhver smallere ældre `locale`-kolonne, den finder, til den nuværende `VARCHAR(35)`, så ældre installationer trygt kan modtage BCP-47-tags fremadrettet.

`loadSamplesIfEmpty()` er handlingen "Indlæs eksempelindhold", der vises på admin-dashboardet (`_AM_PTTNEWS_SAMPLE_*`-konstanter i `admin.php`): den indlæser et lille fast sæt demo-kategorier og -artikler, oversat til de fem indbyggede locales, fra YAML-fixture-filerne under `testdata/` — men kun hvis alle modulets tabeller stadig er helt tomme, så den aldrig kan overskrive rigtigt indhold.

## Del 3 — Konvertering af dit eget modul til PTT-arkitekturen

På et overordnet niveau er det seks trin at flytte et eksisterende modul fra ensproget (eller forældet parentestag-) lagring til PTT:

1. **Opdel dit skema.** For hver tabel, der i øjeblikket blander strukturelle og oversættelige kolonner, opret en ny `<tabel>_tr`-tabel, der kun indeholder de oversættelige kolonner plus `locale`, og tilføj en `UNIQUE KEY (parent_id, locale)` (med en `FOREIGN KEY ... ON DELETE CASCADE` tilbage til basistabellen, hvis din lagringsmotor understøtter det). Lad basistabellens resterende kolonner forblive ren struktur: ID'er, slugs, datoer, statusflag, fremmednøgler.
2. **Modellér begge halvdele i kode.** En basis-domæneklasse plus en oversættelsesklasse med `setTranslation()`/`getTranslation(string $locale)`, der spejler `pttnews`' base/`_tr`-opdeling, forhindrer, at de to bekymringer lækker ind i hinanden.
3. **Tilføj et oversættelses-repository.** Én metode til at `upsert()` en oversættelsesrække (indsæt-eller-opdater på den unikke nøgle `(parent_id, locale)`) og én til at `findExact()` en enkelt række — det er alt, persistenslaget skal bruge for at understøtte fuld CRUD på oversættelser.
4. **Løs locales på samme måde som `pttnews`.** Enten genbrug `ContentLocaleService`/`ContentLocaleContext` direkte, hvis dit modul kan afhænge af `pttnews`, eller gentag de samme tre ideer i dit eget modul: et lille register over aktiverede indholdssprog med fallback-tags og vægte, et `select()`/`chain()`-par til at løse ét locale versus en fuld fallback-liste, og cyklusdetektion på `fallback_tag`. Under alle omstændigheder er `Xmf\Ptt\LocaleFallback::chain()` tilgængelig som en generisk, modul-uafhængig byggesten, hvis du ikke har brug for en fuld registertabel.
5. **Migrér ældre indhold én gang, behold det derefter som et sikkerhedsnet.** Hvis dit modul i øjeblikket gemmer xLanguage-parentestag-indhold, så kør det gennem `Xmf\Ptt\XLanguageParser` i et engangsmigrationsscript for at fylde den nye oversættelsestabel, men behold den gamle kolonne på plads (skrivebeskyttet) i mindst én udgivelse, og fald kun tilbage til den, når der endnu ikke findes nogen PTT-oversættelsesrække — slet aldrig ældre data, før du er sikker på, at alle rækker er migreret.
6. **Opdater din admin-UI til sidst.** Tilføj en oversigt i "Translation Matrix"-stil (én række pr. element, én kolonne pr. locale, à la `ArticleCoverageMatrix`) og en gentagen locale-fieldset-blok på hver redigeringsformular (à la `Form\LocaleFieldset`), så redaktører kan se dækningen på et øjeblik og tilføje en manglende oversættelse uden at skulle lede efter den.

`pttdemo`-modulet er det minimale skelet, der viser trin 1-4 isoleret med næsten ingen anden logik til at distrahere fra dem; `pttnews` (dette modul) er den realistiske version med kategorier, artikler, et admin-dashboard, eksempeldata og indholdssprogregisteret lagt oveni; og udviklerguiden (`docs/PTT_Migration_Guide.md`) plus oversætterguiden (`docs/Translators_Guide.md`), der leveres med dette modul, dækker samme terræn fra henholdsvis udviklerens og oversætterens synsvinkel. At læse alle tre sammen er den hurtigste vej til at konvertere et rigtigt modul.
