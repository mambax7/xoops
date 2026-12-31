<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/xoops_lib/modules/protector/class/TrustPathCheck.php';

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
#[CoversClass(ProtectorTrustPathCheck::class)]
final class TrustPathCheckTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/xoops-trust-' . bin2hex(random_bytes(6));
        foreach (['web/site/xoops_lib', 'web/lib', 'web-lib', 'other'] as $folder) {
            mkdir($this->base . '/' . $folder, 0700, true);
        }
    }

    protected function tearDown(): void
    {
        foreach (['web/site/xoops_lib', 'web/site', 'web/lib', 'web', 'web-lib', 'other', ''] as $folder) {
            rmdir($this->base . '/' . $folder);
        }
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function addresses(): array
    {
        return [
            'inside the site'           => ['/www/site', '/www/site/xoops_lib', 'https://a.example', 'https://a.example/xoops_lib/modules/protector'],
            'site in a folder'          => ['/www/site', '/www/site/my lib', 'https://a.example/site/', 'https://a.example/site/my%20lib/modules/protector'],
            'beside a site in a folder' => ['/www/site', '/www/lib', 'https://a.example/site', 'https://a.example/lib/modules/protector'],
            'above the site'            => ['/home/me/web', '/home/me/lib', 'https://a.example', ''],
        ];
    }

    #[DataProvider('addresses')]
    public function testAddressOfTheFolder(string $root, string $trust, string $siteUrl, string $expected): void
    {
        self::assertSame($expected, ProtectorTrustPathCheck::url($root, $trust, $siteUrl));
    }

    /** @return array<string, array{string, string, string, bool}> */
    public static function folders(): array
    {
        return [
            'outside of the web folder'         => ['web/site', 'other', 'web', true],
            'a name that starts the same way'   => ['web/site', 'web-lib', 'web', true],
            'inside the web folder'             => ['web/site', 'web/lib', 'web', false],
            'inside the site'                   => ['web/site', 'web/site/xoops_lib', 'web/site', false],
            'the server reports another folder' => ['web/site', 'web-lib', 'other', false],
            'the server reports a wrong folder' => ['web/site', 'other', 'missing', false],
        ];
    }

    #[DataProvider('folders')]
    public function testOutsideOfWhatTheServerShows(string $root, string $trust, string $documentRoot, bool $expected): void
    {
        self::assertSame($expected, ProtectorTrustPathCheck::isOutside($this->base . '/' . $root, $this->base . '/' . $trust, $this->base . '/' . $documentRoot));
    }

    public function testALinkInTheWebFolderIsNotOutside(): void
    {
        $link = $this->base . '/web/link';
        if (!@symlink($this->base . '/other', $link)) {
            self::markTestSkipped('No symbolic links here.');
        }

        try {
            self::assertFalse(ProtectorTrustPathCheck::isOutside($this->base . '/web/site', $link, $this->base . '/web'));
        } finally {
            unlink($link);
        }
    }

    public function testAServerWithoutDocumentRootIsNoProof(): void
    {
        self::assertFalse(ProtectorTrustPathCheck::isOutside($this->base . '/web/site', $this->base . '/other', ''));
    }
}
