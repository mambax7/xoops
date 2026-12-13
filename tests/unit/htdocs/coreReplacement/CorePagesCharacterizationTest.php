<?php
/**
 * Characterization tests for the core pages of the 2.7.5 core replacements
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Test
 * @package   core
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 * @since     2.7.5
 */
declare(strict_types=1);

namespace coreReplacement;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/CoreReplacementSiteTrait.php';

/**
 * Runs image.php, browse.php, the textarea preview, the TOTP setup page, the
 * tell-a-friend popup, the login form, uploads through XoopsMediaUploader, the
 * installed-modules form and the Modern admin theme footer on a disposable installed
 * site, over HTTP, as a browser reaches them.
 *
 * Each test pins what the page does today, so the same test can show that a library
 * replacement leaves the behavior unchanged. The site is the one of
 * CoreReplacementSiteTrait; without XOOPS_2FA_TEST_DATABASE the tests are skipped.
 */
#[CoversNothing]
#[Group('core-replacement')]
final class CorePagesCharacterizationTest extends TestCase
{
    use CoreReplacementSiteTrait;

    /** A space, an ampersand and a tilde, which query encodings treat differently. */
    private const SITE_NAME = 'CR Site & Co ~1';
    private const PNG       = '/images/email_read.png';
    /** Written after a template line that a test puts into the site, to show that line rendered. */
    private const LINE_MARKER = '<!-- cr-placed-line -->';
    /** The breadcrumb of the confirm step of the installed-modules form (_AM_SYSTEM_MODULES_VALIDATE). */
    private const CONFIRM_TITLE = 'Validate changes';

    protected static function afterSeed(): void
    {
        $stmt = self::$db->prepare('UPDATE `' . self::$prefix . "_config` SET conf_value=? WHERE conf_modid=0 AND conf_name='sitename'");
        $name = self::SITE_NAME;
        $stmt->bind_param('s', $name);
        self::check($stmt->execute() && $stmt->affected_rows === 1, 'Could not set the site name');

        // Files for browse.php: extensions in mixed case, PHP source and no extension.
        $dir = self::$docroot . '/images/cr';
        mkdir($dir, 0700);
        self::check(copy(self::$docroot . self::PNG, $dir . '/upper.PNG'), 'Cannot copy the PNG');
        file_put_contents($dir . '/mixed.Css', 'a{color:red}');
        file_put_contents($dir . '/page.phtml', 'phtml');
        file_put_contents($dir . '/noextension', 'plain');

        // class/uploader.php checks the saved name after move_uploaded_file(), which
        // only a real upload reaches: a test-only page of this disposable site runs
        // XoopsMediaUploader on one posted file. Upload folders: one with a dot in its name.
        mkdir(self::$docroot . '/uploads/cr.d', 0700);
        mkdir(self::$docroot . '/uploads/crplain', 0700);
        file_put_contents(self::$docroot . '/cr-upload-probe.php', <<<'PHP'
            <?php
            // Test-only page of the disposable site of CorePagesCharacterizationTest.
            include __DIR__ . '/mainfile.php';
            require_once XOOPS_ROOT_PATH . '/class/uploader.php';
            $uploader = new XoopsMediaUploader(XOOPS_UPLOAD_PATH . '/' . basename((string) $_POST['dir']), ['text/plain'], 100000);
            $ok = $uploader->fetchMedia('f');
            if ($ok) {
                $uploader->setTargetFileName((string) hex2bin((string) $_POST['target']));
                $ok = $uploader->upload();
            }
            header('Content-Type: application/json');
            echo json_encode([
                'ok'     => $ok,
                'errors' => $uploader->errors,
                'saved'  => $uploader->getSavedFileName(),
                'exists' => is_string($uploader->getSavedDestination()) && is_file($uploader->getSavedDestination()),
            ]);
            PHP);
    }

    // ------------------------------------------------------------ image.php: Arr::only

