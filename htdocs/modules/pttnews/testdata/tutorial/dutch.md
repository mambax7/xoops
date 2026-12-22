# PTT News: Een gids voor meertalige inhoud in XOOPS 2.8.0

## Deel 1 — Hoe XOOPS 2.8.0 met meerdere talen omgaat

XOOPS heeft altijd een scheiding gemaakt tussen *interfacetaal* en *inhoud*. Het begrijpen van dit onderscheid is de sleutel tot al het andere in deze gids.

### 1.1 Twee verschillende soorten "taal" in XOOPS

XOOPS 2.8.0 werkt met taal op twee onafhankelijke niveaus:

1. **UI-taalpakketten** — de statische, bestandsgebaseerde vertalingen van labels, knoppen en systeemberichten. Deze bevinden zich onder `language/<code>/` binnen de XOOPS-kern en binnen elke module, als gewone PHP-bestanden vol met `define('_EEN_SLEUTEL', 'Een tekst');`-constanten. De UI-taal van een bezoeker wordt één keer gekozen (door de configuratie van de site, de browser-/sessievoorkeur van de bezoeker, of een `language`-queryparameter) en elke `_EEN_SLEUTEL`-constante die ergens op een pagina wordt gebruikt, wordt vervolgens uit dat ene pakket opgehaald. Dit is wat de meeste mensen bedoelen met "XOOPS vertalen" en dit is wat modulepakketten zoals `admin.php`, `main.php` en `modinfo.php` leveren.

2. **Content locales** — de taal/talen waarin een stuk *data* (een artikel, een categorie, een productbeschrijving) is geschreven. Dit heeft niets te maken met welk UI-taalpakket is geïnstalleerd. Een Duitstalige bezoeker kan een site bezoeken waarvan de interface in het Engels is, terwijl hij een artikel leest dat alleen in het Frans en Duits bestaat. XOOPS 2.8.0 lost dit probleem niet op kernniveau op — het is een aangelegenheid per module, en het is precies het probleem dat het patroon **Parallel Translation Tables (PTT)** bestaat om op te lossen.

Deze twee verwarren is de meest voorkomende fout bij het toevoegen van "meertalige ondersteuning" aan een module: het installeren van een Pools UI-taalpakket geeft een module **niet** de mogelijkheid om een Poolse versie van een nieuwsartikel op te slaan. Daarvoor is PTT nodig.

### 1.2 De traditionele (verouderde) aanpak: xLanguage-haakjestags

Vóór PTT sloegen veel XOOPS-modules meertalige inhoud op door elke taal samen te voegen in één enkel tekstveld met behulp van haakjestags, bijvoorbeeld:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Bij het renderen scande een hulpprogramma (xLanguage) de string, vond het blok dat overeenkwam met de huidige UI-taal, en toonde alleen dat blok. Dit werkt, maar het heeft echte kosten: elke rij groeit met elke taal die je toevoegt, er is geen manier om te weten welke talen daadwerkelijk aanwezig zijn zonder de hele string te parsen, database-indexering en volledige-tekstzoekopdrachten in één taal zijn onmogelijk, en het toevoegen van een geheel nieuwe taal betekent het bewerken van elke bestaande rij in plaats van simpelweg nieuwe rijen invoegen. `Xmf\Ptt\XLanguageParser` bestaat specifiek om dit verouderde haakjestag-formaat te lezen zodat er geleidelijk van kan worden weggemigreerd.

### 1.3 De moderne aanpak: Parallel Translation Tables (PTT)

PTT splitst elk vertaalbaar *ding* op in twee tabellen:

- Een **basistabel** met alles dat taalneutraal is: het numerieke ID, de slug/URL-sleutel, tijdstempels, publicatiestatus en externe sleutels naar andere basistabellen. Er is precies één basisrij per "ding", ongeacht in hoeveel talen het is vertaald.
- Een **vertaaltabel** met alles dat *wel* taalspecifiek is: titel, samenvatting, hoofdtekst, SEO-titel/-beschrijving. Er is één vertaalrij per paar (basisrij, locale) — evenveel rijen als je vertalingen hebt, en niet één meer.

De twee tabellen worden aan elkaar gekoppeld via het ID van de basisrij plus een `locale`-kolom, en een `UNIQUE KEY` over `(base_id, locale)` garandeert dat je nooit per ongeluk twee concurrerende vertalingen voor dezelfde taal kunt opslaan. Het toevoegen van een 33e taal aan een module die op deze manier is gebouwd, kost nul schemawijzigingen en nul wijzigingen aan bestaande rijen — het zijn simpelweg nieuwe vertaalrijen.

