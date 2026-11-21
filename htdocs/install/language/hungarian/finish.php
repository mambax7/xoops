<?php
//
// _LANGCODE: hu
// _CHARSET : UTF-8
// Translator: XOOPS Translation Team

$content .= "<h3>Az Ön webhelye</h3>
<p>Most hozzáférhet a <a href='../index.php'>webhelyének kezdőlapja</a>.</p>
<h3>Támogatás</h3>
<p>Látogatás <a href='https://xoops.org/' rel='external'>A XOOPS projekt</a></p>
<p><strong>FIGYELEM:</strong> Webhelye jelenleg tartalmazza a minimális funkciókat. 
Kérjük látogassa meg <a href='https://xoops.org/' rel='external' title='XOOPS Web Application System'>xoops.org</a> 
ha többet szeretne megtudni a XOOPS szöveges oldalak, fotógalériák, fórumok és egyebek megjelenítésére való kiterjesztéséről, 
-val <em>modulok</em> valamint a XOOPS kinézetének testreszabása <em>témákat</em>.</p>
";

$content .= "<h3>Biztonsági konfiguráció</h3>
<p>A telepítő biztonsági okokból megpróbálja konfigurálni a webhelyet. Kérjük, ellenőrizze még egyszer, hogy megbizonyosodjon:
<div class='confirmMsg'>
A <em>mainfile.php</em> csak olvasható.<br>
Távolítsa el a mappát <em>{$installer_modified}</em> (vagy <em>install</em> ha a telepítő nem nevezte át automatikusan) a kiszolgálóról.
</div>
</p>
";
