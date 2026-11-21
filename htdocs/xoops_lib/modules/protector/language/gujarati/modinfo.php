<?php

if (defined('FOR_XOOPS_LANG_CHECKER')) {
    $mydirname = 'protector';
}
$constpref = '_MI_' . strtoupper($mydirname);

if (defined('FOR_XOOPS_LANG_CHECKER') || !defined($constpref . '_LOADED')) {
    define($constpref . '_LOADED', 1);

    // The name of this module
    define($constpref . '_NAME', 'રક્ષક (Protector)');

    // A brief description of this module
    define($constpref . '_DESC', 'આ મોડ્યુલ તમારી XOOPS સાઇટને DoS, SQL Injection અને વેરીએબલ્સના દૂષણ જેવા વિવિધ હુમલાઓથી સુરક્ષિત કરે છે.');

    // Menu
    define($constpref . '_ADMININDEX', 'રક્ષક કેન્દ્ર');
    define($constpref . '_ADVISORY', 'સુરક્ષા સલાહ');
    define($constpref . '_PREFIXMANAGER', 'ઉપસર્ગ વ્યવસ્થાપક');
    define($constpref . '_ADMENU_MYBLOCKSADMIN', 'પરવાનગીઓ');

    // Configs
    define($constpref . '_GLOBAL_DISBL', 'અસ્થાયી રૂપે અક્ષમ');
    define($constpref . '_GLOBAL_DISBLDSC', 'બધી સુરક્ષા અસ્થાયી રૂપે અક્ષમ છે.<br>સમસ્યા દૂર કર્યા પછી આ વિકલ્પ બંધ કરવાનું ભૂલશો નહીં');

    define($constpref . '_DEFAULT_LANG', 'મૂળભૂત ભાષા');
    define($constpref . '_DEFAULT_LANGDSC', 'common.php પ્રક્રિયા થાય તે પહેલાં સંદેશા દર્શાવવા માટે ભાષા સેટ નિર્દિષ્ટ કરો');

    define($constpref . '_RELIABLE_IPS', 'વિશ્વસનીય IP');
    define($constpref . '_RELIABLE_IPSDSC', 'વિશ્વાસપાત્ર IP ને | વડે અલગ કરીને સેટ કરો. ^ સ્ટ્રિંગની શરૂઆત સાથે મેળ ખાય છે અને $ સ્ટ્રિંગના અંત સાથે મેળ ખાય છે.');

    define($constpref . '_LOG_LEVEL', 'લોગિંગ સ્તર');
    define($constpref . '_LOG_LEVELDSC', '');

    define($constpref . '_BANIP_TIME0', 'પ્રતિબંધિત IP સસ્પેન્શન સમય (સેકન્ડ)');

    define($constpref . '_LOGLEVEL0', 'કંઈ નહીં');
    define($constpref . '_LOGLEVEL15', 'શાંત');
    define($constpref . '_LOGLEVEL63', 'શાંત');
    define($constpref . '_LOGLEVEL255', 'સંપૂર્ણ');

    define($constpref . '_HIJACK_TOPBIT', 'સત્ર માટે સુરક્ષિત IP બિટ્સ');
    define($constpref . '_HIJACK_TOPBITDSC', 'Anti Session Hi-Jacking:<br>મૂળભૂત 24/56 (IPV4/IPV6 માટે netmask). (બધા બિટ્સ સુરક્ષિત છે)<br>જ્યારે તમારો IP સ્થિર ન હોય ત્યારે બિટ્સની સંખ્યાથી IP શ્રેણી સેટ કરો.<br>(ઉદાહરણ) જો તમારો IP 192.168.0.0-192.168.0.255 ની શ્રેણીમાં ખસી શકે, તો અહીં 24(bit) સેટ કરો');
    define($constpref . '_HIJACK_DENYGP', 'સત્રમાં IP બદલવાની મંજૂરી ન હોય તેવા જૂથો');
    define($constpref . '_HIJACK_DENYGPDSC', 'Anti Session Hi-Jacking:<br>સત્રમાં પોતાનો IP બદલવાની મંજૂરી ન હોય તેવા જૂથો પસંદ કરો.<br>(Administrator જૂથ ચાલુ રાખવાની ભલામણ છે.)');
    define($constpref . '_SAN_NULLBYTE', 'Null Bytes શુદ્ધ કરો');
    define($constpref . '_SAN_NULLBYTEDSC', 'સમાપન અક્ષર "\0" નો ઉપયોગ ઘણીવાર દુર્ભાવનાપૂર્ણ હુમલાઓમાં થાય છે.<br>null-byte ને space માં બદલવામાં આવશે.<br>(On રાખવાની ખૂબ ભલામણ છે)');
    define($constpref . '_DIE_NULLBYTE', 'Null Bytes મળે તો બહાર નીકળો');
    define($constpref . '_DIE_NULLBYTEDSC', 'સમાપન અક્ષર "\0" નો ઉપયોગ ઘણીવાર દુર્ભાવનાપૂર્ણ હુમલાઓમાં થાય છે.<br>(On રાખવાની ખૂબ ભલામણ છે)');
    define($constpref . '_DIE_BADEXT', 'ખરાબ ફાઇલો અપલોડ થાય તો બહાર નીકળો');
    define($constpref . '_DIE_BADEXTDSC', 'જો કોઈ .php જેવી ખરાબ extension ધરાવતી ફાઇલો અપલોડ કરવાનો પ્રયાસ કરે, તો આ મોડ્યુલ તમારું XOOPS બંધ કરશે.<br>જો તમે B-Wiki અથવા PukiWikiMod માં વારંવાર php ફાઇલો જોડો છો, તો આ વિકલ્પ બંધ કરો.');
    define($constpref . '_CONTAMI_ACTION', 'દૂષણ મળે તો કાર્યવાહી');
    define($constpref . '_CONTAMI_ACTIONDS', 'જ્યારે કોઈ તમારા XOOPS માં સિસ્ટમના global variables દૂષિત કરવાનો પ્રયાસ કરે ત્યારે લેવાતી કાર્યવાહી પસંદ કરો.<br>(ભલામણ કરેલો વિકલ્પ blank screen છે)');
    define($constpref . '_ISOCOM_ACTION', 'અલગ પડેલું comment-in મળે તો કાર્યવાહી');
    define($constpref . '_ISOCOM_ACTIONDSC', 'Anti SQL Injection:<br>અલગ પડેલું "/*" મળે ત્યારે કાર્યવાહી પસંદ કરો.<br>"Sanitizing" નો અર્થ અંતે બીજું "*/" ઉમેરવું છે.<br>(ભલામણ કરેલો વિકલ્પ Sanitizing છે)');
    define($constpref . '_UNION_ACTION', 'UNION મળે તો કાર્યવાહી');
    define($constpref . '_UNION_ACTIONDSC', 'Anti SQL Injection:<br>SQL માં UNION જેવી syntax મળે ત્યારે કાર્યવાહી પસંદ કરો.<br>"Sanitizing" નો અર્થ "union" ને "uni-on" માં બદલવો છે.<br>(ભલામણ કરેલો વિકલ્પ Sanitizing છે)');
    define($constpref . '_ID_INTVAL', 'id જેવા variables માટે intval ફરજિયાત કરો');
    define($constpref . '_ID_INTVALDSC', '"*id" નામની બધી વિનંતીઓને integer તરીકે માનવામાં આવશે.<br>આ વિકલ્પ તમને કેટલાક પ્રકારના XSS અને SQL Injection થી સુરક્ષિત કરે છે.<br>હું આ વિકલ્પ ચાલુ રાખવાની ભલામણ કરું છું, છતાં કેટલાક modules માં તે સમસ્યા ઊભી કરી શકે છે.');
    define($constpref . '_FILE_DOTDOT', 'Directory Traversals થી સુરક્ષા');
    define($constpref . '_FILE_DOTDOTDSC', 'Directory Traversals જેવી દેખાતી બધી વિનંતીઓમાંથી ".." દૂર કરે છે');

    define($constpref . '_BF_COUNT', 'Brute Force વિરોધી');
    define($constpref . '_BF_COUNTDSC', '10 મિનિટમાં મહેમાનને લોગિન કરવાનો પ્રયાસ કરવાની મહત્તમ સંખ્યા સેટ કરો. જો નિષ્ફળ લોગિન પ્રયાસો આ મર્યાદા વટાવે, તો મહેમાનનું IP સરનામું પ્રતિબંધિત થશે.');

    define($constpref . '_BWLIMIT_COUNT', 'Bandwidth મર્યાદા');
    define($constpref . '_BWLIMIT_COUNTDSC', 'મોનિટરિંગ સમય દરમિયાન mainfile.php સુધીની મહત્તમ ઍક્સેસ નિર્દિષ્ટ કરો. પૂરતી CPU bandwidth ધરાવતા સામાન્ય વાતાવરણમાં આ મૂલ્ય 0 હોવું જોઈએ. 10 કરતાં ઓછી સંખ્યા અવગણવામાં આવશે.');

    define($constpref . '_DOS_SKIPMODS', 'DoS/Crawler checker માંથી બહાર રાખવાના modules');
    define($constpref . '_DOS_SKIPMODSDSC', 'modules ના dirnames ને | વડે અલગ કરીને સેટ કરો. આ વિકલ્પ chatting module વગેરે માટે ઉપયોગી રહેશે.');

    define($constpref . '_DOS_EXPIRE', 'ઉચ્ચ લોડ માટે મોનિટરિંગ સમય (સેકન્ડ)');
    define($constpref . '_DOS_EXPIREDSC', 'આ મૂલ્ય વારંવાર reload થવા (F5 attack) અને વધુ લોડ કરાવતા crawlers માટે મોનિટરિંગ સમય નિર્ધારિત કરે છે.');

    define($constpref . '_DOS_F5COUNT', 'F5 Attack માટે ખરાબ ગણતરી');
    define($constpref . '_DOS_F5COUNTDSC', 'DoS attacks અટકાવવા માટે.<br>આ મૂલ્ય દૂષિત હુમલા તરીકે ગણવાની reload ગણતરી નિર્ધારિત કરે છે.');
    define($constpref . '_DOS_F5ACTION', 'F5 Attack સામે કાર્યવાહી');

    define($constpref . '_DOS_CRCOUNT', 'Crawlers માટે ખરાબ ગણતરી');
    define($constpref . '_DOS_CRCOUNTDSC', 'વધુ લોડ કરાવતા crawlers અટકાવવા માટે.<br>આ મૂલ્ય ખરાબ વર્તન ધરાવતા crawler તરીકે ગણવાની ઍક્સેસ ગણતરી નિર્ધારિત કરે છે.');
    define($constpref . '_DOS_CRACTION', 'વધુ લોડ કરાવતા Crawlers સામે કાર્યવાહી');

    define($constpref . '_DOS_CRSAFE', 'માન્ય User-Agent');
    define($constpref . '_DOS_CRSAFEDSC', 'User-Agent માટે perl regex pattern.<br>જો તે મેળ ખાય, તો crawler ને ક્યારેય વધુ લોડ કરાવતા crawler તરીકે માનવામાં આવશે નહીં.<br>ઉદાહરણ) /(bingbot|Googlebot|Yahoo! Slurp)/i');

    define($constpref . '_OPT_NONE', 'કંઈ નહીં (ફક્ત logging)');
    define($constpref . '_OPT_SAN', 'શુદ્ધિકરણ');
    define($constpref . '_OPT_EXIT', 'ખાલી સ્ક્રીન');
    define($constpref . '_OPT_BIP', 'IP પર પ્રતિબંધ (કોઈ મર્યાદા નહીં)');
    define($constpref . '_OPT_BIPTIME0', 'IP પર પ્રતિબંધ (મોરેટોરિયમ)');

    define($constpref . '_DOSOPT_NONE', 'કંઈ નહીં (ફક્ત logging)');
    define($constpref . '_DOSOPT_SLEEP', 'વિરામ');
    define($constpref . '_DOSOPT_EXIT', 'ખાલી સ્ક્રીન');
    define($constpref . '_DOSOPT_BIP', 'IP પર પ્રતિબંધ (કોઈ મર્યાદા નહીં)');
    define($constpref . '_DOSOPT_BIPTIME0', 'IP પર પ્રતિબંધ (મોરેટોરિયમ)');
    define($constpref . '_DOSOPT_HTA', '.htaccess દ્વારા DENY (પ્રાયોગિક)');

    define($constpref . '_BIP_EXCEPT', 'Bad IP તરીકે ક્યારેય નોંધાતા નહીં હોય તેવા જૂથો');
    define($constpref . '_BIP_EXCEPTDSC', 'અહીં નિર્દિષ્ટ જૂથના વપરાશકર્તા પર ક્યારેય પ્રતિબંધ મૂકવામાં આવશે નહીં.<br>(Administrator જૂથ ચાલુ રાખવાની ભલામણ છે.)');

    define($constpref . '_DISABLES', 'XOOPS માં જોખમી સુવિધાઓ અક્ષમ કરો');

    define($constpref . '_DBLAYERTRAP', 'DB Layer trapping anti-SQL-Injection સક્ષમ કરો');
    define($constpref . '_DBLAYERTRAPDSC', 'લગભગ તમામ SQL Injection હુમલાઓ આ સુવિધા દ્વારા રદ થશે. આ સુવિધા માટે databasefactory નો આધાર જરૂરી છે. તમે તેને Security Advisory પૃષ્ઠ પર તપાસી શકો છો. આ સેટિંગ ચાલુ હોવું જ જોઈએ. તેને બિનજરૂરી રીતે ક્યારેય બંધ ન કરો.');
    define($constpref . '_DBTRAPWOSRV', 'anti-SQL-Injection માટે _SERVER ક્યારેય તપાસશો નહીં');
    define($constpref . '_DBTRAPWOSRVDSC', 'કેટલાક સર્વર હંમેશા DB Layer trapping સક્ષમ રાખે છે. તે SQL Injection હુમલા તરીકે ખોટી ઓળખ કરે છે. જો તમને આવી ભૂલો મળે, તો આ વિકલ્પ ચાલુ કરો. ધ્યાન રાખો કે આ વિકલ્પ DB Layer trapping anti-SQL-Injection ની સુરક્ષા નબળી કરે છે.');

    define($constpref . '_BIGUMBRELLA', 'anti-XSS (BigUmbrella) સક્ષમ કરો');
    define($constpref . '_BIGUMBRELLADSC', 'આ XSS નબળાઈઓ મારફતે થતા મોટાભાગના હુમલાઓથી તમને સુરક્ષિત કરે છે. પરંતુ તે 100% નથી');

    define($constpref . '_SPAMURI4U', 'anti-SPAM: સામાન્ય વપરાશકર્તાઓ માટે URLs');
    define($constpref . '_SPAMURI4UDSC', 'જો admin સિવાયના વપરાશકર્તાઓના POST data માં આટલી સંખ્યામાં URLs મળે, તો POST ને SPAM માનવામાં આવશે. 0 એટલે આ સુવિધા અક્ષમ કરવી.');
    define($constpref . '_SPAMURI4G', 'anti-SPAM: મહેમાનો માટે URLs');
    define($constpref . '_SPAMURI4GDSC', 'જો મહેમાનોના POST data માં આટલી સંખ્યામાં URLs મળે, તો POST ને SPAM માનવામાં આવશે. 0 એટલે આ સુવિધા અક્ષમ કરવી.');

    //3.40b
    define($constpref . '_ADMINHOME', 'મુખ્ય પૃષ્ઠ');
    define($constpref . '_ADMINABOUT', 'વિશે');
    //3.50
    define($constpref . '_STOPFORUMSPAM_ACTION', 'Forum Spam રોકો');
    define($constpref . '_STOPFORUMSPAM_ACTIONDSC', 'www.stopforumspam.com database માં નોંધાયેલા spammers સામે POST data તપાસે છે. php CURL lib જરૂરી છે.');
    // 3.60
    define($constpref . '_ADMINSTATS', 'વિહંગાવલોકન');
    define($constpref . '_BANIP_TIME0DSC', 'સ્વચાલિત IP પ્રતિબંધો માટે સેકન્ડમાં સસ્પેન્શન સમય');
}
