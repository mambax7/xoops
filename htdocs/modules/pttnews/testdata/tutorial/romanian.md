# PTT News: Un ghid pentru conținut multilingv în XOOPS 2.8.0

## Partea 1 — Cum gestionează XOOPS 2.8.0 mai multe limbi

XOOPS a separat întotdeauna *limba interfeței* de *conținut*. Înțelegerea acestei separări este cheia pentru tot restul acestui ghid.

### 1.1 Două tipuri diferite de "limbă" în XOOPS

XOOPS 2.8.0 lucrează de fapt cu limba pe două niveluri independente:

1. **Pachete de limbă ale interfeței (UI)** — traducerile statice, bazate pe fișiere, ale etichetelor, butoanelor și mesajelor de sistem. Acestea se află în `language/<code>/` în interiorul nucleului XOOPS și în interiorul fiecărui modul, ca fișiere PHP simple pline de constante `define('_O_CHEIE', 'Un text');`. Limba interfeței unui vizitator este aleasă o singură dată (prin configurația site-ului, preferința de browser/sesiune a vizitatorului, sau un parametru de interogare `language`) și fiecare constantă `_O_CHEIE` folosită oriunde pe o pagină este rezolvată din acel singur pachet. Aceasta este ceea ce majoritatea oamenilor înțeleg prin "traducerea XOOPS" și este ceea ce oferă pachetele de module precum `admin.php`, `main.php` și `modinfo.php`.

2. **Locale de conținut (content locales)** — limba sau limbile în care este scrisă o bucată de *date* (un articol, o categorie, o descriere de produs). Aceasta nu are nicio legătură cu ce pachet de limbă a interfeței este instalat. Un vizitator vorbitor de germană ar putea naviga pe un site a cărui interfață este în engleză, în timp ce citește un articol care există doar în franceză și germană. XOOPS 2.8.0 nu rezolvă această problemă la nivelul nucleului — este o preocupare specifică fiecărui modul, și este exact problema pe care modelul **Tabele de Traducere Paralelă (Parallel Translation Tables, PTT)** există pentru a o rezolva.

Confundarea celor două este cea mai comună greșeală la adăugarea "suportului multilingv" la un modul: instalarea unui pachet de limbă a interfeței în poloneză **nu** oferă unui modul capacitatea de a stoca o versiune în poloneză a unui articol de știri. Pentru asta este necesar PTT.

### 1.2 Abordarea tradițională (moștenită): etichete cu paranteze xLanguage

Înainte de PTT, multe module XOOPS stocau conținut multilingv concatenând fiecare limbă într-un singur câmp de text folosind etichete cu paranteze, de exemplu:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

La randare, un ajutor (xLanguage) scana șirul de caractere, găsea blocul care corespundea limbii curente a interfeței, și afișa doar acel bloc. Acest lucru funcționează, dar are costuri reale: fiecare rând crește cu fiecare limbă adăugată, nu există nicio modalitate de a ști ce limbi sunt de fapt prezente fără a analiza întregul șir, indexarea bazei de date și căutarea în text integral într-o singură limbă sunt imposibile, iar adăugarea unei limbi complet noi înseamnă editarea fiecărui rând existent în loc de a insera pur și simplu altele noi. `Xmf\Ptt\XLanguageParser` există special pentru a citi acest format moștenit de etichete cu paranteze, astfel încât să se poată migra de la el.

### 1.3 Abordarea modernă: Tabele de Traducere Paralelă (PTT)

PTT împarte fiecare *lucru* traductibil în două tabele:

- Un **tabel de bază (base table)** care conține tot ceea ce este neutru din punct de vedere lingvistic: ID-ul numeric, slug-ul/cheia URL, marcajele de timp, starea de publicare și cheile externe către alte tabele de bază. Există exact un rând de bază per "lucru", indiferent în câte limbi a fost tradus.
- Un **tabel de traducere (translation table)** care conține tot ceea ce *este* specific limbii: titlu, rezumat, corp, titlu/descriere SEO. Există un rând de traducere pentru fiecare pereche (rând de bază, locale) — atâtea rânduri câte traduceri aveți, și niciun rând în plus.

Cele două tabele sunt legate împreună prin ID-ul rândului de bază plus o coloană `locale`, iar o `UNIQUE KEY` peste `(base_id, locale)` garantează că nu poți stoca niciodată accidental două traduceri concurente pentru aceeași limbă. Adăugarea unei a 33-a limbi la un modul construit în acest fel costă zero modificări de schemă și zero modificări la rândurile existente — sunt pur și simplu rânduri noi de traducere.