Bij het lezen bepaalt een **fallback-keten** welke vertaalrij daadwerkelijk aan een bezoeker wordt getoond: probeer eerst de exacte locale waarom de bezoeker vroeg; als die niet bestaat, probeer de basistaal van die locale (bijv. `de` voor een verzoek om `de_AT`); als die nog steeds niet bestaat, val terug op de geconfigureerde standaardtaal van de module, dan de standaardtaal van de site, en ten slotte een hardgecodeerde laatste toevlucht (`en_US`). De bezoeker ziet altijd *iets* zinnigs in plaats van een leeg veld, en redacteuren worden nooit gedwongen om alles in elke taal te vertalen vóór publicatie.

## Deel 2 — De PTT News-module: Architectuur en runtime-gedrag

`pttnews` is de daadwerkelijke referentie-implementatie van PTT in XOOPS 2.8.0 — een kleine nieuwsmodule (categorieën en artikelen) specifiek gebouwd om het patroon van begin tot eind te demonstreren, samen met de minimale module `pttdemo`.

### 2.1 Databaseschema

`pttnews` definieert vijf tabellen (zie `sql/mysql.sql`):

| Tabel                  | Rol                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Basistabel voor categorieën: `category_id`, `slug`, tijdstempels |
| `pttnews_category_tr`   | Vertalingen van categorieën: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Basistabel voor artikelen: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, tijdstempels |
| `pttnews_article_tr`    | Vertalingen van artikelen: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Het eigen **content-taalregister** van de module (zie hieronder)  |

Beide vertaaltabellen hebben een `UNIQUE KEY (parent_id, locale)`, precies zoals beschreven in deel 1.3, en beide gebruiken een `locale`-kolom die is verbreed naar `VARCHAR(35)`, zodat deze volledige BCP-47-tags kan bevatten zoals `pt_BR` of `zh_Hant`, niet alleen tweeletterige codes.

### 2.2 Het content-taalregister (`pttnews_locale`)

Dit is het deel dat verder gaat dan het minimale PTT-patroon, en het is de kern van hoe `pttnews` beheert *welke* content-talen bestaan. In plaats van een lijst van locales hard te coderen, slaat `pttnews` zijn eigen registertabel op: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Dit register is bewust onafhankelijk van welke XOOPS UI-taalpakketten zijn geïnstalleerd. Een sitebeheerder kan een "Bulgaarse" content-taal voor artikelen inschakelen, zelfs als er geen Bulgaars UI-taalpakket voor `pttnews` zelf is geïnstalleerd — bezoekers zouden dan Bulgaarse artikelteksten lezen binnen een Engelse (of andere) admin-/UI-omgeving. `ContentLocaleRepository::all()` kruist de geïnstalleerde UI-pakketten wel (via `InstalledLanguagePackDiscovery`, met terugval op het scannen van `language/*/global.php` als die service niet beschikbaar is) puur om elke rij te markeren met `ui_pack_available`, als een hint voor redacteuren — nooit als een beperking op welke content-talen zijn toegestaan.

`ContentLocaleService` is waar de regels van het register leven:

- **`select()`** kiest de ene beste locale om nu te renderen, in deze volgorde: de gevraagde tag, de basistaal van de gevraagde tag, de geconfigureerde standaard van de module, de standaard van de site, en ten slotte de hardgecodeerde `en_US`.
- **`chain()`** bouwt de *hele* geordende fallback-lijst in plaats van één winnaar — wordt gebruikt overal waar de UI meerdere vertaalrijen achter elkaar moet proberen (bijvoorbeeld bij het renderen van een lijst waarbij elk artikel een andere werkelijke taal beschikbaar kan hebben).
- **`assertNoFallbackCycles()`** loopt bij constructie door de `fallback_tag`-keten van elke rij en gooit een fout als twee locales naar elkaar terugvallen, waardoor wordt voorkomen dat een oneindige lus ooit de renderlaag bereikt.
- **`editorState()`** berekent precies welke locale-rijen een bewerkingsformulier moet tonen: elke locale die al een opgeslagen vertaling heeft, plus elke locale die de beheerder actief toevoegt, terwijl het nog steeds mogelijk blijft om een eerder gebruikte locale te bewerken, zelfs nadat een beheerder deze uitschakelt of uit het register verwijdert (`editorRows()` synthetiseert een placeholder-rij met de vlag `is_removed` voor verweesde vertalingen, zodat redacteuren nooit de toegang verliezen tot inhoud die technisch "onzichtbaar" is voor nieuwe bewerkingen).

