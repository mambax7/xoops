<?php

declare(strict_types=1);

namespace Xmf\Permissions;

/** Minimal persistence port over core group_permission. */
interface GroupPermissionGateway
{
    /** @return list<int> */
    public function groupIds(string $permissionName, int $itemId, int $moduleId): array;

    /**
     * Every row of one permission name in one module, in one read.
     *
     * @return array<int, list<int>> item id => group ids
     */
    public function rightsByItem(string $permissionName, int $moduleId): array;

    public function deleteItem(string $permissionName, int $itemId, int $moduleId): bool;

    public function add(string $permissionName, int $itemId, int $groupId, int $moduleId): bool;
}
