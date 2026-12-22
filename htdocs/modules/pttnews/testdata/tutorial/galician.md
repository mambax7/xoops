# PTT News: Unha guía sobre o contido multilingüe en XOOPS 2.8.0

## Parte 1 — Como xestiona XOOPS 2.8.0 varios idiomas

XOOPS sempre separou o *idioma da interface* do *contido*. Comprender esta separación é a clave para todo o demais nesta guía.

### 1.1 Dous tipos diferentes de "idioma" en XOOPS

XOOPS 2.8.0 traballa co idioma en dúas capas independentes:

1. **Paquetes de idioma da interface (UI)** — as traducións estáticas, baseadas en ficheiros, de etiquetas, botóns e mensaxes do sistema. Residen en `language/<code>/` dentro do núcleo de XOOPS e dentro de cada módulo, como ficheiros PHP simples cheos de constantes `define('_ALGUNHA_CLAVE', 'Algún texto');`. O idioma da interface dun visitante escóllese unha vez (pola configuración do sitio, a preferencia do navegador/sesión do visitante, ou un parámetro de consulta `language`) e cada constante `_ALGUNHA_CLAVE` usada en calquera parte dunha páxina resólvese a partir dese único paquete. Isto é o que a maioría entende por "traducir XOOPS" e é o que ofrecen os paquetes de módulos como `admin.php`, `main.php` e `modinfo.php`.

2. **Idiomas de contido (content locales)** — o idioma ou idiomas nos que está escrita unha peza de *datos* (un artigo, unha categoría, unha descrición de produto). Isto non ten nada que ver con que paquete de idioma da interface estea instalado. Un visitante de fala alemá podería navegar por un sitio cuxa interface está en inglés, mentres le un artigo que só existe en francés e alemán. XOOPS 2.8.0 non resolve este problema a nivel do núcleo — é unha cuestión de cada módulo, e é exactamente o problema que o patrón **Táboas de Tradución Paralelas (PTT)** existe para resolver.

Confundir os dous é o erro máis común ao engadir "soporte multilingüe" a un módulo: instalar un paquete de idioma da interface en polaco **non** dá a un módulo a capacidade de gardar unha versión en polaco dun artigo de novas. Iso require PTT.

### 1.2 O enfoque tradicional (legado): etiquetas de corchetes xLanguage

Antes de PTT, moitos módulos de XOOPS gardaban contido multilingüe concatenando cada idioma nun único campo de texto mediante etiquetas de corchetes, por exemplo:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Ao renderizar, un axudante (xLanguage) escaneaba a cadea, atopaba o bloque que coincidía co idioma actual da interface, e mostraba só ese bloque. Isto funciona, pero ten custos reais: cada fila crece con cada idioma que se engade, non hai forma de saber que idiomas están realmente presentes sen analizar toda a cadea, a indexación da base de datos e a busca de texto completo nun só idioma son imposibles, e engadir un idioma completamente novo significa editar cada fila existente en vez de simplemente inserir novas. `Xmf\Ptt\XLanguageParser` existe especificamente para ler este formato legado de etiquetas de corchetes para poder migrar fóra del.

### 1.3 O enfoque moderno: Táboas de Tradución Paralelas (PTT)

PTT divide cada *cousa* traducible en dúas táboas:

- Unha **táboa base** que contén todo o que é neutro en canto a idioma: o ID numérico, a slug/clave URL, marcas de tempo, estado de publicación e claves foráneas a outras táboas base. Hai exactamente unha fila base por "cousa", sen importar a cantos idiomas se traduciu.
- Unha **táboa de tradución** que contén todo o que *é* específico do idioma: título, resumo, corpo, título/descrición SEO. Hai unha fila de tradución por par (fila base, locale) — tantas filas como traducións teñas, e nin unha máis.

As dúas táboas están unidas polo ID da fila base máis unha columna `locale`, e unha `UNIQUE KEY` sobre `(base_id, locale)` garante que nunca poidas gardar accidentalmente dúas traducións en competencia para o mesmo idioma. Engadir un 33º idioma a un módulo construído deste xeito non custa cambios de esquema nin cambios ás filas existentes — son simplemente novas filas de tradución.

