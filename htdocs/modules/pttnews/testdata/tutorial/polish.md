# PTT News: Przewodnik po wielojęzycznej treści w XOOPS 2.8.0

## Część 1 — Jak XOOPS 2.8.0 obsługuje wiele języków

XOOPS zawsze oddzielał *język interfejsu* od *treści*. Zrozumienie tego rozróżnienia jest kluczem do wszystkiego innego w tym przewodniku.

### 1.1 Dwa różne rodzaje "języka" w XOOPS

XOOPS 2.8.0 tak naprawdę zajmuje się językiem na dwóch niezależnych poziomach:

1. **Pakiety językowe interfejsu użytkownika (UI)** — statyczne, oparte na plikach tłumaczenia etykiet, przycisków i komunikatów systemowych. Znajdują się w katalogu `language/<code>/` wewnątrz rdzenia XOOPS oraz wewnątrz każdego modułu, jako zwykłe pliki PHP pełne stałych `define('_JAKIS_KLUCZ', 'Jakiś tekst');`. Język interfejsu odwiedzającego jest wybierany raz (przez konfigurację witryny, preferencje przeglądarki/sesji odwiedzającego lub parametr zapytania `language`), a każda stała `_JAKIS_KLUCZ` użyta gdziekolwiek na stronie jest rozwiązywana z tego jednego pakietu. To właśnie większość ludzi ma na myśli, mówiąc "tłumaczenie XOOPS", i to właśnie zapewniają pakiety modułów, takie jak `admin.php`, `main.php` i `modinfo.php`.

2. **Lokale treści (content locales)** — język(i), w których napisany jest fragment *danych* (artykuł, kategoria, opis produktu). Nie ma to nic wspólnego z tym, który pakiet językowy interfejsu jest zainstalowany. Niemieckojęzyczny odwiedzający może przeglądać witrynę, której interfejs jest w języku angielskim, czytając jednocześnie artykuł, który istnieje tylko po francusku i niemiecku. XOOPS 2.8.0 nie rozwiązuje tego problemu na poziomie rdzenia — jest to sprawa poszczególnych modułów, i jest to dokładnie ten problem, który wzorzec **Równoległych Tabel Tłumaczeń (Parallel Translation Tables, PTT)** ma za zadanie rozwiązać.

Mylenie tych dwóch rzeczy jest najczęstszym błędem przy dodawaniu "obsługi wielojęzycznej" do modułu: zainstalowanie polskiego pakietu językowego interfejsu **nie** daje modułowi możliwości przechowywania polskiej wersji artykułu z wiadomościami. Do tego potrzebne jest PTT.

### 1.2 Tradycyjne (przestarzałe) podejście: znaczniki nawiasowe xLanguage

Przed PTT wiele modułów XOOPS przechowywało treści wielojęzyczne, łącząc każdy język w jednym polu tekstowym za pomocą znaczników nawiasowych, na przykład:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Podczas renderowania pomocnik (xLanguage) skanował ciąg znaków, znajdował blok pasujący do bieżącego języka interfejsu i wyświetlał tylko ten blok. To działa, ale ma realne koszty: każdy wiersz rośnie z każdym dodanym językiem, nie ma sposobu, aby dowiedzieć się, które języki są faktycznie obecne bez analizowania całego ciągu znaków, indeksowanie bazy danych i wyszukiwanie pełnotekstowe w jednym języku są niemożliwe, a dodanie zupełnie nowego języka oznacza edytowanie każdego istniejącego wiersza zamiast po prostu wstawiania nowych. `Xmf\Ptt\XLanguageParser` istnieje specjalnie po to, aby odczytywać ten przestarzały format znaczników nawiasowych, dzięki czemu można z niego migrować.

### 1.3 Nowoczesne podejście: Równoległe Tabele Tłumaczeń (PTT)

PTT dzieli każdą przetłumaczalną *rzecz* na dwie tabele:

