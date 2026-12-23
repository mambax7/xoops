<?php
/**
 * Order of the System sections in the admin menu.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */

if (!function_exists('system_adminmenu_apply_menu_after')) {
    /**
     * A section may ask to be listed right after another one by declaring
     * 'menu_after' => '<section directory>' in its xoops_version.php.
     *
     * @param array<int, mixed>  $adminmenu the menu entries, keyed by section index
     * @param array<int, string> $files     section directory per index
     * @param array<int, string> $after     requested predecessor (a section directory) per index
     *
     * @return array<int, mixed> the entries in their new order, keys kept
     */
    function system_adminmenu_apply_menu_after(array $adminmenu, array $files, array $after): array
    {
        foreach ($after as $movedIndex => $targetFile) {
            $targetIndex = array_search($targetFile, $files, true);
            // A section that names itself, or one that is not in the menu, stays where it is.
            if (false === $targetIndex || $targetIndex === $movedIndex || !isset($adminmenu[$movedIndex], $adminmenu[$targetIndex])) {
                continue;
            }
            $reordered = [];
            foreach ($adminmenu as $menuIndex => $menuItem) {
                if ($menuIndex === $movedIndex) {
                    continue;
                }
                $reordered[$menuIndex] = $menuItem;
                if ($menuIndex === $targetIndex) {
                    $reordered[$movedIndex] = $adminmenu[$movedIndex];
                }
            }
            $adminmenu = $reordered;
        }

        return $adminmenu;
    }
}
