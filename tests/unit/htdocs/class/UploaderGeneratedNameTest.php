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
 * The generated name of an uploaded file has to fit the database columns that
 * store it. avatar_file and user_avatar hold 30 characters, "avatars/" included:
 * a longer path is refused by MySQL in strict mode and cut off otherwise.
 *
 * @category  Test
 * @package   Tests
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// The constructor, which this test skips, loads the messages.
require_once XOOPS_ROOT_PATH . '/language/english/uploader.php';
require_once XOOPS_ROOT_PATH . '/class/uploader.php';

#[CoversClass(XoopsMediaUploader::class)]
final class UploaderGeneratedNameTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function avatarColumns(): array
    {
        return [
            'avatar uploaded by an administrator' => ['savt', 'avatar_file'],
            'avatar uploaded by a user'           => ['cavt', 'avatar_file'],
            'avatar in the account of the user'   => ['cavt', 'user_avatar'],
        ];
    }

    #[Test]
    #[DataProvider('avatarColumns')]
    public function theAvatarPathFitsItsColumn(string $prefix, string $column): void
    {
        $sql = (string) file_get_contents(XOOPS_ROOT_PATH . '/install/sql/mysql.structure.sql');
        self::assertSame(1, preg_match('/^\s*' . $column . '\s+varchar\((\d+)\)/m', $sql, $match));

        // The longest extensions an avatar can have.
        foreach (['jpeg', 'webp'] as $extension) {
            $path = 'avatars/' . $this->generatedName($prefix, 'photo.' . $extension);

            self::assertLessThanOrEqual((int) $match[1], strlen($path), $path);
            self::assertStringStartsWith('avatars/' . $prefix, $path);
            self::assertStringEndsWith('.' . $extension, $path);
        }
    }

    #[Test]
    public function twoUploadsGetDifferentNames(): void
    {
        self::assertNotSame($this->generatedName('img', 'a.png'), $this->generatedName('img', 'a.png'));
    }

    /**
     * The temporary file does not exist, so _copyFile() stops at the move, after
     * the name was generated.
     */
    private function generatedName(string $prefix, string $mediaName): string
    {
        $uploader = (new ReflectionClass(XoopsMediaUploader::class))->newInstanceWithoutConstructor();
        $uploader->extensionsToBeSanitized = ['php'];
        $uploader->mediaName    = $mediaName;
        $uploader->mediaTmpName = '/nonexistent/' . bin2hex(random_bytes(4));
        $uploader->uploadDir    = sys_get_temp_dir();
        $uploader->setPrefix($prefix);

        self::assertFalse($uploader->_copyFile(0644));

        return (string) $uploader->savedFileName;
    }
}
