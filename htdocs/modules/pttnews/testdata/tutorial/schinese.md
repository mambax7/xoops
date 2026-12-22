# PTT News：XOOPS 2.8.0 多语言内容指南

## 第一部分 — XOOPS 2.8.0 如何处理多种语言

XOOPS 一直将*界面语言*与*内容*分开。理解这种区别是本指南其余部分的关键。

### 1.1 XOOPS 中"语言"的两种不同类型

XOOPS 2.8.0 实际上在两个独立的层面上处理语言：

1. **UI 语言包** — 标签、按钮和系统消息的静态、基于文件的翻译。它们位于 XOOPS 核心内部以及每个模块内部的 `language/<code>/` 下，作为充满 `define('_SOME_KEY', 'Some Text');` 常量的普通 PHP 文件。访问者的 UI 语言会被选择一次(通过站点配置、访问者的浏览器/会话偏好，或 `language` 查询参数)，页面上任何地方使用的每个 `_SOME_KEY` 常量都会从该唯一的语言包中解析。这就是大多数人所说的"翻译 XOOPS"的含义，也是 `admin.php`、`main.php` 和 `modinfo.php` 等模块包所提供的功能。

2. **内容区域设置(content locales)** — 一段*数据*(一篇文章、一个分类、一个产品描述)所使用的语言。这与安装了哪个 UI 语言包毫无关系。一位说德语的访问者可能会浏览一个界面为英语的网站，同时阅读一篇只存在法语和德语版本的文章。XOOPS 2.8.0 并不在核心层面解决这个问题——这是每个模块各自的关注点，也正是**并行翻译表(Parallel Translation Tables, PTT)**模式存在的目的所在。

将两者混淆是为模块添加"多语言支持"时最常见的错误：安装波兰语 UI 语言包**并不会**赋予模块存储新闻文章波兰语版本的能力。那需要 PTT。

### 1.2 传统(遗留)方法：xLanguage 方括号标签

在 PTT 出现之前，许多 XOOPS 模块通过使用方括号标签将每种语言拼接到单个文本字段中来存储多语言内容，例如：

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

在渲染时，一个辅助工具(xLanguage)会扫描字符串，找到与当前 UI 语言匹配的块，并只显示该块。这可以工作，但确实有实际成本：每添加一种语言，每一行都会增长；如果不解析整个字符串，就无法知道实际存在哪些语言；对单一语言进行数据库索引和全文搜索是不可能的；添加一种全新的语言意味着编辑每一行现有数据，而不是简单地插入新行。`Xmf\Ptt\XLanguageParser` 的存在正是为了读取这种遗留的方括号标签格式，以便可以从中迁移出来。

### 1.3 现代方法：并行翻译表(PTT)

PTT 将每个可翻译的*事物*拆分为两个表：

- **基础表(base table)**，包含所有与语言无关的内容：数字 ID、slug/URL 键、时间戳、发布状态，以及指向其他基础表的外键。无论该"事物"被翻译成多少种语言，每个"事物"都恰好只有一条基础行。
- **翻译表(translation table)**，包含所有*特定于语言*的内容：标题、摘要、正文、SEO 标题/描述。每个(基础行、locale)配对都有一条翻译行——正好与您拥有的翻译数量相同，不多一条。

这两个表通过基础行的 ID 加上一个 `locale` 列绑定在一起，而 `(base_id, locale)` 上的 `UNIQUE KEY` 保证您永远不会意外地为同一种语言存储两个相互竞争的翻译。以这种方式构建的模块添加第 33 种语言，不需要任何架构变更，也不需要对现有行做任何改动——只是新增翻译行而已。

在读取时，**回退链(fallback chain)**决定实际向访问者展示哪一行翻译：首先尝试访问者请求的确切 locale；如果不存在，则尝试该 locale 的基础语言(例如，对于 `de_AT` 的请求尝试 `de`)；如果仍然不存在，则回退到模块配置的默认语言，然后是站点的默认语言，最后是硬编码的最后手段(`en_US`)。访问者总是能看到*某些*有意义的内容，而不是空白字段，编辑者也永远不会被强制要求在发布前将所有内容翻译成每一种语言。

## 第二部分 — PTT News 模块：架构与运行时行为

`pttnews` 是 XOOPS 2.8.0 中 PTT 的真实参考实现——一个小型新闻模块(分类和文章)，专门用于端到端地演示该模式，与极简模块 `pttdemo` 一起提供。

### 2.1 数据库架构

`pttnews` 定义了五个表(参见 `sql/mysql.sql`)：

| 表                       | 作用                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | 分类的基础表：`category_id`、`slug`、时间戳 |
| `pttnews_category_tr`   | 分类的翻译：`category_id`、`locale`、`title`、`description` |
| `pttnews_article`       | 文章的基础表：`article_id`、`category_id`、`slug`、`is_published`、`publish_at`、时间戳 |
| `pttnews_article_tr`    | 文章的翻译：`article_id`、`locale`、`title`、`summary`、`body`、`meta_title`、`meta_description` |
| `pttnews_locale`        | 模块自有的**内容语言注册表**(见下文)  |

