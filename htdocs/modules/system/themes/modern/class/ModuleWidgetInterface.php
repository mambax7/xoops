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

/**
 * Module Widget Interface
 *
 * Implement this interface in your module to provide custom dashboard widgets
 * for the Modern Admin Theme
 *
 * @category   Theme
 * @package    Modern Theme
 * @subpackage Widgets
 * @since      1.0
 * @author     Mamba <mambax7@gmail.com>
 * @copyright  XOOPS Project (https://xoops.org)
 * @license    GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link       https://xoops.org
 */

interface ModernThemeWidgetInterface
{
    /**
     * Get widget data for the dashboard
     *
     * This method should return an array with widget information
     * that will be displayed on the admin dashboard
     *
     * @return array Widget data structure
     *
     * Example return format:
     * [
     *     'title' => 'My Module Widget',
     *     'icon' => '📦',  // Emoji or FontAwesome class
     *     'stats' => [
     *         'total' => 100,
     *         'pending' => 5,
     *         'today' => 12
     *     ],
     *     'recent' => [
     *         // 'url' is optional: the full address of the item, it makes the title a link
     *         ['title' => 'Item 1', 'date' => time(), 'author' => 'User', 'url' => XOOPS_URL . '/modules/mymodule/item.php?id=1'],
     *         ['title' => 'Item 2', 'date' => time(), 'author' => 'Admin']
     *     ],
     *     // What waits for a decision. It appears under "Needs you" on the start page.
     *     'attention' => [
     *         ['title' => 'Waiting for review', 'count' => 5, 'url' => XOOPS_URL . '/modules/mymodule/admin/items.php?status=0']
     *     ],
     *     // What visitors read, download or order most. The start page shows the highest counts of all modules.
     *     'popular' => [
     *         ['title' => 'Item 3', 'count' => 1200, 'url' => XOOPS_URL . '/modules/mymodule/item.php?id=3']
     *     ],
     *     'actions' => [
     *         ['label' => 'Manage', 'url' => 'admin/index.php'],
     *         ['label' => 'Settings', 'url' => 'admin/settings.php']
     *     ]
     * ]
     */
    public function getWidgetData();

    /**
     * Get widget priority (lower number = higher priority)
     *
     * @return int Priority (0-100, default 50)
     */
    public function getWidgetPriority();

    /**
     * Check if widget should be displayed
     *
     * @return bool True if widget should be shown
     */
    public function isWidgetEnabled();
}
