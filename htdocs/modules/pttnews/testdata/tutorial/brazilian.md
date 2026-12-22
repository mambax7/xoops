# PTT News: Um Guia sobre Conteúdo Multilíngue no XOOPS 2.8.0

## Parte 1 — Como o XOOPS 2.8.0 lida com múltiplos idiomas

O XOOPS sempre separou o *idioma da interface* do *conteúdo*. Entender essa
separação é a chave para tudo o mais neste guia.

### 1.1 Dois tipos diferentes de "idioma" no XOOPS

O XOOPS 2.8.0 na verdade lida com idioma em duas camadas independentes:

1. **Pacotes de idioma da interface (UI)** — as traduções estáticas, baseadas
   em arquivos, de rótulos, botões e mensagens do sistema. Ficam em
   `language/<código>/` dentro do núcleo do XOOPS e dentro de cada módulo,
   como simples arquivos PHP cheios de constantes
   `define('_ALGUMA_CHAVE', 'Algum Texto');`. O idioma de interface de um
   visitante é escolhido uma vez (pela configuração do site, pela preferência
   de navegador/sessão do visitante, ou por um parâmetro de consulta
   `language`) e toda constante `_ALGUMA_CHAVE` usada em qualquer lugar de
   uma página é resolvida a partir desse único pacote. É isso que a maioria
   das pessoas entende por "traduzir o XOOPS", e é o que pacotes de módulo
   como `admin.php`, `main.php` e `modinfo.php` fornecem.

2. **Idiomas de conteúdo** — o(s) idioma(s) em que um pedaço de *dado* (um
   artigo, uma categoria, a descrição de um produto) está escrito. Isso não
   tem nada a ver com qual pacote de idioma de interface está instalado. Um
   visitante que fala alemão pode navegar em um site cuja interface está em
   inglês, enquanto lê um artigo que só existe em francês e alemão. O XOOPS
   2.8.0 não resolve esse problema no nível do núcleo — é uma preocupação de
   cada módulo, e é exatamente o problema que o padrão **Parallel Translation
   Tables (PTT)** existe para resolver.

Confundir os dois é o erro mais comum ao adicionar "suporte multilíngue" a um
módulo: instalar um pacote de interface em polonês **não** dá ao módulo a
capacidade de armazenar uma versão em polonês de um artigo de notícias. Isso
requer PTT.

### 1.2 A abordagem tradicional (legada): tags de colchetes do xLanguage

Antes do PTT, muitos módulos do XOOPS armazenavam conteúdo multilíngue
concatenando cada idioma em um único campo de texto usando tags de colchetes,
por exemplo:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

No momento da renderização, um auxiliar (xLanguage) varria a string,
encontrava o bloco correspondente ao idioma de interface atual e exibia
apenas esse bloco. Isso funciona, mas tem custos reais: cada linha cresce a
cada idioma adicionado, não há como saber quais idiomas estão realmente
presentes sem analisar a string inteira, a indexação de banco de dados e a
busca de texto completo em um único idioma são impossíveis, e adicionar um
idioma totalmente novo significa editar cada linha existente em vez de
simplesmente inserir novas. O `Xmf\Ptt\XLanguageParser` existe especificamente
para ler esse formato legado de tags de colchetes para que se possa migrar
para longe dele.

### 1.3 A abordagem moderna: Parallel Translation Tables (PTT)

O PTT divide cada *coisa* traduzível em duas tabelas:

- Uma **tabela base** que contém tudo que é neutro em relação ao idioma: o ID
  numérico, a chave slug/URL, carimbos de data/hora, status de publicação e
  chaves estrangeiras para outras tabelas base. Existe exatamente uma linha
  base por "coisa", não importa para quantos idiomas ela tenha sido traduzida.
- Uma **tabela de tradução** que contém tudo que *é* específico do idioma:
  título, resumo, corpo, título/descrição de SEO. Existe uma linha de
  tradução por par (linha base, idioma) — tantas linhas quantas traduções
  você tiver, nem uma a mais.

As duas tabelas são ligadas pelo ID da linha base mais uma coluna `locale`, e
uma `UNIQUE KEY` sobre `(base_id, locale)` garante que você nunca possa
armazenar acidentalmente duas traduções concorrentes para o mesmo idioma.
Adicionar um 33º idioma a um módulo construído dessa forma não custa nenhuma
alteração de esquema nem nenhuma alteração nas linhas existentes — são
simplesmente novas linhas de tradução.

