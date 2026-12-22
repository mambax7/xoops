# PTT News: Ein Leitfaden für mehrsprachige Inhalte in XOOPS 2.8.0

## Teil 1 — Wie XOOPS 2.8.0 mit mehreren Sprachen umgeht

XOOPS hat schon immer *Oberflächensprache* von *Inhalt* getrennt. Dieses Verständnis der Trennung ist der Schlüssel zu allem anderen in diesem Leitfaden.

### 1.1 Zwei verschiedene Arten von „Sprache“ in XOOPS

XOOPS 2.8.0 arbeitet tatsächlich mit Sprache auf zwei unabhängigen Ebenen:

1. **UI-Sprachpakete** — die statischen, dateibasierten Übersetzungen von Beschriftungen, Schaltflächen und Systemmeldungen. Sie befinden sich unter `language/<code>/` innerhalb des XOOPS-Kerns und innerhalb jedes Moduls, als einfache PHP-Dateien voller `define('_IRGENDEIN_SCHLÜSSEL', 'Irgendein Text');`-Konstanten. Die UI-Sprache eines Besuchers wird einmal gewählt (durch die Konfiguration der Site, die Browser-/Sitzungspräferenz des Besuchers oder einen `language`-Abfrageparameter), und jede irgendwo auf einer Seite verwendete `_IRGENDEIN_SCHLÜSSEL`-Konstante wird dann aus genau diesem Paket aufgelöst. Das ist, was die meisten Leute meinen, wenn sie von „XOOPS übersetzen“ sprechen, und genau das liefern Modulpakete wie `admin.php`, `main.php` und `modinfo.php`.

2. **Inhalts-Locales (content locales)** — die Sprache(n), in denen ein Datenstück (ein Artikel, eine Kategorie, eine Produktbeschreibung) geschrieben ist. Das hat nichts damit zu tun, welches UI-Sprachpaket installiert ist. Ein deutschsprachiger Besucher könnte eine Site durchsuchen, deren Oberfläche auf Englisch ist, während er einen Artikel liest, der nur auf Französisch und Deutsch existiert. XOOPS 2.8.0 löst dieses Problem nicht auf Kernebene — es ist eine Angelegenheit der einzelnen Module, und es ist genau das Problem, das das Muster **Parallel Translation Tables (PTT)** lösen soll.

Die beiden zu verwechseln ist der häufigste Fehler beim Hinzufügen von „mehrsprachiger Unterstützung“ zu einem Modul: Das Installieren eines polnischen UI-Sprachpakets verleiht einem Modul **nicht** die Fähigkeit, eine polnische Version eines Nachrichtenartikels zu speichern. Dafür ist PTT erforderlich.

### 1.2 Der traditionelle (veraltete) Ansatz: xLanguage-Klammer-Tags

Vor PTT speicherten viele XOOPS-Module mehrsprachige Inhalte, indem sie jede Sprache mithilfe von Klammer-Tags in einem einzigen Textfeld zusammenfassten, zum Beispiel:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Beim Rendern durchsuchte ein Hilfsprogramm (xLanguage) die Zeichenkette, fand den Block, der der aktuellen UI-Sprache entsprach, und zeigte nur diesen Block an. Das funktioniert, hat aber echte Kosten: Jede Zeile wächst mit jeder hinzugefügten Sprache, es gibt keine Möglichkeit zu wissen, welche Sprachen tatsächlich vorhanden sind, ohne die gesamte Zeichenkette zu analysieren, Datenbankindizierung und Volltextsuche in einer einzigen Sprache sind unmöglich, und das Hinzufügen einer völlig neuen Sprache bedeutet, jede bestehende Zeile zu bearbeiten, anstatt einfach neue einzufügen. `Xmf\Ptt\XLanguageParser` existiert speziell, um dieses veraltete Klammer-Tag-Format zu lesen, damit man davon weg migrieren kann.

### 1.3 Der moderne Ansatz: Parallel Translation Tables (PTT)

PTT teilt jedes übersetzbare *Ding* in zwei Tabellen auf:

- Eine **Basistabelle**, die alles enthält, was sprachneutral ist: die numerische ID, den Slug/URL-Schlüssel, Zeitstempel, Veröffentlichungsstatus und Fremdschlüssel zu anderen Basistabellen. Es gibt genau eine Basiszeile pro „Ding“, unabhängig davon, in wie viele Sprachen es übersetzt wurde.
- Eine **Übersetzungstabelle**, die alles enthält, was *sprachspezifisch* ist: Titel, Zusammenfassung, Textkörper, SEO-Titel/-Beschreibung. Es gibt eine Übersetzungszeile pro Paar (Basiszeile, Locale) — genau so viele Zeilen, wie Übersetzungen vorhanden sind, und keine mehr.

Die beiden Tabellen werden durch die ID der Basiszeile plus eine `locale`-Spalte miteinander verbunden, und ein `UNIQUE KEY` über `(base_id, locale)` garantiert, dass niemals versehentlich zwei konkurrierende Übersetzungen für dieselbe Sprache gespeichert werden können. Das Hinzufügen einer 33. Sprache zu einem so gebauten Modul kostet null Schemaänderungen und null Änderungen an bestehenden Zeilen — es sind einfach neue Übersetzungszeilen.

Beim Lesen entscheidet eine **Fallback-Kette**, welche Übersetzungszeile einem Besucher tatsächlich angezeigt wird: zuerst das exakte Locale versuchen, um das der Besucher gebeten hat; existiert es nicht, die Basissprache dieses Locales versuchen (z. B. `de` für eine Anfrage nach `de_AT`); existiert das immer noch nicht, auf die konfigurierte Standardsprache des Moduls zurückfallen, dann auf die Standardsprache der Site, und schließlich auf eine fest codierte letzte Zuflucht (`en_US`). Der Besucher sieht immer *etwas* Sinnvolles anstelle eines leeren Feldes, und Redakteure sind niemals gezwungen, alles vor der Veröffentlichung in jede Sprache zu übersetzen.

## Teil 2 — Das PTT-News-Modul: Architektur und Laufzeitverhalten

`pttnews` ist die reale Referenzimplementierung von PTT in XOOPS 2.8.0 — ein kleines Nachrichtenmodul (Kategorien und Artikel), das speziell gebaut wurde, um das Muster von Anfang bis Ende zu demonstrieren, zusammen mit dem minimalen Modul `pttdemo`.

### 2.1 Datenbankschema

`pttnews` definiert fünf Tabellen (siehe `sql/mysql.sql`):

| Tabelle                  | Rolle                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Basistabelle für Kategorien: `category_id`, `slug`, Zeitstempel |
| `pttnews_category_tr`   | Übersetzungen von Kategorien: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Basistabelle für Artikel: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, Zeitstempel |
| `pttnews_article_tr`    | Übersetzungen von Artikeln: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Das eigene **Inhaltsprachen-Register** des Moduls (siehe unten)  |

Beide Übersetzungstabellen tragen einen `UNIQUE KEY (parent_id, locale)`, genau wie in Teil 1.3 beschrieben, und beide verwenden eine `locale`-Spalte, die auf `VARCHAR(35)` erweitert wurde, damit sie vollständige BCP-47-Tags wie `pt_BR` oder `zh_Hant` aufnehmen kann, nicht nur zweibuchstabige Codes.

### 2.2 Das Inhaltsprachen-Register (`pttnews_locale`)

Dies ist der Teil, der über das minimale PTT-Muster hinausgeht, und es ist das Herzstück dessen, wie `pttnews` verwaltet, *welche* Inhaltssprachen existieren. Anstatt eine Liste von Locales fest zu codieren, speichert `pttnews` seine eigene Registertabelle: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Dieses Register ist bewusst unabhängig davon, welche XOOPS-UI-Sprachpakete installiert sind. Ein Site-Administrator kann eine „bulgarische“ Inhaltssprache für Artikel aktivieren, selbst wenn für `pttnews` selbst kein bulgarisches UI-Sprachpaket installiert ist — Besucher würden dann bulgarische Artikeltexte innerhalb eines englischen (oder anderen) Admin-/UI-Rahmens lesen. `ContentLocaleRepository::all()` gleicht tatsächlich die installierten UI-Pakete ab (über `InstalledLanguagePackDiscovery`, mit Rückfall auf das Scannen von `language/*/global.php`, falls dieser Dienst nicht verfügbar ist), rein um jede Zeile mit `ui_pack_available` zu kennzeichnen, als Hinweis für Redakteure — niemals als Einschränkung dessen, welche Inhaltssprachen erlaubt sind.