Ao ler, unha **cadea de reserva (fallback chain)** decide que fila de tradución mostrar realmente a un visitante: probar o locale exacto que o visitante pediu; se non existe, probar o idioma base dese locale (por exemplo, `de` para unha solicitude de `de_AT`); se aínda non existe, recorrer ao idioma predeterminado configurado do módulo, despois ao idioma predeterminado do sitio, e finalmente a un último recurso codificado directamente (`en_US`). O visitante sempre ve *algo* sensato en vez dun campo baleiro, e os editores nunca están obrigados a traducir todo a cada idioma antes de publicar.

## Parte 2 — O módulo PTT News: arquitectura e comportamento en tempo de execución

`pttnews` é a implementación de referencia real de PTT en XOOPS 2.8.0 — un pequeno módulo de novas (categorías e artigos) construído especificamente para demostrar o patrón de principio a fin, xunto co módulo mínimo `pttdemo`.

### 2.1 Esquema da base de datos

`pttnews` define cinco táboas (ver `sql/mysql.sql`):

| Táboa                  | Función                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Táboa base para categorías: `category_id`, `slug`, marcas de tempo |
| `pttnews_category_tr`   | Traducións de categorías: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Táboa base para artigos: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, marcas de tempo |
| `pttnews_article_tr`    | Traducións de artigos: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | O rexistro propio de **idiomas de contido** do módulo (ver abaixo)  |

Ambas as táboas de tradución levan unha `UNIQUE KEY (parent_id, locale)`, exactamente como se describe na parte 1.3, e ambas usan unha columna `locale` ampliada a `VARCHAR(35)` para poder conter etiquetas BCP-47 completas como `pt_BR` ou `zh_Hant`, non só códigos de dúas letras.

### 2.2 O rexistro de idiomas de contido (`pttnews_locale`)

Esta é a parte que vai máis alá do patrón PTT mínimo, e é o corazón de como `pttnews` xestiona *que* idiomas de contido existen. En vez de codificar directamente unha lista de locales, `pttnews` garda a súa propia táboa de rexistro: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Este rexistro é deliberadamente independente de que paquetes de idioma da interface de XOOPS estean instalados. Un administrador do sitio pode habilitar un idioma de contido "búlgaro" para artigos aínda que non estea instalado ningún paquete de idioma da interface en búlgaro para o propio `pttnews` — os visitantes lerían entón corpos de artigos en búlgaro dentro dunha interface de administración/UI en inglés (ou outro idioma). `ContentLocaleRepository::all()` si compara os paquetes de UI instalados (mediante `InstalledLanguagePackDiscovery`, recorrendo a escanear `language/*/global.php` se ese servizo non está dispoñible) puramente para marcar cada fila con `ui_pack_available`, como pista para os editores — nunca como unha restrición sobre que idiomas de contido están permitidos.

`ContentLocaleService` é onde viven as regras do rexistro:

- **`select()`** escolle o único mellor locale para renderizar agora mesmo, probando en orde: a etiqueta solicitada, o idioma base da etiqueta solicitada, o predeterminado configurado do módulo, o predeterminado do sitio e, finalmente, o `en_US` codificado directamente.
- **`chain()`** constrúe a lista de reserva ordenada *enteira* en vez dun único gañador — úsase onde quera que a interface necesite probar varias filas de tradución en secuencia (por exemplo, ao renderizar unha lista onde cada artigo pode ter un idioma real diferente dispoñible).
- **`assertNoFallbackCycles()`** percorre a cadea `fallback_tag` de cada fila no momento da construción e lanza unha excepción se dous locales recorren un ao outro, evitando que un bucle infinito chegue algunha vez á capa de renderizado.
- **`editorState()`** calcula exactamente que filas de locale debe mostrar un formulario de edición: cada locale que xa ten unha tradución gardada, máis calquera locale que o administrador estea engadindo activamente, mentres segue permitindo editar un locale usado previamente aínda despois de que un administrador o desactive ou o elimine do rexistro (`editorRows()` sintetiza unha fila de marcador de posición marcada como `is_removed` para traducións orfas, para que os editores nunca perdan o acceso a contido que é tecnicamente "invisible" para novas edicións).

