# PTT News: Útmutató a többnyelvű tartalomhoz a XOOPS 2.8.0-ban

## 1. rész — Hogyan kezeli a XOOPS 2.8.0 a több nyelvet

A XOOPS mindig is elkülönítette a *felületi nyelvet* a *tartalomtól*. Ennek a különbségnek a megértése a kulcsa ennek az útmutatónak.

### 1.1 A "nyelv" két különböző fajtája a XOOPS-ban

A XOOPS 2.8.0 valójában két független rétegben kezeli a nyelvet:

1. **UI nyelvi csomagok** — a címkék, gombok és rendszerüzenetek statikus, fájl alapú fordításai. Ezek a `language/<code>/` alatt találhatók a XOOPS mag belsejében és minden modulban, egyszerű PHP fájlokként, tele `define('_VALAMI_KULCS', 'Valamilyen szöveg');` konstansokkal. A látogató UI nyelvét egyszer választják ki (a webhely konfigurációja, a látogató böngésző-/munkamenet-preferenciája, vagy egy `language` lekérdezési paraméter alapján), és minden oldalon bárhol használt `_VALAMI_KULCS` konstans ebből az egy csomagból oldódik fel. Ez az, amit a legtöbben "a XOOPS lefordítása" alatt értenek, és ezt biztosítják az olyan modulcsomagok, mint az `admin.php`, `main.php` és `modinfo.php`.

2. **Tartalmi nyelvi területek (content locales)** — az a nyelv vagy nyelvek, amelyeken egy *adat* darabja (egy cikk, egy kategória, egy termékleírás) íródott. Ennek semmi köze ahhoz, hogy melyik UI nyelvi csomag van telepítve. Egy német anyanyelvű látogató böngészhet egy olyan webhelyet, amelynek felülete angol, miközben olyan cikket olvas, amely csak franciául és németül létezik. A XOOPS 2.8.0 nem oldja meg ezt a problémát a mag szintjén — ez modulonkénti kérdés, és pontosan ez az a probléma, amelyet a **Párhuzamos fordítási táblák (Parallel Translation Tables, PTT)** minta megoldani hivatott.

A kettő összekeverése a leggyakoribb hiba a "többnyelvű támogatás" hozzáadásakor egy modulhoz: egy lengyel UI nyelvi csomag telepítése **nem** ad egy modulnak lehetőséget arra, hogy egy hírcikk lengyel változatát tárolja. Ehhez PTT szükséges.

### 1.2 A hagyományos (elavult) megközelítés: xLanguage szögletes zárójel-címkék

A PTT előtt sok XOOPS modul úgy tárolta a többnyelvű tartalmat, hogy minden nyelvet egyetlen szövegmezőbe fűzött össze szögletes zárójel-címkék segítségével, például:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Megjelenítéskor egy segédeszköz (xLanguage) átvizsgálta a karakterláncot, megkereste az aktuális UI nyelvnek megfelelő blokkot, és csak azt a blokkot jelenítette meg. Ez működik, de valódi költségei vannak: minden sor nő minden hozzáadott nyelvvel, nincs mód megtudni, mely nyelvek vannak ténylegesen jelen anélkül, hogy elemeznénk a teljes karakterláncot, az adatbázis-indexelés és a teljes szöveges keresés egyetlen nyelven lehetetlen, és egy teljesen új nyelv hozzáadása minden meglévő sor szerkesztését jelenti ahelyett, hogy egyszerűen új sorokat szúrnánk be. Az `Xmf\Ptt\XLanguageParser` kifejezetten azért létezik, hogy beolvassa ezt az elavult szögletes zárójel-címke formátumot, hogy el lehessen tőle migrálni.

### 1.3 A modern megközelítés: Párhuzamos fordítási táblák (PTT)

A PTT minden fordítható *dolgot* két táblára oszt:

