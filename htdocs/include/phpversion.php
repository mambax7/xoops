<?php
/**
 * Stops with a clear message when PHP is too old for this version of XOOPS.
 *
 * The site, the installer and the upgrade load this file before anything else, so it has to run on the
 * old versions of PHP that it is about: no types, no short arrays, nothing newer than PHP 5.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

if (PHP_VERSION_ID < 80400) {
    if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
        fwrite(STDERR, 'This version of XOOPS needs PHP 8.4 or later. This is PHP ' . PHP_VERSION . '.' . PHP_EOL);
        exit(1);
    }

    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
    }
    // Only the installer names the version of the server: visitors of a site do not need to know it.
    $xoopsPhpNow = defined('XOOPS_INSTALL') ? 'PHP ' . PHP_VERSION : 'an older version';
    echo '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>XOOPS needs PHP 8.4</title>
<style>
body { margin: 0; background: #f4f6fa; color: #1d2636; font: 17px/1.6 system-ui, "Segoe UI", sans-serif; }
main { max-width: 38rem; margin: 12vh auto; padding: 2rem; background: #fff; border: 1px solid #d8deea; border-radius: 12px; }
h1 { margin-top: 0; font-size: 1.6rem; line-height: 1.3; }
@media (prefers-color-scheme: dark) {
    body { background: #12161f; color: #e6eaf2; }
    main { background: #1b2130; border-color: #333c50; }
}
</style>
</head>
<body>
<main>
<h1>This version of XOOPS needs PHP 8.4 or later</h1>
<p>The server uses ' . $xoopsPhpNow . '. Nothing has been changed, and your data is safe.</p>
<p>If this is your site, you can do one of these:</p>
<ul>
<li>Choose PHP 8.4 or later in the control panel of your hosting, and load this page again.</li>
<li>Or put back the files of the XOOPS version that you had before.</li>
</ul>
</main>
</body>
</html>';
    exit(1);
}
