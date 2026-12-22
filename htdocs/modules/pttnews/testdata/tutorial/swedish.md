# PTT News: En guide till flerspråkigt innehåll i XOOPS 2.8.0

## Del 1 — Hur XOOPS 2.8.0 hanterar flera språk

XOOPS har alltid separerat *gränssnittsspråk* från *innehåll*. Att förstå denna separation är nyckeln till allt annat i den här guiden.

### 1.1 Två olika typer av "språk" i XOOPS

XOOPS 2.8.0 hanterar faktiskt språk på två oberoende nivåer:

1. **UI-språkpaket** — de statiska, filbaserade översättningarna av etiketter, knappar och systemmeddelanden. Dessa finns under `language/<code>/` inuti XOOPS-kärnan och inuti varje modul, som vanliga PHP-filer fyllda med `define('_NÅGON_NYCKEL', 'Någon text');`-konstanter. En besökares UI-språk väljs en gång (av webbplatsens konfiguration, besökarens webbläsar-/sessionspreferens, eller en `language`-frågeparameter) och varje `_NÅGON_NYCKEL`-konstant som används var som helst på en sida hämtas sedan från just det paketet. Det är detta de flesta menar med "att översätta XOOPS", och det är detta modulpaket som `admin.php`, `main.php` och `modinfo.php` tillhandahåller.

2. **Innehållslokaler (content locales)** — det eller de språk som ett stycke *data* (en artikel, en kategori, en produktbeskrivning) är skrivet på. Detta har inget att göra med vilket UI-språkpaket som är installerat. En tysktalande besökare kan bläddra på en webbplats vars gränssnitt är på engelska, samtidigt som hen läser en artikel som bara finns på franska och tyska. XOOPS 2.8.0 löser inte detta problem på kärnnivå — det är en angelägenhet för varje enskild modul, och det är exakt det problem som mönstret **Parallel Translation Tables (PTT)** finns till för att lösa.

Att blanda ihop de två är det vanligaste misstaget när man lägger till "flerspråkigt stöd" i en modul: att installera ett polskt UI-språkpaket ger **inte** en modul förmågan att lagra en polsk version av en nyhetsartikel. Det kräver PTT.

### 1.2 Det traditionella (föråldrade) tillvägagångssättet: xLanguage-hakparentestaggar

Före PTT lagrade många XOOPS-moduler flerspråkigt innehåll genom att sammanfoga varje språk i ett enda textfält med hakparentestaggar, till exempel:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Vid rendering skannade en hjälpare (xLanguage) strängen, hittade blocket som matchade det aktuella UI-språket, och visade endast det blocket. Detta fungerar, men det har verkliga kostnader: varje rad växer med varje språk du lägger till, det finns inget sätt att veta vilka språk som faktiskt finns utan att analysera hela strängen, databasindexering och fulltextsökning på ett enda språk är omöjligt, och att lägga till ett helt nytt språk innebär att redigera varje befintlig rad istället för att helt enkelt infoga nya. `Xmf\Ptt\XLanguageParser` finns specifikt för att läsa detta föråldrade hakparentestag-format så att man kan migrera bort från det.

### 1.3 Det moderna tillvägagångssättet: Parallel Translation Tables (PTT)

PTT delar upp varje översättbar *sak* i två tabeller:

- En **bastabell (base table)** som innehåller allt som är språkneutralt: det numeriska ID:t, slug/URL-nyckeln, tidsstämplar, publiceringsstatus och främmande nycklar till andra bastabeller. Det finns exakt en basrad per "sak", oavsett hur många språk den har översatts till.
- En **översättningstabell (translation table)** som innehåller allt som *är* språkspecifikt: titel, sammanfattning, brödtext, SEO-titel/-beskrivning. Det finns en översättningsrad per par (basrad, locale) — exakt så många rader som du har översättningar, och inte en enda mer.

De två tabellerna binds samman av basradens ID plus en `locale`-kolumn, och en `UNIQUE KEY` över `(base_id, locale)` garanterar att du aldrig av misstag kan lagra två konkurrerande översättningar för samma språk. Att lägga till ett 33:e språk i en modul byggd på detta sätt kostar noll schemaändringar och noll ändringar av befintliga rader — det är helt enkelt nya översättningsrader.