- **Tabelę bazową (base table)** zawierającą wszystko, co jest neutralne językowo: numeryczny identyfikator, slug/klucz URL, znaczniki czasu, status publikacji i klucze obce do innych tabel bazowych. Istnieje dokładnie jeden wiersz bazowy na "rzecz", niezależnie od tego, na ile języków została przetłumaczona.
- **Tabelę tłumaczeń (translation table)** zawierającą wszystko, co *jest* specyficzne dla języka: tytuł, streszczenie, treść, tytuł/opis SEO. Istnieje jeden wiersz tłumaczenia na parę (wiersz bazowy, locale) — tyle wierszy, ile masz tłumaczeń, i ani jednego więcej.

Obie tabele są ze sobą powiązane przez identyfikator wiersza bazowego oraz kolumnę `locale`, a `UNIQUE KEY` na `(base_id, locale)` gwarantuje, że nigdy przypadkowo nie zapiszesz dwóch konkurujących tłumaczeń dla tego samego języka. Dodanie 33. języka do modułu zbudowanego w ten sposób kosztuje zero zmian schematu i zero zmian w istniejących wierszach — są to po prostu nowe wiersze tłumaczeń.

Podczas odczytu **łańcuch zapasowy (fallback chain)** decyduje, który wiersz tłumaczenia zostanie faktycznie pokazany odwiedzającemu: najpierw próbuje dokładnie to locale, o które poprosił odwiedzający; jeśli nie istnieje, próbuje język bazowy tego locale (np. `de` dla żądania `de_AT`); jeśli nadal nie istnieje, przechodzi do skonfigurowanego domyślnego języka modułu, następnie domyślnego języka witryny, a na końcu do zakodowanego na stałe ostatniego rozwiązania (`en_US`). Odwiedzający zawsze widzi *coś* sensownego zamiast pustego pola, a redaktorzy nigdy nie są zmuszeni tłumaczyć wszystkiego na każdy język przed publikacją.

## Część 2 — Moduł PTT News: architektura i zachowanie w czasie działania

`pttnews` to rzeczywista implementacja referencyjna PTT w XOOPS 2.8.0 — mały moduł wiadomości (kategorie i artykuły) zbudowany specjalnie w celu zademonstrowania wzorca od początku do końca, wraz z minimalnym modułem `pttdemo`.

### 2.1 Schemat bazy danych

`pttnews` definiuje pięć tabel (zobacz `sql/mysql.sql`):

| Tabela                  | Rola                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Tabela bazowa dla kategorii: `category_id`, `slug`, znaczniki czasu |
| `pttnews_category_tr`   | Tłumaczenia kategorii: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Tabela bazowa dla artykułów: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, znaczniki czasu |
| `pttnews_article_tr`    | Tłumaczenia artykułów: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Własny **rejestr języków treści** modułu (patrz poniżej)  |

Obie tabele tłumaczeń mają `UNIQUE KEY (parent_id, locale)`, dokładnie tak, jak opisano w części 1.3, i obie używają kolumny `locale` rozszerzonej do `VARCHAR(35)`, aby mogła pomieścić pełne tagi BCP-47, takie jak `pt_BR` czy `zh_Hant`, a nie tylko dwuliterowe kody.

### 2.2 Rejestr języków treści (`pttnews_locale`)

To jest część, która wykracza poza minimalny wzorzec PTT, i jest sercem tego, jak `pttnews` zarządza tym, *jakie* języki treści istnieją. Zamiast kodować na stałe listę locali, `pttnews` przechowuje własną tabelę rejestru: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Ten rejestr jest celowo niezależny od tego, jakie pakiety językowe interfejsu XOOPS są zainstalowane. Administrator witryny może włączyć "bułgarski" język treści dla artykułów, nawet jeśli nie jest zainstalowany żaden bułgarski pakiet językowy interfejsu dla samego `pttnews` — odwiedzający czytaliby wtedy treść artykułów po bułgarsku wewnątrz angielskiej (lub innej) ramy administracyjnej/UI. `ContentLocaleRepository::all()` rzeczywiście sprawdza krzyżowo zainstalowane pakiety UI (poprzez `InstalledLanguagePackDiscovery`, z powrotem do skanowania `language/*/global.php`, jeśli ta usługa nie jest dostępna) wyłącznie po to, aby oznaczyć każdy wiersz flagą `ui_pack_available`, jako wskazówkę dla redaktorów — nigdy jako ograniczenie tego, jakie języki treści są dozwolone.

