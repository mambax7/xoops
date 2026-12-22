<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Xoops\Negotiation\PostAuthRedirect;

require_once dirname(__DIR__, 5) . '/htdocs/xoops_lib/vendor/xoops/xmf/src/I18n/Xoops/Negotiation/PostAuthRedirect.php';

final class PostAuthRedirectTest extends TestCase
{
    public function testSafeNavigationKeepsContentSelectionAndAddsOneShotMarker(): void
    {
        self::assertTrue(class_exists(PostAuthRedirect::class), 'Post-auth refresh helper is missing');
        $target = PostAuthRedirect::target([
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/modules/pttnews/article.php?id=7&locale=ar&lang=french',
        ], false, 'apache2handler');
        self::assertSame(XOOPS_URL . '/modules/pttnews/article.php?id=7&locale=ar&_i18n_loc=1', $target);
    }

    #[DataProvider('unsafeRequests')]
    public function testUnsafeOrRepeatedRequestsAreNeverRedirected(array $server, bool $marked, string $sapi): void
    {
        self::assertTrue(class_exists(PostAuthRedirect::class), 'Post-auth refresh helper is missing');
        self::assertNull(PostAuthRedirect::target($server, $marked, $sapi));
    }

    public static function unsafeRequests(): array
    {
        return [
            [['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/index.php'], false, 'apache2handler'],
            [['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/index.php', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'], false, 'apache2handler'],
            [['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/index.php'], true, 'apache2handler'],
            [['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/index.php'], false, 'cli'],
            [['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '//evil.example/'], false, 'apache2handler'],
            [['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/%255cevil.example/'], false, 'apache2handler'],
            [['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/%0d%0aLocation:evil'], false, 'apache2handler'],
        ];
    }
}