La citire, un **lanț de rezervă (fallback chain)** decide ce rând de traducere este afișat efectiv unui vizitator: se încearcă mai întâi locale-ul exact pe care l-a cerut vizitatorul; dacă acesta nu există, se încearcă limba de bază a acelui locale (de ex. `de` pentru o cerere de `de_AT`); dacă acesta încă nu există, se revine la limba implicită configurată a modulului, apoi la limba implicită a site-ului, și în final la o ultimă soluție codificată direct (`en_US`). Vizitatorul vede întotdeauna *ceva* sensibil în loc de un câmp gol, iar editorii nu sunt niciodată forțați să traducă totul în fiecare limbă înainte de publicare.

## Partea 2 — Modulul PTT News: arhitectură și comportament în timpul rulării

`pttnews` este implementarea de referință reală a PTT în XOOPS 2.8.0 — un mic modul de știri (categorii și articole) construit special pentru a demonstra modelul de la un capăt la altul, împreună cu modulul minim `pttdemo`.

### 2.1 Schema bazei de date

`pttnews` definește cinci tabele (vezi `sql/mysql.sql`):

| Tabel                  | Rol                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Tabel de bază pentru categorii: `category_id`, `slug`, marcaje de timp |
| `pttnews_category_tr`   | Traduceri ale categoriilor: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Tabel de bază pentru articole: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, marcaje de timp |
| `pttnews_article_tr`    | Traduceri ale articolelor: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Registrul propriu de **limbi de conținut** al modulului (vezi mai jos)  |

Ambele tabele de traducere au o `UNIQUE KEY (parent_id, locale)`, exact așa cum este descris în partea 1.3, și ambele folosesc o coloană `locale` extinsă la `VARCHAR(35)` astfel încât să poată conține etichete BCP-47 complete precum `pt_BR` sau `zh_Hant`, nu doar coduri de două litere.

### 2.2 Registrul limbilor de conținut (`pttnews_locale`)

Aceasta este partea care depășește modelul PTT minim, și este inima modului în care `pttnews` gestionează *ce* limbi de conținut există. În loc să codifice direct o listă de locale-uri, `pttnews` stochează propriul tabel de registru: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Acest registru este independent în mod deliberat de pachetele de limbă a interfeței XOOPS care sunt instalate. Un administrator de site poate activa o limbă de conținut "bulgară" pentru articole chiar dacă niciun pachet de limbă a interfeței în bulgară nu este instalat pentru `pttnews` însuși — vizitatorii ar citi atunci corpurile articolelor în bulgară în interiorul unui cadru admin/UI în engleză (sau altă limbă). `ContentLocaleRepository::all()` verifică într-adevăr încrucișat pachetele UI instalate (prin `InstalledLanguagePackDiscovery`, revenind la scanarea `language/*/global.php` dacă acel serviciu nu este disponibil) pur și simplu pentru a marca fiecare rând cu `ui_pack_available`, ca un indiciu pentru editori — niciodată ca o restricție asupra căror limbi de conținut sunt permise.

`ContentLocaleService` este locul unde trăiesc regulile registrului:

- **`select()`** alege cel mai bun locale unic pentru randare imediată, încercând în ordine: eticheta solicitată, limba de bază a etichetei solicitate, implicit configurat al modulului, implicit al site-ului, și în final `en_US` codificat direct.
- **`chain()`** construiește *întreaga* listă de rezervă ordonată în loc de un singur câștigător — folosită oriunde interfața trebuie să încerce mai multe rânduri de traducere în secvență (de exemplu, la randarea unei liste unde fiecare articol poate avea disponibilă o limbă reală diferită).
- **`assertNoFallbackCycles()`** parcurge lanțul `fallback_tag` al fiecărui rând la momentul construcției și aruncă o excepție dacă două locale-uri revin unul la celălalt, prevenind ca o buclă infinită să ajungă vreodată la nivelul de randare.
- **`editorState()`** calculează exact ce rânduri de locale ar trebui să afișeze un formular de editare: fiecare locale care are deja o traducere salvată, plus orice locale pe care administratorul îl adaugă activ, permițând în același timp editarea unui locale folosit anterior chiar și după ce un administrator îl dezactivează sau îl elimină din registru (`editorRows()` sintetizează un rând de substituent marcat `is_removed` pentru traducerile orfane, astfel încât editorii să nu piardă niciodată accesul la conținut care este tehnic "invizibil" pentru editările noi).

