# PTT News: Una guida ai contenuti multilingue in XOOPS 2.8.0

## Parte 1 — Come XOOPS 2.8.0 gestisce più lingue

XOOPS ha sempre separato la *lingua dell'interfaccia* dal *contenuto*. Comprendere questa separazione è la chiave per tutto il resto di questa guida.

### 1.1 Due tipi diversi di "lingua" in XOOPS

XOOPS 2.8.0 lavora in realtà con la lingua su due livelli indipendenti:

1. **Pacchetti lingua dell'interfaccia (UI)** — le traduzioni statiche, basate su file, di etichette, pulsanti e messaggi di sistema. Si trovano in `language/<code>/` all'interno del core di XOOPS e all'interno di ogni modulo, come semplici file PHP pieni di costanti `define('_QUALCHE_CHIAVE', 'Qualche testo');`. La lingua dell'interfaccia di un visitatore viene scelta una sola volta (dalla configurazione del sito, dalla preferenza del browser/sessione del visitatore, o da un parametro di query `language`) e ogni costante `_QUALCHE_CHIAVE` usata ovunque in una pagina viene risolta da quell'unico pacchetto. Questo è ciò che la maggior parte delle persone intende per "tradurre XOOPS" ed è ciò che forniscono i pacchetti di modulo come `admin.php`, `main.php` e `modinfo.php`.

2. **Locale di contenuto (content locales)** — la lingua o le lingue in cui è scritto un pezzo di *dati* (un articolo, una categoria, una descrizione di prodotto). Questo non ha nulla a che fare con quale pacchetto lingua dell'interfaccia sia installato. Un visitatore di lingua tedesca potrebbe navigare in un sito la cui interfaccia è in inglese, leggendo al contempo un articolo che esiste solo in francese e tedesco. XOOPS 2.8.0 non risolve questo problema a livello di core — è una questione specifica di ogni modulo, ed è esattamente il problema che il pattern **Parallel Translation Tables (PTT)** esiste per risolvere.

Confondere i due è l'errore più comune nell'aggiungere "supporto multilingue" a un modulo: installare un pacchetto lingua dell'interfaccia polacco **non** dà a un modulo la capacità di memorizzare una versione polacca di un articolo di notizie. Per questo serve PTT.

### 1.2 L'approccio tradizionale (legacy): tag a parentesi xLanguage

Prima di PTT, molti moduli XOOPS memorizzavano contenuti multilingue concatenando ogni lingua in un unico campo di testo usando tag a parentesi, ad esempio:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Al momento del rendering, un helper (xLanguage) scansionava la stringa, trovava il blocco corrispondente alla lingua dell'interfaccia corrente, e mostrava solo quel blocco. Questo funziona, ma ha costi reali: ogni riga cresce con ogni lingua aggiunta, non c'è modo di sapere quali lingue siano effettivamente presenti senza analizzare l'intera stringa, l'indicizzazione del database e la ricerca full-text in una singola lingua sono impossibili, e aggiungere una lingua completamente nuova significa modificare ogni riga esistente invece di semplicemente inserirne di nuove. `Xmf\Ptt\XLanguageParser` esiste specificamente per leggere questo formato legacy a tag di parentesi in modo da poterne migrare via.

### 1.3 L'approccio moderno: Parallel Translation Tables (PTT)

PTT divide ogni *cosa* traducibile in due tabelle:

- Una **tabella base** contenente tutto ciò che è neutro rispetto alla lingua: l'ID numerico, lo slug/chiave URL, i timestamp, lo stato di pubblicazione, e le chiavi esterne verso altre tabelle base. C'è esattamente una riga base per "cosa", indipendentemente da quante lingue sia stata tradotta.
- Una **tabella di traduzione** contenente tutto ciò che *è* specifico della lingua: titolo, riassunto, corpo del testo, titolo/descrizione SEO. C'è una riga di traduzione per ogni coppia (riga base, locale) — tante righe quante sono le traduzioni, e non una in più.

Le due tabelle sono legate insieme dall'ID della riga base più una colonna `locale`, e una `UNIQUE KEY` su `(base_id, locale)` garantisce che non si possano mai memorizzare accidentalmente due traduzioni concorrenti per la stessa lingua. Aggiungere una 33ª lingua a un modulo costruito in questo modo costa zero modifiche allo schema e zero modifiche alle righe esistenti — sono semplicemente nuove righe di traduzione.