- Egy **alaptábla (base table)**, amely mindent tartalmaz, ami nyelvsemleges: a numerikus azonosítót, a slug/URL kulcsot, időbélyegeket, közzétételi állapotot, és idegen kulcsokat más alaptáblákhoz. "Dolgonként" pontosan egy alapsor létezik, függetlenül attól, hogy hány nyelvre fordították le.
- Egy **fordítási tábla (translation table)**, amely mindent tartalmaz, ami *nyelvspecifikus*: cím, összefoglaló, törzsszöveg, SEO cím/leírás. Minden (alapsor, locale) párra egy fordítási sor jut — pontosan annyi sor, ahány fordításod van, egy sem több.

A két táblát az alapsor azonosítója plusz egy `locale` oszlop köti össze, és egy `(base_id, locale)` feletti `UNIQUE KEY` garantálja, hogy soha ne tárolhass véletlenül két versengő fordítást ugyanahhoz a nyelvhez. Egy 33. nyelv hozzáadása egy így felépített modulhoz nulla sémaváltozásba és nulla meglévő sorváltozásba kerül — egyszerűen csak új fordítási sorokról van szó.

Olvasáskor egy **visszaesési lánc (fallback chain)** dönti el, hogy melyik fordítási sort mutassák meg valójában a látogatónak: először a látogató által kért pontos locale-t próbálja meg; ha az nem létezik, akkor annak a locale-nak az alapnyelvét (pl. `de` egy `de_AT` kérésre); ha az sem létezik, visszatér a modul konfigurált alapértelmezett nyelvéhez, majd a webhely alapértelmezett nyelvéhez, végül egy keményen kódolt utolsó menedékhez (`en_US`). A látogató mindig lát *valami* értelmeset egy üres mező helyett, és a szerkesztők soha nincsenek arra kényszerítve, hogy mindent minden nyelvre lefordítsanak közzététel előtt.

## 2. rész — A PTT News modul: architektúra és futásidejű viselkedés

A `pttnews` a XOOPS 2.8.0 valós referencia-implementációja a PTT-nek — egy kis hírmodul (kategóriák és cikkek), amelyet kifejezetten azért építettek, hogy a mintát elejétől végig bemutassa, a minimális `pttdemo` modullal együtt.

### 2.1 Adatbázis-séma

A `pttnews` öt táblát határoz meg (lásd `sql/mysql.sql`):

| Tábla                  | Szerep                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Alaptábla kategóriákhoz: `category_id`, `slug`, időbélyegek |
| `pttnews_category_tr`   | Kategóriák fordításai: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Alaptábla cikkekhez: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, időbélyegek |
| `pttnews_article_tr`    | Cikkek fordításai: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | A modul saját **tartalmi nyelvi nyilvántartása** (lásd alább)  |

Mindkét fordítási tábla rendelkezik `UNIQUE KEY (parent_id, locale)`-lel, pontosan úgy, ahogy az 1.3. részben szerepel, és mindkettő `VARCHAR(35)`-re bővített `locale` oszlopot használ, hogy teljes BCP-47 címkéket tudjon tárolni, mint például `pt_BR` vagy `zh_Hant`, nem csak kétbetűs kódokat.

### 2.2 A tartalmi nyelvi nyilvántartás (`pttnews_locale`)

Ez az a rész, amely túlmutat a minimális PTT mintán, és ez a szíve annak, ahogyan a `pttnews` kezeli, hogy *mely* tartalmi nyelvek léteznek. Ahelyett, hogy a locale-ok listáját keményen kódolná, a `pttnews` saját nyilvántartási táblát tárol: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Ez a nyilvántartás szándékosan független attól, hogy mely XOOPS UI nyelvi csomagok vannak telepítve. Egy webhely-adminisztrátor engedélyezhet egy "bolgár" tartalmi nyelvet a cikkekhez, még akkor is, ha nincs telepítve bolgár UI nyelvi csomag magához a `pttnews`-hoz — a látogatók ekkor bolgár cikktörzseket olvasnának egy angol (vagy más) admin/UI keretrendszeren belül. A `ContentLocaleRepository::all()` valóban keresztellenőrzi a telepített UI csomagokat (az `InstalledLanguagePackDiscovery`-n keresztül, visszaesve a `language/*/global.php` átvizsgálására, ha ez a szolgáltatás nem érhető el) kizárólag azért, hogy minden sort megjelöljön `ui_pack_available` jelzővel, mint útmutatót a szerkesztők számára — soha nem korlátozásként arra nézve, hogy mely tartalmi nyelvek engedélyezettek.

