# PTT News: Průvodce vícejazyčným obsahem v XOOPS 2.8.0

## Část 1 — Jak XOOPS 2.8.0 pracuje s více jazyky

XOOPS vždy odděloval *jazyk rozhraní* od *obsahu*. Pochopení tohoto rozdílu je klíčem ke všemu ostatnímu v tomto průvodci.

### 1.1 Dva různé druhy „jazyka“ v XOOPS

XOOPS 2.8.0 pracuje s jazykem na dvou nezávislých úrovních:

1. **Jazykové balíčky uživatelského rozhraní** — statické, souborově uložené překlady popisků, tlačítek a systémových zpráv. Nacházejí se v `language/<code>/` uvnitř jádra XOOPS i uvnitř každého modulu, jako obyčejné PHP soubory plné konstant `define('_NĚJAKÝ_KLÍČ', 'Nějaký text');`. Jazyk rozhraní návštěvníka je zvolen jednou (konfigurací webu, preferencí prohlížeče/relace návštěvníka, nebo parametrem dotazu `language`) a každá konstanta `_NĚJAKÝ_KLÍČ` použitá kdekoli na stránce je pak vyřešena z tohoto jednoho balíčku. To je to, co si většina lidí představí pod pojmem „přeložit XOOPS“, a přesně to poskytují balíčky modulů jako `admin.php`, `main.php` a `modinfo.php`.

2. **Jazyky obsahu (content locales)** — jazyk(y), ve kterých je napsán konkrétní *obsah* (článek, kategorie, popis produktu). Toto nemá nic společného s tím, jaký jazykový balíček uživatelského rozhraní je nainstalován. Německy mluvící návštěvník může procházet web, jehož rozhraní je v angličtině, a přitom číst článek, který existuje pouze ve francouzštině a němčině. XOOPS 2.8.0 tento problém neřeší na úrovni jádra — je to záležitost jednotlivých modulů, a je to přesně ten problém, který má řešit vzor **Paralelních překladových tabulek (Parallel Translation Tables, PTT)**.

Zaměňování těchto dvou věcí je nejčastější chybou při přidávání „vícejazyčné podpory“ do modulu: instalace polského jazykového balíčku rozhraní **neumožňuje** modulu ukládat polskou verzi zpravodajského článku. K tomu je potřeba PTT.

### 1.2 Tradiční (zastaralý) přístup: závorkové značky xLanguage

Před PTT řada modulů XOOPS ukládala vícejazyčný obsah spojením všech jazyků do jediného textového pole pomocí závorkových značek, například:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Při vykreslování pomocník (xLanguage) prohledal řetězec, našel blok odpovídající aktuálnímu jazyku rozhraní a zobrazil pouze tento blok. Funguje to, ale má to reálné náklady: každý řádek roste s každým přidaným jazykem, není možné zjistit, které jazyky jsou skutečně přítomny, aniž by se analyzoval celý řetězec, indexování databáze a fulltextové vyhledávání v jediném jazyce jsou nemožné a přidání zcela nového jazyka znamená úpravu každého existujícího řádku místo pouhého vložení nových. `Xmf\Ptt\XLanguageParser` existuje speciálně za účelem čtení tohoto zastaralého formátu závorkových značek, aby bylo možné se od něj postupně odklonit.

### 1.3 Moderní přístup: Paralelní překladové tabulky (PTT)

PTT rozděluje každou přeložitelnou *věc* do dvou tabulek:

- **Základní tabulka (base table)** obsahující vše, co je jazykově neutrální: číselné ID, slug/URL klíč, časová razítka, stav publikování a cizí klíče na jiné základní tabulky. Existuje přesně jeden základní řádek na „věc“, bez ohledu na to, do kolika jazyků byla přeložena.
- **Překladová tabulka (translation table)** obsahující vše, co je jazykově specifické: nadpis, souhrn, tělo textu, SEO nadpis/popis. Existuje jeden překladový řádek na dvojici (základní řádek, locale) — tolik řádků, kolik máte překladů, a ani o jeden více.

Obě tabulky jsou propojeny přes ID základního řádku a sloupec `locale`, přičemž `UNIQUE KEY` nad `(base_id, locale)` zaručuje, že nikdy nedojde k náhodnému uložení dvou konkurenčních překladů pro stejný jazyk. Přidání 33. jazyka do modulu postaveného tímto způsobem nestojí žádné změny schématu a žádné změny existujících řádků — jde jednoduše o nové překladové řádky.

