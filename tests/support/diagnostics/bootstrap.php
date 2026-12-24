<?php

declare(strict_types=1);

/**
 * Shared setup for the Support Snapshot tests: the collector's autoloader,
 * the test doubles, and the admin banner texts the characterization test compares.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

require_once XOOPS_ROOT_PATH . '/class/diagnostics/autoload.php';
require_once __DIR__ . '/Fakes.php';

// The banner texts of language/english/admin.php.
$bannerTexts = [
    '_AD_WARNINGINSTALL'        => 'WARNING: Directory %s exists on your server. <br>Please remove this directory for security reasons.',
    '_AD_WARNINGWRITEABLE'      => 'WARNING: File %s is writeable by the server. <br>Please change the permission of this file for security reasons.<br> in Unix (444), in Win32 (read-only)',
    '_AD_WARNINGNOTWRITEABLE'   => 'WARNING: Folder %s is not writeable by the server. <br>Please change the permission of this folder.<br> in Unix (777), in Win32 (writable)',
    '_AD_WARNINGXOOPSLIBINSIDE' => 'WARNING: Folder %s is inside DocumentRoot! <br>For security considerations it is highly suggested to move it out of DocumentRoot.',
    '_AD_WARNING_OLD_PHP'       => 'WARNING: Consider upgrading to a newer version of PHP. Version %s or newer is recommended and will be required in future XOOPS versions.',
];
foreach ($bannerTexts as $name => $text) {
    if (!defined($name)) {
        define($name, $text);
    }
}
unset($bannerTexts, $name, $text);

if (!function_exists('xoops_error')) {
    // Same markup as include/functions.php prints for a string message.
    function xoops_error($msg, $title = '')
    {
        echo '<div class="errorMsg">';
        if ($title != '') {
            echo '<strong>' . $title . '</strong><br><br>';
        }
        echo "<div>{$msg}</div>";
        echo '</div>';
    }
}