`ContentLocaleContext::fromRequest()` é o único punto de entrada que usan a maioría das páxinas de front-end: carga o rexistro, resolve o predeterminado do módulo e o predeterminado do sitio, le calquera anulación do parámetro de consulta `locale`, e devolve un obxecto inmutable que leva a etiqueta de locale resolta máis un método axudante `links()` que produce un selector de idioma listo para renderizar (unha ligazón por locale habilitado, correctamente marcada como `active`, coa `direction` xa resolta mediante `Xmf\I18n\Direction` para idiomas de dereita a esquerda como o árabe, o hebreo e o persa).

### 2.3 Lectura de contido traducido

`Repository\NewsRepository` é onde as filas base se unen coas filas de tradución. Os métodos de lectura típicos aceptan un locale solicitado, resólveno mediante `ContentLocaleService`, e fan un `LEFT JOIN` na táboa de tradución sobre `(id, locale)`, recorrendo ao seguinte locale na cadea cando a unión exacta non produce ningunha fila — a mesma lóxica de reserva descrita na parte 1.3, aplicada concretamente a `pttnews_article_tr` e `pttnews_category_tr`.

`ContentPresenter` toma entón unha fila unida en bruto e convértea en algo que unha plantilla pode usar directamente: constrúe as URL do artigo/categoría (preservando o `locale` resolto como parámetro de consulta para que un visitante que escolleu explicitamente un idioma continúe navegando nel), establece `html_locale` (etiqueta de locale con guións baixos convertidos en guións, como require o atributo HTML `lang`), resolve a `direction` do texto para o atributo `dir="ltr|rtl"` da plantilla, sanea o corpo do artigo mediante `MyTextSanitizer` e `HtmlSanitizer::purify()` de XOOPS, e formatea a marca de tempo de publicación.

`ArticleCoverageMatrix` constrúe os datos detrás do panel de administración de "cobertura de tradución": para cada artigo e cada locale rexistrado, informa se realmente existe unha fila de tradución, e produce unha URL de edición lista para usar para esa cela específica de artigo/locale — a implementación concreta do patrón de administración "Translation Matrix" (unha fila por elemento de contido, unha columna por locale).

### 2.4 Edición de contido traducido

`Form\ArticleForm`, `Form\CategoryForm` e `Form\LocaleFieldset` constrúen as pantallas de edición de administración. En vez dun único formulario plano, a pantalla de edición dun artigo componse dos campos base (slug, categoría, estado/data de publicación) máis un bloque repetitivo de **fieldset de locale** — un bloque por locale actualmente en xogo para ese artigo, producido por `ContentLocaleService::editorState()`. Gardar envía unha actualización da táboa base máis un upsert por cada fila de tradución enviada (unha inserción se `(article_id, locale)` aínda non existe, unha actualización se xa existe — o mesmo paso de "upsert na táboa de tradución" descrito de forma xenérica na guía de migración de PTT).

### 2.5 Instalación, actualización e datos de mostra

`SchemaManager` posúe o ciclo de vida da base de datos do módulo. `ensure()` chámase tanto nunha instalación nova como en cada actualización do módulo: le `sql/mysql.sql`, compara as instrucións CREATE TABLE con `information_schema` para atopar cales das cinco táboas realmente faltan, e crea só esas — facendo que as actualizacións sexan idempotentes e non destrutivas para os datos existentes. Cando é a propia táboa `pttnews_locale` a que se está creando (instalación nova, ou unha actualización desde unha versión do módulo anterior ao rexistro), `ensure()` tamén sementa os cinco valores predeterminados incorporados (inglés, alemán, árabe, francés, español) mediante `ContentLocaleRepository::seedDefaultsIfEmpty()`, e chama por separado a `seedMissingStoredLocales()` para asegurarse de que se xa existen filas de tradución para un locale que aínda non ten entrada no rexistro, ese locale se engade automaticamente ao rexistro en vez de facerse silenciosamente inaccesible para os editores. `ensureLocaleWidth()` ademais amplía calquera columna `locale` legada máis estreita que atope ao `VARCHAR(35)` actual, para que as instalacións máis antigas poidan recibir con seguridade etiquetas BCP-47 de aquí en diante.

