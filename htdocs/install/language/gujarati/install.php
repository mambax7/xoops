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
// _LANGCODE: en
// _CHARSET : UTF-8
// Translator: XOOPS Translation Team
define('SHOW_HIDE_HELP', 'સહાય ટેક્સ્ટ બતાવો/છુપાવો');
// License
//define('LICENSE_NOT_WRITEABLE', 'લાઇસન્સ ફાઇલ "%s" લખી શકાય તેવી નથી!');
//define('LICENSE_IS_WRITEABLE', '%s લાઇસન્સ લખી શકાય તેવું છે.');
// Configuration check page
define('SERVER_API', 'સર્વર API');
define('PHP_EXTENSION', '%s એક્સટેન્શન');
define('CHAR_ENCODING', 'કૅરેક્ટર એન્કોડિંગ');
define('XML_PARSING', 'XML પાર્સિંગ');
define('REQUIREMENTS', 'આવશ્યકતાઓ');
define('_PHP_VERSION', 'PHP આવૃત્તિ');
define('RECOMMENDED_SETTINGS', 'ભલામણ કરેલ સેટિંગ્સ');
define('RECOMMENDED_EXTENSIONS', 'ભલામણ કરેલ એક્સટેન્શન્સ');
define('SETTING_NAME', 'સેટિંગ નામ');
define('RECOMMENDED', 'ભલામણ કરેલ');
define('CURRENT', 'વર્તમાન');
define('RECOMMENDED_EXTENSIONS_MSG', 'આ એક્સટેન્શન્સ સામાન્ય ઉપયોગ માટે જરૂરી નથી, પરંતુ કેટલીક વિશિષ્ટ સુવિધાઓ (જેમ કે બહુ-ભાષા અથવા RSS સપોર્ટ) માટે જરૂરી હોઈ શકે છે. તેથી તેમને ઇન્સ્ટોલ કરવાની ભલામણ છે.');
define('NONE', 'કંઈ નહીં');
define('SUCCESS', 'સફળતા');
define('WARNING', 'ચેતવણી');
define('FAILED', 'નિષ્ફળ');
// Titles (main and pages)
define('XOOPS_INSTALL_WIZARD', 'XOOPS ઇન્સ્ટોલેશન વિઝાર્ડ');
define('LANGUAGE_SELECTION', 'ભાષા પસંદગી');
define('LANGUAGE_SELECTION_TITLE', 'તમારી ભાષા પસંદ કરો');        // L128
define('INTRODUCTION', 'પરિચય');
define('INTRODUCTION_TITLE', 'XOOPS ઇન્સ્ટોલેશન વિઝાર્ડમાં આપનું સ્વાગત છે');        // L0
define('CONFIGURATION_CHECK', 'રૂપરેખાંકન તપાસ');
define('CONFIGURATION_CHECK_TITLE', 'તમારા સર્વર રૂપરેખાંકનની તપાસ');
define('PATHS_SETTINGS', 'પાથ સેટિંગ્સ');
define('PATHS_SETTINGS_TITLE', 'પાથ સેટિંગ્સ');
define('DATABASE_CONNECTION', 'ડેટાબેઝ કનેક્શન');
define('DATABASE_CONNECTION_TITLE', 'ડેટાબેઝ કનેક્શન');
define('DATABASE_CONFIG', 'ડેટાબેઝ રૂપરેખાંકન');
define('DATABASE_CONFIG_TITLE', 'ડેટાબેઝ રૂપરેખાંકન');
define('CONFIG_SAVE', 'રૂપરેખાંકન સાચવો');
define('CONFIG_SAVE_TITLE', 'તમારું સિસ્ટમ રૂપરેખાંકન સાચવી રહ્યા છીએ');
define('TABLES_CREATION', 'કોષ્ટકોનું નિર્માણ');
define('TABLES_CREATION_TITLE', 'ડેટાબેઝ કોષ્ટકોનું નિર્માણ');
define('INITIAL_SETTINGS', 'પ્રારંભિક સેટિંગ્સ');
define('INITIAL_SETTINGS_TITLE', 'કૃપા કરીને તમારી પ્રારંભિક સેટિંગ્સ દાખલ કરો');
define('DATA_INSERTION', 'ડેટા દાખલ કરવો');
define('DATA_INSERTION_TITLE', 'તમારી સેટિંગ્સ ડેટાબેઝમાં સાચવી રહ્યા છીએ');
define('WELCOME', 'સ્વાગત છે');
define('WELCOME_TITLE', 'તમારી XOOPS સાઇટમાં આપનું સ્વાગત છે');        // L0
// Settings (labels and help text)
define('XOOPS_PATHS', 'XOOPS ભૌતિક પાથ');
define('XOOPS_URLS', 'વેબ સ્થાનો');
define('XOOPS_ROOT_PATH_LABEL', 'XOOPS દસ્તાવેજો રૂટ ભૌતિક પાથ');
define('XOOPS_ROOT_PATH_HELP', 'ટ્રેલિંગ સ્લેશ વિના XOOPS દસ્તાવેજો (સેવ્ડ) ડિરેક્ટરીનો ભૌતિક પાથ');
define('XOOPS_LIB_PATH_LABEL', 'XOOPS લાઇબ્રેરી ડિરેક્ટરી');
define('XOOPS_LIB_PATH_HELP', 'Physical path to the XOOPS library directory WITHOUT trailing slash, for forward compatibility. Locate the folder out of ' . XOOPS_ROOT_PATH_LABEL . ' to make it secure.');
define('XOOPS_DATA_PATH_LABEL', 'XOOPS ડેટા ફાઇલ્સ ડિરેક્ટરી');
define('XOOPS_DATA_PATH_HELP', 'Physical path to the XOOPS data files (writable) directory WITHOUT trailing slash, for forward compatibility. Locate the folder out of ' . XOOPS_ROOT_PATH_LABEL . ' to make it secure.');
define('XOOPS_URL_LABEL', 'વેબસાઇટ સ્થાન (URL)'); // L56
define('XOOPS_URL_HELP', 'મુખ્ય URL જેનો ઉપયોગ તમારા XOOPS ઇન્સ્ટોલેશનને ઍક્સેસ કરવા થશે'); // L58
define('LEGEND_CONNECTION', 'સર્વર કનેક્શન');
define('LEGEND_DATABASE', 'ડેટાબેઝ'); // L51
define('DB_HOST_LABEL', 'સર્વર હોસ્ટનેમ');    // L27
define('DB_HOST_HELP', 'ડેટાબેઝ સર્વરનું હોસ્ટનેમ. જો તમને ખાતરી ન હોય, તો મોટા ભાગના કિસ્સાઓમાં <em>localhost</em> કામ કરે છે'); // L67
define('DB_USER_LABEL', 'વપરાશકર્તા નામ');    // L28
define('DB_USER_HELP', 'ડેટાબેઝ સર્વર સાથે કનેક્ટ કરવા વપરાનારા વપરાશકર્તા ખાતાનું નામ'); // L65
define('DB_PASS_LABEL', 'પાસવર્ડ');    // L52
define('DB_PASS_HELP', 'તમારા ડેટાબેઝ વપરાશકર્તા ખાતાનો પાસવર્ડ'); // L68
define('DB_NAME_LABEL', 'ડેટાબેઝ નામ');    // L29
define('DB_NAME_HELP', 'હોસ્ટ પરના ડેટાબેઝનું નામ. જો અસ્તિત્વમાં ન હોય તો ઇન્સ્ટોલર ડેટાબેઝ બનાવવાનો પ્રયાસ કરશે'); // L64
define('DB_CHARSET_LABEL', 'ડેટાબેઝ કૅરેક્ટર સેટ');
define('DB_CHARSET_HELP', 'MySQL માં કૅરેક્ટર સેટ સપોર્ટ છે જે તમને વિવિધ કૅરેક્ટર સેટનો ઉપયોગ કરીને ડેટા સંગ્રહવા અને વિવિધ કોલેશન અનુસાર સરખામણી કરવાની મંજૂરી આપે છે.');
define('DB_COLLATION_LABEL', 'ડેટાબેઝ કોલેશન');
define('DB_COLLATION_HELP', 'કોલેશન એ કૅરેક્ટર સેટમાંના અક્ષરોની સરખામણી માટેના નિયમોનો સમૂહ છે.');
define('DB_PREFIX_LABEL', 'કોષ્ટક ઉપસર્ગ');    // L30
define('DB_PREFIX_HELP', 'ડેટાબેઝમાં નામ સંઘર્ષ ટાળવા આ ઉપસર્ગ બનાવેલા બધા નવા કોષ્ટકોમાં ઉમેરવામાં આવશે. જો તમને ખાતરી ન હોય, તો ડિફૉલ્ટ રાખો'); // L63
define('DB_PCONNECT_LABEL', 'સતત કનેક્શન વાપરો');    // L54
define('DB_PCONNECT_HELP', "ડિફૉલ્ટ 'ના' છે. જો તમને ખાતરી ન હોય તો તેને ખાલી છોડો"); // L69
define('DB_DATABASE_LABEL', 'ડેટાબેઝ');
define('LEGEND_ADMIN_ACCOUNT', 'સંચાલક ખાતું');
define('ADMIN_LOGIN_LABEL', 'સંચાલક લૉગિન'); // L37
define('ADMIN_EMAIL_LABEL', 'સંચાલક ઇ-મેઇલ'); // L38
define('ADMIN_PASS_LABEL', 'સંચાલક પાસવર્ડ'); // L39
define('ADMIN_CONFIRMPASS_LABEL', 'પાસવર્ડની પુષ્ટિ કરો'); // L74
// Buttons
define('BUTTON_PREVIOUS', 'પાછળ'); // L42
define('BUTTON_NEXT', 'ચાલુ રાખો'); // L47
// Messages
define('XOOPS_FOUND', '%s મળ્યું');
define('CHECKING_PERMISSIONS', 'ફાઇલ અને ડિરેક્ટરી પરવાનગીઓ તપાસી રહ્યા છીએ...'); // L82
define('IS_NOT_WRITABLE', '%s લખવાયોગ્ય નથી.'); // L83
define('IS_WRITABLE', '%s લખવાયોગ્ય છે.'); // L84
define('XOOPS_PATH_FOUND', 'પાથ મળ્યો.');
//define('READY_CREATE_TABLES', 'કોઈ XOOPS કોષ્ટકો મળ્યા નથી.<br>ઇન્સ્ટોલર હવે XOOPS સિસ્ટમ કોષ્ટકો બનાવવા તૈયાર છે.');
define('XOOPS_TABLES_FOUND', 'XOOPS સિસ્ટમ કોષ્ટકો તમારા ડેટાબેઝમાં પહેલેથી અસ્તિત્વમાં છે.'); // L131
define('XOOPS_TABLES_CREATED', 'XOOPS સિસ્ટમ કોષ્ટકો બનાવવામાં આવ્યા છે.');
//define('READY_INSERT_DATA', 'ઇન્સ્ટોલર હવે તમારા ડેટાબેઝમાં પ્રારંભિક ડેટા દાખલ કરવા તૈયાર છે.');
//define('READY_SAVE_MAINFILE', 'ઇન્સ્ટોલર હવે નિર્દિષ્ટ સેટિંગ્સ <em>mainfile.php</em> માં સાચવવા તૈયાર છે.');
define('SAVED_MAINFILE', 'સેટિંગ્સ સાચવી');
define('SAVED_MAINFILE_MSG', 'ઇન્સ્ટોલરે ઉલ્લેખિત સેટિંગ્સ <em>mainfile.php</em> અને <em>secure.php</em> માં સાચવી છે.');
define('DATA_ALREADY_INSERTED', 'ડેટાબેઝમાં XOOPS ડેટા મળ્યો.');
define('DATA_INSERTED', 'પ્રારંભિક ડેટા ડેટાબેઝમાં દાખલ કરવામાં આવ્યો છે.');
// %s is database name
define('DATABASE_CREATED', 'ડેટાબેઝ %s બનાવ્યો!'); // L43
// %s is table name
define('TABLE_NOT_CREATED', 'કોષ્ટક %s બનાવવામાં અસમર્થ'); // L118
define('TABLE_CREATED', 'કોષ્ટક %s બનાવ્યું.'); // L45
define('ROWS_INSERTED', '%d એન્ટ્રીઓ કોષ્ટક %s માં દાખલ કરી.'); // L119
define('ROWS_FAILED', 'કોષ્ટક %s માં %d એન્ટ્રીઓ દાખલ કરવામાં નિષ્ફળ.'); // L120
define('TABLE_ALTERED', 'કોષ્ટક %s અપડેટ થયું.'); // L133
define('TABLE_NOT_ALTERED', 'કોષ્ટક %s અપડેટ કરવામાં નિષ્ફળ.'); // L134
define('TABLE_DROPPED', 'કોષ્ટક %s ડ્રોપ કર્યું.'); // L163
define('TABLE_NOT_DROPPED', 'કોષ્ટક %s કાઢી નાખવામાં નિષ્ફળ.'); // L164
// Error messages
define('ERR_COULD_NOT_ACCESS', 'ઉલ્લેખિત ફોલ્ડરને ઍક્સેસ કરી શકાયું નથી. કૃપા કરીને ચકાસો કે તે અસ્તિત્વમાં છે અને સર્વર દ્વારા વાંચનયોગ્ય છે.');
define('ERR_NO_XOOPS_FOUND', 'ઉલ્લેખિત ફોલ્ડરમાં કોઈ XOOPS ઇન્સ્ટોલેશન મળ્યું નથી.');
define('ERR_INVALID_EMAIL', 'અમાન્ય ઇમેઇલ'); // L73
define('ERR_REQUIRED', 'માહિતી આવશ્યક છે.'); // L41
define('ERR_PASSWORD_MATCH', 'બે પાસવર્ડ મેળ ખાતા નથી');
define('ERR_NEED_WRITE_ACCESS', 'સર્વરને નીચેની ફાઇલો અને ફોલ્ડરમાં લખવાની ઍક્સેસ આપવી આવશ્યક છે<br>(એટલે કે UNIX/LINUX સર્વર પર <em>chmod 775 directory_name</em>)<br>જો તે ઉપલબ્ધ ન હોય અથવા યોગ્ય રીતે બનાવેલ ન હોય, તો કૃપા કરીને જાતે બનાવો અને યોગ્ય પરવાનગીઓ સેટ કરો.');
define('ERR_NO_DATABASE', 'ડેટાબેઝ બનાવી શકાયો નથી. વિગતો માટે સર્વર સંચાલકનો સંપર્ક કરો.'); // L31
define('ERR_NO_DBCONNECTION', 'ડેટાબેઝ સર્વર સાથે કનેક્ટ કરી શકાયું નથી.'); // L106
define('ERR_WRITING_CONSTANT', 'કૉન્સ્ટન્ટ %s લખવામાં નિષ્ફળ.'); // L122
define('ERR_COPY_MAINFILE', 'વિતરણ ફાઇલ %s માં કૉપિ કરી શકાયી નથી');
define('ERR_WRITE_MAINFILE', '%s માં લખી શકાયું નથી. કૃપા કરીને ફાઇલ પરવાનગી તપાસો અને ફરી પ્રયાસ કરો.');
define('ERR_READ_MAINFILE', 'વાંચન માટે %s ખોલી શકાયું નથી');
define('ERR_INVALID_DBCHARSET', "કૅરેક્ટર સેટ '%s' સમર્થિત નથી.");
define('ERR_INVALID_DBCOLLATION', "કોલેશન '%s' સમર્થિત નથી.");
define('ERR_CHARSET_NOT_SET', 'XOOPS ડેટાબેઝ માટે ડિફૉલ્ટ કૅરેક્ટર સેટ સેટ કરેલો નથી.');
define('_INSTALL_CHARSET', 'UTF-8');
define('SUPPORT', 'સહાય');
define('LOGIN', 'પ્રમાણીકરણ');
define('LOGIN_TITLE', 'પ્રમાણીકરણ');
define('USER_LOGIN', 'સંચાલક લૉગિન');
define('USERNAME', 'વપરાશકર્તાનામ :');
define('PASSWORD', 'પાસવર્ડ :');
define('ICONV_CONVERSION', 'કૅરેક્ટર સેટ રૂપાંતરણ');
define('ZLIB_COMPRESSION', 'Zlib સંકોચન');
define('IMAGE_FUNCTIONS', 'છબી ફંક્શન્સ');
define('IMAGE_METAS', 'છબી મેટા ડેટા (exif)');
define('FILTER_FUNCTIONS', 'ફિલ્ટર ફંક્શન્સ');
define('ADMIN_EXIST', 'સંચાલક ખાતું પહેલેથી અસ્તિત્વમાં છે.');
define('CONFIG_SITE', 'સાઇટ રૂપરેખાંકન');
define('CONFIG_SITE_TITLE', 'સાઇટ રૂપરેખાંકન');
define('MODULES', 'મોડ્યુલ્સ ઇન્સ્ટોલેશન');
define('MODULES_TITLE', 'મોડ્યુલ્સ ઇન્સ્ટોલેશન');
define('THEME', 'થીમ પસંદ કરો');
define('THEME_TITLE', 'ડિફૉલ્ટ થીમ પસંદ કરો');
define('INSTALLED_MODULES', 'નીચેના મોડ્યુલ્સ ઇન્સ્ટોલ કરવામાં આવ્યા છે.');
define('NO_MODULES_FOUND', 'કોઈ મોડ્યુલ્સ મળ્યા નથી.');
define('NO_INSTALLED_MODULES', 'કોઈ મોડ્યુલ ઇન્સ્ટોલ થયું નથી.');
define('THEME_NO_SCREENSHOT', 'કોઈ સ્ક્રીનશૉટ મળ્યો નથી');
define('IS_VALOR', ' => ');
// password message
define('PASSWORD_LABEL', 'પાસવર્ડ મજબૂતાઈ');
define('PASSWORD_DESC', 'પાસવર્ડ દાખલ કર્યો નથી');
define('PASSWORD_GENERATOR', 'પાસવર્ડ જનરેટર');
define('PASSWORD_GENERATE', 'જનરેટ કરો');
define('PASSWORD_COPY', 'કૉપિ કરો');
define('PASSWORD_VERY_WEAK', 'ખૂબ નબળો');
define('PASSWORD_WEAK', 'નબળો');
define('PASSWORD_BETTER', 'વધુ સારો');
define('PASSWORD_MEDIUM', 'મધ્યમ');
define('PASSWORD_STRONG', 'મજબૂત');
define('PASSWORD_STRONGEST', 'સૌથી મજબૂત');
//2.5.7
define('WRITTEN_LICENSE', 'XOOPS %s લાઇસન્સ કી લખી: <strong>%s</strong>');
//2.5.8
define('CHMOD_CHGRP_REPEAT', 'ફરી પ્રયાસ કરો');
define('CHMOD_CHGRP_IGNORE', 'કોઈપણ રીતે વાપરો');
define('CHMOD_CHGRP_ERROR', 'ઇન્સ્ટોલર રૂપરેખાંકન ફાઇલ %1$s લખવામાં સક્ષમ ન પણ હોય.<p>PHP વપરાશકર્તા %2$s અને જૂથ %3$s હેઠળ ફાઇલો લખી રહ્યું છે.<p>ડિરેક્ટરી %4$s/ પર વપરાશકર્તા %5$s અને જૂથ %6$s છે');
//2.5.9
define('CURL_HTTP', 'ક્લાયન્ટ URL લાઇબ્રેરી (cURL)');
define('XOOPS_COOKIE_DOMAIN_LABEL', 'વેબસાઇટ માટે કૂકી ડોમેન');
define('XOOPS_COOKIE_DOMAIN_HELP', 'કૂકીઝ સેટ કરવા માટેનું ડોમેન. ખાલી હોઈ શકે, URL માંથી પૂર્ણ હોસ્ટ (www.example.com), અથવા સબડોમેન વિનાનું નોંધાયેલ ડોમેન (example.com) સબડોમેન્સ પર શેર કરવા માટે (www.example.com અને blog.example.com.)');
define('INTL_SUPPORT', 'આંતરરાષ્ટ્રીયકરણ ફંક્શન્સ');
define('XOOPS_SOURCE_CODE', 'GitHub પર XOOPS');
define('XOOPS_INSTALLING', 'ઇન્સ્ટોલ કરી રહ્યા છીએ');
define('XOOPS_ERROR_ENCOUNTERED', 'ભૂલ');
define('XOOPS_ERROR_SEE_BELOW', 'સંદેશા માટે નીચે જુઓ.');
define('MODULES_AVAILABLE', 'ઉપલબ્ધ મોડ્યુલ્સ');
define('INSTALL_THIS_MODULE', '%s ઉમેરો');
//2.5.11
define('ERR_COPY_CONFIG_FILE', 'રૂપરેખાંકન ફાઇલ %s કૉપિ કરી શકાયી નથી');
//2.7.0
// website name and slogan
define('_WEBSITE_NAME', 'XOOPS સાઇટ');
define('_WEBSITE_SLOGAN', 'બસ તેનો ઉપયોગ કરો!');
define('_WEBSITE_META_KEYWORDS', 'xoops, વેબ એપ્લિકેશન ફ્રેમવર્ક, cms, કન્ટેન્ટ મેનેજમેન્ટ સિસ્ટમ');
define('_WEBSITE_FOOTER', "XOOPS © 2001-{X_YEAR} <a href='https://xoops.org' rel='external' title='The XOOPS Project'>The XOOPS Project</a> દ્વારા સંચાલિત");
define('_WEBSITE_COPYRIGHT', 'કૉપિરાઇટ © 2001-{X_YEAR}');
define('_WEBSITE_DESCRIPTION', 'XOOPS એ PHP માં લખાયેલ ગતિશીલ ઑબ્જેક્ટ ઓરિએન્ટેડ આધારિત ઓપન સોર્સ પોર્ટલ સ્ક્રિપ્ટ છે.');
define('_WEBSITE_CENSOR_REPLACE', 'અરે');
// 2.7.1
define('MISSING_REQUIRED_EXTENSIONS', 'આવશ્યક PHP એક્સટેન્શન્સ ગુમ છે');
define('MISSING_REQUIRED_EXTENSIONS_MSG', 'XOOPS ઇન્સ્ટોલ કરી શકાતું નથી કારણ કે નીચેના ફરજિયાત PHP એક્સટેન્શન(ઓ) ઉપલબ્ધ નથી: %s. તેમને તમારા PHP રૂપરેખાંકન (php.ini) માં સક્ષમ કરો અને તમારો વેબ સર્વર ફરીથી શરૂ કરો, પછી આ પૃષ્ઠ ફરીથી લોડ કરો.');