Vid läsning avgör en **fallback-kedja** vilken översättningsrad som faktiskt visas för en besökare: prova först den exakta locale som besökaren begärde; om den inte finns, prova det basspråket för den locale (t.ex. `de` för en begäran om `de_AT`); om det fortfarande inte finns, återgå till modulens konfigurerade standardspråk, sedan webbplatsens standardspråk, och slutligen en hårdkodad sista utväg (`en_US`). Besökaren ser alltid *något* meningsfullt istället för ett tomt fält, och redaktörer tvingas aldrig att översätta allt till varje språk innan publicering.

## Del 2 — PTT News-modulen: Arkitektur och beteende vid körning

`pttnews` är XOOPS 2.8.0:s verkliga referensimplementation av PTT — en liten nyhetsmodul (kategorier och artiklar) byggd specifikt för att demonstrera mönstret från början till slut, tillsammans med den minimala modulen `pttdemo`.

### 2.1 Databasschema

`pttnews` definierar fem tabeller (se `sql/mysql.sql`):

| Tabell                  | Roll                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Bastabell för kategorier: `category_id`, `slug`, tidsstämplar |
| `pttnews_category_tr`   | Översättningar av kategorier: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Bastabell för artiklar: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, tidsstämplar |
| `pttnews_article_tr`    | Översättningar av artiklar: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Modulens eget **innehållsspråksregister** (se nedan)  |

Båda översättningstabellerna har en `UNIQUE KEY (parent_id, locale)`, exakt som beskrivs i del 1.3, och båda använder en `locale`-kolumn utökad till `VARCHAR(35)` så att den kan rymma fullständiga BCP-47-taggar som `pt_BR` eller `zh_Hant`, inte bara tvåbokstavskoder.

### 2.2 Innehållsspråksregistret (`pttnews_locale`)

Detta är den del som går utöver det minimala PTT-mönstret, och det är kärnan i hur `pttnews` hanterar *vilka* innehållsspråk som finns. Istället för att hårdkoda en lista med locales, lagrar `pttnews` sin egen registertabell: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Detta register är avsiktligt oberoende av vilka XOOPS UI-språkpaket som är installerade. En webbplatsadministratör kan aktivera ett "bulgariskt" innehållsspråk för artiklar även om inget bulgariskt UI-språkpaket för `pttnews` självt är installerat — besökare skulle då läsa bulgariska artikeltexter inom en engelsk (eller annan) admin-/UI-ram. `ContentLocaleRepository::all()` korsrefererar faktiskt de installerade UI-paketen (via `InstalledLanguagePackDiscovery`, med fallback till att skanna `language/*/global.php` om den tjänsten inte är tillgänglig) rent för att flagga varje rad med `ui_pack_available`, som en vink till redaktörer — aldrig som en begränsning av vilka innehållsspråk som är tillåtna.

`ContentLocaleService` är platsen där registrets regler finns:

- **`select()`** väljer den ena bästa locale att rendera just nu, genom att prova i ordning: den begärda taggen, basspråket för den begärda taggen, modulens konfigurerade standard, webbplatsens standard, och slutligen den hårdkodade `en_US`.
- **`chain()`** bygger den *hela* ordnade fallback-listan istället för en enda vinnare — används överallt där gränssnittet behöver prova flera översättningsrader i följd (till exempel vid rendering av en lista där varje artikel kan ha ett annat faktiskt språk tillgängligt).
- **`assertNoFallbackCycles()`** går igenom varje rads `fallback_tag`-kedja vid konstruktion och kastar ett undantag om två locales faller tillbaka på varandra, vilket förhindrar att en oändlig loop någonsin når renderingslagret.
- **`editorState()`** beräknar exakt vilka locale-rader ett redigeringsformulär bör visa: varje locale som redan har en sparad översättning, plus varje locale som administratören aktivt lägger till, samtidigt som det fortfarande går att redigera en tidigare använd locale även efter att en administratör inaktiverar eller tar bort den från registret (`editorRows()` syntetiserar en platshållarrad märkt `is_removed` för föräldralösa översättningar, så att redaktörer aldrig förlorar åtkomst till innehåll som tekniskt sett är "osynligt" för nya redigeringar).

