# PTT News: Una guia sobre contingut multilingüe a XOOPS 2.8.0

## Part 1 — Com gestiona XOOPS 2.8.0 diversos idiomes

XOOPS sempre ha separat l'*idioma de la interfície* del *contingut*. Entendre
aquesta separació és la clau per a tota la resta d'aquesta guia.

### 1.1 Dos tipus diferents de "idioma" a XOOPS

XOOPS 2.8.0 en realitat tracta l'idioma en dues capes independents:

1. **Paquets d'idioma de la interfície (UI)** — les traduccions estàtiques,
   basades en fitxers, d'etiquetes, botons i missatges del sistema. Es troben
   a `language/<codi>/` dins del nucli de XOOPS i dins de cada mòdul, com a
   simples fitxers PHP plens de constants
   `define('_ALGUNA_CLAU', 'Algun text');`. L'idioma d'interfície d'un
   visitant s'escull una vegada (per la configuració del lloc, la preferència
   de navegador/sessió del visitant, o un paràmetre de consulta `language`) i
   cada constant `_ALGUNA_CLAU` utilitzada a qualsevol lloc d'una pàgina es
   resol a partir d'aquest únic paquet. Això és el que la majoria de la gent
   entén per "traduir XOOPS", i és el que proporcionen els paquets de mòdul
   com `admin.php`, `main.php` i `modinfo.php`.

2. **Idiomes de contingut** — l'idioma o idiomes en què està escrit un
   fragment de *dades* (un article, una categoria, la descripció d'un
   producte). Això no té res a veure amb quin paquet d'idioma d'interfície
   està instal·lat. Un visitant de parla alemanya pot navegar per un lloc
   amb la interfície en anglès mentre llegeix un article que només existeix
   en francès i alemany. XOOPS 2.8.0 no resol aquest problema a nivell del
   nucli — és una qüestió de cada mòdul, i és exactament el problema que el
   patró **Parallel Translation Tables (PTT)** existeix per resoldre.

Confondre els dos és l'error més comú en afegir "suport multilingüe" a un
mòdul: instal·lar un paquet d'interfície en polonès **no** dona a un mòdul
la capacitat d'emmagatzemar una versió en polonès d'un article de notícies.
Això requereix PTT.

### 1.2 L'enfocament tradicional (heretat): etiquetes de claudàtors de xLanguage

Abans de PTT, molts mòduls de XOOPS emmagatzemaven contingut multilingüe
concatenant cada idioma en un únic camp de text mitjançant etiquetes de
claudàtors, per exemple:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

En el moment de renderitzar, un auxiliar (xLanguage) escanejava la cadena,
trobava el bloc corresponent a l'idioma d'interfície actual, i mostrava
només aquell bloc. Això funciona, però té costos reals: cada fila creix amb
cada idioma que afegiu, no hi ha manera de saber quins idiomes hi ha
realment presents sense analitzar tota la cadena, la indexació de base de
dades i la cerca de text complet en un sol idioma són impossibles, i afegir
un idioma completament nou significa editar cada fila existent en lloc de
simplement inserir-ne de noves. `Xmf\Ptt\XLanguageParser` existeix
específicament per llegir aquest format heretat d'etiquetes de claudàtors
perquè se'n pugui migrar.

### 1.3 L'enfocament modern: Parallel Translation Tables (PTT)

PTT divideix cada *cosa* traduïble en dues taules:

- Una **taula base** que conté tot allò que és neutre respecte a l'idioma:
  l'ID numèric, la clau slug/URL, marques de temps, estat de publicació, i
  claus foranes a altres taules base. Hi ha exactament una fila base per
  "cosa", independentment de a quants idiomes s'hagi traduït.
- Una **taula de traducció** que conté tot allò que *és* específic de
  l'idioma: títol, resum, cos, títol/descripció SEO. Hi ha una fila de
  traducció per parell (fila base, idioma) — tantes files com traduccions
  tingueu, ni una més.

Les dues taules estan lligades per l'ID de la fila base més una columna
`locale`, i una `UNIQUE KEY` sobre `(base_id, locale)` garanteix que mai
podreu emmagatzemar accidentalment dues traduccions competidores per al
mateix idioma. Afegir un 33è idioma a un mòdul construït d'aquesta manera no
costa cap canvi d'esquema ni cap canvi a les files existents — són
simplement noves files de traducció.

