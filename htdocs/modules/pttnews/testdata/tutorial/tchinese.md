# PTT News：XOOPS 2.8.0 多語言內容指南

## 第一部分 — XOOPS 2.8.0 如何處理多種語言

XOOPS 一直將*介面語言*與*內容*分開處理。理解這種區別是本指南其餘部分的關鍵。

### 1.1 XOOPS 中「語言」的兩種不同類型

XOOPS 2.8.0 實際上在兩個獨立的層面上處理語言：

1. **UI 語言套件** — 標籤、按鈕和系統訊息的靜態、基於檔案的翻譯。它們位於 XOOPS 核心內部以及每個模組內部的 `language/<code>/` 下，作為充滿 `define('_SOME_KEY', 'Some Text');` 常數的普通 PHP 檔案。訪客的 UI 語言會被選擇一次(透過網站設定、訪客的瀏覽器/工作階段偏好，或 `language` 查詢參數)，頁面上任何地方使用的每個 `_SOME_KEY` 常數都會從該單一語言套件中解析。這就是大多數人所說的「翻譯 XOOPS」的含義，也是 `admin.php`、`main.php` 和 `modinfo.php` 等模組套件所提供的功能。

2. **內容語系(content locales)** — 一段*資料*(一篇文章、一個分類、一個產品描述)所使用的語言。這與安裝了哪個 UI 語言套件毫無關係。一位說德語的訪客可能會瀏覽一個介面為英語的網站，同時閱讀一篇只有法語和德語版本的文章。XOOPS 2.8.0 並不在核心層級解決這個問題——這是每個模組各自的關注點，也正是**平行翻譯表(Parallel Translation Tables, PTT)**模式存在的目的所在。

將兩者混淆是為模組添加「多語言支援」時最常見的錯誤：安裝波蘭語 UI 語言套件**並不會**賦予模組儲存新聞文章波蘭語版本的能力。那需要 PTT。

### 1.2 傳統(遺留)方法：xLanguage 方括號標籤

在 PTT 出現之前，許多 XOOPS 模組透過使用方括號標籤將每種語言拼接到單一文字欄位中來儲存多語言內容，例如：

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

在渲染時，一個輔助工具(xLanguage)會掃描字串，找到與目前 UI 語言相符的區塊，並只顯示該區塊。這可以運作，但確實有實際成本：每添加一種語言，每一行都會增長；如果不解析整個字串，就無法知道實際存在哪些語言；對單一語言進行資料庫索引和全文搜尋是不可能的；添加一種全新的語言意味著編輯每一行現有資料，而不是簡單地插入新行。`Xmf\Ptt\XLanguageParser` 的存在正是為了讀取這種遺留的方括號標籤格式，以便可以從中遷移出來。

### 1.3 現代方法：平行翻譯表(PTT)

PTT 將每個可翻譯的*事物*拆分為兩個表：

- **基礎表(base table)**，包含所有與語言無關的內容：數字 ID、slug/URL 鍵、時間戳記、發布狀態，以及指向其他基礎表的外鍵。無論該「事物」被翻譯成多少種語言，每個「事物」都恰好只有一筆基礎資料列。
- **翻譯表(translation table)**，包含所有*特定於語言*的內容：標題、摘要、內文、SEO 標題/描述。每個(基礎資料列、locale)配對都有一筆翻譯資料列——正好與您擁有的翻譯數量相同，不多一筆。

這兩個表透過基礎資料列的 ID 加上一個 `locale` 欄位綁定在一起，而 `(base_id, locale)` 上的 `UNIQUE KEY` 保證您永遠不會意外地為同一種語言儲存兩個相互競爭的翻譯。以這種方式建構的模組添加第 33 種語言，不需要任何架構變更，也不需要對現有資料列做任何改動——只是新增翻譯資料列而已。

