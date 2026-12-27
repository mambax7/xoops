<?php
/**
 * Second-factor challenge.
 *
 * Reached after include/checklogin.php parked an authenticated login in
 * $_SESSION['xoops2faPending']. Re-checks the account and the factor row,
 * verifies a TOTP or recovery code through XoopsUser2faHandler and completes
 * the login through xoops_login_establish_session(); every other outcome
 * renders this page. Included by user.php, modules/profile/user.php and
 * include/site-closed.php, so it renders its own page rather than through
 * header.php. Never returns.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             core
 * @since               2.7.4
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

require_once XOOPS_ROOT_PATH . '/include/loginsession.php';

// user.php loads the first itself; the closed-site page does not. The
// challenge strings have a file of their own; a pack that predates them
// falls back to English as a whole, and one that predates a single
// constant is filled from English by the helper.
xoops_loadLanguage('user');
require_once XOOPS_ROOT_PATH . '/include/twofactor.php';
xoops_2fa_loadLanguage('user2fa');

if (!function_exists(ltrim(__NAMESPACE__ . '\\xoops_2fa_render', '\\'))) {
    /**
     * Render the challenge page and stop.
     *
     * On an open site the theme wraps the page like any other user.php view.
     * On a closed site header.php never runs, so the page is a full document
     * of its own (like the closed-site page).
     *
     * @param array $vars template variables
     * @return never
     */
    function xoops_2fa_render(array $vars): never
    {
        global $xoopsConfig;

        // The row is registered by the System module update; until then the shipped file renders the page.
        $template = 'db:system_user2fa.tpl';
        /** @var XoopsTplfileHandler $xo2faTplfiles */
        $xo2faTplfiles = xoops_getHandler('tplfile');
        if ([] === $xo2faTplfiles->find('default', null, null, null, 'system_user2fa.tpl', true)) {
            $template = XOOPS_ROOT_PATH . '/modules/system/templates/system_user2fa.tpl';
        }
        // In the message itself, so a theme's copy of the template shows it too,
        // and on every view: the redirect that first said it may not be shown
        // (a closed site's standalone page reads no stored redirect message).
        $vars['message'] = ($vars['message'] ?? '') . ($vars['remember_notice'] ?? '');
        // Built after the theme has started: that is when it installs its form renderer.
        $forms = static function () use (&$vars): void {
            $vars['form']      = $vars['start_again'] ? '' : xoops_2fa_challenge_form($vars)->render();
            $vars['send_form'] = !$vars['start_again'] && !empty($vars['by_email'])
                ? xoops_2fa_send_form($vars['action_url'], ['op' => '2fa', 'xoops_2fa_send' => '1'], $vars['lang_send'])->render()
                : '';
        };
        if (1 != $xoopsConfig['closesite']) {
            include $GLOBALS['xoops']->path('header.php');
            $forms();
            $GLOBALS['xoopsTpl']->assign($vars);
            $GLOBALS['xoopsTpl']->assign(['standalone' => false, 'xoops_pagetitle' => $vars['title'] ?? '']);
            $GLOBALS['xoopsTpl']->display($template);
            include $GLOBALS['xoops']->path('footer.php');
            exit();
        }
        require_once $GLOBALS['xoops']->path('class/template.php');
        require_once $GLOBALS['xoops']->path('class/theme.php');
        $factory                = new xos_opal_ThemeFactory();
        $themeConfig            = xoops_resolveThemeConfig($xoopsConfig);
        $factory->allowedThemes = $themeConfig['theme_set_allowed'];
        $factory->defaultTheme  = $themeConfig['theme_set'];
        $xoTheme                = $factory->createInstance(['plugins' => []]);
        $themeConfig            = xoops_resolveThemeConfig($xoopsConfig);
        $tpl                    = $xoTheme->template;
        $tpl->assign([
            'xoops_theme'    => $themeConfig['theme_set'],
            'xoops_themecss' => xoops_getcss($themeConfig['theme_set']),
            'xoops_sitename' => htmlspecialchars((string) $xoopsConfig['sitename'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'xoops_charset'  => _CHARSET,
            'xoops_langcode' => _LANGCODE,
            'standalone'     => true,
        ]);
        $forms();
        $tpl->assign($vars);
        $tpl->caching = 0;
        $tpl->display($template);
        exit();
    }
}

// Set unconditionally: common.php already sent the site's own X-Frame-Options
// value, or none, and only an unconditional header() replaces that.
xoops_2fa_sensitive_headers();

$xo2faNow      = time();
$xo2faLoginUrl = XOOPS_URL . '/user.php';
$xo2faVars     = [
    'title'              => _US_2FA_TITLE,
    'message'            => _US_2FA_PROMPT,
    'error'              => '',
    'start_again'        => false,
    'login_url'          => $xo2faLoginUrl,
    'action_url'         => $xo2faLoginUrl,
    'token_html'         => '',
    'lang_code'          => _US_2FA_CODE,
    'lang_recovery'      => _US_2FA_RECOVERY,
    'lang_recovery_hint' => _US_2FA_RECOVERY_HINT,
    'lang_submit'        => _US_2FA_SUBMIT,
    'lang_startagain'    => _US_2FA_BACKTOLOGIN,
];

// A pending record that is missing, malformed, expired, or no longer matches
// the account is "start again", not a security error: the session handler
// drops sessions on an IP-mask change, and the record lives five minutes.
$xo2faPending = $_SESSION['xoops2faPending'] ?? null;
// Plain text: the template escapes the message.
$xo2faVars['remember_notice'] = is_array($xo2faPending) && false === ($xo2faPending['retired'] ?? true)
    ? ' ' . xoops_login_remember_not_cleared()
    : '';
$xo2faValid   = is_array($xo2faPending)
    && isset($xo2faPending['uid'], $xo2faPending['state'], $xo2faPending['generation'], $xo2faPending['passdigest'], $xo2faPending['expires'])
    && is_int($xo2faPending['uid']) && is_string($xo2faPending['state']) && is_string($xo2faPending['generation'])
    && is_string($xo2faPending['passdigest']) && is_int($xo2faPending['expires']) && $xo2faPending['expires'] > $xo2faNow
    && is_bool($xo2faPending['remember'] ?? null) && is_string($xo2faPending['redirect'] ?? null);

$xo2faUser = null;
$xo2faRow  = null;
if ($xo2faValid) {
    /** @var XoopsMemberHandler $xo2faMembers */
    $xo2faMembers = xoops_getHandler('member');
    $xo2faUser    = $xo2faMembers->getUser($xo2faPending['uid']);
    $xo2faValid   = is_object($xo2faUser) && (int) $xo2faUser->getVar('level') > 0
        && hash_equals($xo2faPending['passdigest'], hash('sha256', (string) $xo2faUser->getVar('pass', 'n')));
    if ($xo2faValid && 1 == $GLOBALS['xoopsConfig']['closesite']) {
        $xo2faValid = false;
        $xo2faAllowedGroups = array_map('intval', $GLOBALS['xoopsConfig']['closesite_okgrp']);
        foreach ($xo2faUser->getGroups() as $xo2faGroup) {
            if (in_array((int) $xo2faGroup, $xo2faAllowedGroups, true) || (int) XOOPS_GROUP_ADMIN === (int) $xo2faGroup) {
                $xo2faValid = true;
                break;
            }
        }
    }
}
/** @var XoopsUser2faHandler $xo2faHandler */
$xo2faHandler = xoops_getHandler('user2fa');
if ($xo2faValid) {
    try {
        $xo2faRow = $xo2faHandler->getRow($xo2faPending['uid']);
    } catch (\Throwable $e) {
        // Fail closed, but keep the record: a database blip should not cost
        // the visitor the password step as well.
        $xo2faVars['token_html'] = $GLOBALS['xoopsSecurity']->getTokenHTML();
        $xo2faVars['error']      = _US_2FA_UNAVAILABLE;
        xoops_2fa_render($xo2faVars);
    }
    $xo2faValid = is_array($xo2faRow)
        && XoopsUser2faHandler::ROW_ENROLLED === $xo2faRow['state']
        && hash_equals((string) $xo2faRow['generation'], $xo2faPending['generation']);
}
if (!$xo2faValid) {
    unset($_SESSION['xoops2faPending']);
    $xo2faVars['start_again'] = true;
    $xo2faVars['message']     = _US_2FA_STARTAGAIN;
    xoops_2fa_render($xo2faVars);
}

$xo2faUid        = $xo2faPending['uid'];
$xo2faGeneration = $xo2faPending['generation'];
$xo2faState      = $xo2faHandler->stateOfRow($xo2faRow);
$xo2faByEmail    = XoopsUser2faHandler::METHOD_EMAIL === $xo2faRow['method'];
if ($xo2faByEmail) {
    $xo2faVars['by_email']  = true;
    $xo2faVars['message']   = sprintf(_US_2FA_PROMPT_EMAIL, xoops_2fa_mask_email((string) $xo2faUser->getVar('email', 'n')));
    $xo2faVars['lang_code'] = _US_2FA_CODE_EMAIL;
    $xo2faVars['lang_send'] = _US_2FA_SEND;
}

/**
 * Best-effort account notice; never blocks the login path.
 *
 * @param XoopsUser $user    account
 * @param string    $subject sprintf template with %s = site name
 * @param string    $body    sprintf template with %s = site name, %s = client address
 */
$xo2faMail = static function (object $user, string $subject, string $body): void {
    try {
        $mailer = xoops_getMailer();
        $mailer->useMail();
        $mailer->setToUsers($user);
        $mailer->setFromEmail($GLOBALS['xoopsConfig']['adminmail']);
        $mailer->setFromName($GLOBALS['xoopsConfig']['sitename']);
        $mailer->setSubject(sprintf($subject, $GLOBALS['xoopsConfig']['sitename']));
        $mailer->setBody(sprintf($body, $GLOBALS['xoopsConfig']['sitename'], \Xmf\IPAddress::fromRequest()->asReadable()));
        if (!$mailer->send()) {
            throw new \RuntimeException('Mailer refused the notice');
        }
    } catch (\Throwable $e) {
        try {
            trigger_error('Two-factor notice mail failed', E_USER_WARNING);
        } catch (\Throwable) {
            // A custom diagnostic handler must not fail an already committed step.
        }
    }
};

if ($xo2faByEmail && XoopsUser2faHandler::STATE_ENROLLED === $xo2faState) {
    // One code goes out when the page first opens; later ones only on request,
    // under the cooldown. A code submission never issues: issuing revokes the
    // code the visitor is typing. A locked factor gets no code either: the
    // lock outlives the code, so it could only ever be refused.
    $xo2faSend = 'POST' === \Xmf\Request::getMethod() && \Xmf\Request::hasVar('xoops_2fa_send', 'POST');
    if ($xo2faSend && !$GLOBALS['xoopsSecurity']->check()) {
        $xo2faVars['error']      = implode("\n", $GLOBALS['xoopsSecurity']->getErrors());
        $xo2faVars['token_html'] = $GLOBALS['xoopsSecurity']->getTokenHTML();
        xoops_2fa_render($xo2faVars);
    }
    $xo2faFirstOpen = 'GET' === \Xmf\Request::getMethod() && empty($xo2faPending['emailed']);
    if ($xo2faSend || $xo2faFirstOpen) {
        if ((int) ($xo2faRow['locked_until'] ?? 0) > $xo2faNow) {
            $xo2faDelivery = ['sent' => false, 'message' => _US_2FA_LOCKED];
        } else {
            try {
                $xo2faDelivery = xoops_2fa_deliver_code($xo2faHandler, $xo2faUser);
            } catch (\Throwable) {
                $xo2faDelivery = ['sent' => false, 'message' => _US_2FA_SEND_FAILED];
            }
        }
        if ($xo2faDelivery['sent']) {
            $_SESSION['xoops2faPending']['emailed'] = $xo2faNow;
            // A code mailed at minute nine would otherwise outlive the login it is for.
            $xo2faStarted = (int) ($xo2faPending['started'] ?? $xo2faNow);
            $_SESSION['xoops2faPending']['expires'] = min(
                $xo2faNow + XoopsUser2faHandler::EMAIL_TTL,
                $xo2faStarted + XoopsUser2faHandler::PENDING_MAX
            );
        }
        $xo2faVars[$xo2faDelivery['sent'] ? 'message' : 'error'] = $xo2faDelivery['message'];
        if ($xo2faSend) {
            $xo2faVars['token_html'] = $GLOBALS['xoopsSecurity']->getTokenHTML();
            xoops_2fa_render($xo2faVars);
        }
    }
}

if ('POST' === \Xmf\Request::getMethod() && \Xmf\Request::hasVar('xoops_2fa', 'POST')) {
    if (!$GLOBALS['xoopsSecurity']->check()) {
        $xo2faVars['error']      = implode("\n", $GLOBALS['xoopsSecurity']->getErrors());
        $xo2faVars['token_html'] = $GLOBALS['xoopsSecurity']->getTokenHTML();
        xoops_2fa_render($xo2faVars);
    }
    $xo2faRecovery = \Xmf\Request::getString('recovery', '', 'POST');
    $xo2faCode     = \Xmf\Request::getString('code', '', 'POST');
    $xo2faError    = _US_2FA_BADCODE;
    $xo2faCount    = true;
    $xo2faAccepted = false;  // false, or the generation the login completes with (null for password-only)
    $xo2faFailure  = false;
    $xo2faRefused  = null;   // null, or whether the refused code met or caused a lock
    // Everything in here reads or writes the factor row; a database failure
    // is "unavailable", not a 500 and not a counted failure. Nothing in here
    // exits: the completion and the renders follow the boundary.
    try {
        // Operator escape hatch, bound to the pending uid: consuming it
        // disables the factor, so the login completes as a password-only one.
        if ($xo2faHandler->resetByEscapeHatch($xo2faUid)) {
            $xo2faAccepted = null;
            $xo2faCount    = false;
        } elseif ('' !== $xo2faRecovery) {
            // Accepted during a TOTP lock as well: single-use 128-bit codes
            // cannot be guessed, and this is the legitimate user's way past
            // an attacker who knows the password and burned the throttle.
            if ($xo2faHandler->acceptRecovery($xo2faUid, $xo2faRecovery, $xo2faGeneration)) {
                $xo2faAccepted = $xo2faGeneration;
                $xo2faCount    = false;
                $xo2faMail($xo2faUser, _US_2FA_RECOVERY_MAIL_SUBJECT, _US_2FA_RECOVERY_MAIL_BODY);
            }
        } elseif ($xo2faRow['locked_until'] > $xo2faNow) {
            $xo2faError   = _US_2FA_LOCKED;
            $xo2faCount   = false;
            $xo2faRefused = true;
        } elseif (XoopsUser2faHandler::STATE_ENROLLED !== $xo2faState) {
            $xo2faError = _US_2FA_UNAVAILABLE;
            $xo2faCount = false;
        } elseif ($xo2faByEmail) {
            if ($xo2faHandler->acceptEmailCode($xo2faUid, $xo2faCode, $xo2faGeneration, $xo2faNow)) {
                $xo2faAccepted = $xo2faGeneration;
                $xo2faCount    = false;
            }
        } elseif (null === ($xo2faSecret = $xo2faHandler->secretFor($xo2faUid))) {
            // The row changed under us, or its secret cannot be read.
            $xo2faError = _US_2FA_UNAVAILABLE;
            $xo2faCount = false;
        } else {
            $xo2faStep = XoopsTotp::matchStep($xo2faSecret, $xo2faCode, $xo2faNow, (int) $xo2faRow['last_counter']);
            if (false !== $xo2faStep && $xo2faHandler->acceptTotp($xo2faUid, $xo2faStep, $xo2faGeneration, $xo2faNow)) {
                $xo2faAccepted = $xo2faGeneration;
                $xo2faCount    = false;
            }
            if (false === $xo2faStep && preg_match('/^[0-9]{6}$/', $xo2faCode)) {
                // A code two or three steps out is more likely a clock than a guess.
                $xo2faStepNow = XoopsTotp::stepAt($xo2faNow);
                foreach ([-3, -2, 2, 3] as $xo2faOffset) {
                    $xo2faExpected = XoopsTotp::codeAt($xo2faSecret, $xo2faStepNow + $xo2faOffset);
                    if (false !== $xo2faExpected && hash_equals($xo2faExpected, $xo2faCode)) {
                        try {
                            trigger_error(sprintf('Two-factor code for uid %d matched %d steps from now; probable clock skew', $xo2faUid, $xo2faOffset), E_USER_NOTICE);
                        } catch (\Throwable) {
                            // A throwing diagnostic handler must not skip the failure count below.
                        }
                        break;
                    }
                }
            }
        }
        if ($xo2faCount) {
            $xo2faFailure = $xo2faHandler->recordFailure($xo2faUid, $xo2faNow, $xo2faGeneration);
            $xo2faRefused = is_array($xo2faFailure) && $xo2faFailure['locked'];
        }
    } catch (\Throwable $e) {
        try {
            trigger_error('Two-factor challenge failed for uid ' . $xo2faUid, E_USER_WARNING);
        } catch (\Throwable) {
            // The visitor gets "unavailable" whatever a diagnostic handler does.
        }
        $xo2faError    = _US_2FA_UNAVAILABLE;
        $xo2faAccepted = false;
        $xo2faFailure  = false;
    }
    if (false !== $xo2faAccepted) {
        unset($_SESSION['xoops2faPending']);
        // 'retired': whether the challenge confirmed it retired the cookie it removed (absent in a record from before 2.7.5)
        xoops_login_establish_session($xo2faUser, (bool) $xo2faPending['remember'], (string) $xo2faPending['redirect'], $xo2faAccepted, false !== ($xo2faPending['retired'] ?? true));
    }
    if (null !== $xo2faRefused) {
        // Whoever gets here knows the password. Modules that keep a log want to know; the code is never passed on.
        try {
            XoopsPreload::getInstance()->triggerEvent('core.behavior.user.secondfactor.failed', ['uid' => $xo2faUid, 'locked' => $xo2faRefused]);
        } catch (\Throwable $e) {
            try {
                trigger_error('A module failed on core.behavior.user.secondfactor.failed: ' . $e->getMessage(), E_USER_WARNING);
            } catch (\Throwable) {
                // The answer to the visitor does not depend on a listener.
            }
        }
    }
    if (is_array($xo2faFailure) && $xo2faFailure['locked']) {
        unset($_SESSION['xoops2faPending']);
        if ($xo2faFailure['transitioned']) {
            $xo2faMail($xo2faUser, _US_2FA_LOCKED_MAIL_SUBJECT, _US_2FA_LOCKED_MAIL_BODY);
        }
        $xo2faVars['start_again'] = true;
        $xo2faVars['message']     = _US_2FA_LOCKED;
        xoops_2fa_render($xo2faVars);
    }
    $xo2faVars['error'] = $xo2faError;
}

$xo2faVars['token_html'] = $GLOBALS['xoopsSecurity']->getTokenHTML();
xoops_2fa_render($xo2faVars);