En el moment de la lectura, una **cadena de reserva (fallback chain)**
decideix quina fila de traducció mostrar realment a un visitant: primer
prova l'idioma exacte que el visitant ha demanat; si no existeix, prova
l'idioma base d'aquest idioma (per exemple, `de` per a una sol·licitud de
`de_AT`); si encara no existeix, recorre a l'idioma per defecte configurat
del mòdul, després a l'idioma per defecte del lloc, i finalment a un darrer
recurs fix (`en_US`). El visitant sempre veu *alguna cosa* sensata en lloc
d'un camp buit, i els editors mai no estan obligats a traduir-ho tot a tots
els idiomes abans de publicar.

## Part 2 — El mòdul PTT News: arquitectura i comportament en temps d'execució

`pttnews` és la implementació de referència real de PTT per a XOOPS 2.8.0 —
un petit mòdul de notícies (categories i articles) construït específicament
per demostrar el patró de cap a cap, juntament amb el mòdul mínim `pttdemo`.

### 2.1 Esquema de la base de dades

`pttnews` defineix cinc taules (vegeu `sql/mysql.sql`):

| Taula                   | Funció                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Taula base per a categories: `category_id`, `slug`, marques de temps |
| `pttnews_category_tr`   | Traduccions de categories: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Taula base per a articles: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, marques de temps |
| `pttnews_article_tr`    | Traduccions d'articles: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | El propi **registre d'idiomes de contingut** del mòdul (vegeu més avall) |

Ambdues taules de traducció tenen una `UNIQUE KEY (parent_id, locale)`,
exactament com es descriu a la Part 1.3, i ambdues utilitzen una columna
`locale` ampliada a `VARCHAR(35)` perquè pugui contenir etiquetes BCP-47
completes com `pt_BR` o `zh_Hant`, no només codis de dues lletres.

### 2.2 El registre d'idiomes de contingut (`pttnews_locale`)

Aquesta és la part que va més enllà del patró PTT mínim, i és el cor de com
`pttnews` gestiona *quins* idiomes de contingut existeixen. En lloc de
codificar de manera fixa una llista d'idiomes, `pttnews` emmagatzema la seva
pròpia taula de registre: `locale_id`, `tag`, `native_name`, `fallback_tag`,
`is_enabled`, `weight`.

Aquest registre és deliberadament independent de quins paquets d'idioma
d'interfície de XOOPS estan instal·lats. Un administrador del lloc pot
habilitar un idioma de contingut "búlgar" per a articles encara que no
estigui instal·lat cap paquet d'interfície búlgar per al mateix `pttnews` —
els visitants llegirien els cossos dels articles en búlgar dins d'una
interfície administrativa en anglès (o qualsevol altra). El
`ContentLocaleRepository::all()` fa una referència creuada amb els paquets
d'interfície instal·lats (mitjançant `InstalledLanguagePackDiscovery`, amb
recurs a escanejar `language/*/global.php` si aquest servei no està
disponible) únicament per marcar cada fila amb `ui_pack_available`, com a
pista per als editors — mai com a restricció sobre quins idiomes de
contingut estan permesos.

`ContentLocaleService` és on viuen les regles del registre:

- **`select()`** tria el millor idioma únic per renderitzar ara mateix,
  provant en ordre: l'etiqueta sol·licitada, l'idioma base de l'etiqueta
  sol·licitada, el valor per defecte configurat del mòdul, el valor per
  defecte del lloc, i finalment el fix `en_US`.
- **`chain()`** construeix tota la llista ordenada de reserva en lloc d'un
  únic guanyador — s'utilitza sempre que la interfície necessiti provar
  diverses files de traducció en seqüència (per exemple, en renderitzar una
  llista on cada article pot tenir un idioma real diferent disponible).
- **`assertNoFallbackCycles()`** recorre la cadena `fallback_tag` de cada
  fila en el moment de la construcció i llança un error si dos idiomes es
  remeten mútuament, evitant que un bucle infinit arribi mai a la capa de
  renderització.
