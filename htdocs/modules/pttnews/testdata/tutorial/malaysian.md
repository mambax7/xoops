# PTT News: Panduan Kandungan Berbilang Bahasa dalam XOOPS 2.8.0

## Bahagian 1 — Bagaimana XOOPS 2.8.0 Mengendalikan Berbilang Bahasa

XOOPS sentiasa memisahkan *bahasa antara muka* daripada *kandungan*. Memahami pemisahan ini adalah kunci kepada segala-galanya yang lain dalam panduan ini.

### 1.1 Dua jenis "bahasa" yang berbeza dalam XOOPS

XOOPS 2.8.0 sebenarnya menangani bahasa pada dua lapisan bebas:

1. **Pakej bahasa UI** — terjemahan statik berasaskan fail bagi label, butang, dan mesej sistem. Ini terletak di bawah `language/<code>/` di dalam teras XOOPS dan di dalam setiap modul, sebagai fail PHP biasa penuh dengan pemalar `define('_SUATU_KUNCI', 'Sesuatu Teks');`. Bahasa UI pelawat dipilih sekali sahaja (oleh konfigurasi tapak, keutamaan pelayar/sesi pelawat, atau parameter pertanyaan `language`) dan setiap pemalar `_SUATU_KUNCI` yang digunakan di mana-mana sahaja pada halaman diselesaikan daripada pakej tunggal itu. Inilah yang kebanyakan orang maksudkan dengan "menterjemah XOOPS" dan inilah yang disediakan oleh pakej modul seperti `admin.php`, `main.php`, dan `modinfo.php`.

2. **Locale kandungan (content locales)** — bahasa yang digunakan untuk menulis sekeping *data* (artikel, kategori, penerangan produk). Ini tiada kaitan dengan pakej bahasa UI yang dipasang. Seorang pelawat berbahasa Jerman mungkin melayari tapak yang antara mukanya dalam Bahasa Inggeris, sambil membaca artikel yang hanya wujud dalam Bahasa Perancis dan Jerman. XOOPS 2.8.0 tidak menyelesaikan masalah ini pada peringkat teras — ia adalah kebimbangan setiap modul, dan ia adalah masalah yang corak **Jadual Terjemahan Selari (Parallel Translation Tables, PTT)** wujud untuk menyelesaikannya.

Mengelirukan kedua-duanya adalah kesilapan paling biasa apabila menambah "sokongan berbilang bahasa" kepada modul: memasang pakej bahasa UI Poland **tidak** memberikan modul keupayaan untuk menyimpan versi Poland bagi artikel berita. Itu memerlukan PTT.

### 1.2 Pendekatan tradisional (lama): tag kurungan xLanguage

Sebelum PTT, banyak modul XOOPS menyimpan kandungan berbilang bahasa dengan menggabungkan setiap bahasa ke dalam satu medan teks menggunakan tag kurungan, contohnya:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Semasa pemaparan, pembantu (xLanguage) mengimbas rentetan, mencari blok yang sepadan dengan bahasa UI semasa, dan hanya memaparkan blok itu. Ini berfungsi, tetapi ia mempunyai kos sebenar: setiap baris berkembang dengan setiap bahasa yang anda tambah, tiada cara untuk mengetahui bahasa yang benar-benar hadir tanpa menghurai keseluruhan rentetan, pengindeksan pangkalan data dan carian teks penuh dalam satu bahasa adalah mustahil, dan menambah bahasa baharu sepenuhnya bermakna mengedit setiap baris sedia ada dan bukannya hanya memasukkan baris baharu. `Xmf\Ptt\XLanguageParser` wujud khusus untuk membaca format tag kurungan lama ini supaya ia boleh dihijrahkan daripadanya.

### 1.3 Pendekatan moden: Jadual Terjemahan Selari (PTT)

PTT membahagikan setiap *perkara* yang boleh diterjemahkan kepada dua jadual:

