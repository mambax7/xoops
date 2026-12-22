# PTT News: Opas monikieliseen sisältöön XOOPS 2.8.0:ssa

## Osa 1 — Miten XOOPS 2.8.0 käsittelee useita kieliä

XOOPS on aina erottanut *käyttöliittymän kielen* *sisällöstä*. Tämän eron ymmärtäminen on avain kaikkeen muuhun tässä oppaassa.

### 1.1 Kaksi erilaista "kielen" käsitettä XOOPS:ssa

XOOPS 2.8.0 käsittelee kieltä itse asiassa kahdella toisistaan riippumattomalla tasolla:

1. **Käyttöliittymän kielipaketit** — staattiset, tiedostopohjaiset käännökset otsikoista, painikkeista ja järjestelmäviesteistä. Ne sijaitsevat hakemistossa `language/<code>/` XOOPS-ytimen sisällä ja jokaisen moduulin sisällä, tavallisina PHP-tiedostoina täynnä `define('_JOKIN_AVAIN', 'Jotain tekstiä');` -vakioita. Vierailijan käyttöliittymän kieli valitaan kerran (sivuston asetusten, vierailijan selain-/istuntoasetuksen tai `language`-kyselyparametrin perusteella), ja jokainen sivulla käytetty `_JOKIN_AVAIN`-vakio ratkaistaan tästä yhdestä paketista. Tämä on se, mitä useimmat tarkoittavat sanoessaan "XOOPS:in kääntäminen", ja tätä tarjoavat moduulipaketit kuten `admin.php`, `main.php` ja `modinfo.php`.

2. **Sisällön kielialueet (content locales)** — kieli tai kielet, joilla jokin *data* (artikkeli, kategoria, tuotekuvaus) on kirjoitettu. Tällä ei ole mitään tekemistä sen kanssa, mikä käyttöliittymän kielipaketti on asennettu. Saksankielinen vierailija saattaa selata sivustoa, jonka käyttöliittymä on englanniksi, mutta lukea artikkelia, joka on olemassa vain ranskaksi ja saksaksi. XOOPS 2.8.0 ei ratkaise tätä ongelmaa ydintasolla — se on moduulikohtainen asia, ja se on juuri se ongelma, jota **rinnakkaisten käännöstaulukoiden (Parallel Translation Tables, PTT)** malli on olemassa ratkaisemaan.

Näiden kahden sekoittaminen on yleisin virhe "monikielisen tuen" lisäämisessä moduuliin: puolalaisen käyttöliittymän kielipaketin asentaminen **ei** anna moduulille kykyä tallentaa uutisartikkelin puolankielistä versiota. Siihen tarvitaan PTT.

### 1.2 Perinteinen (vanhentunut) lähestymistapa: xLanguage-hakasulkumerkinnät

Ennen PTT:tä monet XOOPS-moduulit tallensivat monikielisen sisällön yhdistämällä jokaisen kielen yhteen tekstikenttään hakasulkumerkintöjen avulla, esimerkiksi:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Renderöinnin aikana apuohjelma (xLanguage) skannasi merkkijonon, löysi nykyistä käyttöliittymän kieltä vastaavan lohkon ja näytti vain sen lohkon. Tämä toimii, mutta sillä on todellisia kustannuksia: jokainen rivi kasvaa jokaisen lisätyn kielen myötä, ei ole mitään tapaa tietää, mitkä kielet ovat todella läsnä ilman koko merkkijonon jäsentämistä, tietokannan indeksointi ja kokotekstihaku yhdellä kielellä ovat mahdottomia, ja täysin uuden kielen lisääminen tarkoittaa jokaisen olemassa olevan rivin muokkaamista pelkän uusien rivien lisäämisen sijaan. `Xmf\Ptt\XLanguageParser` on olemassa nimenomaan tämän vanhentuneen hakasulkumerkintämuodon lukemiseksi, jotta siitä voidaan siirtyä pois.

### 1.3 Moderni lähestymistapa: rinnakkaiset käännöstaulukot (PTT)

PTT jakaa jokaisen käännettävän *asian* kahteen tauluun:

- **Perustaulu (base table)**, joka sisältää kaiken kieliriippumattoman: numeerisen tunnisteen, slugin/URL-avaimen, aikaleimat, julkaisutilan ja viiteavaimet muihin perustauluihin. Jokaista "asiaa" kohden on täsmälleen yksi perusrivi, riippumatta siitä, kuinka moneen kieleen se on käännetty.
- **Käännöstaulu (translation table)**, joka sisältää kaiken, mikä *on* kielikohtaista: otsikko, tiivistelmä, leipäteksti, SEO-otsikko/-kuvaus. Jokaista paria (perusrivi, kielialue) kohden on yksi käännösrivi — yhtä monta riviä kuin käännöksiä on, eikä yhtään enempää.

Nämä kaksi taulua on sidottu yhteen perusrivin tunnisteen ja `locale`-sarakkeen avulla, ja `UNIQUE KEY` sarakkeiden `(base_id, locale)` yli takaa, ettei samalle kielelle voi koskaan vahingossa tallentaa kahta kilpailevaa käännöstä. 33. kielen lisääminen tällä tavalla rakennettuun moduuliin ei maksa yhtään skeeman muutosta eikä yhtään muutosta olemassa oleviin riveihin — se on yksinkertaisesti uusia käännösrivejä.

Luettaessa **varajärjestelmä (fallback chain)** päättää, mikä käännösrivi todella näytetään vierailijalle: kokeile ensin täsmälleen sitä kielialuetta, jota vierailija pyysi; jos sitä ei ole, kokeile kyseisen kielialueen perustaita kieltä (esim. `de` pyynnölle `de_AT`); jos sitäkään ei ole, siirry moduulin määritettyyn oletuskieleen, sitten sivuston oletuskieleen ja lopulta kovakoodattuun viimeiseen keinoon (`en_US`). Vierailija näkee aina *jotain* järkevää tyhjän kentän sijaan, eikä toimittajia koskaan pakoteta kääntämään kaikkea jokaiselle kielelle ennen julkaisua.

## Osa 2 — PTT News -moduuli: arkkitehtuuri ja ajonaikainen toiminta

`pttnews` on XOOPS 2.8.0:n todellinen PTT:n referenssitoteutus — pieni uutismoduuli (kategoriat ja artikkelit), joka on rakennettu nimenomaan havainnollistamaan mallia alusta loppuun, yhdessä minimaalisen `pttdemo`-moduulin kanssa.

### 2.1 Tietokantaskeema

`pttnews` määrittää viisi taulua (katso `sql/mysql.sql`):

| Taulu                  | Rooli                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Perustaulu kategorioille: `category_id`, `slug`, aikaleimat |
| `pttnews_category_tr`   | Kategorioiden käännökset: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Perustaulu artikkeleille: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, aikaleimat |
| `pttnews_article_tr`    | Artikkeleiden käännökset: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Moduulin oma **sisällön kielialuerekisteri** (katso alla)  |

Molemmilla käännöstauluilla on `UNIQUE KEY (parent_id, locale)`, täsmälleen kuten osassa 1.3 on kuvattu, ja molemmat käyttävät `locale`-saraketta, joka on laajennettu muotoon `VARCHAR(35)`, jotta se voi sisältää täydet BCP-47-tunnisteet kuten `pt_BR` tai `zh_Hant`, ei vain kaksikirjaimisia koodeja.

### 2.2 Sisällön kielialuerekisteri (`pttnews_locale`)

Tämä on se osa, joka menee minimaalista PTT-mallia pidemmälle, ja se on ydin siinä, miten `pttnews` hallitsee, *mitä* sisällön kielialueita on olemassa. Sen sijaan, että kielialueiden luettelo olisi kovakoodattu, `pttnews` tallentaa oman rekisteritaulunsa: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Tämä rekisteri on tarkoituksella riippumaton siitä, mitkä XOOPS:in käyttöliittymän kielipaketit on asennettu. Sivuston ylläpitäjä voi ottaa käyttöön "bulgarian" sisällön kielen artikkeleille, vaikka `pttnews`-moduulille itselleen ei olisi asennettu bulgarialaista käyttöliittymän kielipakettia — vierailijat lukisivat tällöin bulgariankielisiä artikkelitekstejä englanninkielisen (tai muun) admin-/käyttöliittymäkehyksen sisällä. `ContentLocaleRepository::all()` ristiviittaa asennettuihin käyttöliittymäpaketteihin (`InstalledLanguagePackDiscovery`:n kautta, ja palaa skannaamaan `language/*/global.php`, jos tämä palvelu ei ole käytettävissä) puhtaasti merkitäkseen jokaisen rivin lipulla `ui_pack_available`, vihjeenä toimittajille — ei koskaan rajoituksena sille, mitkä sisällön kielialueet ovat sallittuja.

