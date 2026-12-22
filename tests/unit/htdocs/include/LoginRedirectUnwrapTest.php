<?php
/**
 * Tests for xoops_unwrapLoginRedirect()
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   core
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 * @since     2.7.5
 */
declare(strict_types=1);

namespace Tests\Unit\Include;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\System\SourceFileTestTrait;

require_once XOOPS_ROOT_PATH . '/include/file_safety.php';
require_once dirname(__DIR__) . '/modules/system/SourceFileTestTrait.php';

/**
 * A sign-in link that carries the current page as xoops_redirect wraps the
 * sign-in form's own address when it is shown on the form, one layer per
 * visit. The cases marked "xoops.org" are taken from that site's access and
 * error logs of 2026-12-05, as Request::getUrl() hands them over (decoded once).
 */
final class LoginRedirectUnwrapTest extends TestCase
{
    use SourceFileTestTrait;

    /** @return array<string, array{string, string, string}> redirect, base URL, expected */
    public static function cases(): array
    {
        $base = 'http://localhost';

        return [
            'empty'                                     => ['', $base, ''],
            'plain target'                              => ['/modules/newbb/viewtopic.php?post_id=1', $base, '/modules/newbb/viewtopic.php?post_id=1'],
            'xoops.org: profile form wrapping a topic'  => ['/modules/profile/user.php?xoops_redirect=/modules/newbb/viewtopic.php?post_id=241828', $base, '/modules/newbb/viewtopic.php?post_id=241828'],
            'core form wrapping a topic'                => ['/user.php?xoops_redirect=/modules/newbb/viewtopic.php?post_id=1', $base, '/modules/newbb/viewtopic.php?post_id=1'],
            'xoops.org: 16 profile forms deep'          => [str_repeat('/modules/profile/user.php?xoops_redirect=', 16) . '/modules/newbb/viewtopic.php?post_id=147178', $base, '/modules/newbb/viewtopic.php?post_id=147178'],
            'xoops.org: theme link, absolute form'      => ['https://xoops.org/modules/profile/user.php?xoops_redirect=/index.php', 'https://xoops.org', '/index.php'],
            'xoops.org: percent-encoded target'         => ['/modules/profile/user.php?xoops_redirect=%2Fmodules%2Fnewbb%2Fviewtopic.php%3Fpost_id%3D349483', $base, '/modules/newbb/viewtopic.php?post_id=349483'],
            'encoded chain, one layer per wrapper'      => ['/user.php?xoops_redirect=%2Fmodules%2Fprofile%2Fuser.php%3Fxoops_redirect%3D%252Findex.php', $base, '/index.php'],
            'escaped ampersand before the target'       => ['/user.php?op=main&amp;xoops_redirect=%2Findex.php', $base, '/index.php'],
            'percent-escaped ampersand entity'          => ['/user.php?op=main&amp%3Bamp%3Bxoops_redirect=%2Findex.php', $base, '/index.php'],
            'explicit op=main is the form'              => ['/user.php?op=main&xoops_redirect=%2Findex.php', $base, '/index.php'],
            // A form without a target of its own is where the visitor was: checklogin.php
            // sends an empty sign-in back to user.php?xoops_redirect=%2Fuser.php.
            'core form without a target'                => ['/user.php', $base, '/user.php'],
            'form with an empty target'                 => ['/user.php?xoops_redirect=', $base, '/user.php?xoops_redirect='],
            'xoops.org: split query, no inner target'   => ['/modules/profile/user.php?start=270', $base, '/modules/profile/user.php?start=270'],
            'innermost form without a target is kept'   => ['/modules/profile/user.php?xoops_redirect=/user.php', $base, '/user.php'],
            'other user.php operation is a page'        => ['/user.php?op=2fa_manage&xoops_redirect=%2Findex.php', $base, '/user.php?op=2fa_manage&xoops_redirect=%2Findex.php'],
            'edituser.php is a page'                    => ['/edituser.php?xoops_redirect=/index.php', $base, '/edituser.php?xoops_redirect=/index.php'],
            'another module user.php is a page'         => ['/modules/news/user.php?xoops_redirect=/index.php', $base, '/modules/news/user.php?xoops_redirect=/index.php'],
            'profile admin user.php is a page'          => ['/modules/profile/admin/user.php?xoops_redirect=/index.php', $base, '/modules/profile/admin/user.php?xoops_redirect=/index.php'],
            'array target is not unwrapped'             => ['/user.php?xoops_redirect[]=/index.php', $base, '/user.php?xoops_redirect[]=/index.php'],
            // Each inner target is cleaned as Request::getUrl() cleans the outer one.
            'space before an inner form'                => ['/user.php?xoops_redirect=%20%2Fuser.php%3Fxoops_redirect%3D%2Findex.php', $base, '/index.php'],
            'protocol-relative inner target'            => ['/user.php?xoops_redirect=%2F%2Fevil.example%2F', $base, '/user.php?xoops_redirect=%2F%2Fevil.example%2F'],
            'off-site absolute form is not this form'   => ['https://elsewhere.example/user.php?xoops_redirect=%2Fsearch.php', $base, 'https://elsewhere.example/user.php?xoops_redirect=%2Fsearch.php'],
            'other port is not this form'               => ['http://localhost:8080/user.php?xoops_redirect=%2Fsearch.php', $base, 'http://localhost:8080/user.php?xoops_redirect=%2Fsearch.php'],
            'last target wins, as PHP reads a query'    => ['/user.php?xoops_redirect=%2Ffirst.php&xoops_redirect=%2Fsecond.php', $base, '/second.php'],
            'explicit empty op is not the form'         => ['/user.php?op=&xoops_redirect=%2Findex.php', $base, '/user.php?op=&xoops_redirect=%2Findex.php'],
            'subdirectory install'                      => ['/xoops/user.php?xoops_redirect=/xoops/modules/profile/user.php?xoops_redirect=/xoops/index.php', 'http://localhost/xoops', '/xoops/index.php'],
            'subdirectory install, base-relative form'  => ['/user.php?xoops_redirect=/index.php', 'http://localhost/xoops', '/index.php'],
            // Parameter names are read as PHP reads them into $_GET.
            'dotted target name'                        => ['/user.php?xoops.redirect=%2Findex.php', $base, '/index.php'],
            'spaced target name'                        => ['/user.php?xoops%20redirect=%2Findex.php', $base, '/index.php'],
            'unmatched bracket in the target name'      => ['/user.php?xoops%5Bredirect=%2Findex.php', $base, '/index.php'],
            'leading space before op'                   => ['/user.php?%20op=2fa_manage&xoops_redirect=%2Findex.php', $base, '/user.php?%20op=2fa_manage&xoops_redirect=%2Findex.php'],
            'array target after a scalar one'           => ['/user.php?xoops_redirect=%2Findex.php&xoops_redirect[]=%2Fsearch.php', $base, '/user.php?xoops_redirect=%2Findex.php&xoops_redirect[]=%2Fsearch.php'],
            'scalar target after an array one'          => ['/user.php?xoops_redirect[]=%2Fsearch.php&xoops_redirect=%2Findex.php', $base, '/index.php'],
            'scalar op after an array one'              => ['/user.php?op[]=2fa_manage&op=main&xoops_redirect=%2Findex.php', $base, '/index.php'],
            'percent-encoded array target'              => ['/user.php?xoops_redirect=%2Findex.php&xoops_redirect%5B%5D=%2Fsearch.php', $base, '/user.php?xoops_redirect=%2Findex.php&xoops_redirect%5B%5D=%2Fsearch.php'],
            'op name ends at a NUL'                     => ['/user.php?op%00=2fa_manage&xoops.redirect=%2Findex.php', $base, '/user.php?op%00=2fa_manage&xoops.redirect=%2Findex.php'],
            'target name ends at a NUL'                 => ['/user.php?xoops_redirect%00x=%2Findex.php', $base, '/index.php'],
            'op hidden behind an escaped separator'     => ['/user.php?op=delete&amp;op=main&xoops_redirect=%2Findex.php', $base, '/user.php?op=delete&amp;op=main&xoops_redirect=%2Findex.php'],
            'op behind a percent-escaped separator'     => ['/user%2Ephp?op=delete&amp%3Bop=main&xoops_redirect=/index.php', $base, '/user%2Ephp?op=delete&amp%3Bop=main&xoops_redirect=/index.php'],
            'array op'                                  => ['/user.php?op=main&op[]=2fa_manage&xoops_redirect=%2Findex.php', $base, '/user.php?op=main&op[]=2fa_manage&xoops_redirect=%2Findex.php'],
            // The web server decodes the path before it picks the script.
            'percent-encoded dot in the form path'      => ['/user%2Ephp?xoops_redirect=%2Findex.php', $base, '/index.php'],
            'percent-encoded letter in the form path'   => ['/us%65r.php?xoops_redirect=%2Findex.php', $base, '/index.php'],
            // Cleaning an inner target is repeated until it stops changing.
            'layered entities in an inner form'         => ['/user.php?xoops_redirect=%2Fuser%26amp%3Bamp%3Bperiod%3Bphp%3Fxoops_redirect%3D%2Findex.php', $base, '/index.php'],
        ];
    }

