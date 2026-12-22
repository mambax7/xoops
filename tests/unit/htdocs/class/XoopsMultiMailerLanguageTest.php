<?php
/**
 * XoopsMultiMailer site translation tests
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

namespace xoopsclass;

use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * A site's language/<lang>/phpmailer.php translates PHPMailer's messages.
 * Since PHPMailer 7 the message table is static, so the mailer sets it there,
 * over PHPMailer's English table so that untranslated keys keep readable text.
 */
final class XoopsMultiMailerLanguageTest extends TestCase
{
    private const LANGUAGE = 'xoopsmailertest';

    private string $dir;

    /** @var array<string, mixed>|null */
    private ?array $savedConfig;

    /** @var array<string, string> */
    private array $savedMessages;

    protected function setUp(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/mail/xoopsmultimailer.php';
        $this->savedMessages = $this->messages();
        $this->dir = XOOPS_ROOT_PATH . '/language/' . self::LANGUAGE;
        self::assertDirectoryDoesNotExist($this->dir, 'A language folder of that name already exists');
        mkdir($this->dir);
        file_put_contents($this->dir . '/phpmailer.php', "<?php\n\$PHPMAILER_LANG = ['authenticate' => 'Translated: authentication failed'];\n");
        $this->savedConfig = $GLOBALS['xoopsConfig'] ?? null;
        $GLOBALS['xoopsConfig']['language'] = self::LANGUAGE;
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/phpmailer.php');
        @rmdir($this->dir);
        if ($this->savedConfig === null) {
            unset($GLOBALS['xoopsConfig']);
        } else {
            $GLOBALS['xoopsConfig'] = $this->savedConfig;
        }
        (new ReflectionProperty(PHPMailer::class, 'language'))->setValue(null, $this->savedMessages);
    }

    #[Test]
    public function theSiteTranslationReachesPhpMailersMessages(): void
    {
        $mailer = new \XoopsMultiMailer();

        self::assertSame('Translated: authentication failed', $this->messages()['authenticate'] ?? null);
        self::assertArrayNotHasKey('language', get_object_vars($mailer), 'The translation was stored on the instance, where PHPMailer 7 never reads it');
    }

    #[Test]
    public function aKeyTheSiteTranslationLacksKeepsItsEnglishText(): void
    {
        PHPMailer::setLanguage('en');
        $english = $this->messages();

        new \XoopsMultiMailer();

        self::assertArrayHasKey('connect_host', $english);
        self::assertSame($english['connect_host'], $this->messages()['connect_host'] ?? null);
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return (new ReflectionProperty(PHPMailer::class, 'language'))->getValue();
    }
}