`ContentLocaleService` ist der Ort, an dem die Regeln des Registers leben:

- **`select()`** wählt das eine beste Locale zum sofortigen Rendern aus, indem es in dieser Reihenfolge versucht: das angeforderte Tag, die Basissprache des angeforderten Tags, den konfigurierten Standard des Moduls, den Standard der Site und schließlich das fest codierte `en_US`.
- **`chain()`** baut die *gesamte* geordnete Fallback-Liste anstelle eines einzelnen Gewinners auf — wird überall dort verwendet, wo die UI mehrere Übersetzungszeilen nacheinander ausprobieren muss (zum Beispiel beim Rendern einer Liste, bei der jeder Artikel eine andere tatsächliche Sprache verfügbar haben könnte).
- **`assertNoFallbackCycles()`** durchläuft bei der Konstruktion die `fallback_tag`-Kette jeder Zeile und wirft eine Ausnahme, wenn zwei Locales aufeinander zurückfallen, wodurch verhindert wird, dass eine Endlosschleife jemals die Rendering-Schicht erreicht.
- **`editorState()`** berechnet genau, welche Locale-Zeilen ein Bearbeitungsformular anzeigen sollte: jedes Locale, das bereits eine gespeicherte Übersetzung hat, plus jedes Locale, das der Administrator gerade aktiv hinzufügt, während es weiterhin möglich bleibt, ein zuvor verwendetes Locale zu bearbeiten, selbst nachdem ein Administrator es deaktiviert oder aus dem Register entfernt hat (`editorRows()` synthetisiert eine Platzhalterzeile mit dem Flag `is_removed` für verwaiste Übersetzungen, damit Redakteure niemals den Zugriff auf Inhalte verlieren, die für neue Bearbeitungen technisch „unsichtbar“ sind).

`ContentLocaleContext::fromRequest()` ist der eine Einstiegspunkt, den die meisten Frontend-Seiten verwenden: Er lädt das Register, löst den Modulstandard und den Site-Standard auf, liest eine eventuelle `locale`-Abfrageparameter-Überschreibung und liefert ein unveränderliches Objekt zurück, das das aufgelöste Locale-Tag sowie eine `links()`-Hilfsmethode trägt, die einen rendering-fertigen Sprachumschalter erzeugt (ein Link pro aktiviertem Locale, korrekt als `active` markiert, mit bereits über `Xmf\I18n\Direction` aufgelöster `direction` für von rechts nach links geschriebene Sprachen wie Arabisch, Hebräisch und Persisch).

### 2.3 Übersetzte Inhalte lesen

`Repository\NewsRepository` ist der Ort, an dem Basiszeilen mit Übersetzungszeilen verbunden werden. Typische Lesemethoden nehmen ein angefordertes Locale entgegen, lösen es über `ContentLocaleService` auf und führen einen `LEFT JOIN` auf die Übersetzungstabelle über `(id, locale)` aus, wobei bei einem exakten Join ohne Ergebniszeile auf das nächste Locale in der Kette zurückgefallen wird — dieselbe in Teil 1.3 beschriebene Fallback-Logik, konkret angewendet auf `pttnews_article_tr` und `pttnews_category_tr`.

`ContentPresenter` nimmt dann eine rohe verbundene Zeile und verwandelt sie in etwas, das ein Template direkt verwenden kann: Es baut die Artikel-/Kategorie-URLs auf (wobei das aufgelöste `locale` als Abfrageparameter erhalten bleibt, damit ein Besucher, der explizit eine Sprache gewählt hat, weiterhin in dieser navigiert), setzt `html_locale` (Locale-Tag mit Unterstrichen, die in Bindestriche umgewandelt wurden, wie es das HTML-`lang`-Attribut erfordert), löst die Text-`direction` für das Template-Attribut `dir="ltr|rtl"` auf, bereinigt den Artikeltext über XOOPS' `MyTextSanitizer` und `HtmlSanitizer::purify()`, und formatiert den Veröffentlichungszeitstempel.

