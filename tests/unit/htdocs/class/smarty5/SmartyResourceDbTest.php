<?php
/**
 * Smarty database resource regression tests.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

declare(strict_types=1);

namespace Tests\Unit\Class\Smarty5;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Smarty_Resource_Db;

final class SmartyResourceDbTest extends TestCase
{
    private bool $hadModule;
    private mixed $previousModule;
    private bool $hadConfig;
    private mixed $previousConfig;

    protected function setUp(): void
    {
        require_once XOOPS_PATH . '/vendor/autoload.php';
        require_once XOOPS_ROOT_PATH . '/class/smarty3_plugins/resource.db.php';

        $this->hadModule = array_key_exists('xoopsModule', $GLOBALS);
        $this->previousModule = $GLOBALS['xoopsModule'] ?? null;
        $this->hadConfig = array_key_exists('xoopsConfig', $GLOBALS);
        $this->previousConfig = $GLOBALS['xoopsConfig'] ?? null;
        $GLOBALS['xoopsConfig']['template_set'] = 'default';
        $GLOBALS['xoopsConfig']['theme_set'] = 'default';
        $GLOBALS['xoopsConfig']['cpanel'] = 'default';
    }

    protected function tearDown(): void
    {
        if ($this->hadModule) {
            $GLOBALS['xoopsModule'] = $this->previousModule;
        } else {
            unset($GLOBALS['xoopsModule']);
        }

        if ($this->hadConfig) {
            $GLOBALS['xoopsConfig'] = $this->previousConfig;
        } else {
            unset($GLOBALS['xoopsConfig']);
        }
    }

    public function testMissingDatabaseRowResolvesRegisteredActiveModuleTemplate(): void
    {
        $GLOBALS['xoopsModule'] = $this->moduleStub([
            ['file' => 'profile_editprofile.tpl', 'description' => ''],
        ]);

        self::assertSame(
            XOOPS_ROOT_PATH . '/modules/profile/templates/profile_editprofile.tpl',
            $this->resolveCurrentModuleTemplate('profile_editprofile.tpl'),
        );
    }

    public function testFallbackRejectsUnregisteredTemplate(): void
    {
        $GLOBALS['xoopsModule'] = $this->moduleStub([
            ['file' => 'profile_editprofile.tpl', 'description' => ''],
        ]);

        self::assertNull($this->resolveCurrentModuleTemplate('profile_userinfo.tpl'));
    }

    public function testFallbackRejectsDirectoryTraversal(): void
    {
        $GLOBALS['xoopsModule'] = $this->moduleStub([
            ['file' => '../profile_editprofile.tpl', 'description' => ''],
        ]);

        self::assertNull($this->resolveCurrentModuleTemplate('../profile_editprofile.tpl'));
        self::assertNull($this->resolveCurrentModuleTemplate('..\\profile_editprofile.tpl'));
    }

    public function testSystemTemplateResolvesBeforeTheSystemModuleIsUpdated(): void
    {
        $resource = new Smarty_Resource_Db();
        $method   = new ReflectionMethod($resource, 'getManifestTemplatePath');
        $system   = $this->moduleStub([['file' => 'system_adminmenu.tpl', 'description' => '']]);

        self::assertSame(
            XOOPS_ROOT_PATH . '/modules/system/templates/system_adminmenu.tpl',
            $method->invoke($resource, 'system_adminmenu.tpl', $system, 'system'),
        );
        self::assertNull($method->invoke($resource, 'system_unknown.tpl', $system, 'system'));
    }

    public function testSystemFallbackIsLimitedToSystemTemplates(): void
    {
        $resource = new Smarty_Resource_Db();
        $method   = new ReflectionMethod($resource, 'getSystemTemplatePath');

        self::assertNull($method->invoke($resource, 'profile_editprofile.tpl'));
    }

    private function resolveCurrentModuleTemplate(string $name): ?string
    {
        $resource = new Smarty_Resource_Db();
        $method = new ReflectionMethod($resource, 'getCurrentModuleTemplatePath');

        $result = $method->invoke($resource, $name);

        return is_string($result) ? $result : null;
    }

    /**
     * @param array<int, array<string, string>> $templates
     */
    private function moduleStub(array $templates): object
    {
        return new class ($templates) {
            public function __construct(private array $templates)
            {
            }

            public function getVar(string $name, string $format = ''): string
            {
                return ($name === 'dirname') ? 'profile' : '';
            }

            public function getInfo(string $name): array|false
            {
                return ($name === 'templates') ? $this->templates : false;
            }
        };
    }
}