`ContentLocaleService` on paikka, jossa rekisterin säännöt elävät:

- **`select()`** valitsee yhden parhaan kielialueen renderöitäväksi juuri nyt, kokeilemalla järjestyksessä: pyydettyä tunnistetta, pyydetyn tunnisteen perustaita kieltä, moduulin määritettyä oletusta, sivuston oletusta ja lopuksi kovakoodattua `en_US`:ää.
- **`chain()`** rakentaa *koko* järjestetyn varalistan yhden voittajan sijaan — käytetään kaikkialla, missä käyttöliittymän täytyy kokeilla useita käännösrivejä peräkkäin (esimerkiksi renderöitäessä luetteloa, jossa jokaisella artikkelilla saattaa olla eri todellinen kieli saatavilla).
- **`assertNoFallbackCycles()`** käy rakentamisen yhteydessä läpi jokaisen rivin `fallback_tag`-ketjun ja heittää poikkeuksen, jos kaksi kielialuetta palautuvat toisiinsa, mikä estää äärettömän silmukan koskaan saavuttamasta renderöintikerrosta.
- **`editorState()`** laskee tarkalleen, mitkä kielialuerivit muokkauslomakkeen tulisi näyttää: jokainen kielialue, jolla on jo tallennettu käännös, sekä jokainen kielialue, jota ylläpitäjä aktiivisesti lisää, samalla kun edelleen sallitaan aiemmin käytetyn kielialueen muokkaaminen, vaikka ylläpitäjä poistaisi sen käytöstä tai rekisteristä (`editorRows()` synteesoi paikkamerkkirivin `is_removed`-lipulla orvoille käännöksille, jotta toimittajat eivät koskaan menetä pääsyä sisältöön, joka on teknisesti "näkymätön" uusille muokkauksille).

`ContentLocaleContext::fromRequest()` on se yksi sisäänmenopiste, jota useimmat etusivut käyttävät: se lataa rekisterin, ratkaisee moduulin oletuksen ja sivuston oletuksen, lukee mahdollisen `locale`-kyselyparametrin ohituksen ja palauttaa yhden muuttumattoman olion, joka kantaa ratkaistun kielialuetunnisteen sekä `links()`-apumetodin, joka tuottaa renderöintivalmiin kielenvaihtajan (yksi linkki per käytössä oleva kielialue, oikein merkitty `active`-tilaan, jonka `direction` on jo ratkaistu `Xmf\I18n\Direction`:in kautta oikealta vasemmalle kirjoitettaville kielille, kuten arabialle, hepredalle ja persialle).

### 2.3 Käännetyn sisällön lukeminen

`Repository\NewsRepository` on paikka, jossa perusrivit yhdistetään käännösriveihin. Tyypilliset lukumenetelmät ottavat vastaan pyydetyn kielialueen, ratkaisevat sen `ContentLocaleService`:n kautta ja suorittavat `LEFT JOIN`:in käännöstauluun sarakkeilla `(id, locale)`, palaten ketjun seuraavaan kielialueeseen, kun täsmällinen liitos ei tuota riviä — sama varajärjestelmän logiikka, joka on kuvattu osassa 1.3, sovellettuna konkreettisesti tauluihin `pttnews_article_tr` ja `pttnews_category_tr`.

`ContentPresenter` ottaa sitten raa'an yhdistetyn rivin ja muuttaa sen joksikin, jota mallipohja voi käyttää suoraan: se rakentaa artikkelin/kategorian URL-osoitteet (säilyttäen ratkaistun `locale`-arvon kyselyparametrina, jotta vierailija, joka on nimenomaisesti valinnut kielen, jatkaa selaamista sillä), asettaa `html_locale`-arvon (kielialuetunniste, jossa alaviivat on muutettu yhdysmerkeiksi, kuten HTML:n `lang`-attribuutti vaatii), ratkaisee tekstin `direction`-suunnan mallipohjan `dir="ltr|rtl"`-attribuuttia varten, puhdistaa artikkelin rungon XOOPS:in `MyTextSanitizer`:in ja `HtmlSanitizer::purify()`:n kautta, ja muotoilee julkaisun aikaleiman.

