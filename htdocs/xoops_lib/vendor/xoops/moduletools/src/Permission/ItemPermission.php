<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Permission;

use Xmf\Permissions\CoreGroupPermissionGateway;
use Xmf\Permissions\GroupPermissionSynchronizer;
use Xoops\ModuleTools\Internal\Permission\XmfGatewayAdapter;

final readonly class ItemPermission
{
    public function __construct(
        private int $moduleId,
        private PermissionGatewayInterface $gateway,
    ) {
        if ($moduleId < 1) {
            throw new \InvalidArgumentException('A positive XOOPS module id is required.');
        }
    }

    public static function forModule(object $module): self
    {
        if (!method_exists($module, 'getVar')) {
            throw new \InvalidArgumentException('A XOOPS module object is required.');
        }

        return new self((int) $module->getVar('mid', 'n'), XoopsPermissionGateway::fromCore());
    }

    /** @return list<int> */
    public function grantedGroups(string $name, int $itemId): array
    {
        $this->assertArguments($name, $itemId);

        return $this->gateway->groupIds($name, $itemId, $this->moduleId);
    }

    /** @param list<int> $groupIds @return list<int> */
    public function grantedItems(string $name, array $groupIds): array
    {
        $this->assertName($name);
        $groups = $this->normalizeIds($groupIds);
        // Core builds no group predicate for an empty list and would answer for *any* group.
        if ([] === $groups) {
            return [];
        }

        return $this->gateway->itemIds($name, $groups, $this->moduleId);
    }

    /** @param list<int> $groupIds */
    public function isGranted(string $name, int $itemId, array $groupIds): bool
    {
        $this->assertArguments($name, $itemId);
        $groups = $this->normalizeIds($groupIds);
        if ([] === $groups) {
            return false;
        }
        // Core checkRight() drops the item filter for id 0, so a grant on ANY item would pass.
        // Item 0 (module-wide, e.g. 'add' on a new object) needs an exact grant; webmasters keep core's bypass.
        if (0 === $itemId) {
            return (\defined('XOOPS_GROUP_ADMIN') && \in_array((int) \XOOPS_GROUP_ADMIN, $groups, true))
                || [] !== \array_intersect($groups, $this->gateway->groupIds($name, 0, $this->moduleId));
        }

        return $this->gateway->checkRight($name, $itemId, $groups, $this->moduleId);
    }

    /** @param list<int> $groupIds */
    public function replace(string $name, int $itemId, array $groupIds): bool
    {
        return \in_array(
            $this->replaceWithOutcome($name, $itemId, $groupIds),
            [GroupPermissionSynchronizer::UNCHANGED, GroupPermissionSynchronizer::REPLACED],
            true,
        );
    }

    /**
     * replace() that says what happened: one of XMF's GroupPermissionSynchronizer outcome
     * constants (UNCHANGED, REPLACED, NOT_REMOVED, RESTORED, RESTORE_FAILED, READ_FAILED,
     * LOCK_TIMEOUT). Only RESTORE_FAILED means "check the item"; the others leave a
     * consistent state.
     *
     * For the core gateway, XMF's own core gateway is built over the same handler (and so the
     * same connection): an unreadable current state writes nothing, and the item is locked
     * against other writers while it is rewritten. Any other gateway is adapted. When granting
     * the missing groups or the delete fails, the grants are read again and left alone if they
     * are still the previous ones (RESTORED, or NOT_REMOVED after the delete), else put back.
     * When a grant fails after the delete, they are put back directly (RESTORED). When that read
     * or the restore fails, the item may lack grants or hold extra ones (RESTORE_FAILED).
     *
     * @param list<int> $groupIds
     */
    public function replaceWithOutcome(string $name, int $itemId, array $groupIds): string
    {
        $this->assertArguments($name, $itemId);
        $gateway = $this->gateway instanceof XoopsPermissionGateway
            // the injected gateway's handler: XoopsPermissionGateway has no getter for it
            ? new CoreGroupPermissionGateway((new \ReflectionProperty(XoopsPermissionGateway::class, 'handler'))->getValue($this->gateway))
            : new XmfGatewayAdapter($this->gateway);
        $sync = new GroupPermissionSynchronizer($gateway);

        return $sync->synchronizeWithOutcome($this->moduleId, $name, $itemId, $this->normalizeIds($groupIds));
    }

    public function delete(string $name, int $itemId): bool
    {
        $this->assertArguments($name, $itemId);

        return $this->gateway->delete($name, $itemId, $this->moduleId);
    }

    private function assertArguments(string $name, int $itemId): void
    {
        $this->assertName($name);
        if ($itemId < 0) {
            throw new \InvalidArgumentException('Permission item ids cannot be negative.');
        }
    }

    private function assertName(string $name): void
    {
        if (1 !== preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/', $name)) {
            throw new \InvalidArgumentException('Invalid permission name.');
        }
    }

    /** @param array<int, mixed> $ids @return list<int> */
    private function normalizeIds(array $ids): array
    {
        $normalized = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $normalized[$id] = $id;
            }
        }

        return array_values($normalized);
    }
}