`ContentLocaleService` to miejsce, w którym żyją reguły rejestru:

- **`select()`** wybiera jedną najlepszą locale do natychmiastowego renderowania, próbując w kolejności: żądany tag, język bazowy żądanego tagu, skonfigurowaną domyślną modułu, domyślną witryny, a na końcu zakodowane na stałe `en_US`.
- **`chain()`** buduje *całą* uporządkowaną listę zapasową zamiast pojedynczego zwycięzcy — jest używana wszędzie tam, gdzie UI musi próbować kilku wierszy tłumaczeń po kolei (na przykład podczas renderowania listy, w której każdy artykuł może mieć dostępny inny rzeczywisty język).
- **`assertNoFallbackCycles()`** przechodzi przez łańcuch `fallback_tag` każdego wiersza podczas konstrukcji i rzuca wyjątek, jeśli dwie locale wzajemnie się na siebie powołują, zapobiegając temu, aby nieskończona pętla kiedykolwiek dotarła do warstwy renderowania.
- **`editorState()`** dokładnie oblicza, które wiersze locale powinien wyświetlić formularz edycji: każdą locale, która ma już zapisane tłumaczenie, plus każdą locale, którą administrator aktywnie dodaje, jednocześnie nadal umożliwiając edycję wcześniej używanej locale nawet po tym, jak administrator wyłączy ją lub usunie z rejestru (`editorRows()` syntetyzuje wiersz zastępczy oznaczony flagą `is_removed` dla osieroconych tłumaczeń, aby redaktorzy nigdy nie stracili dostępu do treści, która technicznie jest "niewidoczna" dla nowych edycji).

`ContentLocaleContext::fromRequest()` to jedyny punkt wejścia, którego używa większość stron front-endowych: ładuje rejestr, rozwiązuje domyślną modułu i domyślną witryny, odczytuje ewentualne nadpisanie parametru zapytania `locale`, i zwraca jeden niezmienny obiekt niosący rozwiązany tag locale plus metodę pomocniczą `links()`, która tworzy przełącznik języka gotowy do renderowania (jeden link na każdą włączoną locale, poprawnie oznaczoną jako `active`, z `direction` już rozwiązanym za pomocą `Xmf\I18n\Direction` dla języków pisanych od prawej do lewej, takich jak arabski, hebrajski i perski).

### 2.3 Odczyt przetłumaczonej treści

`Repository\NewsRepository` to miejsce, w którym wiersze bazowe są łączone z wierszami tłumaczeń. Typowe metody odczytu przyjmują żądaną locale, rozwiązują ją za pomocą `ContentLocaleService` i wykonują `LEFT JOIN` na tabeli tłumaczeń po `(id, locale)`, przechodząc do następnej locale w łańcuchu, gdy dokładne złączenie nie daje żadnego wiersza — ta sama logika zapasowa opisana w części 1.3, zastosowana konkretnie do `pttnews_article_tr` i `pttnews_category_tr`.

`ContentPresenter` bierze następnie surowy połączony wiersz i przekształca go w coś, czego szablon może użyć bezpośrednio: buduje adresy URL artykułu/kategorii (zachowując rozwiązaną `locale` jako parametr zapytania, aby odwiedzający, który wyraźnie wybrał język, kontynuował przeglądanie w nim), ustawia `html_locale` (tag locale z podkreśleniami zamienionymi na myślniki, zgodnie z wymaganiami atrybutu HTML `lang`), rozwiązuje `direction` tekstu dla atrybutu szablonu `dir="ltr|rtl"`, oczyszcza treść artykułu za pomocą `MyTextSanitizer` i `HtmlSanitizer::purify()` z XOOPS, oraz formatuje znacznik czasu publikacji.