`ContentLocaleContext::fromRequest()` este singurul punct de intrare pe care majoritatea paginilor front-end îl folosesc: încarcă registrul, rezolvă implicit-ul modulului și implicit-ul site-ului, citește orice suprascriere a parametrului de interogare `locale`, și returnează un singur obiect imuabil care poartă eticheta locale rezolvată plus o metodă auxiliară `links()` care produce un comutator de limbă gata de randare (un link pentru fiecare locale activat, marcat corect ca `active`, cu `direction` deja rezolvată prin `Xmf\I18n\Direction` pentru limbile scrise de la dreapta la stânga precum araba, ebraica și persana).

### 2.3 Citirea conținutului tradus

`Repository\NewsRepository` este locul unde rândurile de bază sunt unite cu rândurile de traducere. Metodele tipice de citire acceptă un locale solicitat, îl rezolvă prin `ContentLocaleService`, și execută un `LEFT JOIN` pe tabelul de traducere pe `(id, locale)`, revenind la următorul locale din lanț atunci când unirea exactă nu produce niciun rând — aceeași logică de rezervă descrisă în partea 1.3, aplicată concret la `pttnews_article_tr` și `pttnews_category_tr`.

`ContentPresenter` preia apoi un rând unit brut și îl transformă în ceva ce un șablon poate folosi direct: construiește URL-urile articolului/categoriei (păstrând `locale`-ul rezolvat ca parametru de interogare astfel încât un vizitator care a ales explicit o limbă să continue să navigheze în ea), setează `html_locale` (eticheta locale cu liniuțele de subliniere transformate în cratime, așa cum cere atributul HTML `lang`), rezolvă `direction`-ul textului pentru atributul șablonului `dir="ltr|rtl"`, sanitizează corpul articolului prin `MyTextSanitizer` și `HtmlSanitizer::purify()` din XOOPS, și formatează marcajul de timp al publicării.

`ArticleCoverageMatrix` construiește datele din spatele panoului de administrare pentru "acoperirea traducerii": pentru fiecare articol și fiecare locale înregistrat, raportează dacă un rând de traducere există efectiv, și produce un URL de editare gata de utilizare pentru acea celulă specifică articol/locale — implementarea concretă a modelului de administrare "Translation Matrix" (un rând per element de conținut, o coloană per locale).

### 2.4 Editarea conținutului tradus

`Form\ArticleForm`, `Form\CategoryForm` și `Form\LocaleFieldset` construiesc ecranele de editare administrativă. În loc de un singur formular plat, ecranul de editare al unui articol este compus din câmpurile de bază (slug, categorie, stare/dată de publicare) plus un bloc repetitiv de **fieldset locale** — un bloc pentru fiecare locale aflat în prezent în joc pentru acel articol, produs de `ContentLocaleService::editorState()`. Salvarea trimite o actualizare a tabelului de bază plus un upsert pentru fiecare rând de traducere trimis (o inserare dacă `(article_id, locale)` nu există încă, o actualizare dacă există — același pas de "upsert în tabelul de traducere" descris generic în ghidul de migrare PTT).

### 2.5 Instalare, actualizare și date de exemplu

`SchemaManager` deține ciclul de viață al bazei de date a modulului. `ensure()` este apelat atât la o instalare nouă, cât și la fiecare actualizare a modulului: citește `sql/mysql.sql`, compară instrucțiunile CREATE TABLE cu `information_schema` pentru a găsi care dintre cele cinci tabele lipsesc efectiv, și creează doar pe acelea — făcând actualizările idempotente și nedistructive pentru datele existente. Când tabelul `pttnews_locale` însuși este cel care se creează (instalare nouă, sau o actualizare de la o versiune a modulului dinaintea registrului), `ensure()` însămânțează de asemenea cele cinci valori implicite integrate (engleză, germană, arabă, franceză, spaniolă) prin `ContentLocaleRepository::seedDefaultsIfEmpty()`, și apelează separat `seedMissingStoredLocales()` pentru a se asigura că, dacă există deja rânduri de traducere pentru un locale care nu are încă o intrare în registru, acel locale este adăugat automat la registru în loc să devină în tăcere inaccesibil editorilor. `ensureLocaleWidth()` extinde în plus orice coloană `locale` moștenită mai îngustă pe care o găsește la actualul `VARCHAR(35)`, astfel încât instalările mai vechi să poată primi în siguranță etichete BCP-47 de acum înainte.

