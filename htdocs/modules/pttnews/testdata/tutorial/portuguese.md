# PTT News: Um guia para conteúdo multilingue no XOOPS 2.8.0

## Parte 1 — Como o XOOPS 2.8.0 lida com vários idiomas

O XOOPS sempre separou a *língua da interface* do *conteúdo*. Compreender esta separação é a chave para tudo o resto neste guia.

### 1.1 Dois tipos diferentes de "língua" no XOOPS

O XOOPS 2.8.0 na verdade lida com a língua em duas camadas independentes:

1. **Pacotes de língua da interface (UI)** — as traduções estáticas, baseadas em ficheiros, de rótulos, botões e mensagens do sistema. Estas encontram-se em `language/<code>/` dentro do núcleo do XOOPS e dentro de cada módulo, como simples ficheiros PHP cheios de constantes `define('_ALGUMA_CHAVE', 'Algum texto');`. A língua da interface de um visitante é escolhida uma vez (pela configuração do sítio, pela preferência de navegador/sessão do visitante, ou por um parâmetro de consulta `language`) e cada constante `_ALGUMA_CHAVE` usada em qualquer parte de uma página é resolvida a partir desse único pacote. Isto é o que a maioria das pessoas quer dizer com "traduzir o XOOPS" e é o que os pacotes de módulo como `admin.php`, `main.php` e `modinfo.php` fornecem.

2. **Locales de conteúdo (content locales)** — a(s) língua(s) em que uma peça de *dados* (um artigo, uma categoria, uma descrição de produto) está escrita. Isto nada tem a ver com qual pacote de língua da interface está instalado. Um visitante de língua alemã pode navegar num sítio cuja interface está em inglês, enquanto lê um artigo que só existe em francês e alemão. O XOOPS 2.8.0 não resolve este problema ao nível do núcleo — é uma questão de cada módulo, e é exatamente o problema que o padrão **Tabelas de Tradução Paralelas (Parallel Translation Tables, PTT)** existe para resolver.

Confundir os dois é o erro mais comum ao adicionar "suporte multilingue" a um módulo: instalar um pacote de língua da interface em polaco **não** dá a um módulo a capacidade de armazenar uma versão em polaco de um artigo de notícias. Isso requer PTT.

### 1.2 A abordagem tradicional (legada): etiquetas de parênteses xLanguage

Antes do PTT, muitos módulos do XOOPS armazenavam conteúdo multilingue concatenando cada língua num único campo de texto usando etiquetas de parênteses, por exemplo:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

No momento da renderização, um auxiliar (xLanguage) analisava a cadeia de caracteres, encontrava o bloco correspondente à língua da interface atual, e mostrava apenas esse bloco. Isto funciona, mas tem custos reais: cada linha cresce com cada língua adicionada, não há forma de saber quais línguas estão realmente presentes sem analisar toda a cadeia de caracteres, a indexação da base de dados e a pesquisa de texto completo numa única língua são impossíveis, e adicionar uma língua completamente nova significa editar cada linha existente em vez de simplesmente inserir novas. O `Xmf\Ptt\XLanguageParser` existe especificamente para ler este formato legado de etiquetas de parênteses para que se possa migrar dele.

### 1.3 A abordagem moderna: Tabelas de Tradução Paralelas (PTT)

O PTT divide cada *coisa* traduzível em duas tabelas:

- Uma **tabela base** contendo tudo o que é neutro em termos de língua: o ID numérico, o slug/chave URL, carimbos de tempo, estado de publicação, e chaves estrangeiras para outras tabelas base. Existe exatamente uma linha base por "coisa", independentemente de quantas línguas foi traduzida.
- Uma **tabela de tradução** contendo tudo o que *é* específico da língua: título, resumo, corpo do texto, título/descrição SEO. Existe uma linha de tradução por par (linha base, locale) — tantas linhas quantas as traduções que tem, e nem uma a mais.

As duas tabelas estão ligadas entre si pelo ID da linha base mais uma coluna `locale`, e uma `UNIQUE KEY` sobre `(base_id, locale)` garante que nunca se pode armazenar acidentalmente duas traduções concorrentes para a mesma língua. Adicionar uma 33ª língua a um módulo construído desta forma custa zero alterações de esquema e zero alterações a linhas existentes — são simplesmente novas linhas de tradução.