- **Jadual asas (base table)** yang mengandungi segala yang neutral bahasa: ID berangka, slug/kunci URL, cap masa, status penerbitan, dan kunci asing kepada jadual asas lain. Terdapat tepat satu baris asas bagi setiap "perkara", tidak kira berapa banyak bahasa ia telah diterjemahkan.
- **Jadual terjemahan (translation table)** yang mengandungi segala yang *khusus bahasa*: tajuk, ringkasan, badan, tajuk/penerangan SEO. Terdapat satu baris terjemahan bagi setiap pasangan (baris asas, locale) — sebanyak baris seperti terjemahan yang anda ada, dan tidak lebih satu baris pun.

Kedua-dua jadual diikat bersama oleh ID baris asas ditambah lajur `locale`, dan `UNIQUE KEY` ke atas `(base_id, locale)` menjamin anda tidak akan sesekali secara tidak sengaja menyimpan dua terjemahan yang bersaing bagi bahasa yang sama. Menambah bahasa ke-33 kepada modul yang dibina dengan cara ini tidak memerlukan sebarang perubahan skema dan tiada perubahan kepada baris sedia ada — ia hanyalah baris terjemahan baharu.

Semasa membaca, **rantaian fallback (fallback chain)** menentukan baris terjemahan yang sebenarnya ditunjukkan kepada pelawat: cuba dahulu locale tepat yang diminta pelawat; jika ia tidak wujud, cuba bahasa asas locale tersebut (contohnya `de` untuk permintaan `de_AT`); jika masih tidak wujud, jatuh kembali kepada bahasa lalai yang dikonfigurasi modul, kemudian bahasa lalai tapak, dan akhirnya jalan terakhir yang dikodkan keras (`en_US`). Pelawat sentiasa melihat *sesuatu* yang munasabah dan bukannya medan kosong, dan editor tidak pernah dipaksa untuk menterjemah segala-galanya ke dalam setiap bahasa sebelum penerbitan.

## Bahagian 2 — Modul PTT News: Seni Bina dan Tingkah Laku Masa Jalan

`pttnews` adalah pelaksanaan rujukan sebenar PTT dalam XOOPS 2.8.0 — modul berita kecil (kategori dan artikel) yang dibina khusus untuk menunjukkan corak dari hujung ke hujung, bersama-sama dengan modul minimum `pttdemo`.

### 2.1 Skema pangkalan data

`pttnews` mentakrifkan lima jadual (lihat `sql/mysql.sql`):

| Jadual                  | Peranan                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Jadual asas untuk kategori: `category_id`, `slug`, cap masa |
| `pttnews_category_tr`   | Terjemahan kategori: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Jadual asas untuk artikel: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, cap masa |
| `pttnews_article_tr`    | Terjemahan artikel: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | **Daftar bahasa kandungan** modul sendiri (lihat di bawah)  |

Kedua-dua jadual terjemahan membawa `UNIQUE KEY (parent_id, locale)`, tepat seperti yang diterangkan dalam Bahagian 1.3, dan kedua-duanya menggunakan lajur `locale` yang dilebarkan kepada `VARCHAR(35)` supaya ia boleh menampung tag BCP-47 penuh seperti `pt_BR` atau `zh_Hant`, bukan sekadar kod dua huruf.

### 2.2 Daftar bahasa kandungan (`pttnews_locale`)

Ini adalah bahagian yang melangkaui corak PTT minimum, dan ia adalah inti bagaimana `pttnews` menguruskan *bahasa kandungan* mana yang wujud. Berbanding mengekod keras senarai locale, `pttnews` menyimpan jadual daftarnya sendiri: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Daftar ini sengaja bebas daripada pakej bahasa UI XOOPS mana yang dipasang. Pentadbir tapak boleh mendayakan bahasa kandungan "Bulgaria" untuk artikel walaupun tiada pakej bahasa UI Bulgaria dipasang untuk `pttnews` itu sendiri — pelawat kemudiannya akan membaca badan artikel Bulgaria di dalam bingkai admin/UI Bahasa Inggeris (atau lain-lain). `ContentLocaleRepository::all()` memang merujuk silang pakej UI yang dipasang (melalui `InstalledLanguagePackDiscovery`, dengan kembali kepada mengimbas `language/*/global.php` jika perkhidmatan itu tidak tersedia) semata-mata untuk menandakan setiap baris dengan `ui_pack_available`, sebagai petunjuk kepada editor — tidak sesekali sebagai sekatan ke atas bahasa kandungan mana yang dibenarkan.

