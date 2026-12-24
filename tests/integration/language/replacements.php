<?php
/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

declare(strict_types=1);

/**
 * Text replacements of System > Languages on an installed site: saved in the
 * administration area, shown on pages of the core and of a module.
 *
 * Uses only explicitly disposable database settings (XOOPS_2FA_TEST_*).
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
    echo "SKIP: set XOOPS_2FA_TEST_DATABASE to an explicitly disposable database.\n";
    exit(0);
}
require dirname(__DIR__) . '/site/InstalledSite.php';

/**
 * @throws RuntimeException when the condition is false
 */
function replCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "OK  $message\n";
}

const REPL_PAGE = '/modules/system/admin.php?fct=languages';

$status = 0;
$site   = new InstalledSite('preload');
try {
    $site->start([], true);
    mkdir($site->temp . '/data/configs/textsanitizer', 0700);
    $db = $site->db();
    $db->query("REPLACE INTO `{$site->prefix}_i18n_locales` (tag, legacy_folder, native_name, english_name, is_enabled, is_default) VALUES ('en_US', 'english', 'English', 'English', 1, 1)");
    file_put_contents($site->docroot . '/modules/profile/replacement-probe.php', "<?php\nrequire dirname(__DIR__, 2) . '/mainfile.php';\necho 'MAIN=', _PROFILE_MA_FOUNDUSER;\n");
    file_put_contents($site->docroot . '/modules/profile/admin/replacement-probe.php', "<?php\nrequire dirname(__DIR__, 3) . '/include/cp_header.php';\necho 'ADMIN=', _PROFILE_AM_DELETE_FAILED;\n");

    $admin = [];
    $site->request('/user.php', $admin);
    $site->request('/user.php', $admin, ['uname' => 'smokeadmin', 'pass' => 'test-password-only', 'op' => 'login', 'xoops_redirect' => '/']);
    $site->newProblems();

    $save = static function (string $dirname, string $domain, string $key, string $value) use ($site, &$admin): string {
        $page = $site->request(REPL_PAGE, $admin);
        return $site->request(REPL_PAGE, $admin, $site->token($page) + ['op' => 'override_save', 'locale' => 'en_US', 'dirname' => $dirname, 'domain' => $domain, 'msg_key' => $key, 'value' => $value])['body'];
    };
    $stored = static fn (): int => (int) $db->query("SELECT COUNT(*) FROM `{$site->prefix}_i18n_overrides`")->fetch_row()[0];

    $save('', 'user', '_US_NICKNAME', 'Your "member" name');
    $save('system', 'blocks', '_MB_SYSTEM_LPASS', 'Forgot it?');
    $save('system', 'admin/users', '_AM_SYSTEM_USERS_ADDUSER', 'Invite a member');
    $save('system', 'admin/users', '_AM_SYSTEM_USERS_EMAIL', 'Email onmouseover=alert(1)');
    $save('profile', 'main', '_PROFILE_MA_FOUNDUSER', 'Members found: %s');
    $save('profile', 'admin', '_PROFILE_AM_DELETE_FAILED', 'Not deleted!');
    replCheck(6 === $stored(), 'six replacements are saved');

    $refused = $save('', 'user', '_US_LOGGINGU', '%s and %s');
    replCheck(6 === $stored(), 'a replacement with too many placeholders is refused');
    replCheck(str_contains($refused, 'must fit the placeholders') && str_contains($refused, '>%s and %s</textarea>'), 'the page says why and keeps the text');

    $save('pm', 'main', '_MD_PM_EMAIL_DESC', '%s and %s');
    replCheck(6 === $stored(), 'placeholders are refused for a text that the file calculates');

    $original = json_decode($site->request(REPL_PAGE . '&original_text=1&locale=en_US&dirname=&domain=user&msg_key=_US_NICKNAME', $admin)['body'], true);
    replCheck('Username' === ($original['text'] ?? null), 'the page gives the original text');
    $missing = json_decode($site->request(REPL_PAGE . '&original_text=1&locale=en_US&dirname=..&domain=user&msg_key=_US_NICKNAME', $admin)['body'], true);
    replCheck(is_array($missing) && null === $missing['text'], 'a folder outside the modules gives no text');
    replCheck(str_contains($site->request(REPL_PAGE, $admin)['body'], 'Invite a member'), 'the list shows the replacement');

    $guest    = [];
    $register = html_entity_decode($site->request('/register.php', $guest)['body'], ENT_QUOTES);
    replCheck(str_contains($register, "Your \u{201C}member\u{201D} name"), 'the registration form shows the replacement');
    $front = $site->request('/index.php', $guest)['body'] . $site->request('/user.php', $guest)['body'];
    replCheck(str_contains($front, 'Forgot it?'), 'the login block shows the replacement');
    $users = $site->request('/modules/system/admin.php?fct=users', $admin)['body'];
    replCheck(str_contains($users, 'Invite a member'), 'a System section shows the replacement');
    replCheck(str_contains($users, 'title="Email onmouseover') && !str_contains($users, 'onmouseover=alert(1)'), 'a replacement cannot add an attribute');
    // Profile takes over the registration page, so it is active only now.
    $site->setModuleActive('profile', true);
    replCheck(str_contains($site->request('/modules/profile/replacement-probe.php', $admin)['body'], 'MAIN=Members found'), 'a module page shows the replacement');
    replCheck(str_contains($site->request('/modules/profile/admin/replacement-probe.php', $admin)['body'], 'ADMIN=Not deleted!'), 'a module administration page shows the replacement');

    // A language that XMF does not know has its tag only in the registry.
    $db->query("INSERT INTO `{$site->prefix}_i18n_locales` (tag, legacy_folder, native_name, english_name, is_enabled, is_default) VALUES ('tlh', 'klingon', 'Klingon', 'Klingon', 1, 0)");
    $db->query("INSERT INTO `{$site->prefix}_i18n_overrides` (dirname, domain, msg_key, locale, value) VALUES ('', 'user', '_US_NICKNAME', 'tlh', 'pong')");
    array_map('unlink', glob($site->temp . '/data/caches/i18n/*.php') ?: []); // written past the classes that empty the cache
    file_put_contents($site->docroot . '/replacement-probe.php', "<?php\nrequire __DIR__ . '/mainfile.php';\necho 'CUSTOM=', XoopsLanguageReplacements::texts('user', '', 'klingon')['_US_NICKNAME'] ?? 'none';\n");
    replCheck(str_contains($site->request('/replacement-probe.php', $admin)['body'], 'CUSTOM=pong'), 'a language with a tag of its own gets its replacements');

    $problems = $site->newProblems();
    replCheck([] === $problems, 'no page reported a PHP error' . ([] === $problems ? '' : ":\n" . implode("\n", $problems)));

    $id   = (int) $db->query("SELECT override_id FROM `{$site->prefix}_i18n_overrides` WHERE msg_key='_MB_SYSTEM_LPASS'")->fetch_row()[0];
    $page = $site->request(REPL_PAGE, $admin);
    $site->request(REPL_PAGE, $admin, $site->token($page) + ['op' => 'override_delete', 'override_id' => (string) $id]);
    $front = $site->request('/index.php', $guest)['body'] . $site->request('/user.php', $guest)['body'];
    replCheck(!str_contains($front, 'Forgot it?') && str_contains($front, 'Lost Password?'), 'after deleting it, the original text is back');
} catch (Throwable $exception) {
    fwrite(STDERR, 'FAILED ' . $exception->getMessage() . "\n");
    $status = 1;
} finally {
    $site->stop();
}
exit($status);