`ContentLocaleContext::fromRequest()` är den enda ingångspunkt som de flesta frontend-sidor använder: den laddar registret, löser upp modulens standard och webbplatsens standard, läser eventuell `locale`-frågeparameter-överskrivning, och returnerar ett oföränderligt objekt som bär den upplösta locale-taggen plus en `links()`-hjälpmetod som producerar en renderingsklar språkväxlare (en länk per aktiverad locale, korrekt markerad som `active`, med `direction` redan upplöst via `Xmf\I18n\Direction` för höger-till-vänster-språk som arabiska, hebreiska och persiska).

### 2.3 Läsning av översatt innehåll

`Repository\NewsRepository` är platsen där basrader kopplas samman med översättningsrader. Typiska läsmetoder tar emot en begärd locale, löser upp den via `ContentLocaleService`, och utför en `LEFT JOIN` på översättningstabellen på `(id, locale)`, och faller tillbaka till nästa locale i kedjan när den exakta kopplingen inte ger någon rad — samma fallback-logik som beskrivs i del 1.3, konkret tillämpad på `pttnews_article_tr` och `pttnews_category_tr`.

`ContentPresenter` tar sedan en rå sammankopplad rad och förvandlar den till något som en mall kan använda direkt: den bygger artikel-/kategori-URL:erna (och bevarar den upplösta `locale` som en frågeparameter så att en besökare som uttryckligen valt ett språk fortsätter att bläddra i det), sätter `html_locale` (locale-tagg med understreck omvandlade till bindestreck, som HTML-attributet `lang` kräver), löser upp text-`direction` för mallens `dir="ltr|rtl"`-attribut, saniterar artikeltexten via XOOPS `MyTextSanitizer` och `HtmlSanitizer::purify()`, och formaterar publiceringstidsstämpeln.

`ArticleCoverageMatrix` bygger data bakom admin-instrumentpanelen för "översättningstäckning": för varje artikel och varje registrerad locale rapporterar den om en översättningsrad faktiskt finns, och genererar en användningsklar redigerings-URL för just den artikel/locale-cellen — den konkreta implementationen av admin-mönstret "Translation Matrix" (en rad per innehållsobjekt, en kolumn per locale).

### 2.4 Redigering av översatt innehåll

`Form\ArticleForm`, `Form\CategoryForm` och `Form\LocaleFieldset` bygger admin-redigeringsskärmarna. Istället för ett enda platt formulär består en artikels redigeringsskärm av basfälten (slug, kategori, publiceringsstatus/-datum) plus ett upprepande block av **locale fieldset** — ett block per locale som för närvarande är aktuellt för den artikeln, producerat av `ContentLocaleService::editorState()`. Att spara skickar en uppdatering av bastabellen plus en upsert per inskickad översättningsrad (en infogning om `(article_id, locale)` inte redan finns, en uppdatering om den gör det — samma "upsert i översättningstabellen"-steg som beskrivs generiskt i PTT-migreringsguiden).

### 2.5 Installation, uppdatering och exempeldata

`SchemaManager` äger modulens databaslivscykel. `ensure()` anropas både vid en nyinstallation och vid varje moduluppdatering: den läser `sql/mysql.sql`, jämför CREATE TABLE-satserna med `information_schema` för att ta reda på vilka av de fem tabellerna som faktiskt saknas, och skapar bara dessa — vilket gör uppdateringar idempotenta och icke-destruktiva för befintlig data. När själva tabellen `pttnews_locale` är den som skapas (nyinstallation, eller en uppdatering från en version av modulen före registret), sår `ensure()` också de fem inbyggda standardvärdena (engelska, tyska, arabiska, franska, spanska) via `ContentLocaleRepository::seedDefaultsIfEmpty()`, och anropar separat `seedMissingStoredLocales()` för att säkerställa att om översättningsrader redan finns för en locale som ännu inte har någon registerpost, läggs den locale automatiskt till i registret istället för att tyst bli otillgänglig för redaktörer. `ensureLocaleWidth()` breddar dessutom varje smalare äldre `locale`-kolumn den hittar till den nuvarande `VARCHAR(35)`, så att äldre installationer säkert kan ta emot BCP-47-taggar framöver.