两个翻译表都带有 `UNIQUE KEY (parent_id, locale)`，正如第 1.3 节所描述的那样，两者都使用扩展为 `VARCHAR(35)` 的 `locale` 列，以便能容纳完整的 BCP-47 标签，如 `pt_BR` 或 `zh_Hant`，而不仅仅是两字母代码。

### 2.2 内容语言注册表(`pttnews_locale`)

这是超越最小 PTT 模式的部分，也是 `pttnews` 管理*哪些*内容语言存在的核心。`pttnews` 没有硬编码一个 locale 列表，而是存储自己的注册表：`locale_id`、`tag`、`native_name`、`fallback_tag`、`is_enabled`、`weight`。

这个注册表故意独立于安装了哪些 XOOPS UI 语言包。即使没有为 `pttnews` 本身安装保加利亚语 UI 语言包，站点管理员也可以为文章启用"保加利亚语"内容语言——访问者随后会在英语(或其他语言)的管理/UI 框架内阅读保加利亚语的文章正文。`ContentLocaleRepository::all()` 确实会交叉引用已安装的 UI 包(通过 `InstalledLanguagePackDiscovery`，如果该服务不可用，则回退到扫描 `language/*/global.php`)，但这纯粹是为了用 `ui_pack_available` 标记每一行，作为给编辑者的提示——绝不是作为对允许哪些内容语言的限制。

`ContentLocaleService` 是注册表规则所在之处：

- **`select()`** 按顺序尝试来选择立即渲染的唯一最佳 locale：请求的标签、请求标签的基础语言、模块配置的默认值、站点的默认值，最后是硬编码的 `en_US`。
- **`chain()`** 构建*整个*有序的回退列表，而不是单一的获胜者——在 UI 需要依次尝试多个翻译行的任何地方使用(例如，在渲染一个列表时，其中每篇文章可能有不同的实际可用语言)。
- **`assertNoFallbackCycles()`** 在构造时遍历每一行的 `fallback_tag` 链，如果两个 locale 相互回退，则抛出异常，防止无限循环到达渲染层。
- **`editorState()`** 精确计算编辑表单应该显示哪些 locale 行：每一个已经有已保存翻译的 locale，加上管理员正在主动添加的任何 locale，同时即使在管理员从注册表中禁用或删除某个 locale 之后，仍然允许编辑之前使用过的该 locale(`editorRows()` 为孤立的翻译合成一个带 `is_removed` 标志的占位行，以便编辑者永远不会失去对内容的访问权限，即使该内容在技术上对新的编辑"不可见")。

`ContentLocaleContext::fromRequest()` 是大多数前端页面使用的唯一入口点：它加载注册表，解析模块默认值和站点默认值，读取任何 `locale` 查询参数覆盖，并返回一个携带已解析 locale 标签的不可变对象，加上一个生成渲染就绪的语言切换器的 `links()` 辅助方法(每个启用的 locale 一个链接，正确标记为 `active`，对于阿拉伯语、希伯来语和波斯语等从右到左书写的语言，`direction` 已经通过 `Xmf\I18n\Direction` 解析完毕)。

### 2.3 读取翻译内容

`Repository\NewsRepository` 是基础行与翻译行连接的地方。典型的读取方法接受一个请求的 locale，通过 `ContentLocaleService` 解析它，并在 `(id, locale)` 上对翻译表执行 `LEFT JOIN`，当精确连接没有产生行时，回退到链中的下一个 locale——与第 1.3 节中描述的相同回退逻辑，具体应用于 `pttnews_article_tr` 和 `pttnews_category_tr`。

然后 `ContentPresenter` 获取一个原始连接的行，并将其转换为模板可以直接使用的内容：它构建文章/分类 URL(保留已解析的 `locale` 作为查询参数，以便明确选择了某种语言的访问者能继续以该语言浏览)，设置 `html_locale`(下划线转换为连字符的 locale 标签，正如 HTML `lang` 属性所要求的那样)，为模板的 `dir="ltr|rtl"` 属性解析文本 `direction`，通过 XOOPS 的 `MyTextSanitizer` 和 `HtmlSanitizer::purify()` 清理文章正文，并格式化发布时间戳。

`ArticleCoverageMatrix` 构建管理"翻译覆盖率"仪表盘背后的数据：对于每篇文章和每个已注册的 locale，它报告是否确实存在翻译行，并为该特定的文章/locale 单元格生成一个即用型编辑 URL——这是管理模式"翻译矩阵(Translation Matrix)"(每个内容项一行，每个 locale 一列)的具体实现。

### 2.4 编辑翻译内容

`Form\ArticleForm`、`Form\CategoryForm` 和 `Form\LocaleFieldset` 构建管理编辑界面。文章的编辑界面不是单一的扁平表单，而是由基础字段(slug、分类、发布状态/日期)加上一个重复的**locale 字段集(fieldset)**块组成——由 `ContentLocaleService::editorState()` 生成的、针对该文章当前涉及的每个 locale 一个块。保存操作会发送一次基础表更新，加上每个提交的翻译行一次 upsert(如果 `(article_id, locale)` 尚不存在则插入，如果存在则更新——与 PTT 迁移指南中通用描述的"upsert 到翻译表"步骤相同)。

