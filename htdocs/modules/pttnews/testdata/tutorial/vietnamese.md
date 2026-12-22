# PTT News: Hướng dẫn về Nội dung Đa ngôn ngữ trong XOOPS 2.8.0

## Phần 1 — XOOPS 2.8.0 Xử lý Nhiều Ngôn ngữ Như Thế Nào

XOOPS luôn tách biệt *ngôn ngữ giao diện* khỏi *nội dung*. Hiểu được sự tách biệt này là chìa khóa cho mọi thứ khác trong hướng dẫn này.

### 1.1 Hai loại "ngôn ngữ" khác nhau trong XOOPS

XOOPS 2.8.0 thực tế xử lý ngôn ngữ ở hai tầng độc lập:

1. **Gói ngôn ngữ giao diện (UI)** — các bản dịch tĩnh, dựa trên tệp của nhãn, nút và thông báo hệ thống. Chúng nằm dưới `language/<code>/` bên trong lõi XOOPS và bên trong mỗi module, dưới dạng các tệp PHP thông thường chứa đầy các hằng số `define('_MOT_KHOA_NAO_DO', 'Một văn bản nào đó');`. Ngôn ngữ giao diện của một khách truy cập được chọn một lần (bởi cấu hình trang web, tùy chọn trình duyệt/phiên của khách truy cập, hoặc một tham số truy vấn `language`) và mỗi hằng số `_MOT_KHOA_NAO_DO` được sử dụng ở bất kỳ đâu trên trang đều được giải quyết từ đúng một gói đó. Đây là điều mà hầu hết mọi người muốn nói khi "dịch XOOPS", và đây là điều mà các gói module như `admin.php`, `main.php`, và `modinfo.php` cung cấp.

2. **Locale nội dung (content locales)** — (các) ngôn ngữ mà một phần *dữ liệu* (một bài viết, một danh mục, một mô tả sản phẩm) được viết bằng. Điều này không liên quan gì đến việc gói ngôn ngữ giao diện nào được cài đặt. Một khách truy cập nói tiếng Đức có thể duyệt một trang web có giao diện bằng tiếng Anh, trong khi đọc một bài viết chỉ tồn tại bằng tiếng Pháp và tiếng Đức. XOOPS 2.8.0 không giải quyết vấn đề này ở cấp độ lõi — đó là mối quan tâm của từng module riêng lẻ, và đó chính xác là vấn đề mà mẫu thiết kế **Bảng Dịch song song (Parallel Translation Tables, PTT)** tồn tại để giải quyết.

Nhầm lẫn giữa hai điều này là lỗi phổ biến nhất khi thêm "hỗ trợ đa ngôn ngữ" vào một module: cài đặt một gói ngôn ngữ giao diện tiếng Ba Lan **không** cho một module khả năng lưu trữ phiên bản tiếng Ba Lan của một bài báo tin tức. Điều đó cần đến PTT.

### 1.2 Cách tiếp cận truyền thống (cũ): thẻ dấu ngoặc vuông xLanguage

Trước khi có PTT, nhiều module XOOPS lưu trữ nội dung đa ngôn ngữ bằng cách nối mỗi ngôn ngữ vào một trường văn bản duy nhất bằng cách sử dụng thẻ dấu ngoặc vuông, ví dụ:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Tại thời điểm hiển thị, một trình trợ giúp (xLanguage) quét chuỗi, tìm khối phù hợp với ngôn ngữ giao diện hiện tại, và chỉ hiển thị khối đó. Điều này hoạt động, nhưng có chi phí thực sự: mỗi hàng tăng lên với mỗi ngôn ngữ bạn thêm vào, không có cách nào để biết ngôn ngữ nào thực sự tồn tại mà không phân tích toàn bộ chuỗi, việc lập chỉ mục cơ sở dữ liệu và tìm kiếm toàn văn bản trên một ngôn ngữ duy nhất là không thể, và việc thêm một ngôn ngữ hoàn toàn mới có nghĩa là chỉnh sửa mọi hàng hiện có thay vì chỉ đơn giản chèn hàng mới. `Xmf\Ptt\XLanguageParser` tồn tại đặc biệt để đọc định dạng thẻ dấu ngoặc vuông cũ này để có thể di chuyển khỏi nó.

### 1.3 Cách tiếp cận hiện đại: Bảng Dịch song song (PTT)