Al momento della lettura, una **catena di fallback** decide quale riga di traduzione mostrare effettivamente a un visitatore: provare prima il locale esatto richiesto dal visitatore; se non esiste, provare la lingua base di quel locale (ad es. `de` per una richiesta di `de_AT`); se ancora non esiste, ricadere sulla lingua predefinita configurata del modulo, poi sulla lingua predefinita del sito, e infine su un'ultima risorsa codificata direttamente (`en_US`). Il visitatore vede sempre *qualcosa* di sensato invece di un campo vuoto, e gli editor non sono mai costretti a tradurre tutto in ogni lingua prima della pubblicazione.

## Parte 2 — Il modulo PTT News: architettura e comportamento a runtime

`pttnews` è l'implementazione di riferimento reale di PTT in XOOPS 2.8.0 — un piccolo modulo di notizie (categorie e articoli) costruito specificamente per dimostrare il pattern dall'inizio alla fine, insieme al modulo minimale `pttdemo`.

### 2.1 Schema del database

`pttnews` definisce cinque tabelle (vedi `sql/mysql.sql`):

| Tabella                  | Ruolo                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Tabella base per le categorie: `category_id`, `slug`, timestamp |
| `pttnews_category_tr`   | Traduzioni delle categorie: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Tabella base per gli articoli: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, timestamp |
| `pttnews_article_tr`    | Traduzioni degli articoli: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Il **registro delle lingue di contenuto** proprio del modulo (vedi sotto)  |

Entrambe le tabelle di traduzione hanno una `UNIQUE KEY (parent_id, locale)`, esattamente come descritto nella parte 1.3, ed entrambe usano una colonna `locale` ampliata a `VARCHAR(35)` in modo da poter contenere tag BCP-47 completi come `pt_BR` o `zh_Hant`, non solo codici a due lettere.

### 2.2 Il registro delle lingue di contenuto (`pttnews_locale`)

Questa è la parte che va oltre il pattern PTT minimo, ed è il cuore di come `pttnews` gestisce *quali* lingue di contenuto esistono. Invece di codificare direttamente un elenco di locale, `pttnews` memorizza la propria tabella di registro: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Questo registro è deliberatamente indipendente da quali pacchetti lingua dell'interfaccia XOOPS siano installati. Un amministratore del sito può abilitare una lingua di contenuto "bulgaro" per gli articoli anche se non è installato alcun pacchetto lingua dell'interfaccia bulgaro per lo stesso `pttnews` — i visitatori leggerebbero quindi i corpi degli articoli in bulgaro all'interno di una cornice admin/UI in inglese (o altra lingua). `ContentLocaleRepository::all()` incrocia effettivamente i pacchetti UI installati (tramite `InstalledLanguagePackDiscovery`, ripiegando sulla scansione di `language/*/global.php` se quel servizio non è disponibile) puramente per contrassegnare ogni riga con `ui_pack_available`, come suggerimento per gli editor — mai come una restrizione su quali lingue di contenuto siano consentite.

`ContentLocaleService` è il luogo in cui vivono le regole del registro:

- **`select()`** sceglie l'unica migliore locale da rendere in questo momento, provando in ordine: il tag richiesto, la lingua base del tag richiesto, il predefinito configurato del modulo, il predefinito del sito, e infine il codificato direttamente `en_US`.
- **`chain()`** costruisce l'*intera* lista di fallback ordinata invece di un singolo vincitore — usata ovunque l'UI debba provare più righe di traduzione in sequenza (ad esempio, quando si renderizza un elenco in cui ogni articolo potrebbe avere una diversa lingua effettiva disponibile).
- **`assertNoFallbackCycles()`** percorre la catena `fallback_tag` di ogni riga al momento della costruzione e lancia un'eccezione se due locale ricadono l'una sull'altra, impedendo che un ciclo infinito raggiunga mai il livello di rendering.
- **`editorState()`** calcola esattamente quali righe di locale un modulo di modifica dovrebbe visualizzare: ogni locale che ha già una traduzione memorizzata, più qualsiasi locale che l'amministratore sta attivamente aggiungendo, pur consentendo ancora di modificare un locale precedentemente usato anche dopo che un amministratore lo disabilita o lo rimuove dal registro (`editorRows()` sintetizza una riga segnaposto contrassegnata `is_removed` per le traduzioni orfane, in modo che gli editor non perdano mai l'accesso a contenuti che sono tecnicamente "invisibili" per le nuove modifiche).