`ContentLocaleService` adalah tempat peraturan daftar itu berada:

- **`select()`** memilih satu locale terbaik untuk dipaparkan sekarang, dengan mencuba mengikut susunan: tag yang diminta, bahasa asas tag yang diminta, lalai yang dikonfigurasi modul, lalai tapak, dan akhirnya `en_US` yang dikodkan keras.
- **`chain()`** membina *keseluruhan* senarai fallback yang tersusun dan bukannya satu pemenang — digunakan di mana-mana sahaja UI perlu mencuba beberapa baris terjemahan secara berurutan (contohnya, semasa memaparkan senarai di mana setiap artikel mungkin mempunyai bahasa sebenar yang berbeza tersedia).
- **`assertNoFallbackCycles()`** melalui rantaian `fallback_tag` setiap baris semasa pembinaan dan melontarkan pengecualian jika dua locale jatuh kembali kepada satu sama lain, menghalang gelung tak terhingga daripada sesekali mencapai lapisan pemaparan.
- **`editorState()`** mengira dengan tepat baris locale mana yang harus dipaparkan oleh borang penyuntingan: setiap locale yang sudah mempunyai terjemahan tersimpan, ditambah mana-mana locale yang admin sedang aktif menambah, sambil masih membenarkan locale yang digunakan sebelum ini disunting walaupun selepas pentadbir menyahdayakan atau membuang ia daripada daftar (`editorRows()` mensintesis baris pemegang tempat yang dibendera `is_removed` untuk terjemahan yatim, supaya editor tidak sesekali kehilangan akses kepada kandungan yang secara teknikal "tidak kelihatan" untuk suntingan baharu).

`ContentLocaleContext::fromRequest()` adalah satu-satunya titik masuk yang digunakan oleh kebanyakan halaman bahagian hadapan: ia memuatkan daftar, menyelesaikan lalai modul dan lalai tapak, membaca sebarang tulis-ganti parameter pertanyaan `locale`, dan memberikan satu objek tidak berubah yang membawa tag locale yang diselesaikan ditambah kaedah pembantu `links()` yang menghasilkan penukar bahasa sedia pamer (satu pautan bagi setiap locale yang didayakan, ditandakan dengan betul sebagai `active`, dengan `direction` telah diselesaikan melalui `Xmf\I18n\Direction` untuk bahasa yang ditulis dari kanan ke kiri seperti Arab, Ibrani, dan Parsi).

### 2.3 Membaca kandungan yang diterjemah

`Repository\NewsRepository` adalah tempat baris asas disertakan dengan baris terjemahan. Kaedah membaca tipikal menerima locale yang diminta, menyelesaikannya melalui `ContentLocaleService`, dan melaksanakan `LEFT JOIN` pada jadual terjemahan pada `(id, locale)`, kembali kepada locale seterusnya dalam rantaian apabila gabungan tepat tidak menghasilkan baris — logik fallback yang sama seperti yang diterangkan dalam Bahagian 1.3, digunakan secara konkrit kepada `pttnews_article_tr` dan `pttnews_category_tr`.