A `ContentLocaleService` az a hely, ahol a nyilvántartás szabályai élnek:

- A **`select()`** kiválasztja az egyetlen legjobb locale-t az azonnali megjelenítéshez, sorrendben megpróbálva: a kért címkét, a kért címke alapnyelvét, a modul konfigurált alapértelmezését, a webhely alapértelmezését, végül a keményen kódolt `en_US`-t.
- A **`chain()`** felépíti a *teljes* rendezett visszaesési listát egyetlen győztes helyett — mindenhol használják, ahol a felületnek több fordítási sort kell sorban kipróbálnia (például egy lista megjelenítésekor, ahol minden cikknek más tényleges nyelve lehet elérhető).
- Az **`assertNoFallbackCycles()`** felépítéskor végigmegy minden sor `fallback_tag` láncán, és kivételt dob, ha két locale egymásra esik vissza, megakadályozva, hogy egy végtelen ciklus valaha elérje a megjelenítési réteget.
- Az **`editorState()`** pontosan kiszámítja, mely locale sorokat kell megjelenítenie egy szerkesztési űrlapnak: minden locale-t, amelynek már van mentett fordítása, plusz minden locale-t, amelyet az admin aktívan hozzáad, miközben továbbra is lehetővé teszi egy korábban használt locale szerkesztését még azután is, hogy egy adminisztrátor letiltja vagy eltávolítja azt a nyilvántartásból (az `editorRows()` egy `is_removed` jelzővel ellátott helyőrző sort szintetizál az árva fordításokhoz, hogy a szerkesztők soha ne veszítsék el a hozzáférést olyan tartalomhoz, amely technikailag "láthatatlan" az új szerkesztések számára).

A `ContentLocaleContext::fromRequest()` az az egyetlen belépési pont, amelyet a legtöbb frontend oldal használ: betölti a nyilvántartást, feloldja a modul alapértelmezését és a webhely alapértelmezését, beolvas egy esetleges `locale` lekérdezési paraméter felülbírálást, és visszaad egy megváltoztathatatlan objektumot, amely hordozza a feloldott locale címkét, plusz egy `links()` segédmetódust, amely egy renderelésre kész nyelvváltót állít elő (egy hivatkozás minden engedélyezett locale-hoz, helyesen `active`-ként megjelölve, a `direction`-nel, amelyet már feloldottak az `Xmf\I18n\Direction` segítségével a jobbról balra írt nyelvekhez, mint az arab, héber és perzsa).

### 2.3 Lefordított tartalom olvasása

A `Repository\NewsRepository` az a hely, ahol az alapsorokat összekapcsolják a fordítási sorokkal. A tipikus olvasási metódusok elfogadnak egy kért locale-t, feloldják azt a `ContentLocaleService`-en keresztül, és `LEFT JOIN`-t hajtanak végre a fordítási táblán `(id, locale)` szerint, visszaesve a lánc következő locale-jára, amikor a pontos join nem eredményez sort — ugyanaz a visszaesési logika, amelyet az 1.3. részben leírtak, konkrétan alkalmazva a `pttnews_article_tr`-re és a `pttnews_category_tr`-re.

A `ContentPresenter` ezután egy nyers, összekapcsolt sort vesz, és olyanná alakítja, amit egy sablon közvetlenül felhasználhat: felépíti a cikk/kategória URL-eket (megőrizve a feloldott `locale`-t lekérdezési paraméterként, hogy egy olyan látogató, aki kifejezetten kiválasztott egy nyelvet, továbbra is abban böngésszen), beállítja a `html_locale`-t (a locale címke aláhúzásjelekkel kötőjelekre cserélve, ahogy azt a HTML `lang` attribútuma megköveteli), feloldja a szöveg `direction`-jét a sablon `dir="ltr|rtl"` attribútumához, megtisztítja a cikk törzsét a XOOPS `MyTextSanitizer`-én és `HtmlSanitizer::purify()`-án keresztül, és formázza a közzétételi időbélyeget.

