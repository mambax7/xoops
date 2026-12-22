<?php
/**
 * Stand-in for include/notification_functions.php in NotificationSelectCachedPageTest
 *
 * One module with inline notification on, one subscribable category with one event: the module
 * configuration and the module's notification info that the real functions read are not there.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   core
 * @since     2.7.5
 */

declare(strict_types=1);

/**
 * @param string   $style
 * @param int|null $module_id
 */
function notificationEnabled($style, $module_id = null): bool
{
    return $style === 'inline';
}

/**
 * @return array<int, array<string, mixed>>
 */
function &notificationSubscribableCategoryInfo(?int $module_id = null): array
{
    $categories = [['name' => 'global', 'title' => 'Global', 'description' => 'All items', 'item_id' => 0]];

    return $categories;
}

/**
 * @param string   $category_name
 * @param bool     $enabled_only
 * @param int|null $module_id
 * @return array<int, array<string, mixed>>
 */
function &notificationEvents($category_name, $enabled_only, $module_id = null): array
{
    $events = [['name' => 'new_item', 'title' => 'New item', 'caption' => 'Notify me of new items', 'description' => '']];

    return $events;
}