在讀取時，**回退鏈(fallback chain)**決定實際向訪客展示哪一筆翻譯資料列：首先嘗試訪客請求的確切 locale；如果不存在，則嘗試該 locale 的基礎語言(例如，對於 `de_AT` 的請求嘗試 `de`)；如果仍然不存在，則回退到模組設定的預設語言，然後是網站的預設語言，最後是硬編碼的最後手段(`en_US`)。訪客總是能看到*某些*有意義的內容，而不是空白欄位，編輯者也永遠不會被強制要求在發布前將所有內容翻譯成每一種語言。

## 第二部分 — PTT News 模組：架構與執行時期行為

`pttnews` 是 XOOPS 2.8.0 中 PTT 的真實參考實作——一個小型新聞模組(分類和文章)，專門用於端到端地示範該模式，與極簡模組 `pttdemo` 一起提供。

### 2.1 資料庫架構

`pttnews` 定義了五個表(參見 `sql/mysql.sql`)：

| 表                       | 作用                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | 分類的基礎表：`category_id`、`slug`、時間戳記 |
| `pttnews_category_tr`   | 分類的翻譯：`category_id`、`locale`、`title`、`description` |
| `pttnews_article`       | 文章的基礎表：`article_id`、`category_id`、`slug`、`is_published`、`publish_at`、時間戳記 |
| `pttnews_article_tr`    | 文章的翻譯：`article_id`、`locale`、`title`、`summary`、`body`、`meta_title`、`meta_description` |
| `pttnews_locale`        | 模組自有的**內容語言登錄檔**(見下文)  |

兩個翻譯表都帶有 `UNIQUE KEY (parent_id, locale)`，正如第 1.3 節所描述的那樣，兩者都使用擴展為 `VARCHAR(35)` 的 `locale` 欄位，以便能容納完整的 BCP-47 標籤，如 `pt_BR` 或 `zh_Hant`，而不僅僅是兩字母代碼。

### 2.2 內容語言登錄檔(`pttnews_locale`)

這是超越最小 PTT 模式的部分，也是 `pttnews` 管理*哪些*內容語言存在的核心。`pttnews` 沒有硬編碼一個 locale 清單，而是儲存自己的登錄表：`locale_id`、`tag`、`native_name`、`fallback_tag`、`is_enabled`、`weight`。

這個登錄檔刻意獨立於安裝了哪些 XOOPS UI 語言套件。即使沒有為 `pttnews` 本身安裝保加利亞語 UI 語言套件，網站管理員也可以為文章啟用「保加利亞語」內容語言——訪客隨後會在英語(或其他語言)的管理/UI 框架內閱讀保加利亞語的文章內文。`ContentLocaleRepository::all()` 確實會交叉參照已安裝的 UI 套件(透過 `InstalledLanguagePackDiscovery`，如果該服務不可用，則回退到掃描 `language/*/global.php`)，但這純粹是為了用 `ui_pack_available` 標記每一列，作為給編輯者的提示——絕不是作為對允許哪些內容語言的限制。

`ContentLocaleService` 是登錄檔規則所在之處：

- **`select()`** 按順序嘗試來選擇立即渲染的唯一最佳 locale：請求的標籤、請求標籤的基礎語言、模組設定的預設值、網站的預設值，最後是硬編碼的 `en_US`。
- **`chain()`** 建構*整個*有序的回退清單，而不是單一的優勝者——在 UI 需要依序嘗試多個翻譯資料列的任何地方使用(例如，在渲染一個清單時，其中每篇文章可能有不同的實際可用語言)。
- **`assertNoFallbackCycles()`** 在建構時遍歷每一列的 `fallback_tag` 鏈，如果兩個 locale 相互回退，則拋出例外，防止無限迴圈到達渲染層。
- **`editorState()`** 精確計算編輯表單應該顯示哪些 locale 資料列：每一個已經有已儲存翻譯的 locale，加上管理員正在主動新增的任何 locale，同時即使在管理員從登錄檔中停用或移除某個 locale 之後，仍然允許編輯之前使用過的該 locale(`editorRows()` 為孤立的翻譯合成一個帶 `is_removed` 標誌的佔位資料列，以便編輯者永遠不會失去對內容的存取權限，即使該內容在技術上對新的編輯「不可見」)。

