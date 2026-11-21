<?php
// mymenu
define('_MD_A_MYMENU_MYTPLSADMIN','');
define('_MD_A_MYMENU_MYBLOCKSADMIN','Jogosultságok');
define('_MD_A_MYMENU_MYPREFERENCES','Beállítások');
// index.php
define('_AM_TH_DATETIME', 'Idő');
define('_AM_TH_USER', 'Felhasználó');
define('_AM_TH_IP', 'IP');
define('_AM_TH_ÜGYNÖK', 'AGENT');
define('_AM_TH_TYPE', 'Típus');
define('_AM_TH_DESCRIPTION', 'Leírás');
define('_AM_TH_BADIPS','Rossz IP-k<br><br><span style="font-weight:normal;">Írjon mindegyik IP egy sort<br>üres azt jelenti, hogy minden IP engedélyezett</span>');
define('_AM_TH_GROUP1IPS','Engedélyezett IP-címek csoporthoz=1<br><br><span style="font-weight:normal;">Írjon mindegyik IP egy sort.<br>192.168. jelentése 192.168.*<br>üres azt jelenti, hogy minden IP engedélyezett</span>
A');
define('_AM_LABEL_COMPACTLOG', 'Tömör napló');
define('_AM_BUTTON_COMPACTLOG', 'Tömörítés!');
define('_AM_JS_COMPACTLOGCONFIRM', 'A megkettőzött (IP,Típus) rekordok eltávolításra kerülnek');
define('_AM_LABEL_REMOVEALL', 'Összes bejegyzés törlése');
define('_AM_BUTTON_REMOVEALL', 'Mindet törli!');
define('_AM_JS_REMOVEALLCONFIRM', 'Minden naplót teljesen eltávolítunk. Tényleg jól vagy?');
define('_AM_LABEL_REMOVE', 'Távolítsa el az ellenőrzött rekordokat:');
define('_AM_BUTTON_REMOVE', 'Eltávolítás!');
define('_AM_JS_REMOVECONFIRM', 'Eltávolítás OK?');
define('_AM_MSG_IPFILESUPDATED', 'Az IP-címekhez tartozó fájlok frissítve');
define('_AM_MSG_BADIPSCANTOPEN', 'A hibás IP fájl nem nyitható meg');
define('_AM_MSG_GROUP1IPSCANTOPEN', 'A group=1 engedélyezési fájl nem nyitható meg');
define('_AM_MSG_REMOVED', 'A bejegyzések eltávolítva');
define('_AM_MSG_DELFAILED', 'Nem sikerült törölni a rekordokat');
define('_AM_FMT_CONFIGSNOTWRITABLE', 'Írhatóvá tegye a konfigurációs könyvtárat: %s');
// prefix_manager.php
define('_AM_H3_PREFIXMAN', 'Előtag kezelő');
define('_AM_MSG_DBUPDATED', 'Az adatbázis sikeresen frissítve!');
define('_AM_CONFIRM_DELETE', 'Minden adat el lesz veszve. RENDBEN?');
define('_AM_TXT_HOWTOCHANGEDB',"Ha módosítani szeretné az előtagot, <br> szerkessze a %s/data/secure.php fájlt manuálisan.<br><br>define('XOOPS_DB_PREFIX', '<b>%s</b>');");
// advisory.php
define('_AM_ADV_NOTSECURE', 'Nem biztonságos');
define('_AM_ADV_TRUSTPATHPUBLIC', 'Ha lát egy képet -NG-, vagy a hivatkozás normál oldalt ad vissza, akkor a XOOPS_TRUST_PATH nincs megfelelően elhelyezve. A XOOPS_TRUST_PATH legjobb helye a DocumentRooton kívül van. Ha ezt nem tudja megtenni, a .htaccess (DENY FROM ALL) parancsot a XOOPS_TRUST_PATH alá kell helyeznie, mint a második legjobb módszert.');
define('_AM_ADV_TRUSTPATHPUBLICLINK', 'Ellenőrizze, hogy a TRUST_PATH PHP fájljai írásvédettek-e (404, 403 vagy 500-as hibának kell lennie)');
define('_AM_ADV_REGISTERGLOBALS',"Ha „BE”, ez a beállítás különféle injekciós támadásokat indít el. Ha teheti, állítsa be a \"register_globals off\" beállítást a php.ini fájlban, vagy ha nem lehetséges, hozza létre vagy szerkessze a .htaccess fájlt a XOOPS könyvtárában:");
define('_AM_ADV_ALLOWURLFOPEN',"If 'ON', this setting allows attackers to execute arbitrary scripts on remote servers.<br>Only administrator can change this option.<br>If you are an admin, edit php.ini or httpd.conf.<br><b>Sample of httpd.conf:<br> &nbsp; php_admin_flag &nbsp; allow_url_fopen &nbsp; off</b><br>Else, claim it to your administrators.");
define('_AM_ADV_USETRANSSID',"Ha 'BE', akkor a munkamenet-azonosítója megjelenik a horgonycímkékben stb.<br>A munkamenet-eltérítés megelőzése érdekében adjon hozzá egy sort a .htaccess fájlhoz a XOOPS_ROOT_PATH-ban.<br><b>php_flag session.use_trans_sid off</b>");
define('_AM_ADV_DBPREFIX',"Ez a beállítás meghívja az \"SQL-injekciókat\".<br>Ne felejtse el bekapcsolni a \"Kényszerített fertőtlenítés *\" beállítását a modul beállításaiban.");
define('_AM_ADV_LINK_TO_PREFIXMAN', 'Ugrás az előtagkezelőhöz');
define('_AM_ADV_MAINUNPATCHED', 'Szerkessze a mainfile.php fájlt a README-ben leírtak szerint.
A');
define('_AM_ADV_DBFACTORYPATCHED', 'Az adatbázisgyár készen áll a DBLayer Trapping anti-SQL-injection alkalmazásra');
define('_AM_ADV_DBFACTORYUNPATCHED', 'Az adatbázisgyár nem áll készen a DBLayer Trapping anti-SQL-injekcióra. Néhány javítás szükséges.');
define('_AM_ADV_SUBTITLECHECK', 'Ellenőrizze, hogy a Protector jól működik-e');
define('_AM_ADV_CHECKCONTAMI', 'Szennyezés');
define('_AM_ADV_CHECKISOCOM', 'Izolált hozzászólások');
//XOOPS 2.5.4
define('_AM_ADV_REGISTERGLOBALS2', 'és tedd bele az alábbi sort:');
//XOOPS 2.5.8
define('_AM_PROTECTOR_PREFIX', 'Előtag');
define('_AM_PROTECTOR_TABLES', 'Táblák');
define('_AM_PROTECTOR_UPDATED', 'Frissítve');
define('_AM_PROTECTOR_COPY', 'Másolás');
define('_AM_PROTECTOR_ACTIONS', 'Műveletek');
// XOOPS 2.5.10 v Protector 3.60
define('_AM_LABEL_BAN_BY_IP', 'Tiltsa le az IP-címeket az ellenőrzött rekordokon:');
define('_AM_BUTTON_BAN_BY_IP', 'IP Kitiltás!');
define('_AM_JS_BANCONFIRM', 'IP Kitiltás rendben van?');
define('_AM_MSG_BANNEDIP', 'IP-k tiltva');
define('_AM_ADMINSTATS_TITLE', 'Protector napló összefoglaló');
// XOOPS 2.5.11
define('_AM_ADMINSTATS_LAST_MONTH', 'Múlt hónap');
define('_AM_ADMINSTATS_LAST_WEEK', 'Múlt hét');
define('_AM_ADMINSTATS_LAST_DAY', 'Tegnap');
define('_AM_ADMINSTATS_LAST_HOUR', 'Utolsó óra');

//2.7.1 backfilled translations
define('_AM_TH_AGENT', 'AGENT');
