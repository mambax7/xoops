<?php

declare(strict_types=1);

namespace Xmf\Permissions;

/** Adapter for XOOPS' legacy XoopsGroupPermHandler. */
final readonly class CoreGroupPermissionGateway implements GroupPermissionGateway
{
    public function __construct(private object $handler)
    {
        foreach (['getGroupIds', 'getObjects', 'deleteByModule', 'addRight'] as $method) {
            if (!method_exists($handler, $method)) {
                throw new \InvalidArgumentException(sprintf('Permission handler lacks required method %s().', $method));
            }
        }
    }

    public static function fromXoops(): self
    {
        return new self(xoops_getHandler('groupperm'));
    }

    public function groupIds(string $permissionName, int $itemId, int $moduleId): array
    {
        $ids = $this->handler->getGroupIds($permissionName, $itemId, $moduleId);

        return self::normaliseIds(is_array($ids) ? $ids : []);
    }

    public function rightsByItem(string $permissionName, int $moduleId): array
    {
        $criteria = new \CriteriaCompo(new \Criteria('gperm_name', $permissionName));
        $criteria->add(new \Criteria('gperm_modid', $moduleId));
        $rights = [];
        foreach ((array) $this->handler->getObjects($criteria) as $right) {
            $rights[(int) $right->getVar('gperm_itemid')][] = (int) $right->getVar('gperm_groupid');
        }

        return array_map(self::normaliseIds(...), $rights);
    }

    public function deleteItem(string $permissionName, int $itemId, int $moduleId): bool
    {
        return (bool) $this->handler->deleteByModule($moduleId, $permissionName, $itemId);
    }

    public function add(string $permissionName, int $itemId, int $groupId, int $moduleId): bool
    {
        return (bool) $this->handler->addRight($permissionName, $itemId, $groupId, $moduleId);
    }

    /**
     * @param array<mixed> $ids
     * @return list<int>
     */
    private static function normaliseIds(array $ids): array
    {
        $normalised = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        sort($normalised, SORT_NUMERIC);

        return $normalised;
    }
}