`ContentLocaleContext::fromRequest()` 是大多數前端頁面使用的唯一進入點：它載入登錄檔，解析模組預設值和網站預設值，讀取任何 `locale` 查詢參數覆寫，並回傳一個攜帶已解析 locale 標籤的不可變物件，加上一個產生渲染就緒語言切換器的 `links()` 輔助方法(每個啟用的 locale 一個連結，正確標記為 `active`，對於阿拉伯語、希伯來語和波斯語等從右到左書寫的語言，`direction` 已經透過 `Xmf\I18n\Direction` 解析完畢)。

### 2.3 讀取翻譯內容

`Repository\NewsRepository` 是基礎資料列與翻譯資料列連接的地方。典型的讀取方法接受一個請求的 locale，透過 `ContentLocaleService` 解析它，並在 `(id, locale)` 上對翻譯表執行 `LEFT JOIN`，當精確連接沒有產生資料列時，回退到鏈中的下一個 locale——與第 1.3 節中描述的相同回退邏輯，具體應用於 `pttnews_article_tr` 和 `pttnews_category_tr`。

然後 `ContentPresenter` 取得一個原始連接的資料列，並將其轉換為範本可以直接使用的內容：它建構文章/分類 URL(保留已解析的 `locale` 作為查詢參數，以便明確選擇了某種語言的訪客能繼續以該語言瀏覽)，設定 `html_locale`(底線轉換為連字符的 locale 標籤，正如 HTML `lang` 屬性所要求的那樣)，為範本的 `dir="ltr|rtl"` 屬性解析文字 `direction`，透過 XOOPS 的 `MyTextSanitizer` 和 `HtmlSanitizer::purify()` 清理文章內文，並格式化發布時間戳記。

`ArticleCoverageMatrix` 建構管理「翻譯覆蓋率」儀表板背後的資料：對於每篇文章和每個已註冊的 locale，它報告是否確實存在翻譯資料列，並為該特定的文章/locale 儲存格產生一個即用型編輯 URL——這是管理模式「翻譯矩陣(Translation Matrix)」(每個內容項一列，每個 locale 一欄)的具體實作。

### 2.4 編輯翻譯內容

`Form\ArticleForm`、`Form\CategoryForm` 和 `Form\LocaleFieldset` 建構管理編輯介面。文章的編輯介面不是單一的扁平表單，而是由基礎欄位(slug、分類、發布狀態/日期)加上一個重複的**locale 欄位集(fieldset)**區塊組成——由 `ContentLocaleService::editorState()` 產生的、針對該文章目前涉及的每個 locale 一個區塊。儲存操作會發送一次基礎表更新，加上每個提交的翻譯資料列一次 upsert(如果 `(article_id, locale)` 尚不存在則插入，如果存在則更新——與 PTT 遷移指南中通用描述的「upsert 到翻譯表」步驟相同)。

### 2.5 安裝、更新和範例資料

`SchemaManager` 擁有模組的資料庫生命週期。`ensure()` 在全新安裝和每次模組更新時都會被呼叫：它讀取 `sql/mysql.sql`，將 CREATE TABLE 陳述式與 `information_schema` 進行比較，找出五個表中實際缺少哪些，並只建立那些缺少的表——這使得更新具有冪等性，並且不會破壞現有資料。當 `pttnews_locale` 表本身正在被建立時(全新安裝，或從模組登錄檔出現之前的版本更新)，`ensure()` 也會透過 `ContentLocaleRepository::seedDefaultsIfEmpty()` 播種五個內建預設值(英語、德語、阿拉伯語、法語、西班牙語)，並單獨呼叫 `seedMissingStoredLocales()`，以確保如果已經存在某個尚無登錄檔項目的 locale 的翻譯資料列，該 locale 會被自動加入登錄檔中，而不是悄悄地變得對編輯者不可存取。`ensureLocaleWidth()` 還會將它找到的任何較窄的舊版 `locale` 欄位擴展為目前的 `VARCHAR(35)`，以便較舊的安裝今後能夠安全地接收 BCP-47 標籤。