`loadSamplesIfEmpty()` é a acción "Cargar contido de mostra" que aparece no panel de administración (constantes `_AM_PTTNEWS_SAMPLE_*` en `admin.php`): carga un pequeno conxunto fixo de categorías e artigos de demostración, traducidos aos cinco locales incorporados, desde os ficheiros de fixture YAML baixo `testdata/` — pero só se todas as táboas do módulo están aínda completamente baleiras, polo que nunca pode sobrescribir contido real.

## Parte 3 — Converter o teu propio módulo á arquitectura PTT

A alto nivel, mover un módulo existente dun almacenamento monolingüe (ou de etiquetas de corchetes legadas) a PTT son seis pasos:

1. **Divide o teu esquema.** Para cada táboa que actualmente mestura columnas estruturais e traducibles, crea unha nova táboa `<táboa>_tr` que conteña só as columnas traducibles máis `locale`, e engade unha `UNIQUE KEY (parent_id, locale)` (con unha `FOREIGN KEY ... ON DELETE CASCADE` de volta á táboa base, se o teu motor de almacenamento o soporta). Deixa as columnas restantes da táboa base como estrutura pura: IDs, slugs, datas, indicadores de estado, claves foráneas.
2. **Modela ambas as metades en código.** Unha clase de dominio base máis unha clase de tradución con `setTranslation()`/`getTranslation(string $locale)`, que reflicte a división base/`_tr` de `pttnews`, evita que estas dúas preocupacións se filtren unha na outra.
3. **Engade un repositorio de tradución.** Un método para facer `upsert()` dunha fila de tradución (inserir-ou-actualizar sobre a clave única `(parent_id, locale)`) e un para `findExact()` unha única fila — isto é todo o que a capa de persistencia necesita para soportar CRUD completo sobre traducións.
4. **Resolve locales do mesmo xeito que `pttnews`.** Ou ben reutiliza directamente `ContentLocaleService`/`ContentLocaleContext` se o teu módulo pode depender de `pttnews`, ou repite as mesmas tres ideas no teu propio módulo: un pequeno rexistro de idiomas de contido habilitados con etiquetas de reserva e pesos, un par `select()`/`chain()` para resolver un único locale fronte a unha lista de reserva completa, e detección de ciclos en `fallback_tag`. En calquera caso, `Xmf\Ptt\LocaleFallback::chain()` está dispoñible como bloque de construción xenérico e independente do módulo se non precisas unha táboa de rexistro completa.
5. **Migra o contido legado unha vez, e despois manténo como rede de seguridade.** Se o teu módulo actualmente garda contido con etiquetas de corchetes xLanguage, pásao a través de `Xmf\Ptt\XLanguageParser` nun script de migración único para popular a nova táboa de tradución, pero mantén a columna antiga no seu lugar (só lectura) durante polo menos unha versión, recorrendo a ela só cando aínda non existe ningunha fila de tradución PTT — nunca elimines datos legados ata que teñas a certeza de que todas as filas foron migradas.
6. **Actualiza a túa UI de administración por último.** Engade unha vista xeral de estilo "Translation Matrix" (unha fila por elemento, unha columna por locale, á maneira de `ArticleCoverageMatrix`) e un bloque repetitivo de fieldset de locale en cada formulario de edición (á maneira de `Form\LocaleFieldset`) para que os editores poidan ver a cobertura dun vistazo e engadir unha tradución que falte sen ter que buscala.

O módulo `pttdemo` é o esqueleto mínimo que amosa os pasos 1-4 illados con case ningunha outra lóxica que distraia deles; `pttnews` (este módulo) é a versión realista con categorías, artigos, un panel de administración, datos de mostra e o rexistro de idiomas de contido superposto; e a guía do desenvolvedor (`docs/PTT_Migration_Guide.md`) máis a guía do tradutor (`docs/Translators_Guide.md`) incluídas neste módulo cobren o mesmo terreo desde os puntos de vista do desenvolvedor e do tradutor, respectivamente. Ler as tres xuntas é o camiño máis rápido para converter un módulo real.
