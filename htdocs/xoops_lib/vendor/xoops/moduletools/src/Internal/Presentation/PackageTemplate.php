<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Presentation;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */

/**
 * The module's own template when it registers one, else the package default in
 * resources/templates, so a consumer does not have to copy a template to use a renderer.
 *
 * @internal
 */
final class PackageTemplate
{
    /**
     * @param object $tpl         an XoopsTpl (Smarty) instance
     * @param string $moduleName  the module template name, e.g. "news_common_breadcrumb.tpl"
     * @param string $packageName the file in resources/templates
     */
    public static function resolve(object $tpl, string $moduleName, string $packageName): string
    {
        if (\method_exists($tpl, 'templateExists') && $tpl->templateExists('db:' . $moduleName)) {
            return 'db:' . $moduleName;
        }

        return 'file:' . \str_replace('\\', '/', \dirname(__DIR__, 3)) . '/resources/templates/' . \basename($packageName);
    }
}
