<?php
/**
 * Installer main english strings declaration file
 *
 * @copyright    (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license          GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package          installer
 * @since            2.3.0
 * @author           Haruki Setoyama  <haruki@planewave.org>
 * @author           Kazumi Ono <webmaster@myweb.ne.jp>
 * @author           Skalpa Keo <skalpa@xoops.org>
 * @author           Taiwen Jiang <phppp@users.sourceforge.net>
 * @author           dugris <dugris@frxoops.org>
 */
// _LANGCODE: hu
// _CHARSET : UTF-8
// Translator: XOOPS Translation Team
define('SHOW_HIDE_HELP', 'Súgószöveg megjelenítése/elrejtése');
// License
//define('LICENSE_NOT_WRITEABLE', 'A "%s" licencfájl NEM írható!');
//define('LICENSE_IS_WRITEABLE', '%s A licenc írható.');
// Configuration check page
define('SERVER_API', 'Szerver API');
define('PHP_EXTENSION', '%s kiterjesztés');
define('CHAR_ENCODING', 'Karakterkódolás');
define('XML_PARSING', 'XML feldolgozás');
define('REQUIREMENTS', 'Követelmények');
define('_PHP_VERSION', 'PHP verzió');
define('RECOMMENDED_SETTINGS', 'Ajánlott beállítások');
define('RECOMMENDED_EXTENSIONS', 'Ajánlott kiterjesztések');
define('SETTING_NAME', 'Beállítás neve');
define('RECOMMENDED', 'Ajánlott');
define('CURRENT', 'Jelenlegi');
define('RECOMMENDED_EXTENSIONS_MSG', 'Ezek a bővítmények nem szükségesek a normál használathoz, de szükségesek lehetnek
 bizonyos speciális szolgáltatások (például a többnyelvű vagy RSS-támogatás) felfedezéséhez. Ezért ajánlott telepíteni őket.');
define('NONE', 'Nincs');
define('SUCCESS', 'Siker');
define('WARNING', 'Figyelmeztetés');
define('FAILED', 'Sikertelen');
// Titles (main and pages)
define('XOOPS_INSTALL_WIZARD', 'XOOPS telepítési varázsló');
define('LANGUAGE_SELECTION', 'Nyelv kiválasztása');
define('LANGUAGE_SELECTION_TITLE', 'Válassza ki a nyelvét');        // L128
define('INTRODUCTION', 'Bevezetés');
define('INTRODUCTION_TITLE', 'Üdvözöljük a XOOPS telepítési varázslóban');        // L0
define('CONFIGURATION_CHECK', 'Konfiguráció ellenőrzése');
define('CONFIGURATION_CHECK_TITLE', 'A szerver konfigurációjának ellenőrzése');
define('PATHS_SETTINGS', 'Elérési útvonal beállítások');
define('PATHS_SETTINGS_TITLE', 'Elérési útvonal beállítások');
define('DATABASE_CONNECTION', 'Adatbázis kapcsolat');
define('DATABASE_CONNECTION_TITLE', 'Adatbázis kapcsolat');
define('DATABASE_CONFIG', 'Adatbázis konfiguráció');
define('DATABASE_CONFIG_TITLE', 'Adatbázis konfiguráció');
define('CONFIG_SAVE', 'Konfiguráció mentése');
define('CONFIG_SAVE_TITLE', 'A rendszerkonfiguráció mentése');
define('TABLES_CREATION', 'Táblák létrehozása');
define('TABLES_CREATION_TITLE', 'Adatbázis táblák létrehozása');
define('INITIAL_SETTINGS', 'Kezdeti beállítások');
define('INITIAL_SETTINGS_TITLE', 'Adja meg kezdeti beállításait');
define('DATA_INSERTION', 'Adatbeszúrás');
define('DATA_INSERTION_TITLE', 'Beállítások mentése az adatbázisba');
define('WELCOME', 'Üdvözlet');
define('WELCOME_TITLE', 'Üdvözöljük a XOOPS webhelyén');        // L0
// Settings (labels and help text)
define('XOOPS_PATHS', 'XOOPS fizikai elérési utak');
define('XOOPS_URLS', 'Webes helyek');
define('XOOPS_ROOT_PATH_LABEL', 'XOOPS dokumentumok gyökér fizikai elérési útja');
define('XOOPS_ROOT_PATH_HELP', 'Fizikai elérési út a XOOPS dokumentumok (kiszolgált) könyvtárához, perjel nélkül');
define('XOOPS_LIB_PATH_LABEL', 'XOOPS könyvtárkönyvtár');
define('XOOPS_LIB_PATH_HELP', 'Physical path to the XOOPS library directory WITHOUT trailing slash, for forward compatibility. Locate the folder out of ' . XOOPS_ROOT_PATH_LABEL . ' to make it secure.');
define('XOOPS_DATA_PATH_LABEL', 'XOOPS adatfájlok könyvtára');
define('XOOPS_DATA_PATH_HELP', 'Physical path to the XOOPS data files (writable) directory WITHOUT trailing slash, for forward compatibility. Locate the folder out of ' . XOOPS_ROOT_PATH_LABEL . ' to make it secure.');
define('XOOPS_URL_LABEL', 'Webhely helye (URL)'); // L56
define('XOOPS_URL_HELP', 'Fő URL, amely a XOOPS telepítéséhez lesz használva'); // L58
define('LEGEND_CONNECTION', 'Szerver kapcsolat');
define('LEGEND_DATABASE', 'Adatbázis'); // L51
define('DB_HOST_LABEL', 'Szerver hoszt neve');    // L27
define('DB_HOST_HELP', 'Az adatbázis-kiszolgáló gazdagépneve. Ha nem biztos benne, a <em>localhost</em> a legtöbb esetben működik'); // L67
define('DB_USER_LABEL', 'Felhasználónév');    // L28
define('DB_USER_HELP', 'Az adatbázis-kiszolgálóhoz való csatlakozáshoz használt felhasználói fiók neve'); // L65
define('DB_PASS_LABEL', 'Jelszó');    // L52
define('DB_PASS_HELP', 'Az adatbázis felhasználói fiókjának jelszava'); // L68
define('DB_NAME_LABEL', 'Adatbázis neve');    // L29
define('DB_NAME_HELP', 'Az adatbázis neve a gazdagépen. A telepítő megpróbálja létrehozni az adatbázist, ha nem létezik'); // L64
define('DB_CHARSET_LABEL', 'Adatbázis karakterkészlet');
define('DB_CHARSET_HELP', 'MySQL tartalmaz karakterkészlet-támogatást, amely lehetővé teszi adatok tárolását különféle karakterkészletek használatával, és összehasonlítások végrehajtását különféle leválogatások alapján.');
define('DB_COLLATION_LABEL', 'Adatbázis rendezés');
define('DB_COLLATION_HELP', 'A leválogatás a karakterkészlet karaktereinek összehasonlítására szolgáló szabályok halmaza.');
define('DB_PREFIX_LABEL', 'Tábla előtag');    // L30
define('DB_PREFIX_HELP', 'Ez az előtag minden új táblához hozzáadódik, hogy elkerülje a névütközéseket az adatbázisban. Ha nem biztos benne, tartsa meg az alapértelmezett értéket'); // L63
define('DB_PCONNECT_LABEL', 'Állandó kapcsolat használata');    // L54
define('DB_PCONNECT_HELP', 'Az alapértelmezett érték a „Nem”. Hagyja üresen, ha nem biztos benne'); // L69
define('DB_DATABASE_LABEL', 'Adatbázis');
define('LEGEND_ADMIN_ACCOUNT', 'Rendszergazdai fiók');
define('ADMIN_LOGIN_LABEL', 'Admin bejelentkezés'); // L37
define('ADMIN_EMAIL_LABEL', 'Adminisztrátori e-mail'); // L38
define('ADMIN_PASS_LABEL', 'Admin jelszó'); // L39
define('ADMIN_CONFIRMPASS_LABEL', 'Jelszó megerősítése'); // L74
// Buttons
define('BUTTON_PREVIOUS', 'Előző'); // L42
define('BUTTON_NEXT', 'Folytatás'); // L47
// Messages
define('XOOPS_FOUND', '%s található');
define('CHECKING_PERMISSIONS', 'Fájl- és könyvtárengedélyek ellenőrzése...'); // L82
define('IS_NOT_WRITABLE', '%s NEM írható.'); // L83
define('IS_WRITABLE', '%s írható.'); // L84
define('XOOPS_PATH_FOUND', 'Elérési út található.');
//define('READY_CREATE_TABLES', 'Nem észleltünk XOOPS táblát.<br>A telepítő készen áll a XOOPS rendszertáblák létrehozására.');
define('XOOPS_TABLES_FOUND', 'A XOOPS rendszertáblák már léteznek az adatbázisban.'); // L131
define('XOOPS_TABLES_CREATED', 'XOOPS rendszertáblázatok létrejöttek.');
//define('READY_INSERT_DATA', 'A telepítő készen áll a kezdeti adatok beszúrására az adatbázisba.');
//define('READY_SAVE_MAINFILE', 'A telepítő készen áll a megadott beállítások mentésére a <em>mainfile.php</em> fájlba.');
define('SAVED_MAINFILE', 'Beállítások mentve');
define('SAVED_MAINFILE_MSG', 'A telepítő elmentette a megadott beállításokat a <em>mainfile.php</em> és a <em>secure.php</em> mappába.');
define('DATA_ALREADY_INSERTED', 'XOOPS adat található az adatbázisban.');
define('DATA_INSERTED', 'A kezdeti adatok bekerültek az adatbázisba.');
// %s is database name
define('DATABASE_CREATED', 'Adatbázis %s létrehozva!'); // L43
// %s is table name
define('TABLE_NOT_CREATED', 'Nem sikerült létrehozni a %s táblát'); // L118
define('TABLE_CREATED', '%s táblázat létrehozva.'); // L45
define('ROWS_INSERTED', '%d bejegyzés beszúrva a %s táblába.'); // L119
define('ROWS_FAILED', 'Nem sikerült %d bejegyzést beszúrni a %s táblába.'); // L120
define('TABLE_ALTERED', 'A %s táblázat frissítve.'); // L133
define('TABLE_NOT_ALTERED', 'A %s tábla frissítése nem sikerült.'); // L134
define('TABLE_DROPPED', 'A %s táblázat kimaradt.'); // L163
define('TABLE_NOT_DROPPED', 'A %s tábla törlése nem sikerült.'); // L164
// Error messages
define('ERR_COULD_NOT_ACCESS', 'Nem sikerült elérni a megadott mappát. Kérjük, ellenőrizze, hogy létezik-e, és olvasható-e a szerver számára.');
define('ERR_NO_XOOPS_FOUND', 'Nem található XOOPS telepítés a megadott mappában.');
define('ERR_INVALID_EMAIL', 'Érvénytelen e-mail'); // L73
define('ERR_REQUIRED', 'Az információ kötelező.'); // L41
define('ERR_PASSWORD_MATCH', 'A két jelszó nem egyezik');
define('ERR_NEED_WRITE_ACCESS', 'A szervernek írási hozzáférést kell adni a következő fájlokhoz és mappákhoz<br>(azaz <em>chmod 775 directory_name</em> UNIX/LINUX szerveren)<br>Ha nem érhetők el, vagy nem jön létre megfelelően, kérjük, hozza létre manuálisan, és állítsa be a megfelelő engedélyeket.');
define('ERR_NO_DATABASE', 'Nem sikerült adatbázist létrehozni. A részletekért forduljon a szerver rendszergazdájához.'); // L31
define('ERR_NO_DBCONNECTION', 'Nem sikerült csatlakozni az adatbázis-kiszolgálóhoz.'); // L106
define('ERR_WRITING_CONSTANT', 'A %s állandó írása sikertelen.'); // L122
define('ERR_COPY_MAINFILE', 'Nem sikerült átmásolni a terjesztési fájlt ide: %s');
define('ERR_WRITE_MAINFILE', 'Nem sikerült írni a %s-ba. Kérjük, ellenőrizze a fájl engedélyét, és próbálja újra.');
define('ERR_READ_MAINFILE', 'A %s nem nyitható meg olvasásra');
define('ERR_INVALID_DBCHARSET', "A '%s' karakterkészlet nem támogatott.");
define('ERR_INVALID_DBCOLLATION', "A '%s' leválogatás nem támogatott.");
define('ERR_CHARSET_NOT_SET', 'Az alapértelmezett karakterkészlet nincs beállítva a XOOPS adatbázishoz.');
define('_INSTALL_CHARSET', 'UTF-8');
define('SUPPORT', 'Támogatás');
define('LOGIN', 'Hitelesítés');
define('LOGIN_TITLE', 'Hitelesítés');
define('USER_LOGIN', 'Rendszergazdai bejelentkezés');
define('USERNAME', 'Felhasználónév :');
define('PASSWORD', 'Jelszó :');
define('ICONV_CONVERSION', 'Karakterkészlet konverzió');
define('ZLIB_COMPRESSION', 'Zlib tömörítés');
define('IMAGE_FUNCTIONS', 'Képfunkciók');
define('IMAGE_METAS', 'Kép metaadatai (exif)');
define('FILTER_FUNCTIONS', 'Szűrő funkciók');
define('ADMIN_EXIST', 'A rendszergazdai fiók már létezik.');
define('CONFIG_SITE', 'Webhely konfiguráció');
define('CONFIG_SITE_TITLE', 'Webhely konfiguráció');
define('MODULES', 'Modulok telepítése');
define('MODULES_TITLE', 'Modulok telepítése');
define('THEME', 'Téma kiválasztása');
define('THEME_TITLE', 'Alapértelmezett téma kiválasztása');
define('INSTALLED_MODULES', 'A következő modulok lettek telepítve.');
define('NO_MODULES_FOUND', 'Nem találhatók modulok.');
define('NO_INSTALLED_MODULES', 'Nincs modul telepítve.');
define('THEME_NO_SCREENSHOT', 'Nincs találat a képernyőképből');
define('IS_VALOR', ' => ');
// password message
define('PASSWORD_LABEL', 'Jelszó erőssége');
define('PASSWORD_DESC', 'Jelszó nincs megadva');
define('PASSWORD_GENERATOR', 'Jelszógenerátor');
define('PASSWORD_GENERATE', 'Generálás');
define('PASSWORD_COPY', 'Másolás');
define('PASSWORD_VERY_WEAK', 'Nagyon gyenge');
define('PASSWORD_WEAK', 'Gyenge');
define('PASSWORD_BETTER', 'Jobb');
define('PASSWORD_MEDIUM', 'Közepes');
define('PASSWORD_STRONG', 'Erős');
define('PASSWORD_STRONGEST', 'Legerősebb');
//2.5.7
define('WRITTEN_LICENSE', 'Írta: XOOPS %s Licenckulcs: <strong>%s</strong>');
//2.5.8
define('CHMOD_CHGRP_REPEAT', 'Újrapróbálás');
define('CHMOD_CHGRP_IGNORE', 'Használd így is');
define('CHMOD_CHGRP_ERROR', 'Előfordulhat, hogy a telepítő nem tudja írni a %1$s konfigurációs fájlt.<p>PHP fájlokat ír a %2$s felhasználó és a %3$s csoport alá.<p>A %4$s/ könyvtárban a %5$s felhasználó és a %6$s csoport található');
//2.5.9
define('CURL_HTTP', 'Ügyfél URL könyvtára (cURL)');
define('XOOPS_COOKIE_DOMAIN_LABEL', 'Cookie-domain a webhelyhez');
define('XOOPS_COOKIE_DOMAIN_HELP', 'Domain a cookie-k beállításához. Üres lehet, a teljes gazdagép a URL webhelyről (www.example.com), vagy a regisztrált domain aldomainek nélkül (example.com) az aldomainek közötti megosztáshoz (www.example.com és blog.example.com.)');
define('INTL_SUPPORT', 'Internationalizációs funkciók');
define('XOOPS_SOURCE_CODE', 'XOOPS itt: GitHub');
define('XOOPS_INSTALLING', 'Telepítés folyamatban');
define('XOOPS_ERROR_ENCOUNTERED', 'Hiba');
define('XOOPS_ERROR_SEE_BELOW', 'Az üzenetekhez lásd alább.');
define('MODULES_AVAILABLE', 'Elérhető modulok');
define('INSTALL_THIS_MODULE', '%s hozzáadása');
//2.5.11
define('ERR_COPY_CONFIG_FILE', 'Nem sikerült másolni a konfigurációs fájlt %s');
//2.7.0
// website name and slogan
define('_WEBSITE_NAME', 'XOOPS Webhely');
define('_WEBSITE_SLOGAN', 'Csak használd!');
define('_WEBSITE_META_KEYWORDS', 'xoops, webalkalmazás-keretrendszer, cms, tartalomkezelő rendszer');
define('_WEBSITE_FOOTER', "Üzemeltető: XOOPS © 2001-{X_YEAR} <a href='https://xoops.org' rel='external' title='The XOOPS Project'>A XOOPS Projekt</a>");
define('_WEBSITE_COPYRIGHT', 'Copyright © 2001-{X_YEAR}');
define('_WEBSITE_DESCRIPTION', 'A XOOPS egy dinamikus objektum-orientált nyílt forráskódú portálszkript, amely PHP nyelven íródott.');
define('_WEBSITE_CENSOR_REPLACE', 'HOpp');
// 2.7.1
define('MISSING_REQUIRED_EXTENSIONS', 'Required PHP extensions are missing');
define('MISSING_REQUIRED_EXTENSIONS_MSG', 'XOOPS cannot be installed because the following mandatory PHP extension(s) are not available: %s. Enable them in your PHP configuration (php.ini) and restart your web server, then reload this page.');
