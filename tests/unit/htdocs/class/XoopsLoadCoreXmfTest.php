<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
#[CoversMethod(XoopsLoad::class, 'loadCoreXmf')]
final class XoopsLoadCoreXmfTest extends TestCase
{
    /** Classes that ask for a class with the name Xoops, up to XMF 1.6 */
    private const array ASKING = [
        'Xmf\Module\Helper\AbstractHelper',
        'Xmf\Module\Helper',
        'Xmf\Module\Admin',
        'Xmf\I18n\Direction',
        'Xmf\I18n\ImageResolver',
        'Xmf\Metagen',
        'Xmf\Yaml',
    ];

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function anOldXmfInAModuleComesTooLate(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/xoopsload.php';
        XoopsLoad::loadCoreXmf();

        // A module adds its class loader in front of the others, as Composer does.
        $asked = [];
        spl_autoload_register(static function (string $class) use (&$asked): void {
            if (str_starts_with($class, 'Xmf\\')) {
                $asked[] = $class;
            }
        }, true, true);

        foreach (self::ASKING as $class) {
            $this->assertTrue(class_exists($class), $class);
            $file = str_replace('\\', '/', (string) new ReflectionClass($class)->getFileName());
            $this->assertStringContainsString('/xoops_lib/vendor/xoops/xmf/src/', $file);
        }
        $this->assertSame([], $asked, 'The loader of the module is not asked for any of them');
    }
}
