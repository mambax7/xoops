# PTT News: XOOPS 2.8.0'da Çok Dilli İçerik Rehberi

## Bölüm 1 — XOOPS 2.8.0 Birden Fazla Dili Nasıl Yönetir

XOOPS her zaman *arayüz dilini* *içerikten* ayırmıştır. Bu ayrımı anlamak, bu rehberdeki her şeyin anahtarıdır.

### 1.1 XOOPS'ta "Dil"in İki Farklı Türü

XOOPS 2.8.0 aslında dille iki bağımsız katmanda ilgilenir:

1. **UI dil paketleri** — etiketlerin, düğmelerin ve sistem mesajlarının statik, dosya tabanlı çevirileri. Bunlar, XOOPS çekirdeğinin içinde ve her modülün içinde `language/<code>/` altında, `define('_BAZI_ANAHTAR', 'Bazı Metin');` sabitleriyle dolu düz PHP dosyaları olarak bulunur. Bir ziyaretçinin UI dili bir kez seçilir (site yapılandırması, ziyaretçinin tarayıcı/oturum tercihi veya bir `language` sorgu parametresi tarafından) ve bir sayfada herhangi bir yerde kullanılan her `_BAZI_ANAHTAR` sabiti bu tek paketten çözülür. Çoğu insanın "XOOPS'u çevirmek" derken kastettiği şey budur ve `admin.php`, `main.php` ve `modinfo.php` gibi modül paketlerinin sağladığı şey de budur.

2. **İçerik yerel ayarları (content locales)** — bir *veri* parçasının (bir makale, bir kategori, bir ürün açıklaması) yazıldığı dil(ler). Bunun hangi UI dil paketinin yüklü olduğuyla hiçbir ilgisi yoktur. Almanca konuşan bir ziyaretçi, arayüzü İngilizce olan bir sitede gezinirken, yalnızca Fransızca ve Almanca olarak var olan bir makaleyi okuyabilir. XOOPS 2.8.0 bu sorunu çekirdek düzeyinde çözmez — bu her modülün kendi meselesidir ve tam olarak **Paralel Çeviri Tabloları (Parallel Translation Tables, PTT)** deseninin çözmek için var olduğu sorundur.

İkisini birbirine karıştırmak, bir modüle "çok dilli destek" eklerken yapılan en yaygın hatadır: Lehçe bir UI dil paketi yüklemek, bir modüle bir haber makalesinin Lehçe versiyonunu depolama yeteneği **vermez**. Bunun için PTT gereklidir.

### 1.2 Geleneksel (eski) yaklaşım: xLanguage köşeli parantez etiketleri

PTT'den önce, birçok XOOPS modülü, köşeli parantez etiketlerini kullanarak her dili tek bir metin alanında birleştirerek çok dilli içeriği depoluyordu, örneğin:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Oluşturma sırasında, bir yardımcı (xLanguage) dizeyi tarar, mevcut UI diliyle eşleşen bloğu bulur ve yalnızca o bloğu görüntülerdi. Bu çalışır, ancak gerçek maliyetleri vardır: eklediğiniz her dille her satır büyür, tüm dizeyi ayrıştırmadan hangi dillerin gerçekten mevcut olduğunu bilmenin bir yolu yoktur, tek bir dilde veritabanı indeksleme ve tam metin arama imkansızdır ve tamamen yeni bir dil eklemek, yeni satırlar eklemek yerine mevcut her satırı düzenlemek anlamına gelir. `Xmf\Ptt\XLanguageParser`, bu eski köşeli parantez etiket biçimini okumak için özel olarak var olur, böylece ondan uzaklaşılabilir.

### 1.3 Modern yaklaşım: Paralel Çeviri Tabloları (PTT)

PTT, çevrilebilir her *şeyi* iki tabloya böler:

- Dil açısından nötr olan her şeyi içeren bir **temel tablo (base table)**: sayısal ID, slug/URL anahtarı, zaman damgaları, yayın durumu ve diğer temel tablolara yabancı anahtarlar. Kaç dile çevrildiğine bakılmaksızın, "şey" başına tam olarak bir temel satır vardır.
- Dile *özgü* olan her şeyi içeren bir **çeviri tablosu (translation table)**: başlık, özet, gövde, SEO başlığı/açıklaması. Her (temel satır, locale) çifti için bir çeviri satırı vardır — sahip olduğunuz çeviri kadar satır, bir fazla değil.

İki tablo, temel satırın ID'si artı bir `locale` sütunu ile birbirine bağlanır ve `(base_id, locale)` üzerinde bir `UNIQUE KEY`, aynı dil için yanlışlıkla iki rakip çeviri saklamanızın asla mümkün olmayacağını garanti eder. Bu şekilde inşa edilmiş bir modüle 33. bir dil eklemek sıfır şema değişikliğine ve mevcut satırlarda sıfır değişikliğe mal olur — bunlar basitçe yeni çeviri satırlarıdır.

Okuma sırasında, bir **geri dönüş zinciri (fallback chain)**, bir ziyaretçiye gerçekte hangi çeviri satırının gösterileceğine karar verir: önce ziyaretçinin istediği tam locale'yi dener; bu mevcut değilse, o locale'nin temel dilini dener (örneğin `de_AT` isteği için `de`); bu hala mevcut değilse, modülün yapılandırılmış varsayılan diline, ardından sitenin varsayılan diline ve son olarak sabit kodlanmış son çareye (`en_US`) geri döner. Ziyaretçi her zaman boş bir alan yerine *anlamlı bir şey* görür ve editörler yayınlamadan önce her şeyi her dile çevirmeye asla zorlanmaz.

## Bölüm 2 — PTT News Modülü: Mimari ve Çalışma Zamanı Davranışı

`pttnews`, XOOPS 2.8.0'ın PTT'nin gerçek dünya referans uygulamasıdır — minimal `pttdemo` modülüyle birlikte, deseni baştan sona göstermek için özel olarak oluşturulmuş küçük bir haber modülü (kategoriler ve makaleler).

### 2.1 Veritabanı şeması

`pttnews` beş tablo tanımlar (bkz. `sql/mysql.sql`):

| Tablo                  | Rol                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Kategoriler için temel tablo: `category_id`, `slug`, zaman damgaları |
| `pttnews_category_tr`   | Kategorilerin çevirileri: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Makaleler için temel tablo: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, zaman damgaları |
| `pttnews_article_tr`    | Makalelerin çevirileri: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Modülün kendi **içerik dili sicili** (aşağıya bakın)  |

Her iki çeviri tablosu da, tam olarak Bölüm 1.3'te açıklandığı gibi bir `UNIQUE KEY (parent_id, locale)` taşır ve her ikisi de `pt_BR` veya `zh_Hant` gibi tam BCP-47 etiketlerini tutabilmesi için `VARCHAR(35)`'e genişletilmiş bir `locale` sütunu kullanır, yalnızca iki harfli kodları değil.

### 2.2 İçerik dili sicili (`pttnews_locale`)

Bu, minimal PTT deseninin ötesine geçen kısımdır ve `pttnews`'in *hangi* içerik dillerinin var olduğunu nasıl yönettiğinin kalbidir. Bir locale listesini sabit kodlamak yerine, `pttnews` kendi sicil tablosunu depolar: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Bu sicil, hangi XOOPS UI dil paketlerinin yüklü olduğundan kasıtlı olarak bağımsızdır. Bir site yöneticisi, `pttnews`'in kendisi için hiçbir Bulgarca UI dil paketi yüklü olmasa bile makaleler için "Bulgarca" bir içerik dili etkinleştirebilir — ziyaretçiler o zaman İngilizce (veya başka bir) yönetici/UI çerçevesi içinde Bulgarca makale gövdelerini okurdu. `ContentLocaleRepository::all()` aslında yüklü UI paketlerini çapraz referanslar (bu hizmet mevcut değilse `language/*/global.php` taramasına geri dönerek `InstalledLanguagePackDiscovery` üzerinden), ancak bu tamamen her satırı `ui_pack_available` ile işaretlemek içindir, editörler için bir ipucu olarak — hangi içerik dillerinin izin verildiğine dair bir kısıtlama olarak asla değil.

