<?php

declare(strict_types=1);

namespace Xmf\Permissions;

/** Idempotently replaces one module/item permission assignment. */
final readonly class GroupPermissionSynchronizer
{
    public function __construct(private GroupPermissionGateway $gateway)
    {
    }

    /** @param list<int|string> $groupIds */
    public function synchronize(int $moduleId, string $permissionName, int $itemId, array $groupIds): bool
    {
        if ($moduleId <= 0 || $itemId < 0 || '' === trim($permissionName)) {
            throw new \InvalidArgumentException('Module id, permission name, and item id must identify a permission explicitly.');
        }

        $desired = self::normaliseIds($groupIds);
        $original = self::normaliseIds($this->gateway->groupIds($permissionName, $itemId, $moduleId));
        if ($desired === $original) {
            return true;
        }
        if (!$this->gateway->deleteItem($permissionName, $itemId, $moduleId)) {
            return false;
        }

        foreach ($desired as $groupId) {
            if (!$this->gateway->add($permissionName, $itemId, $groupId, $moduleId)) {
                $this->restore($moduleId, $permissionName, $itemId, $original);

                return false;
            }
        }

        return true;
    }

    /** @param list<int> $groupIds */
    private function restore(int $moduleId, string $permissionName, int $itemId, array $groupIds): void
    {
        $this->gateway->deleteItem($permissionName, $itemId, $moduleId);
        foreach ($groupIds as $groupId) {
            $this->gateway->add($permissionName, $itemId, $groupId, $moduleId);
        }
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