Ao ler, uma **cadeia de reserva (fallback chain)** decide qual linha de tradução mostrar efetivamente a um visitante: tentar primeiro o locale exato que o visitante pediu; se não existir, tentar a língua base desse locale (por exemplo, `de` para um pedido de `de_AT`); se ainda não existir, recorrer à língua predefinida configurada do módulo, depois à língua predefinida do sítio, e finalmente a um último recurso codificado diretamente (`en_US`). O visitante vê sempre *algo* sensato em vez de um campo vazio, e os editores nunca são forçados a traduzir tudo para cada língua antes da publicação.

## Parte 2 — O módulo PTT News: arquitetura e comportamento em tempo de execução

O `pttnews` é a implementação de referência real do PTT no XOOPS 2.8.0 — um pequeno módulo de notícias (categorias e artigos) construído especificamente para demonstrar o padrão do início ao fim, juntamente com o módulo mínimo `pttdemo`.

### 2.1 Esquema da base de dados

O `pttnews` define cinco tabelas (ver `sql/mysql.sql`):

| Tabela                  | Função                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Tabela base para categorias: `category_id`, `slug`, carimbos de tempo |
| `pttnews_category_tr`   | Traduções de categorias: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Tabela base para artigos: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, carimbos de tempo |
| `pttnews_article_tr`    | Traduções de artigos: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | O registo próprio de **línguas de conteúdo** do módulo (ver abaixo)  |

Ambas as tabelas de tradução têm uma `UNIQUE KEY (parent_id, locale)`, exatamente como descrito na parte 1.3, e ambas usam uma coluna `locale` alargada para `VARCHAR(35)` para que possa conter etiquetas BCP-47 completas, como `pt_BR` ou `zh_Hant`, não apenas códigos de duas letras.

### 2.2 O registo de línguas de conteúdo (`pttnews_locale`)

Esta é a parte que vai além do padrão PTT mínimo, e é o coração de como o `pttnews` gere *quais* línguas de conteúdo existem. Em vez de codificar diretamente uma lista de locales, o `pttnews` armazena a sua própria tabela de registo: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Este registo é deliberadamente independente de quais pacotes de língua da interface do XOOPS estão instalados. Um administrador do sítio pode ativar uma língua de conteúdo "búlgaro" para artigos mesmo que nenhum pacote de língua da interface búlgaro esteja instalado para o próprio `pttnews` — os visitantes leriam então corpos de artigos em búlgaro dentro de uma moldura de administração/UI em inglês (ou outra língua). O `ContentLocaleRepository::all()` realmente cruza os pacotes de UI instalados (através do `InstalledLanguagePackDiscovery`, recorrendo à análise de `language/*/global.php` se esse serviço não estiver disponível) puramente para assinalar cada linha com `ui_pack_available`, como uma sugestão para os editores — nunca como uma restrição sobre quais línguas de conteúdo são permitidas.

O `ContentLocaleService` é o local onde vivem as regras do registo:

- **`select()`** escolhe o único melhor locale para renderizar imediatamente, tentando pela ordem: a etiqueta solicitada, a língua base da etiqueta solicitada, a predefinição configurada do módulo, a predefinição do sítio, e finalmente o `en_US` codificado diretamente.
- **`chain()`** constrói a lista de reserva ordenada *inteira* em vez de um único vencedor — usada onde quer que a UI precise de tentar várias linhas de tradução em sequência (por exemplo, ao renderizar uma lista onde cada artigo pode ter uma língua real diferente disponível).
- **`assertNoFallbackCycles()`** percorre a cadeia `fallback_tag` de cada linha no momento da construção e lança uma exceção se dois locales recuarem um para o outro, impedindo que um ciclo infinito alguma vez chegue à camada de renderização.
- **`editorState()`** calcula exatamente quais linhas de locale um formulário de edição deve exibir: cada locale que já tem uma tradução guardada, mais qualquer locale que o administrador esteja a adicionar ativamente, ao mesmo tempo que ainda permite editar um locale usado anteriormente mesmo depois de um administrador o desativar ou removê-lo do registo (`editorRows()` sintetiza uma linha de espaço reservado marcada `is_removed` para traduções órfãs, para que os editores nunca percam o acesso a conteúdo que é tecnicamente "invisível" para novas edições).