`ContentLocaleService`, sicil kurallarının yaşadığı yerdir:

- **`select()`**, sırasıyla deneyerek şu anda oluşturulacak tek en iyi locale'yi seçer: istenen etiket, istenen etiketin temel dili, modülün yapılandırılmış varsayılanı, sitenin varsayılanı ve son olarak sabit kodlanmış `en_US`.
- **`chain()`**, tek bir kazanan yerine *tüm* sıralı geri dönüş listesini oluşturur — UI'ın sırayla birden fazla çeviri satırını denemesi gereken her yerde kullanılır (örneğin, her makalenin farklı bir gerçek dili mevcut olabileceği bir liste oluştururken).
- **`assertNoFallbackCycles()`**, yapım sırasında her satırın `fallback_tag` zincirini dolaşır ve iki locale birbirine geri dönüyorsa bir istisna fırlatır, sonsuz bir döngünün render katmanına asla ulaşmasını engeller.
- **`editorState()`**, bir düzenleme formunun tam olarak hangi locale satırlarını görüntülemesi gerektiğini hesaplar: zaten kaydedilmiş bir çevirisi olan her locale, artı yöneticinin aktif olarak eklediği herhangi bir locale, bir yönetici onu sicilden devre dışı bıraktıktan veya kaldırdıktan sonra bile önceden kullanılmış bir locale'nin düzenlenmesine hala izin verirken (`editorRows()`, editörlerin teknik olarak yeni düzenlemeler için "görünmez" olan içeriğe erişimlerini asla kaybetmemeleri için sahipsiz çeviriler için `is_removed` bayraklı bir yer tutucu satır sentezler).

`ContentLocaleContext::fromRequest()`, çoğu ön uç sayfasının kullandığı tek giriş noktasıdır: sicili yükler, modül varsayılanını ve site varsayılanını çözer, herhangi bir `locale` sorgu dizesi geçersiz kılmasını okur ve çözülmüş locale etiketini artı arabelleğe alınmış, oluşturmaya hazır bir dil değiştirici üreten bir `links()` yardımcı yöntemini taşıyan tek bir değişmez nesne döndürür (etkinleştirilen her locale için bir bağlantı, `active` olarak doğru şekilde işaretlenmiş, Arapça, İbranice ve Farsça gibi sağdan sola yazılan diller için `Xmf\I18n\Direction` aracılığıyla zaten çözülmüş `direction` ile).

### 2.3 Çevrilmiş içeriği okuma

`Repository\NewsRepository`, temel satırların çeviri satırlarıyla birleştirildiği yerdir. Tipik okuma yöntemleri, istenen bir locale'yi kabul eder, bunu `ContentLocaleService` aracılığıyla çözer ve `(id, locale)` üzerinde çeviri tablosunda bir `LEFT JOIN` gerçekleştirir, tam birleşim hiçbir satır üretmediğinde zincirdeki bir sonraki locale'ye geri döner — Bölüm 1.3'te açıklanan aynı geri dönüş mantığı, `pttnews_article_tr` ve `pttnews_category_tr`'ye somut olarak uygulanır.

`ContentPresenter` daha sonra ham, birleştirilmiş bir satırı alır ve onu bir şablonun doğrudan kullanabileceği bir şeye dönüştürür: makale/kategori URL'lerini oluşturur (bir dili açıkça seçen bir ziyaretçinin o dilde gezinmeye devam etmesi için çözülmüş `locale`'yi bir sorgu parametresi olarak koruyarak), `html_locale`'yi ayarlar (HTML `lang` özniteliğinin gerektirdiği gibi alt çizgilerin tirelere dönüştürüldüğü locale etiketi), şablonun `dir="ltr|rtl"` özniteliği için metin `direction`'ını çözer, makale gövdesini XOOPS'un `MyTextSanitizer` ve `HtmlSanitizer::purify()`'ı aracılığıyla arındırır ve yayın zaman damgasını biçimlendirir.