No momento da leitura, uma **cadeia de fallback** decide qual linha de
tradução realmente mostrar a um visitante: tenta o idioma exato que o
visitante pediu; se não existir, tenta o idioma base desse idioma (por
exemplo, `de` para uma solicitação de `de_AT`); se ainda não existir, recorre
ao idioma padrão configurado do módulo, depois ao idioma padrão do site, e
depois a um último recurso fixo (`en_US`). O visitante sempre vê *algo*
sensato em vez de um campo em branco, e os editores nunca são obrigados a
traduzir tudo para todos os idiomas antes de publicar.

## Parte 2 — O módulo PTT News: arquitetura e comportamento em tempo de execução

O `pttnews` é a implementação de referência do PTT no mundo real do XOOPS
2.8.0 — um pequeno módulo de notícias (categorias e artigos) construído
especificamente para demonstrar o padrão de ponta a ponta, junto com o
módulo mínimo `pttdemo`.

### 2.1 Esquema do banco de dados

O `pttnews` define cinco tabelas (veja `sql/mysql.sql`):

| Tabela                  | Função                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Tabela base para categorias: `category_id`, `slug`, carimbos de data/hora |
| `pttnews_category_tr`   | Traduções de categorias: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Tabela base para artigos: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, carimbos de data/hora |
| `pttnews_article_tr`    | Traduções de artigos: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | O próprio **registro de idiomas de conteúdo** do módulo (veja abaixo) |

Ambas as tabelas de tradução têm uma `UNIQUE KEY (parent_id, locale)`,
exatamente como descrito na Parte 1.3, e ambas usam uma coluna `locale`
ampliada para `VARCHAR(35)` para poder conter tags BCP-47 completas, como
`pt_BR` ou `zh_Hant`, não apenas códigos de duas letras.

### 2.2 O registro de idiomas de conteúdo (`pttnews_locale`)

