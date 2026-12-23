<?php
/**
 * The language file of the TinyMCE 7 editor.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   class
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace xoopseditor\tinymce7;

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/xoopseditor/tinymce7/TinyMCE.php';

/**
 * The language files come with the language packs, so the test makes its own.
 */
#[CoversMethod(\TinyMCE::class, 'withLanguageFile')]
final class TinyMCELanguageFileTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/xoops-tinymce-' . bin2hex(random_bytes(8));
        mkdir($this->directory);
        foreach (['de' => 'de', 'fr' => 'fr_FR', 'nb' => 'nb_NO', 'pt' => 'pt_PT', 'pt_BR' => 'pt_BR', 'zh_TW' => 'zh_TW'] as $name => $code) {
            file_put_contents($this->directory . "/$name.js", "/* License */\ntinymce.addI18n(\"$code\", {\"Bold\": \"...\"});");
        }
        file_put_contents($this->directory . '/xx.js', '// not a language file');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory . '/*.js') ?: []);
        rmdir($this->directory);
    }

    /**
     * @return array<string, array{string, string, ?string}>
     */
    public static function languageProvider(): array
    {
        return [
            'same name and code' => ['de', 'de', 'de.js'],
            'french pack' => ['fr', 'fr_FR', 'fr.js'],
            'french full code' => ['fr_FR', 'fr_FR', 'fr.js'],
            'norwegian full code' => ['nb_NO', 'nb_NO', 'nb.js'],
            'portuguese' => ['pt', 'pt_PT', 'pt.js'],
            'brazilian has a file of its own' => ['pt_BR', 'pt_BR', 'pt_BR.js'],
            'hyphen' => ['zh-TW', 'zh_TW', 'zh_TW.js'],
            'country without a file of its own' => ['de_AT', 'de', 'de.js'],
            'english' => ['en', 'en', null],
            'no translation of the editor' => ['ur', 'en', null],
            'file without texts' => ['xx', 'en', null],
            'not a language' => ['../de', 'en', null],
        ];
    }

    #[Test]
    #[DataProvider('languageProvider')]
    public function editorGetsTheCodeThatItsLanguageFileUses(string $language, string $code, ?string $file): void
    {
        $setting = $this->apply(['language' => $language, 'theme' => 'silver']);

        self::assertSame($code, $setting['language']);
        self::assertSame($file === null ? null : 'https://example.org/langs/' . $file, $setting['language_url'] ?? null);
        self::assertSame('silver', $setting['theme']);
    }

    #[Test]
    public function configuredAddressIsKept(): void
    {
        $setting = ['language' => 'ur', 'language_url' => 'https://example.org/my/ur.js'];

        self::assertSame($setting, $this->apply($setting));
    }

    #[Test]
    public function languageFileIsLookedUpAfterTheOptionsOfRender(): void
    {
        $editor = new class (['rootpath' => '/editor', 'language' => 'de']) extends \TinyMCE {
            /** @var array<string, mixed> */
            public static array $received = [];

            public function init(): void
            {
                $this->setting = $this->config;
            }

            protected static function withLanguageFile(array $setting, string $directory, string $url): array
            {
                self::$received = [$setting['language'], $setting['language_url'] ?? null, $directory, $url];

                return $setting;
            }
        };

        $editor->render(['language' => 'ur', 'language_url' => 'https://example.org/my/ur.js']);

        self::assertSame([
            'ur',
            'https://example.org/my/ur.js',
            XOOPS_ROOT_PATH . '/editor/js/tinymce/langs',
            XOOPS_URL . '/editor/js/tinymce/langs',
        ], $editor::$received);
    }

    /**
     * @param array<string, string> $setting
     *
     * @return array<string, string>
     */
    private function apply(array $setting): array
    {
        return (new \ReflectionMethod(\TinyMCE::class, 'withLanguageFile'))
            ->invoke(null, $setting, $this->directory, 'https://example.org/langs');
    }
}