PTT chia mỗi *thứ* có thể dịch được thành hai bảng:

- Một **bảng cơ sở (base table)** chứa mọi thứ trung lập về ngôn ngữ: ID số, slug/khóa URL, dấu thời gian, trạng thái xuất bản, và khóa ngoại đến các bảng cơ sở khác. Có chính xác một hàng cơ sở cho mỗi "thứ", bất kể nó đã được dịch sang bao nhiêu ngôn ngữ.
- Một **bảng dịch (translation table)** chứa mọi thứ *thuộc về* ngôn ngữ cụ thể: tiêu đề, tóm tắt, nội dung chính, tiêu đề/mô tả SEO. Có một hàng dịch cho mỗi cặp (hàng cơ sở, locale) — số hàng đúng bằng số bản dịch bạn có, không nhiều hơn một hàng nào.

Hai bảng được liên kết với nhau bằng ID của hàng cơ sở cộng với cột `locale`, và một `UNIQUE KEY` trên `(base_id, locale)` đảm bảo bạn không bao giờ có thể vô tình lưu trữ hai bản dịch cạnh tranh cho cùng một ngôn ngữ. Việc thêm ngôn ngữ thứ 33 vào một module được xây dựng theo cách này không tốn bất kỳ thay đổi lược đồ nào và không có thay đổi nào đối với các hàng hiện có — đó đơn giản là các hàng dịch mới.

Khi đọc, một **chuỗi dự phòng (fallback chain)** quyết định hàng dịch nào thực sự được hiển thị cho khách truy cập: trước tiên thử locale chính xác mà khách truy cập đã yêu cầu; nếu nó không tồn tại, thử ngôn ngữ cơ sở của locale đó (ví dụ: `de` cho yêu cầu `de_AT`); nếu vẫn không tồn tại, quay lại ngôn ngữ mặc định đã cấu hình của module, sau đó là ngôn ngữ mặc định của trang web, và cuối cùng là một phương án cuối cùng được mã hóa cứng (`en_US`). Khách truy cập luôn thấy *một cái gì đó* hợp lý thay vì một trường trống, và biên tập viên không bao giờ bị buộc phải dịch mọi thứ sang mọi ngôn ngữ trước khi xuất bản.

## Phần 2 — Module PTT News: Kiến trúc và Hành vi Thời gian Chạy

`pttnews` là triển khai tham chiếu thực tế của PTT trong XOOPS 2.8.0 — một module tin tức nhỏ (danh mục và bài viết) được xây dựng đặc biệt để minh họa mẫu thiết kế từ đầu đến cuối, cùng với module tối giản `pttdemo`.

### 2.1 Lược đồ cơ sở dữ liệu

`pttnews` định nghĩa năm bảng (xem `sql/mysql.sql`):

| Bảng                  | Vai trò                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Bảng cơ sở cho danh mục: `category_id`, `slug`, dấu thời gian |
| `pttnews_category_tr`   | Bản dịch của danh mục: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Bảng cơ sở cho bài viết: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, dấu thời gian |
| `pttnews_article_tr`    | Bản dịch của bài viết: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | **Sổ đăng ký ngôn ngữ nội dung** riêng của module (xem bên dưới)  |

Cả hai bảng dịch đều mang `UNIQUE KEY (parent_id, locale)`, chính xác như được mô tả trong phần 1.3, và cả hai đều sử dụng cột `locale` được mở rộng thành `VARCHAR(35)` để có thể chứa các thẻ BCP-47 đầy đủ như `pt_BR` hoặc `zh_Hant`, không chỉ mã hai chữ cái.

### 2.2 Sổ đăng ký ngôn ngữ nội dung (`pttnews_locale`)

Đây là phần vượt ra ngoài mẫu PTT tối giản, và đó là trái tim của cách `pttnews` quản lý *ngôn ngữ nội dung nào* tồn tại. Thay vì mã hóa cứng một danh sách các locale, `pttnews` lưu trữ bảng sổ đăng ký riêng của nó: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Sổ đăng ký này được cố tình độc lập với việc gói ngôn ngữ giao diện XOOPS nào được cài đặt. Một quản trị viên trang web có thể bật ngôn ngữ nội dung "tiếng Bulgaria" cho bài viết ngay cả khi không có gói ngôn ngữ giao diện tiếng Bulgaria nào được cài đặt cho chính `pttnews` — khách truy cập khi đó sẽ đọc nội dung bài viết tiếng Bulgaria bên trong một khung quản trị/giao diện tiếng Anh (hoặc ngôn ngữ khác). `ContentLocaleRepository::all()` thực sự đối chiếu chéo các gói giao diện đã cài đặt (thông qua `InstalledLanguagePackDiscovery`, quay lại quét `language/*/global.php` nếu dịch vụ đó không khả dụng) hoàn toàn chỉ để đánh dấu mỗi hàng bằng `ui_pack_available`, như một gợi ý cho biên tập viên — không bao giờ là một hạn chế về việc ngôn ngữ nội dung nào được phép.