`ArticleCoverageMatrix` rakentaa datan admin-hallintapaneelin "käännöskattavuus"-näkymän taakse: jokaiselle artikkelille ja jokaiselle rekisteröidylle kielialueelle se raportoi, onko käännösrivi todella olemassa, ja tuottaa käyttövalmiin muokkaus-URL:n kyseiselle artikkeli/kielialue-solulle — konkreettisen toteutuksen admin-mallista "Translation Matrix" (yksi rivi per sisältökohde, yksi sarake per kielialue).

### 2.4 Käännetyn sisällön muokkaaminen

`Form\ArticleForm`, `Form\CategoryForm` ja `Form\LocaleFieldset` rakentavat admin-muokkausnäkymät. Sen sijaan, että olisi yksi tasainen lomake, artikkelin muokkausnäkymä koostuu peruskentistä (slug, kategoria, julkaisutila/-päivämäärä) sekä toistuvasta **kielialueen fieldset**-lohkosta — yksi lohko per kielialue, joka on tällä hetkellä mukana kyseisessä artikkelissa, tuotettuna `ContentLocaleService::editorState()`:n toimesta. Tallentaminen lähettää yhden perustaulun päivityksen sekä yhden upsertin per lähetetty käännösrivi (lisäys, jos `(article_id, locale)` ei vielä ole olemassa, päivitys, jos on — sama "upsert käännöstauluun" -vaihe, joka on kuvattu yleisesti PTT-migraatio-oppaassa).

### 2.5 Asennus, päivitys ja esimerkkidata

`SchemaManager` omistaa moduulin tietokannan elinkaaren. `ensure()`-metodia kutsutaan sekä uudessa asennuksessa että jokaisessa moduulipäivityksessä: se lukee tiedoston `sql/mysql.sql`, vertaa CREATE TABLE -lauseita `information_schema`:aan selvittääkseen, mitkä viidestä taulusta todella puuttuvat, ja luo vain ne — mikä tekee päivityksistä idempotentteja eikä tuhoisia olemassa olevalle datalle. Kun itse taulu `pttnews_locale` on se, joka luodaan (uusi asennus tai päivitys moduulin esirekisteriversiosta), `ensure()` myös kylvää viisi sisäänrakennettua oletusta (englanti, saksa, arabia, ranska, espanja) `ContentLocaleRepository::seedDefaultsIfEmpty()`:n kautta, ja kutsuu erikseen `seedMissingStoredLocales()`:ia varmistaakseen, että jos käännösrivejä on jo olemassa kielialueelle, jolla ei vielä ole rekisterimerkintää, kyseinen kielialue lisätään automaattisesti rekisteriin sen sijaan, että se muuttuisi hiljaisesti toimittajille saavuttamattomaksi. `ensureLocaleWidth()` lisäksi laajentaa minkä tahansa kapeamman vanhentuneen `locale`-sarakkeen, jonka se löytää, nykyiseen `VARCHAR(35)`-muotoon, jotta vanhemmat asennukset voivat turvallisesti vastaanottaa BCP-47-tunnisteita jatkossa.

`loadSamplesIfEmpty()` on admin-hallintapaneelissa näkyvä "Lataa esimerkkisisältö" -toiminto (`_AM_PTTNEWS_SAMPLE_*`-vakiot tiedostossa `admin.php`): se lataa pienen kiinteän joukon esittelykategorioita ja -artikkeleita, käännettynä viidelle sisäänrakennetulle kielialueelle, YAML-fixture-tiedostoista hakemiston `testdata/` alta — mutta vain, jos kaikki moduulin taulut ovat edelleen täysin tyhjiä, joten se ei koskaan voi kirjoittaa todellisen sisällön päälle.

## Osa 3 — Oman moduulin muuntaminen PTT-arkkitehtuuriin

Yleisellä tasolla olemassa olevan moduulin siirtäminen yksikielisestä (tai vanhentuneesta hakasulkumerkintä-) tallennuksesta PTT:hen on kuusi vaihetta:

