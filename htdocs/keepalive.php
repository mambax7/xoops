<?php
/**
 * Keep a session while somebody works on an open page
 *
 * include/stillhere.js calls this file. Loading XOOPS renews the session, as
 * every page does; the open forms get the same time, so that they can still be
 * saved. The answer says whether the account is signed in, or its session is
 * locked and needs the password.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license         GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package         core
 * @since           2.8.0
 */

require_once __DIR__ . '/mainfile.php';

$xoopsLogger->activated = false;
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=UTF-8');

// Another site must not keep anybody signed in: it cannot send this header without permission.
if (
    'POST' !== \Xmf\Request::getMethod()
    || 'XMLHttpRequest' !== \Xmf\Request::getString('HTTP_X_REQUESTED_WITH', '', 'SERVER')
    || xoops_login_is_cross_site()
) {
    http_response_code(403);
    exit('{}');
}

$signedIn = is_object($xoopsUser);
if ($signedIn) {
    $xoopsSecurity->renewTokens();
}
$answer = ['signedIn' => $signedIn, 'locked' => null !== XoopsSessionLock::locked($_SESSION, time())];
if ($signedIn && \Xmf\Request::hasVar('leave', 'POST')) {
    $answer['token'] = $xoopsSecurity->createToken(); // for the form that signs out
}
echo json_encode($answer);
