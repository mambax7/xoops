<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Permission;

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

use Xmf\Permissions\GroupPermissionGateway;
use Xoops\ModuleTools\Permission\PermissionGatewayInterface;

/**
 * @internal A ModuleTools permission gateway seen as XMF's, so ItemPermission replaces grants
 *           through XMF's GroupPermissionSynchronizer whatever gateway it was given. The
 *           ModuleTools port cannot report a failed read, so an unreadable store reads as "no
 *           grants" here; the core gateway takes XMF's checked gateway instead.
 */
final readonly class XmfGatewayAdapter implements GroupPermissionGateway
{
    public function __construct(private PermissionGatewayInterface $gateway)
    {
    }

    public function groupIds(string $permissionName, int $itemId, int $moduleId): array
    {
        return $this->gateway->groupIds($permissionName, $itemId, $moduleId);
    }

    /** Not used by the synchronizer; the ModuleTools port has no module-wide read. */
    public function rightsByItem(string $permissionName, int $moduleId): array
    {
        return [];
    }

    public function deleteItem(string $permissionName, int $itemId, int $moduleId): bool
    {
        return $this->gateway->delete($permissionName, $itemId, $moduleId);
    }

    public function add(string $permissionName, int $itemId, int $groupId, int $moduleId): bool
    {
        return $this->gateway->add($permissionName, $itemId, $groupId, $moduleId);
    }
}