`ArticleCoverageMatrix`, yönetici "çeviri kapsamı" panosunun arkasındaki verileri oluşturur: her makale ve her kayıtlı locale için, bir çeviri satırının gerçekten var olup olmadığını bildirir ve o belirli makale/locale hücresi için kullanıma hazır bir düzenleme URL'si üretir — yönetici deseni "Çeviri Matrisi (Translation Matrix)"nin somut uygulaması (içerik öğesi başına bir satır, locale başına bir sütun).

### 2.4 Çevrilmiş içeriği düzenleme

`Form\ArticleForm`, `Form\CategoryForm` ve `Form\LocaleFieldset`, yönetici düzenleme ekranlarını oluşturur. Tek bir düz form yerine, bir makalenin düzenleme ekranı, temel alanlardan (slug, kategori, yayın durumu/tarihi) artı `ContentLocaleService::editorState()` tarafından üretilen, o makale için o anda geçerli olan her locale için bir blok olan, tekrarlayan bir **locale fieldset** bloğundan oluşur. Kaydetme, gönderilen her çeviri satırı için bir temel tablo güncellemesi artı bir upsert gönderir (`(article_id, locale)` henüz mevcut değilse bir ekleme, mevcutsa bir güncelleme — PTT geçiş kılavuzunda genel olarak açıklanan aynı "çeviri tablosuna upsert" adımı).

### 2.5 Kurulum, güncelleme ve örnek veriler

`SchemaManager`, modülün veritabanı yaşam döngüsüne sahiptir. `ensure()`, hem yeni bir kurulumda hem de her modül güncellemesinde çağrılır: `sql/mysql.sql`'i okur, beş tablodan hangilerinin gerçekten eksik olduğunu bulmak için CREATE TABLE ifadelerini `information_schema` ile karşılaştırır ve yalnızca onları oluşturur — bu, güncellemeleri idempotent ve mevcut veriler için yıkıcı olmayan hale getirir. `pttnews_locale` tablosunun kendisi oluşturuluyorsa (yeni kurulum veya modülün sicil öncesi bir sürümünden güncelleme), `ensure()` ayrıca `ContentLocaleRepository::seedDefaultsIfEmpty()` aracılığıyla beş yerleşik varsayılanı (İngilizce, Almanca, Arapça, Fransızca, İspanyolca) tohumlar ve henüz bir sicil girişi olmayan bir locale için çeviri satırları zaten mevcutsa, o locale'nin editörler için sessizce erişilemez hale gelmek yerine otomatik olarak sicile eklenmesini sağlamak için ayrı olarak `seedMissingStoredLocales()`'i çağırır. `ensureLocaleWidth()` ayrıca bulduğu daha dar eski `locale` sütununu mevcut `VARCHAR(35)`'e genişletir, böylece eski kurulumlar bundan sonra güvenle BCP-47 etiketleri alabilir.