`ContentLocaleService` là nơi các quy tắc của sổ đăng ký tồn tại:

- **`select()`** chọn một locale tốt nhất duy nhất để hiển thị ngay lập tức, thử theo thứ tự: thẻ được yêu cầu, ngôn ngữ cơ sở của thẻ được yêu cầu, mặc định đã cấu hình của module, mặc định của trang web, và cuối cùng là `en_US` được mã hóa cứng.
- **`chain()`** xây dựng *toàn bộ* danh sách dự phòng theo thứ tự thay vì một người chiến thắng duy nhất — được sử dụng ở bất cứ đâu giao diện cần thử nhiều hàng dịch theo trình tự (ví dụ, khi hiển thị một danh sách trong đó mỗi bài viết có thể có một ngôn ngữ thực tế khác nhau khả dụng).
- **`assertNoFallbackCycles()`** duyệt qua chuỗi `fallback_tag` của mỗi hàng tại thời điểm khởi tạo và ném ra một ngoại lệ nếu hai locale dự phòng lẫn nhau, ngăn không cho một vòng lặp vô hạn từng đạt đến lớp hiển thị.
- **`editorState()`** tính toán chính xác những hàng locale nào một biểu mẫu chỉnh sửa nên hiển thị: mọi locale đã có bản dịch được lưu trữ, cộng với bất kỳ locale nào mà quản trị viên đang tích cực thêm vào, trong khi vẫn cho phép chỉnh sửa một locale đã được sử dụng trước đó ngay cả sau khi quản trị viên vô hiệu hóa hoặc xóa nó khỏi sổ đăng ký (`editorRows()` tổng hợp một hàng giữ chỗ được đánh dấu `is_removed` cho các bản dịch mồ côi, để biên tập viên không bao giờ mất quyền truy cập vào nội dung mà về mặt kỹ thuật là "vô hình" đối với các chỉnh sửa mới).

`ContentLocaleContext::fromRequest()` là điểm truy cập duy nhất mà hầu hết các trang giao diện người dùng sử dụng: nó tải sổ đăng ký, giải quyết mặc định của module và mặc định của trang web, đọc bất kỳ ghi đè tham số truy vấn `locale` nào, và trả về một đối tượng bất biến duy nhất mang thẻ locale đã được giải quyết cộng với một phương thức trợ giúp `links()` tạo ra một bộ chuyển đổi ngôn ngữ sẵn sàng để hiển thị (một liên kết cho mỗi locale được bật, được đánh dấu chính xác là `active`, với `direction` đã được giải quyết thông qua `Xmf\I18n\Direction` cho các ngôn ngữ viết từ phải sang trái như tiếng Ả Rập, tiếng Do Thái, và tiếng Ba Tư).

### 2.3 Đọc nội dung đã dịch

`Repository\NewsRepository` là nơi các hàng cơ sở được kết hợp với các hàng dịch. Các phương thức đọc điển hình chấp nhận một locale được yêu cầu, giải quyết nó thông qua `ContentLocaleService`, và thực hiện `LEFT JOIN` trên bảng dịch theo `(id, locale)`, quay lại locale tiếp theo trong chuỗi khi phép nối chính xác không tạo ra hàng nào — logic dự phòng tương tự được mô tả trong phần 1.3, được áp dụng cụ thể cho `pttnews_article_tr` và `pttnews_category_tr`.