`ArticleCoverageMatrix` buduje dane stojące za panelem administracyjnym "pokrycia tłumaczeń": dla każdego artykułu i każdej zarejestrowanej locale zgłasza, czy rzeczywiście istnieje wiersz tłumaczenia, i generuje gotowy do użycia adres URL edycji dla tej konkretnej komórki artykuł/locale — konkretną implementację wzorca administracyjnego "Translation Matrix" (jeden wiersz na element treści, jedna kolumna na locale).

### 2.4 Edycja przetłumaczonej treści

`Form\ArticleForm`, `Form\CategoryForm` i `Form\LocaleFieldset` budują ekrany edycji administracyjnej. Zamiast jednego płaskiego formularza, ekran edycji artykułu składa się z pól bazowych (slug, kategoria, status/data publikacji) plus powtarzalnego bloku **fieldset locale** — jeden blok na każdą locale aktualnie zaangażowaną dla tego artykułu, generowany przez `ContentLocaleService::editorState()`. Zapisanie wysyła jedną aktualizację tabeli bazowej plus jeden upsert na każdy przesłany wiersz tłumaczenia (wstawienie, jeśli `(article_id, locale)` jeszcze nie istnieje, aktualizacja, jeśli istnieje — ten sam krok "upsert do tabeli tłumaczeń" opisany ogólnie w przewodniku migracji PTT).

### 2.5 Instalacja, aktualizacja i przykładowe dane

`SchemaManager` zarządza cyklem życia bazy danych modułu. `ensure()` jest wywoływane zarówno przy świeżej instalacji, jak i przy każdej aktualizacji modułu: odczytuje `sql/mysql.sql`, porównuje instrukcje CREATE TABLE z `information_schema`, aby znaleźć, których z pięciu tabel faktycznie brakuje, i tworzy tylko te — dzięki czemu aktualizacje są idempotentne i nie niszczą istniejących danych. Gdy sama tabela `pttnews_locale` jest tą, która jest tworzona (świeża instalacja lub aktualizacja z wersji modułu sprzed rejestru), `ensure()` również zasiewa pięć wbudowanych domyślnych wartości (angielski, niemiecki, arabski, francuski, hiszpański) za pomocą `ContentLocaleRepository::seedDefaultsIfEmpty()`, i osobno wywołuje `seedMissingStoredLocales()`, aby upewnić się, że jeśli już istnieją wiersze tłumaczeń dla locale, która nie ma jeszcze wpisu w rejestrze, ta locale jest automatycznie dodawana do rejestru zamiast po cichu stać się niedostępna dla redaktorów. `ensureLocaleWidth()` dodatkowo rozszerza każdą węższą, przestarzałą kolumnę `locale`, którą znajdzie, do obecnej `VARCHAR(35)`, dzięki czemu starsze instalacje mogą bezpiecznie otrzymywać tagi BCP-47 w przyszłości.

`loadSamplesIfEmpty()` to akcja "Wczytaj przykładową treść" wyświetlana w panelu administracyjnym (stałe `_AM_PTTNEWS_SAMPLE_*` w `admin.php`): wczytuje mały, stały zestaw demonstracyjnych kategorii i artykułów, przetłumaczonych na pięć wbudowanych locali, z plików fixture YAML pod `testdata/` — ale tylko wtedy, gdy wszystkie tabele modułu są nadal całkowicie puste, więc nigdy nie może nadpisać rzeczywistej treści.

## Część 3 — Konwersja własnego modułu do architektury PTT

Na wysokim poziomie, przeniesienie istniejącego modułu z jednojęzycznego (lub przestarzałego, opartego na znacznikach nawiasowych) przechowywania do PTT to sześć kroków:

1. **Podziel swój schemat.** Dla każdej tabeli, która obecnie miesza kolumny strukturalne i przetłumaczalne, utwórz nową tabelę `<tabela>_tr` zawierającą tylko przetłumaczalne kolumny plus `locale`, i dodaj `UNIQUE KEY (parent_id, locale)` (z `FOREIGN KEY ... ON DELETE CASCADE` z powrotem do tabeli bazowej, jeśli twój silnik pamięci masowej to obsługuje). Pozostaw pozostałe kolumny tabeli bazowej jako czystą strukturę: identyfikatory, slugi, daty, flagi statusu, klucze obce.
2. **Zamodeluj obie połowy w kodzie.** Bazowa klasa domenowa plus klasa tłumaczeń z `setTranslation()`/`getTranslation(string $locale)`, odzwierciedlająca podział base/`_tr` w `pttnews`, zapobiega przenikaniu się tych dwóch spraw.
3. **Dodaj repozytorium tłumaczeń.** Jedna metoda do `upsert()` wiersza tłumaczenia (wstaw-lub-aktualizuj na unikalnym kluczu `(parent_id, locale)`) i jedna do `findExact()` pojedynczego wiersza — to wszystko, czego warstwa trwałości potrzebuje, aby obsługiwać pełne CRUD na tłumaczeniach.
4. **Rozwiązuj locale w ten sam sposób, co `pttnews`.** Albo ponownie wykorzystaj bezpośrednio `ContentLocaleService`/`ContentLocaleContext`, jeśli twój moduł może zależeć od `pttnews`, albo powtórz te same trzy idee we własnym module: mały rejestr włączonych języków treści z tagami zapasowymi i wagami, parę `select()`/`chain()` do rozwiązywania jednej locale w porównaniu z pełną listą zapasową, oraz wykrywanie cykli na `fallback_tag`. W każdym razie `Xmf\Ptt\LocaleFallback::chain()` jest dostępny jako ogólny, niezależny od modułu element konstrukcyjny, jeśli nie potrzebujesz pełnej tabeli rejestru.
5. **Zmigruj przestarzałą treść raz, a następnie zachowaj ją jako siatkę bezpieczeństwa.** Jeśli twój moduł obecnie przechowuje treść ze znacznikami nawiasowymi xLanguage, przepuść ją przez `Xmf\Ptt\XLanguageParser` w jednorazowym skrypcie migracyjnym, aby wypełnić nową tabelę tłumaczeń, ale zachowaj starą kolumnę na miejscu (tylko do odczytu) przez co najmniej jedno wydanie, sięgając do niej tylko wtedy, gdy jeszcze nie istnieje żaden wiersz tłumaczenia PTT — nigdy nie usuwaj przestarzałych danych, dopóki nie masz pewności, że wszystkie wiersze zostały zmigrowane.
6. **Zaktualizuj swój interfejs administracyjny na końcu.** Dodaj przegląd w stylu "Translation Matrix" (jeden wiersz na element, jedna kolumna na locale, à la `ArticleCoverageMatrix`) oraz powtarzalny blok fieldset locale na każdym formularzu edycji (à la `Form\LocaleFieldset`), aby redaktorzy mogli zobaczyć pokrycie na pierwszy rzut oka i dodać brakujące tłumaczenie bez konieczności jego szukania.

Moduł `pttdemo` to minimalny szkielet pokazujący kroki 1-4 w izolacji, prawie bez żadnej innej logiki odwracającej od nich uwagę; `pttnews` (ten moduł) to realistyczna wersja z kategoriami, artykułami, panelem administracyjnym, przykładowymi danymi i rejestrem języków treści ułożonym na wierzchu; a przewodnik dla programistów (`docs/PTT_Migration_Guide.md`) plus przewodnik dla tłumaczy (`docs/Translators_Guide.md`), dołączone do tego modułu, obejmują ten sam teren odpowiednio z punktu widzenia programisty i tłumacza. Przeczytanie wszystkich trzech razem to najszybsza droga do konwersji prawdziwego modułu.