`loadSamplesIfEmpty()` 是管理儀表板中顯示的「載入範例內容」操作(`admin.php` 中的 `_AM_PTTNEWS_SAMPLE_*` 常數)：它從 `testdata/` 下的 YAML fixture 檔案中載入一小組固定的示範分類和文章，翻譯成五種內建 locale——但僅在模組的所有表仍然完全為空時才會這樣做，因此它永遠不會覆蓋真實內容。

## 第三部分 — 將您自己的模組轉換為 PTT 架構

從高層次來看，將現有模組從單一語言(或遺留方括號標籤)儲存遷移到 PTT 需要六個步驟：

1. **拆分您的架構。** 對於目前混合了結構性欄位和可翻譯欄位的每個表，建立一個新的 `<表>_tr` 表，僅包含可翻譯欄位加上 `locale`，並添加 `UNIQUE KEY (parent_id, locale)`(如果您的儲存引擎支援，還需添加一個回到基礎表的 `FOREIGN KEY ... ON DELETE CASCADE`)。將基礎表的其餘欄位保留為純結構：ID、slug、日期、狀態旗標、外鍵。
2. **在程式碼中對兩個部分進行建模。** 一個基礎領域類別加上一個帶有 `setTranslation()`/`getTranslation(string $locale)` 的翻譯類別，反映了 `pttnews` 的 base/`_tr` 劃分，防止這兩個關注點相互滲漏。
3. **添加一個翻譯儲存庫(repository)。** 一個方法用於 `upsert()` 一列翻譯(在唯一鍵 `(parent_id, locale)` 上插入或更新)，另一個方法用於 `findExact()` 單一列——這就是持久層需要支援對翻譯進行完整 CRUD 操作的全部內容。
4. **以與 `pttnews` 相同的方式解析 locale。** 如果您的模組可以依賴於 `pttnews`，則直接重複使用 `ContentLocaleService`/`ContentLocaleContext`，或者在您自己的模組中重複相同的三個想法：一個帶有回退標籤和權重的已啟用內容語言的小型登錄檔，一對 `select()`/`chain()` 方法用於解析單一 locale 與完整回退清單，以及對 `fallback_tag` 的循環偵測。無論哪種方式，如果您不需要完整的登錄表，`Xmf\Ptt\LocaleFallback::chain()` 都可作為通用的、獨立於模組的建構區塊使用。
5. **一次性遷移遺留內容，然後將其保留為安全網。** 如果您的模組目前儲存 xLanguage 方括號標籤內容，請在一次性遷移指令碼中透過 `Xmf\Ptt\XLanguageParser` 執行它，以填充新的翻譯表，但至少在一個版本發布期間將舊欄位保留在原位(唯讀)，僅在尚不存在 PTT 翻譯資料列時才回退到它——在確定所有資料列都已遷移之前，切勿刪除遺留資料。
6. **最後更新您的管理介面。** 添加一個「翻譯矩陣」風格的概覽(每個項目一列，每個 locale 一欄，類似於 `ArticleCoverageMatrix`)，以及在每個編輯表單上添加一個重複的 locale 欄位集區塊(類似於 `Form\LocaleFieldset`)，這樣編輯者就能一目了然地看到覆蓋情況，並且無需搜尋即可添加缺失的翻譯。

`pttdemo` 模組是展示步驟 1-4 的最小骨架，幾乎沒有其他邏輯分散注意力；`pttnews`(本模組)是包含分類、文章、管理儀表板、範例資料以及疊加在其上的內容語言登錄檔的實際版本；而隨本模組附帶的開發者指南(`docs/PTT_Migration_Guide.md`)加上翻譯者指南(`docs/Translators_Guide.md`)分別從開發者和翻譯者的角度涵蓋了相同的內容。將這三者一起閱讀是轉換真實模組的最快途徑。