`ContentLocaleContext::fromRequest()` è l'unico punto di ingresso che la maggior parte delle pagine front-end usa: carica il registro, risolve il predefinito del modulo e il predefinito del sito, legge qualsiasi override del parametro di query `locale`, e restituisce un unico oggetto immutabile che porta il tag locale risolto più un metodo helper `links()` che produce un selettore di lingua pronto per il rendering (un link per ogni locale abilitata, correttamente contrassegnata come `active`, con `direction` già risolta tramite `Xmf\I18n\Direction` per le lingue scritte da destra a sinistra come arabo, ebraico e persiano).

### 2.3 Lettura di contenuti tradotti

`Repository\NewsRepository` è il luogo in cui le righe base vengono unite alle righe di traduzione. I tipici metodi di lettura accettano un locale richiesto, lo risolvono tramite `ContentLocaleService`, ed eseguono un `LEFT JOIN` sulla tabella di traduzione su `(id, locale)`, ricadendo sul locale successivo nella catena quando il join esatto non produce alcuna riga — la stessa logica di fallback descritta nella parte 1.3, applicata concretamente a `pttnews_article_tr` e `pttnews_category_tr`.

`ContentPresenter` prende poi una riga unita grezza e la trasforma in qualcosa che un template può usare direttamente: costruisce gli URL di articolo/categoria (preservando la `locale` risolta come parametro di query in modo che un visitatore che ha esplicitamente scelto una lingua continui a navigare in essa), imposta `html_locale` (tag locale con trattini bassi trasformati in trattini, come richiesto dall'attributo HTML `lang`), risolve la `direction` del testo per l'attributo template `dir="ltr|rtl"`, sanifica il corpo dell'articolo tramite `MyTextSanitizer` e `HtmlSanitizer::purify()` di XOOPS, e formatta il timestamp di pubblicazione.

`ArticleCoverageMatrix` costruisce i dati dietro al dashboard admin di "copertura traduzione": per ogni articolo e ogni locale registrata, riporta se esiste effettivamente una riga di traduzione, e produce un URL di modifica pronto all'uso per quella specifica cella articolo/locale — l'implementazione concreta del pattern admin "Translation Matrix" (una riga per elemento di contenuto, una colonna per locale).

### 2.4 Modifica di contenuti tradotti

`Form\ArticleForm`, `Form\CategoryForm` e `Form\LocaleFieldset` costruiscono le schermate di modifica admin. Invece di un unico modulo piatto, la schermata di modifica di un articolo è composta dai campi base (slug, categoria, stato/data di pubblicazione) più un blocco ripetuto di **fieldset locale** — un blocco per ogni locale attualmente in gioco per quell'articolo, prodotto da `ContentLocaleService::editorState()`. Il salvataggio invia un aggiornamento della tabella base più un upsert per ogni riga di traduzione inviata (un inserimento se `(article_id, locale)` non esiste ancora, un aggiornamento se esiste già — lo stesso passaggio "upsert nella tabella di traduzione" descritto genericamente nella guida di migrazione PTT).

### 2.5 Installazione, aggiornamento e dati di esempio

`SchemaManager` possiede il ciclo di vita del database del modulo. `ensure()` viene chiamato sia in una nuova installazione che in ogni aggiornamento del modulo: legge `sql/mysql.sql`, confronta le istruzioni CREATE TABLE con `information_schema` per scoprire quali delle cinque tabelle mancano effettivamente, e crea solo quelle — rendendo gli aggiornamenti idempotenti e non distruttivi per i dati esistenti. Quando è la tabella `pttnews_locale` stessa a essere creata (nuova installazione, o un aggiornamento da una versione del modulo precedente al registro), `ensure()` semina anche i cinque predefiniti integrati (inglese, tedesco, arabo, francese, spagnolo) tramite `ContentLocaleRepository::seedDefaultsIfEmpty()`, e chiama separatamente `seedMissingStoredLocales()` per assicurarsi che se esistono già righe di traduzione per un locale che non ha ancora una voce di registro, quel locale venga automaticamente aggiunto al registro invece di diventare silenziosamente inaccessibile agli editor. `ensureLocaleWidth()` amplia inoltre qualsiasi colonna `locale` legacy più stretta che trova all'attuale `VARCHAR(35)`, così le installazioni più vecchie possono ricevere in sicurezza tag BCP-47 in futuro.

`loadSamplesIfEmpty()` è l'azione "Carica contenuti di esempio" mostrata nel dashboard admin (costanti `_AM_PTTNEWS_SAMPLE_*` in `admin.php`): carica un piccolo set fisso di categorie e articoli demo, tradotti nelle cinque locale integrate, dai file fixture YAML sotto `testdata/` — ma solo se tutte le tabelle del modulo sono ancora completamente vuote, quindi non può mai sovrascrivere contenuti reali.

## Parte 3 — Convertire il proprio modulo all'architettura PTT

Ad alto livello, spostare un modulo esistente da un archivio monolingue (o legacy a tag di parentesi) a PTT è composto da sei passaggi:

1. **Dividi il tuo schema.** Per ogni tabella che attualmente mescola colonne strutturali e traducibili, crea una nuova tabella `<tabella>_tr` contenente solo le colonne traducibili più `locale`, e aggiungi una `UNIQUE KEY (parent_id, locale)` (con una `FOREIGN KEY ... ON DELETE CASCADE` verso la tabella base, se il tuo motore di storage lo supporta). Lascia le colonne rimanenti della tabella base come pura struttura: ID, slug, date, flag di stato, chiavi esterne.
2. **Modella entrambe le metà nel codice.** Una classe di dominio base più una classe di traduzione con `setTranslation()`/`getTranslation(string $locale)`, che rispecchia la divisione base/`_tr` di `pttnews`, impedisce che queste due preoccupazioni si mescolino l'una nell'altra.
3. **Aggiungi un repository di traduzione.** Un metodo per fare `upsert()` di una riga di traduzione (inserisci-o-aggiorna sulla chiave unica `(parent_id, locale)`) e uno per `findExact()` di una singola riga — questo è tutto ciò di cui il livello di persistenza ha bisogno per supportare il CRUD completo sulle traduzioni.
4. **Risolvi le locale allo stesso modo di `pttnews`.** O riutilizza direttamente `ContentLocaleService`/`ContentLocaleContext` se il tuo modulo può dipendere da `pttnews`, oppure ripeti le stesse tre idee nel tuo modulo: un piccolo registro di lingue di contenuto abilitate con tag di fallback e pesi, una coppia `select()`/`chain()` per risolvere una singola locale rispetto a un'intera lista di fallback, e rilevamento dei cicli su `fallback_tag`. In ogni caso, `Xmf\Ptt\LocaleFallback::chain()` è disponibile come blocco di costruzione generico e indipendente dal modulo se non hai bisogno di una tabella di registro completa.
5. **Migra i contenuti legacy una volta, poi mantienili come rete di sicurezza.** Se il tuo modulo attualmente memorizza contenuti a tag di parentesi xLanguage, passalo attraverso `Xmf\Ptt\XLanguageParser` in uno script di migrazione una tantum per popolare la nuova tabella di traduzione, ma mantieni la vecchia colonna al suo posto (di sola lettura) per almeno una release, ricadendo su di essa solo quando non esiste ancora alcuna riga di traduzione PTT — non eliminare mai dati legacy finché non sei certo che tutte le righe siano state migrate.
6. **Aggiorna la tua UI admin per ultima.** Aggiungi una panoramica in stile "Translation Matrix" (una riga per elemento, una colonna per locale, sulla falsariga di `ArticleCoverageMatrix`) e un blocco fieldset locale ripetuto su ogni modulo di modifica (sulla falsariga di `Form\LocaleFieldset`) in modo che gli editor possano vedere la copertura a colpo d'occhio e aggiungere una traduzione mancante senza doverla cercare.

Il modulo `pttdemo` è lo scheletro minimale che mostra i passaggi 1-4 isolati con quasi nessun'altra logica a distrarre da essi; `pttnews` (questo modulo) è la versione realistica con categorie, articoli, un dashboard admin, dati di esempio, e il registro delle lingue di contenuto stratificato sopra; e la guida per sviluppatori (`docs/PTT_Migration_Guide.md`) più la guida per traduttori (`docs/Translators_Guide.md`) fornite con questo modulo coprono lo stesso terreno rispettivamente dal punto di vista dello sviluppatore e del traduttore. Leggere tutte e tre insieme è il modo più veloce per convertire un modulo reale.