`ContentLocaleContext::fromRequest()` is het ene toegangspunt dat de meeste front-end-pagina's gebruiken: het laadt het register, lost de module-standaard en site-standaard op, leest een eventuele `locale`-queryparameter-override, en levert één onveranderlijk object op met de opgeloste locale-tag plus een `links()`-hulpmethode die een kant-en-klare taalwisselaar produceert (één link per ingeschakelde locale, correct gemarkeerd als `active`, met `direction` al opgelost via `Xmf\I18n\Direction` voor talen die van rechts naar links worden geschreven, zoals Arabisch, Hebreeuws en Perzisch).

### 2.3 Vertaalde inhoud lezen

`Repository\NewsRepository` is waar basisrijen worden gejoind met vertaalrijen. Typische leesmethoden accepteren een gevraagde locale, lossen deze op via `ContentLocaleService`, en voeren een `LEFT JOIN` uit op de vertaaltabel op `(id, locale)`, met terugval naar de volgende locale in de keten wanneer de exacte join geen rij oplevert — dezelfde fallback-logica beschreven in deel 1.3, concreet toegepast op `pttnews_article_tr` en `pttnews_category_tr`.

`ContentPresenter` neemt vervolgens een ruwe gejoinde rij en zet deze om in iets dat een sjabloon direct kan gebruiken: het bouwt de artikel-/categorie-URL's (waarbij de opgeloste `locale` als queryparameter behouden blijft, zodat een bezoeker die expliciet een taal heeft gekozen daarin blijft bladeren), stelt `html_locale` in (locale-tag met underscores omgezet in koppeltekens, zoals vereist door het HTML-`lang`-attribuut), lost tekst-`direction` op voor het `dir="ltr|rtl"`-attribuut van het sjabloon, ontsmet de artikeltekst via de `MyTextSanitizer` en `HtmlSanitizer::purify()` van XOOPS, en formatteert de publicatietijdstempel.

`ArticleCoverageMatrix` bouwt de gegevens achter het admin-"vertaaldekking"-dashboard: voor elk artikel en elke geregistreerde locale rapporteert het of er daadwerkelijk een vertaalrij bestaat, en produceert een kant-en-klare bewerk-URL voor die specifieke artikel/locale-cel — de concrete implementatie van het admin-patroon "Translation Matrix" (één rij per contentitem, één kolom per locale).

### 2.4 Vertaalde inhoud bewerken

`Form\ArticleForm`, `Form\CategoryForm` en `Form\LocaleFieldset` bouwen de admin-bewerkingsschermen. In plaats van één plat formulier bestaat het bewerkingsscherm van een artikel uit de basisvelden (slug, categorie, publicatiestatus/-datum) plus een herhalend blok **locale-fieldset** — één blok per locale die momenteel in het spel is voor dat artikel, geproduceerd door `ContentLocaleService::editorState()`. Opslaan stuurt één update van de basistabel plus één upsert per ingediende vertaalrij (een invoeging als `(article_id, locale)` nog niet bestaat, een update als dat wel het geval is — dezelfde "upsert in de vertaaltabel"-stap die generiek wordt beschreven in de PTT-migratiegids).

### 2.5 Installatie, update en voorbeeldgegevens

`SchemaManager` beheert de levenscyclus van de database van de module. `ensure()` wordt aangeroepen zowel bij een verse installatie als bij elke module-update: het leest `sql/mysql.sql`, vergelijkt de CREATE TABLE-instructies met `information_schema` om te bepalen welke van de vijf tabellen daadwerkelijk ontbreken, en maakt alleen die aan — waardoor updates idempotent en niet-destructief zijn voor bestaande gegevens. Wanneer de tabel `pttnews_locale` zelf degene is die wordt aangemaakt (verse installatie, of een update vanaf een pre-registerversie van de module), zaait `ensure()` ook de vijf ingebouwde standaardwaarden (Engels, Duits, Arabisch, Frans, Spaans) via `ContentLocaleRepository::seedDefaultsIfEmpty()`, en roept afzonderlijk `seedMissingStoredLocales()` aan om ervoor te zorgen dat als er al vertaalrijen bestaan voor een locale die nog geen registervermelding heeft, die locale automatisch aan het register wordt toegevoegd in plaats van stilzwijgend ontoegankelijk te worden voor redacteuren. `ensureLocaleWidth()` verbreedt bovendien elke smallere verouderde `locale`-kolom die het vindt naar de huidige `VARCHAR(35)`, zodat oudere installaties in de toekomst veilig BCP-47-tags kunnen ontvangen.