    #[Test]
    #[DataProvider('cases')]
    public function stripsEverySignInFormThatWrapsATarget(string $redirect, string $baseUrl, string $expected): void
    {
        self::assertSame($expected, xoops_unwrapLoginRedirect($redirect, $baseUrl));
    }

    #[Test]
    public function defaultsToTheSiteUrl(): void
    {
        self::assertSame('/index.php', xoops_unwrapLoginRedirect('/user.php?xoops_redirect=/index.php'));
    }

    /**
     * The form redirects to itself carrying the result; the next request reads
     * it back through Request::getUrl() and must find nothing left to unwrap,
     * or the visitor would be redirected a second time.
     */
    #[Test]
    public function theRedirectedTargetNeedsNoSecondRedirect(): void
    {
        foreach (self::cases() as $name => [$redirect, $baseUrl]) {
            $once     = xoops_unwrapLoginRedirect($redirect, $baseUrl);
            $readBack = (string) \Xmf\FilterInput::clean(rawurldecode(rawurlencode($once)), 'WEBURL');
            if ($once === $redirect) {
                continue; // nothing was unwrapped, so nothing is redirected
            }
            self::assertSame($once, $readBack, "$name: the target changes when read back");
            self::assertSame($once, xoops_unwrapLoginRedirect($readBack, $baseUrl), "$name: a second redirect would follow");
        }
    }

