<?php
// mymenu
define('_MD_A_MYMENU_MYTPLSADMIN','');
define('_MD_A_MYMENU_MYBLOCKSADMIN','પરવાનગીઓ');
define('_MD_A_MYMENU_MYPREFERENCES','પસંદગીઓ');
// index.php
define('_AM_TH_DATETIME', 'સમય');
define('_AM_TH_USER', 'વપરાશકર્તા');
define('_AM_TH_IP', 'IP');
define('_AM_TH_AGENT', 'એજન્ટ');
define('_AM_TH_TYPE', 'પ્રકાર');
define('_AM_TH_DESCRIPTION', 'વર્ણન');
define('_AM_TH_BADIPS','ખરાબ IP<br><br><span style="font-weight:normal;">દરેક IP એક લાઇનમાં લખો<br>ખાલી એટલે બધા IP ને મંજૂરી છે</span>');
define('_AM_TH_GROUP1IPS','Group=1 માટે મંજૂર IP<br><br><span style="font-weight:normal;">દરેક IP એક લાઇનમાં લખો.<br>192.168. એટલે 192.168.*<br>ખાલી એટલે બધા IP ને મંજૂરી છે</span>');
define('_AM_LABEL_COMPACTLOG', 'લોગ સંકુચિત કરો');
define('_AM_BUTTON_COMPACTLOG', 'તેને સંકુચિત કરો!');
define('_AM_JS_COMPACTLOGCONFIRM', 'ડુપ્લિકેટ (IP,પ્રકાર) રેકોર્ડ દૂર કરવામાં આવશે');
define('_AM_LABEL_REMOVEALL', 'બધા રેકોર્ડ દૂર કરો');
define('_AM_BUTTON_REMOVEALL', 'બધું દૂર કરો!');
define('_AM_JS_REMOVEALLCONFIRM', 'બધા લોગ સંપૂર્ણપણે દૂર થાય છે. શું તમે ખરેખર ઠીક છો?');
define('_AM_LABEL_REMOVE', 'ચેક કરેલા રેકોર્ડ દૂર કરો:');
define('_AM_BUTTON_REMOVE', 'દૂર કરો!');
define('_AM_JS_REMOVECONFIRM', 'દૂર કરવું ઠીક છે?');
define('_AM_MSG_IPFILESUPDATED', 'IP માટેની ફાઇલો અપડેટ કરવામાં આવી છે');
define('_AM_MSG_BADIPSCANTOPEN', 'ખરાબ IP માટેની ફાઇલ ખોલી શકાતી નથી');
define('_AM_MSG_GROUP1IPSCANTOPEN', 'group=1 ને મંજૂરી આપવા માટેની ફાઇલ ખોલી શકાતી નથી');
define('_AM_MSG_REMOVED', 'રેકોર્ડ દૂર કરવામાં આવ્યા');
define('_AM_MSG_DELFAILED', 'રેકોર્ડ કાઢી નાખવામાં નિષ્ફળ');
define('_AM_FMT_CONFIGSNOTWRITABLE', 'configs ડિરેક્ટરીને લખવાયોગ્ય બનાવો: %s');
// prefix_manager.php
define('_AM_H3_PREFIXMAN', 'ઉપસર્ગ વ્યવસ્થાપક');
define('_AM_MSG_DBUPDATED', 'ડેટાબેઝ સફળતાપૂર્વક અપડેટ થયું!');
define('_AM_CONFIRM_DELETE', 'બધો ડેટા ડ્રોપ થશે. ઠીક છે?');
define('_AM_TXT_HOWTOCHANGEDB',"જો તમે ઉપસર્ગ બદલવા માંગો છો,<br> તો %s/data/secure.php જાતે સંપાદિત કરો.<br><br>define('XOOPS_DB_PREFIX', '<b>%s</b>');");
// advisory.php
define('_AM_ADV_NOTSECURE', 'સુરક્ષિત નથી');
define('_AM_ADV_TRUSTPATHPUBLIC', 'જો તમે -NG- છબી જોઈ શકો અથવા લિંક સામાન્ય પૃષ્ઠ પરત કરે, તો તમારો XOOPS_TRUST_PATH યોગ્ય રીતે મૂકેલો નથી. XOOPS_TRUST_PATH માટે શ્રેષ્ઠ સ્થાન DocumentRoot ની બહાર છે. જો તમે તે ન કરી શકો, તો બીજા શ્રેષ્ઠ માર્ગ તરીકે તમારે XOOPS_TRUST_PATH હેઠળ જ .htaccess (DENY FROM ALL) મૂકવું પડશે.');
define('_AM_ADV_TRUSTPATHPUBLICLINK', 'તપાસો કે TRUST_PATH અંદરની PHP ફાઇલો ફક્ત-વાંચન પર સેટ છે (તે 404,403 અથવા 500 ભૂલ હોવી જોઈએ)');
define('_AM_ADV_REGISTERGLOBALS',"જો 'ON' હોય, તો આ સેટિંગ વિવિધ ઇન્જેક્શન હુમલાઓને આમંત્રણ આપે છે. જો શક્ય હોય, તો php.ini માં 'register_globals off' સેટ કરો, અથવા જો શક્ય ન હોય, તો તમારી XOOPS ડિરેક્ટરીમાં .htaccess બનાવો અથવા સંપાદિત કરો:");
define('_AM_ADV_ALLOWURLFOPEN',"જો 'ON' હોય, તો આ સેટિંગ હુમલાખોરોને દૂરસ્થ સર્વર પર મનસ્વી સ્ક્રિપ્ટ ચલાવવાની મંજૂરી આપે છે.<br>ફક્ત સંચાલક આ વિકલ્પ બદલી શકે છે.<br>જો તમે સંચાલક હો, તો php.ini અથવા httpd.conf સંપાદિત કરો.<br><b>httpd.conf નો નમૂનો:<br> &nbsp; php_admin_flag &nbsp; allow_url_fopen &nbsp; off</b><br>અન્યથા, તમારા સંચાલકોને જણાવો.");
define('_AM_ADV_USETRANSSID',"જો 'ON' હોય, તો તમારો સેશન ID એન્કર ટૅગ્સ વગેરેમાં પ્રદર્શિત થશે.<br>સેશન હાઇજેકિંગ અટકાવવા, XOOPS_ROOT_PATH માં .htaccess માં એક લાઇન ઉમેરો.<br><b>php_flag session.use_trans_sid off</b>");
define('_AM_ADV_DBPREFIX',"આ સેટિંગ 'SQL ઇન્જેક્શન' ને આમંત્રણ આપે છે.<br>આ મોડ્યુલની પસંદગીઓમાં 'Force sanitizing *' ON કરવાનું ભૂલશો નહીં.");
define('_AM_ADV_LINK_TO_PREFIXMAN', 'ઉપસર્ગ વ્યવસ્થાપક પર જાઓ');
define('_AM_ADV_MAINUNPATCHED', 'તમારે README માં લખ્યા મુજબ તમારી mainfile.php સંપાદિત કરવી જોઈએ.');
define('_AM_ADV_DBFACTORYPATCHED', 'તમારું databasefactory DBLayer ટ્રેપિંગ એન્ટિ-SQL-ઇન્જેક્શન માટે તૈયાર છે');
define('_AM_ADV_DBFACTORYUNPATCHED', 'તમારું databasefactory DBLayer ટ્રેપિંગ એન્ટિ-SQL-ઇન્જેક્શન માટે તૈયાર નથી. કેટલાક પેચ આવશ્યક છે.');
define('_AM_ADV_SUBTITLECHECK', 'Protector સારી રીતે કામ કરે છે કે નહીં તે તપાસો');
define('_AM_ADV_CHECKCONTAMI', 'દૂષણ');
define('_AM_ADV_CHECKISOCOM', 'અલગ ટિપ્પણીઓ');
//XOOPS 2.5.4
define('_AM_ADV_REGISTERGLOBALS2', 'અને તેમાં નીચેની લાઇન મૂકો:');
//XOOPS 2.5.8
define('_AM_PROTECTOR_PREFIX', 'ઉપસર્ગ');
define('_AM_PROTECTOR_TABLES', 'કોષ્ટકો');
define('_AM_PROTECTOR_UPDATED', 'અપડેટ થયું');
define('_AM_PROTECTOR_COPY', 'કૉપિ કરો');
define('_AM_PROTECTOR_ACTIONS', 'ક્રિયાઓ');
// XOOPS 2.5.10 v Protector 3.60
define('_AM_LABEL_BAN_BY_IP', 'ચેક કરેલા રેકોર્ડ પરના IP પ્રતિબંધિત કરો:');
define('_AM_BUTTON_BAN_BY_IP', 'IP પ્રતિબંધ!');
define('_AM_JS_BANCONFIRM', 'IP પ્રતિબંધ ઠીક છે?');
define('_AM_MSG_BANNEDIP', 'IP પ્રતિબંધિત છે');
define('_AM_ADMINSTATS_TITLE', 'Protector લોગ સારાંશ');
// XOOPS 2.5.11
define('_AM_ADMINSTATS_LAST_MONTH', 'છેલ્લો મહિનો');
define('_AM_ADMINSTATS_LAST_WEEK', 'છેલ્લું અઠવાડિયું');
define('_AM_ADMINSTATS_LAST_DAY', 'છેલ્લો દિવસ');
define('_AM_ADMINSTATS_LAST_HOUR', 'છેલ્લો કલાક');