1. **Jaa skeemasi.** Jokaiselle taululle, joka tällä hetkellä sekoittaa rakenteellisia ja käännettäviä sarakkeita, luo uusi `<taulu>_tr`-taulu, joka sisältää vain käännettävät sarakkeet ja `locale`-sarakkeen, ja lisää `UNIQUE KEY (parent_id, locale)` (sekä `FOREIGN KEY ... ON DELETE CASCADE` takaisin perustauluun, jos tallennusmoottorisi tukee sitä). Jätä perustaulun jäljelle jäävät sarakkeet puhtaaksi rakenteeksi: tunnisteet, slugit, päivämäärät, tilaliput, viiteavaimet.
2. **Mallinna molemmat puoliskot koodissa.** Perusdomeeniluokka sekä käännösluokka, jossa on `setTranslation()`/`getTranslation(string $locale)`, joka heijastaa `pttnews`:in base/`_tr`-jakoa, estää näitä kahta huolenaihetta vuotamasta toisiinsa.
3. **Lisää käännösrepositorio.** Yksi metodi käännösrivin `upsert()`-toimintoon (lisäys-tai-päivitys uniikilla avaimella `(parent_id, locale)`) ja yksi yksittäisen rivin `findExact()`-toimintoon — tämä on kaikki, mitä pysyvyyskerros tarvitsee tukeakseen täyttä CRUD:ia käännöksissä.
4. **Ratkaise kielialueet samalla tavalla kuin `pttnews`.** Käytä joko suoraan uudelleen `ContentLocaleService`:ä/`ContentLocaleContext`:ia, jos moduulisi voi olla riippuvainen `pttnews`:sta, tai toista samat kolme ideaa omassa moduulissasi: pieni rekisteri käytössä olevista sisällön kielialueista varatunnisteineen ja painoineen, `select()`/`chain()`-pari yhden kielialueen ratkaisemiseksi verrattuna koko varalistaan, ja syklien tunnistus `fallback_tag`:lla. Joka tapauksessa `Xmf\Ptt\LocaleFallback::chain()` on saatavilla yleisenä, moduulista riippumattomana rakennuspalikkana, jos et tarvitse täyttä rekisteritaulua.
5. **Migroi vanha sisältö kerran, säilytä se sitten turvaverkkona.** Jos moduulisi tallentaa tällä hetkellä xLanguage-hakasulkumerkintäsisältöä, aja se `Xmf\Ptt\XLanguageParser`:in läpi kertaluontoisessa migraatioskriptissä uuden käännöstaulun täyttämiseksi, mutta säilytä vanha sarake paikallaan (vain luku -tilassa) vähintään yhden julkaisun ajan, palaten siihen vain silloin, kun PTT-käännösriviä ei vielä ole olemassa — älä koskaan poista vanhaa dataa, ennen kuin olet varma, että kaikki rivit on migroitu.
6. **Päivitä admin-käyttöliittymäsi viimeisenä.** Lisää "Translation Matrix" -tyylinen yleiskatsaus (yksi rivi per kohde, yksi sarake per kielialue, à la `ArticleCoverageMatrix`) ja toistuva kielialueen fieldset-lohko jokaiselle muokkauslomakkeelle (à la `Form\LocaleFieldset`), jotta toimittajat näkevät kattavuuden yhdellä silmäyksellä ja voivat lisätä puuttuvan käännöksen ilman, että heidän täytyy etsiä sitä.

`pttdemo`-moduuli on minimaalinen runko, joka näyttää vaiheet 1–4 eristettynä ilman juurikaan muuta logiikkaa häiritsemässä niitä; `pttnews` (tämä moduuli) on realistinen versio, jossa on kategorioita, artikkeleita, admin-hallintapaneeli, esimerkkidataa ja sisällön kielialuerekisteri kaiken päälle kerrostettuna; ja kehittäjäopas (`docs/PTT_Migration_Guide.md`) sekä kääntäjän opas (`docs/Translators_Guide.md`), jotka toimitetaan tämän moduulin mukana, käsittelevät samaa aihepiiriä kehittäjän ja kääntäjän näkökulmasta vastaavasti. Kaikkien kolmen lukeminen yhdessä on nopein tapa muuntaa todellinen moduuli.