    /**
     * The edited image is cached under a key built from the known parameters only:
     * an unknown parameter and another order share the entry, another width does not.
     */
    #[Test]
    public function imageScriptSharesOneCacheEntryForExtraAndReorderedParameters(): void
    {
        $offset = self::serverLogSize();
        $cache  = self::$temp . '/data/caches/xoops_cache';
        $count  = static fn (): int => count((array) glob($cache . '/*'));

        $before = $count();
        $first  = self::request('/image.php?src=' . self::PNG . '&width=8', null, [], true);
        $afterFirst = $count();
        $second = self::request('/image.php?foo=1&width=8&src=' . self::PNG, null, [], true);
        $afterSecond = $count();
        $third  = self::request('/image.php?src=' . self::PNG . '&width=9', null, [], true);
        $afterThird = $count();

        $this->assertStringContainsString(' 200 ', $first['status'], self::text($first['body']));
        $this->assertSame('image/png', self::header($first, 'Content-Type'));
        $this->assertSame($first['body'], $second['body']);
        $this->assertNotSame($first['body'], $third['body']);
        $this->assertGreaterThan($before, $afterFirst, 'the first request writes a cache entry');
        $this->assertSame($afterFirst, $afterSecond, 'the second request finds the same entry');
        $this->assertSame($afterSecond + 1, $afterThird, 'another width gets its own entry');
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ include/manage2fa.php: Data::toQueryString

    /**
     * The QR code of the TOTP setup encodes the key URI with the site name as issuer,
     * encoded as RFC 3986: a space as %20, a tilde as is, an ampersand as %26.
     */
    #[Test]
    public function totpSetupQrCodeEncodesTheSiteNameInTheKeyUri(): void
    {
        if (!class_exists(\chillerlan\QRCode\QRCode::class)) {
            $this->markTestSkipped('The QR code package is not installed.');
        }
        $offset = self::serverLogSize();
        $page   = self::request('/user.php?op=2fa_setup');
        $setup  = self::request('/user.php?op=2fa_setup', self::token($page['body']) + ['op' => '2fa_setup', 'action' => 'begin', 'password' => self::$adminPassword]);

        $this->assertMatchesRegularExpression('~<code dir="ltr">[A-Z2-7]+</code>~', $setup['body'], self::text($setup['body']));
        preg_match('~<code dir="ltr">([A-Z2-7]+)</code>~', $setup['body'], $secret);
        $this->assertMatchesRegularExpression('~<img src="data:image/[^"]+"~', $setup['body']);
        preg_match('~<img src="(data:image/[^"]+)"~', $setup['body'], $qr);
        $uri = 'otpauth://totp/CR%20Site%20%26%20Co%20~1:' . self::$adminUser
            . '?secret=' . $secret[1] . '&issuer=CR%20Site%20%26%20Co%20~1&algorithm=SHA1&digits=6&period=30';

        $this->assertSame(
            (new \chillerlan\QRCode\QRCode(new \chillerlan\QRCode\QROptions(['outputBase64' => true])))->render($uri),
            html_entity_decode($qr[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
        );
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ include/formdhtmltextarea_preview.php: Xmf\Request

    /**
     * The preview renders the posted text with a valid token, and the refusal text without.
     */
    #[Test]
    public function textareaPreviewRendersTheTextOnlyWithAValidToken(): void
    {
        $offset = self::serverLogSize();
        $token  = self::token(self::request('/edituser.php')['body'])['XOOPS_TOKEN_REQUEST'];
        $text   = "[b]Bold[/b] <i>x</i> 50%3C\n2nd";

        $valid   = self::request('/include/formdhtmltextarea_preview.php', ['text' => $text, 'token' => $token]);
        $invalid = self::request('/include/formdhtmltextarea_preview.php', ['text' => $text, 'token' => 'not-a-token']);

        $this->assertSame('<div><strong>Bold</strong> &lt;i&gt;x&lt;/i&gt; 50%3C<br>2nd</div>', $valid['body']);
        $this->assertSame('<div>Direct access is not allowed!!!</div>', $invalid['body']);
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ browse.php: Filesystem::extension

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function browseProvider(): array
    {
        return [
            'lower-case png'        => ['www/images/email_read.png', 200, 'image/png'],
            'upper-case PNG'        => ['www/images/cr/upper.PNG', 200, 'image/png'],
            'mixed-case Css'        => ['www/images/cr/mixed.Css', 200, 'text/css;charset=UTF-8'],
            'phtml source'          => ['www/images/cr/page.phtml', 404, ''],
            'no extension'          => ['www/images/cr/noextension', 404, ''],
        ];
    }

    /**
     * The file type comes from the extension in lower case; PHP source and a file
     * without a known extension are not served.
     */
    #[Test]
    #[DataProvider('browseProvider')]
    public function browseServesAFileByItsExtension(string $path, int $status, string $type): void
    {
        $offset = self::serverLogSize();
        $page   = self::request('/browse.php?' . $path, null, [], true);

        $this->assertStringContainsString(' ' . $status . ' ', $page['status'] . ' ');
        if ($status === 200) {
            $this->assertSame($type, self::header($page, 'Content-type'));
            $this->assertSame((string) file_get_contents(self::$docroot . '/' . substr($path, 4)), $page['body']);
        }
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ misc.php: Str::isEmail

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function friendProvider(): array
    {
        return [
            'sender address invalid' => ['not-an-email', 'f@example.com', 'The email address you provided is not a valid address.'],
            'friend address invalid' => ['y@example.com', 'f@', 'The email address you provided is not a valid address.'],
            'local part only host'   => ['y@localhost', 'f@example.com', 'The email address you provided is not a valid address.'],
            'both valid, no name'    => ['y@example.com', 'f.g+h@example.co.uk', 'Please enter your name'],
        ];
    }

    /**
     * The tell-a-friend popup checks both addresses before the names: an invalid
     * address gives the address message, two valid ones reach the name check.
     */
    #[Test]
    #[DataProvider('friendProvider')]
    public function tellAFriendChecksBothAddresses(string $ymail, string $fmail, string $message): void
    {
        $offset = self::serverLogSize();
        $url    = '/misc.php?action=showpopups&type=friend';
        $form   = self::request($url);
        $page   = self::request($url, self::token($form['body']) + ['yname' => '', 'ymail' => $ymail, 'fname' => 'Friend', 'fmail' => $fmail]);

        $this->assertStringContainsString($message, self::text($page['body']));
        if ($message !== 'Please enter your name') {
            $this->assertStringNotContainsString('Please enter your name', self::text($page['body']));
        }
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ include/checklogin.php: Xmf\Request

    /**
     * @return array<string, array{string, string}>
     */
    public static function loginRedirectProvider(): array
    {
        return [
            'site path with markup' => ['/modules/system/admin.php?fct=users&x=<b>1</b>', '%2Fmodules%2Fsystem%2Fadmin.php%3Ffct%3Dusers%26x%3D1'],
            'other site'            => ['https://evil.example/path', 'https%3A%2F%2Fevil.example%2Fpath'],
            'javascript, dropped'   => ['javascript:alert(1)', ''],
            'empty'                 => ['', ''],
        ];
    }

    /**
     * A failed login sends the posted redirect target back to the login form,
     * as getUrl() read it (tags stripped).
     */
    #[Test]
    #[DataProvider('loginRedirectProvider')]
    public function failedLoginKeepsTheRedirectTargetAsRead(string $redirect, string $encoded): void
    {
        $offset = self::serverLogSize();
        $page   = self::request('/user.php', ['op' => 'login', 'uname' => self::$adminUser, 'pass' => 'wrong-password', 'xoops_redirect' => $redirect], [], true);

        $this->assertStringContainsString(' 302 ', $page['status'] . ' ');
        $this->assertSame(self::$siteUrl . '/user.php' . ($encoded === '' ? '' : '?xoops_redirect=' . $encoded), self::header($page, 'Location'));
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    /**
     * The user name is read with getString(), which strips tags: a name wrapped in
     * markup logs in as the plain name and follows a site-relative redirect target.
     */
    #[Test]
    public function loginReadsTheNameWithoutMarkupAndFollowsASiteTarget(): void
    {
        $offset = self::serverLogSize();
        $page   = self::request('/user.php', ['op' => 'login', 'uname' => '<b>' . self::$adminUser . '</b>', 'pass' => self::$adminPassword, 'xoops_redirect' => '/modules/system/admin.php?fct=users'], [], true);

        $this->assertStringNotContainsString('Incorrect Login!', self::text($page['body']));
        $location = self::header($page, 'Location');
        $refresh  = preg_match('~http-equiv="Refresh" content="\d+;\s*url=([^"]+)"~i', $page['body'], $m) ? html_entity_decode($m[1]) : '';
        $this->assertSame(self::$siteUrl . '/modules/system/admin.php?fct=users', $location !== '' ? $location : $refresh, self::text($page['body']));
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ class/uploader.php: Filesystem::extension

    /**
     * @return array<string, array{string, string, bool, string, string}>
     */
    public static function uploadProvider(): array
    {
        return [
            'NUL inside the target name' => ['crplain', "x.jpg\0.php", false, 'x.jpg.php', 'Invalid file name'],
            'NUL at the end, trimmed'    => ['crplain', "x.gif\0", false, 'x.gif', 'Suspicious image upload refused'],
            'no dot, folder with a dot'  => ['cr.d', 'notes', true, 'notes', ''],
            'image name, text content'   => ['crplain', 'fake.GIF', false, 'fake.GIF', 'Suspicious image upload refused'],
            'text name'                  => ['cr.d', 'plain.txt', true, 'plain.txt', ''],
        ];
    }

    /**
     * The saved name's extension is checked against the executable list before the
     * move, and against the image types after it: a name that claims an image must
     * hold one. A dot in the folder name is not an extension.
     */
    #[Test]
    #[DataProvider('uploadProvider')]
    public function uploaderChecksTheSavedNameExtension(string $dir, string $target, bool $ok, string $saved, string $error): void
    {
        $offset   = self::serverLogSize();
        $boundary = 'cr' . bin2hex(random_bytes(8));
        $body     = '';
        foreach (['dir' => $dir, 'target' => bin2hex($target)] as $name => $value) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"f\"; filename=\"note.txt\"\r\nContent-Type: text/plain\r\n\r\nplain text\r\n--$boundary--\r\n";
        $context  = stream_context_create(['http' => ['method' => 'POST', 'header' => "Connection: close\r\nContent-Type: multipart/form-data; boundary=$boundary", 'content' => $body, 'ignore_errors' => true, 'timeout' => 60]]);
        $response = (string) @file_get_contents(self::$siteUrl . '/cr-upload-probe.php', false, $context);
        $result   = json_decode($response, true);

        $this->assertIsArray($result, $response);
        $this->assertSame($ok, $result['ok'], $response);
        $this->assertSame($saved, $result['saved'], $response);
        $this->assertSame($ok, $result['exists'], $response);
        if ($error !== '') {
            $this->assertStringContainsString($error, implode("\n", $result['errors']));
        } else {
            $this->assertSame([], $result['errors']);
        }
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ system_modules.tpl: generate_csrf_token

    /**
     * The token line of the installed-modules form: the tree's, and the 2.7.4 one.
     *
     * @return array<string, array{?string}>
     */
    public static function modulesFormTokenLineProvider(): array
    {
        return [
            'tree line'  => [null],
            '2.7.4 line' => ['<{securityToken}>'],
        ];
    }

    /**
     * The installed-modules form carries one token. Posted with the form's fields, it
     * passes the check of the confirm step, which then shows the confirm page; a forged
     * token gets the list again.
     */
    #[Test]
    #[DataProvider('modulesFormTokenLineProvider')]
    public function modulesFormCarriesATokenThatValidatesOnPost(?string $line): void
    {
        $offset  = self::serverLogSize();
        $restore = self::placeTemplateLine('/modules/system/templates/admin/system_modules.tpl', '~<\{(?:securityToken|generate_csrf_token)\}>~', $line);
        try {
            $list   = self::request('/modules/system/admin.php?fct=modulesadmin');
            $form   = self::form($list['body'], 'moduleadmin');
            $tokens = array_values(array_filter($form['fields'], static fn (array $field): bool => $field[0] === 'XOOPS_TOKEN_REQUEST'));
            self::check($form['method'] === 'post' && $form['action'] === 'admin.php', 'The form posts to ' . $form['method'] . ' ' . $form['action']);

            $forged  = self::request('/modules/system/' . $form['action'], self::postData($form['fields'], ['XOOPS_TOKEN_REQUEST' => 'not-a-token']));
            $confirm = self::request('/modules/system/' . $form['action'], self::postData($form['fields']));
        } finally {
            $restore();
        }

        $this->assertSame($line !== null, str_contains($list['body'], self::LINE_MARKER), 'the list page shows the line under test');
        $this->assertCount(1, $tokens, 'one enabled token field in the form');
        $this->assertSame('hidden', $tokens[0][2]);
        $this->assertMatchesRegularExpression('~^\S{16,}$~', $tokens[0][1]);
        $this->assertStringContainsString(self::CONFIRM_TITLE, $confirm['body'], self::text($confirm['body']));
        $this->assertStringNotContainsString('name="moduleadmin"', $confirm['body']);
        $this->assertStringNotContainsString(self::CONFIRM_TITLE, $forged['body']);
        $this->assertStringContainsString('name="moduleadmin"', $forged['body']);
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    // ------------------------------------------------------------ Modern xo_footer.tpl: get_current_year

    /**
     * The year line of the Modern admin theme footer: the tree's, and the 2.7.4 one.
     *
     * @return array<string, array{?string}>
     */
    public static function modernFooterYearLineProvider(): array
    {
        return [
            'tree line'  => [null],
            '2.7.4 line' => ['<{$smarty.now|date_format:"Y"}>'],
        ];
    }

    /**
     * With the Modern admin theme, the footer of an admin page prints the current year
     * after the copyright sign.
     */
    #[Test]
    #[DataProvider('modernFooterYearLineProvider')]
    public function modernFooterPrintsTheCurrentYear(?string $line): void
    {
        $offset = self::serverLogSize();
        $config = 'UPDATE `' . self::$prefix . "_config` SET conf_value=? WHERE conf_modid=0 AND conf_name='cpanel'";
        $cpanel = self::$db->query('SELECT conf_value FROM `' . self::$prefix . "_config` WHERE conf_modid=0 AND conf_name='cpanel'")->fetch_row()[0] ?? null;
        $this->assertSame('transition', $cpanel, 'the seeded admin theme');
        // The site runs on this PHP binary and ini; include/common.php falls back to UTC.
        $zone = new \DateTimeZone(ini_get('date.timezone') ?: 'UTC');
        $year = static fn (): string => (new \DateTimeImmutable('now', $zone))->format('Y');

        $restore = self::placeTemplateLine('/modules/system/themes/modern/xotpl/xo_footer.tpl', '~<\{\$smarty\.now\|date_format:"Y"\}>|<\{get_current_year\}>~', $line);
        try {
            try {
                self::check(self::$db->execute_query($config, ['modern']) && self::$db->affected_rows === 1, 'Could not select the Modern admin theme');
                $before = $year();
                $page   = self::request('/modules/system/admin.php');
                $after  = $year();
            } finally {
                self::check(self::$db->execute_query($config, ['transition']) !== false, 'Could not select the Transition admin theme again');
            }
        } finally {
            $restore();
        }

        $this->assertSame(1, preg_match('~<footer class="modern-footer">\s*<div class="footer-content">\s*<div>© (\d{4})(' . preg_quote(self::LINE_MARKER, '~') . ')? ~u', $page['body'], $match), self::text($page['body']));
        $this->assertSame($line !== null, ($match[2] ?? '') !== '', 'the footer shows the line under test');
        $this->assertContains($match[1], [$before, $after]);
        $this->assertSame([], self::phpErrorsSince($offset));
    }

    /**
     * Puts $line, with LINE_MARKER after it, in place of the one match of $pattern in a
     * template of the disposable site, and returns the function that puts the file back.
     * With $line null the file stays as the tree has it. Smarty recompiles a template only
     * when its source is newer than the compiled copy, so both writes date the file ahead.
     */
    private static function placeTemplateLine(string $file, string $pattern, ?string $line): \Closure
    {
        $path     = self::$docroot . $file;
        $original = (string) file_get_contents($path);
        self::check(preg_match_all($pattern, $original) === 1, "One match of $pattern expected in $file");
        if ($line === null) {
            return static function (): void {
            };
        }
        $restore = static function () use ($path, $original, $file): void {
            self::check(file_put_contents($path, $original) !== false && touch($path, time() + 10), "Cannot put $file back");
        };
        $placed = (string) preg_replace_callback($pattern, static fn (): string => $line . self::LINE_MARKER, $original);
        if (file_put_contents($path, $placed) === false || !touch($path, time() + 5)) {
            $restore();
            self::check(false, "Cannot write $file");
        }

        return $restore;
    }

    /**
     * The named form as a browser submits it: its method in lower case, its action, and
     * the inputs it posts (name, value, type) in document order, without disabled inputs
     * and unchecked boxes.
     *
     * @return array{method: string, action: string, fields: list<array{string, string, string}>}
     */
    private static function form(string $body, string $formName): array
    {
        $dom      = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">' . $body);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new \DOMXPath($dom);
        $form  = $xpath->query('//form[@name="' . $formName . '"]')->item(0);
        self::check($form instanceof \DOMElement, "No form named $formName: " . self::text($body));
        $fields = [];
        foreach ($xpath->query('.//input[@name]', $form) as $input) {
            $type = strtolower($input->getAttribute('type') ?: 'text');
            if ($input->hasAttribute('disabled') || (in_array($type, ['checkbox', 'radio'], true) && !$input->hasAttribute('checked'))) {
                continue;
            }
            $fields[] = [$input->getAttribute('name'), $input->getAttribute('value'), $type];
        }

        return ['method' => strtolower($form->getAttribute('method') ?: 'get'), 'action' => $form->getAttribute('action'), 'fields' => $fields];
    }

    /**
     * The fields as request() posts them, with $replace values put in by name.
     *
     * @param list<array{string, string, string}> $fields
     * @param array<string, string>       $replace
     * @return array<string, mixed>
     */
    private static function postData(array $fields, array $replace = []): array
    {
        $pairs = array_map(static fn (array $field): string => rawurlencode($field[0]) . '=' . rawurlencode($replace[$field[0]] ?? $field[1]), $fields);
        parse_str(implode('&', $pairs), $data);

        return $data;
    }
}
