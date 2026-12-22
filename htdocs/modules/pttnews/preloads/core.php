<?php
/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
*/
/**
 * @copyright       XOOPS Project (https://xoops.org)
 * @license         GNU GPL 2 (http://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
 * @author          XOOPS Project <www.xoops.org> <www.xoops.ir>
 */
defined('XOOPS_ROOT_PATH') || die('Restricted access.');

/**
 * Register the PTT News module autoloader during XOOPS bootstrap.
 */
class PttnewsCorePreload extends XoopsPreloadItem
{
    // to add PSR-4 autoloader

    /**
     * @param $args
     */
    public static function eventCoreIncludeCommonEnd($args)
    {
        require __DIR__ . '/autoloader.php';
    }

    /**
     * PTT's module-scoped locale query is not part of the core block cache key.
     *
     * @param array<int, mixed> $args
     */
    public static function eventCoreClassTheme_blocksRetrieveBlocks(array $args): void
    {
        $blocks = $args[2] ?? [];
        if (!is_array($blocks)) {
            return;
        }
        foreach ($blocks as $block) {
            if (!is_object($block) || !method_exists($block, 'getVar') || !method_exists($block, 'setVar')) {
                continue;
            }
            if ('pttnews' === (string) $block->getVar('dirname', 'n')) {
                $block->setVar('bcachetime', 0);
            }
        }
    }
}