O `ContentLocaleContext::fromRequest()` é o único ponto de entrada que a maioria das páginas de front-end usa: carrega o registo, resolve a predefinição do módulo e a predefinição do sítio, lê qualquer substituição de parâmetro de consulta `locale`, e devolve um objeto imutável que carrega a etiqueta de locale resolvida mais um método auxiliar `links()` que produz um seletor de língua pronto para renderizar (uma ligação por locale ativado, corretamente marcada como `active`, com a `direction` já resolvida através de `Xmf\I18n\Direction` para línguas escritas da direita para a esquerda, como árabe, hebraico e persa).

### 2.3 Leitura de conteúdo traduzido

O `Repository\NewsRepository` é o local onde as linhas base são unidas às linhas de tradução. Os métodos de leitura típicos aceitam um locale solicitado, resolvem-no através do `ContentLocaleService`, e executam um `LEFT JOIN` na tabela de tradução sobre `(id, locale)`, recorrendo ao próximo locale na cadeia quando a junção exata não produz nenhuma linha — a mesma lógica de reserva descrita na parte 1.3, aplicada concretamente a `pttnews_article_tr` e `pttnews_category_tr`.

O `ContentPresenter` então pega numa linha unida em bruto e transforma-a em algo que um modelo pode usar diretamente: constrói os URLs de artigo/categoria (preservando o `locale` resolvido como parâmetro de consulta para que um visitante que escolheu explicitamente uma língua continue a navegar nela), define `html_locale` (etiqueta de locale com sublinhados transformados em hífens, conforme exigido pelo atributo HTML `lang`), resolve a `direction` do texto para o atributo `dir="ltr|rtl"` do modelo, sanitiza o corpo do artigo através do `MyTextSanitizer` e `HtmlSanitizer::purify()` do XOOPS, e formata o carimbo de tempo de publicação.

O `ArticleCoverageMatrix` constrói os dados por trás do painel de administração de "cobertura de tradução": para cada artigo e cada locale registado, informa se uma linha de tradução realmente existe, e produz um URL de edição pronto a usar para essa célula específica de artigo/locale — a implementação concreta do padrão de administração "Translation Matrix" (uma linha por item de conteúdo, uma coluna por locale).

### 2.4 Edição de conteúdo traduzido

`Form\ArticleForm`, `Form\CategoryForm` e `Form\LocaleFieldset` constroem os ecrãs de edição de administração. Em vez de um único formulário plano, o ecrã de edição de um artigo é composto pelos campos base (slug, categoria, estado/data de publicação) mais um bloco repetido de **fieldset de locale** — um bloco por locale atualmente em jogo para esse artigo, produzido por `ContentLocaleService::editorState()`. Guardar envia uma atualização da tabela base mais um upsert por cada linha de tradução submetida (uma inserção se `(article_id, locale)` ainda não existir, uma atualização se existir — o mesmo passo de "upsert na tabela de tradução" descrito genericamente no guia de migração do PTT).

### 2.5 Instalação, atualização e dados de exemplo

O `SchemaManager` possui o ciclo de vida da base de dados do módulo. `ensure()` é chamado tanto numa instalação nova como em cada atualização do módulo: lê `sql/mysql.sql`, compara as instruções CREATE TABLE com `information_schema` para descobrir quais das cinco tabelas realmente faltam, e cria apenas essas — tornando as atualizações idempotentes e não destrutivas para os dados existentes. Quando é a própria tabela `pttnews_locale` que está a ser criada (instalação nova, ou uma atualização a partir de uma versão do módulo anterior ao registo), `ensure()` também semeia as cinco predefinições incorporadas (inglês, alemão, árabe, francês, espanhol) através de `ContentLocaleRepository::seedDefaultsIfEmpty()`, e chama separadamente `seedMissingStoredLocales()` para garantir que, se já existirem linhas de tradução para um locale que ainda não tem uma entrada de registo, esse locale é automaticamente adicionado ao registo em vez de se tornar silenciosamente inacessível aos editores. `ensureLocaleWidth()` alarga ainda qualquer coluna `locale` legada mais estreita que encontre para o `VARCHAR(35)` atual, para que instalações mais antigas possam receber com segurança etiquetas BCP-47 a partir de agora.