Az `ArticleCoverageMatrix` felépíti az admin "fordítási lefedettség" irányítópult mögötti adatokat: minden cikkhez és minden regisztrált locale-hoz jelenti, hogy létezik-e valóban fordítási sor, és előállít egy használatra kész szerkesztési URL-t az adott cikk/locale cellához — az admin "Translation Matrix" mintájának konkrét megvalósítása (egy sor tartalomelemenként, egy oszlop locale-onként).

### 2.4 Lefordított tartalom szerkesztése

A `Form\ArticleForm`, `Form\CategoryForm` és `Form\LocaleFieldset` építik fel az admin szerkesztőképernyőket. Egyetlen lapos űrlap helyett egy cikk szerkesztőképernyője az alapmezőkből (slug, kategória, közzétételi állapot/dátum) plusz egy ismétlődő **locale fieldset** blokkból áll — egy blokk minden olyan locale-hoz, amely jelenleg érintett az adott cikknél, amelyet a `ContentLocaleService::editorState()` állít elő. A mentés egy alaptábla-frissítést plusz egy upsertet küld minden beküldött fordítási sorhoz (beszúrás, ha az `(article_id, locale)` még nem létezik, frissítés, ha igen — ugyanaz az "upsert a fordítási táblába" lépés, amelyet a PTT migrációs útmutató általánosan leír).

### 2.5 Telepítés, frissítés és minta-adatok

A `SchemaManager` birtokolja a modul adatbázis-életciklusát. Az `ensure()`-t mind az új telepítéskor, mind minden modulfrissítéskor meghívják: beolvassa az `sql/mysql.sql`-t, összehasonlítja a CREATE TABLE utasításokat az `information_schema`-val, hogy megtalálja, az öt tábla közül melyik hiányzik valójában, és csak azokat hozza létre — ezáltal a frissítések idempotensek és nem destruktívak a meglévő adatokra nézve. Amikor maga a `pttnews_locale` tábla az, amelyet létrehoznak (új telepítés, vagy frissítés a modul nyilvántartás előtti verziójáról), az `ensure()` a `ContentLocaleRepository::seedDefaultsIfEmpty()`-n keresztül az öt beépített alapértelmezést (angol, német, arab, francia, spanyol) is elveti, és külön meghívja a `seedMissingStoredLocales()`-t, hogy biztosítsa, hogy ha már léteznek fordítási sorok egy olyan locale-hoz, amelynek még nincs nyilvántartási bejegyzése, az a locale automatikusan hozzáadódik a nyilvántartáshoz ahelyett, hogy csendben hozzáférhetetlenné válna a szerkesztők számára. Az `ensureLocaleWidth()` ezenkívül kibővíti az általa talált bármely szűkebb, elavult `locale` oszlopot az aktuális `VARCHAR(35)`-re, hogy a régebbi telepítések a jövőben biztonságosan fogadhassanak BCP-47 címkéket.

A `loadSamplesIfEmpty()` az admin irányítópulton megjelenő "Minta tartalom betöltése" művelet (`_AM_PTTNEWS_SAMPLE_*` konstansok az `admin.php`-ban): betölt egy kis, rögzített készletet demó kategóriákból és cikkekből, lefordítva az öt beépített locale-ra, a `testdata/` alatt található YAML fixture fájlokból — de csak akkor, ha a modul összes táblája még teljesen üres, így soha nem írhat felül valós tartalmat.

## 3. rész — A saját modulod átalakítása a PTT architektúrára

Magas szinten, egy meglévő modul egynyelvű (vagy elavult szögletes zárójel-címkés) tárolásból PTT-be való áthelyezése hat lépés:

1. **Oszd fel a sémádat.** Minden olyan táblához, amely jelenleg keveri a strukturális és fordítható oszlopokat, hozz létre egy új `<tábla>_tr` táblát, amely csak a fordítható oszlopokat tartalmazza plusz a `locale`-t, és adj hozzá egy `UNIQUE KEY (parent_id, locale)`-t (egy `FOREIGN KEY ... ON DELETE CASCADE`-del vissza az alaptáblához, ha a tárolómotorod ezt támogatja). Hagyd az alaptábla fennmaradó oszlopait tiszta struktúraként: azonosítók, slugok, dátumok, állapotjelzők, idegen kulcsok.
2. **Modellezd mindkét felét kódban.** Egy alap domain osztály plusz egy fordítási osztály `setTranslation()`/`getTranslation(string $locale)`-lel, amely tükrözi a `pttnews` base/`_tr` felosztását, megakadályozza, hogy ez a két aggály egymásba szivárogjon.
3. **Adj hozzá egy fordítási repository-t.** Egy metódus egy fordítási sor `upsert()`-jéhez (beszúrás-vagy-frissítés a `(parent_id, locale)` egyedi kulcson) és egy a `findExact()`-hoz egyetlen sorra — ez minden, amire a perzisztencia rétegnek szüksége van a fordításokon végzett teljes CRUD támogatásához.
4. **Old fel a locale-okat ugyanúgy, mint a `pttnews`.** Vagy közvetlenül újra használd a `ContentLocaleService`/`ContentLocaleContext`-et, ha a modulod függhet a `pttnews`-tól, vagy ismételd meg ugyanazt a három gondolatot a saját modulodban: egy kis nyilvántartás az engedélyezett tartalmi nyelvekről visszaesési címkékkel és súlyokkal, egy `select()`/`chain()` pár egyetlen locale feloldásához egy teljes visszaesési listával szemben, és ciklusfelismerés a `fallback_tag`-en. Bárhogy is, az `Xmf\Ptt\LocaleFallback::chain()` elérhető általános, moduldl-független építőelemként, ha nincs szükséged teljes nyilvántartási táblára.
5. **Migráld egyszer az elavult tartalmat, majd tartsd meg biztonsági hálóként.** Ha a modulod jelenleg xLanguage szögletes zárójel-címkés tartalmat tárol, futtasd át egy egyszeri migrációs szkriptben az `Xmf\Ptt\XLanguageParser`-en, hogy feltöltsd az új fordítási táblát, de tartsd meg a régi oszlopot a helyén (csak olvasásra) legalább egy kiadásig, csak akkor esve vissza rá, amikor még nem létezik PTT fordítási sor — soha ne törölj elavult adatokat, amíg nem vagy biztos abban, hogy minden sort migráltak.
6. **Utoljára frissítsd az admin felületedet.** Adj hozzá egy "Translation Matrix" stílusú áttekintést (egy sor elemenként, egy oszlop locale-onként, az `ArticleCoverageMatrix` mintájára) és egy ismétlődő locale-fieldset blokkot minden szerkesztési űrlapon (a `Form\LocaleFieldset` mintájára), hogy a szerkesztők egy pillantással láthassák a lefedettséget, és hozzáadhassanak egy hiányzó fordítást anélkül, hogy keresniük kellene azt.

A `pttdemo` modul a minimális vázlat, amely elszigetelten mutatja be az 1-4. lépéseket, szinte semmilyen más logikával, ami elvonná a figyelmet róluk; a `pttnews` (ez a modul) a realisztikus verzió kategóriákkal, cikkekkel, admin irányítópulttal, minta-adatokkal, és a rétegzett tartalmi nyelvi nyilvántartással a tetején; a fejlesztői útmutató (`docs/PTT_Migration_Guide.md`) plusz a fordítói útmutató (`docs/Translators_Guide.md`), amelyek ehhez a modulhoz mellékelve vannak, ugyanazt a terepet fedik le a fejlesztő, illetve a fordító szemszögéből. Mindhárom együttes elolvasása a leggyorsabb út egy valódi modul átalakításához.