- **`editorState()`** calcula exactament quines files d'idioma ha de mostrar
  un formulari d'edició: cada idioma que ja té una traducció emmagatzemada,
  més qualsevol idioma que l'administrador estigui afegint activament, tot
  permetent que un idioma utilitzat anteriorment es pugui editar fins i tot
  després que un administrador el desactivi o l'elimini del registre
  (`editorRows()` sintetitza una fila de reemplaçament, marcada com
  `is_removed`, per a traduccions òrfenes, perquè els editors mai perdin
  l'accés a contingut que és tècnicament "invisible" per a noves edicions).

`ContentLocaleContext::fromRequest()` és l'únic punt d'entrada que utilitza
la majoria de pàgines del front-end: carrega el registre, resol el valor per
defecte del mòdul i del lloc, llegeix qualsevol substitució via paràmetre de
consulta `locale`, i retorna un objecte immutable que porta l'etiqueta
d'idioma resolta més un auxiliar `links()` que produeix un selector d'idioma
llest per renderitzar (un enllaç per cada idioma habilitat, correctament
marcat com a `active`, amb `direction` ja resolta mitjançant
`Xmf\I18n\Direction` per a idiomes de dreta a esquerra com l'àrab, l'hebreu i
el persa).

### 2.3 Lectura de contingut traduït

`Repository\NewsRepository` és on les files base es combinen amb les files
de traducció. Els mètodes de lectura típics accepten un idioma sol·licitat,
el resolen mitjançant `ContentLocaleService`, i fan un `LEFT JOIN` de la
taula de traducció sobre `(id, locale)`, recorrent al següent idioma de la
cadena quan el join exacte no produeix cap fila — la mateixa lògica de
reserva descrita a la Part 1.3, aplicada concretament a `pttnews_article_tr`
i `pttnews_category_tr`.

`ContentPresenter` llavors agafa una fila combinada en brut i la converteix
en alguna cosa que una plantilla pot utilitzar directament: construeix els
URL d'article/categoria (preservant el `locale` resolt com a paràmetre de
consulta perquè un visitant que ha triat explícitament un idioma continuï
navegant-hi), estableix `html_locale` (etiqueta d'idioma amb guions baixos
convertits en guions, tal com exigeix l'atribut HTML `lang`), resol la
`direction` del text per a l'atribut `dir="ltr|rtl"` de la plantilla,
sanejar el cos de l'article mitjançant `MyTextSanitizer` i
`HtmlSanitizer::purify()` de XOOPS, i formata la marca de temps de
publicació.

`ArticleCoverageMatrix` construeix les dades darrere del tauler
administratiu de "cobertura de traducció": per a cada article i cada idioma
registrat, informa si realment existeix una fila de traducció, i produeix
un URL d'edició llest per usar per a aquella cel·la específica
article/idioma — la implementació concreta del patró administratiu "Matriu
de traducció" (una fila per element de contingut, una columna per idioma).

### 2.4 Edició de contingut traduït

`Form\ArticleForm`, `Form\CategoryForm` i `Form\LocaleFieldset` construeixen
les pantalles d'edició administratives. En lloc d'un únic formulari pla, la
pantalla d'edició d'un article són els camps base (slug, categoria,
estat/data de publicació) més un bloc repetit de **fieldset d'idioma** — un
bloc per cada idioma actualment en joc per a aquell article, produït per
`ContentLocaleService::editorState()`. Desar envia una actualització de la
taula base més un upsert per cada fila de traducció enviada (una inserció si
`(article_id, locale)` encara no existeix, una actualització si existeix —
el mateix pas "upsert a la taula de traducció" descrit de manera genèrica a
la guia de migració de PTT).

### 2.5 Instal·lació, actualització i dades d'exemple

`SchemaManager` és el propietari del cicle de vida de la base de dades del
mòdul. `ensure()` es crida tant en una instal·lació nova com en cada
actualització del mòdul: llegeix `sql/mysql.sql`, compara les instruccions
CREATE TABLE amb `information_schema` per esbrinar quines de les cinc taules
realment falten, i només crea aquestes — fent que les actualitzacions siguin
idempotents i no destructives per a les dades existents. Quan la mateixa
taula `pttnews_locale` és la que es crea (instal·lació nova, o actualització
des d'una versió del mòdul anterior al registre), `ensure()` també sembra
els cinc valors per defecte integrats (anglès, alemany, àrab, francès,
espanyol) mitjançant `ContentLocaleRepository::seedDefaultsIfEmpty()`, i per
separat crida `seedMissingStoredLocales()` per assegurar-se que, si ja
existeixen files de traducció per a un idioma que encara no té entrada al
registre, aquest idioma s'afegeixi automàticament al registre en lloc de
tornar-se silenciosament inaccessible per als editors. `ensureLocaleWidth()`
també amplia qualsevol columna `locale` heretada més estreta que trobi fins
a l'actual `VARCHAR(35)`, perquè les instal·lacions més antigues puguin rebre
amb seguretat etiquetes BCP-47 d'ara endavant.

`loadSamplesIfEmpty()` és l'acció "Carregar contingut d'exemple" que apareix
al tauler administratiu (constants `_AM_PTTNEWS_SAMPLE_*` a `admin.php`):
carrega un petit conjunt fix de categories i articles de demostració,
traduïts als cinc idiomes integrats, des dels fitxers de fixture YAML sota
`testdata/` — però només si totes les taules del mòdul encara estan
completament buides, de manera que mai pugui sobreescriure contingut real.

## Part 3 — Convertir el vostre propi mòdul a l'arquitectura PTT

A alt nivell, moure un mòdul existent d'emmagatzematge d'un sol idioma (o
heretat amb etiquetes de claudàtors) a PTT són sis passos:

1. **Dividiu el vostre esquema.** Per a cada taula que actualment barreja
   columnes estructurals i traduïbles, creeu una nova taula `<taula>_tr` que
   contingui només les columnes traduïbles més `locale`, i afegiu una
   `UNIQUE KEY (parent_id, locale)` (amb una `FOREIGN KEY ... ON DELETE
   CASCADE` de tornada a la taula base, si el vostre motor d'emmagatzematge
   ho admet). Deixeu les columnes restants de la taula base com a pura
   estructura: IDs, slugs, dates, indicadors d'estat, claus foranes.
2. **Modeleu les dues meitats al codi.** Una classe de domini base més una
   classe de traducció amb `setTranslation()`/`getTranslation(string
   $locale)`, reflectint la divisió base/`_tr` de `pttnews`, evita que
   aquestes dues preocupacions es barregin entre si.
3. **Afegiu un repositori de traducció.** Un mètode per fer `upsert()` d'una
   fila de traducció (inserir-o-actualitzar sobre la clau única
   `(parent_id, locale)`) i un per a `findExact()` d'una única fila — això
   és tot el que necessita la capa de persistència per admetre un CRUD
   complet de traduccions.
4. **Resoleu els idiomes de la mateixa manera que `pttnews`.** Reutilitzeu
   directament `ContentLocaleService`/`ContentLocaleContext` si el vostre
   mòdul pot dependre de `pttnews`, o repliqueu les mateixes tres idees al
   vostre propi mòdul: un petit registre d'idiomes de contingut habilitats
   amb etiquetes de reserva i pesos, un parell `select()`/`chain()` per
   resoldre un únic idioma davant d'una llista completa de reserva, i
   detecció de cicles sobre `fallback_tag`. En qualsevol cas,
   `Xmf\Ptt\LocaleFallback::chain()` està disponible com a bloc de
   construcció genèric i independent de mòdul si no necessiteu una taula de
   registre completa.
5. **Migreu el contingut heretat una vegada, i després mantingueu-lo com a
   xarxa de seguretat.** Si el vostre mòdul actualment emmagatzema contingut
   amb etiquetes de claudàtors de xLanguage, passeu-lo per
   `Xmf\Ptt\XLanguageParser` en un script de migració únic per omplir la
   nova taula de traducció, però mantingueu la columna antiga al seu lloc
   (només lectura) durant almenys una versió, recorrent-hi només quan encara
   no existeixi cap fila de traducció PTT — no elimineu mai dades heretades
   fins que estigueu segurs que totes les files s'han migrat.
6. **Actualitzeu la vostra interfície administrativa al final.** Afegiu una
   visió general a l'estil "Matriu de traducció" (una fila per element, una
   columna per idioma, a la manera de `ArticleCoverageMatrix`) i un bloc
   repetit de fieldset d'idioma a cada formulari d'edició (a la manera de
   `Form\LocaleFieldset`) perquè els editors puguin veure la cobertura d'un
   cop d'ull i afegir una traducció que falti sense haver-la de buscar.

El mòdul `pttdemo` és l'esquelet mínim que mostra els passos 1–4 aïllats, amb
gairebé cap altra lògica que distregui d'ells; `pttnews` (aquest mòdul) és la
versió realista amb categories, articles, un tauler administratiu, dades
d'exemple, i el registre d'idiomes de contingut afegit al damunt; i la guia
del desenvolupador (`docs/PTT_Migration_Guide.md`) més la guia del traductor
(`docs/Translators_Guide.md`) que s'inclouen dins d'aquest mòdul cobreixen el
mateix terreny des del punt de vista del desenvolupador i del traductor,
respectivament. Llegir les tres juntes és el camí més ràpid per convertir un
mòdul real.