`loadSamplesIfEmpty()`, yönetici panosunda görüntülenen "Örnek İçerik Yükle" eylemidir (`admin.php`'deki `_AM_PTTNEWS_SAMPLE_*` sabitleri): `testdata/` altındaki YAML fixture dosyalarından, beş yerleşik locale'ye çevrilmiş küçük, sabit bir demo kategori ve makale seti yükler — ancak yalnızca modülün tüm tabloları hala tamamen boşsa, bu nedenle gerçek içeriğin üzerine asla yazamaz.

## Bölüm 3 — Kendi Modülünüzü PTT Mimarisine Dönüştürme

Yüksek düzeyde, mevcut bir modülü tek dilli (veya eski köşeli parantez etiketli) depolamadan PTT'ye taşımak altı adımdır:

1. **Şemanızı bölün.** Şu anda yapısal ve çevrilebilir sütunları karıştıran her tablo için, yalnızca çevrilebilir sütunları artı `locale`'yi içeren yeni bir `<tablo>_tr` tablosu oluşturun ve bir `UNIQUE KEY (parent_id, locale)` ekleyin (depolama motorunuz destekliyorsa, temel tabloya geri dönen bir `FOREIGN KEY ... ON DELETE CASCADE` ile). Temel tablonun geri kalan sütunlarını saf yapı olarak bırakın: ID'ler, slug'lar, tarihler, durum bayrakları, yabancı anahtarlar.
2. **Her iki yarıyı da kodda modelleyin.** `pttnews`'in base/`_tr` bölünmesini yansıtan, `setTranslation()`/`getTranslation(string $locale)`'a sahip bir temel alan sınıfı artı bir çeviri sınıfı, bu iki endişenin birbirine sızmasını önler.
3. **Bir çeviri deposu (repository) ekleyin.** Bir çeviri satırını `upsert()` etmek için bir yöntem (`(parent_id, locale)` benzersiz anahtarı üzerinde ekle-veya-güncelle) ve tek bir satırı `findExact()` etmek için bir yöntem — kalıcılık katmanının çeviriler üzerinde tam CRUD'u desteklemesi için ihtiyaç duyduğu tek şey budur.
4. **Locale'leri `pttnews` ile aynı şekilde çözün.** Modülünüz `pttnews`'e bağımlı olabiliyorsa doğrudan `ContentLocaleService`/`ContentLocaleContext`'i yeniden kullanın veya kendi modülünüzde aynı üç fikri tekrarlayın: geri dönüş etiketleri ve ağırlıkları olan etkin içerik dillerinin küçük bir sicili, tek bir locale'yi tam bir geri dönüş listesine karşı çözmek için bir `select()`/`chain()` çifti ve `fallback_tag` üzerinde döngü tespiti. Her iki durumda da, tam bir sicil tablosuna ihtiyacınız yoksa `Xmf\Ptt\LocaleFallback::chain()` genel, modülden bağımsız bir yapı taşı olarak mevcuttur.
5. **Eski içeriği bir kez taşıyın, ardından bir güvenlik ağı olarak koruyun.** Modülünüz şu anda xLanguage köşeli parantez etiketli içerik depoluyorsa, yeni çeviri tablosunu doldurmak için bunu tek seferlik bir geçiş betiğinde `Xmf\Ptt\XLanguageParser`'dan geçirin, ancak en az bir sürüm boyunca eski sütunu yerinde (salt okunur) tutun, yalnızca henüz bir PTT çeviri satırı mevcut olmadığında ona geri dönün — tüm satırların taşındığından emin olana kadar eski verileri asla silmeyin.
6. **Yönetici arayüzünüzü en son güncelleyin.** "Çeviri Matrisi" tarzında bir genel bakış ekleyin (öğe başına bir satır, locale başına bir sütun, `ArticleCoverageMatrix` gibi) ve her düzenleme formunda tekrarlayan bir locale fieldset bloğu ekleyin (`Form\LocaleFieldset` gibi), böylece editörler kapsamı bir bakışta görebilir ve aramak zorunda kalmadan eksik bir çeviri ekleyebilirler.

`pttdemo` modülü, neredeyse hiçbir dikkat dağıtıcı başka mantık olmadan 1-4. adımları izole bir şekilde gösteren minimal iskelettir; `pttnews` (bu modül) kategoriler, makaleler, bir yönetici panosu, örnek veriler ve üzerine katmanlanmış içerik dili siciliyle gerçekçi versiyondur; ve bu modülle birlikte gelen geliştirici kılavuzu (`docs/PTT_Migration_Guide.md`) artı çevirmen kılavuzu (`docs/Translators_Guide.md`), sırasıyla geliştiricinin ve çevirmenin bakış açısından aynı zemini kapsar. Üçünü birlikte okumak, gerçek bir modülü dönüştürmenin en hızlı yoludur.