`loadSamplesIfEmpty()` este acțiunea "Încarcă conținut de exemplu" afișată în panoul de administrare (constantele `_AM_PTTNEWS_SAMPLE_*` din `admin.php`): încarcă un mic set fix de categorii și articole demonstrative, traduse în cele cinci locale-uri integrate, din fișierele fixture YAML din `testdata/` — dar numai dacă toate tabelele modulului sunt încă complet goale, astfel încât să nu poată niciodată suprascrie conținut real.

## Partea 3 — Conversia propriului modul la arhitectura PTT

La un nivel înalt, mutarea unui modul existent din stocare monolingvă (sau cu etichete cu paranteze moștenite) la PTT înseamnă șase pași:

1. **Împarte-ți schema.** Pentru fiecare tabel care în prezent amestecă coloane structurale și traductibile, creează un nou tabel `<tabel>_tr` care conține doar coloanele traductibile plus `locale`, și adaugă o `UNIQUE KEY (parent_id, locale)` (cu o `FOREIGN KEY ... ON DELETE CASCADE` înapoi la tabelul de bază, dacă motorul tău de stocare o suportă). Lasă coloanele rămase ale tabelului de bază ca structură pură: ID-uri, slug-uri, date, indicatoare de stare, chei externe.
2. **Modelează ambele jumătăți în cod.** O clasă de domeniu de bază plus o clasă de traducere cu `setTranslation()`/`getTranslation(string $locale)`, care oglindește divizarea base/`_tr` a `pttnews`, împiedică aceste două preocupări să se scurgă una în cealaltă.
3. **Adaugă un repozitoriu de traducere.** O metodă pentru a face `upsert()` a unui rând de traducere (inserare-sau-actualizare pe cheia unică `(parent_id, locale)`) și una pentru `findExact()` a unui singur rând — asta este tot ce are nevoie nivelul de persistență pentru a susține CRUD complet pentru traduceri.
4. **Rezolvă locale-urile în același mod ca `pttnews`.** Fie reutilizezi direct `ContentLocaleService`/`ContentLocaleContext` dacă modulul tău poate depinde de `pttnews`, fie repeți aceleași trei idei în propriul tău modul: un mic registru de limbi de conținut activate cu etichete de rezervă și ponderi, o pereche `select()`/`chain()` pentru a rezolva un singur locale față de o listă de rezervă completă, și detectarea ciclurilor pe `fallback_tag`. Oricum ar fi, `Xmf\Ptt\LocaleFallback::chain()` este disponibil ca un bloc de construcție generic, independent de modul, dacă nu ai nevoie de un tabel de registru complet.
5. **Migrează conținutul moștenit o singură dată, apoi păstrează-l ca plasă de siguranță.** Dacă modulul tău stochează în prezent conținut cu etichete cu paranteze xLanguage, trece-l prin `Xmf\Ptt\XLanguageParser` într-un script de migrare unic pentru a popula noul tabel de traducere, dar păstrează coloana veche la locul ei (doar pentru citire) timp de cel puțin o versiune, revenind la ea doar atunci când nu există încă niciun rând de traducere PTT — nu șterge niciodată date moștenite până când nu ești sigur că toate rândurile au fost migrate.
6. **Actualizează interfața ta de administrare la final.** Adaugă o prezentare generală în stilul "Translation Matrix" (un rând per element, o coloană per locale, în stilul `ArticleCoverageMatrix`) și un bloc de fieldset locale repetitiv pe fiecare formular de editare (în stilul `Form\LocaleFieldset`) astfel încât editorii să poată vedea acoperirea dintr-o privire și să adauge o traducere lipsă fără a fi nevoiți să o caute.

Modulul `pttdemo` este scheletul minim care arată pașii 1-4 izolați, aproape fără nicio altă logică care să distragă atenția de la ei; `pttnews` (acest modul) este versiunea realistă cu categorii, articole, un panou de administrare, date de exemplu, și registrul de limbi de conținut stratificat deasupra; iar ghidul dezvoltatorului (`docs/PTT_Migration_Guide.md`) plus ghidul traducătorului (`docs/Translators_Guide.md`) livrate cu acest modul acoperă același teren din perspectiva dezvoltatorului, respectiv a traducătorului. Citirea tuturor celor trei împreună este calea cea mai rapidă de a converti un modul real.
