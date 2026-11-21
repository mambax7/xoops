<?php
//
// _LANGCODE: hu
// _CHARSET : UTF-8
// Translator: XOOPS Translation Team

$content = '
<p>
    <abbr title="eXtensible Object-Oriented Portal System">XOOPS</abbr> nyílt forráskódú
    Objektum-orientált webes közzétételi rendszer PHP nyelven írva. Ideális eszköz a
    kis és nagy dinamikus közösségi webhelyek, cégen belüli portálok, vállalati portálok, webblogok és még sok más fejlesztése.
</p>
<p>
    A XOOPS a következő feltételek szerint kerül kiadásra
    <a href="https://www.gnu.org/licenses/gpl-2.0.html" rel="external">GNU Általános nyilvános licenc (GPL)</a>
    2-es vagy újabb verzió, és ingyenesen használható és módosítható.
    A terjesztés ingyenes, amennyiben betartja a GPL terjesztési feltételeit.
</p>
<h3>Követelmények</h3>
<ul>
    <li>WWW szerver (<a href="https://www.apache.org/" rel="external">Apache</a>, <a href="https://www.nginx.com/" rel="external">NGINX</a>, IIS stb)</li>
    <li><a href="https://www.php.net/" rel="external">PHP</a> 8.4 vagy magasabb, 8.5+ ajánlott</li>
    <li><a href="https://www.mysql.com/" rel="external">MySQL</a> 5.7.8 vagy magasabb, 8.4.5+ ajánlott </li>
</ul>
<h3>Ön előtt install</h3>
<ol>
    <li>Állítsa be megfelelően a WWW kiszolgálót, a PHP és az adatbázis-kiszolgálót.</li>
    <li>Készítsen adatbázist a XOOPS webhelyéhez.</li>
    <li>Készítsen felhasználói fiókot, és biztosítsa a felhasználó számára az adatbázishoz való hozzáférést.</li>
    <li>Írhatóvá tegye ezeket a könyvtárakat és fájlokat: %s</li>
    <li>Biztonsági megfontolások miatt erősen ajánlott az alábbi két könyvtár eltávolítása <a href="https://privacyaustralia.net/phpsec/projects/guide/php-security-guide-databases-and-sql/" rel="external">dokumentum gyökér</a> and change the folder names: %s</li>
    <li>Hozza létre (ha még nincsenek jelen) és tegye írhatóvá ezeket a könyvtárakat: %s</li>
    <li>Kapcsolja be a cookie-t és a JavaScript böngészőjét.</li>
</ol>
<h3>Különleges megjegyzések</h3>
<ol>
    <li>Egyes speciális rendszerszoftver-kombinációk működéséhez további konfigurációkra lehet szükség
    a következővel: XOOPS. Ha a témakörök bármelyike ​​az Ön környezetére vonatkozik, kérjük, tekintse meg a teljes részt
    <a href="https://xoops.gitbook.io/xoops-install-upgrade/" rel="external">XOOPS
    telepítési kézikönyv</a> további információkért.<br><br>

    <li><strong>SELinux</strong> engedélyezett rendszerek (pl <strong>CentOS</strong>  és <strong>RHEL</strong>) módosításokat igényelhet a biztonsági környezetben
    XOOPS könyvtárakhoz a normál fájlengedélyeken felül, hogy a könyvtárakat írhatóvá tegye.
    Forduljon a rendszerdokumentációhoz és/vagy a rendszergazdához.
</ol>
';

return $content;