    #[Test]
    public function aPaddedQueryIsUnwrappedWithoutAWarning(): void
    {
        // More pairs than max_input_vars allows: parse_str() would warn and drop the target.
        $padding = implode('&', array_map(static fn (int $i): string => "p$i=1", range(1, ini_parse_quantity((string) ini_get('max_input_vars')) + 10)));
        self::assertSame('/index.php', xoops_unwrapLoginRedirect('/user.php?' . $padding . '&xoops_redirect=%2Findex.php', 'http://localhost'));
    }

    #[Test]
    public function anOpPastMaxInputVarsIsNotTheOpPhpReads(): void
    {
        // PHP stops filling $_GET after max_input_vars pairs; an empty pair is not one of them.
        $limit = ini_parse_quantity((string) ini_get('max_input_vars'));
        if ($limit < 2) {
            self::markTestSkipped('needs a max_input_vars limit of at least two pairs');
        }
        $padding = str_repeat('p&&', $limit);
        // The op=main past the padding is dropped, so the target is the 2FA page, not the form.
        $page = '/user.php?xoops.redirect=%2Findex.php&op=2fa_manage&' . $padding . 'op=main';
        self::assertSame($page, xoops_unwrapLoginRedirect('/user.php?op=main&xoops_redirect=' . rawurlencode($page), 'http://localhost'));
        // The op=2fa_manage past the padding is dropped, so the target is the form.
        $form = '/user.php?xoops_redirect=%2Findex.php&' . $padding . 'op=2fa_manage';
        self::assertSame('/index.php', xoops_unwrapLoginRedirect($form, 'http://localhost'));
    }

    #[Test]
    public function aTargetPhpReadsWithinMaxInputVarsIsNotReplacedPastIt(): void
    {
        $limit = ini_parse_quantity((string) ini_get('max_input_vars'));
        if ($limit < 1) {
            self::markTestSkipped('needs a max_input_vars limit of at least one pair');
        }
        $padding = str_repeat('p&&', $limit);
        // PHP reads the array target within the limit, so the form is kept.
        $array = '/user.php?xoops_redirect[]=a&' . $padding . 'xoops_redirect=%2Findex.php';
        self::assertSame($array, xoops_unwrapLoginRedirect($array, 'http://localhost'));
        // PHP reads the first target, not the one past the limit.
        self::assertSame('/first.php', xoops_unwrapLoginRedirect('/user.php?xoops_redirect=%2Ffirst.php&' . $padding . 'xoops_redirect=%2Fsecond.php', 'http://localhost'));
    }

    /** @return array<string, array{string, string}> source file, its own form URL */
    public static function signInForms(): array
    {
        return [
            'core'    => ['htdocs/user.php', "XOOPS_URL . '/user.php?xoops_redirect='"],
            'profile' => ['htdocs/modules/profile/user.php', "XOOPS_URL . '/modules/profile/user.php?xoops_redirect='"],
        ];
    }

    #[Test]
    #[DataProvider('signInForms')]
    public function theFormRedirectsAWrappedTargetBeforeRenderingItself(string $file, string $formUrl): void
    {
        $this->loadSourceFile($file);
        $unwrap = strpos($this->sourceContent, 'xoops_unwrapLoginRedirect(');
        $form   = strpos($this->sourceContent, $formUrl);
        $header = strpos($this->sourceContent, "header.php');");
        self::assertNotFalse($unwrap, "$file does not unwrap its target");
        self::assertNotFalse($form, "$file does not redirect to its own form");
        self::assertNotFalse($header, "$file renders no page");
        self::assertLessThan($header, $unwrap, "$file renders before it unwraps");
    }
}