### 2.5 安装、更新和示例数据

`SchemaManager` 拥有模块的数据库生命周期。`ensure()` 在全新安装和每次模块更新时都会被调用：它读取 `sql/mysql.sql`，将 CREATE TABLE 语句与 `information_schema` 进行比较，找出五个表中实际缺少哪些，并只创建那些缺少的表——这使得更新具有幂等性，并且不会破坏现有数据。当 `pttnews_locale` 表本身正在被创建时(全新安装，或从模块注册表出现之前的版本更新)，`ensure()` 也会通过 `ContentLocaleRepository::seedDefaultsIfEmpty()` 播种五个内置默认值(英语、德语、阿拉伯语、法语、西班牙语)，并单独调用 `seedMissingStoredLocales()`，以确保如果已经存在某个尚无注册表条目的 locale 的翻译行，该 locale 会被自动添加到注册表中，而不是悄悄地变得对编辑者不可访问。`ensureLocaleWidth()` 还会将它找到的任何较窄的旧版 `locale` 列扩展为当前的 `VARCHAR(35)`，以便较旧的安装今后能够安全地接收 BCP-47 标签。

`loadSamplesIfEmpty()` 是管理仪表盘中显示的"加载示例内容"操作(`admin.php` 中的 `_AM_PTTNEWS_SAMPLE_*` 常量)：它从 `testdata/` 下的 YAML fixture 文件中加载一小组固定的演示分类和文章，翻译成五种内置 locale——但仅在模块的所有表仍然完全为空时才会这样做，因此它永远不会覆盖真实内容。

## 第三部分 — 将您自己的模块转换为 PTT 架构

从高层次来看，将现有模块从单一语言(或遗留方括号标签)存储迁移到 PTT 需要六个步骤：

1. **拆分您的架构。** 对于当前混合了结构性列和可翻译列的每个表，创建一个新的 `<表>_tr` 表，仅包含可翻译列加上 `locale`，并添加 `UNIQUE KEY (parent_id, locale)`(如果您的存储引擎支持，还需添加一个回到基础表的 `FOREIGN KEY ... ON DELETE CASCADE`)。将基础表的其余列保留为纯结构：ID、slug、日期、状态标志、外键。
2. **在代码中对两个部分进行建模。** 一个基础域类加上一个带有 `setTranslation()`/`getTranslation(string $locale)` 的翻译类，反映了 `pttnews` 的 base/`_tr` 划分，防止这两个关注点相互渗漏。
3. **添加一个翻译仓储(repository)。** 一个方法用于 `upsert()` 一行翻译(在唯一键 `(parent_id, locale)` 上插入或更新)，另一个方法用于 `findExact()` 单行——这就是持久层需要支持对翻译进行完整 CRUD 操作的全部内容。
4. **以与 `pttnews` 相同的方式解析 locale。** 如果您的模块可以依赖于 `pttnews`，则直接重用 `ContentLocaleService`/`ContentLocaleContext`，或者在您自己的模块中重复相同的三个想法：一个带有回退标签和权重的已启用内容语言的小型注册表，一对 `select()`/`chain()` 方法用于解析单个 locale 与完整回退列表，以及对 `fallback_tag` 的循环检测。无论哪种方式，如果您不需要完整的注册表，`Xmf\Ptt\LocaleFallback::chain()` 都可作为通用的、独立于模块的构建模块使用。
5. **一次性迁移遗留内容，然后将其保留为安全网。** 如果您的模块当前存储 xLanguage 方括号标签内容，请在一次性迁移脚本中通过 `Xmf\Ptt\XLanguageParser` 运行它，以填充新的翻译表，但至少在一个版本发布期间将旧列保留在原位(只读)，仅在尚不存在 PTT 翻译行时才回退到它——在确定所有行都已迁移之前，切勿删除遗留数据。
6. **最后更新您的管理界面。** 添加一个"翻译矩阵"风格的概览(每个项目一行，每个 locale 一列，类似于 `ArticleCoverageMatrix`)，以及在每个编辑表单上添加一个重复的 locale 字段集块(类似于 `Form\LocaleFieldset`)，这样编辑者就能一目了然地看到覆盖情况，并且无需搜索即可添加缺失的翻译。

`pttdemo` 模块是展示步骤 1-4 的最小骨架，几乎没有其他逻辑分散注意力；`pttnews`(本模块)是包含分类、文章、管理仪表盘、示例数据以及叠加在其上的内容语言注册表的实际版本；而随本模块附带的开发者指南(`docs/PTT_Migration_Guide.md`)加上翻译者指南(`docs/Translators_Guide.md`)分别从开发者和翻译者的角度涵盖了相同的内容。将这三者一起阅读是转换真实模块的最快途径。