`loadSamplesIfEmpty()` är åtgärden "Ladda exempelinnehåll" som visas på admin-instrumentpanelen (`_AM_PTTNEWS_SAMPLE_*`-konstanter i `admin.php`): den laddar en liten fast uppsättning demo-kategorier och -artiklar, översatta till de fem inbyggda locales, från YAML-fixture-filerna under `testdata/` — men bara om alla modulens tabeller fortfarande är helt tomma, så att den aldrig kan skriva över riktigt innehåll.

## Del 3 — Att konvertera din egen modul till PTT-arkitekturen

På en hög nivå är det att flytta en befintlig modul från enspråkig (eller föråldrad hakparentestag-) lagring till PTT sex steg:

1. **Dela upp ditt schema.** För varje tabell som för närvarande blandar strukturella och översättbara kolumner, skapa en ny `<tabell>_tr`-tabell som bara innehåller de översättbara kolumnerna plus `locale`, och lägg till en `UNIQUE KEY (parent_id, locale)` (med en `FOREIGN KEY ... ON DELETE CASCADE` tillbaka till bastabellen, om din lagringsmotor stöder det). Lämna bastabellens återstående kolumner som ren struktur: ID:n, slugs, datum, statusflaggor, främmande nycklar.
2. **Modellera båda halvorna i kod.** En bas-domänklass plus en översättningsklass med `setTranslation()`/`getTranslation(string $locale)`, som speglar `pttnews`s base/`_tr`-uppdelning, förhindrar att dessa två angelägenheter läcker in i varandra.
3. **Lägg till ett översättnings-repository.** En metod för att `upsert()`a en översättningsrad (infoga-eller-uppdatera på den unika nyckeln `(parent_id, locale)`) och en för att `findExact()`a en enskild rad — det är allt persistenslagret behöver för att stödja fullständig CRUD på översättningar.
4. **Lös upp locales på samma sätt som `pttnews`.** Antingen återanvänd `ContentLocaleService`/`ContentLocaleContext` direkt om din modul kan bero av `pttnews`, eller upprepa samma tre idéer i din egen modul: ett litet register över aktiverade innehållsspråk med fallback-taggar och vikter, ett `select()`/`chain()`-par för att lösa upp en enskild locale mot en fullständig fallback-lista, och cykeldetektering på `fallback_tag`. Hur som helst är `Xmf\Ptt\LocaleFallback::chain()` tillgänglig som en generisk, modul-oberoende byggsten om du inte behöver en fullständig registertabell.
5. **Migrera äldre innehåll en gång, behåll det sedan som ett skyddsnät.** Om din modul för närvarande lagrar xLanguage-hakparentestag-innehåll, kör det genom `Xmf\Ptt\XLanguageParser` i ett engångsmigreringsskript för att fylla den nya översättningstabellen, men behåll den gamla kolumnen på plats (skrivskyddad) i minst en utgåva, och falla bara tillbaka till den när det ännu inte finns någon PTT-översättningsrad — radera aldrig äldre data förrän du är säker på att alla rader har migrerats.
6. **Uppdatera ditt admin-UI sist.** Lägg till en översikt i "Translation Matrix"-stil (en rad per objekt, en kolumn per locale, à la `ArticleCoverageMatrix`) och ett upprepande locale-fieldset-block på varje redigeringsformulär (à la `Form\LocaleFieldset`) så att redaktörer kan se täckningen med en snabb blick och lägga till en saknad översättning utan att behöva leta efter den.

Modulen `pttdemo` är den minimala skelettstruktur som visar steg 1-4 isolerat med nästan ingen annan logik som distraherar från dem; `pttnews` (denna modul) är den realistiska versionen med kategorier, artiklar, en admin-instrumentpanel, exempeldata, och innehållsspråksregistret lagrat ovanpå; och utvecklarguiden (`docs/PTT_Migration_Guide.md`) plus översättarguiden (`docs/Translators_Guide.md`) som levereras med denna modul täcker samma mark ur utvecklarens respektive översättarens perspektiv. Att läsa alla tre tillsammans är den snabbaste vägen till att konvertera en verklig modul.