Při čtení rozhoduje **řetězec záložních jazyků (fallback chain)**, který překladový řádek se ve skutečnosti návštěvníkovi zobrazí: nejprve zkusí přesný jazyk, o který návštěvník požádal; pokud neexistuje, zkusí základní jazyk daného locale (např. `de` pro požadavek `de_AT`); pokud stále neexistuje, přejde na výchozí jazyk nakonfigurovaný v modulu, poté na výchozí jazyk webu a nakonec na pevně danou poslední možnost (`en_US`). Návštěvník tak vždy vidí *něco* smysluplného místo prázdného pole a editoři nikdy nejsou nuceni přeložit vše do každého jazyka před publikováním.

## Část 2 — Modul PTT News: Architektura a chování za běhu

`pttnews` je reálná referenční implementace PTT pro XOOPS 2.8.0 — malý zpravodajský modul (kategorie a články) postavený speciálně za účelem demonstrace tohoto vzoru od začátku do konce, spolu s minimálním modulem `pttdemo`.

### 2.1 Databázové schéma

`pttnews` definuje pět tabulek (viz `sql/mysql.sql`):

| Tabulka                  | Role                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Základní tabulka pro kategorie: `category_id`, `slug`, časová razítka |
| `pttnews_category_tr`   | Překlady kategorií: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Základní tabulka pro články: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, časová razítka |
| `pttnews_article_tr`    | Překlady článků: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Vlastní **registr jazyků obsahu** modulu (viz níže)  |

Obě překladové tabulky mají `UNIQUE KEY (parent_id, locale)`, přesně jak je popsáno v části 1.3, a obě používají sloupec `locale` rozšířený na `VARCHAR(35)`, aby pojal plné značky BCP-47, jako `pt_BR` nebo `zh_Hant`, nejen dvoupísmenné kódy.

### 2.2 Registr jazyků obsahu (`pttnews_locale`)

Toto je část, která jde nad rámec minimálního vzoru PTT, a je to jádro toho, jak `pttnews` spravuje, *které* jazyky obsahu existují. Namísto pevného seznamu locale ukládá `pttnews` vlastní registrovou tabulku: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Tento registr je záměrně nezávislý na tom, které jazykové balíčky uživatelského rozhraní XOOPS jsou nainstalovány. Administrátor webu může povolit „bulharský“ jazyk obsahu pro články, i když pro samotný `pttnews` není nainstalován žádný bulharský jazykový balíček uživatelského rozhraní — návštěvníci by pak četli bulharské texty článků uvnitř anglického (nebo jiného) rozhraní administrace/UI. `ContentLocaleRepository::all()` skutečně křížově porovnává nainstalované balíčky UI (přes `InstalledLanguagePackDiscovery`, s návratem na procházení `language/*/global.php`, pokud tato služba není dostupná) čistě za účelem označení každého řádku příznakem `ui_pack_available`, jako nápovědu pro editory — nikdy jako omezení toho, jaké jazyky obsahu jsou povoleny.

`ContentLocaleService` je místo, kde žijí pravidla registru:

- **`select()`** vybere jediný nejlepší locale k okamžitému vykreslení, ve stanoveném pořadí: požadovaná značka, základní jazyk požadované značky, výchozí jazyk nakonfigurovaný v modulu, výchozí jazyk webu a nakonec pevně daný `en_US`.
- **`chain()`** sestaví *celý* seřazený seznam záložních jazyků místo jediného vítěze — používá se všude tam, kde UI potřebuje postupně zkusit více překladových řádků (například při vykreslování seznamu, kde každý článek může mít dostupný jiný skutečný jazyk).
- **`assertNoFallbackCycles()`** při konstrukci projde řetězec `fallback_tag` každého řádku a vyvolá výjimku, pokud se dva jazyky navzájem odkazují jako záložní, čímž zabrání tomu, aby se nekonečná smyčka někdy dostala do vykreslovací vrstvy.
- **`editorState()`** vypočítá přesně, které řádky locale by měl zobrazit editační formulář: každý locale, který již má uložený překlad, plus jakýkoli locale, který administrátor právě přidává, přičemž stále umožňuje upravovat dříve použitý locale i poté, co jej administrátor v registru zakáže nebo odstraní (`editorRows()` syntetizuje zástupný řádek s příznakem `is_removed` pro osiřelé překlady, aby editoři nikdy neztratili přístup k obsahu, který je technicky „neviditelný“ pro nové úpravy).