`ContentPresenter` kemudian mengambil baris gabungan mentah dan mengubahnya menjadi sesuatu yang templat boleh gunakan secara terus: ia membina URL artikel/kategori (mengekalkan `locale` yang diselesaikan sebagai parameter pertanyaan supaya pelawat yang secara jelas memilih bahasa terus melayari dalamnya), menetapkan `html_locale` (tag locale dengan garis bawah ditukar kepada sengkang, seperti yang diperlukan oleh atribut HTML `lang`), menyelesaikan `direction` teks untuk atribut templat `dir="ltr|rtl"`, membersihkan badan artikel melalui `MyTextSanitizer` dan `HtmlSanitizer::purify()` XOOPS, dan memformat cap masa penerbitan.

`ArticleCoverageMatrix` membina data di sebalik papan pemuka admin "liputan terjemahan": bagi setiap artikel dan setiap locale berdaftar, ia melaporkan sama ada baris terjemahan benar-benar wujud, dan menghasilkan URL suntingan sedia guna untuk sel artikel/locale tertentu itu — pelaksanaan konkrit corak admin "Translation Matrix" (satu baris bagi setiap item kandungan, satu lajur bagi setiap locale).

### 2.4 Menyunting kandungan yang diterjemah

`Form\ArticleForm`, `Form\CategoryForm`, dan `Form\LocaleFieldset` membina skrin penyuntingan admin. Berbanding satu borang rata, skrin penyuntingan artikel terdiri daripada medan asas (slug, kategori, status/tarikh penerbitan) ditambah blok **fieldset locale** berulang — satu blok bagi setiap locale yang sedang bermain untuk artikel itu, dihasilkan oleh `ContentLocaleService::editorState()`. Menyimpan menghantar satu kemas kini jadual asas ditambah satu upsert bagi setiap baris terjemahan yang dihantar (sisipan jika `(article_id, locale)` belum wujud, kemas kini jika ia wujud — langkah "upsert ke dalam jadual terjemahan" yang sama seperti yang diterangkan secara umum dalam panduan migrasi PTT).

### 2.5 Pemasangan, kemas kini, dan data sampel

`SchemaManager` memiliki kitaran hayat pangkalan data modul. `ensure()` dipanggil semasa pemasangan baharu dan setiap kemas kini modul: ia membaca `sql/mysql.sql`, membandingkan penyataan CREATE TABLE dengan `information_schema` untuk mencari jadual mana antara lima yang benar-benar hilang, dan hanya mencipta yang itu — menjadikan kemas kini idempoten dan tidak merosakkan data sedia ada. Apabila jadual `pttnews_locale` sendiri yang sedang dicipta (pemasangan baharu, atau kemas kini daripada versi modul pra-daftar), `ensure()` juga menyemai lima lalai terbina dalam (Bahasa Inggeris, Jerman, Arab, Perancis, Sepanyol) melalui `ContentLocaleRepository::seedDefaultsIfEmpty()`, dan secara berasingan memanggil `seedMissingStoredLocales()` untuk memastikan jika baris terjemahan sudah wujud bagi locale yang belum mempunyai entri daftar, locale itu ditambah secara automatik ke daftar berbanding menjadi tidak boleh diakses secara senyap kepada editor. `ensureLocaleWidth()` juga melebarkan mana-mana lajur `locale` lama yang lebih sempit yang ia jumpai kepada `VARCHAR(35)` semasa, supaya pemasangan lebih lama boleh menerima tag BCP-47 dengan selamat sejak dari sekarang.

`loadSamplesIfEmpty()` adalah tindakan "Muatkan Kandungan Sampel" yang dipaparkan pada papan pemuka admin (pemalar `_AM_PTTNEWS_SAMPLE_*` dalam `admin.php`): ia memuatkan set tetap kecil kategori dan artikel demo, diterjemahkan ke dalam lima locale terbina dalam, daripada fail fixture YAML di bawah `testdata/` — tetapi hanya jika semua jadual modul masih kosong sepenuhnya, jadi ia tidak sesekali boleh menulis ganti kandungan sebenar.

## Bahagian 3 — Menukar Modul Anda Sendiri kepada Seni Bina PTT

