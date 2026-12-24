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

namespace language;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';

/**
 * Names of a module whose English texts exist only as an array.
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class LabelResolverArrayTest extends TestCase
{
    #[Test]
    public function aModuleWithoutDefineFilesHasItsConstants(): void
    {
        $dirname = 'arr' . bin2hex(random_bytes(5));
        $folder  = XOOPS_ROOT_PATH . '/modules/' . $dirname;
        mkdir($folder . '/locale/en_US', 0777, true);
        file_put_contents($folder . '/locale/en_US/modinfo.php', "<?php return ['MI_ARRAY_NAME' => 'Array module'];");
        try {
            self::assertSame(['MI_ARRAY_NAME' => 'Array module'], \XoopsLabelResolver::moduleConstants($dirname));
            self::assertTrue(\XoopsLabelResolver::isToken('MI_ARRAY_NAME', $dirname));
        } finally {
            unlink($folder . '/locale/en_US/modinfo.php');
            rmdir($folder . '/locale/en_US');
            rmdir($folder . '/locale');
            rmdir($folder);
        }
    }
}