`ContentPresenter` sau đó lấy một hàng đã nối thô và biến nó thành một cái gì đó mà một mẫu (template) có thể sử dụng trực tiếp: nó xây dựng các URL bài viết/danh mục (bảo toàn `locale` đã giải quyết như một tham số truy vấn để khách truy cập đã chọn rõ ràng một ngôn ngữ tiếp tục duyệt bằng ngôn ngữ đó), đặt `html_locale` (thẻ locale với dấu gạch dưới được chuyển thành dấu gạch nối, theo yêu cầu của thuộc tính HTML `lang`), giải quyết `direction` văn bản cho thuộc tính mẫu `dir="ltr|rtl"`, làm sạch nội dung bài viết thông qua `MyTextSanitizer` và `HtmlSanitizer::purify()` của XOOPS, và định dạng dấu thời gian xuất bản.

`ArticleCoverageMatrix` xây dựng dữ liệu đằng sau bảng điều khiển quản trị "phạm vi dịch thuật": đối với mỗi bài viết và mỗi locale đã đăng ký, nó báo cáo liệu một hàng dịch có thực sự tồn tại hay không, và tạo ra một URL chỉnh sửa sẵn sàng sử dụng cho ô bài viết/locale cụ thể đó — việc triển khai cụ thể của mẫu quản trị "Translation Matrix" (một hàng cho mỗi mục nội dung, một cột cho mỗi locale).

### 2.4 Chỉnh sửa nội dung đã dịch

`Form\ArticleForm`, `Form\CategoryForm`, và `Form\LocaleFieldset` xây dựng các màn hình chỉnh sửa quản trị. Thay vì một biểu mẫu phẳng duy nhất, màn hình chỉnh sửa của một bài viết bao gồm các trường cơ sở (slug, danh mục, trạng thái/ngày xuất bản) cộng với một khối **fieldset locale** lặp lại — một khối cho mỗi locale hiện đang tham gia vào bài viết đó, được tạo ra bởi `ContentLocaleService::editorState()`. Việc lưu sẽ gửi một bản cập nhật bảng cơ sở cộng với một upsert cho mỗi hàng dịch được gửi (một chèn nếu `(article_id, locale)` chưa tồn tại, một cập nhật nếu đã tồn tại — cùng bước "upsert vào bảng dịch" được mô tả chung chung trong hướng dẫn di chuyển PTT).

### 2.5 Cài đặt, cập nhật, và dữ liệu mẫu

`SchemaManager` sở hữu vòng đời cơ sở dữ liệu của module. `ensure()` được gọi cả khi cài đặt mới và mỗi khi cập nhật module: nó đọc `sql/mysql.sql`, so sánh các câu lệnh CREATE TABLE với `information_schema` để tìm ra bảng nào trong số năm bảng thực sự bị thiếu, và chỉ tạo những bảng đó — làm cho các bản cập nhật trở nên idempotent và không phá hủy dữ liệu hiện có. Khi chính bảng `pttnews_locale` là bảng đang được tạo (cài đặt mới, hoặc cập nhật từ phiên bản module trước khi có sổ đăng ký), `ensure()` cũng gieo năm giá trị mặc định tích hợp sẵn (tiếng Anh, tiếng Đức, tiếng Ả Rập, tiếng Pháp, tiếng Tây Ban Nha) thông qua `ContentLocaleRepository::seedDefaultsIfEmpty()`, và gọi riêng `seedMissingStoredLocales()` để đảm bảo rằng nếu các hàng dịch đã tồn tại cho một locale chưa có mục sổ đăng ký, locale đó sẽ tự động được thêm vào sổ đăng ký thay vì âm thầm trở nên không thể truy cập được đối với biên tập viên. `ensureLocaleWidth()` còn mở rộng bất kỳ cột `locale` cũ hẹp hơn nào mà nó tìm thấy thành `VARCHAR(35)` hiện tại, để các bản cài đặt cũ hơn có thể an toàn nhận các thẻ BCP-47 từ nay trở đi.

`loadSamplesIfEmpty()` là hành động "Tải nội dung mẫu" được hiển thị trên bảng điều khiển quản trị (các hằng số `_AM_PTTNEWS_SAMPLE_*` trong `admin.php`): nó tải một tập hợp nhỏ cố định các danh mục và bài viết demo, được dịch sang năm locale tích hợp sẵn, từ các tệp fixture YAML dưới `testdata/` — nhưng chỉ khi tất cả các bảng của module vẫn hoàn toàn trống, vì vậy nó không bao giờ có thể ghi đè lên nội dung thực.

## Phần 3 — Chuyển đổi Module của Bạn sang Kiến trúc PTT