`ContentLocaleContext::fromRequest()` je jediný vstupní bod, který používá většina stránek na front-endu: načte registr, vyřeší výchozí jazyk modulu a webu, přečte případné přepsání přes parametr dotazu `locale` a vrátí jeden neměnný objekt nesoucí vyřešenou značku locale a pomocnou metodu `links()`, která vytvoří přepínač jazyků připravený k vykreslení (jeden odkaz na povolený locale, správně označený jako `active`, s `direction` již vyřešeným přes `Xmf\I18n\Direction` pro jazyky psané zprava doleva, jako arabština, hebrejština a perština).

### 2.3 Čtení přeloženého obsahu

`Repository\NewsRepository` je místo, kde jsou základní řádky spojovány s překladovými řádky. Typické čtecí metody přijímají požadovaný locale, vyřeší jej přes `ContentLocaleService` a provedou `LEFT JOIN` na překladovou tabulku podle `(id, locale)`, přičemž při neexistenci přesného spojení přejdou na další locale v řetězci — stejná logika záložních jazyků popsaná v části 1.3, konkrétně aplikovaná na `pttnews_article_tr` a `pttnews_category_tr`.

`ContentPresenter` pak vezme surový spojený řádek a promění jej v něco, co může šablona přímo použít: sestaví URL adresy článku/kategorie (zachovávající vyřešený `locale` jako parametr dotazu, aby návštěvník, který si explicitně zvolil jazyk, v něm mohl pokračovat), nastaví `html_locale` (značka locale s podtržítky nahrazenými pomlčkami, jak vyžaduje atribut HTML `lang`), vyřeší textovou `direction` pro atribut šablony `dir="ltr|rtl"`, sanitizuje tělo článku pomocí XOOPS `MyTextSanitizer` a `HtmlSanitizer::purify()` a formátuje časové razítko publikování.

`ArticleCoverageMatrix` sestavuje data za administrátorským dashboardem „pokrytí překladem“: pro každý článek a každý registrovaný locale hlásí, zda skutečně existuje překladový řádek, a vytváří připravenou URL pro úpravu pro konkrétní buňku článek/locale — konkrétní implementaci administrátorského vzoru „Translation Matrix“ (jeden řádek na obsahovou položku, jeden sloupec na locale).

### 2.4 Úprava přeloženého obsahu

`Form\ArticleForm`, `Form\CategoryForm` a `Form\LocaleFieldset` sestavují administrátorské obrazovky pro úpravy. Namísto jednoho plochého formuláře se editační obrazovka článku skládá ze základních polí (slug, kategorie, stav/datum publikování) plus opakujícího se bloku **locale fieldsetu** — jeden blok na každý locale, který je aktuálně v hře pro daný článek, vytvořený pomocí `ContentLocaleService::editorState()`. Uložení odešle jednu aktualizaci základní tabulky plus jeden upsert na každý odeslaný překladový řádek (vložení, pokud `(article_id, locale)` ještě neexistuje, aktualizaci, pokud existuje — stejný krok „upsert do překladové tabulky“ popsaný obecně v migračním průvodci PTT).

### 2.5 Instalace, aktualizace a ukázková data

`SchemaManager` spravuje životní cyklus databáze modulu. `ensure()` je volána jak při čerstvé instalaci, tak při každé aktualizaci modulu: čte `sql/mysql.sql`, porovnává příkazy CREATE TABLE s `information_schema`, aby zjistila, které z pěti tabulek skutečně chybí, a vytvoří pouze ty — čímž jsou aktualizace idempotentní a nedestruktivní vůči existujícím datům. Když je vytvářena samotná tabulka `pttnews_locale` (čerstvá instalace nebo aktualizace z verze modulu předcházející registru), `ensure()` také naplní pět vestavěných výchozích hodnot (angličtina, němčina, arabština, francouzština, španělština) pomocí `ContentLocaleRepository::seedDefaultsIfEmpty()` a samostatně volá `seedMissingStoredLocales()`, aby zajistila, že pokud již existují překladové řádky pro locale, které ještě nemá záznam v registru, je tento locale automaticky přidán do registru namísto toho, aby se tiše stal pro editory nedostupným. `ensureLocaleWidth()` navíc rozšíří jakýkoli užší starší sloupec `locale`, který najde, na aktuální `VARCHAR(35)`, takže starší instalace mohou bezpečně přijímat značky BCP-47 do budoucna.

