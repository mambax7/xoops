<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews;

use Xmf\Permissions\CapabilityDefinition;
use Xmf\Permissions\CapabilityPermissionService;
use Xmf\Permissions\PermissionMatrixService;
use Xmf\Permissions\PermissionScope;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Per-category "view" permission.
 *
 * Group rights live in core group_permission (gperm_itemid = category id),
 * per-user Grant/Deny in xmf_permission_assignments. A category without its
 * own rights uses the defaults stored at item 0 (PermissionScope::DEFAULT_ITEM_ID).
 */
final class Permission
{
    public const VIEW = 'pttnews_view';
    public const SCOPE = 'category';

    private static ?CapabilityPermissionService $checks = null;

    private static ?PermissionMatrixService $matrices = null;

    private static ?int $moduleId = null;

    /** @return list<CapabilityDefinition> */
    public static function capabilities(): array
    {
        return [
            new CapabilityDefinition(
                self::VIEW,
                defined('_AM_PTTNEWS_PERM_VIEW') ? (string) constant('_AM_PTTNEWS_PERM_VIEW') : 'View category',
                defined('_AM_PTTNEWS_PERM_VIEW_DESC') ? (string) constant('_AM_PTTNEWS_PERM_VIEW_DESC') : '',
            ),
        ];
    }

    /** Categories are flat: every category inherits straight from the defaults. */
    public static function scope(): PermissionScope
    {
        return new PermissionScope(self::SCOPE, static fn (int $categoryId): ?int => null);
    }

    public static function moduleId(): int
    {
        if (null === self::$moduleId) {
            /** @var \XoopsModuleHandler $moduleHandler */
            $moduleHandler  = xoops_getHandler('module');
            $module         = $moduleHandler->getByDirname(basename(dirname(__DIR__)));
            self::$moduleId = is_object($module) ? (int) $module->getVar('mid') : 0;
        }

        return self::$moduleId;
    }

    public static function matrices(): PermissionMatrixService
    {
        return self::$matrices ??= PermissionMatrixService::fromXoops();
    }

    /** Category ids the current visitor may see. */
    public static function viewableCategoryIds(): array
    {
        return self::checks()->allowedItemIds(self::moduleId(), self::VIEW, self::currentUser(), self::allCategoryIds(), self::scope());
    }

    /**
     * Keep only rows whose category the current visitor may see.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function filterRows(array $rows): array
    {
        $allowed = array_flip(self::viewableCategoryIds());

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => isset($allowed[(int) ($row['category_id'] ?? 0)]),
        ));
    }

    public static function canView(int $categoryId): bool
    {
        return $categoryId > 0
            && self::checks()->isAllowed(self::moduleId(), self::VIEW, self::currentUser(), $categoryId, self::scope());
    }

    /**
     * Install and upgrade: create the XMF tables, seed the defaults (the three
     * core groups) once, and mark every category that already has group rows
     * as having its own rights, so existing sites keep their settings. A
     * category without rows uses the defaults.
     *
     * @param list<int> $categoryIds
     */
    public static function grantMissing(array $categoryIds): void
    {
        $moduleId = self::moduleId();
        $matrices = self::matrices();
        if ($moduleId <= 0 || !$matrices->ensureSchema()) {
            return;
        }

        /** @var \XoopsGroupPermHandler $groupPermissions */
        $groupPermissions = xoops_getHandler('groupperm');
        if ([] === $groupPermissions->getGroupIds(self::VIEW, PermissionScope::DEFAULT_ITEM_ID, $moduleId)) {
            foreach ([XOOPS_GROUP_ADMIN, XOOPS_GROUP_USERS, XOOPS_GROUP_ANONYMOUS] as $groupId) {
                $groupPermissions->addRight(self::VIEW, PermissionScope::DEFAULT_ITEM_ID, $groupId, $moduleId);
            }
        }

        $scopes = \Xmf\Permissions\PermissionScopeStore::fromXoops();
        foreach ($categoryIds as $categoryId) {
            $categoryId = (int) $categoryId;
            if ($categoryId > 0 && [] !== $groupPermissions->getGroupIds(self::VIEW, $categoryId, $moduleId)) {
                $scopes->setOwnRights($moduleId, self::scope(), $categoryId, true);
            }
        }
    }

    public static function delete(int $categoryId): void
    {
        if ($categoryId > 0) {
            self::matrices()->deleteItem(self::moduleId(), self::capabilities(), $categoryId, self::scope());
        }
    }

    private static function checks(): CapabilityPermissionService
    {
        return self::$checks ??= CapabilityPermissionService::fromXoops();
    }

    private static function currentUser(): ?\XoopsUser
    {
        $user = $GLOBALS['xoopsUser'] ?? null;

        return $user instanceof \XoopsUser ? $user : null;
    }

    /** @return list<int> */
    private static function allCategoryIds(): array
    {
        $db     = \XoopsDatabaseFactory::getDatabaseConnection();
        $result = $db->query('SELECT category_id FROM `' . $db->prefix('pttnews_category') . '`');
        $ids    = [];
        if ($db->isResultSet($result)) {
            while (false !== ($row = $db->fetchArray($result))) {
                $ids[] = (int) $row['category_id'];
            }
        }

        return $ids;
    }
}