Ở cấp độ cao, việc chuyển một module hiện có từ lưu trữ đơn ngôn ngữ (hoặc thẻ dấu ngoặc vuông cũ) sang PTT là sáu bước:

1. **Chia lược đồ của bạn.** Đối với mỗi bảng hiện đang trộn lẫn các cột cấu trúc và có thể dịch được, tạo một bảng `<bảng>_tr` mới chỉ chứa các cột có thể dịch được cộng với `locale`, và thêm một `UNIQUE KEY (parent_id, locale)` (với một `FOREIGN KEY ... ON DELETE CASCADE` quay lại bảng cơ sở, nếu công cụ lưu trữ của bạn hỗ trợ điều đó). Để lại các cột còn lại của bảng cơ sở như cấu trúc thuần túy: ID, slug, ngày tháng, cờ trạng thái, khóa ngoại.
2. **Mô hình hóa cả hai nửa trong mã.** Một lớp miền cơ sở cộng với một lớp dịch với `setTranslation()`/`getTranslation(string $locale)`, phản ánh sự phân chia base/`_tr` của `pttnews`, ngăn hai mối quan tâm này rò rỉ vào nhau.
3. **Thêm một kho lưu trữ dịch (repository).** Một phương thức để `upsert()` một hàng dịch (chèn-hoặc-cập nhật trên khóa duy nhất `(parent_id, locale)`) và một để `findExact()` một hàng duy nhất — đây là tất cả những gì lớp bền vững cần để hỗ trợ CRUD đầy đủ trên các bản dịch.
4. **Giải quyết locale theo cùng cách như `pttnews`.** Hoặc sử dụng lại trực tiếp `ContentLocaleService`/`ContentLocaleContext` nếu module của bạn có thể phụ thuộc vào `pttnews`, hoặc lặp lại cùng ba ý tưởng trong module riêng của bạn: một sổ đăng ký nhỏ các ngôn ngữ nội dung được bật với thẻ dự phòng và trọng số, một cặp `select()`/`chain()` để giải quyết một locale duy nhất so với danh sách dự phòng đầy đủ, và phát hiện chu trình trên `fallback_tag`. Dù bằng cách nào, `Xmf\Ptt\LocaleFallback::chain()` cũng có sẵn như một khối xây dựng chung, độc lập với module nếu bạn không cần một bảng sổ đăng ký đầy đủ.
5. **Di chuyển nội dung cũ một lần, sau đó giữ nó như một lưới an toàn.** Nếu module của bạn hiện đang lưu trữ nội dung thẻ dấu ngoặc vuông xLanguage, hãy chạy nó qua `Xmf\Ptt\XLanguageParser` trong một script di chuyển một lần để điền vào bảng dịch mới, nhưng giữ cột cũ tại chỗ (chỉ đọc) trong ít nhất một phiên bản phát hành, chỉ quay lại nó khi chưa có hàng dịch PTT nào tồn tại — không bao giờ xóa dữ liệu cũ cho đến khi bạn chắc chắn rằng tất cả các hàng đã được di chuyển.
6. **Cập nhật giao diện quản trị của bạn cuối cùng.** Thêm một tổng quan theo phong cách "Translation Matrix" (một hàng cho mỗi mục, một cột cho mỗi locale, giống như `ArticleCoverageMatrix`) và một khối fieldset locale lặp lại trên mỗi biểu mẫu chỉnh sửa (giống như `Form\LocaleFieldset`) để biên tập viên có thể thấy phạm vi bao phủ chỉ trong một cái nhìn thoáng qua và thêm một bản dịch còn thiếu mà không phải tìm kiếm nó.

Module `pttdemo` là bộ khung tối giản cho thấy các bước 1-4 một cách cô lập với gần như không có logic nào khác gây xao nhãng khỏi chúng; `pttnews` (module này) là phiên bản thực tế với danh mục, bài viết, bảng điều khiển quản trị, dữ liệu mẫu, và sổ đăng ký ngôn ngữ nội dung được phân lớp lên trên; và hướng dẫn dành cho nhà phát triển (`docs/PTT_Migration_Guide.md`) cộng với hướng dẫn dành cho người dịch (`docs/Translators_Guide.md`) đi kèm với module này bao quát cùng một lĩnh vực từ góc nhìn của nhà phát triển và người dịch tương ứng. Đọc cả ba cùng nhau là con đường nhanh nhất để chuyển đổi một module thực.