`ArticleCoverageMatrix` erstellt die Daten hinter dem Admin-„Übersetzungsabdeckungs“-Dashboard: Für jeden Artikel und jedes registrierte Locale meldet es, ob tatsächlich eine Übersetzungszeile existiert, und erzeugt eine gebrauchsfertige Bearbeitungs-URL für genau diese Artikel/Locale-Zelle — die konkrete Umsetzung des Admin-Musters „Translation Matrix“ (eine Zeile pro Inhaltselement, eine Spalte pro Locale).

### 2.4 Übersetzte Inhalte bearbeiten

`Form\ArticleForm`, `Form\CategoryForm` und `Form\LocaleFieldset` bauen die Admin-Bearbeitungsbildschirme. Anstelle eines einzigen flachen Formulars besteht der Bearbeitungsbildschirm eines Artikels aus den Basisfeldern (Slug, Kategorie, Veröffentlichungsstatus/-datum) plus einem sich wiederholenden **Locale-Fieldset**-Block — ein Block pro Locale, das derzeit für diesen Artikel im Spiel ist, erzeugt von `ContentLocaleService::editorState()`. Speichern sendet ein Update der Basistabelle plus einen Upsert pro übermittelter Übersetzungszeile (eine Einfügung, falls `(article_id, locale)` noch nicht existiert, ein Update, falls doch — derselbe „Upsert in die Übersetzungstabelle“-Schritt, der generisch im PTT-Migrationsleitfaden beschrieben wird).

### 2.5 Installation, Update und Beispieldaten

`SchemaManager` besitzt den Datenbank-Lebenszyklus des Moduls. `ensure()` wird sowohl bei einer Neuinstallation als auch bei jedem Modul-Update aufgerufen: Es liest `sql/mysql.sql`, vergleicht die CREATE-TABLE-Anweisungen mit `information_schema`, um herauszufinden, welche der fünf Tabellen tatsächlich fehlen, und erstellt nur diese — wodurch Updates idempotent und für bestehende Daten nicht destruktiv werden. Wenn die Tabelle `pttnews_locale` selbst diejenige ist, die erstellt wird (Neuinstallation oder Update von einer Vor-Register-Version des Moduls), sät `ensure()` außerdem die fünf eingebauten Standardwerte (Englisch, Deutsch, Arabisch, Französisch, Spanisch) über `ContentLocaleRepository::seedDefaultsIfEmpty()` und ruft separat `seedMissingStoredLocales()` auf, um sicherzustellen, dass, falls bereits Übersetzungszeilen für ein Locale existieren, das noch keinen Registereintrag hat, dieses Locale automatisch dem Register hinzugefügt wird, anstatt stillschweigend für Redakteure unzugänglich zu werden. `ensureLocaleWidth()` erweitert außerdem jede schmalere veraltete `locale`-Spalte, die es findet, auf das aktuelle `VARCHAR(35)`, damit ältere Installationen künftig sicher BCP-47-Tags empfangen können.

`loadSamplesIfEmpty()` ist die im Admin-Dashboard angezeigte Aktion „Beispielinhalte laden“ (`_AM_PTTNEWS_SAMPLE_*`-Konstanten in `admin.php`): Sie lädt eine kleine feste Menge von Demo-Kategorien und -Artikeln, übersetzt in die fünf eingebauten Locales, aus den YAML-Fixture-Dateien unter `testdata/` — jedoch nur, wenn alle Tabellen des Moduls noch vollständig leer sind, sodass sie niemals echte Inhalte überschreiben kann.

## Teil 3 — Das eigene Modul auf die PTT-Architektur umstellen

Auf hoher Ebene ist die Umstellung eines bestehenden Moduls von einsprachiger (oder veralteter Klammer-Tag-) Speicherung auf PTT sechs Schritte:

1. **Teile dein Schema auf.** Erstelle für jede Tabelle, die derzeit strukturelle und übersetzbare Spalten vermischt, eine neue `<tabelle>_tr`-Tabelle, die nur die übersetzbaren Spalten plus `locale` enthält, und füge einen `UNIQUE KEY (parent_id, locale)` hinzu (mit einem `FOREIGN KEY ... ON DELETE CASCADE` zurück zur Basistabelle, falls deine Speicher-Engine dies unterstützt). Belasse die verbleibenden Spalten der Basistabelle als reine Struktur: IDs, Slugs, Daten, Statusflags, Fremdschlüssel.
2. **Modelliere beide Hälften im Code.** Eine Basis-Domänenklasse plus eine Übersetzungsklasse mit `setTranslation()`/`getTranslation(string $locale)`, die die Base/`_tr`-Trennung von `pttnews` widerspiegelt, verhindert, dass die beiden Belange ineinander sickern.
3. **Füge ein Übersetzungs-Repository hinzu.** Eine Methode, um eine Übersetzungszeile per `upsert()` zu speichern (Einfügen-oder-Aktualisieren über den eindeutigen Schlüssel `(parent_id, locale)`), und eine, um eine einzelne Zeile per `findExact()` zu finden — das ist alles, was die Persistenzschicht benötigt, um volles CRUD für Übersetzungen zu unterstützen.
4. **Löse Locales auf dieselbe Weise wie `pttnews`.** Verwende entweder `ContentLocaleService`/`ContentLocaleContext` direkt wieder, wenn dein Modul von `pttnews` abhängen kann, oder wiederhole dieselben drei Ideen in deinem eigenen Modul: ein kleines Register aktivierter Inhaltssprachen mit Fallback-Tags und Gewichtungen, ein `select()`/`chain()`-Paar zur Auflösung eines einzelnen Locales gegenüber einer vollständigen Fallback-Liste, und Zyklenerkennung bei `fallback_tag`. So oder so steht `Xmf\Ptt\LocaleFallback::chain()` als generischer, modulunabhängiger Baustein zur Verfügung, falls du keine vollständige Registertabelle benötigst.
5. **Migriere veraltete Inhalte einmalig, behalte sie dann als Sicherheitsnetz.** Falls dein Modul derzeit xLanguage-Klammer-Tag-Inhalte speichert, führe sie in einem einmaligen Migrationsskript durch `Xmf\Ptt\XLanguageParser`, um die neue Übersetzungstabelle zu füllen, behalte aber die alte Spalte (schreibgeschützt) für mindestens eine Version bei und falle nur dann auf sie zurück, wenn noch keine PTT-Übersetzungszeile existiert — lösche niemals veraltete Daten, bevor du sicher bist, dass alle Zeilen migriert wurden.
6. **Aktualisiere deine Admin-UI zuletzt.** Füge eine Übersicht im „Translation Matrix“-Stil hinzu (eine Zeile pro Element, eine Spalte pro Locale, à la `ArticleCoverageMatrix`) und einen sich wiederholenden Locale-Fieldset-Block auf jedem Bearbeitungsformular (à la `Form\LocaleFieldset`), damit Redakteure die Abdeckung auf einen Blick sehen und eine fehlende Übersetzung hinzufügen können, ohne danach suchen zu müssen.

Das Modul `pttdemo` ist das minimale Skelett, das die Schritte 1–4 isoliert zeigt, mit fast keiner anderen Logik, die davon ablenkt; `pttnews` (dieses Modul) ist die realistische Version mit Kategorien, Artikeln, einem Admin-Dashboard, Beispieldaten und dem obenauf geschichteten Inhaltsprachen-Register; und der Entwicklerleitfaden (`docs/PTT_Migration_Guide.md`) sowie der Übersetzerleitfaden (`docs/Translators_Guide.md`), die mit diesem Modul ausgeliefert werden, decken denselben Boden aus der Sicht des Entwicklers beziehungsweise des Übersetzers ab. Alle drei zusammen zu lesen ist der schnellste Weg, ein echtes Modul umzustellen.