Pada tahap tinggi, memindahkan modul sedia ada daripada storan satu bahasa (atau tag kurungan lama) kepada PTT adalah enam langkah:

1. **Pisahkan skema anda.** Bagi setiap jadual yang kini mencampurkan lajur struktur dan boleh diterjemah, cipta jadual `<jadual>_tr` baharu yang mengandungi hanya lajur boleh diterjemah ditambah `locale`, dan tambah `UNIQUE KEY (parent_id, locale)` (dengan `FOREIGN KEY ... ON DELETE CASCADE` kembali kepada jadual asas, jika enjin storan anda menyokongnya). Biarkan lajur baki jadual asas sebagai struktur tulen: ID, slug, tarikh, bendera status, kunci asing.
2. **Modelkan kedua-dua separuh dalam kod.** Kelas domain asas ditambah kelas terjemahan dengan `setTranslation()`/`getTranslation(string $locale)`, yang mencerminkan pemisahan base/`_tr` `pttnews`, menghalang kedua-dua kebimbangan ini daripada bocor antara satu sama lain.
3. **Tambah repositori terjemahan.** Satu kaedah untuk `upsert()` baris terjemahan (sisip-atau-kemas kini pada kunci unik `(parent_id, locale)`) dan satu untuk `findExact()` satu baris tunggal — itulah sahaja yang lapisan ketekalan perlukan untuk menyokong CRUD penuh ke atas terjemahan.
4. **Selesaikan locale dengan cara yang sama seperti `pttnews`.** Sama ada guna semula `ContentLocaleService`/`ContentLocaleContext` secara terus jika modul anda boleh bergantung kepada `pttnews`, atau ulangi tiga idea yang sama dalam modul anda sendiri: daftar kecil bahasa kandungan yang didayakan dengan tag fallback dan berat, pasangan `select()`/`chain()` untuk menyelesaikan satu locale berbanding senarai fallback penuh, dan pengesanan kitaran pada `fallback_tag`. Walau apa pun, `Xmf\Ptt\LocaleFallback::chain()` tersedia sebagai blok binaan generik, bebas modul jika anda tidak memerlukan jadual daftar penuh.
5. **Hijrahkan kandungan lama sekali, kemudian kekalkannya sebagai jaring keselamatan.** Jika modul anda kini menyimpan kandungan tag kurungan xLanguage, jalankannya melalui `Xmf\Ptt\XLanguageParser` dalam skrip migrasi sekali sahaja untuk mengisi jadual terjemahan baharu, tetapi kekalkan lajur lama di tempatnya (baca sahaja) untuk sekurang-kurangnya satu keluaran, hanya kembali kepadanya apabila belum ada baris terjemahan PTT — jangan sesekali padam data lama sehingga anda pasti semua baris telah dihijrahkan.
6. **Kemas kini UI admin anda yang terakhir.** Tambah gambaran keseluruhan gaya "Translation Matrix" (satu baris bagi setiap item, satu lajur bagi setiap locale, seperti `ArticleCoverageMatrix`) dan blok fieldset locale berulang pada setiap borang penyuntingan (seperti `Form\LocaleFieldset`) supaya editor boleh melihat liputan sepintas lalu dan menambah terjemahan yang hilang tanpa perlu mencarinya.

Modul `pttdemo` adalah rangka minimum yang menunjukkan langkah 1-4 secara terasing dengan hampir tiada logik lain untuk mengalih perhatian daripadanya; `pttnews` (modul ini) adalah versi realistik dengan kategori, artikel, papan pemuka admin, data sampel, dan daftar bahasa kandungan yang berlapis di atasnya; dan panduan pembangun (`docs/PTT_Migration_Guide.md`) ditambah panduan penterjemah (`docs/Translators_Guide.md`) yang disertakan dalam modul ini merangkumi bidang yang sama daripada sudut pandangan pembangun dan penterjemah masing-masing. Membaca ketiga-tiganya bersama-sama adalah cara terpantas untuk menukar modul sebenar.
