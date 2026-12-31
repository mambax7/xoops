<?php
// mymenu
define('_MD_A_MYMENU_MYTPLSADMIN','');
define('_MD_A_MYMENU_MYBLOCKSADMIN','Permissions');
define('_MD_A_MYMENU_MYPREFERENCES','Preferences');
// index.php
define('_AM_TH_DATETIME', 'Time');
define('_AM_TH_USER', 'User');
define('_AM_TH_IP', 'IP');
define('_AM_TH_AGENT', 'AGENT');
define('_AM_TH_TYPE', 'Type');
define('_AM_TH_DESCRIPTION', 'Description');
define('_AM_TH_BADIPS','Bad IPs<br><br><span style="font-weight:normal;">Write each IP a line<br>blank means all IPs are allowed</span>');
define('_AM_TH_GROUP1IPS','Allowed IPs for Group=1<br><br><span style="font-weight:normal;">Enter one address or prefix per line. Prefixes end in a dot or colon (192.168. or 2001:db8:).<br>Include your current IP or leave blank to allow all IPs.</span>');
define('_AM_LABEL_COMPACTLOG', 'Compact log');
define('_AM_BUTTON_COMPACTLOG', 'Compact it!');
define('_AM_JS_COMPACTLOGCONFIRM', 'Duplicated (IP,Type) records will be removed');
define('_AM_LABEL_REMOVEALL', 'Remove all records');
define('_AM_BUTTON_REMOVEALL', 'Remove all!');
define('_AM_JS_REMOVEALLCONFIRM', 'All logs are removed absolutely. Are you really OK?');
define('_AM_LABEL_REMOVE', 'Remove the records checked:');
define('_AM_BUTTON_REMOVE', 'Remove!');
define('_AM_JS_REMOVECONFIRM', 'Remove OK?');
define('_AM_MSG_IPFILESUPDATED', 'Files for IPs have been updated');
define('_AM_MSG_BADIPSCANTOPEN', 'The file for bad IP cannot be opened');
define('_AM_MSG_GROUP1IPSINVALID', 'Neither list was saved. Enter valid Group 1 addresses or prefixes that include your current IP, or leave the field blank to allow all IPs.');
define('_AM_MSG_GROUP1IPSCANTOPEN', 'The file for allowing group=1 cannot be opened');
define('_AM_MSG_REMOVED', 'Records are removed');
define('_AM_MSG_DELFAILED', 'Failed to delete records');
define('_AM_FMT_CONFIGSNOTWRITABLE', 'Turn the configs directory writable: %s');
// prefix_manager.php
define('_AM_H3_PREFIXMAN', 'Prefix Manager');
define('_AM_MSG_DBUPDATED', 'Database Updated Successfully!');
define('_AM_CONFIRM_DELETE', 'All data will be dropped. OK?');
define('_AM_TXT_HOWTOCHANGEDB',"If you want to change prefix,<br> edit %s/data/secure.php manually.<br><br>define('XOOPS_DB_PREFIX', '<b>%s</b>');");
// advisory.php
define('_AM_ADV_NOTSECURE', 'Not secure');
define('_AM_ADV_LINK_TO_PREFIXMAN', 'Go to prefix manager');
define('_AM_ADV_MAINUNPATCHED', 'You should edit your mainfile.php like written in README.');
define('_AM_ADV_SUBTITLECHECK', 'Try it out');
define('_AM_ADV_CHECKCONTAMI', 'Changed settings');
define('_AM_ADV_CHECKISOCOM', 'Open comment');
define('_AM_ADV_OK', 'OK');
define('_AM_ADV_HINT', 'Could be better');
define('_AM_ADV_WAIT', 'Checking …');
define('_AM_ADV_UNKNOWN', 'Please check');
define('_AM_ADV_SUMMARY_GOOD', '%1$s of %2$s points are OK.');
define('_AM_ADV_SUMMARY_BAD', 'Not secure: %1$s of %2$s points. Please look at them first.');
define('_AM_ADV_WHATTODO', 'What to do:');
define('_AM_ADV_TRUSTPATH', 'Access to the folder xoops_lib');
define('_AM_ADV_TRUSTPATH_WHY', 'This folder holds parts of XOOPS that only the server may read. Nobody should be able to open its files in a browser.');
define('_AM_ADV_TRUSTPATH_FIX', 'Move the folder out of the folder that the web server shows, and enter the new place in mainfile.php. If you cannot do that, tell the web server to refuse every request for it. On Apache, the file .htaccess in the folder does this; nginx and IIS need a rule of their own.');
define('_AM_ADV_TRUSTPATH_LINK', 'Open the test page (it should not be shown)');
define('_AM_ADV_MAINFILE', 'Protector in mainfile.php');
define('_AM_ADV_MAINFILE_WHY', 'Protector must run before and after the start of XOOPS. Otherwise it cannot stop an attack in time.');
define('_AM_ADV_DATABASE', 'Protection of the database queries');
define('_AM_ADV_DATABASE_WHY', 'Protector looks for parts of a request that try to change a database query, and stops them.');
define('_AM_ADV_DATABASE_FIX', 'Open the Preferences of Protector and turn on the protection of the database.');
define('_AM_ADV_PREFIX', 'Prefix of the database tables');
define('_AM_ADV_PREFIX_WHY', 'All tables start with the same few letters. Many attacks try the well-known "xoops".');
define('_AM_ADV_PREFIX_FIX', 'Make a copy of the tables with a new prefix in the Prefix Manager, and enter the new prefix in data/secure.php in the folder xoops_data.');
define('_AM_ADV_URLINCLUDE', 'Code from other servers');
define('_AM_ADV_URLINCLUDE_WHY', 'When this setting of PHP is on, a small mistake in a module can be enough to run foreign code on your site. It should be off.');
define('_AM_ADV_URLINCLUDE_FIX', 'Turn the setting off in php.ini, or ask your host to do it.');
define('_AM_ADV_SESSIONID', 'Session number in the address');
define('_AM_ADV_SESSIONID_WHY', 'When this setting of PHP is on, the number of your session can appear in links. Whoever gets such a link could use your account. It should be off.');
define('_AM_ADV_SESSIONID_FIX', 'Turn the setting off in php.ini, or ask your host to do it.');
define('_AM_ADV_URLFOPEN', 'Files from other servers');
define('_AM_ADV_URLFOPEN_WHY', 'This setting of PHP is on in most installations and is no danger by itself. Turning it off leaves less to attack. XOOPS uses cURL instead when it is available, but some modules may need the setting.');
define('_AM_ADV_URLFOPEN_FIX', 'If you like, turn it off in php.ini and check that your modules still work.');
define('_AM_ADV_TESTS_INTRO', 'Each button opens your site with a harmless imitation of an attack.');
define('_AM_ADV_RUNTEST', 'Run the test');
define('_AM_ADV_EXPECT', 'What should happen:');
define('_AM_ADV_CONTAMI_WHAT', 'A request tries to change the settings of XOOPS.');
define('_AM_ADV_CONTAMI_EXPECT', 'Protector stops the request, and you do not see your site. The attempt is in the log of the Protector Center.');
define('_AM_ADV_ISOCOM_WHAT', 'A request contains the start of a comment without its end, as used in attacks on databases.');
define('_AM_ADV_ISOCOM_EXPECT', 'Protector does what you chose in the Preferences.');
define('_AM_ADV_EXPECT_NOTHING', 'Your site opens as usual, because this protection is off in the Preferences.');
//XOOPS 2.5.4
//XOOPS 2.5.8
define('_AM_PROTECTOR_PREFIX', 'Prefix');
define('_AM_PROTECTOR_TABLES', 'Tables');
define('_AM_PROTECTOR_UPDATED', 'Updated');
define('_AM_PROTECTOR_COPY', 'Copy');
define('_AM_PROTECTOR_ACTIONS', 'Actions');
// XOOPS 2.5.10 v Protector 3.60
define('_AM_LABEL_BAN_BY_IP', 'Ban the IPs on checked records:');
define('_AM_BUTTON_BAN_BY_IP', 'IP Ban!');
define('_AM_JS_BANCONFIRM', 'IP Bans OK?');
define('_AM_MSG_BANNEDIP', 'IPs are banned');
define('_AM_ADMINSTATS_TITLE', 'Protector Log Summary');
// XOOPS 2.5.11
define('_AM_ADMINSTATS_LAST_MONTH', 'Last Month');
define('_AM_ADMINSTATS_LAST_WEEK', 'Last Week');
define('_AM_ADMINSTATS_LAST_DAY', 'Last Day');
define('_AM_ADMINSTATS_LAST_HOUR', 'Last Hour');