`loadSamplesIfEmpty()` is de actie "Voorbeeldinhoud laden" die wordt getoond op het admin-dashboard (`_AM_PTTNEWS_SAMPLE_*`-constanten in `admin.php`): het laadt een kleine vaste set demo-categorieën en -artikelen, vertaald in de vijf ingebouwde locales, uit de YAML-fixture-bestanden onder `testdata/` — maar alleen als alle tabellen van de module nog volledig leeg zijn, zodat het nooit echte inhoud kan overschrijven.

## Deel 3 — Je eigen module converteren naar de PTT-architectuur

Op hoog niveau is het verplaatsen van een bestaande module van eentalige (of verouderde haakjestag-) opslag naar PTT zes stappen:

1. **Splits je schema.** Maak voor elke tabel die momenteel structurele en vertaalbare kolommen mengt een nieuwe `<tabel>_tr`-tabel aan met alleen de vertaalbare kolommen plus `locale`, en voeg een `UNIQUE KEY (parent_id, locale)` toe (met een `FOREIGN KEY ... ON DELETE CASCADE` terug naar de basistabel, als je opslagengine dit ondersteunt). Laat de resterende kolommen van de basistabel puur structureel: ID's, slugs, datums, statusvlaggen, externe sleutels.
2. **Modelleer beide helften in code.** Een basis-domeinklasse plus een vertaalklasse met `setTranslation()`/`getTranslation(string $locale)`, die de base/`_tr`-splitsing van `pttnews` weerspiegelt, voorkomt dat deze twee zorgen in elkaar overlopen.
3. **Voeg een vertaal-repository toe.** Eén methode om een vertaalrij te `upsert()`en (invoegen-of-bijwerken op de unieke sleutel `(parent_id, locale)`) en één om een enkele rij te `findExact()`en — dit is alles wat de persistentielaag nodig heeft om volledige CRUD op vertalingen te ondersteunen.
4. **Los locales op dezelfde manier op als `pttnews`.** Hergebruik `ContentLocaleService`/`ContentLocaleContext` rechtstreeks als je module afhankelijk kan zijn van `pttnews`, of herhaal dezelfde drie ideeën in je eigen module: een klein register van ingeschakelde content-talen met fallback-tags en gewichten, een `select()`/`chain()`-paar om één locale versus een volledige fallback-lijst op te lossen, en cyclusdetectie op `fallback_tag`. Hoe dan ook, `Xmf\Ptt\LocaleFallback::chain()` is beschikbaar als de generieke, module-onafhankelijke bouwsteen als je geen volledige registertabel nodig hebt.
5. **Migreer verouderde inhoud eenmalig, houd deze daarna als vangnet.** Als je module momenteel xLanguage-haakjestag-inhoud opslaat, voer deze dan door `Xmf\Ptt\XLanguageParser` in een eenmalig migratiescript om de nieuwe vertaaltabel te vullen, maar houd de oude kolom (alleen-lezen) minstens één release op zijn plaats, en val er alleen op terug wanneer er nog geen PTT-vertaalrij bestaat — verwijder nooit verouderde gegevens totdat je zeker weet dat alle rijen zijn gemigreerd.
6. **Werk je admin-UI als laatste bij.** Voeg een overzicht in "Translation Matrix"-stijl toe (één rij per item, één kolom per locale, à la `ArticleCoverageMatrix`) en een herhalend locale-fieldset-blok op elk bewerkingsformulier (à la `Form\LocaleFieldset`), zodat redacteuren in één oogopslag de dekking kunnen zien en een ontbrekende vertaling kunnen toevoegen zonder ernaar te hoeven zoeken.

De module `pttdemo` is het minimale skelet dat stappen 1-4 geïsoleerd toont, met bijna geen andere logica die afleidt; `pttnews` (deze module) is de realistische versie met categorieën, artikelen, een admin-dashboard, voorbeeldgegevens en het content-taalregister erbovenop; en de ontwikkelaarsgids (`docs/PTT_Migration_Guide.md`) plus de vertalersgids (`docs/Translators_Guide.md`) die bij deze module worden geleverd, behandelen hetzelfde terrein vanuit respectievelijk het perspectief van de ontwikkelaar en de vertaler. Alle drie samen lezen is de snelste weg om een echte module te converteren.
