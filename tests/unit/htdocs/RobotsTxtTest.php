<?php

declare(strict_types=1);

namespace xoopsroot;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What the shipped robots.txt lets search engines load, read by the rules of RFC 9309.
 *
 * @category    Tests
 * @package     core
 * @author      XOOPS Development Team
 * @copyright   (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license     GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link        https://xoops.org
 */
#[CoversNothing]
final class RobotsTxtTest extends TestCase
{
    #[Test]
    #[DataProvider('paths')]
    public function imagesStylesAndScriptsAreOpenAndDocumentsAreNot(string $path, bool $expected): void
    {
        self::assertSame($expected, $this->isAllowed($path));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function paths(): iterable
    {
        yield 'start page' => ['/', true];
        yield 'article' => ['/modules/publisher/item.php?itemid=1', true];
        yield 'image of an article' => ['/uploads/publisher/images/item/photo.webp', true];
        yield 'avatar' => ['/uploads/avatars/cavt1.jpg', true];
        yield 'image with a version' => ['/uploads/avatars/cavt1.jpg?v=7', true];
        yield 'icon of the core with a version' => ['/class/icon.png?v=7', true];
        yield 'document' => ['/uploads/publisher/files/minutes.pdf', false];
        yield 'document with an image name inside' => ['/uploads/files/photo.jpg.pdf', false];
        yield 'folder of the uploads' => ['/uploads/', false];
        yield 'style of a theme with a version' => ['/themes/xbootstrap5/css/style.css?v=1', true];
        yield 'picture of a theme' => ['/themes/xbootstrap5/images/logo.png', true];
        yield 'template of a theme' => ['/themes/xbootstrap5/theme.tpl', false];
        yield 'template of a style' => ['/themes/custom/theme.css.tpl', false];
        yield 'data beside a script' => ['/themes/custom/data.json', false];
        yield 'font with a version' => ['/themes/custom/fonts/icons.woff2?v=7', true];
        yield 'script of the core' => ['/include/xoops.js', true];
        yield 'code of the core' => ['/include/common.php', false];
        yield 'script of an editor' => ['/class/xoopseditor/sceditor/sceditor.min.js', true];
        yield 'images of the core' => ['/images/xoops-logo.png', true];
        yield 'installer' => ['/install/index.php', false];
    }

    private function isAllowed(string $path): bool
    {
        $lines = file(XOOPS_ROOT_PATH . '/robots.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        self::assertIsArray($lines);
        $allowed = true;
        $length  = -1;
        foreach ($lines as $line) {
            if (preg_match('/^(Allow|Disallow):\s*(\S+)$/', $line, $rule) !== 1) {
                continue;
            }
            $pattern = str_replace(['\*', '\$'], ['.*', '$'], preg_quote($rule[2], '~'));
            // The longest rule counts; of two equal ones, the one that allows.
            if (preg_match('~^' . $pattern . '~', $path) === 1
                && (strlen($rule[2]) > $length || (strlen($rule[2]) === $length && 'Allow' === $rule[1]))
            ) {
                $length  = strlen($rule[2]);
                $allowed = 'Allow' === $rule[1];
            }
        }

        return $allowed;
    }
}