`loadSamplesIfEmpty()` je akce „Načíst ukázkový obsah“ zobrazená v administrátorském dashboardu (konstanty `_AM_PTTNEWS_SAMPLE_*` v `admin.php`): načte malou pevnou sadu ukázkových kategorií a článků, přeloženou do pěti vestavěných locale, ze souborů YAML fixtures pod `testdata/` — ale pouze pokud jsou všechny tabulky modulu stále zcela prázdné, takže nikdy nemůže přepsat skutečný obsah.

## Část 3 — Převod vlastního modulu na architekturu PTT

Na vysoké úrovni je převod existujícího modulu z jednojazyčného (nebo zastaralého závorkového) úložiště na PTT šest kroků:

1. **Rozdělte své schéma.** Pro každou tabulku, která v současnosti míchá strukturální a přeložitelné sloupce, vytvořte novou tabulku `<tabulka>_tr` obsahující pouze přeložitelné sloupce plus `locale`, a přidejte `UNIQUE KEY (parent_id, locale)` (s `FOREIGN KEY ... ON DELETE CASCADE` zpět na základní tabulku, pokud to váš úložný engine podporuje). Zbývající sloupce základní tabulky ponechte jako čistou strukturu: ID, sluky, data, příznaky stavu, cizí klíče.
2. **Modelujte obě poloviny v kódu.** Základní doménová třída plus překladová třída s `setTranslation()`/`getTranslation(string $locale)`, zrcadlící rozdělení base/`_tr` v `pttnews`, brání tomu, aby se tyto dva zájmy navzájem prolínaly.
3. **Přidejte překladové úložiště (repository).** Jedna metoda `upsert()` pro překladový řádek (vložení nebo aktualizace podle unikátního klíče `(parent_id, locale)`) a jedna `findExact()` pro jeden řádek — to je vše, co vrstva perzistence potřebuje pro plné CRUD nad překlady.
4. **Řešte locale stejným způsobem jako `pttnews`.** Buď přímo znovu použijte `ContentLocaleService`/`ContentLocaleContext`, pokud váš modul může záviset na `pttnews`, nebo zopakujte stejné tři myšlenky ve vlastním modulu: malý registr povolených jazyků obsahu se záložními značkami a váhami, dvojici `select()`/`chain()` pro řešení jednoho locale versus celého záložního seznamu a detekci cyklů na `fallback_tag`. V obou případech je `Xmf\Ptt\LocaleFallback::chain()` k dispozici jako obecný, na modulu nezávislý stavební kámen, pokud nepotřebujete plnou registrovou tabulku.
5. **Migrujte starý obsah jednorázově, pak jej ponechte jako bezpečnostní síť.** Pokud váš modul aktuálně ukládá obsah se závorkovými značkami xLanguage, spusťte jej přes `Xmf\Ptt\XLanguageParser` v jednorázovém migračním skriptu, aby naplnil novou překladovou tabulku, ale ponechte starý sloupec na místě (jen pro čtení) alespoň na jedno vydání, s návratem k němu pouze tehdy, když ještě neexistuje žádný překladový řádek PTT — nikdy nemažte starší data, dokud si nejste jisti, že byly migrovány všechny řádky.
6. **Aktualizujte administrátorské UI jako poslední krok.** Přidejte přehled ve stylu „Translation Matrix“ (jeden řádek na položku, jeden sloupec na locale, à la `ArticleCoverageMatrix`) a opakující se blok locale fieldsetu na každý editační formulář (à la `Form\LocaleFieldset`), aby editoři viděli pokrytí na první pohled a mohli přidat chybějící překlad, aniž by po něm museli pátrat.

Modul `pttdemo` je minimální kostra ukazující kroky 1–4 izolovaně, téměř bez další logiky, která by od nich odváděla pozornost; `pttnews` (tento modul) je realistická verze s kategoriemi, články, administrátorským dashboardem, ukázkovými daty a registrem jazyků obsahu navrstveným navrch; a vývojářský průvodce (`docs/PTT_Migration_Guide.md`) spolu s průvodcem pro překladatele (`docs/Translators_Guide.md`), které jsou součástí tohoto modulu, pokrývají stejnou látku z pohledu vývojáře, respektive překladatele. Přečtení všech tří společně je nejrychlejší cestou k převodu skutečného modulu.
