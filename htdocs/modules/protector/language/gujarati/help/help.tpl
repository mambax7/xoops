<div id="help-template" class="outer">
    <h1 class="head">સહાય: <a class="ui-corner-all tooltip" href="<{$xoops_url}>/modules/protector/admin/index.php" title="Protector વહીવટ પર પાછા જાઓ"> Protector <img src="<{xoAdminIcons 'home.png'}>" alt="Protector વહીવટ પર પાછા જાઓ"/></a></h1>
    <!-- -----Help Content ---------- -->
    <h4 class="odd">વર્ણન</h4>

    <p class="even">Protector એ તમારા XOOPS CMS ને વિવિધ દુર્ભાવનાપૂર્ણ હુમલાઓથી બચાવવા માટેનું મોડ્યુલ છે.</p>
    <h4 class="odd">ઇન્સ્ટોલ/અનઇન્સ્ટોલ</h4>

    <p>પહેલા, જો તમે હજુ સુધી ન કર્યું હોય, તો mainfile.php માં XOOPS_TRUST_PATH વ્યાખ્યાયિત કરો.</p>
    <br>

    <p>આર્કાઇવમાંથી html/modules/protector ને તમારા XOOPS_ROOT_PATH/modules/ માં કૉપિ કરો</p>

    <p>આર્કાઇવમાંથી xoops_trust_path/modules/protector ને તમારા XOOPS_TRUST_PATH/modules/ માં કૉપિ કરો</p>
    <br>

    <p>XOOPS_TRUST_PATH/modules/protector/configs ની પરવાનગી લખી શકાય તેવી બનાવો</p>
    <h4 class="odd">= કેવી રીતે બચવું =</h4>

    <p class="even">જો Protector એ તમને પ્રતિબંધિત કર્યા હોય, તો ફક્ત XOOPS_TRUST_PATH/modules/protector/configs/ હેઠળની ફાઇલો કાઢી નાખો</p>
    <h4 class="odd">આ આર્કાઇવમાં ફિલ્ટર-પ્લગઇન્સનો પરિચય.</h4>

    <p class="even">- postcommon_post_deny_by_rbl.php
        <br>
        એન્ટિ-SPAM પ્લગઇન.
        <br>
        RBL માં નોંધાયેલા IP થી આવતી બધી Post અસ્વીકારવામાં આવશે.
        <br>
        આ પ્લગઇન Post ની કામગીરી ધીમી કરી શકે છે, ખાસ કરીને ચેટ મોડ્યુલ્સમાં.
    </p>

    <p>- postcommon_post_deny_by_httpbl.php
        <br>
        એન્ટિ-SPAM પ્લગઇન.
        <br>
        http:BL માં નોંધાયેલા IP થી આવતી બધી Post અસ્વીકારવામાં આવશે.
        <br>
        વાપરતા પહેલાં, http://www.projecthoneypot.org/ થી HTTPBL_KEY મેળવો અને તેને ફિલ્ટર ફાઇલમાં સેટ કરો.
        <br>
        define( 'PROTECTOR_HTTPBL_KEY' , '............' ) ;
    </p>

    <p class="even">- postcommon_post_need_multibyte.php
        <br>
        એન્ટિ-SPAM પ્લગઇન.
        <br>
        મલ્ટિ-બાઇટ અક્ષરો વગરની Post અસ્વીકારવામાં આવશે.
        <br>
        આ પ્લગઇન ફક્ત japanese, tchinese, schinese અને korean સાઇટ્સ માટે છે.
    </p>

    <p>- postcommon_post_htmlpurify4guest.php
        <br>
        મહેમાનો દ્વારા મોકલાયેલો બધો post ડેટા HTMLPurifier વડે શુદ્ધ કરવામાં આવશે.
        <br>
        જો તમે મહેમાનોને HTML પોસ્ટ કરવાની મંજૂરી આપો, તો આ સક્ષમ કરવાની ભારે ભલામણ છે.
    </p>

    <p class="even">-postcommon_register_insert_js_check.php
        <br>
        આ પ્લગઇન તમારી સાઇટને રોબોટ વપરાશકર્તા નોંધણીથી બચાવે છે.
        <br>
        મુલાકાતીના બ્રાઉઝરમાં JavaScript કાર્ય કરતું હોવું જરૂરી છે.
    </p>

    <p>- bruteforce_overrun_message.php
        <br>
        નિર્દિષ્ટ વખતથી વધુ ખોટા પાસવર્ડ અજમાવનારા મુલાકાતીઓ માટે સંદેશ નિર્દિષ્ટ કરો.
        <br>
        *_message.php નામના બધા પ્લગઇન્સ અસ્વીકૃત ઍક્સેસ માટે સંદેશ નિર્દિષ્ટ કરે છે.
    </p>

    <p class="even">- precommon_bwlimit_errorlog.php
        <br>
        જ્યારે બેન્ડવિડ્થ મર્યાદા કાર્ય કરે છે, ત્યારે આ પ્લગઇન તેને Apache ના error_log માં લોગ કરે છે.
    </p>

    <p>*_errorlog.php નામના બધા પ્લગઇન્સ Apache ના error_log માં કેટલીક માહિતી લોગ કરે છે.</p>
    <h4 class="odd">ટ્યુટોરિયલ</h4>