`loadSamplesIfEmpty()` é a ação "Carregar conteúdo de exemplo" exibida no painel de administração (constantes `_AM_PTTNEWS_SAMPLE_*` em `admin.php`): carrega um pequeno conjunto fixo de categorias e artigos de demonstração, traduzidos para os cinco locales incorporados, a partir dos ficheiros fixture YAML em `testdata/` — mas apenas se todas as tabelas do módulo ainda estiverem completamente vazias, pelo que nunca pode substituir conteúdo real.

## Parte 3 — Converter o seu próprio módulo para a arquitetura PTT

A um nível alto, mover um módulo existente de armazenamento monolingue (ou de etiquetas de parênteses legadas) para PTT são seis passos:

1. **Divida o seu esquema.** Para cada tabela que atualmente mistura colunas estruturais e traduzíveis, crie uma nova tabela `<tabela>_tr` contendo apenas as colunas traduzíveis mais `locale`, e adicione uma `UNIQUE KEY (parent_id, locale)` (com uma `FOREIGN KEY ... ON DELETE CASCADE` de volta à tabela base, se o seu motor de armazenamento o suportar). Deixe as colunas restantes da tabela base como estrutura pura: IDs, slugs, datas, sinalizadores de estado, chaves estrangeiras.
2. **Modele ambas as metades em código.** Uma classe de domínio base mais uma classe de tradução com `setTranslation()`/`getTranslation(string $locale)`, que espelha a divisão base/`_tr` do `pttnews`, impede que estas duas preocupações se infiltrem uma na outra.
3. **Adicione um repositório de tradução.** Um método para fazer `upsert()` de uma linha de tradução (inserir-ou-atualizar na chave única `(parent_id, locale)`) e um para `findExact()` de uma única linha — isto é tudo o que a camada de persistência precisa para suportar CRUD completo sobre traduções.
4. **Resolva locales da mesma forma que o `pttnews`.** Ou reutilize diretamente `ContentLocaleService`/`ContentLocaleContext` se o seu módulo puder depender de `pttnews`, ou repita as mesmas três ideias no seu próprio módulo: um pequeno registo de línguas de conteúdo ativadas com etiquetas de reserva e pesos, um par `select()`/`chain()` para resolver um único locale em relação a uma lista de reserva completa, e deteção de ciclos em `fallback_tag`. De qualquer forma, `Xmf\Ptt\LocaleFallback::chain()` está disponível como um bloco de construção genérico e independente do módulo se não precisar de uma tabela de registo completa.
5. **Migre o conteúdo legado uma vez, depois mantenha-o como rede de segurança.** Se o seu módulo atualmente armazena conteúdo de etiquetas de parênteses xLanguage, passe-o através de `Xmf\Ptt\XLanguageParser` num script de migração único para popular a nova tabela de tradução, mas mantenha a coluna antiga no seu lugar (apenas leitura) durante pelo menos uma versão, recorrendo a ela apenas quando ainda não existir nenhuma linha de tradução PTT — nunca elimine dados legados até ter a certeza de que todas as linhas foram migradas.
6. **Atualize a sua UI de administração por último.** Adicione uma visão geral no estilo "Translation Matrix" (uma linha por item, uma coluna por locale, à maneira de `ArticleCoverageMatrix`) e um bloco de fieldset de locale repetido em cada formulário de edição (à maneira de `Form\LocaleFieldset`) para que os editores possam ver a cobertura de relance e adicionar uma tradução em falta sem terem de a procurar.

O módulo `pttdemo` é o esqueleto mínimo que mostra os passos 1-4 isolados com quase nenhuma outra lógica a distrair deles; `pttnews` (este módulo) é a versão realista com categorias, artigos, um painel de administração, dados de exemplo, e o registo de línguas de conteúdo sobreposto; e o guia do programador (`docs/PTT_Migration_Guide.md`) mais o guia do tradutor (`docs/Translators_Guide.md`) que acompanham este módulo cobrem o mesmo terreno do ponto de vista do programador e do tradutor, respetivamente. Ler os três juntos é o caminho mais rápido para converter um módulo real.