Esta é a parte que vai além do padrão PTT mínimo, e é o coração de como o
`pttnews` gerencia *quais* idiomas de conteúdo existem. Em vez de codificar
uma lista fixa de idiomas, o `pttnews` armazena sua própria tabela de
registro: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`,
`weight`.

Esse registro é deliberadamente independente de quais pacotes de idioma de
interface do XOOPS estão instalados. Um administrador do site pode habilitar
um idioma de conteúdo "búlgaro" para artigos mesmo que nenhum pacote de
interface búlgaro para o próprio `pttnews` esteja instalado — os visitantes
leriam os corpos dos artigos em búlgaro dentro de uma interface administrativa
em inglês (ou qualquer outra). O `ContentLocaleRepository::all()` faz uma
referência cruzada com os pacotes de interface instalados (via
`InstalledLanguagePackDiscovery`, recorrendo à varredura de
`language/*/global.php` se esse serviço não estiver disponível) unicamente
para marcar cada linha com `ui_pack_available`, como uma dica para os
editores — nunca como uma restrição sobre quais idiomas de conteúdo são
permitidos.

O `ContentLocaleService` é onde vivem as regras do registro:

- **`select()`** escolhe o único melhor idioma para renderizar agora,
  tentando na ordem: a tag solicitada, o idioma base da tag solicitada, o
  padrão configurado do módulo, o padrão do site e, por fim, o `en_US`
  fixo.
- **`chain()`** constrói toda a lista ordenada de fallback em vez de um único
  vencedor — usado onde quer que a interface precise tentar várias linhas de
  tradução em sequência (por exemplo, ao renderizar uma lista onde cada
  artigo pode ter um idioma real diferente disponível).
- **`assertNoFallbackCycles()`** percorre a cadeia `fallback_tag` de cada
  linha no momento da construção e lança um erro se dois idiomas recorrerem
  um ao outro, impedindo que um loop infinito chegue à camada de
  renderização.
- **`editorState()`** calcula exatamente quais linhas de idioma um formulário
  de edição deve exibir: todo idioma que já tem uma tradução armazenada, mais
  qualquer idioma que o administrador esteja adicionando ativamente, ainda
  permitindo que um idioma usado anteriormente seja editado mesmo depois que
  um administrador o desabilite ou remova do registro (`editorRows()`
  sintetiza uma linha de espaço reservado, marcada como `is_removed`, para
  traduções órfãs, para que os editores nunca percam o acesso a conteúdo que
  é tecnicamente "invisível" para novas edições).

O `ContentLocaleContext::fromRequest()` é o único ponto de entrada que a
maioria das páginas do front-end usa: ele carrega o registro, resolve o
padrão do módulo e do site, lê qualquer substituição via parâmetro de
consulta `locale`, e devolve um objeto imutável carregando a tag de idioma
resolvida mais um auxiliar `links()` que produz um seletor de idioma pronto
para renderizar (um link por idioma habilitado, corretamente marcado como
`active`, com `direction` já resolvido via `Xmf\I18n\Direction` para idiomas
da direita para a esquerda, como árabe, hebraico e persa).

### 2.3 Lendo conteúdo traduzido

O `Repository\NewsRepository` é onde as linhas base são unidas às linhas de
tradução. Métodos típicos de leitura aceitam um idioma solicitado,
resolvem-no através do `ContentLocaleService`, e fazem `LEFT JOIN` da tabela
de tradução em `(id, locale)`, recorrendo ao próximo idioma na cadeia quando
o join exato não produz nenhuma linha — a mesma lógica de fallback descrita
na Parte 1.3, aplicada concretamente a `pttnews_article_tr` e
`pttnews_category_tr`.

O `ContentPresenter` então pega uma linha bruta unida e a transforma em algo
que um template pode usar diretamente: constrói as URLs de artigo/categoria
(preservando o `locale` resolvido como um parâmetro de consulta para que um
visitante que escolheu explicitamente um idioma continue navegando nele),
define `html_locale` (tag de idioma com sublinhados transformados em
hifens, conforme exigido pelo atributo HTML `lang`), resolve a `direction`
do texto para o atributo `dir="ltr|rtl"` do template, sanitiza o corpo do
artigo através do `MyTextSanitizer` e `HtmlSanitizer::purify()` do XOOPS, e
formata o carimbo de data/hora de publicação.

O `ArticleCoverageMatrix` constrói os dados por trás do painel administrativo
de "cobertura de tradução": para cada artigo e cada idioma registrado,
informa se uma linha de tradução realmente existe, e produz uma URL de
edição pronta para uso para aquela célula específica artigo/idioma — a
implementação concreta do padrão administrativo "Matriz de Tradução" (uma
linha por item de conteúdo, uma coluna por idioma).

### 2.4 Editando conteúdo traduzido

`Form\ArticleForm`, `Form\CategoryForm` e `Form\LocaleFieldset` constroem as
telas de edição administrativas. Em vez de um único formulário plano, a tela
de edição de um artigo é os campos base (slug, categoria, status/data de
publicação) mais um bloco repetido de **fieldset de idioma** — um bloco por
idioma atualmente em jogo para aquele artigo, produzido por
`ContentLocaleService::editorState()`. Salvar envia uma atualização da
tabela base mais um upsert por linha de tradução enviada (uma inserção se
`(article_id, locale)` ainda não existir, uma atualização se existir — a
mesma etapa de "upsert na tabela de tradução" descrita genericamente no guia
de migração do PTT).

### 2.5 Instalação, atualização e dados de exemplo

O `SchemaManager` é o dono do ciclo de vida do banco de dados do módulo. O
`ensure()` é chamado tanto em uma instalação nova quanto em toda atualização
do módulo: ele lê `sql/mysql.sql`, compara as instruções CREATE TABLE com o
`information_schema` para descobrir quais das cinco tabelas realmente estão
faltando, e cria apenas essas — tornando as atualizações idempotentes e não
destrutivas para os dados existentes. Quando a própria tabela `pttnews_locale`
é a que está sendo criada (instalação nova, ou atualização a partir de uma
versão do módulo anterior ao registro), o `ensure()` também semeia os cinco
padrões embutidos (inglês, alemão, árabe, francês, espanhol) via
`ContentLocaleRepository::seedDefaultsIfEmpty()`, e separadamente chama
`seedMissingStoredLocales()` para garantir que, se já existirem linhas de
tradução para um idioma que ainda não tem entrada no registro, esse idioma
seja adicionado automaticamente ao registro em vez de silenciosamente se
tornar inacessível aos editores. O `ensureLocaleWidth()` também amplia
qualquer coluna `locale` legada mais estreita que encontrar para o atual
`VARCHAR(35)`, para que instalações mais antigas possam receber com
segurança tags BCP-47 daqui para frente.

O `loadSamplesIfEmpty()` é a ação "Carregar Conteúdo de Exemplo" exibida no
painel administrativo (constantes `_AM_PTTNEWS_SAMPLE_*` em `admin.php`):
carrega um pequeno conjunto fixo de categorias e artigos de demonstração,
traduzidos para os cinco idiomas embutidos, a partir dos arquivos de fixture
YAML em `testdata/` — mas apenas se todas as tabelas do módulo ainda
estiverem completamente vazias, para que nunca possa sobrescrever conteúdo
real.

## Parte 3 — Convertendo seu próprio módulo para a arquitetura PTT

Em um alto nível, mover um módulo existente do armazenamento de idioma único
(ou legado de tags de colchetes) para o PTT são seis passos:

1. **Divida seu esquema.** Para cada tabela que atualmente mistura colunas
   estruturais e traduzíveis, crie uma nova tabela `<tabela>_tr` contendo
   apenas as colunas traduzíveis mais `locale`, e adicione uma
   `UNIQUE KEY (parent_id, locale)` (com uma `FOREIGN KEY ... ON DELETE
   CASCADE` de volta para a tabela base, se o seu mecanismo de armazenamento
   suportar). Deixe as colunas restantes da tabela base como pura estrutura:
   IDs, slugs, datas, sinalizadores de status, chaves estrangeiras.
2. **Modele as duas metades no código.** Uma classe de domínio base mais uma
   classe de tradução com `setTranslation()`/`getTranslation(string
   $locale)`, espelhando a divisão base/`_tr` do `pttnews`, mantém as duas
   preocupações de vazarem uma para a outra.
3. **Adicione um repositório de tradução.** Um método para `upsert()` uma
   linha de tradução (inserir-ou-atualizar na chave única
   `(parent_id, locale)`) e um para `findExact()` uma única linha — isso é
   tudo que a camada de persistência precisa para suportar CRUD completo de
   traduções.
4. **Resolva idiomas da mesma forma que o `pttnews`.** Reutilize diretamente
   `ContentLocaleService`/`ContentLocaleContext` se seu módulo puder depender
   do `pttnews`, ou replique as mesmas três ideias no seu próprio módulo: um
   pequeno registro de idiomas de conteúdo habilitados com tags de fallback e
   pesos, um par `select()`/`chain()` para resolver um único idioma versus
   uma lista completa de fallback, e detecção de ciclos em `fallback_tag`.
   De qualquer forma, `Xmf\Ptt\LocaleFallback::chain()` está disponível como
   um bloco de construção genérico e independente de módulo, caso você não
   precise de uma tabela de registro completa.
5. **Migre o conteúdo legado uma vez e depois o mantenha como uma rede de
   segurança.** Se o seu módulo atualmente armazena conteúdo com tags de
   colchetes do xLanguage, passe-o pelo `Xmf\Ptt\XLanguageParser` em um
   script de migração único para popular a nova tabela de tradução, mas
   mantenha a coluna antiga no lugar (somente leitura) por pelo menos uma
   versão, recorrendo a ela apenas quando ainda não existir nenhuma linha de
   tradução PTT — nunca exclua dados legados até ter certeza de que todas as
   linhas foram migradas.
6. **Atualize sua interface administrativa por último.** Adicione uma visão
   geral no estilo "Matriz de Tradução" (uma linha por item, uma coluna por
   idioma, à la `ArticleCoverageMatrix`) e um bloco repetido de fieldset de
   idioma em cada formulário de edição (à la `Form\LocaleFieldset`) para que
   os editores possam ver a cobertura rapidamente e adicionar uma tradução
   faltante sem precisar procurá-la.

O módulo `pttdemo` é o esqueleto mínimo mostrando os passos 1–4 isoladamente,
com quase nenhuma outra lógica para distrair deles; o `pttnews` (este módulo)
é a versão realista com categorias, artigos, um painel administrativo, dados
de exemplo, e o registro de idiomas de conteúdo em camadas por cima; e o guia
do desenvolvedor (`docs/PTT_Migration_Guide.md`) mais o guia do tradutor
(`docs/Translators_Guide.md`) que vêm dentro deste módulo cobrem o mesmo
terreno do ponto de vista do desenvolvedor e do tradutor, respectivamente.
Ler os três juntos é o caminho mais rápido para converter um módulo real.
